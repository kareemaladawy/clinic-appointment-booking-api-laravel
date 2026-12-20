<?php

namespace Tests\Unit\Services;

use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Modules\Doctors\Entities\Doctor;
use App\Modules\Doctors\Repositories\DoctorsRepository;
use App\Modules\Doctors\Services\DoctorsService;
use App\Modules\Specialties\Repositories\SpecialtiesRepository;
use App\Modules\Specialties\Services\SpecialtiesService;
use App\Modules\Users\Entities\User;
use App\Modules\Users\Services\UsersService;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\ImmediateTransactions;
use Tests\Support\PgErrors;
use Tests\Support\TestConfig;

final class DoctorsAndSpecialtiesServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private DoctorsRepository&MockInterface $doctors;

    private UsersService&MockInterface $users;

    private SpecialtiesService&MockInterface $specialties;

    private DoctorsService $service;

    protected function setUp(): void
    {
        $this->doctors = Mockery::mock(DoctorsRepository::class);
        $this->users = Mockery::mock(UsersService::class);
        $this->specialties = Mockery::mock(SpecialtiesService::class);
        $this->service = new DoctorsService(
            $this->doctors,
            $this->users,
            $this->specialties,
            new CursorCodec(TestConfig::make()),
            new ImmediateTransactions,
            new FrozenClock,
        );
    }

    public function test_an_unknown_specialty_is_422_before_any_account_is_created(): void
    {
        $this->specialties->shouldReceive('exists')->andReturnFalse();
        $this->users->shouldNotReceive('create');

        try {
            $this->service->create('d@x.test', 'password1', 'Dr X', 'sp');
            $this->fail('Expected UNKNOWN_SPECIALTY');
        } catch (AppException $e) {
            $this->assertSame(ErrorCode::UNKNOWN_SPECIALTY, $e->errorCode);
            $this->assertSame('specialtyId', $e->details[0]->field);
        }
    }

    public function test_create_retries_when_a_concurrent_creation_took_the_slug(): void
    {
        $this->specialties->shouldReceive('exists')->andReturnTrue();
        $this->users->shouldReceive('create')->twice()->with('d@x.test', 'password1', UserRole::Doctor)
            ->andReturn(new User('u-1', 'd@x.test', UserRole::Doctor, (new FrozenClock)->now()));
        $this->doctors->shouldReceive('slugsStartingWith')->with('dr-x')->andReturn([], ['dr-x']);
        $this->doctors->shouldReceive('insert')->once()->with('u-1', 'sp', 'Dr X', 'dr-x')
            ->andThrow(PgErrors::unique(DbConstraint::DOCTORS_SLUG_UNIQUE));
        $this->doctors->shouldReceive('insert')->once()->with('u-1', 'sp', 'Dr X', 'dr-x-2');
        $this->doctors->shouldReceive('find')->andReturn(new Doctor('u-1', 'Dr X', 'dr-x-2', 'sp', 'Cardio'));

        $this->assertSame('dr-x-2', $this->service->create('d@x.test', 'password1', 'Dr X', 'sp')->slug);
    }

    public function test_update_of_an_unknown_doctor_is_404(): void
    {
        $this->doctors->shouldReceive('update')->andReturnFalse();

        $this->expectExceptionObject(new AppException(ErrorCode::DOCTOR_NOT_FOUND, 404));
        $this->service->update('nobody', 'New name', null);
    }

    public function test_duplicate_specialty_names_are_409(): void
    {
        $repo = Mockery::mock(SpecialtiesRepository::class);
        $repo->shouldReceive('insert')->andThrow(PgErrors::unique(DbConstraint::SPECIALTIES_NAME_UNIQUE));
        $service = new SpecialtiesService($repo, new CursorCodec(TestConfig::make()), new ImmediateTransactions);

        try {
            $service->create('Cardiology');
            $this->fail('Expected SPECIALTY_NAME_TAKEN');
        } catch (AppException $e) {
            $this->assertSame(ErrorCode::SPECIALTY_NAME_TAKEN, $e->errorCode);
            $this->assertSame(409, $e->status);
        }
    }
}
