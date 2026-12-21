<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\FindContactsByName;
use App\Http\Controllers\Api\ContactMatchController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Find, for several names at once, the people of a vault each name most likely means, typing mistakes, short forms and missing family names tolerated. Each name asked comes back in the order asked with up to '.FindContactsByName::MOST_CANDIDATES.' candidates, best match first, or none. A candidate carries what tells two people apart: nickname, groups, latest life event and the columns the vault shows in its list. Use it before creating people, and confirm who is meant when a name has several candidates.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class FindContacts extends Tool
{
    use MirrorsAnApiCapability;

    protected string $mirrors = 'api.v1.contactMatches';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'vault' => ['required', 'string'],
        ]);

        $vault = $this->vault($request, $validated['vault']);

        return $this->answerThroughApi($request, $vault->uuid);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'vault' => $schema->string()->description('The id of the vault, as list-vaults gives it.')->required(),
            'names' => $schema->array()->items($schema->string())->description('The names to look up, '.ContactMatchController::MOST_NAMES.' at most, each at least '.ContactMatchController::SHORTEST_NAME.' characters: a first name alone, or a first and a family name.')->required(),
        ];
    }
}
