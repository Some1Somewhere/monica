<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\FindContactsByName;
use App\Models\Contact;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LifeEvent;
use App\Models\LifeEventParticipant;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FindContactsByNameTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_answers_each_name_in_the_order_asked(): void
    {
        [$user, $vault] = $this->office();
        $michael = $this->person($vault, 'Michael', 'Scott');
        $dwight = $this->person($vault, 'Dwight', 'Schrute');

        $found = $this->find($user, $vault, ['Dwight', 'Toby Flenderson', 'Michael Scott']);

        $this->assertSame(['Dwight', 'Toby Flenderson', 'Michael Scott'], array_column($found, 'name'));
        $this->assertSame([$dwight->id], $this->ids($found[0]));
        $this->assertSame([], $this->ids($found[1]));
        $this->assertSame([$michael->id], $this->ids($found[2]));
        $this->assertSame(100, $found[2]['candidates'][0]['score']);
    }

    #[Test]
    public function it_tolerates_a_typing_mistake(): void
    {
        [$user, $vault] = $this->office();
        $michael = $this->person($vault, 'Michael', 'Scott');

        $found = $this->find($user, $vault, ['Micheal']);

        $this->assertSame([$michael->id], $this->ids($found[0]));
    }

    #[Test]
    public function it_finds_every_name_a_short_form_begins_and_ranks_the_exact_one_first(): void
    {
        [$user, $vault] = $this->office();
        $pamela = $this->person($vault, 'Pamela', 'Beesly');
        $pam = $this->person($vault, 'Pam', 'Halpert');

        $found = $this->find($user, $vault, ['Pam']);

        $this->assertSame([$pam->id, $pamela->id], $this->ids($found[0]));
    }

    #[Test]
    public function it_finds_a_person_recorded_without_the_family_name_asked(): void
    {
        [$user, $vault] = $this->office();
        $erin = $this->person($vault, 'Erin', null);
        $other = $this->person($vault, 'Erin', 'Flax');

        $found = $this->find($user, $vault, ['Erin Hannon']);

        $this->assertSame($erin->id, $found[0]['candidates'][0]['contact']->id);
        $this->assertSame(100, $found[0]['candidates'][0]['score']);
        $this->assertContains($other->id, $this->ids($found[0]));
    }

    #[Test]
    public function it_finds_a_person_by_nickname(): void
    {
        [$user, $vault] = $this->office();
        $ryan = Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Ryan', 'last_name' => 'Howard', 'nickname' => 'Temp']);

        $found = $this->find($user, $vault, ['Temp']);

        $this->assertSame([$ryan->id], $this->ids($found[0]));
    }

    #[Test]
    public function it_does_not_take_a_short_word_asked_for_the_start_of_a_name(): void
    {
        [$user, $vault] = $this->office();
        Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Derek', 'last_name' => null]);

        $found = $this->find($user, $vault, ['de']);

        $this->assertSame([], $found[0]['candidates']);
    }

    #[Test]
    public function it_does_not_take_a_short_word_of_a_name_for_the_start_of_another(): void
    {
        [$user, $vault] = $this->office();
        Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Dwight', 'last_name' => 'Schrute', 'nickname' => 'Assistant to the regional manager']);

        $found = $this->find($user, $vault, ['Toby']);

        $this->assertSame([], $found[0]['candidates']);
    }

    #[Test]
    public function it_keeps_at_most_the_number_of_candidates_asked(): void
    {
        [$user, $vault] = $this->office();

        foreach (['Scott', 'Schrute', 'Halpert', 'Beesly'] as $lastName) {
            $this->person($vault, 'Jim', $lastName);
        }

        $found = new FindContactsByName(user: $user, vault: $vault, names: ['Jim'], mostCandidates: 3)->execute();

        $this->assertCount(3, $found[0]['candidates']);
    }

    #[Test]
    public function it_leaves_out_a_deleted_person_and_the_people_of_another_vault(): void
    {
        [$user, $vault] = $this->office();
        $this->person($vault, 'Creed', 'Bratton')->delete();
        $this->person(Vault::factory()->create(['account_id' => $user->account_id]), 'Creed', 'Bratton');

        $found = $this->find($user, $vault, ['Creed']);

        $this->assertSame([], $found[0]['candidates']);
    }

    #[Test]
    public function it_gives_the_latest_life_event_that_has_happened(): void
    {
        [$user, $vault] = $this->office();
        $pam = $this->person($vault, 'Pam', 'Beesly');
        $wedding = LifeEvent::factory()->create(['vault_id' => $vault->id, 'happened_on' => now()->subMonth()->toDateString()]);
        $older = LifeEvent::factory()->create(['vault_id' => $vault->id, 'happened_on' => now()->subYear()->toDateString()]);
        $planned = LifeEvent::factory()->create(['vault_id' => $vault->id, 'happened_on' => now()->addMonth()->toDateString()]);

        foreach ([$wedding, $older, $planned] as $lifeEvent) {
            LifeEventParticipant::factory()->create(['life_event_id' => $lifeEvent->id, 'participant_id' => $pam->id]);
        }

        $found = $this->find($user, $vault, ['Pam']);

        $this->assertSame($wedding->id, $found[0]['candidates'][0]['last_life_event']?->id);
    }

    #[Test]
    public function it_loads_only_the_groups_a_person_is_still_in(): void
    {
        [$user, $vault] = $this->office();
        $oscar = $this->person($vault, 'Oscar', 'Martinez');
        $accounting = Group::factory()->create(['vault_id' => $vault->id, 'name' => 'Accounting']);
        $committee = Group::factory()->create(['vault_id' => $vault->id, 'name' => 'Party planning committee']);
        GroupMember::factory()->create(['group_id' => $accounting->id, 'contact_id' => $oscar->id]);
        GroupMember::factory()->create(['group_id' => $committee->id, 'contact_id' => $oscar->id, 'left_on' => '2026-01-01']);

        $found = $this->find($user, $vault, ['Oscar']);

        $this->assertSame(['Accounting'], $found[0]['candidates'][0]['contact']->groupMembers->map(fn (GroupMember $member): string => $member->group->name)->all());
    }

    #[Test]
    public function it_refuses_a_vault_of_another_account(): void
    {
        $user = User::factory()->create();

        $this->expectException(ModelNotFoundException::class);

        $this->find($user, Vault::factory()->create(), ['Jan']);
    }

    /** @return array{User, Vault} */
    private function office(): array
    {
        $user = User::factory()->create();

        return [$user, Vault::factory()->create(['account_id' => $user->account_id])];
    }

    private function person(Vault $vault, string $firstName, ?string $lastName): Contact
    {
        return Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => $firstName, 'last_name' => $lastName]);
    }

    /**
     * @param  list<string>  $names
     * @return list<array{name: string, candidates: list<array{contact: Contact, score: int, last_life_event: LifeEvent|null}>}>
     */
    private function find(User $user, Vault $vault, array $names): array
    {
        return new FindContactsByName(user: $user, vault: $vault, names: $names)->execute();
    }

    /**
     * @param  array{name: string, candidates: list<array{contact: Contact, score: int, last_life_event: LifeEvent|null}>}  $entry
     * @return list<int>
     */
    private function ids(array $entry): array
    {
        return array_map(fn (array $candidate): int => $candidate['contact']->id, $entry['candidates']);
    }
}
