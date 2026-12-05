<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Services\TicketEligibilityService;
use App\Participation\Services\TicketPriceCalculator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShowParticipantController extends Controller
{
    private const TABS = ['participant', 'payment', 'ticket'];

    public function __invoke(
        Request $request,
        Participant $participant,
        TicketPriceCalculator $ticketPriceCalculator,
        TicketEligibilityService $ticketEligibility,
    ): View {
        $user = $request->user();

        $this->authorizeAccess($user, $participant);

        $participant->load([
            'batch:id,name',
            'relatedParticipants' => fn ($query) => $query->orderBy('name')->orderBy('id'),
            'relatedParticipants.payments' => fn ($query) => $query->select('id', 'participant_id', 'amount'),
            'attendanceChanges' => fn ($query) => $query->with('changedBy:id,name')->latest(),
            'payments' => fn ($query) => $query
                ->with(['recordedBy:id,name', 'updatedBy:id,name'])
                ->latest('paid_at')
                ->latest('id'),
            'issuedTickets' => fn ($query) => $query->with('issuedBy:id,name')->latest('issued_at')->latest('id'),
        ]);

        $activeTab = $request->string('tab')->toString();
        $priceBreakdown = $ticketPriceCalculator->calculate($participant);
        $assessment = $ticketEligibility->assess($participant);
        $linkedUser = $user->activeCanViewAdmin() && $participant->email !== null
            ? User::query()->where('email', $participant->email)->with(['batch:id,name', 'roles:id,name'])->first()
            : null;

        return view('participants.show', [
            'participant' => $participant,
            'paymentHistory' => $this->paymentHistory($participant),
            'summary' => [
                'ticketPrice' => $assessment['ticketPrice'],
                'totalPaid' => $assessment['totalPaid'],
                'remaining' => $assessment['remaining'],
                'refund' => $assessment['refund'],
            ],
            'priceBreakdown' => $priceBreakdown['lines'],
            'ticketEligibility' => [
                'canGenerate' => $assessment['canGenerate'],
                'message' => $assessment['message'],
            ],
            'progressStatus' => $ticketEligibility->progressStatus($participant),
            'hasIssuedTickets' => $participant->issuedTickets->isNotEmpty(),
            'canManage' => $user->activeCanManageParticipants(),
            'canCreateUserAccount' => $user->activeCanViewAdmin(),
            'linkedUser' => $linkedUser,
            'activeTab' => in_array($activeTab, self::TABS, true) ? $activeTab : 'participant',
        ]);
    }

    private function authorizeAccess(User $user, Participant $participant): void
    {
        if ($user->activeIsBatchScoped() && $participant->batch_id !== $user->batch_id) {
            abort(404);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paymentHistory(Participant $participant): array
    {
        return $participant->payments
            ->map(fn (Payment $payment): array => [
                'id' => $payment->getKey(),
                'date' => $payment->paid_at->format('j M Y'),
                'rawDate' => $payment->paid_at->toDateString(),
                'amount' => number_format((float) $payment->amount, 2),
                'rawAmount' => $payment->amount,
                'method' => $payment->method->label(),
                'methodValue' => $payment->method->value,
                'addedBy' => $payment->addedBy(),
                'updatedBy' => $payment->lastUpdatedBy() ?? '—',
                'attachments' => $payment->slip_path === null
                    ? []
                    : [[
                        'name' => $payment->slipDisplayName() ?? 'Payment slip',
                        'url' => route('participants.payments.slip', [$participant, $payment]),
                        'downloadUrl' => route('participants.payments.slip', [$participant, $payment, 'download' => 1]),
                        'pdfUrl' => route('participants.payments.slip.preview', [$participant, $payment]),
                        'kind' => $payment->slipPreviewKind() ?? 'pdf',
                    ]],
            ])
            ->values()
            ->all();
    }
}
