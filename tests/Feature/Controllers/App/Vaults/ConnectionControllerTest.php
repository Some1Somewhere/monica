<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Vaults;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConnectionControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_connections_of_the_vault(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['vault_id' => $vault->id, 'account_id' => $user->account_id, 'first_name' => 'Pam', 'last_name' => 'Beesly']);

        $this->actingAs($user)->get(route('connections.index', $vault))
            ->assertOk()
            ->assertSee('Connections')
            ->assertSee('x-data="connectionsGraph(', false)
            ->assertSee('Pam Beesly');
    }

    #[Test]
    public function it_says_when_there_is_nobody_to_show(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);

        $this->actingAs($user)->get(route('connections.index', $vault))
            ->assertOk()
            ->assertSee('Nobody to show yet');
    }
}
