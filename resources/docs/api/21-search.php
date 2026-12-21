<?php

declare(strict_types=1);

$vaultSlug = 'dunder-mifflin';
$application = rtrim((string) config('app.url'), '/');

return [
    'name' => 'Search',
    'description' => 'Find the people, entities and life events that hold the words you type, anywhere in what is written on them.',
    'sections' => [
        [
            'id' => 'search-index',
            'title' => 'Search a vault',
            'label' => 'Search a vault',
            'method' => 'GET',
            'path' => '/vaults/{vault}/search',
            'examplePath' => '/vaults/'.$vaultSlug.'/search',
            'description' => 'Search the records of one of your vaults, or of all of them, for every word you type.',
            'body' => [
                'A record is found when it holds every word, in any order, in its name, in any value written on it, or in the name of somebody linked to it: who took part in a life event, or who a contact has a relationship with. Case and accents are ignored, and a typing mistake is tolerated.',
                'Results come in groups, the way the product lists them: people, each entity type, then life events. Within a group, a record whose name holds the words comes before one where they are only in its values, and that one before a record found only through somebody linked to it.',
                'A value of a field marked sensitive is searched only with a key holding the sensitive-fields scope. Any other key never finds a record through such a value.',
                'Search needs the search engine of the instance. While it cannot be reached, the endpoint answers 503 and nothing else is affected.',
            ],
            'rateLimit' => 'Sixty requests per minute, per token.',
            'pathParams' => [
                ['name' => 'vault', 'type' => 'string', 'required' => true, 'description' => 'The vault to search, named either by the readable name it reports as slug or by its id. Both answer.'],
            ],
            'queryParams' => [
                ['name' => 'query', 'type' => 'string', 'required' => true, 'description' => 'The words to find, at least two characters and at most 255.', 'example' => 'farms'],
                ['name' => 'scope', 'type' => 'string', 'required' => false, 'default' => 'vault', 'description' => 'vault to search the vault named in the path, account to search every vault of the account.'],
                ['name' => 'group', 'type' => 'string', 'required' => false, 'description' => 'One group only, by the key a previous answer gave it, to page through it.'],
                ['name' => 'page', 'type' => 'integer', 'required' => false, 'default' => '1', 'description' => 'The page of the group asked for.', 'example' => 2],
                ['name' => 'per_page', 'type' => 'integer', 'required' => false, 'default' => '25', 'description' => 'How many results per group, at most 100.', 'example' => 10],
            ],
            'returnFields' => [
                ['name' => 'data', 'type' => 'array', 'description' => 'The groups holding at least one result, in the order the product shows them.'],
                ['name' => 'data[]', 'type' => 'object', 'description' => 'One group.'],
                ['name' => 'data[].group', 'type' => 'string', 'description' => 'The key of the group: people, life-events, or entity-type- followed by the entity type.'],
                ['name' => 'data[].label', 'type' => 'string', 'description' => 'The name of the group, in the language of the account.'],
                ['name' => 'data[].total', 'type' => 'integer', 'description' => 'How many records the group holds in all.'],
                ['name' => 'data[].next_page', 'type' => 'integer', 'description' => 'The page to ask for next, with group, or null on the last page.'],
                ['name' => 'data[].results', 'type' => 'array', 'description' => 'The records of the group on this page, best match first.'],
                ['name' => 'data[].results[]', 'type' => 'object', 'description' => 'One record.'],
                ['name' => 'data[].results[].type', 'type' => 'string', 'description' => 'contact, entity or life_event.'],
                ['name' => 'data[].results[].id', 'type' => 'uuid', 'description' => 'The id the record answers to on its own endpoints.'],
                ['name' => 'data[].results[].name', 'type' => 'string', 'description' => 'The name the record is listed under.'],
                ['name' => 'data[].results[].vault', 'type' => 'object', 'description' => 'The vault the record lives in.'],
                ['name' => 'data[].results[].vault.id', 'type' => 'uuid', 'description' => 'The id of the vault.'],
                ['name' => 'data[].results[].vault.name', 'type' => 'string', 'description' => 'The name of the vault.'],
                ['name' => 'data[].results[].archived', 'type' => 'boolean', 'description' => 'Whether the record is archived.'],
                ['name' => 'data[].results[].date', 'type' => 'string', 'description' => 'For a life event, the day it happened, else null.'],
                ['name' => 'data[].results[].matched', 'type' => 'object', 'description' => 'Where the words were found: the label of the value and its text, or null when the name holds them. The text of a sensitive value is always null.'],
                ['name' => 'data[].results[].matched.label', 'type' => 'string', 'description' => 'The label of the value, or of the link, the words were found in.'],
                ['name' => 'data[].results[].matched.excerpt', 'type' => 'string', 'description' => 'The text of that value, or null for a sensitive value or a link.'],
                ['name' => 'meta', 'type' => 'object', 'description' => 'What was asked.'],
                ['name' => 'meta.query', 'type' => 'string', 'description' => 'The words searched.'],
                ['name' => 'meta.scope', 'type' => 'string', 'description' => 'vault or account.'],
            ],
            'returns' => 'The groups of records found. A vault belonging to somebody else answers 404, a query under two characters 422, and an unreachable search engine 503.',
            'response' => [
                'data' => [
                    [
                        'group' => 'people',
                        'label' => 'People',
                        'total' => 1,
                        'next_page' => null,
                        'results' => [
                            [
                                'type' => 'contact',
                                'id' => '9f1c3a2e-7b4d-4c1a-8e2f-5d6b7a8c9e01',
                                'name' => 'Dwight Schrute',
                                'vault' => ['id' => '2c7e9b14-1f3a-4d5e-9a8b-6c4d3e2f1a07', 'name' => 'Dunder Mifflin'],
                                'archived' => false,
                                'date' => null,
                                'matched' => ['label' => 'Employer', 'excerpt' => 'Schrute Farms'],
                            ],
                        ],
                    ],
                ],
                'meta' => ['query' => 'farms', 'scope' => 'vault'],
            ],
        ],
        [
            'id' => 'contact-matches-index',
            'title' => 'Find people by name',
            'label' => 'Find people by name',
            'method' => 'GET',
            'path' => '/vaults/{vault}/contact-matches',
            'examplePath' => '/vaults/'.$vaultSlug.'/contact-matches',
            'description' => 'Look up several names at once in one of your vaults, and get for each name the people it most likely means, best match first.',
            'body' => [
                'This is the call to make before adding people you met, to learn which of them the vault already holds, without reading every page of the list of contacts.',
                'A name matches a person when its words are alike enough to the words of the names the person goes by: their first, middle and family names, their nickname, their maiden name and the other ways their name is written. A typing mistake is tolerated, a first name finds every name it begins, and a family name the person was recorded without costs nothing, so Pam Beesly finds a contact named only Pam. Case and accents are ignored.',
                'Each name comes back in the order it was asked, with at most five candidates, or none when nobody matches. A candidate carries what tells two people of the same name apart: their nickname, the groups they are in, the latest life event they took part in, and the columns the people screen of this vault shows beside the name. Deleted contacts are never candidates. The value of a field marked sensitive is never shown in a column.',
            ],
            'rateLimit' => 'Sixty requests per minute, per user, shared by every key and device.',
            'pathParams' => [
                ['name' => 'vault', 'type' => 'string', 'required' => true, 'description' => 'The vault to look in, named either by the readable name it reports as slug or by its id. Both answer.'],
            ],
            'queryParams' => [
                ['name' => 'names[]', 'type' => 'string', 'required' => true, 'description' => 'One name to look up, between two and 255 characters. Repeat it for every name, from one to 50.', 'example' => 'Dwigt Schrute'],
            ],
            'returnFields' => [
                ['name' => 'data', 'type' => 'array', 'description' => 'One entry per name asked, in the order asked.'],
                ['name' => 'data[]', 'type' => 'object', 'description' => 'One name.'],
                ['name' => 'data[].name', 'type' => 'string', 'description' => 'The name as it was asked.'],
                ['name' => 'data[].candidates', 'type' => 'array', 'description' => 'The people the name most likely means, best match first, five at most. Empty when nobody matches.'],
                ['name' => 'data[].candidates[]', 'type' => 'object', 'description' => 'One person.'],
                ['name' => 'data[].candidates[].id', 'type' => 'uuid', 'description' => 'The id the contact answers to on its own endpoints.'],
                ['name' => 'data[].candidates[].name', 'type' => 'string', 'description' => 'The name the contact is listed under.'],
                ['name' => 'data[].candidates[].nickname', 'type' => 'string', 'description' => 'The nickname of the contact, or null.'],
                ['name' => 'data[].candidates[].score', 'type' => 'integer', 'description' => 'How alike the name asked and the names of the contact are, from 60 to 100. A higher score is a closer match.'],
                ['name' => 'data[].candidates[].is_partial', 'type' => 'boolean', 'description' => 'Whether the contact is partial: somebody mentioned in a relationship, reduced to a name.'],
                ['name' => 'data[].candidates[].is_archived', 'type' => 'boolean', 'description' => 'Whether the contact is archived.'],
                ['name' => 'data[].candidates[].groups', 'type' => 'array', 'description' => 'The groups the contact is in now. A group they left is not listed.'],
                ['name' => 'data[].candidates[].groups[]', 'type' => 'object', 'description' => 'One group.'],
                ['name' => 'data[].candidates[].groups[].id', 'type' => 'uuid', 'description' => 'The id of the group.'],
                ['name' => 'data[].candidates[].groups[].name', 'type' => 'string', 'description' => 'The name of the group.'],
                ['name' => 'data[].candidates[].last_life_event', 'type' => 'object', 'description' => 'The latest life event the contact took part in that has already happened, or null.'],
                ['name' => 'data[].candidates[].last_life_event.id', 'type' => 'uuid', 'description' => 'The id of the life event.'],
                ['name' => 'data[].candidates[].last_life_event.type', 'type' => 'string', 'description' => 'The name of its life event type.'],
                ['name' => 'data[].candidates[].last_life_event.happened_on', 'type' => 'string', 'description' => 'The day it happened, as YYYY-MM-DD.'],
                ['name' => 'data[].candidates[].last_life_event.date_precision', 'type' => 'string', 'description' => 'How much of that date is known: day, month, year or unknown.'],
                ['name' => 'data[].candidates[].columns', 'type' => 'array', 'description' => 'What the people screen of this vault shows beside the name, in its order, as listing contacts gives it.'],
                ['name' => 'data[].candidates[].columns[]', 'type' => 'object', 'description' => 'One column.'],
                ['name' => 'data[].candidates[].columns[].source', 'type' => 'string', 'description' => 'What the column shows.'],
                ['name' => 'data[].candidates[].columns[].section', 'type' => 'uuid', 'description' => 'For a field of a template, the section holding it, or null.'],
                ['name' => 'data[].candidates[].columns[].field_key', 'type' => 'string', 'description' => 'For a field of a template, its key inside the section, or null.'],
                ['name' => 'data[].candidates[].columns[].values', 'type' => 'array', 'description' => 'What this person holds in the column, written the way the screen writes it. Empty when they hold nothing.'],
                ['name' => 'data[].candidates[].columns[].values[]', 'type' => 'string', 'description' => 'One value.'],
                ['name' => 'data[].candidates[].links', 'type' => 'object', 'description' => 'Where the contact can be opened.'],
                ['name' => 'data[].candidates[].links.web', 'type' => 'string', 'description' => 'The page of the contact in the application, which opens for somebody signed in rather than for a key. It is the link to give a person.'],
            ],
            'returns' => 'The candidates of every name asked. A vault belonging to somebody else answers 404, and a list of names that is missing, longer than 50, or holds a name under two characters answers 422.',
            'response' => [
                'data' => [
                    [
                        'name' => 'Dwigt Schrute',
                        'candidates' => [
                            [
                                'id' => '9f1c3a2e-7b4d-4c1a-8e2f-5d6b7a8c9e01',
                                'name' => 'Dwight Schrute',
                                'nickname' => 'Mose',
                                'score' => 93,
                                'is_partial' => false,
                                'is_archived' => false,
                                'groups' => [
                                    ['id' => '5b8e2d71-3c9a-4f06-8e1b-7a2d4c6f9e30', 'name' => 'Schrute farm'],
                                ],
                                'last_life_event' => [
                                    'id' => '3e7a9c15-6b2d-4f80-a1c4-9d5e2b7f0a68',
                                    'type' => 'Met for coffee',
                                    'happened_on' => '2026-11-14',
                                    'date_precision' => 'day',
                                ],
                                'columns' => [
                                    ['source' => 'nickname', 'section' => null, 'field_key' => null, 'values' => ['Mose']],
                                ],
                                'links' => [
                                    'web' => $application.'/vaults/'.$vaultSlug.'/contacts/dwight-schrute',
                                ],
                            ],
                        ],
                    ],
                    [
                        'name' => 'Toby',
                        'candidates' => [],
                    ],
                ],
            ],
        ],
    ],
];
