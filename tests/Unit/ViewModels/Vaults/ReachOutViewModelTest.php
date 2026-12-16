<?php

declare(strict_types=1);

namespace Tests\Unit\ViewModels\Vaults;

use App\Actions\CreateAccount;
use App\Actions\CreateLifeEvent;
use App\Enums\FieldTypeEnum;
use App\Enums\RelationshipStatusEnum;
use App\Helpers\ClosenessScores;
use App\Models\Contact;
use App\Models\Field;
use App\Models\FieldValue;
use App\Models\FieldValueRow;
use App\Models\LifeEventType;
use App\Models\Relationship;
use App\Models\RelationshipType;
use App\Models\User;
use App\Models\Vault;
use App\ViewModels\Vaults\ReachOutViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReachOutViewModelTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Vault $vault;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-16 12:00:00');
        $this->user = new CreateAccount(firstName: 'Michael', lastName: 'Scott', email: 'michael.scott@dundermifflin.com')->execute();
        $this->vault = $this->user->account->vaults()->sole();
        Queue::fake();
    }

    /** @return array<string, array{int, int, bool}> */
    public static function gaps(): array
    {
        return [
            'one of the closest, after two weeks' => [90, 14, true],
            'one of the closest, a day early' => [90, 13, false],
            'close, after six weeks' => [70, 42, true],
            'close, a day early' => [70, 41, false],
            'a friend, after three months' => [50, 90, true],
            'a friend, a day early' => [50, 89, false],
            'a distant person, after a year' => [44, 365, false],
        ];
    }

    #[Test]
    #[DataProvider('gaps')]
    public function it_suggests_somebody_once_the_gap_for_their_closeness_has_passed(int $score, int $days, bool $isSuggested): void
    {
        $this->person('Jim', $score, $days);

        $this->assertSame($isSuggested ? ['Jim'] : [], $this->suggested());
    }

    #[Test]
    public function it_suggests_a_parent_or_a_sibling_after_two_days_whatever_their_closeness(): void
    {
        $this->relate($this->person('Mother', null, 2), 'parent_child');
        $this->relate($this->person('Brother', null, 1), 'sibling');

        $this->assertSame(['Mother'], $this->suggested());
    }

    #[Test]
    public function it_never_suggests_a_former_partner(): void
    {
        $this->relate($this->person('Jan', 90, 300), 'partner', RelationshipStatusEnum::Ended);

        $this->assertSame([], $this->suggested());
    }

    #[Test]
    public function it_leaves_out_somebody_with_a_plan_and_lists_the_plan(): void
    {
        $jim = $this->person('Jim', 90, 60);
        $this->meet($jim, '2026-12-20');

        $this->assertSame([], $this->suggested());
        $this->assertSame([['names' => $jim->name, 'day' => 'Sun 20 Dec']], $this->viewModel()->planned());
    }

    #[Test]
    public function it_takes_a_call_of_today_as_contact_and_not_as_a_plan(): void
    {
        $this->meet($this->person('Jim', 90, 60), '2026-12-16');

        $this->assertSame([], $this->suggested());
        $this->assertSame([], $this->viewModel()->planned());
    }

    #[Test]
    public function it_brings_them_back_when_the_plan_is_over_and_the_gap_has_passed(): void
    {
        $jim = $this->person('Jim', 90, 60);
        $this->meet($jim, '2026-12-01');

        $this->assertSame(['Jim'], $this->suggested());
        $this->assertSame('Call: About the paper sale', $this->viewModel()->people()[0]['lastTime']);
    }

    #[Test]
    public function it_gives_the_three_who_have_waited_the_longest_for_their_gap(): void
    {
        $this->person('Angela', 50, 91);
        $this->person('Jim', 90, 28);
        $this->person('Pam', 90, 42);
        $this->person('Dwight', 70, 63);

        $this->assertSame(['Pam', 'Jim', 'Dwight'], $this->suggested());
    }

    private function viewModel(): ReachOutViewModel
    {
        return new ReachOutViewModel(user: $this->user->refresh(), vault: $this->vault);
    }

    /** @return list<string> */
    private function suggested(): array
    {
        return array_map(fn (array $person): string => explode(' ', $person['name'])[0], $this->viewModel()->people());
    }

    private function person(string $firstName, ?int $score, int $daysSinceContact): Contact
    {
        $contact = Contact::factory()->create([
            'account_id' => $this->user->account_id, 'vault_id' => $this->vault->id, 'first_name' => $firstName,
            'last_interaction_at' => CarbonImmutable::now()->startOfDay()->subDays($daysSinceContact),
        ]);

        if ($score === null) {
            return $contact;
        }

        $field = fn (string $key, FieldTypeEnum $type): Field => Field::query()->where('account_id', $this->user->account_id)->where('key', $key)->first()
            ?? Field::factory()->create(['account_id' => $this->user->account_id, 'key' => $key, 'type' => $type]);
        $row = FieldValueRow::factory()->create(['account_id' => $this->user->account_id, 'valuable_type' => $contact->getMorphClass(), 'valuable_id' => $contact->id]);
        $shared = ['account_id' => $this->user->account_id, 'vault_id' => $this->vault->id, 'valuable_type' => $contact->getMorphClass(), 'valuable_id' => $contact->id, 'field_value_row_id' => $row->id];
        FieldValue::factory()->create([...$shared, 'field_id' => $field(ClosenessScores::FROM, FieldTypeEnum::Date)->id, 'value_date' => '2020-01-01']);
        FieldValue::factory()->create([...$shared, 'field_id' => $field(ClosenessScores::SCORE, FieldTypeEnum::Number)->id, 'value_number' => $score]);

        return $contact;
    }

    private function relate(Contact $contact, string $type, RelationshipStatusEnum $status = RelationshipStatusEnum::Current): void
    {
        Relationship::factory()->create([
            'account_id' => $this->user->account_id, 'vault_id' => $this->vault->id, 'status' => $status,
            'relationship_type_id' => RelationshipType::query()->where('account_id', $this->user->account_id)->where('key', $type)->sole()->id,
            'contact_a_id' => $contact->id, 'contact_b_id' => Contact::query()->where('vault_id', $this->vault->id)->where('is_me', true)->sole()->id,
        ]);
    }

    private function meet(Contact $contact, string $day): void
    {
        new CreateLifeEvent(
            user: $this->user, vault: $this->vault, contact: $contact,
            lifeEventType: LifeEventType::query()->where('account_id', $this->user->account_id)->where('key', 'call')->sole(),
            happenedOn: CarbonImmutable::parse($day), narrative: 'About the paper sale',
        )->execute();
    }
}
