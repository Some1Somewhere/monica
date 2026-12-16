<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Vaults;

use App\Actions\CreateAccount;
use App\Models\Contact;
use App\Models\LifeEvent;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReachOutControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Vault $vault;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new CreateAccount(firstName: 'Michael', lastName: 'Scott', email: 'michael.scott@dundermifflin.com')->execute();
        $this->user->markEmailAsVerified();
        $this->vault = $this->user->account->vaults()->sole();
        Queue::fake();
    }

    #[Test]
    public function it_shows_who_to_reach_out_to(): void
    {
        $this->actingAs($this->user)->get(route('reachOut.index', $this->vault))
            ->assertOk()
            ->assertSee('Nobody is waiting');
    }

    #[Test]
    public function it_logs_a_call_of_today(): void
    {
        $contact = Contact::factory()->create(['account_id' => $this->user->account_id, 'vault_id' => $this->vault->id]);

        $this->actingAs($this->user)->post(route('reachOut.create', ['vault' => $this->vault, 'contact' => $contact]), ['about' => 'The paper sale'])
            ->assertRedirect(route('reachOut.index', $this->vault))
            ->assertSessionHas('status', "The call with {$contact->name} is logged.");

        $this->assertSame('The paper sale', LifeEvent::query()->sole()->narrative);
        $this->assertNotNull($contact->refresh()->last_interaction_at);
    }

    #[Test]
    public function it_refuses_a_text_that_is_too_long(): void
    {
        $contact = Contact::factory()->create(['account_id' => $this->user->account_id, 'vault_id' => $this->vault->id]);

        $this->actingAs($this->user)->post(route('reachOut.create', ['vault' => $this->vault, 'contact' => $contact]), ['about' => str_repeat('a', 1001)])
            ->assertSessionHasErrors('about');
    }

    #[Test]
    public function it_does_not_find_a_contact_of_another_vault(): void
    {
        $contact = Contact::factory()->create([
            'account_id' => $this->user->account_id,
            'vault_id' => Vault::factory()->create(['account_id' => $this->user->account_id])->id,
        ]);

        $this->actingAs($this->user)->post(route('reachOut.create', ['vault' => $this->vault, 'contact' => $contact]))->assertNotFound();
    }
}
