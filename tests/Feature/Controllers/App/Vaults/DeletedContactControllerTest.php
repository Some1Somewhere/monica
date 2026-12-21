<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Vaults;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DeletedContactControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_deleted_people_of_a_vault(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['account_id' => $user->account_id, 'vault_id' => $vault->id, 'first_name' => 'Creed', 'last_name' => 'Bratton', 'deleted_at' => now()]);

        $this->actingAs($user)->get(route('contacts.deleted.index', $vault))
            ->assertOk()
            ->assertSee('Deleted people');
    }
}
