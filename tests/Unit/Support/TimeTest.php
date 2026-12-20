<?php

namespace Tests\Unit\Support;

use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use App\Support\Time\Period;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeTest extends TestCase
{
    public function test_durations(): void
    {
        $this->assertSame(900, Duration::minutes(15));
        $this->assertSame(28800, Duration::hours(8));
        $this->assertSame(2678400, Duration::days(31));
        $this->assertSame(30000, Duration::toMilliseconds(Duration::seconds(30)));
        $this->assertSame(1, Duration::millisecondsToSecondsCeil(1));
        $this->assertSame(2, Duration::millisecondsToSecondsCeil(1001));
    }

    /** @return iterable<string, array{string, string, string, string, bool}> */
    public static function periods(): iterable
    {
        yield 'identical' => ['09:00', '09:30', '09:00', '09:30', true];
        yield 'partial overlap' => ['09:00', '09:30', '09:15', '09:45', true];
        yield 'contained' => ['09:00', '10:00', '09:15', '09:30', true];
        yield 'touching after' => ['09:00', '09:30', '09:30', '10:00', false];
        yield 'touching before' => ['09:30', '10:00', '09:00', '09:30', false];
        yield 'disjoint' => ['09:00', '09:30', '11:00', '11:30', false];
    }

    #[DataProvider('periods')]
    public function test_slot_overlap_detection_is_half_open(string $aStart, string $aEnd, string $bStart, string $bEnd, bool $expected): void
    {
        $t = fn (string $hm): CarbonImmutable => CarbonImmutable::parse("2030-01-01T{$hm}:00Z");

        $this->assertSame($expected, Period::overlaps($t($aStart), $t($aEnd), $t($bStart), $t($bEnd)));
        $this->assertSame($expected, Period::overlaps($t($bStart), $t($bEnd), $t($aStart), $t($aEnd)));
    }

    public function test_iso_parsing_requires_an_offset_and_formats_utc(): void
    {
        $this->assertTrue(IsoTime::hasOffset('2030-01-01T09:00:00Z'));
        $this->assertTrue(IsoTime::hasOffset('2030-01-01T09:00:00.123+02:00'));
        $this->assertFalse(IsoTime::hasOffset('2030-01-01T09:00:00'));
        $this->assertFalse(IsoTime::hasOffset('2030-01-01'));

        $this->assertSame('2030-01-01T07:00:00.000Z', IsoTime::format(IsoTime::parse('2030-01-01T09:00:00+02:00')));
        $this->assertSame('2030-01-01T09:00:00.000Z', IsoTime::format(IsoTime::fromDatabase('2030-01-01 09:00:00+00')));

        $this->expectException(InvalidArgumentException::class);
        IsoTime::parse('2030-01-01T09:00:00');
    }
}
