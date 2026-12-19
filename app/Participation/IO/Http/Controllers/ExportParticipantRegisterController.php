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
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportParticipantRegisterController extends Controller
{
    private const HEADERS = ['Person Type', 'Name', 'Batch', 'Total Amount Paid (LKR)', 'Attended?'];

    public function __invoke(Request $request, ParticipantRegisterQuery $register): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanViewReports(), 403);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance Register');

        $sheet->setCellValue('A1', 'EVENT FAMILY & ATTENDANCE REGISTER');
        $sheet->mergeCells('A1:E1');
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getFont()->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID);
        $sheet->getStyle('A1')->getFill()->getStartColor()->setARGB('FF1F3864');
        $sheet->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->fromArray(self::HEADERS, null, 'A3');
        $sheet->getStyle('A3:E3')->getFont()->setBold(true);
        $sheet->getStyle('A3:E3')->getFont()->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A3:E3')->getFill()->setFillType(Fill::FILL_SOLID);
        $sheet->getStyle('A3:E3')->getFill()->getStartColor()->setARGB('FF2E5C8A');

        $row = 4;

        foreach ($register->families() as $participant) {
            $this->writeRow(
                $sheet,
                $row++,
                'Participant',
                $participant->name,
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

        if ($row > 4) {
            $sheet->getStyle('D4:D'.($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $sheet->getColumnDimension('A')->setWidth(16);
        $sheet->getColumnDimension('B')->setWidth(32);
        $sheet->getColumnDimension('C')->setWidth(10);
        $sheet->getColumnDimension('D')->setWidth(26);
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
        string $personType,
        string $name,
        ?string $batch,
        ?float $totalPaid,
        string $attended,
    ): void {
        $sheet->fromArray([$personType, $name, $batch, $totalPaid, $attended], null, 'A'.$row);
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
