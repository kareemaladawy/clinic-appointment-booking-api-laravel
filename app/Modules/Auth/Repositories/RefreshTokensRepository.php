<?php

namespace App\Modules\Auth\Repositories;

use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Token hashes are bound as hex and decoded in SQL (decode(?, 'hex')): binding raw bytes as a
 * text parameter would fail on non-UTF-8 sequences.
 */
class RefreshTokensRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function insert(string $id, string $userId, string $tokenHashHex, CarbonImmutable $expiresAt): void
    {
        $this->db->insert(
            "INSERT INTO refresh_tokens (id, user_id, token_hash, expires_at) VALUES (?, ?, decode(?, 'hex'), ?)",
            [$id, $userId, $tokenHashHex, IsoTime::format($expiresAt)],
        );
    }

    /**
     * Revokes a live token and returns its owner in ONE statement, so two concurrent refreshes
     * with the same token can never both succeed. Null => unknown, revoked or expired.
     */
    public function revokeLive(string $tokenHashHex, CarbonImmutable $now): ?string
    {
        $row = $this->db->selectOne(
            "UPDATE refresh_tokens SET revoked_at = ?
             WHERE token_hash = decode(?, 'hex') AND revoked_at IS NULL AND expires_at > ?
             RETURNING user_id",
            [IsoTime::format($now), $tokenHashHex, IsoTime::format($now)],
        );

        return $row?->user_id;
    }
}
