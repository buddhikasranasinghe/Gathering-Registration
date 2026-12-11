<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantImportRun;
use App\Participation\Entities\ParticipantProgressStatus;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Entities\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;

final class ParticipantsPageTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_views_the_page_then_the_roster_and_import_form_are_shown(): void
    {
        $participant = Participant::factory()->imported()->create(['name' => 'Chathuranga Ranasingh']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $this->assertRosterShownToSuperAdmin($response, $participant);
    }

    #[Test]
    public function when_a_super_admin_views_the_roster_then_only_the_latest_twenty_import_runs_are_shown(): void
    {
        for ($index = 1; $index <= 21; $index++) {
            ParticipantImportRun::factory()->completed()->create([
                'source_name' => sprintf('import-%02d.xlsx', $index),
            ]);
        }

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee('import-02.xlsx');
        $response->assertDontSee('import-01.xlsx');
        $response->assertViewHas('runs', fn ($runs): bool => $runs->count() === 20
            && $runs->first()->source_name === 'import-21.xlsx'
            && $runs->last()->source_name === 'import-02.xlsx');
    }

    #[Test]
    public function when_the_roster_is_shown_then_each_participant_links_to_the_details_page(): void
    {
        $participant = Participant::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee(route('participants.show', $participant), false);
        $response->assertSee('View details');
    }

    #[Test]
    public function when_the_attending_filter_is_applied_then_only_attending_participants_are_listed(): void
    {
        Participant::factory()->create(['name' => 'Attendee Alpha', 'attending' => true]);
        Participant::factory()->create(['name' => 'Absentee Beta', 'attending' => false]);
        Participant::factory()->create([
            'name' => 'Unsure Gamma',
            'attendance_status' => AttendanceStatus::Tentative,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'attending']));

        $response->assertOk();
        $response->assertSee('Attendee Alpha');
        $response->assertDontSee('Absentee Beta');
        $response->assertDontSee('Unsure Gamma');
    }

    #[Test]
    public function when_the_tentative_filter_is_applied_then_only_unsure_participants_are_listed(): void
    {
        Participant::factory()->create(['name' => 'Attendee Alpha']);
        Participant::factory()->create([
            'name' => 'Unsure Gamma',
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        Participant::factory()->create(['attending' => false, 'name' => 'Absentee Beta']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'tentative']));

        $response->assertOk();
        $response->assertSee('Unsure Gamma');
        $response->assertDontSee('Attendee Alpha');
        $response->assertDontSee('Absentee Beta');
        $response->assertSee('Tentative');
    }

    #[Test]
    public function when_the_not_attending_filter_is_applied_then_only_those_participants_are_listed(): void
    {
        Participant::factory()->create(['name' => 'Attendee Alpha', 'attending' => true]);
        Participant::factory()->create(['name' => 'Absentee Beta', 'attending' => false]);
        Participant::factory()->create([
            'name' => 'Unsure Gamma',
            'attendance_status' => AttendanceStatus::Tentative,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'not_attending']));

        $response->assertOk();
        $response->assertSee('Absentee Beta');
        $response->assertDontSee('Attendee Alpha');
        $response->assertDontSee('Unsure Gamma');
        $response->assertSee('Not attending');
    }

    #[Test]
    public function when_the_roster_is_shown_then_relations_are_listed_in_the_relations_column(): void
    {
        $participant = Participant::factory()->create(['name' => 'Primary Person']);
        Participant::factory()->relationTo($participant, ParticipantRelation::Spouse)->create(['name' => 'Ruwani Perera']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee('Relations');
        $response->assertSee('Ruwani Perera (spouse)', false);
        $response->assertDontSee('Spouse attending');
        $response->assertViewHas('stats', $this->statsMatch(['willing' => 2, 'confirmed' => 0, 'tentative' => 0]));
    }

    #[Test]
    public function the_roster_stats_count_people_by_attendance_and_payment(): void
    {
        config()->set('tickets.price_per_person', 2000);

        $paidHousehold = Participant::factory()->create();
        Participant::factory()->relationTo($paidHousehold, ParticipantRelation::Spouse)->create();
        Payment::factory()->for($paidHousehold)->create(['amount' => 4000]);

        $tentativeHousehold = Participant::factory()->tentative()->create();
        Participant::factory()->relationTo($tentativeHousehold, ParticipantRelation::Child)->tentative()->create();

        Participant::factory()->create(['name' => 'Unpaid Attendee']);
        Participant::factory()->create([
            'name' => 'Absent Person',
            'attendance_status' => AttendanceStatus::NotAttending,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas('stats', $this->statsMatch(['willing' => 3, 'confirmed' => 2, 'tentative' => 2]));
        $response->assertSee('Willing to attend');
        $response->assertSee('Confirmed');
        $response->assertSee('Tentative');
        $response->assertDontSee('Relations attending');
    }

    #[Test]
    public function a_fully_paid_tentative_person_is_not_counted_as_confirmed(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->tentative()->create();
        Payment::factory()->for($participant)->create(['amount' => 4000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas('stats', $this->statsMatch(['willing' => 0, 'confirmed' => 0, 'tentative' => 1]));
    }

    #[Test]
    public function people_in_a_household_with_an_active_ticket_are_confirmed(): void
    {
        $participant = Participant::factory()->create();
        Participant::factory()->relationTo($participant, ParticipantRelation::Spouse)->create();
        IssuedTicket::factory()->for($participant)->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas('stats', $this->statsMatch(['willing' => 2, 'confirmed' => 2, 'tentative' => 0]));
    }

    #[Test]
    public function the_tentative_filter_finds_households_with_a_tentative_relation(): void
    {
        $primary = Participant::factory()->create(['name' => 'Confirmed Primary']);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->tentative()->create();
        Participant::factory()->create(['name' => 'Other Primary']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'tentative']));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );
    }

    #[Test]
    public function when_an_admin_views_the_page_then_the_import_form_is_hidden(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('participants.index'));

        $this->assertImportIsHiddenFromAdmin($response);
    }

    #[Test]
    public function when_an_admin_views_the_page_then_only_participants_from_its_batch_and_statistics_are_shown(): void
    {
        $batch = Batch::factory()->create();
        $admin = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $member = Participant::factory()->for($batch)->create(['name' => 'Batch Member']);
        Participant::factory()->for($batch)->tentative()->create(['name' => 'Batch Unsure']);
        Participant::factory()->create(['name' => 'Other Batch Member']);

        $response = $this->actingAs($admin)->get(route('participants.index', ['batch_id' => 999999]));

        $response->assertOk();
        $response->assertSee($member->name);
        $response->assertDontSee('Other Batch Member');
        $response->assertViewHas('stats', $this->statsMatch(['willing' => 1, 'confirmed' => 0, 'tentative' => 1]));
    }

    #[Test]
    public function when_a_main_treasurer_views_the_page_then_all_batches_can_be_filtered_and_import_is_hidden(): void
    {
        $batch = Batch::factory()->create(['name' => 'Forty']);
        Participant::factory()->for($batch)->create(['name' => 'Batch Member']);
        Participant::factory()->create(['name' => 'Other Batch Member']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('participants.index', ['batch_id' => $batch->id]));

        $response->assertOk();
        $response->assertSee('Batch Member');
        $response->assertDontSee('Other Batch Member');
        $response->assertDontSee('Import spreadsheet');
        $response->assertDontSee('Import history');
        $response->assertViewHas('canFilterByBatch', true);
        $response->assertViewHas('canImport', false);
    }

    #[Test]
    public function when_an_admin_has_no_batch_then_the_roster_is_empty_and_the_reason_is_shown(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Participant::factory()->create(['name' => 'Hidden Roster Member']);

        $response = $this->actingAs($admin)->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee('No batch is assigned to your account. Contact the Super Admin.');
        $response->assertDontSee('Hidden Roster Member');
    }

    #[Test]
    public function when_a_participant_views_the_page_then_it_is_forbidden(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('participants.index'));

        $response->assertForbidden();
    }

    #[Test]
    public function when_a_guest_views_the_page_then_it_redirects_to_login(): void
    {
        $response = $this->get(route('participants.index'));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function when_the_search_filter_is_applied_then_only_matching_participants_are_listed(): void
    {
        Participant::factory()->create(['name' => 'Alice Perera']);
        Participant::factory()->create(['name' => 'Bob Silva']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['search' => 'Alice']));

        $this->assertRosterIsFiltered($response);
    }

    #[Test]
    public function when_the_batch_filter_is_applied_then_only_participants_in_that_batch_are_listed(): void
    {
        $batch = Batch::factory()->create(['name' => 'Batch Thirty Seven']);
        Participant::factory()->for($batch)->create(['name' => 'Batch Member']);
        Participant::factory()->create(['name' => 'Different Batch Member']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['batch_id' => $batch->id]));

        $this->assertBatchRosterIsShown($response);
    }

    #[Test]
    public function when_the_stats_breakdown_is_shown_then_rows_are_grouped_by_batch(): void
    {
        $batchA = Batch::factory()->create(['name' => 'Batch A']);
        $batchB = Batch::factory()->create(['name' => 'Batch B']);

        Participant::factory()->for($batchA)->create();
        Participant::factory()->for($batchB)->tentative()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee('data-stats-batch-name="Batch A"', false);
        $response->assertSee('data-stats-batch-willing="1"', false);
        $response->assertSee('data-stats-batch-name="Batch B"', false);
        $response->assertSee('data-stats-batch-tentative="1"', false);
    }

    #[Test]
    public function when_a_participant_has_no_batch_then_the_stats_breakdown_shows_unassigned(): void
    {
        Participant::factory()->create(['batch_id' => null]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertSee('data-stats-batch-name="Unassigned"', false);
    }

    /**
     * @param  array{willing: int, confirmed: int, tentative: int}  $expected
     */
    private function statsMatch(array $expected): \Closure
    {
        return fn (array $stats): bool => $stats['willing'] === $expected['willing']
            && $stats['confirmed'] === $expected['confirmed']
            && $stats['tentative'] === $expected['tentative'];
    }

    private function assertRosterShownToSuperAdmin(TestResponse $response, Participant $participant): void
    {
        $response->assertOk();
        $response->assertSee($participant->name);
        $response->assertSee('data-slide-over-open="participant-import-panel"', false);
        $response->assertSee('data-export-trigger', false);
        $response->assertSee('Import spreadsheet');
        $response->assertSee('Import history');
        $response->assertDontSee('Back to home');
        $response->assertDontSee('Recent runs');
        $response->assertDontSee('Archived only');
        $response->assertDontSee('Archive participant');
        $response->assertViewHas('canImport', true);
    }

    private function assertImportIsHiddenFromAdmin(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertDontSee('Import spreadsheet');
        $response->assertDontSee('Spreadsheet import');
        $response->assertDontSee('Import history');
        $response->assertDontSee('data-slide-over-open="participant-import-panel"', false);
        $response->assertViewHas('canImport', false);
    }

    #[Test]
    public function when_no_payment_is_recorded_then_the_roster_shows_not_paid_status(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->create(['name' => 'Unpaid Person']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas(
            'progressStatuses',
            fn (array $statuses): bool => $statuses[$participant->getKey()] === ParticipantProgressStatus::NotPaid,
        );
        $response->assertSee('data-participant-status="not_paid"', false);
        $response->assertDontSee('Self-registered');
    }

    #[Test]
    public function when_a_partial_payment_is_recorded_then_the_roster_shows_payment_incomplete_status(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->create(['name' => 'Partial Person']);
        Payment::factory()->for($participant)->create(['amount' => 1000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas(
            'progressStatuses',
            fn (array $statuses): bool => $statuses[$participant->getKey()] === ParticipantProgressStatus::PaymentIncomplete,
        );
        $response->assertSee('data-participant-status="payment_incomplete"', false);
        $response->assertSee('Payment Incomplete');
    }

    #[Test]
    public function when_the_full_amount_is_paid_then_the_roster_shows_payment_complete_status(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->create(['name' => 'Paid Person']);
        Payment::factory()->for($participant)->create(['amount' => 4000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas(
            'progressStatuses',
            fn (array $statuses): bool => $statuses[$participant->getKey()] === ParticipantProgressStatus::PaymentComplete,
        );
        $response->assertSee('data-participant-status="payment_complete"', false);
        $response->assertSee('Payment Complete');
    }

    #[Test]
    public function when_an_active_ticket_exists_then_the_roster_shows_ticket_issued_status(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $participant = Participant::factory()->create(['name' => 'Ticketed Person']);
        Payment::factory()->for($participant)->create(['amount' => 4000]);
        IssuedTicket::factory()->for($participant)->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas(
            'progressStatuses',
            fn (array $statuses): bool => $statuses[$participant->getKey()] === ParticipantProgressStatus::TicketIssued,
        );
        $response->assertSee('data-participant-status="ticket_issued"', false);
        $response->assertSee('Ticket Issued');
    }

    #[Test]
    public function the_roster_can_be_filtered_by_not_paid_status(): void
    {
        $this->seedParticipantsWithProgressStatuses();

        $this->assertStatusFilterReturns('not_paid', ParticipantProgressStatus::NotPaid, ['Status Not Paid']);
    }

    #[Test]
    public function the_roster_can_be_filtered_by_payment_incomplete_status(): void
    {
        $this->seedParticipantsWithProgressStatuses();

        $this->assertStatusFilterReturns('payment_incomplete', ParticipantProgressStatus::PaymentIncomplete, ['Status Incomplete']);
    }

    #[Test]
    public function the_roster_can_be_filtered_by_payment_complete_status(): void
    {
        $this->seedParticipantsWithProgressStatuses();

        $this->assertStatusFilterReturns('payment_complete', ParticipantProgressStatus::PaymentComplete, ['Status Complete', 'Status Deactivated']);
    }

    #[Test]
    public function the_roster_can_be_filtered_by_ticket_issued_status(): void
    {
        $this->seedParticipantsWithProgressStatuses();

        $this->assertStatusFilterReturns('ticket_issued', ParticipantProgressStatus::TicketIssued, ['Status Issued']);
    }

    #[Test]
    public function an_unknown_status_filter_value_is_ignored(): void
    {
        $this->seedParticipantsWithProgressStatuses();

        $this->assertStatusFilterReturns('unknown', null, [
            'Status Complete',
            'Status Deactivated',
            'Status Incomplete',
            'Status Issued',
            'Status Not Paid',
        ]);
    }

    #[Test]
    public function the_status_filter_uses_boolean_aware_attendance_comparisons(): void
    {
        config()->set('tickets.price_per_person', 4000);
        Participant::factory()->create(['name' => 'Status Not Paid']);

        DB::enableQueryLog();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['status' => 'payment_incomplete']))
            ->assertOk();

        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');

        $this->assertStringContainsString("attendance_status = 'attending'", $queries);
        $this->assertStringNotContainsString('attending = 1', $queries);
    }

    #[Test]
    public function when_a_relation_exists_then_only_the_primary_participant_is_listed_in_the_roster(): void
    {
        $primary = Participant::factory()->create(['name' => 'Primary Person']);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create(['name' => 'Spouse Person']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->getCollection()->pluck('name')->all() === ['Primary Person'],
        );
        $response->assertSee('Spouse Person (spouse)', false);
    }

    #[Test]
    public function when_the_household_has_paid_for_the_participant_and_relation_then_payment_complete_returns_the_primary(): void
    {
        config()->set('tickets.price_per_person', 2000);

        $primary = Participant::factory()->create(['name' => 'Couple Primary']);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create(['name' => 'Couple Spouse']);
        Payment::factory()->for($primary)->create(['amount' => 4000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['status' => 'payment_complete']));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );
    }

    #[Test]
    public function when_the_household_has_partially_paid_then_payment_incomplete_returns_the_primary(): void
    {
        config()->set('tickets.price_per_person', 2000);

        $primary = Participant::factory()->create();
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create();
        Payment::factory()->for($primary)->create(['amount' => 3000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['status' => 'payment_incomplete']));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );
    }

    #[Test]
    public function when_a_relation_has_paid_then_the_household_is_payment_complete(): void
    {
        config()->set('tickets.price_per_person', 2000);

        $primary = Participant::factory()->create();
        $spouse = Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create();
        Payment::factory()->for($primary)->create(['amount' => 2000]);
        Payment::factory()->for($spouse)->create(['amount' => 2000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['status' => 'payment_complete']));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );
    }

    #[Test]
    public function when_the_search_matches_a_relation_then_the_primary_is_listed(): void
    {
        $primary = Participant::factory()->create(['name' => 'Primary Person']);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create(['name' => 'Ruwani Perera']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['search' => 'Ruwani']));

        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );
    }

    #[Test]
    public function when_a_relation_is_attending_then_the_household_matches_the_attending_filter_only(): void
    {
        $primary = Participant::factory()->create(['attending' => false]);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create(['attending' => true]);

        $attending = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'attending']));

        $attending->assertOk();
        $attending->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->is($primary),
        );

        $notAttending = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['attendance' => 'not_attending']));

        $notAttending->assertOk();
        $notAttending->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 0,
        );
    }

    /**
     * @param  list<string>  $expectedNames
     */
    private function assertStatusFilterReturns(string $value, ?ParticipantProgressStatus $expectedStatus, array $expectedNames): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.index', ['status' => $value]));

        $response->assertOk();
        $response->assertViewHas('filters.status', $expectedStatus);
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === count($expectedNames)
                && $participants->getCollection()->pluck('name')->all() === $expectedNames,
        );
    }

    private function seedParticipantsWithProgressStatuses(): void
    {
        config()->set('tickets.price_per_person', 4000);

        Participant::factory()->create(['name' => 'Status Not Paid']);

        $incomplete = Participant::factory()->create(['name' => 'Status Incomplete']);
        Payment::factory()->for($incomplete)->create(['amount' => 1000]);

        $complete = Participant::factory()->create(['name' => 'Status Complete']);
        Payment::factory()->for($complete)->create(['amount' => 4000]);

        $issued = Participant::factory()->create(['name' => 'Status Issued']);
        Payment::factory()->for($issued)->create(['amount' => 4000]);
        IssuedTicket::factory()->for($issued)->create();

        $deactivated = Participant::factory()->create(['name' => 'Status Deactivated']);
        Payment::factory()->for($deactivated)->create(['amount' => 4000]);
        IssuedTicket::factory()->for($deactivated)->deactivated()->create();
    }

    private function assertRosterIsFiltered(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->name === 'Alice Perera',
        );
    }

    private function assertBatchRosterIsShown(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertViewHas(
            'participants',
            fn ($participants): bool => $participants->total() === 1
                && $participants->first()->name === 'Batch Member',
        );
    }
}
