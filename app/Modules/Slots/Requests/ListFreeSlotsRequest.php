<?php

namespace App\Modules\Slots\Requests;

use App\Infrastructure\Constants\BookingLimits;
use App\Infrastructure\Http\Requests\ListRequest;
use App\Infrastructure\Http\Rules\IsoDateTime;
use App\Support\Time\IsoTime;
use App\Support\Time\Period;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** GET /v1/doctors/{doctorId}/slots?from&to&size&cursor: to > from, at most 31 days (FR-021). */
final class ListFreeSlotsRequest extends ListRequest
{
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', new IsoDateTime],
            'to' => ['required', 'string', new IsoDateTime],
        ] + $this->paginationRules();
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            $length = Period::lengthSeconds($this->from(), $this->to());
            if ($length <= 0) {
                $validator->errors()->add('to', 'The to must be after from.');
            } elseif ($length > BookingLimits::freeSlotMaxRangeSeconds()) {
                $validator->errors()->add('to', 'The range must be at most 31 days.');
            }
        });
    }

    public function from(): CarbonImmutable
    {
        return IsoTime::parse((string) $this->query('from'));
    }

    public function to(): CarbonImmutable
    {
        return IsoTime::parse((string) $this->query('to'));
    }
}
