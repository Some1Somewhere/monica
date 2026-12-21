<?php

declare(strict_types=1);

namespace App\Actions;

use App\Helpers\LocaleCollation;
use App\Helpers\NameLikeness;
use App\Models\Contact;
use App\Models\ContactNameRepresentation;
use App\Models\LifeEvent;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Find, for each name somebody gives, the people of a vault it most likely means, best match first.
 * Words are compared with the likeness the duplicate detection uses, so a typing mistake, a short
 * form or a missing family name still finds the person.
 */
class FindContactsByName
{
    public const int MOST_CANDIDATES = 5;

    /** A word of a name shorter than this, such as "de" or "to", matches only itself, or it would begin half the names asked. */
    private const int SHORTEST_ALIKE_WORD = 3;

    private ?string $locale = null;

    /**
     * @param  list<string>  $names
     */
    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
        private readonly array $names,
        private readonly int $mostCandidates = self::MOST_CANDIDATES,
    ) {}

    /** @return list<array{name: string, candidates: list<array{contact: Contact, score: int, last_life_event: LifeEvent|null}>}> */
    public function execute(): array
    {
        $this->validate();

        $directory = $this->directory();

        $ranked = array_map(fn (string $name): array => [
            'name' => $name,
            'matches' => $this->rank($this->words($name), $directory),
        ], $this->names);

        $ids = collect($ranked)->pluck('matches')->flatten(1)->pluck('id')->unique()->values()->all();
        $contacts = $this->contacts($ids);
        $lastLifeEvents = $this->lastLifeEvents($ids);

        return array_map(fn (array $entry): array => [
            'name' => $entry['name'],
            'candidates' => array_map(fn (array $match): array => [
                'contact' => $contacts[$match['id']],
                'score' => $match['score'],
                'last_life_event' => $lastLifeEvents[$match['id']] ?? null,
            ], $entry['matches']),
        ], $ranked);
    }

    private function validate(): void
    {
        if ($this->vault->account_id !== $this->user->account_id) {
            throw new ModelNotFoundException('This vault is in another account.');
        }
    }

    /**
     * Every person of the vault with the folded words of the names they go by. The first list holds
     * the words of the name they are filed under, the second every other word they answer to.
     *
     * @return array<int, array{own: list<string>, all: list<string>}>
     */
    private function directory(): array
    {
        $directory = [];

        $contacts = Contact::query()
            ->where('vault_id', $this->vault->id)
            ->select('id', 'first_name', 'middle_name', 'last_name', 'nickname', 'maiden_name')
            ->get();

        foreach ($contacts as $contact) {
            $own = $this->words(implode(' ', array_filter([$contact->first_name, $contact->middle_name, $contact->last_name])));
            $other = $this->words(implode(' ', array_filter([$contact->nickname, $contact->maiden_name])));

            $directory[$contact->id] = [
                'own' => $own === [] ? $other : $own,
                'all' => array_values(array_unique([...$own, ...$other])),
            ];
        }

        $representations = ContactNameRepresentation::query()
            ->whereIn('contact_id', array_keys($directory))
            ->select('contact_id', 'given_name', 'additional_name', 'family_name', 'formatted_name')
            ->get();

        foreach ($representations as $representation) {
            $words = $this->words(implode(' ', array_filter([
                $representation->given_name,
                $representation->additional_name,
                $representation->family_name,
                $representation->formatted_name,
            ])));

            $directory[$representation->contact_id]['all'] = array_values(array_unique([...$directory[$representation->contact_id]['all'], ...$words]));
        }

        return $directory;
    }

    /**
     * Score every person against the asked words and keep the best. An asked word beyond the number
     * of words the person is filed under costs nothing, so "Pam Beesly" still finds a contact named
     * only Pam. Equal scores go to the person matching more words exactly.
     *
     * @param  list<string>  $asked
     * @param  array<int, array{own: list<string>, all: list<string>}>  $directory
     * @return list<array{id: int, score: int}>
     */
    private function rank(array $asked, array $directory): array
    {
        if ($asked === []) {
            return [];
        }

        $matches = [];

        foreach ($directory as $id => $names) {
            if ($names['all'] === []) {
                continue;
            }

            $best = array_map(fn (string $word): int => max(array_map(fn (string $name): int => $this->likeness($word, $name), $names['all'])), $asked);

            if (max($best) < NameLikeness::THRESHOLD) {
                continue;
            }

            rsort($best);
            $counted = array_slice($best, 0, max(1, min(count($asked), count($names['own']))));

            $matches[] = [
                'id' => $id,
                'score' => (int) round(array_sum($counted) / count($counted)),
                'exact' => count(array_intersect($asked, $names['all'])),
            ];
        }

        usort($matches, fn (array $one, array $two): int => [$two['score'], $two['exact'], $one['id']] <=> [$one['score'], $one['exact'], $two['id']]);

        return array_map(fn (array $match): array => ['id' => $match['id'], 'score' => $match['score']], array_slice($matches, 0, $this->mostCandidates));
    }

    private function likeness(string $asked, string $name): int
    {
        if (mb_strlen($name) < self::SHORTEST_ALIKE_WORD || mb_strlen($asked) < self::SHORTEST_ALIKE_WORD) {
            return $asked === $name ? 100 : 0;
        }

        return NameLikeness::score($asked, $name);
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', LocaleCollation::foldForSearch($text, $this->locale()), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($words));
    }

    private function locale(): string
    {
        return $this->locale ??= $this->user->account->locale();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Contact>
     */
    private function contacts(array $ids): array
    {
        return Contact::query()
            ->whereIn('id', $ids)
            ->with([
                'vault',
                'structureVersion.structure.owner',
                'groupMembers' => fn (HasMany $members): HasMany => $members
                    ->whereNull('left_on')
                    ->whereHas('group')
                    ->with('group'),
            ])
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * The life event each person took part in most recently, leaving out what has not happened yet.
     *
     * @param  list<int>  $ids
     * @return array<int, LifeEvent>
     */
    private function lastLifeEvents(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var Collection<int, LifeEvent> $lifeEvents */
        $lifeEvents = LifeEvent::query()
            ->join('life_event_participants', 'life_event_participants.life_event_id', '=', 'life_events.id')
            ->where('life_event_participants.participant_type', new Contact()->getMorphClass())
            ->whereIn('life_event_participants.participant_id', $ids)
            ->where('life_events.vault_id', $this->vault->id)
            ->whereDate('life_events.happened_on', '<=', now($this->user->timezone)->toDateString())
            ->orderByDesc('life_events.happened_on')
            ->orderByDesc('life_events.id')
            ->select('life_events.*', 'life_event_participants.participant_id as participant_contact_id')
            ->with('lifeEventType')
            ->get();

        $latest = [];

        foreach ($lifeEvents as $lifeEvent) {
            $latest[(int) $lifeEvent->getAttribute('participant_contact_id')] ??= $lifeEvent;
        }

        return $latest;
    }
}
