<?php

namespace App\Modules\Slots\Requests;

use App\Infrastructure\Http\Requests\ListRequest;
use App\Infrastructure\Http\Rules\IsoDateTime;
use App\Modules\Slots\Entities\SlotRange;
use App\Support\Time\IsoTime;
use App\Support\Time\Period;
use Illuminate\Validation\Validator;

/** GET /v1/slots?from&to&doctorId&size&cursor. */
final class ListOwnSlotsRequest extends ListRequest
{
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'string', new IsoDateTime],
            'to' => ['sometimes', 'string', new IsoDateTime],
            'doctorId' => ['sometimes', 'uuid'],
        ] + $this->paginationRules();
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
        $validator->after(function (Validator $validator): void {
            $range = $validator->errors()->hasAny(['from', 'to']) ? null : $this->range();
            if ($range?->from !== null && $range->to !== null && Period::lengthSeconds($range->from, $range->to) <= 0) {
                $validator->errors()->add('to', 'The to must be after from.');
            }
        });
    }

    public function range(): SlotRange
    {
        $from = $this->query('from');
        $to = $this->query('to');

        return new SlotRange(
            is_string($from) ? IsoTime::parse($from) : null,
            is_string($to) ? IsoTime::parse($to) : null,
        );
    }

    public function doctorId(): ?string
    {
        return $this->optionalString('doctorId');
    }
}
