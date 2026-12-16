<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\Contact;
use App\Models\FieldValue;
use App\Models\Vault;

class ClosenessScores
{
    public const string FROM = 'closeness_from';

    public const string SCORE = 'closeness_score';

    public const string IS_ESTIMATE = 'closeness_is_estimate';

    /** @return array<int, list<array{month: string, score: int, estimate: bool}>> */
    public static function inVault(Vault $vault): array
    {
        $rows = FieldValue::query()
            ->where('vault_id', $vault->id)
            ->where('valuable_type', new Contact()->getMorphClass())
            ->whereHas('field', fn ($query) => $query->whereIn('key', [self::FROM, self::SCORE, self::IS_ESTIMATE]))
            ->with('field')
            ->get()
            ->groupBy('field_value_row_id');

        $scores = [];

        foreach ($rows as $values) {
            $row = $values->keyBy(fn (FieldValue $value): string => $value->field->key);
            $from = $row->get(self::FROM)?->value_date;
            $score = $row->get(self::SCORE)?->value_number;

            if ($from === null || $score === null) {
                continue;
            }

            $scores[$values->first()->valuable_id][$from->format('Y-m-d')] = [
                'month' => $from->format('Y-m'),
                'score' => max(0, min(100, (int) round((float) $score))),
                'estimate' => $row->get(self::IS_ESTIMATE)?->value_boolean === true,
            ];
        }

        return array_map(function (array $ofOnePerson): array {
            ksort($ofOnePerson);

            return array_values($ofOnePerson);
        }, $scores);
    }
}
