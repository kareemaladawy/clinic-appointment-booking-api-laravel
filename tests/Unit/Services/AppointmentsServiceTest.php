<?php

namespace Tests\Unit\Services;

use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Modules\Appointments\Entities\AppointmentView;
use App\Modules\Appointments\Entities\LockedAppointment;
use App\Modules\Appointments\Repositories\AppointmentsRepository;
use App\Modules\Appointments\Services\AppointmentsService;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Services\SlotsService;
use App\Modules\Users\Services\UsersService;
use App\Support\Time\Duration;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\ImmediateTransactions;
use Tests\Support\PgErrors;
use Tests\Support\TestConfig;

/** Booking, cancel and reschedule business rules, including the patient time-conflict rule. */
final class AppointmentsServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const PATIENT = 'p-1';

    private AppointmentsRepository&MockInterface $repo;

    private SlotsService&MockInterface $slots;

    private UsersService&MockInterface $users;

    private FrozenClock $clock;

    private AppointmentsService $service;

    protected function setUp(): void
    {
        $this->repo = Mockery::mock(AppointmentsRepository::class);
        $this->slots = Mockery::mock(SlotsService::class);
        $this->users = Mockery::mock(UsersService::class);
        $this->clock = new FrozenClock(CarbonImmutable::parse('2030-01-01T08:00:00Z'));
        $this->service = new AppointmentsService(
            $this->repo,
            $this->slots,
            $this->users,
            new CursorCodec(TestConfig::make()),
            new ImmediateTransactions,
            $this->clock,
        );
        $this->users->shouldReceive('lockForBooking')->with(self::PATIENT)->andReturnTrue()->byDefault();
    }

    private function slot(string $id, int $startsInMinutes): Slot
    {
        $start = $this->clock->now()->addSeconds(Duration::minutes($startsInMinutes));

        return new Slot($id, 'd-1', $start, $start->addSeconds(Duration::minutes(30)));
    }

    private function locked(string $id, string $slotId, int $startsInMinutes, AppointmentStatus $status = AppointmentStatus::Active): LockedAppointment
    {
        $start = $this->clock->now()->addSeconds(Duration::minutes($startsInMinutes));

        return new LockedAppointment($id, self::PATIENT, $slotId, $status, $start, $start->addSeconds(Duration::minutes(30)));
    }

    private function view(string $id): AppointmentView
    {
        $t = $this->clock->now();

        return new AppointmentView($id, AppointmentStatus::Active, $t, null, 's', $t, $t, 'd', 'Dr', 'sp', 'Cardio', self::PATIENT, 'p@x.test');
    }

    private function assertAppError(ErrorCode $code, int $status, callable $call): void
    {
        try {
            $call();
            $this->fail("Expected {$code->value}");
        } catch (AppException $e) {
            $this->assertSame($code, $e->errorCode);
            $this->assertSame($status, $e->status);
        }
    }

    public function test_book_locks_the_patient_checks_and_inserts(): void
    {
        $slot = $this->slot('s-1', 60);
        $this->users->shouldReceive('lockForBooking')->once()->with(self::PATIENT)->andReturnTrue();
        $this->slots->shouldReceive('lockForBooking')->once()->with('s-1')->andReturn($slot);
        $this->repo->shouldReceive('patientHasOverlap')->once()->with(self::PATIENT, $slot->startsAt, $slot->endsAt, null)->andReturnFalse();
        $this->repo->shouldReceive('insertActive')->once()->with(Mockery::type('string'), 's-1', self::PATIENT);
        $this->repo->shouldReceive('find')->once()->andReturnUsing(fn (string $id) => $this->view($id));

        $this->assertSame(AppointmentStatus::Active, $this->service->book(self::PATIENT, 's-1')->status);
    }

    public function test_book_rejects_missing_started_and_conflicting_slots(): void
    {
        $this->slots->shouldReceive('lockForBooking')->with('missing')->andReturnNull();
        $this->slots->shouldReceive('lockForBooking')->with('now')->andReturn($this->slot('now', 0));
        $this->slots->shouldReceive('lockForBooking')->with('clash')->andReturn($this->slot('clash', 60));
        $this->repo->shouldReceive('patientHasOverlap')->andReturnTrue();
        $this->repo->shouldNotReceive('insertActive');

        $this->assertAppError(ErrorCode::SLOT_NOT_FOUND, 404, fn () => $this->service->book(self::PATIENT, 'missing'));
        $this->assertAppError(ErrorCode::SLOT_IN_PAST, 422, fn () => $this->service->book(self::PATIENT, 'now'));
        $this->assertAppError(ErrorCode::PATIENT_TIME_CONFLICT, 409, fn () => $this->service->book(self::PATIENT, 'clash'));
    }

    public function test_losing_the_unique_index_race_is_slot_already_booked(): void
    {
        $this->slots->shouldReceive('lockForBooking')->andReturn($this->slot('s-1', 60));
        $this->repo->shouldReceive('patientHasOverlap')->andReturnFalse();
        $this->repo->shouldReceive('insertActive')->andThrow(PgErrors::unique(DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT));

        $this->assertAppError(ErrorCode::SLOT_ALREADY_BOOKED, 409, fn () => $this->service->book(self::PATIENT, 's-1'));
    }

    public function test_unrelated_database_errors_are_not_mapped(): void
    {
        $this->slots->shouldReceive('lockForBooking')->andReturn($this->slot('s-1', 60));
        $this->repo->shouldReceive('patientHasOverlap')->andReturnFalse();
        $this->repo->shouldReceive('insertActive')->andThrow(PgErrors::unique('some_other_constraint'));

        $this->expectException(QueryException::class);
        $this->service->book(self::PATIENT, 's-1');
    }

    public function test_cancel_rules(): void
    {
        $this->repo->shouldReceive('lockForUpdate')->with('missing')->andReturnNull();
        $this->repo->shouldReceive('lockForUpdate')->with('cancelled')->andReturn($this->locked('cancelled', 's', 60, AppointmentStatus::Cancelled));
        $this->repo->shouldReceive('lockForUpdate')->with('started')->andReturn($this->locked('started', 's', 0));
        $this->repo->shouldReceive('lockForUpdate')->with('ok')->andReturn($this->locked('ok', 's', 60));
        $this->repo->shouldReceive('cancel')->once()->with('ok', $this->clock->now());
        $this->repo->shouldReceive('find')->andReturnUsing(fn (string $id) => $this->view($id));

        $this->assertAppError(ErrorCode::APPOINTMENT_NOT_FOUND, 404, fn () => $this->service->cancel('missing'));
        $this->assertAppError(ErrorCode::APPOINTMENT_NOT_ACTIVE, 409, fn () => $this->service->cancel('cancelled'));
        $this->assertAppError(ErrorCode::APPOINTMENT_ALREADY_STARTED, 409, fn () => $this->service->cancel('started'));
        $this->service->cancel('ok');
    }

    public function test_reschedule_cancels_the_old_and_books_the_new_ignoring_overlap_with_itself(): void
    {
        $target = $this->slot('s-new', 120);
        $this->repo->shouldReceive('lockForUpdate')->with('a-1')->andReturn($this->locked('a-1', 's-old', 60));
        $this->slots->shouldReceive('lockForBooking')->with('s-new')->andReturn($target);
        $this->repo->shouldReceive('patientHasOverlap')->once()->with(self::PATIENT, $target->startsAt, $target->endsAt, 'a-1')->andReturnFalse();
        $this->repo->shouldReceive('cancel')->once()->with('a-1', $this->clock->now());
        $this->repo->shouldReceive('insertActive')->once()->with(Mockery::type('string'), 's-new', self::PATIENT);
        $this->repo->shouldReceive('find')->twice()->andReturnUsing(fn (string $id) => $this->view($id));

        $result = $this->service->reschedule(self::PATIENT, 'a-1', 's-new');

        $this->assertSame('a-1', $result->cancelled->id);
        $this->assertNotSame('a-1', $result->booked->id);
    }

    public function test_reschedule_rejects_same_slot_taken_target_and_conflicts(): void
    {
        $this->repo->shouldReceive('lockForUpdate')->andReturn($this->locked('a-1', 's-old', 60));
        $this->slots->shouldReceive('lockForBooking')->with('s-taken')->andReturn($this->slot('s-taken', 120));
        $this->slots->shouldReceive('lockForBooking')->with('s-clash')->andReturn($this->slot('s-clash', 180));
        $this->repo->shouldReceive('patientHasOverlap')->with(self::PATIENT, Mockery::any(), Mockery::any(), 'a-1')
            ->andReturnUsing(fn ($p, CarbonImmutable $start): bool => $start->eq($this->clock->now()->addSeconds(Duration::minutes(180))));
        $this->repo->shouldReceive('cancel');
        $this->repo->shouldReceive('insertActive')->andThrow(PgErrors::unique(DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT));

        $this->assertAppError(ErrorCode::RESCHEDULE_SAME_SLOT, 422, fn () => $this->service->reschedule(self::PATIENT, 'a-1', 's-old'));
        $this->assertAppError(ErrorCode::SLOT_ALREADY_BOOKED, 409, fn () => $this->service->reschedule(self::PATIENT, 'a-1', 's-taken'));
        $this->assertAppError(ErrorCode::PATIENT_TIME_CONFLICT, 409, fn () => $this->service->reschedule(self::PATIENT, 'a-1', 's-clash'));
    }
}
