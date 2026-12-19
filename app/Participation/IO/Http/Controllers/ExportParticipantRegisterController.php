<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Services\ParticipantRegisterQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportParticipantRegisterController extends Controller
{
    private const HEADERS = ['Name', null, 'Batch', 'Paid', 'Attended'];

    public function __invoke(Request $request, ParticipantRegisterQuery $register): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanViewReports(), 403);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance Register');

        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);
        $sheet->getStyle('A1:E1')->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);

        $row = 2;

        foreach ($register->families() as $participant) {
            $this->writeRow(
                $sheet,
                $row++,
                $participant->name,
                null,
                $participant->batch?->name,
                $register->householdPaid($participant),
                $participant->attendanceStatus()->label(),
            );

            foreach ($participant->relatedParticipants as $relation) {
                $this->writeRow(
                    $sheet,
                    $row++,
                    $this->personType($relation),
                    $relation->name,
                    $relation->batch?->name,
                    null,
                    $relation->attendanceStatus()->label(),
                );
            }
        }

        if ($row > 2) {
            $sheet->getStyle('D2:D'.($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $sheet->getColumnDimension('A')->setWidth(32);
        $sheet->getColumnDimension('B')->setWidth(32);
        $sheet->getColumnDimension('C')->setWidth(10);
        $sheet->getColumnDimension('D')->setWidth(14);
        $sheet->getColumnDimension('E')->setWidth(16);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'participant-attendance-register-'.now()->toDateString().'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function writeRow(
        Worksheet $sheet,
        int $row,
        string $name,
        ?string $relationName,
        ?string $batch,
        ?float $totalPaid,
        string $attended,
    ): void {
        $sheet->fromArray([$name, $relationName, $batch, $totalPaid, $attended], null, 'A'.$row);
    }

    private function personType(Participant $participant): string
    {
        return match ($participant->relation) {
            ParticipantRelation::Spouse => 'Partner',
            ParticipantRelation::Child => 'Child',
            null => 'Participant',
        };
    }
}
