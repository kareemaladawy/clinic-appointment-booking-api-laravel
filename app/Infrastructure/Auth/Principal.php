<?php

namespace App\Infrastructure\Auth;

use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The authenticated caller, attached to the request by the Authenticate middleware. */
final readonly class Principal
{
    public const REQUEST_ATTRIBUTE = 'principal';

    public function __construct(
        public string $userId,
        public UserRole $role,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $principal = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (! $principal instanceof self) {
            throw new AppException(ErrorCode::AUTHENTICATION_REQUIRED, Response::HTTP_UNAUTHORIZED);
        }

        return $principal;
    }

    public function is(UserRole $role): bool
    {
        return $this->role === $role;
    }
}
