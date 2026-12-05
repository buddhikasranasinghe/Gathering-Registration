<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Entities\Payment;
use PHPUnit\Framework\Attributes\Test;

final class TreasuryOverviewControllerTest extends TestCase
{
    #[Test]
    public function test_super_admin_views_the_global_treasury_overview(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->get(route('treasury.index'));

        $response->assertOk();
        $response->assertSeeText('Action required');
        $response->assertDontSeeText('Cash position');
        $response->assertSeeText('4,000.00');
        $response->assertDontSeeText('Batch snapshot');
        $response->assertDontSeeText('Batch breakdown');
        $response->assertDontSeeText('Recent handovers');
        $response->assertDontSeeText('View all handovers');
        $response->assertDontSeeText('Recent payments');
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['participants'] === 1
            && $totals['expected'] === 4000.0
            && $totals['collected'] === 4000.0
            && $totals['remaining'] === 0.0);
        $response->assertViewHas('batches', fn ($batches): bool => $batches->firstWhere('name', 'Forty')['settled'] === 1);
    }

    #[Test]
    public function test_batches_section_shows_the_full_batch_breakdown(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('treasury.index', ['section' => 'batches']));

        $response->assertOk();
        $response->assertSeeText('Batch breakdown');
        $response->assertSeeText('Forty');
        $response->assertSeeText('4,000.00');
        $response->assertViewHas('section', 'batches');
    }

    #[Test]
    public function test_main_treasurer_views_the_global_treasury_overview(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())->get(route('treasury.index'));

        $response->assertOk();
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['collected'] === 4000.0);
    }

    #[Test]
    public function test_main_treasurer_sees_gross_reserved_and_available_cash(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $participant = Participant::factory()->create([
            'batch_id' => $batch->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        FundTransfer::factory()->create([
            'batch_id' => $batch->id,
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $treasurer->id,
            'from_user_name' => $treasurer->name,
            'to_user_id' => $mainTreasurer->id,
            'to_user_name' => $mainTreasurer->name,
            'amount' => 4000,
            'status' => FundTransferStatus::Pending,
        ]);

        $response = $this->actingAs($mainTreasurer)->get(route('treasury.index'));

        $response->assertOk();
        $response->assertSeeText('Reserved for refunds');
        $response->assertSeeText('Available to allocate');
        $response->assertViewHas('yourCash', fn (array $cash): bool => $cash['gross'] === 4000.0
            && $cash['reserve'] === 4000.0
            && $cash['available'] === 0.0);
    }

    #[Test]
    public function test_send_form_offers_activity_first_recipient_filtering(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $organiser = User::factory()->create(['name' => 'Kamala Silva']);
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($mainTreasurer)->get(route('treasury.index', [
            'section' => 'handovers',
            'direction' => 'send',
        ]));

        $response->assertOk();
        $response->assertSee('data-fund-transfer-activity', false);
        $response->assertSee('data-activity-ids="'.$activity->id.'"', false);
        $response->assertSeeText('Kamala Silva');
    }

    #[Test]
    public function test_super_admin_sees_activity_fund_cards_and_budget_table(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->create();
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);
        $activity = Activity::factory()->create(['name' => 'Morning Snack', 'budget_amount' => 50000]);
        ActivityExpense::factory()->for($activity)->create(['amount' => '2000.00']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('treasury.index', ['section' => 'activity']));

        $response->assertOk();
        $response->assertSeeText('Activity funds');
        $response->assertSeeText('Activity budgets');
        $response->assertSeeText('Current balance');
        $response->assertSeeText('Morning Snack');
        $response->assertViewHas('funds', fn (array $funds): bool => $funds['totals']['activities'] === 1
            && $funds['totals']['allocated'] === 50000.0
            && $funds['totals']['paidToActivities'] === 2000.0
            && $funds['totals']['unspentBudget'] === 48000.0
            && $funds['totals']['cashBalance'] === 2000.0);
    }

    #[Test]
    public function test_main_treasurer_sees_activity_fund_summary(): void
    {
        $activity = Activity::factory()->create(['name' => 'Lunch', 'budget_amount' => 30000]);
        ActivityExpense::factory()->for($activity)->create(['amount' => '5000.00']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['section' => 'activity']));

        $response->assertOk();
        $response->assertSeeText('Activity funds');
        $response->assertSeeText('Lunch');
        $response->assertViewHas('funds', fn (array $funds): bool => $funds['totals']['allocated'] === 30000.0
            && $funds['totals']['paidToActivities'] === 5000.0);
    }

    #[Test]
    public function test_main_treasurer_sees_every_payment_complete_primary_participant_in_settled_tab(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $forty = Batch::factory()->create(['name' => 'Forty']);
        $thirty = Batch::factory()->create(['name' => 'Thirty']);

        $paidInForty = Participant::factory()->create(['batch_id' => $forty->id, 'name' => 'Ada Paid']);
        $paidInThirty = Participant::factory()->create(['batch_id' => $thirty->id, 'name' => 'Grace Paid']);
        $ticketed = Participant::factory()->create(['batch_id' => $forty->id, 'name' => 'Ivan Ticketed']);

        Payment::factory()->for($paidInForty)->create(['amount' => '4000.00']);
        Payment::factory()->for($paidInThirty)->create(['amount' => '4000.00']);
        Payment::factory()->for($ticketed)->create(['amount' => '4000.00']);
        IssuedTicket::factory()->for($ticketed)->create(['ticket_price' => '4000.00']);

        Participant::factory()->relationTo($paidInForty, ParticipantRelation::Spouse)->create(['name' => 'Spouse Not Listed', 'attending' => false]);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['tab' => 'settled']));

        $response->assertOk();
        $response->assertSeeText('Ada Paid');
        $response->assertSeeText('Grace Paid');
        $response->assertSeeText('Ivan Ticketed');
        $response->assertDontSeeText('Spouse Not Listed');
        $response->assertViewHas('settled', fn ($rows): bool => $rows->count() === 3
            && $rows->pluck('name')->sort()->values()->all() === ['Ada Paid', 'Grace Paid', 'Ivan Ticketed']);
    }

    #[Test]
    public function test_batch_treasurer_is_redirected_to_their_own_batch_treasury(): void
    {
        $batch = Batch::factory()->create(['name' => '40']);
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs($treasurer)->get(route('treasury.index'));

        $response->assertRedirect(route('treasury.batches.show', $batch));
    }

    #[Test]
    public function test_batch_treasurer_without_a_batch_is_redirected_to_the_roster(): void
    {
        $treasurer = User::factory()->create(['role' => UserRole::Admin, 'batch_id' => null]);

        $response = $this->actingAs($treasurer)->get(route('treasury.index'));

        $response->assertRedirect(route('participants.index'));
    }

    #[Test]
    public function test_regular_user_is_forbidden_from_the_treasury_overview(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('treasury.index'));

        $response->assertForbidden();
    }

    #[Test]
    public function test_guest_is_redirected_to_login_from_the_treasury_overview(): void
    {
        $response = $this->get(route('treasury.index'));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function test_treasury_defaults_to_the_overview_section(): void
    {
        $response = $this->actingAs(User::factory()->mainTreasurer()->create())->get(route('treasury.index'));

        $response->assertOk();
        $response->assertSeeText('Action required');
        $response->assertSeeText('Received from batch treasurers');
        $response->assertSeeText('With batches and completed activities');
        $response->assertSeeText('Still to be collected from confirmed attendees');
        $response->assertSeeText('Paid by organisers for activities');
        $response->assertSeeText('Kept aside, not usable');
        $response->assertDontSeeText('Needs attention');
        $response->assertViewHas('section', 'overview');
        $response->assertViewHas('filters', fn (array $filters): bool => $filters['activeTab'] === 'attention');
    }

    #[Test]
    public function test_handovers_section_defaults_to_send_and_offers_a_receive_tab(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $sendResponse = $this->actingAs($mainTreasurer)
            ->get(route('treasury.index', ['section' => 'handovers']));

        $sendResponse->assertOk();
        $sendResponse->assertSeeText('Send');
        $sendResponse->assertSeeText('Receive');
        $sendResponse->assertSeeText('Send money');
        $sendResponse->assertDontSeeText('All recorded payments');
        $sendResponse->assertDontSeeText('Still to be collected');
        $sendResponse->assertDontSeeText('Collected above the expected amount');
        $sendResponse->assertViewHas('direction', 'send');

        $receiveResponse = $this->actingAs($mainTreasurer)
            ->get(route('treasury.index', ['section' => 'handovers', 'direction' => 'receive']));

        $receiveResponse->assertOk();
        $receiveResponse->assertSeeText('Money received');
        $receiveResponse->assertViewHas('direction', 'receive');

        $this->actingAs($mainTreasurer)
            ->get(route('treasury.index', ['section' => 'handovers', 'direction' => 'unknown']))
            ->assertViewHas('direction', 'send');
    }

    #[Test]
    public function test_unknown_treasury_section_falls_back_to_overview(): void
    {
        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['section' => 'unknown']));

        $response->assertOk();
        $response->assertSeeText('Action required');
        $response->assertViewHas('section', 'overview');
    }

    #[Test]
    public function test_legacy_participant_tab_opens_the_participants_section(): void
    {
        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['tab' => 'attention']));

        $response->assertOk();
        $response->assertSeeText('Needs attention');
        $response->assertSee('>Total ticket price</th>', false);
        $response->assertDontSeeText('All recorded payments');
        $response->assertDontSeeText('Still to be collected');
        $response->assertDontSeeText('Collected above the expected amount');
        $response->assertViewHas('section', 'participants');
    }

    #[Test]
    public function test_settled_tab_search_limits_settled_participants(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $ada = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Ada Settled']);
        $grace = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Grace Settled']);
        Payment::factory()->for($ada)->create(['amount' => '4000.00']);
        Payment::factory()->for($grace)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['tab' => 'settled', 'settled_search' => 'Ada']));

        $response->assertOk();
        $response->assertDontSee('name="attention_batch"', false);
        $response->assertDontSee('>Status</th>', false);
        $response->assertSeeText('Ada Settled');
        $response->assertDontSeeText('Grace Settled');
        $response->assertViewHas('settled', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['name'] === 'Ada Settled');
    }

    #[Test]
    public function test_needs_attention_tab_search_limits_participants_needing_attention(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Ada Owed']);
        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Grace Owed']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['tab' => 'attention', 'attention_search' => 'Ada']));

        $response->assertOk();
        $response->assertSee('>Total ticket price</th>', false);
        $response->assertDontSee('>Reason</th>', false);
        $response->assertDontSee('>Refundable</th>', false);
        $response->assertSeeText('Ada Owed');
        $response->assertDontSeeText('Grace Owed');
        $response->assertViewHas('attention', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['name'] === 'Ada Owed');
    }

    #[Test]
    public function test_needs_attention_tab_can_filter_by_batch(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $forty = Batch::factory()->create(['name' => 'Forty']);
        $thirty = Batch::factory()->create(['name' => 'Thirty']);
        Participant::factory()->create(['batch_id' => $forty->id, 'name' => 'Forty Owed']);
        Participant::factory()->create(['batch_id' => $thirty->id, 'name' => 'Thirty Owed']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.index', ['tab' => 'attention', 'attention_batch' => $forty->id]));

        $response->assertOk();
        $response->assertSeeText('Forty Owed');
        $response->assertDontSeeText('Thirty Owed');
        $response->assertViewHas('attention', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['name'] === 'Forty Owed');
    }

    #[Test]
    public function test_overview_metrics_exclude_tentative_and_split_collection_holders(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $batchTreasurer = User::factory()->create(['role' => UserRole::Admin, 'batch_id' => $batch->id]);

        $confirmed = Participant::factory()->create([
            'batch_id' => $batch->id,
            'name' => 'Confirmed Person',
            'attendance_status' => AttendanceStatus::Attending,
        ]);
        $tentative = Participant::factory()->create([
            'batch_id' => $batch->id,
            'name' => 'Tentative Person',
            'attendance_status' => AttendanceStatus::Tentative,
        ]);

        Payment::factory()->for($confirmed)->create(['amount' => '4000.00', 'recorded_by' => $batchTreasurer->id]);
        Payment::factory()->for($tentative)->create(['amount' => '1000.00', 'recorded_by' => $batchTreasurer->id]);

        FundTransfer::factory()->for($batch)->for($batchTreasurer, 'fromUser')->create([
            'direction' => FundTransferDirection::BatchToMain,
            'to_user_id' => $mainTreasurer->id,
            'amount' => '1000.00',
            'status' => FundTransferStatus::Confirmed,
        ]);

        $activity = Activity::factory()->create(['name' => 'Dinner', 'budget_amount' => '500.00']);
        ActivityExpense::factory()->for($activity)->create(['amount' => '250.00']);

        $response = $this->actingAs($mainTreasurer)->get(route('treasury.index', ['section' => 'overview']));

        $response->assertOk();
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['expected'] === 4000.0
            && $totals['collected'] === 5000.0
            && $totals['remaining'] === 0.0
            && $totals['refundable'] === 1000.0
            && $totals['confirmed'] === 1
            && $totals['participants'] === 2);
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['totals']['receivedFromBatches'] === 1000.0
            && $handovers['totals']['toBeCollected'] === 4000.0);
        $response->assertViewHas('funds', fn (array $funds): bool => $funds['totals']['paidToActivities'] === 250.0);
        $response->assertSeeText('Across 1 confirmed households');
    }

    #[Test]
    public function test_to_be_collected_includes_only_completed_activity_unspent_cash(): void
    {
        config()->set('tickets.price_per_person', 0);

        $batch = Batch::factory()->create();
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $organiser = User::factory()->create();

        $completed = Activity::factory()->completed()->create(['name' => 'DJ', 'budget_amount' => '30000.00']);
        $completed->organisers()->attach($organiser);
        FundTransfer::factory()->for($completed, 'activity')->for($mainTreasurer, 'fromUser')->create([
            'direction' => FundTransferDirection::MainToOrganiser,
            'to_user_id' => $organiser->id,
            'amount' => '30000.00',
            'status' => FundTransferStatus::Confirmed,
        ]);
        ActivityExpense::factory()->for($completed)->create(['amount' => '25000.00', 'recorded_by' => $organiser->id]);

        $ongoing = Activity::factory()->create(['name' => 'Lights', 'budget_amount' => '10000.00']);
        $ongoing->organisers()->attach($organiser);
        FundTransfer::factory()->for($ongoing, 'activity')->for($mainTreasurer, 'fromUser')->create([
            'direction' => FundTransferDirection::MainToOrganiser,
            'to_user_id' => $organiser->id,
            'amount' => '10000.00',
            'status' => FundTransferStatus::Confirmed,
        ]);
        ActivityExpense::factory()->for($ongoing)->create(['amount' => '2000.00', 'recorded_by' => $organiser->id]);

        $response = $this->actingAs($mainTreasurer)->get(route('treasury.index', ['section' => 'overview']));

        $response->assertOk();
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['totals']['withOrganisers'] === 5000.0
            && $handovers['totals']['toBeCollected'] === 5000.0);
        $response->assertSeeText('With batches and completed activities');
    }
}
