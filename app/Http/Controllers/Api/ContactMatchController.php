<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\FindContactsByName;
use App\Helpers\ContactListCatalogue;
use App\Helpers\ContactListCells;
use App\Http\Controllers\Controller;
use App\Models\ContactListColumn;
use App\Models\GroupMember;
use App\Models\LifeEvent;
use App\Models\Vault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactMatchController extends Controller
{
    public const int MOST_NAMES = 50;

    public const int SHORTEST_NAME = 2;

    public function index(Request $request, string $vault): JsonResponse
    {
        $vault = $this->vault($request, $vault);

        $validated = $request->validate([
            'names' => ['required', 'array', 'min:1', 'max:'.self::MOST_NAMES],
            'names.*' => ['required', 'string', 'min:'.self::SHORTEST_NAME, 'max:255'],
        ]);

        $found = new FindContactsByName(
            user: $request->user(),
            vault: $vault,
            names: array_values($validated['names']),
        )->execute();

        $contacts = collect($found)->pluck('candidates')->flatten(1)->pluck('contact')->unique('id')->values()->all();
        $columns = new ContactListCatalogue($vault->account)->shownColumnsOf($vault);
        $cells = new ContactListCells(
            user: $request->user(),
            vault: $vault,
            columns: $columns,
            contacts: $contacts,
        );

        return response()->json([
            'data' => array_map(fn (array $entry): array => [
                'name' => $entry['name'],
                'candidates' => array_map(fn (array $candidate): array => [
                    'id' => $candidate['contact']->uuid,
                    'name' => $candidate['contact']->name,
                    'nickname' => $candidate['contact']->nickname,
                    'score' => $candidate['score'],
                    'is_partial' => $candidate['contact']->is_partial,
                    'is_archived' => $candidate['contact']->is_archived,
                    'groups' => $candidate['contact']->groupMembers
                        ->map(fn (GroupMember $member): array => ['id' => $member->group->uuid, 'name' => $member->group->name])
                        ->values()
                        ->all(),
                    'last_life_event' => $this->lifeEvent($candidate['last_life_event']),
                    'columns' => array_map(fn (ContactListColumn $column, array $values): array => [
                        'source' => $column->source->value,
                        'section' => $column->section?->uuid,
                        'field_key' => $column->field_key,
                        'values' => $values,
                    ], $columns, $cells->for($candidate['contact'])),
                    'links' => [
                        'web' => route('contacts.show', [$candidate['contact']->vault, $candidate['contact']]),
                    ],
                ], $entry['candidates']),
            ], $found),
        ]);
    }

    /** @return array{id: string, type: string, happened_on: string, date_precision: string}|null */
    private function lifeEvent(?LifeEvent $lifeEvent): ?array
    {
        if (! $lifeEvent instanceof LifeEvent) {
            return null;
        }

        return [
            'id' => $lifeEvent->uuid,
            'type' => $lifeEvent->lifeEventType->name,
            'happened_on' => $lifeEvent->happened_on->format('Y-m-d'),
            'date_precision' => $lifeEvent->date_precision->value,
        ];
    }

    private function vault(Request $request, string $address): Vault
    {
        return $request->user()->account->vaults()
            ->addressedBy($address)
            ->firstOrFail();
    }
}
