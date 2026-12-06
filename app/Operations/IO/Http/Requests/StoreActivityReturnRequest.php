<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Foundation\IO\Http\Rules\DirectUploadKey;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\FundTransferMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreActivityReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Activity $activity */
        $activity = $this->route('activity');

        return $this->user()?->activeCanWorkOnActivity($activity) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(FundTransferMethod::values())],
            'reference' => ['nullable', 'string', 'max:255'],
            'receipt_key' => ['nullable', 'string', new DirectUploadKey(UploadPurpose::FundTransferReceipt)],
            'note' => ['nullable', 'string', 'max:1000'],
            'handed_over_at' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('to_user_id')) {
                    return;
                }

                $recipient = User::query()->find($this->integer('to_user_id'));

                if ($recipient === null) {
                    return;
                }

                if ($recipient->getKey() === $this->user()?->getKey()
                    && $this->user()?->activeDuty() !== Duty::Organiser) {
                    $validator->errors()->add('to_user_id', 'You cannot hand money over to yourself.');

                    return;
                }

                if (! $recipient->isMainTreasurer() && ! ($recipient->isBatchTreasurer() && $recipient->batch_id !== null)) {
                    $validator->errors()->add('to_user_id', 'Choose the Main Treasurer or a batch treasurer.');
                }
            },
        ];
    }
}
