<?php

declare(strict_types=1);

namespace App\Participation\UseCases;

use App\Participation\Entities\Participant;
use App\Participation\IO\Mail\TicketMail;
use App\Participation\Services\TicketStorage;
use App\Participation\UseCases\Requests\ResendTicketRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ResendTicketUseCase
{
    public function __construct(private TicketStorage $storage) {}

    public function handle(ResendTicketRequest $request): void
    {
        $ticket = $request->ticket;

        if (! $ticket->isActive()) {
            throw ValidationException::withMessages(['ticket' => 'A deactivated ticket cannot be emailed.']);
        }

        if (! $this->storage->exists($ticket->file_path, $ticket->file_disk)) {
            throw ValidationException::withMessages(['ticket' => 'The ticket file is missing from storage.']);
        }

        Mail::to($request->recipient)->send(new TicketMail($ticket, $request->recipient));

        $ticket->increment('email_send_count', 1, [
            'emailed_at' => now(),
            'emailed_to' => $request->recipient,
        ]);

        $participant = $ticket->participant;

        if ($participant !== null && $participant->email === null) {
            $this->copyRecipientEmailToParticipant($participant, $request->recipient);
        }
    }

    /**
     * The email column is unique, so a recipient owned by another participant is left alone.
     */
    private function copyRecipientEmailToParticipant(Participant $participant, string $recipient): void
    {
        $taken = Participant::query()
            ->whereKeyNot($participant->getKey())
            ->whereRaw('LOWER(email) = ?', [Str::lower($recipient)])
            ->exists();

        if ($taken) {
            return;
        }

        try {
            $participant->forceFill(['email' => $recipient])->save();
        } catch (QueryException $exception) {
            report($exception);
        }
    }
}
