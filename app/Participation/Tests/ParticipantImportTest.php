<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\ImportStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantImportRun;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Services\ParticipantImportRow;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ParticipantImportTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_uploads_a_csv_then_participants_are_imported_immediately(): void
    {
        $user = User::factory()->superAdmin()->create();
        $batch = $this->batchForImport();

        $response = $this->actingAs($user)->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $this->assertCsvWasImported($response, $user, $batch);
    }

    #[Test]
    public function after_a_successful_import_then_the_roster_reopens_the_import_panel(): void
    {
        $user = User::factory()->superAdmin()->create();
        $this->batchForImport();

        $response = $this->actingAs($user)->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $response->assertRedirect();
        $response->assertSessionHas('showImportPanel', true);

        $roster = $this->actingAs($user)->get(route('participants.index'));

        $roster->assertOk();
        $roster->assertSee('data-slide-over-auto-open', false);
    }

    #[Test]
    public function after_a_validation_failure_then_the_roster_reopens_the_import_panel(): void
    {
        $user = User::factory()->superAdmin()->create();

        $roster = $this->actingAs($user)
            ->from(route('participants.index'))
            ->followingRedirects()
            ->post(
                route('participants.import'),
                ['file' => UploadedFile::fake()->create('participants.txt', 1, 'text/plain')],
            );

        $roster->assertOk();
        $roster->assertSee('data-slide-over-auto-open', false);
        $roster->assertSee('The file', false);
    }

    #[DataProvider('tentativeAttendanceValues')]
    #[Test]
    public function it_maps_tentative_spreadsheet_values_to_the_tentative_status(string $value): void
    {
        $row = ParticipantImportRow::fromCells([
            '',
            'Maybe Person',
            '',
            '',
            '0773370555',
            $value,
            '',
            '',
            '',
            '933040186V',
            'Ruwani Perera',
        ], 2);

        $this->assertNotNull($row);
        $this->assertSame(AttendanceStatus::Tentative, $row->attributes()['spouse_attendance_status']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tentativeAttendanceValues(): array
    {
        return [
            'maybe' => ['maybe'],
            'tentative' => ['tentative'],
            'not sure' => ['not sure'],
        ];
    }

    #[Test]
    public function when_an_imported_row_matches_a_participant_with_manual_attendance_then_attendance_is_preserved(): void
    {
        $this->batchForImport();
        $participant = Participant::factory()->imported()->create([
            'attending' => false,
            'attendance_manually_set' => true,
        ]);
        $relation = Participant::factory()->relationTo($participant, ParticipantRelation::Spouse)->create([
            'name' => 'R.M.T Sooryamali',
            'attending' => false,
            'attendance_manually_set' => true,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $response->assertRedirect();
        $participant->refresh();
        $relation->refresh();

        $this->assertFalse($participant->attending);
        $this->assertFalse($relation->attending);
        $this->assertSame('R.M.T Sooryamali', $relation->name);
    }

    #[Test]
    public function when_an_imported_spouse_attendance_changes_then_the_relation_is_updated(): void
    {
        $this->batchForImport();
        $participant = Participant::factory()->imported()->create([
            'phone' => '0773370555',
            'attending' => true,
        ]);
        $relation = Participant::factory()->relationTo($participant, ParticipantRelation::Spouse)->create([
            'name' => 'R.M.T Sooryamali',
            'attending' => false,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $response->assertRedirect();
        $this->assertTrue($relation->refresh()->attending);
    }

    #[Test]
    public function when_an_imported_spouse_attendance_says_maybe_then_the_partner_is_tentative(): void
    {
        $this->batchForImport();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => UploadedFile::fake()->createWithContent('participants.csv', implode("\n", [
                'Timestamp,Name,Call name,Batch,Phone,Spouse attending,,,,NIC,Spouse name,',
                ',Uncertain Partner,,EXCEL BATCH 37,0773370557,Maybe,,,,933040187V,Ruwani Perera,',
            ]))],
        );

        $response->assertRedirect();

        $participant = Participant::query()->where('name', 'Uncertain Partner')->sole();
        $relation = $participant->relatedParticipants()->sole();

        $this->assertSame(AttendanceStatus::Tentative, $relation->attendance_status);
        $this->assertFalse($relation->attending);
    }

    #[Test]
    public function when_an_imported_row_has_no_spouse_attendance_then_the_partner_is_not_attending(): void
    {
        $this->batchForImport();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => UploadedFile::fake()->createWithContent('participants.csv', implode("\n", [
                'Timestamp,Name,Call name,Batch,Phone,Spouse attending,,,,NIC,Spouse name,',
                ',Partner Without Flag,,EXCEL BATCH 37,0773370556,No,,,,933040187V,Ruwani Perera,',
            ]))],
        );

        $response->assertRedirect();

        $participant = Participant::query()->where('name', 'Partner Without Flag')->sole();
        $relation = $participant->relatedParticipants()->sole();

        $this->assertSame('Ruwani Perera', $relation->name);
        $this->assertFalse($relation->attending);
    }

    #[Test]
    public function when_a_super_admin_uploads_an_excel_file_then_participants_are_imported_immediately(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->xlsxUpload()],
        );

        $this->assertExcelWasImported($response);
    }

    #[Test]
    public function when_an_imported_row_matches_an_archived_participant_then_the_participant_is_not_changed(): void
    {
        $this->batchForImport();
        $participant = Participant::factory()->imported()->archived()->create(['name' => 'Archived Name']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $this->assertArchivedParticipantWasNotChanged($response, $participant);
    }

    #[Test]
    public function when_an_imported_row_matches_a_self_registered_participant_then_a_new_imported_participant_is_created(): void
    {
        $this->batchForImport();
        Participant::factory()->registered()->create(['phone' => '0773370555']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $this->assertSelfRegisteredParticipantWasNotChanged($response);
    }

    #[Test]
    public function when_an_imported_participant_has_a_user_account_then_the_user_batch_is_synced(): void
    {
        $batch = $this->batchForImport();
        $user = User::factory()->for(Batch::factory())->create(['email' => 'chathuranga@example.com']);
        Participant::factory()->imported()->create([
            'email' => $user->email,
            'phone' => '0773370555',
            'nic' => '933040186V',
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $response->assertRedirect();
        $this->assertSame($batch->getKey(), $user->refresh()->batch_id);
    }

    #[Test]
    public function when_the_uploaded_file_has_an_invalid_extension_then_it_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => UploadedFile::fake()->create('participants.txt', 1, 'text/plain')],
        );

        $response->assertSessionHasErrors('file');
    }

    #[Test]
    public function when_an_imported_row_has_an_unknown_batch_mapper_then_the_row_is_skipped(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $this->assertUnknownBatchRowWasSkipped($response);
    }

    #[DataProvider('nonSuperAdminRoles')]
    #[Test]
    public function when_a_non_super_admin_uploads_a_file_then_it_is_forbidden(UserRole $role): void
    {
        $user = match ($role) {
            UserRole::Admin => User::factory()->admin()->create(),
            UserRole::MainTreasurer => User::factory()->mainTreasurer()->create(),
            default => User::factory()->create(),
        };

        $response = $this->actingAs($user)->post(
            route('participants.import'),
            ['file' => $this->csvUpload()],
        );

        $response->assertForbidden();
    }

    #[Test]
    public function when_a_guest_uploads_a_file_then_it_redirects_to_login(): void
    {
        $response = $this->post(route('participants.import'), ['file' => $this->csvUpload()]);

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonSuperAdminRoles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'main_treasurer' => [UserRole::MainTreasurer],
            'participant' => [UserRole::User],
        ];
    }

    private function csvUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('participants.csv', implode("\n", [
            'Timestamp,Name,Call name,Batch,Phone,Spouse attending,,,,NIC,Spouse name,',
            ',Chathuranga Ranasingh,Cos,"  EXCEL BATCH 37  ",0773370555,Yes,,,,933040186V,R.M.T Sooryamali,',
        ]));
    }

    private function xlsxUpload(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Timestamp', 'Name', 'Call name', 'Batch', 'Phone', 'Spouse attending', '', '', '', 'NIC', 'Spouse name'],
            ['', 'Ishara Weerasinghe', '', '', '0766035512', 'No', '', '', '', '', ''],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'participants-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile($path, 'participants.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function batchForImport(): Batch
    {
        return Batch::factory()->create([
            'name' => 'Batch Thirty Seven',
            'excel_mapper_name' => 'excel batch 37',
        ]);
    }

    private function assertCsvWasImported($response, User $user, Batch $batch): void
    {
        $response->assertRedirect();

        $run = ParticipantImportRun::query()->sole();
        $participant = Participant::query()->whereNull('primary_participant_id')->sole();

        $this->assertSame(ImportStatus::Completed, $run->status);
        $this->assertSame('participants.csv', $run->source_name);
        $this->assertSame($user->getKey(), $run->requested_by);
        $this->assertSame(1, $run->added_count);
        $this->assertSame('Chathuranga Ranasingh', $participant->name);
        $this->assertSame('nic:933040186V', $participant->import_key);
        $this->assertSame($batch->getKey(), $participant->batch_id);

        $relation = $participant->relatedParticipants()->sole();

        $this->assertSame('R.M.T Sooryamali', $relation->name);
        $this->assertSame(ParticipantRelation::Spouse, $relation->relation);
        $this->assertTrue($relation->attending);
    }

    private function assertExcelWasImported($response): void
    {
        $response->assertRedirect();

        $this->assertSame(
            'Ishara Weerasinghe',
            Participant::query()->whereNull('primary_participant_id')->sole()->name,
        );
    }

    private function assertArchivedParticipantWasNotChanged($response, Participant $participant): void
    {
        $response->assertRedirect();
        $participant->refresh();

        $this->assertSame('Archived Name', $participant->name);
        $this->assertSame(1, ParticipantImportRun::query()->sole()->unchanged_count);
    }

    private function assertSelfRegisteredParticipantWasNotChanged($response): void
    {
        $response->assertRedirect();

        $this->assertSame(2, Participant::query()->whereNull('primary_participant_id')->count());
        $this->assertSame(1, Participant::query()->whereNotNull('import_key')->count());
    }

    private function assertUnknownBatchRowWasSkipped($response): void
    {
        $response->assertRedirect();

        $run = ParticipantImportRun::query()->sole();

        $this->assertSame(0, Participant::query()->count());
        $this->assertSame(1, $run->skipped_count);
        $this->assertSame([
            ['row' => 2, 'reason' => 'Unknown batch mapping: excel batch 37.'],
        ], $run->skipped_rows);
    }
}
