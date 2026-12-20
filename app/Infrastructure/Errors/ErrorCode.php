<?php

namespace App\Infrastructure\Errors;

/**
 * Central catalogue of stable error codes. Clients localize messages by these values.
 *
 * APPEND-ONLY: never rename, remove or reuse a code.
 */
enum ErrorCode: string
{
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case MALFORMED_REQUEST_BODY = 'MALFORMED_REQUEST_BODY';
    case ROUTE_NOT_FOUND = 'ROUTE_NOT_FOUND';
    case PAYLOAD_TOO_LARGE = 'PAYLOAD_TOO_LARGE';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';
    // 002 clinic booking (specs/002-clinic-booking-api/contracts/error-codes.md)
    case AUTHENTICATION_REQUIRED = 'AUTHENTICATION_REQUIRED';
    case INSUFFICIENT_ROLE = 'INSUFFICIENT_ROLE';
    case INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    case INVALID_REFRESH_TOKEN = 'INVALID_REFRESH_TOKEN';
    case RATE_LIMITED = 'RATE_LIMITED';
    case EMAIL_ALREADY_REGISTERED = 'EMAIL_ALREADY_REGISTERED';
    case SPECIALTY_NAME_TAKEN = 'SPECIALTY_NAME_TAKEN';
    case UNKNOWN_SPECIALTY = 'UNKNOWN_SPECIALTY';
    case DOCTOR_NOT_FOUND = 'DOCTOR_NOT_FOUND';
    case SLOT_NOT_FOUND = 'SLOT_NOT_FOUND';
    case APPOINTMENT_NOT_FOUND = 'APPOINTMENT_NOT_FOUND';
    case SLOT_OVERLAP = 'SLOT_OVERLAP';
    case SLOT_IN_PAST = 'SLOT_IN_PAST';
    case SLOT_HAS_ACTIVE_BOOKING = 'SLOT_HAS_ACTIVE_BOOKING';
    case SLOT_ALREADY_BOOKED = 'SLOT_ALREADY_BOOKED';
    case PATIENT_TIME_CONFLICT = 'PATIENT_TIME_CONFLICT';
    case APPOINTMENT_NOT_ACTIVE = 'APPOINTMENT_NOT_ACTIVE';
    case APPOINTMENT_ALREADY_STARTED = 'APPOINTMENT_ALREADY_STARTED';
    case RESCHEDULE_SAME_SLOT = 'RESCHEDULE_SAME_SLOT';
    case IDEMPOTENCY_KEY_MISMATCH = 'IDEMPOTENCY_KEY_MISMATCH';
    case IDEMPOTENCY_REQUEST_IN_PROGRESS = 'IDEMPOTENCY_REQUEST_IN_PROGRESS';
    case INVALID_CURSOR = 'INVALID_CURSOR';
    // Laravel port
    case METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';

    /** Default client-facing message. Safe to expose; contains no internals. */
    public function message(): string
    {
        return match ($this) {
            self::VALIDATION_FAILED => 'Request validation failed',
            self::MALFORMED_REQUEST_BODY => 'Request body is not valid JSON',
            self::ROUTE_NOT_FOUND => 'Route not found',
            self::PAYLOAD_TOO_LARGE => 'Request body is too large',
            self::INTERNAL_ERROR => 'An unexpected error occurred',
            self::SERVICE_UNAVAILABLE => 'Service temporarily unavailable',
            self::AUTHENTICATION_REQUIRED => 'Authentication is required',
            self::INSUFFICIENT_ROLE => 'You do not have permission to perform this action',
            self::INVALID_CREDENTIALS => 'Invalid email or password',
            self::INVALID_REFRESH_TOKEN => 'Refresh token is invalid or expired',
            self::RATE_LIMITED => 'Too many requests, try again later',
            self::EMAIL_ALREADY_REGISTERED => 'This email is already registered',
            self::SPECIALTY_NAME_TAKEN => 'A specialty with this name already exists',
            self::UNKNOWN_SPECIALTY => 'The specialty does not exist',
            self::DOCTOR_NOT_FOUND => 'Doctor not found',
            self::SLOT_NOT_FOUND => 'Slot not found',
            self::APPOINTMENT_NOT_FOUND => 'Appointment not found',
            self::SLOT_OVERLAP => 'The slot overlaps another of your slots',
            self::SLOT_IN_PAST => 'The slot has already started',
            self::SLOT_HAS_ACTIVE_BOOKING => 'The slot has an active booking and cannot be deleted',
            self::SLOT_ALREADY_BOOKED => 'This slot has already been booked',
            self::PATIENT_TIME_CONFLICT => 'You already have an appointment at this time',
            self::APPOINTMENT_NOT_ACTIVE => 'The appointment is not active',
            self::APPOINTMENT_ALREADY_STARTED => 'The appointment has already started',
            self::RESCHEDULE_SAME_SLOT => 'The new slot is the same as the current one',
            self::IDEMPOTENCY_KEY_MISMATCH => 'The idempotency key was already used for a different request',
            self::IDEMPOTENCY_REQUEST_IN_PROGRESS => 'A request with this idempotency key is still in progress',
            self::INVALID_CURSOR => 'The pagination cursor is invalid',
            self::METHOD_NOT_ALLOWED => 'Method not allowed for this route',
        };
    }
}
