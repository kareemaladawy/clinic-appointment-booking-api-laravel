<?php

namespace App\Modules\Appointments\Requests;

use App\Infrastructure\Constants\PaginationLimits;
use App\Infrastructure\Http\Requests\ListRequest;
use App\Infrastructure\Http\Rules\IsoDateTime;
use App\Modules\Appointments\Entities\AppointmentFilters;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Support\Filtering\SortOrder;
use App\Support\Time\IsoTime;
use Illuminate\Validation\Rule;

/** GET /v1/appointments?status&from&to&doctorId&patientId&sort&size&cursor. */
final class ListAppointmentsRequest extends ListRequest
{
    /** Public sort name => SQL column (allowlist, FR-032). */
    public const SORTS = ['startsAt' => 's.starts_at'];

    public const DEFAULT_SORT = 'startsAt';

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(AppointmentStatus::class)],
            'from' => ['sometimes', 'string', new IsoDateTime],
            'to' => ['sometimes', 'string', new IsoDateTime],
            'doctorId' => ['sometimes', 'uuid'],
            'patientId' => ['sometimes', 'uuid'],
            PaginationLimits::SORT_PARAM => ['sometimes', Rule::in(SortOrder::acceptedValues(self::SORTS))],
        ] + $this->paginationRules();
    }

    public function filters(): AppointmentFilters
    {
        $status = $this->optionalString('status');
        $from = $this->optionalString('from');
        $to = $this->optionalString('to');
        $sort = SortOrder::parse($this->optionalString(PaginationLimits::SORT_PARAM), self::SORTS, self::DEFAULT_SORT);

        return new AppointmentFilters(
            $status === null ? null : AppointmentStatus::from($status),
            $from === null ? null : IsoTime::parse($from),
            $to === null ? null : IsoTime::parse($to),
            $this->optionalString('doctorId'),
            $this->optionalString('patientId'),
            // Validation restricts `sort` to the allowlist, so parse() cannot return null here.
            $sort ?? new SortOrder(self::DEFAULT_SORT, self::SORTS[self::DEFAULT_SORT], false),
        );
    }
}
