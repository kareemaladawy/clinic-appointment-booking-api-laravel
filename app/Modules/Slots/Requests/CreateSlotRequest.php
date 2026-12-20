<?php

namespace App\Modules\Slots\Requests;

use App\Infrastructure\Constants\BookingLimits;
use App\Infrastructure\Http\Requests\ApiRequest;
use App\Infrastructure\Http\Rules\IsoDateTime;
use App\Support\Time\IsoTime;
use App\Support\Time\Period;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** { startsAt, endsAt }: end after start, duration between 5 minutes and 8 hours (FR-017). */
final class CreateSlotRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'startsAt' => ['required', 'string', new IsoDateTime],
            'endsAt' => ['required', 'string', new IsoDateTime],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['startsAt', 'endsAt'])) {
                return;
            }
            $length = Period::lengthSeconds($this->startsAt(), $this->endsAt());
            if ($length <= 0) {
                $validator->errors()->add('endsAt', 'The endsAt must be after startsAt.');
            } elseif ($length < BookingLimits::slotMinDurationSeconds() || $length > BookingLimits::slotMaxDurationSeconds()) {
                $validator->errors()->add('endsAt', 'The slot must last between 5 minutes and 8 hours.');
            }
        });
    }

    public function startsAt(): CarbonImmutable
    {
        return IsoTime::parse((string) $this->input('startsAt'));
    }

    public function endsAt(): CarbonImmutable
    {
        return IsoTime::parse((string) $this->input('endsAt'));
    }
}
