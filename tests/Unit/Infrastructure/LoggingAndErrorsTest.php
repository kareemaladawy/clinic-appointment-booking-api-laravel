<?php

namespace Tests\Unit\Infrastructure;

use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Logging\JsonLogFormatter;
use App\Infrastructure\Logging\Redaction;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PgErrors;

final class LoggingAndErrorsTest extends TestCase
{
    public function test_sensitive_keys_are_redacted_top_level_and_one_level_deep(): void
    {
        $redacted = Redaction::apply([
            'password' => 'p',
            'refreshToken' => 't',
            'Email' => 'a@b.c',
            'slotId' => 'keep',
            'req' => ['headers' => ['x' => 1], 'authorization' => 'Bearer x'],
        ]);

        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['refreshToken']);
        $this->assertSame('[REDACTED]', $redacted['Email']);
        $this->assertSame('keep', $redacted['slotId']);
        $this->assertSame('[REDACTED]', $redacted['req']['authorization']);
    }

    public function test_records_are_single_line_json_with_the_unified_fields(): void
    {
        $record = new LogRecord(
            new DateTimeImmutable('2030-01-01T10:00:00.123+02:00'),
            'testing',
            Level::Error,
            'Unhandled error',
            ['context' => 'BookingService', 'slotId' => 's1', 'exception' => new RuntimeException('boom')],
            ['correlationId' => 'c-1', 'userId' => 'u-1'],
        );

        $line = (new JsonLogFormatter)->format($record);

        $this->assertStringEndsWith("\n", $line);
        $this->assertSame(1, substr_count($line, "\n"));
        $json = json_decode($line, true);
        $this->assertSame('error', $json['level']);
        $this->assertSame('2030-01-01T08:00:00.123Z', $json['time']);
        $this->assertSame('Unhandled error', $json['message']);
        $this->assertSame('BookingService', $json['context']);
        $this->assertSame('c-1', $json['correlationId']);
        $this->assertSame('u-1', $json['userId']);
        $this->assertSame('s1', $json['slotId']);
        $this->assertSame(RuntimeException::class, $json['err']['type']);
        $this->assertSame('boom', $json['err']['message']);
        $this->assertSame(ErrorCode::INTERNAL_ERROR->value, $json['err']['code']);
        $this->assertArrayHasKey('stack', $json['err']);
    }

    public function test_pg_errors_are_matched_by_sqlstate_and_constraint_name(): void
    {
        $unique = PgErrors::unique(DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT);

        $this->assertTrue(PgError::isUniqueViolation($unique, DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT));
        $this->assertFalse(PgError::isUniqueViolation($unique, DbConstraint::USERS_EMAIL_UNIQUE));
        $this->assertFalse(PgError::isExclusionViolation($unique, DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT));
        $this->assertTrue(PgError::isExclusionViolation(PgErrors::exclusion(DbConstraint::SLOTS_NO_OVERLAP), DbConstraint::SLOTS_NO_OVERLAP));
        $this->assertTrue(PgError::isForeignKeyViolation(PgErrors::foreignKey(DbConstraint::DOCTORS_SPECIALTY_FK), DbConstraint::DOCTORS_SPECIALTY_FK));
        $this->assertFalse(PgError::isUniqueViolation(new RuntimeException('x'), DbConstraint::USERS_EMAIL_UNIQUE));
    }

    public function test_every_error_code_has_a_message(): void
    {
        foreach (ErrorCode::cases() as $code) {
            $this->assertNotSame('', $code->message());
        }
    }
}
