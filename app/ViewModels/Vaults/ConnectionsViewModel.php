<?php

declare(strict_types=1);

namespace App\ViewModels\Vaults;

use App\Enums\DefaultFieldEnum;
use App\Enums\RelationshipStatusEnum;
use App\Helpers\FlagState;
use App\Models\Contact;
use App\Models\FieldValue;
use App\Models\GroupMember;
use App\Models\Relationship;
use App\Models\User;
use App\Models\Vault;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ConnectionsViewModel
{
    /** The keys of the fields of a repeater that say how close somebody is from one day on. */
    public const string CLOSENESS_FROM = 'closeness_from';

    public const string CLOSENESS_SCORE = 'closeness_score';

    public const string CLOSENESS_IS_ESTIMATE = 'closeness_is_estimate';

    private const string YEAR_AT_THE_START = '/^((?:19|20)\d{2})(?:,|$)/';

    private const int MIDDLE_MONTH = 7;

    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
    ) {}

    public function user(): User
    {
        return $this->user;
    }

    public function vault(): Vault
    {
        return $this->vault;
    }

    /**
     * @return array{
     *     locale: string,
     *     now: string,
     *     you: string,
     *     bands: list<array{from: int, label: string}>,
     *     groups: list<string>,
     *     people: list<array<string, mixed>>,
     *     links: list<array{a: int, b: int, label: string}>,
     * }
     */
    public function graph(): array
    {
        $contacts = Contact::query()
            ->where('vault_id', $this->vault->id)
            ->where('is_me', false)
            ->where('is_archived', false)
            ->orderBy('id')
            ->get();

        $scores = $this->scores();
        $answers = $this->howWeMet();
        $groups = $this->groups();

        $people = $contacts->mapWithKeys(fn (Contact $contact): array => [$contact->id => $this->person(
            contact: $contact,
            scores: $scores[$contact->id] ?? [],
            answers: $answers->get($contact->id, []),
            groups: $groups[$contact->id] ?? [],
        )])->all();

        return [
            'locale' => str_replace('_', '-', app()->getLocale()),
            'now' => $this->thisMonth(),
            'you' => __('You'),
            'bands' => [
                ['from' => 85, 'label' => __('First people I call')],
                ['from' => 65, 'label' => __('Close')],
                ['from' => 45, 'label' => __('Friend')],
                ['from' => 25, 'label' => __('Friendly')],
                ['from' => 0, 'label' => __('Lost touch or barely known')],
            ],
            'groups' => collect($people)->pluck('groups')->flatten()->unique()->sort()->values()->all(),
            'people' => array_values($this->neverAfterSomebodyTheyIntroduced($people)),
            'links' => $this->links(array_keys($people)),
        ];
    }

    /**
     * @param  list<array{month: string, score: int, estimate: bool}>  $scores
     * @param  array<string, FieldValue>  $answers
     * @param  list<string>  $groups
     * @return array<string, mixed>
     */
    private function person(Contact $contact, array $scores, array $answers, array $groups): array
    {
        $firstScore = $scores[0]['month'] ?? null;
        $day = ($answers[DefaultFieldEnum::MetOn->value] ?? null)?->value_date;
        $year = preg_match(self::YEAR_AT_THE_START, (string) ($answers[DefaultFieldEnum::MetWhere->value] ?? null)?->value_string, $found) === 1 ? $found[1] : null;

        $month = match (true) {
            $day !== null => $day->format('Y-m'),
            $year !== null && $firstScore !== null && str_starts_with($firstScore, $year) => $firstScore,
            $year !== null => sprintf('%s-%02d', $year, self::MIDDLE_MONTH),
            default => $firstScore ?? $this->thisMonth(),
        };

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'shortName' => $contact->nickname ?? $contact->first_name ?? $contact->name,
            'url' => route('contacts.show', ['vault' => $this->vault, 'contact' => $contact]),
            'month' => $month,
            'met' => $day?->format('Y') ?? $year,
            'isDated' => $day !== null || $year !== null,
            'through' => ($answers[DefaultFieldEnum::IntroducedBy->value] ?? null)?->related_contact_id,
            'groups' => $groups,
            'scores' => $scores,
        ];
    }

    /**
     * Nobody can introduce somebody before being met, so a person whose date is not known appears no
     * later than the first person they led to.
     *
     * @param  array<int, array<string, mixed>>  $people
     * @return array<int, array<string, mixed>>
     */
    private function neverAfterSomebodyTheyIntroduced(array $people): array
    {
        foreach ($people as $person) {
            $visited = [];
            $month = $person['month'];
            $through = $person['through'];

            while (isset($people[$through]) && ! isset($visited[$through])) {
                $visited[$through] = true;

                if (! $people[$through]['isDated'] && $people[$through]['month'] > $month) {
                    $people[$through]['month'] = $month;
                }

                $month = min($month, $people[$through]['month']);
                $through = $people[$through]['through'];
            }
        }

        return array_map(fn (array $person): array => [
            ...$person,
            'through' => isset($people[$person['through']]) ? $person['through'] : null,
        ], $people);
    }

    /** @return array<int, list<array{month: string, score: int, estimate: bool}>> */
    private function scores(): array
    {
        $rows = $this->answers([self::CLOSENESS_FROM, self::CLOSENESS_SCORE, self::CLOSENESS_IS_ESTIMATE])->groupBy('field_value_row_id');
        $scores = [];

        foreach ($rows as $values) {
            $row = $values->keyBy(fn (FieldValue $value): string => $value->field->key);
            $from = $row->get(self::CLOSENESS_FROM)?->value_date;
            $score = $row->get(self::CLOSENESS_SCORE)?->value_number;

            if ($from === null || $score === null) {
                continue;
            }

            $scores[$values->first()->valuable_id][$from->format('Y-m-d')] = [
                'month' => $from->format('Y-m'),
                'score' => max(0, min(100, (int) round((float) $score))),
                'estimate' => $row->get(self::CLOSENESS_IS_ESTIMATE)?->value_boolean === true,
            ];
        }

        return array_map(function (array $ofOnePerson): array {
            ksort($ofOnePerson);

            return array_values($ofOnePerson);
        }, $scores);
    }

    /** @return Collection<int, array<string, FieldValue>> */
    private function howWeMet(): Collection
    {
        return $this->answers([DefaultFieldEnum::MetOn->value, DefaultFieldEnum::MetWhere->value, DefaultFieldEnum::IntroducedBy->value])
            ->groupBy('valuable_id')
            ->map(fn (Collection $values): array => $values->keyBy(fn (FieldValue $value): string => $value->field->key)->all());
    }

    /**
     * @param  list<string>  $keys
     * @return Collection<int, FieldValue>
     */
    private function answers(array $keys): Collection
    {
        return FieldValue::query()
            ->where('vault_id', $this->vault->id)
            ->where('valuable_type', new Contact()->getMorphClass())
            ->whereHas('field', fn ($query) => $query->whereIn('key', $keys))
            ->with('field')
            ->get();
    }

    /** @return array<int, list<string>> */
    private function groups(): array
    {
        if (! FlagState::isOn('groups', $this->user->account)) {
            return [];
        }

        $members = GroupMember::query()
            ->whereHas('group', fn ($query) => $query->where('vault_id', $this->vault->id))
            ->with('group')
            ->get();

        $groups = [];

        foreach ($members as $member) {
            $groups[$member->contact_id][] = $member->group->name;
        }

        return array_map(fn (array $names): array => array_values(array_unique($names)), $groups);
    }

    /**
     * @param  list<int>  $contactIds
     * @return list<array{a: int, b: int, label: string}>
     */
    private function links(array $contactIds): array
    {
        return Relationship::query()
            ->where('vault_id', $this->vault->id)
            ->whereIn('contact_a_id', $contactIds)
            ->whereIn('contact_b_id', $contactIds)
            ->with('relationshipType')
            ->get()
            ->map(fn (Relationship $relationship): array => [
                'a' => $relationship->contact_a_id,
                'b' => $relationship->contact_b_id,
                'label' => $relationship->status === RelationshipStatusEnum::Ended
                    ? __(':relationship (ended)', ['relationship' => $relationship->relationshipType->name])
                    : $relationship->relationshipType->name,
            ])
            ->values()
            ->all();
    }

    private function thisMonth(): string
    {
        return CarbonImmutable::now($this->user->timezone)->format('Y-m');
    }
}
