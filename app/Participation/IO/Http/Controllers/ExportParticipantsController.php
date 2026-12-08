<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Services\ParticipantRosterQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportParticipantsController extends Controller
{
    public function __invoke(Request $request, ParticipantRosterQuery $roster): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanViewAdmin(), 403);

        $participants = $roster->query($user, $roster->filters($request))
            ->with(['relatedParticipants' => fn ($query) => $query
                ->whereNull('archived_at')
                ->orderBy('id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Name', 'NIC', 'Email'], null, 'A1');

        $row = 2;

        foreach ($participants as $participant) {
            $sheet->fromArray([$participant->name, $participant->nic, $participant->email], null, 'A'.$row++);

            foreach ($participant->relatedParticipants as $relation) {
                $sheet->fromArray([$relation->name, $relation->nic, $relation->email], null, 'A'.$row++);
            }
        }

        $sheet->getColumnDimension('A')->setWidth(45);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(35);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'participants-export-'.now()->toDateString().'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
