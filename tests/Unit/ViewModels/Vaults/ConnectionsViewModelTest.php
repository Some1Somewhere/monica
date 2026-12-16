<?php

declare(strict_types=1);

namespace Tests\Unit\ViewModels\Vaults;

use App\Actions\CreateAccount;
use App\Actions\CreateContact;
use App\Actions\SetFieldValues;
use App\Enums\FieldTypeEnum;
use App\Enums\RelationshipStatusEnum;
use App\Models\Contact;
use App\Models\Field;
use App\Models\FieldValue;
use App\Models\FieldValueRow;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Relationship;
use App\Models\RelationshipType;
use App\Models\StructureVersion;
use App\Models\StructureVersionSection;
use App\Models\Template;
use App\Models\User;
use App\Models\Vault;
use App\ViewModels\Vaults\ConnectionsViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConnectionsViewModelTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Vault $vault;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-16');

        $this->user = new CreateAccount(firstName: 'Michael', lastName: 'Scott', email: 'michael.scott@dundermifflin.com')->execute();
        $this->vault = $this->user->account->vaults()->sole();

        Queue::fake();
    }

    #[Test]
    public function it_leaves_out_the_owner_and_the_people_of_other_vaults(): void
    {
        $this->contact('Pam');
        Contact::factory()->create(['first_name' => 'Karen']);

        $this->assertSame(['Pam'], array_column($this->graph()['people'], 'shortName'));
    }

    #[Test]
    public function it_tells_who_introduced_whom_and_when_they_met(): void
    {
        $jim = $this->contact('Jim', ['met_on' => '2005-03-24']);
        $this->contact('Karen', ['met_where' => '2006, Stamford branch', 'introduced_by' => $jim->uuid]);

        [$jimOnGraph, $karenOnGraph] = $this->graph()['people'];

        $this->assertSame('2005-03', $jimOnGraph['month']);
        $this->assertSame('2005', $jimOnGraph['met']);
        $this->assertSame('2006-07', $karenOnGraph['month']);
        $this->assertSame($jim->id, $karenOnGraph['through']);
    }

    #[Test]
    public function it_brings_in_somebody_without_a_date_before_the_people_they_introduced(): void
    {
        $roy = $this->contact('Roy');
        $this->contact('Pam', ['met_on' => '2005-03-24', 'introduced_by' => $roy->uuid]);

        $person = $this->graph()['people'][0];

        $this->assertSame('2005-03', $person['month']);
        $this->assertNull($person['met']);
    }

    #[Test]
    public function it_does_not_read_a_place_as_a_year(): void
    {
        $this->contact('Pam', ['met_where' => '1725 Slough Avenue']);

        $this->assertNull($this->graph()['people'][0]['met']);
    }

    #[Test]
    public function it_gives_the_closeness_scores_in_order_and_marks_the_estimates(): void
    {
        $pam = $this->contact('Pam');
        $this->closeness($pam, '2026-01-01', 90);
        $this->closeness($pam, '2020-06-01', 40, isEstimate: true);

        $this->assertSame([
            ['month' => '2020-06', 'score' => 40, 'estimate' => true],
            ['month' => '2026-01', 'score' => 90, 'estimate' => false],
        ], $this->graph()['people'][0]['scores']);
    }

    #[Test]
    public function it_leaves_out_a_closeness_without_a_score(): void
    {
        $this->closeness($this->contact('Pam'), '2026-01-01', null);

        $this->assertSame([], $this->graph()['people'][0]['scores']);
    }

    #[Test]
    public function it_names_the_groups_and_the_relationships(): void
    {
        $pam = $this->contact('Pam');
        $jim = $this->contact('Jim');
        $group = Group::factory()->create(['vault_id' => $this->vault->id, 'account_id' => $this->user->account_id, 'name' => 'Party planning committee']);
        GroupMember::factory()->create(['group_id' => $group->id, 'contact_id' => $pam->id, 'account_id' => $this->user->account_id]);
        $type = RelationshipType::query()->where('account_id', $this->user->account_id)->where('key', 'partner')->sole();
        Relationship::factory()->create([
            'account_id' => $this->user->account_id, 'vault_id' => $this->vault->id, 'relationship_type_id' => $type->id,
            'contact_a_id' => $pam->id, 'contact_b_id' => $jim->id, 'status' => RelationshipStatusEnum::Ended,
        ]);

        $graph = $this->graph();

        $this->assertSame(['Party planning committee'], $graph['groups']);
        $this->assertSame([['a' => $pam->id, 'b' => $jim->id, 'label' => 'Partner (ended)']], $graph['links']);
    }

    /** @return array<string, mixed> */
    private function graph(): array
    {
        return new ConnectionsViewModel(user: $this->user->refresh(), vault: $this->vault)->graph();
    }

    /** @param  array<string, string>  $answers */
    private function contact(string $firstName, array $answers = []): Contact
    {
        $template = Template::query()->where('account_id', $this->user->account_id)->where('slug', 'friends-and-family')->sole();
        $version = StructureVersion::query()->findOrFail($template->structure->published_version_id);
        $contact = new CreateContact(user: $this->user, vault: $this->vault, structureVersion: $version, firstName: $firstName)->execute();

        $section = StructureVersionSection::query()
            ->where('structure_version_id', $version->id)
            ->get()
            ->sole(fn (StructureVersionSection $section): bool => $section->sectionVersion->fields->contains('key', 'met_on'));

        new SetFieldValues(
            user: $this->user,
            record: $contact,
            section: $section,
            values: $section->sectionVersion->fields->filter(fn (Field $field): bool => isset($answers[$field->key]))->mapWithKeys(fn (Field $field): array => [$field->id => $answers[$field->key]])->all(),
        )->execute();

        return $contact;
    }

    private function closeness(Contact $contact, string $day, ?int $score, bool $isEstimate = false): void
    {
        $field = fn (string $key, FieldTypeEnum $type): Field => Field::query()->where('account_id', $this->user->account_id)->where('key', $key)->first()
            ?? Field::factory()->create(['account_id' => $this->user->account_id, 'key' => $key, 'type' => $type]);

        $row = FieldValueRow::factory()->create(['account_id' => $this->user->account_id, 'valuable_type' => $contact->getMorphClass(), 'valuable_id' => $contact->id]);
        $shared = ['account_id' => $this->user->account_id, 'vault_id' => $this->vault->id, 'valuable_type' => $contact->getMorphClass(), 'valuable_id' => $contact->id, 'field_value_row_id' => $row->id];

        FieldValue::factory()->create([...$shared, 'field_id' => $field(ConnectionsViewModel::CLOSENESS_FROM, FieldTypeEnum::Date)->id, 'value_date' => $day]);
        FieldValue::factory()->create([...$shared, 'field_id' => $field(ConnectionsViewModel::CLOSENESS_IS_ESTIMATE, FieldTypeEnum::Boolean)->id, 'value_boolean' => $isEstimate]);

        if ($score !== null) {
            FieldValue::factory()->create([...$shared, 'field_id' => $field(ConnectionsViewModel::CLOSENESS_SCORE, FieldTypeEnum::Number)->id, 'value_number' => $score]);
        }
    }
}
