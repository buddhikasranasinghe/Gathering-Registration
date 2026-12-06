<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Participation\Entities\Participant;
use PHPUnit\Framework\Attributes\Test;

final class BackfillUserNicknamesCommandTest extends TestCase
{
    #[Test]
    public function when_a_user_has_no_nickname_then_the_participant_call_name_is_copied(): void
    {
        $user = User::factory()->create([
            'name' => 'Asheni Gangadari',
            'email' => 'asheni@example.test',
            'nickname' => null,
        ]);
        Participant::factory()->create([
            'name' => 'Asheni Gangadari',
            'call_name' => 'Petali',
            'email' => 'asheni@example.test',
        ]);

        $this->artisan('users:backfill-nicknames')
            ->expectsOutputToContain('Updated 1 user(s), skipped 0.')
            ->assertSuccessful();

        $user->refresh();

        $this->assertSame('Petali', $user->nickname);
        $this->assertSame('Asheni Gangadari (Petali)', $user->displayName());
    }

    #[Test]
    public function when_a_user_already_has_a_nickname_then_it_is_not_overwritten(): void
    {
        $user = User::factory()->create([
            'email' => 'asheni@example.test',
            'nickname' => 'Existing',
        ]);
        Participant::factory()->create([
            'call_name' => 'Petali',
            'email' => 'asheni@example.test',
        ]);

        $this->artisan('users:backfill-nicknames')->assertSuccessful();

        $this->assertSame('Existing', $user->fresh()->nickname);
    }

    #[Test]
    public function when_the_participant_call_name_is_blank_then_the_user_is_skipped(): void
    {
        $user = User::factory()->create([
            'email' => 'blank@example.test',
            'nickname' => null,
        ]);
        Participant::factory()->create([
            'call_name' => '   ',
            'email' => 'blank@example.test',
        ]);

        $this->artisan('users:backfill-nicknames')
            ->expectsOutputToContain('Updated 0 user(s), skipped 1.')
            ->assertSuccessful();

        $this->assertNull($user->fresh()->nickname);
    }

    #[Test]
    public function when_run_in_dry_mode_then_no_user_is_updated(): void
    {
        $user = User::factory()->create([
            'email' => 'dry@example.test',
            'nickname' => null,
        ]);
        Participant::factory()->create([
            'call_name' => 'Petali',
            'email' => 'dry@example.test',
        ]);

        $this->artisan('users:backfill-nicknames', ['--dry-run' => true])
            ->expectsOutputToContain('Would update 1 user(s), skipped 0.')
            ->assertSuccessful();

        $this->assertNull($user->fresh()->nickname);
    }
}
