<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use PHPUnit\Framework\Attributes\Test;

final class BackfillParticipantEmailsCommandTest extends TestCase
{
    #[Test]
    public function when_a_participant_has_no_email_then_the_last_ticket_recipient_is_copied(): void
    {
        $participant = Participant::factory()->create(['email' => null]);

        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => 'older@example.test',
            'emailed_at' => now()->subDay(),
        ]);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => 'latest@example.test',
            'emailed_at' => now(),
        ]);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => null,
            'emailed_at' => now()->addMinute(),
        ]);

        $this->artisan('participants:backfill-emails')
            ->expectsOutputToContain('Updated 1 participant(s), skipped 0.')
            ->assertSuccessful();

        $this->assertSame('latest@example.test', $participant->fresh()->email);
    }

    #[Test]
    public function when_a_participant_already_has_an_email_then_it_is_not_overwritten(): void
    {
        $participant = Participant::factory()->create(['email' => 'existing@example.test']);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => 'ticket@example.test',
            'emailed_at' => now(),
        ]);

        $this->artisan('participants:backfill-emails')->assertSuccessful();

        $this->assertSame('existing@example.test', $participant->fresh()->email);
    }

    #[Test]
    public function when_a_participant_is_archived_then_it_is_skipped(): void
    {
        $participant = Participant::factory()->archived()->create(['email' => null]);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => 'ticket@example.test',
            'emailed_at' => now(),
        ]);

        $this->artisan('participants:backfill-emails')
            ->expectsOutputToContain('Updated 0 participant(s), skipped 0.')
            ->assertSuccessful();

        $this->assertNull($participant->fresh()->email);
    }

    #[Test]
    public function when_no_ticket_has_a_recipient_then_the_participant_is_skipped(): void
    {
        $participant = Participant::factory()->create(['email' => null]);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => null,
            'emailed_at' => null,
        ]);

        $this->artisan('participants:backfill-emails')
            ->expectsOutputToContain('Updated 0 participant(s), skipped 1.')
            ->assertSuccessful();

        $this->assertNull($participant->fresh()->email);
    }

    #[Test]
    public function when_run_in_dry_mode_then_no_participant_is_updated(): void
    {
        $participant = Participant::factory()->create(['email' => null]);
        IssuedTicket::factory()->for($participant)->create([
            'emailed_to' => 'ticket@example.test',
            'emailed_at' => now(),
        ]);

        $this->artisan('participants:backfill-emails', ['--dry-run' => true])
            ->expectsOutputToContain('Would update 1 participant(s), skipped 0.')
            ->assertSuccessful();

        $this->assertNull($participant->fresh()->email);
    }
}
