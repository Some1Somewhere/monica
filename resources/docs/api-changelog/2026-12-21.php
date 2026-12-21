<?php

declare(strict_types=1);

return [
    'date' => '2026-12-21',
    'entries' => [
        [
            'id' => 'entities-pointing-at-a-record',
            'kind' => 'Added',
            'group' => 'Kinds of record',
            'title' => 'The records naming another record',
            'summary' => 'Listing the records of a kind takes an optional points_at, the id of another record of the same vault, and then lists only the records naming it in one of their relation fields.',
            'why' => 'A record could be listed by the contact it names, but not by the record it names, so the staff of one venue could not be found without reading every member of staff.',
            'breaking' => false,
            'changes' => [
                ['field' => 'points_at', 'change' => 'Added', 'endpoints' => ['GET /vaults/{vault}/entity-types/{entityType}/entities']],
            ],
        ],
    ],
];
