<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Api;

use App\Models\Contact;
use App\Models\ContactMerge;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactRestorationControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_restores_a_deleted_contact(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $creed = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Creed', 'last_name' => 'Bratton']);
        $creed->delete();

        Sanctum::actingAs($user);

        $response = $this->json('PUT', "/api/v1/vaults/{$vault->uuid}/contacts/{$creed->uuid}/restoration");

        $response->assertOk();
        $response->assertJsonPath('data.id', $creed->uuid);
        $response->assertJsonPath('data.attributes.name', 'Creed Bratton');
        $this->assertNotSoftDeleted($creed);
    }

    #[Test]
    public function it_refuses_a_contact_absorbed_by_a_merge(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $jim = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $bigTuna = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        ContactMerge::factory()->create(['kept_contact_id' => $jim->id, 'merged_contact_id' => $bigTuna->id]);
        $bigTuna->delete();

        Sanctum::actingAs($user);

        $this->json('PUT', "/api/v1/vaults/{$vault->uuid}/contacts/{$bigTuna->uuid}/restoration")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact' => 'This person was merged into another contact. Undo the merge to bring them back.']);
    }

    #[Test]
    public function it_does_not_find_a_contact_that_is_not_deleted(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $pam = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        Sanctum::actingAs($user);

        $this->json('PUT', "/api/v1/vaults/{$vault->uuid}/contacts/{$pam->uuid}/restoration")->assertNotFound();
    }

    #[Test]
    public function it_does_not_find_a_deleted_contact_of_another_account(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $toby = Contact::factory()->create(['deleted_at' => now()]);

        Sanctum::actingAs($user);

        $this->json('PUT', "/api/v1/vaults/{$vault->uuid}/contacts/{$toby->uuid}/restoration")->assertNotFound();
    }
}
