<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Entities\Payment;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;

final class ParticipantRegisterExportTest extends TestCase
{
    #[Test]
    public function when_exported_then_each_family_is_grouped_with_person_types_batches_and_household_totals(): void
    {
        $batchForty = Batch::factory()->create(['name' => '40']);
        $batchThirtyEight = Batch::factory()->create(['name' => '38']);

        $primary = Participant::factory()->create([
            'name' => 'Nimal Perera',
            'batch_id' => $batchForty->id,
            'attendance_status' => AttendanceStatus::Attending,
        ]);
        $partner = Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create([
            'name' => 'Kumari Perera',
            'batch_id' => $batchThirtyEight->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        $child = Participant::factory()->relationTo($primary, ParticipantRelation::Child)->create([
            'name' => 'Sahan Perera',
            'batch_id' => null,
            'attendance_status' => AttendanceStatus::NotAttending,
        ]);

        Payment::factory()->create(['participant_id' => $primary->id, 'amount' => 10000]);
        Payment::factory()->create(['participant_id' => $partner->id, 'amount' => 5000]);
        Payment::factory()->create(['participant_id' => $child->id, 'amount' => 2500]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('reports.participant-register.export'));

        $response->assertOk();

        $this->assertSame([
            ['EVENT FAMILY & ATTENDANCE REGISTER', null, null, null, null],
            [null, null, null, null, null],
            ['Person Type', 'Name', 'Batch', 'Total Amount Paid (LKR)', 'Attended?'],
            ['Participant', 'Nimal Perera', '40', '17,500.00', 'Attending'],
            ['Partner', 'Kumari Perera', '38', null, 'Tentative'],
            ['Child', 'Sahan Perera', null, null, 'Not attending'],
        ], $this->rowsFrom($response));
    }

    #[Test]
    public function when_records_are_archived_then_they_and_their_payments_are_excluded(): void
    {
        $primary = Participant::factory()->create(['name' => 'Amal Silva']);
        $archivedRelation = Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create([
            'name' => 'Old Partner',
            'archived_at' => now(),
        ]);
        Payment::factory()->create(['participant_id' => $archivedRelation->id, 'amount' => 9000]);
        Payment::factory()->create(['participant_id' => $primary->id, 'amount' => 1000]);

        $archivedPrimary = Participant::factory()->archived()->create(['name' => 'Archived Person']);
        Participant::factory()->relationTo($archivedPrimary, ParticipantRelation::Child)->create(['name' => 'Archived Child']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('reports.participant-register.export'));

        $response->assertOk();

        $this->assertSame([
            ['EVENT FAMILY & ATTENDANCE REGISTER', null, null, null, null],
            [null, null, null, null, null],
            ['Person Type', 'Name', 'Batch', 'Total Amount Paid (LKR)', 'Attended?'],
            ['Participant', 'Amal Silva', null, '1,000.00', 'Attending'],
        ], $this->rowsFrom($response));
    }

    #[Test]
    public function when_a_main_treasurer_exports_then_it_is_allowed(): void
    {
        Participant::factory()->create(['name' => 'Row One']);

        $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('reports.participant-register.export'))
            ->assertOk();
    }

    #[Test]
    public function when_a_batch_treasurer_opens_the_reports_then_it_is_forbidden(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.participant-register.export'))
            ->assertForbidden();
    }

    #[Test]
    public function when_a_super_admin_opens_the_reports_then_the_register_is_listed(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Event family &amp; attendance register', false)
            ->assertSee(route('reports.participant-register.export'), false);
    }

    /**
     * @return array<int, array<int, ?string>>
     */
    private function rowsFrom(TestResponse $response): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'participant-register-export-');

        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $spreadsheet->disconnectWorksheets();

        @unlink($path);

        return array_map(
            static fn (array $row): array => array_map(
                static fn (mixed $cell): ?string => $cell === null ? null : (string) $cell,
                $row,
            ),
            $rows,
        );
    }
}
