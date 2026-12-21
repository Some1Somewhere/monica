<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\DestroyContact;
use App\Actions\RestoreContact;
use App\Enums\ReminderInactiveReasonEnum;
use App\Enums\UserActionEnum;
use App\Jobs\LogUserAction;
use App\Models\Contact;
use App\Models\ContactMerge;
use App\Models\Reminder;
use App\Models\ShareLink;
use App\Models\StructureVersion;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RestoreContactTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_brings_the_contact_back_and_gives_the_counts_back(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id, 'contact_count' => 0]);
        $version = StructureVersion::factory()->published()->create(['record_count' => 0]);
        $creed = Contact::factory()->create([
            'account_id' => $user->account_id,
            'vault_id' => $vault->id,
            'structure_version_id' => $version->id,
            'first_name' => 'Creed',
            'last_name' => 'Bratton',
        ]);
        $creed->delete();

        new RestoreContact(user: $user, vault: $vault, contact: $creed)->execute();

        $this->assertNotSoftDeleted($creed);
        $this->assertDatabaseHas('vaults', ['id' => $vault->id, 'contact_count' => 1]);
        $this->assertDatabaseHas('structure_versions', ['id' => $version->id, 'record_count' => 1]);

        Queue::assertPushedOn('low', LogUserAction::class, fn (LogUserAction $job): bool => $job->action === UserActionEnum::ContactRestoration
            && $job->parameters === ['name' => 'Creed Bratton']);
    }

    #[Test]
    public function it_undoes_exactly_what_the_deletion_counted(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id, 'contact_count' => 3]);
        $version = StructureVersion::factory()->published()->create(['record_count' => 3]);
        $kevin = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'structure_version_id' => $version->id]);

        new DestroyContact(user: $user, contact: $kevin)->execute();
        new RestoreContact(user: $user, vault: $vault, contact: $kevin->fresh())->execute();

        $this->assertDatabaseHas('vaults', ['id' => $vault->id, 'contact_count' => 3]);
        $this->assertDatabaseHas('structure_versions', ['id' => $version->id, 'record_count' => 3]);
    }

    #[Test]
    public function it_brings_back_a_contact_whose_template_version_moved_on(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $retired = StructureVersion::factory()->retired()->create(['record_count' => 0]);
        $meredith = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'structure_version_id' => $retired->id]);
        $meredith->delete();

        new RestoreContact(user: $user, vault: $vault, contact: $meredith)->execute();

        $this->assertDatabaseHas('contacts', ['id' => $meredith->id, 'structure_version_id' => $retired->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('structure_versions', ['id' => $retired->id, 'record_count' => 1]);
    }

    #[Test]
    public function it_brings_back_the_reminders_its_deletion_stopped_and_leaves_the_share_links_revoked(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $phyllis = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);
        $stopped = Reminder::factory()->manual($phyllis, '2027-12-01')->create();
        $archived = Reminder::factory()->manual($phyllis, '2027-12-02')->inactive(ReminderInactiveReasonEnum::RecordArchived)->create();
        $shareLink = ShareLink::factory()->create([
            'account_id' => $user->account_id,
            'vault_id' => $vault->id,
            'shareable_type' => Contact::class,
            'shareable_id' => $phyllis->id,
        ]);

        new DestroyContact(user: $user, contact: $phyllis)->execute();
        new RestoreContact(user: $user, vault: $vault, contact: $phyllis->fresh())->execute();

        $this->assertDatabaseHas('reminders', ['id' => $stopped->id, 'is_active' => true, 'inactive_reason' => null]);
        $this->assertDatabaseHas('reminders', ['id' => $archived->id, 'is_active' => false, 'inactive_reason' => ReminderInactiveReasonEnum::RecordArchived->value]);
        $this->assertNotNull($shareLink->refresh()->revoked_at);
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

        $this->expectException(AuthorizationException::class);

        new RestoreContact(user: $user, vault: $vault, contact: $bigTuna)->execute();
    }

    #[Test]
    public function it_refuses_a_contact_that_went_with_its_vault(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $ryan = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'deleted_at' => now(), 'deleted_with_vault' => true]);

        $this->expectException(ModelNotFoundException::class);

        new RestoreContact(user: $user, vault: $vault, contact: $ryan)->execute();
    }

    #[Test]
    public function it_refuses_a_contact_that_is_not_deleted(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $oscar = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id]);

        $this->expectException(ModelNotFoundException::class);

        new RestoreContact(user: $user, vault: $vault, contact: $oscar)->execute();
    }

    #[Test]
    public function it_refuses_a_contact_of_another_account(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $toby = Contact::factory()->create();
        $toby->delete();

        $this->expectException(ModelNotFoundException::class);

        new RestoreContact(user: $user, vault: $vault, contact: $toby)->execute();
    }
}
