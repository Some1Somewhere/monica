<?php

declare(strict_types=1);

namespace App\ViewModels\Vaults;

use App\Enums\DefaultFieldEnum;
use App\Enums\RelationshipStatusEnum;
use App\Helpers\ClosenessScores;
use App\Models\Contact;
use App\Models\FieldValue;
use App\Models\LifeEvent;
use App\Models\Relationship;
use App\Models\User;
use App\Models\Vault;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ReachOutViewModel
{
    private const int MAXIMUM_PEOPLE = 3;

    /** Parents and siblings: about three times a week. */
    private const int DAYS_FOR_CLOSE_FAMILY = 2;

    /** The days to leave between two contacts, by the closeness they start at. Under the last one, nobody is suggested. */
    private const array DAYS_BY_CLOSENESS = [85 => 14, 65 => 42, 45 => 90];

    private const array CLOSE_FAMILY = ['parent_child', 'sibling'];

    private const array ROMANTIC = ['partner', 'fiance', 'spouse'];

    private readonly CarbonImmutable $today;

    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
    ) {
        $this->today = CarbonImmutable::now($this->user->timezone)->startOfDay();
    }

    public function user(): User
    {
        return $this->user;
    }

    public function vault(): Vault
    {
        return $this->vault;
    }

    /** @return list<array{id: int, name: string, url: string, talkedUrl: string, lastInTouch: string, lastTime: string|null, phone: string|null}> */
    public function people(): array
    {
        $relationships = $this->myRelationships();
        $scores = ClosenessScores::inVault($this->vault);
        $planned = $this->plans()->flatMap(fn (LifeEvent $plan): Collection => $this->contactIdsOf($plan))->all();

        return Contact::query()
            ->where('vault_id', $this->vault->id)
            ->where('is_me', false)
            ->where('is_partial', false)
            ->where('is_archived', false)
            ->whereNotIn('id', $planned)
            ->get()
            ->map(fn (Contact $contact): array => [
                'contact' => $contact,
                'score' => $this->currentScore($scores[$contact->id] ?? []),
                'lateness' => $this->lateness($contact, $relationships[$contact->id] ?? [], $this->currentScore($scores[$contact->id] ?? [])),
            ])
            ->filter(fn (array $person): bool => $person['lateness'] >= 1)
            ->sortBy([['lateness', 'desc'], ['score', 'desc']])
            ->take(self::MAXIMUM_PEOPLE)
            ->map(fn (array $person): array => $this->row($person['contact']))
            ->values()
            ->all();
    }

    /** @return list<array{names: string, day: string}> */
    public function planned(): array
    {
        return $this->plans()
            ->map(fn (LifeEvent $plan): array => [
                'names' => Contact::query()->whereIn('id', $this->contactIdsOf($plan))->where('is_me', false)->get()->map(fn (Contact $contact): string => $contact->name)->implode(', '),
                'day' => $plan->happened_on->isoFormat('ddd D MMM'),
            ])
            ->filter(fn (array $plan): bool => $plan['names'] !== '')
            ->values()
            ->all();
    }

    /**
     * How many times over the wanted gap has passed: 1 is due today, and 0 is never.
     *
     * @param  list<Relationship>  $relationships
     */
    private function lateness(Contact $contact, array $relationships, ?int $score): float
    {
        $days = $this->wantedDays($relationships, $score);

        if ($days === null) {
            return 0;
        }

        $since = CarbonImmutable::parse(($contact->last_interaction_at ?? $contact->created_at)->format('Y-m-d'), $this->user->timezone);

        return max(0, $since->diffInDays($this->today)) / $days;
    }

    /** @param  list<Relationship>  $relationships */
    private function wantedDays(array $relationships, ?int $score): ?int
    {
        $isFormerPartner = array_any($relationships, fn (Relationship $relationship): bool => $relationship->status === RelationshipStatusEnum::Ended
            && in_array($relationship->relationshipType->key, self::ROMANTIC, true));

        if ($isFormerPartner) {
            return null;
        }

        if (array_any($relationships, fn (Relationship $relationship): bool => in_array($relationship->relationshipType->key, self::CLOSE_FAMILY, true))) {
            return self::DAYS_FOR_CLOSE_FAMILY;
        }

        return array_find(self::DAYS_BY_CLOSENESS, fn (int $days, int $from): bool => $score !== null && $score >= $from);
    }

    /** @return array<int, list<Relationship>> */
    private function myRelationships(): array
    {
        $me = Contact::query()->where('vault_id', $this->vault->id)->where('is_me', true)->first();

        if ($me === null) {
            return [];
        }

        $relationships = [];

        foreach (Relationship::query()->forContact($me)->with('relationshipType')->get() as $relationship) {
            $other = $relationship->contact_a_id === $me->id ? $relationship->contact_b_id : $relationship->contact_a_id;
            $relationships[$other][] = $relationship;
        }

        return $relationships;
    }

    /** @param  list<array{month: string, score: int, estimate: bool}>  $scores */
    private function currentScore(array $scores): ?int
    {
        $past = array_filter($scores, fn (array $score): bool => $score['month'] <= $this->today->format('Y-m'));

        return $past === [] ? null : end($past)['score'];
    }

    /** @return Collection<int, LifeEvent> */
    private function plans(): Collection
    {
        return LifeEvent::query()
            ->where('vault_id', $this->vault->id)
            ->whereDate('happened_on', '>', $this->today->format('Y-m-d'))
            ->with('participants')
            ->orderBy('happened_on')
            ->get();
    }

    /** @return Collection<int, int> */
    private function contactIdsOf(LifeEvent $lifeEvent): Collection
    {
        return $lifeEvent->participants->where('participant_type', new Contact()->getMorphClass())->pluck('participant_id');
    }

    /** @return array{id: int, name: string, url: string, talkedUrl: string, lastInTouch: string, lastTime: string|null, phone: string|null} */
    private function row(Contact $contact): array
    {
        $last = LifeEvent::query()
            ->where('vault_id', $this->vault->id)
            ->whereDate('happened_on', '<=', $this->today->format('Y-m-d'))
            ->whereHas('participants', fn (Builder $query) => $query->where('participant_type', $contact->getMorphClass())->where('participant_id', $contact->id))
            ->whereHas('lifeEventType', fn (Builder $query) => $query->where('updates_last_in_touch', true))
            ->with('lifeEventType')
            ->orderByDesc('happened_on')
            ->orderByDesc('id')
            ->first();

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'url' => route('contacts.show', ['vault' => $this->vault, 'contact' => $contact]),
            'talkedUrl' => route('reachOut.create', ['vault' => $this->vault, 'contact' => $contact]),
            'lastInTouch' => $contact->last_interaction_at === null
                ? __('Nothing logged yet')
                : __('Last in touch :when', ['when' => $contact->last_interaction_at->diffForHumans()]),
            'lastTime' => $last === null ? null : implode(': ', array_filter([$last->title ?? $last->lifeEventType->name, Str::limit((string) $last->narrative, 140)])),
            'phone' => FieldValue::query()
                ->where('valuable_type', $contact->getMorphClass())
                ->where('valuable_id', $contact->id)
                ->whereHas('field', fn (Builder $query) => $query->where('key', DefaultFieldEnum::Phone->value))
                ->orderBy('id')
                ->value('value_string'),
        ];
    }
}
