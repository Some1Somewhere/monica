<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the records of one entity type in one vault, such as the animals, a page at a time, by name, each with its values, or only those naming one record.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ListEntities extends Tool
{
    use MirrorsAnApiCapability;

    protected string $mirrors = 'api.v1.entities';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'vault' => ['required', 'string'],
            'entity_type' => ['required', 'string'],
            'points_at' => ['nullable', 'string'],
        ]);

        $vault = $this->vault($request, $validated['vault']);
        $entityType = $this->entityType($request, $validated['entity_type']);

        if (filled($validated['points_at'] ?? null)) {
            $this->entity($vault, $validated['points_at']);
        }

        return $this->answerThroughApi($request, $vault->uuid, $entityType->uuid);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        $default = (int) config('monica.api_default_items_per_page');
        $maximum = (int) config('monica.api_maximum_items_per_page');

        return [
            'vault' => $schema->string()->description('The id of the vault, as list-vaults gives it.')->required(),
            'entity_type' => $schema->string()->description('The id of the entity type, as list-entity-types gives it.')->required(),
            'points_at' => $schema->string()->description('Only the records whose relation field names this record, as list-entities gives its id: the staff of one venue, for instance.'),
            'page' => $schema->integer()->description('The page to read, starting at 1.'),
            'per_page' => $schema->integer()->description("How many records a page holds: {$default} unless asked, {$maximum} at most."),
        ];
    }
}
