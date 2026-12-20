<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use App\Participation\Services\ParticipantRegisterQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportParticipantRegisterController extends Controller
{
    private const FONT = 'Calibri';

    private const HEADERS = ['Name', null, 'Email', 'Batch', 'Paid', 'Attended'];

    private const HEADER_FILL = 'FF24425C';

    private const PARTICIPANT_FILL = 'FFDCE6F1';

    private const PARTICIPANT_TEXT = 'FF1F3864';

    private const RELATION_TEXT = 'FF9CA3AF';

    private const ATTENDING_TEXT = 'FF047857';

    private const TENTATIVE_TEXT = 'FFB45309';

    private const NOT_ATTENDING_TEXT = 'FF64748B';

    public function __invoke(Request $request, ParticipantRegisterQuery $register): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanViewReports(), 403);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance Register');
        $spreadsheet->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11);

        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A1:F1')->getFont()->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A1:F1')->getFill()->setFillType(Fill::FILL_SOLID);
        $sheet->getStyle('A1:F1')->getFill()->getStartColor()->setARGB(self::HEADER_FILL);
        $sheet->getStyle('A1:F1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A1')->getAlignment()->setIndent(1);
        $sheet->getStyle('C1:F1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $row = 2;

        foreach ($register->families() as $participant) {
            $this->writeRow(
                $sheet,
                $row,
                $participant->name,
                null,
                $participant->email,
                $participant->batch?->name,
                $register->householdPaid($participant),
            );

            $this->styleParticipantRow($sheet, $row);

            $this->styleAttended($sheet, $row, $participant->attendanceStatus());
            $row++;

            foreach ($participant->relatedParticipants as $relation) {
                $this->writeRow(
                    $sheet,
                    $row,
                    $this->personType($relation),
                    $relation->name,
                    $relation->email,
                    $relation->batch?->name,
                    null,
                );

                $this->styleRelationRow($sheet, $row);
                $this->styleAttended($sheet, $row, $relation->attendanceStatus());
                $row++;
            }
        }

        if ($row > 2) {
            $lastRow = $row - 1;

            $sheet->getStyle('E2:E'.$lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('A2:F'.$lastRow)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_HAIR);
            $sheet->getStyle('A2:F'.$lastRow)->getBorders()->getBottom()->getColor()->setARGB('FFD1D5DB');
        }

        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(30);
        $sheet->getColumnDimension('D')->setWidth(10);
        $sheet->getColumnDimension('E')->setWidth(16);
        $sheet->getColumnDimension('F')->setWidth(16);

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
        ?string $email,
        ?float $totalPaid,
    ): void {
        $sheet->fromArray([$name, $relationName, $batch, $email, $totalPaid], null, 'A'.$row);
    }

    private function styleParticipantRow(Worksheet $sheet, int $row): void
    {
        $range = 'A'.$row.':F'.$row;

        $sheet->getRowDimension($row)->setRowHeight(22);
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getFont()->getColor()->setARGB(self::PARTICIPANT_TEXT);
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID);
        $sheet->getStyle($range)->getFill()->getStartColor()->setARGB(self::PARTICIPANT_FILL);
        $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle('A'.$row)->getAlignment()->setIndent(1);
        $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('E'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    private function styleRelationRow(Worksheet $sheet, int $row): void
    {
        $sheet->getRowDimension($row)->setRowHeight(20);
        $sheet->getStyle('A'.$row.':F'.$row)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle('A'.$row)->getFont()->getColor()->setARGB(self::RELATION_TEXT);
        $sheet->getStyle('A'.$row)->getAlignment()->setIndent(3);
        $sheet->getStyle('B'.$row)->getAlignment()->setIndent(1);
        $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    private function styleAttended(Worksheet $sheet, int $row, AttendanceStatus $attended): void
    {
        $cell = 'F'.$row;

        $sheet->setCellValue($cell, $attended->label());
        $sheet->getStyle($cell)->getFont()->getColor()->setARGB($this->attendanceTextColor($attended));
    }

    private function attendanceTextColor(AttendanceStatus $attended): string
    {
        return match ($attended) {
            AttendanceStatus::Attending => self::ATTENDING_TEXT,
            AttendanceStatus::Tentative => self::TENTATIVE_TEXT,
            AttendanceStatus::NotAttending => self::NOT_ATTENDING_TEXT,
        };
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
