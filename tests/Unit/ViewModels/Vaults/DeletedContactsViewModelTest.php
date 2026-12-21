<?php

declare(strict_types=1);

namespace Tests\Unit\ViewModels\Vaults;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use App\ViewModels\Vaults\DeletedContactsViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DeletedContactsViewModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_the_deleted_people_of_its_vault_most_recently_deleted_first(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Creed', 'last_name' => 'Bratton', 'deleted_at' => now()->subDays(3)]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Roy', 'last_name' => 'Anderson', 'deleted_at' => now()->subDay()]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Pam', 'last_name' => 'Beesly']);

        $rows = new DeletedContactsViewModel(user: $user, vault: $vault)->rows();

        $this->assertSame(['Roy Anderson', 'Creed Bratton'], array_column($rows, 'name'));
        $this->assertSame('Deleted 1 day ago', $rows[0]['deleted']);
        $this->assertNull($rows[0]['refusal']);
    }

    #[Test]
    public function it_leaves_out_the_deleted_people_of_another_vault(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $elsewhere = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $elsewhere->id, 'deleted_at' => now()]);

        $rows = new DeletedContactsViewModel(user: $user, vault: $vault)->rows();

        $this->assertSame([], $rows);
    }

    #[Test]
    public function it_says_why_a_person_cannot_come_back(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $holly = Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'deleted_at' => now()]);
        $holly->structureVersion->structure->owner->delete();

        $rows = new DeletedContactsViewModel(user: $user, vault: $vault)->rows();

        $this->assertSame('The template this person was drawn with is deleted, so they cannot come back.', $rows[0]['refusal']);
    }
}
