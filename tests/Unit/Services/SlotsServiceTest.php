<?php

namespace Tests\Unit\Services;

use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Modules\Doctors\Services\DoctorsService;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Entities\SlotRange;
use App\Modules\Slots\Repositories\SlotsRepository;
use App\Modules\Slots\Services\SlotsService;
use App\Support\Time\Duration;
use Carbon\CarbonImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\ImmediateTransactions;
use Tests\Support\PgErrors;
use Tests\Support\TestConfig;

final class SlotsServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private SlotsRepository&MockInterface $repo;

    private DoctorsService&MockInterface $doctors;

    private FrozenClock $clock;

    private SlotsService $service;

    protected function setUp(): void
    {
        $this->repo = Mockery::mock(SlotsRepository::class);
        $this->doctors = Mockery::mock(DoctorsService::class);
        $this->clock = new FrozenClock(CarbonImmutable::parse('2030-01-01T08:00:00Z'));
        $this->service = new SlotsService($this->repo, $this->doctors, new CursorCodec(TestConfig::make()), new ImmediateTransactions, $this->clock);
    }

    private function at(int $minutes): CarbonImmutable
    {
        return $this->clock->now()->addSeconds(Duration::minutes($minutes));
    }

    private function assertAppError(ErrorCode $code, callable $call): void
    {
        try {
            $call();
            $this->fail("Expected {$code->value}");
        } catch (AppException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_create_rejects_past_starts_and_maps_overlap(): void
    {
        $this->doctors->shouldReceive('lockForSlotCreation')->once()->with('d')->andReturnTrue();
        $this->repo->shouldReceive('insert')->once()->andThrow(PgErrors::exclusion(DbConstraint::SLOTS_NO_OVERLAP));

        $this->assertAppError(ErrorCode::SLOT_IN_PAST, fn () => $this->service->create('d', $this->at(0), $this->at(30)));
        $this->assertAppError(ErrorCode::SLOT_OVERLAP, fn () => $this->service->create('d', $this->at(60), $this->at(90)));
    }

    /** Regression: without the doctor lock first, concurrent overlapping inserts deadlock (40P01 => 500). */
    public function test_create_locks_the_doctor_before_inserting_a_future_slot(): void
    {
        $this->doctors->shouldReceive('lockForSlotCreation')->once()->with('d')->globally()->ordered()->andReturnTrue();
        $this->repo->shouldReceive('insert')->once()->globally()->ordered()
            ->with(
                Mockery::type('string'),
                'd',
                Mockery::on(fn (CarbonImmutable $s): bool => $s->eq($this->at(60))),
                Mockery::on(fn (CarbonImmutable $e): bool => $e->eq($this->at(90))),
            )
            ->andReturnUsing(fn (string $id, string $doctorId, $s, $e): Slot => new Slot($id, $doctorId, $s, $e));

        $this->assertSame('d', $this->service->create('d', $this->at(60), $this->at(90))->doctorId);
    }

    public function test_delete_checks_the_booking_after_locking(): void
    {
        $slot = new Slot('s', 'd', $this->at(60), $this->at(90));
        $this->repo->shouldReceive('lockLiveForUpdate')->with('missing')->andReturnNull();
        $this->repo->shouldReceive('lockLiveForUpdate')->with('booked')->andReturn($slot);
        $this->repo->shouldReceive('lockLiveForUpdate')->with('free')->andReturn($slot);
        $this->repo->shouldReceive('hasActiveAppointment')->with('booked')->andReturnTrue();
        $this->repo->shouldReceive('hasActiveAppointment')->with('free')->andReturnFalse();
        $this->repo->shouldReceive('softDelete')->once()->with('free', $this->clock->now());

        $this->assertAppError(ErrorCode::SLOT_NOT_FOUND, fn () => $this->service->delete('missing'));
        $this->assertAppError(ErrorCode::SLOT_HAS_ACTIVE_BOOKING, fn () => $this->service->delete('booked'));
        $this->service->delete('free');
    }

    public function test_free_slots_for_an_unknown_doctor_is_404(): void
    {
        $this->doctors->shouldReceive('exists')->with('nobody')->andReturnFalse();

        $this->assertAppError(ErrorCode::DOCTOR_NOT_FOUND, fn () => $this->service->listFree('nobody', $this->at(0), $this->at(60), null, null));
    }

    public function test_a_doctor_scope_and_a_different_doctor_filter_yield_an_empty_page(): void
    {
        $this->repo->shouldNotReceive('listWithBookingState');

        $page = $this->service->listWithBookingState('doctor-a', 'doctor-b', new SlotRange(null, null), null, null);

        $this->assertSame([], $page->items);
        $this->assertFalse($page->hasMore);
    }
}
