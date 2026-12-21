<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Vaults;

use App\Models\Contact;
use App\Models\ContactMerge;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactRestorationControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_brings_a_deleted_contact_back(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $creed = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Creed', 'last_name' => 'Bratton']);
        $creed->delete();

        $this->actingAs($user)->put(route('contacts.restoration.update', ['vault' => $vault, 'contactUuid' => $creed->uuid]))
            ->assertRedirect(route('contacts.show', ['vault' => $vault, 'contact' => $creed]))
            ->assertSessionHas('status', 'Creed Bratton is back.');

        $this->assertNotSoftDeleted($creed);
    }

    #[Test]
    public function it_says_why_a_contact_cannot_come_back(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $jim = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $bigTuna = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        ContactMerge::factory()->create(['kept_contact_id' => $jim->id, 'merged_contact_id' => $bigTuna->id]);
        $bigTuna->delete();

        $this->actingAs($user)->put(route('contacts.restoration.update', ['vault' => $vault, 'contactUuid' => $bigTuna->uuid]))
            ->assertRedirect(route('contacts.deleted.index', $vault))
            ->assertSessionHas('error', 'This person was merged into another contact. Undo the merge to bring them back.');
    }

    #[Test]
    public function it_does_not_find_a_deleted_contact_of_another_vault(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $creed = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => Vault::factory()->create(['account_id' => $user->account_id])->id]);
        $creed->delete();

        $this->actingAs($user)->put(route('contacts.restoration.update', ['vault' => $vault, 'contactUuid' => $creed->uuid]))->assertNotFound();
    }
}
