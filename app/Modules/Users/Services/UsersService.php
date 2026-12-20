<?php

namespace App\Modules\Users\Services;

use App\Infrastructure\Auth\PasswordHasher;
use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Modules\Users\Entities\User;
use App\Modules\Users\Entities\UserCredentials;
use App\Modules\Users\Repositories\UsersRepository;
use App\Support\Text\Email;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

class UsersService
{
    public const EMAIL_FIELD = 'email';

    public function __construct(
        private readonly UsersRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly Transactions $transactions,
    ) {}

    /** @throws AppException 409 EMAIL_ALREADY_REGISTERED */
    public function create(string $email, string $password, UserRole $role): User
    {
        $hash = $this->hasher->hash($password);
        try {
            return $this->transactions->run(fn (): User => $this->users->insert(Ids::new(), Email::normalize($email), $hash, $role));
        } catch (QueryException $e) {
            if (PgError::isUniqueViolation($e, DbConstraint::USERS_EMAIL_UNIQUE)) {
                throw AppException::forField(ErrorCode::EMAIL_ALREADY_REGISTERED, Response::HTTP_CONFLICT, self::EMAIL_FIELD);
            }
            throw $e;
        }
    }

    public function findById(string $id): ?User
    {
        return $this->users->findById($id);
    }

    public function findCredentialsByEmail(string $email): ?UserCredentials
    {
        return $this->users->findCredentialsByEmail(Email::normalize($email));
    }

    public function existsByEmail(string $email): bool
    {
        return $this->users->existsByEmail(Email::normalize($email));
    }

    /** Must be called inside a transaction; the lock is held until it ends. */
    public function lockForBooking(string $userId): bool
    {
        return $this->users->lockNoKeyUpdate($userId);
    }
}
