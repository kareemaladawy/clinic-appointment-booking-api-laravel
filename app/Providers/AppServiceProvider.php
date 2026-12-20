<?php

namespace App\Providers;

use App\Infrastructure\Auth\Ownership\OwnedResource;
use App\Infrastructure\Auth\Ownership\OwnershipRegistry;
use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Config\EnvSchema;
use App\Infrastructure\Config\InvalidEnvironmentException;
use App\Infrastructure\Constants\Infrastructure;
use App\Infrastructure\Health\DatabasePing;
use App\Infrastructure\Health\RedisPing;
use App\Modules\Appointments\AppointmentOwnershipResolver;
use App\Modules\Health\Services\HealthService;
use App\Modules\Slots\SlotOwnershipResolver;
use App\Support\Time\IsoTime;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Dependencies probed by /health/ready: name => [Redis connection] (database is always first). */
    public const REDIS_PINGABLES = [
        'redis' => Infrastructure::REDIS_CACHE_CONNECTION,
        'queue' => Infrastructure::REDIS_QUEUE_CONNECTION,
    ];

    public function register(): void
    {
        self::assertValidEnvironment((array) $this->app['config']->get('clinic.env'));

        $this->app->singleton(AppConfig::class);
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->bind(ConnectionInterface::class, fn () => DB::connection());

        $this->app->singleton(OwnershipRegistry::class, function ($app): OwnershipRegistry {
            $registry = new OwnershipRegistry($app);
            $registry->register(OwnedResource::Appointment, AppointmentOwnershipResolver::class);
            $registry->register(OwnedResource::Slot, SlotOwnershipResolver::class);

            return $registry;
        });

        $this->app->bind(HealthService::class, function ($app): HealthService {
            $pingables = [$app->make(DatabasePing::class)];
            foreach (self::REDIS_PINGABLES as $name => $connection) {
                $pingables[] = new RedisPing($app->make(RedisFactory::class), $name, $connection);
            }

            return new HealthService($pingables);
        });
    }

    public function boot(AppConfig $config): void
    {
        date_default_timezone_set(IsoTime::UTC);
        JsonResource::withoutWrapping();
        TrustProxies::at($config->trustedProxies());
    }

    /**
     * Fail fast: one fatal JSON record listing every problem (never the values), then refuse to
     * start (specs/001-project-foundation/contracts/configuration.md).
     *
     * @param  array<string, mixed>  $env
     */
    private static function assertValidEnvironment(array $env): void
    {
        $errors = EnvSchema::validate($env);
        if ($errors === []) {
            return;
        }
        $record = json_encode([
            'level' => 'fatal',
            'time' => IsoTime::format(new \DateTimeImmutable),
            'context' => 'Bootstrap',
            'message' => 'Invalid environment configuration',
            'errors' => $errors,
        ], JSON_UNESCAPED_SLASHES);
        file_put_contents('php://stderr', $record.PHP_EOL);

        throw new InvalidEnvironmentException($errors);
    }
}
