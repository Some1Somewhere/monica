<?php

declare(strict_types=1);

return [
    'date' => '2026-12-21',
    'entries' => [
        [
            'id' => 'contact-section-append-rows',
            'kind' => 'Added',
            'group' => 'Contacts',
            'title' => 'Add rows to a section without sending the others back',
            'summary' => 'Saving a section of a contact takes an optional mode. append adds the rows sent to their repeating fields, such as a note or a phone number, and leaves every row and value the contact holds as it is. replace, the default, keeps the behaviour of before.',
            'why' => 'A repeating field keeps only the rows sent back, so adding one note meant reading every note and sending them all again, and a call sending only the new note deleted the others.',
            'breaking' => false,
            'changes' => [
                ['field' => 'mode', 'change' => 'Added', 'endpoints' => ['PUT /vaults/{vault}/contacts/{contact}/sections/{section}']],
            ],
        ],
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
        [
            'id' => 'vault-entity-template',
            'kind' => 'Added',
            'group' => 'Vaults',
            'title' => 'Choose what new records of a kind start from in a vault',
            'summary' => 'Updating a vault takes an optional entity_structure_version_id, the published version of a template for a kind of record. New records of that kind in the vault start from it, and the vault starts keeping that kind.',
            'why' => 'A kind of record created through the API had no way into a vault, so no record of it could be created.',
            'breaking' => false,
            'changes' => [
                ['field' => 'entity_structure_version_id', 'change' => 'Added', 'endpoints' => ['PUT /vaults/{vault}']],
            ],
        ],
        [
            'id' => 'contact-similar-name-refused',
            'kind' => 'Changed',
            'group' => 'Contacts',
            'title' => 'Creating a contact refuses a name close to an existing one',
            'summary' => 'Creating a contact whose name is close to that of somebody already in the vault answers 422 on first_name, naming each similar contact with its id. Send the new allows_similar_name as true to create the contact anyway.',
            'why' => 'Assistants created a second contact for somebody already written down under a shorter or slightly different name, such as Meridith for Meredith Palmer.',
            'breaking' => true,
            'impact' => 'An integration creating a contact whose name is close to an existing one gets 422. Use the existing contact, or send allows_similar_name as true.',
            'changes' => [
                ['field' => 'allows_similar_name', 'change' => 'Added', 'endpoints' => ['POST /vaults/{vault}/contacts']],
            ],
        ],
        [
            'id' => 'contact-matches',
            'kind' => 'Added',
            'group' => 'Search',
            'title' => 'Find people by name, several names at once',
            'summary' => 'A new endpoint takes up to 50 names and answers, for each one in the order asked, the people of the vault it most likely means, best match first. A typing mistake, a short form and a missing family name are tolerated, and each candidate carries its nickname, its groups, its latest life event and the columns of the people screen.',
            'why' => 'Checking whether a list of people already exists meant one search per name or reading every page of the list of contacts, and a bare first name gave nothing to tell two people of that name apart.',
            'breaking' => false,
            'changes' => [
                ['field' => 'names', 'change' => 'Added', 'endpoints' => ['GET /vaults/{vault}/contact-matches']],
            ],
        ],
        [
            'id' => 'restore-deleted-contacts',
            'kind' => 'Added',
            'group' => 'Contacts',
            'title' => 'List and restore deleted contacts',
            'summary' => 'Two endpoints list the contacts deleted from a vault and bring one back, with the reminders its deletion stopped.',
            'why' => 'Deleting a contact was soft, but nothing could bring one back, so a contact deleted by mistake stayed out of reach.',
            'breaking' => false,
            'changes' => [
                ['field' => 'deleted contacts', 'change' => 'Added', 'endpoints' => ['GET /vaults/{vault}/contacts/deleted']],
                ['field' => 'restoration', 'change' => 'Added', 'endpoints' => ['PUT /vaults/{vault}/contacts/{contact}/restoration']],
            ],
        ],
    ],
];
