<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Requests;

use App\Foundation\IO\Http\Rules\DirectUploadKey;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\FundTransferMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMainFundTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isMainTreasurer() || $user->isSuperAdmin());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'activity_id' => ['nullable', 'integer', Rule::exists('activities', 'id')],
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
                if ($validator->errors()->hasAny(['to_user_id', 'activity_id'])) {
                    return;
                }

                $recipient = User::query()->find($this->integer('to_user_id'));

                if ($recipient === null) {
                    return;
                }

                $activityId = $this->integer('activity_id');
                $activity = $activityId > 0 ? Activity::query()->find($activityId) : null;

                if ($recipient->getKey() === $this->user()?->getKey()) {
                    if ($activity === null || ! $activity->hasOrganiser($recipient)) {
                        $validator->errors()->add('to_user_id', 'Choose an activity you organise to send money to yourself.');
                    }

                    return;
                }

                if ($activity !== null) {
                    if (! $activity->hasOrganiser($recipient)) {
                        $validator->errors()->add('activity_id', 'Choose an activity that this organiser is organising.');
                    }

                    return;
                }

                if ($recipient->isBatchTreasurer() && $recipient->batch_id !== null) {
                    return;
                }

                if (! $recipient->organisedActivities()->exists()) {
                    $validator->errors()->add('to_user_id', 'Choose a batch treasurer or an organiser.');

                    return;
                }

                $validator->errors()->add('activity_id', 'Choose an activity that this organiser is organising.');
            },
        ];
    }
}
