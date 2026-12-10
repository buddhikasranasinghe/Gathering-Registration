<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class MarkAttendeeAttendanceRequest extends FormRequest
{
    use AuthorizesCounterAttendee;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ticket_number' => ['required', 'string', 'max:50'],
        ];
    }
}
