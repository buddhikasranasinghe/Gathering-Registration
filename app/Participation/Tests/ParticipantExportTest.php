<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;

final class ParticipantExportTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_exports_then_each_participant_and_relation_is_a_row(): void
    {
        $primary = Participant::factory()->create([
            'name' => 'Asheni Gangadari',
            'nic' => '933040186V',
            'email' => 'asheni@example.test',
        ]);
        Participant::factory()->relationTo($primary, ParticipantRelation::Spouse)->create([
            'name' => 'Nimal Perera',
            'nic' => '912345678V',
            'email' => 'nimal@example.test',
        ]);
        Participant::factory()->create([
            'name' => 'Buddhika',
            'nic' => null,
            'email' => null,
        ]);
        Participant::factory()->archived()->create([
            'name' => 'Archived Person',
            'nic' => '900000000V',
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.export'));

        $response->assertOk();

        $this->assertSame([
            ['Name', 'NIC', 'Email'],
            ['Asheni Gangadari', '933040186V', 'asheni@example.test'],
            ['Nimal Perera', '912345678V', 'nimal@example.test'],
            ['Buddhika', null, null],
        ], $this->rowsFrom($response));
    }

    #[Test]
    public function when_a_batch_filter_is_applied_then_only_that_batch_is_exported(): void
    {
        $batchForty = Batch::factory()->create(['name' => '40']);
        $batchThirtySeven = Batch::factory()->create(['name' => '37']);

        $inBatch = Participant::factory()->create([
            'name' => 'In Forty',
            'batch_id' => $batchForty->id,
        ]);
        Participant::factory()->relationTo($inBatch, ParticipantRelation::Spouse)->create([
            'name' => 'Spouse Forty',
        ]);
        Participant::factory()->create([
            'name' => 'Other Batch',
            'batch_id' => $batchThirtySeven->id,
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.export', ['batch_id' => $batchForty->id]));

        $response->assertOk();

        $this->assertSame([
            ['Name', 'NIC', 'Email'],
            ['In Forty', null, null],
            ['Spouse Forty', null, null],
        ], $this->rowsFrom($response));
    }

    #[Test]
    public function when_a_non_super_admin_tries_to_export_then_it_is_forbidden(): void
    {
        $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('participants.export'))
            ->assertForbidden();
    }

    /**
     * @return array<int, array<int, ?string>>
     */
    private function rowsFrom(TestResponse $response): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'participants-export-');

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
