<?php

namespace App\Modules\Users\Repositories;

use App\Infrastructure\Constants\UserRole;
use App\Modules\Users\Entities\User;
use App\Modules\Users\Entities\UserCredentials;
use App\Support\Time\IsoTime;
use Illuminate\Database\ConnectionInterface;

class UsersRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function insert(string $id, string $email, string $passwordHash, UserRole $role): User
    {
        $row = $this->db->selectOne(
            'INSERT INTO users (id, email, password_hash, role) VALUES (?, ?, ?, ?::user_role)
             RETURNING id, email, role, created_at',
            [$id, $email, $passwordHash, $role->value],
        );

        return self::toUser($row);
    }

    public function findById(string $id): ?User
    {
        $row = $this->db->table('users')->select(['id', 'email', 'role', 'created_at'])->where('id', $id)->first();

        return $row === null ? null : self::toUser($row);
    }

    public function findCredentialsByEmail(string $email): ?UserCredentials
    {
        $row = $this->db->table('users')->select(['id', 'role', 'password_hash'])->where('email', $email)->first();

        return $row === null ? null : new UserCredentials($row->id, UserRole::from($row->role), $row->password_hash);
    }

    public function existsByEmail(string $email): bool
    {
        return $this->db->table('users')->where('email', $email)->exists();
    }

    /**
     * Row lock that serializes one user's booking flows (research B1). FOR NO KEY UPDATE conflicts
     * with itself but not with the FOR KEY SHARE taken by FK checks, so unrelated inserts that
     * reference the user (refresh tokens) are not blocked.
     */
    public function lockNoKeyUpdate(string $id): bool
    {
        return $this->db->table('users')->select(['id'])->where('id', $id)->lock('FOR NO KEY UPDATE')->first() !== null;
    }

    private static function toUser(object $row): User
    {
        return new User($row->id, $row->email, UserRole::from($row->role), IsoTime::fromDatabase($row->created_at));
    }
}
