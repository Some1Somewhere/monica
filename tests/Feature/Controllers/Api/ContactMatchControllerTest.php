<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Api;

use App\Models\Contact;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactMatchControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int|string, mixed> */
    private array $jsonStructure = [
        'data' => [
            '*' => [
                'name',
                'candidates' => [
                    '*' => ['id', 'name', 'nickname', 'score', 'is_partial', 'is_archived', 'groups', 'last_life_event', 'columns', 'links' => ['web']],
                ],
            ],
        ],
    ];

    #[Test]
    public function it_lists_the_candidates_of_each_name_in_the_order_asked(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $dwight = Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Dwight', 'last_name' => 'Schrute', 'nickname' => 'Dwightus']);
        $farm = Group::factory()->create(['vault_id' => $vault->id, 'name' => 'Schrute farm']);
        GroupMember::factory()->create(['group_id' => $farm->id, 'contact_id' => $dwight->id]);
        Sanctum::actingAs($user);

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches", ['names' => ['Toby', 'Dwigt Schrute']])
            ->assertOk()
            ->assertJsonStructure($this->jsonStructure)
            ->assertJsonPath('data.0.name', 'Toby')
            ->assertJsonCount(0, 'data.0.candidates')
            ->assertJsonPath('data.1.name', 'Dwigt Schrute')
            ->assertJsonPath('data.1.candidates.0.id', $dwight->uuid)
            ->assertJsonPath('data.1.candidates.0.nickname', 'Dwightus')
            ->assertJsonPath('data.1.candidates.0.groups.0.name', 'Schrute farm')
            ->assertJsonPath('data.1.candidates.0.last_life_event', null);
    }

    #[Test]
    public function it_leaves_out_the_people_of_another_account(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['first_name' => 'Jan', 'last_name' => 'Levinson']);
        Sanctum::actingAs($user);

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches", ['names' => ['Jan Levinson']])
            ->assertOk()
            ->assertJsonCount(0, 'data.0.candidates');
    }

    #[Test]
    public function it_returns_not_found_for_a_vault_of_another_account(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $vault = Vault::factory()->create();

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches", ['names' => ['Jan']])
            ->assertNotFound();
    }

    #[Test]
    public function it_validates_the_names(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Sanctum::actingAs($user);

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['names']);

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches", ['names' => ['J']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['names.0']);

        $this->json('GET', "/api/v1/vaults/{$vault->uuid}/contact-matches", ['names' => array_fill(0, 51, 'Kevin')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['names']);
    }
}
