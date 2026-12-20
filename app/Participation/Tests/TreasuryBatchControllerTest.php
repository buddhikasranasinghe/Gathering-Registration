<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Entities\Payment;
use PHPUnit\Framework\Attributes\Test;

final class TreasuryBatchControllerTest extends TestCase
{
    #[Test]
    public function test_main_treasurer_views_any_batch_treasury(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Ada Lovelace']);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.batches.show', ['batch' => $batch, 'tab' => 'settled']));

        $response->assertOk();
        $response->assertSeeText('Ada Lovelace');
        $response->assertSeeText('4,000.00');
        $response->assertDontSee('name="attention_batch"', false);
        $response->assertDontSeeText('Activity funds');
        $response->assertDontSeeText('All recorded payments');
        $response->assertDontSeeText('Still to be collected');
        $response->assertDontSeeText('Collected above the expected amount');
        $response->assertViewHas('batch', fn (Batch $viewBatch): bool => $viewBatch->is($batch));
        $response->assertViewHas('section', 'participants');
        $response->assertViewHas('filters', fn (array $filters): bool => $filters['activeTab'] === 'settled');
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['participants'] === 1
            && $totals['expected'] === 4000.0
            && $totals['collected'] === 4000.0
            && $totals['settled'] === 1);
        $response->assertViewHas('settled', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['name'] === 'Ada Lovelace');
    }

    #[Test]
    public function test_batch_treasurer_views_their_own_batch_with_visible_batch_identity(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => '40']);
        Participant::factory()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs(User::factory()->admin()->create(['batch_id' => $batch->id]))
            ->get(route('treasury.batches.show', $batch));

        $response->assertOk();
        $response->assertSeeText('Treasurer — 40');
        $response->assertSeeText('All recorded payments');
        $response->assertSeeText('Still to be collected');
        $response->assertSeeText('Collected above the expected amount');
        $response->assertDontSeeText('Back to treasury');
        $response->assertDontSeeText('Open roster');
        $response->assertDontSeeText('Recent payments');
        $response->assertDontSeeText('Activity funds');
        $response->assertViewHas('section', 'overview');
    }

    #[Test]
    public function test_expected_card_hints_attending_people_instead_of_households(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => '37']);
        $primary = Participant::factory()->create(['batch_id' => $batch->id]);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create();
        Payment::factory()->for($primary)->create(['amount' => '8000.00']);

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('treasury.batches.show', $batch));

        $response->assertOk();
        $response->assertSeeText('2 attendees');
        $response->assertDontSeeText('households');
        $response->assertDontSeeText('Expected breakdown');
    }

    #[Test]
    public function test_batch_handovers_section_shows_send_and_receive_tabs(): void
    {
        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $sendResponse = $this->actingAs($treasurer)->get(route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
        ]));

        $sendResponse->assertOk();
        $sendResponse->assertSeeText('Send');
        $sendResponse->assertSeeText('Receive');
        $sendResponse->assertSeeText('Record handover');
        $sendResponse->assertDontSeeText('All recorded payments');
        $sendResponse->assertDontSeeText('Still to be collected');
        $sendResponse->assertDontSeeText('Collected above the expected amount');
        $sendResponse->assertViewHas('direction', 'send');

        $receiveResponse = $this->actingAs($treasurer)->get(route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
            'direction' => 'receive',
        ]));

        $receiveResponse->assertOk();
        $receiveResponse->assertSeeText('Money received');
        $receiveResponse->assertViewHas('direction', 'receive');
    }

    #[Test]
    public function test_unknown_batch_treasury_section_falls_back_to_overview(): void
    {
        $batch = Batch::factory()->create(['name' => '40']);

        $response = $this->actingAs(User::factory()->admin()->create(['batch_id' => $batch->id]))
            ->get(route('treasury.batches.show', ['batch' => $batch, 'section' => 'unknown']));

        $response->assertOk();
        $response->assertSeeText('Action required');
        $response->assertViewHas('section', 'overview');
    }

    #[Test]
    public function test_batch_treasurer_cannot_view_another_batch_treasury(): void
    {
        $treasurer = User::factory()->admin()->create();
        $otherBatch = Batch::factory()->create();

        $response = $this->actingAs($treasurer)->get(route('treasury.batches.show', $otherBatch));

        $response->assertNotFound();
    }

    #[Test]
    public function test_batch_treasurer_without_a_batch_cannot_view_a_batch_treasury(): void
    {
        $treasurer = User::factory()->create(['role' => UserRole::Admin, 'batch_id' => null]);
        $batch = Batch::factory()->create();

        $response = $this->actingAs($treasurer)->get(route('treasury.batches.show', $batch));

        $response->assertNotFound();
    }

    #[Test]
    public function test_settled_tab_search_limits_settled_participants(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $ada = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Ada Paid']);
        $grace = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Grace Paid']);
        Payment::factory()->for($ada)->create(['amount' => '4000.00']);
        Payment::factory()->for($grace)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('treasury.batches.show', ['batch' => $batch, 'tab' => 'settled', 'settled_search' => 'Ada']));

        $response->assertOk();
        $response->assertDontSee('>Remaining</th>', false);
        $response->assertSeeText('Ada Paid');
        $response->assertDontSeeText('Grace Paid');
        $response->assertViewHas('settled', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['name'] === 'Ada Paid');
    }

    #[Test]
    public function test_needs_attention_tab_search_limits_participants_needing_attention(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Ada Owed']);
        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Grace Owed']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('treasury.batches.show', ['batch' => $batch, 'tab' => 'attention', 'attention_search' => 'Ada']));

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
    public function test_regular_user_is_forbidden_from_the_batch_treasury(): void
    {
        $batch = Batch::factory()->create();

        $response = $this->actingAs(User::factory()->create())->get(route('treasury.batches.show', $batch));

        $response->assertForbidden();
    }

    #[Test]
    public function test_guest_is_redirected_to_login_from_the_batch_treasury(): void
    {
        $batch = Batch::factory()->create();

        $response = $this->get(route('treasury.batches.show', $batch));

        $response->assertRedirect(route('login'));
    }
}
