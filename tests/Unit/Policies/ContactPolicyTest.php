<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Contact;
use App\Models\ContactMerge;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactPolicyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_allows_another_contact_below_the_ceiling(): void
    {
        config(['monica.free_contact_limit' => 2]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertTrue(Gate::forUser($user)->allows('create', Contact::class));
    }

    #[Test]
    public function it_refuses_another_contact_at_the_ceiling(): void
    {
        config(['monica.free_contact_limit' => 1]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $response = Gate::forUser($user)->inspect('create', Contact::class);

        $this->assertTrue($response->denied());
    }

    #[Test]
    public function it_allows_another_contact_when_the_instance_meters_nobody(): void
    {
        config(['monica.self_hosted' => true, 'monica.free_contact_limit' => 1]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertTrue(Gate::forUser($user)->allows('create', Contact::class));
    }

    #[Test]
    public function it_refuses_deleting_the_contact_representing_the_account_holder(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $me = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'is_me' => true]);

        $response = Gate::forUser($user)->inspect('delete', $me);

        $this->assertTrue($response->denied());
    }

    #[Test]
    public function it_allows_deleting_any_other_contact(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $dwight = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertTrue(Gate::forUser($user)->allows('delete', $dwight));
    }

    #[Test]
    public function it_refuses_when_nobody_is_signed_in(): void
    {
        config(['monica.self_hosted' => true]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $dwight = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertFalse(Gate::forUser(null)->allows('create', Contact::class));
        $this->assertFalse(Gate::forUser(null)->allows('delete', $dwight));
    }

    #[Test]
    public function it_allows_making_any_other_contact_partial(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $toby = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertTrue(Gate::forUser($user)->allows('demote', $toby));
    }

    #[Test]
    public function it_refuses_making_the_contact_representing_the_account_holder_partial(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $me = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'is_me' => true]);

        $response = Gate::forUser($user)->inspect('demote', $me);

        $this->assertTrue($response->denied());
    }

    #[Test]
    public function it_refuses_making_an_archived_contact_partial(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $toby = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'is_archived' => true]);

        $this->assertTrue(Gate::forUser($user)->inspect('demote', $toby)->denied());
    }

    #[Test]
    public function it_refuses_making_a_contact_partial_when_nobody_is_signed_in(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $toby = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->assertFalse(Gate::forUser(null)->allows('demote', $toby));
    }

    #[Test]
    public function it_allows_restoring_a_deleted_contact(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $creed = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $creed->delete();

        $this->assertTrue(Gate::forUser($user)->allows('restore', $creed));
    }

    #[Test]
    public function it_refuses_restoring_a_contact_absorbed_by_a_merge_that_stands(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $jim = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $bigTuna = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        ContactMerge::factory()->create(['kept_contact_id' => $jim->id, 'merged_contact_id' => $bigTuna->id]);
        $bigTuna->delete();

        $response = Gate::forUser($user)->inspect('restore', $bigTuna);

        $this->assertTrue($response->denied());
        $this->assertSame('This person was merged into another contact. Undo the merge to bring them back.', $response->message());
    }

    #[Test]
    public function it_allows_restoring_a_contact_whose_merge_was_undone(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $jim = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $bigTuna = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        ContactMerge::factory()->undoneBy($user)->create(['kept_contact_id' => $jim->id, 'merged_contact_id' => $bigTuna->id]);
        $bigTuna->delete();

        $this->assertTrue(Gate::forUser($user)->allows('restore', $bigTuna));
    }

    #[Test]
    public function it_refuses_restoring_a_contact_whose_template_is_deleted(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $holly = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $holly->delete();
        $holly->structureVersion->structure->owner->delete();

        $response = Gate::forUser($user)->inspect('restore', $holly->fresh());

        $this->assertTrue($response->denied());
        $this->assertSame('The template this person was drawn with is deleted, so they cannot come back.', $response->message());
    }

    #[Test]
    public function it_refuses_restoring_a_contact_past_the_ceiling(): void
    {
        config(['monica.free_contact_limit' => 1]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $roy = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $roy->delete();

        $this->assertTrue(Gate::forUser($user)->inspect('restore', $roy)->denied());
    }

    #[Test]
    public function it_allows_restoring_a_partial_contact_past_the_ceiling(): void
    {
        config(['monica.free_contact_limit' => 1]);

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $astrid = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'is_partial' => true]);
        $astrid->delete();

        $this->assertTrue(Gate::forUser($user)->allows('restore', $astrid));
    }

    #[Test]
    public function it_refuses_restoring_a_contact_when_nobody_is_signed_in(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $creed = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $creed->delete();

        $this->assertFalse(Gate::forUser(null)->allows('restore', $creed));
    }
}
