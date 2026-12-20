<?php

namespace Tests\Unit\Support;

use App\Support\Crypto\Base64Url;
use App\Support\Crypto\CanonicalJson;
use App\Support\Filtering\QueryAllowlist;
use App\Support\Filtering\SortOrder;
use App\Support\Pagination\Keyset;
use App\Support\Pagination\KeysetPosition;
use App\Support\Pagination\PageSize;
use App\Support\Pagination\SignedCursor;
use PHPUnit\Framework\TestCase;

/** Pagination parameter parsing, cursor encoding and the allowlist helpers (FR-046). */
final class PaginationTest extends TestCase
{
    private const SECRET = 'secret-0123456789abcdef0123456789abcdef';

    public function test_page_size_defaults_and_clamps(): void
    {
        $this->assertSame(20, PageSize::resolve(null, 20, 100));
        $this->assertSame(5, PageSize::resolve(5, 20, 100));
        $this->assertSame(100, PageSize::resolve(1000, 20, 100));
        $this->assertSame(1, PageSize::resolve(0, 20, 100));
    }

    public function test_keyset_split_detects_another_page(): void
    {
        $this->assertSame([[1, 2], true], Keyset::split([1, 2, 3], 2));
        $this->assertSame([[1, 2], false], Keyset::split([1, 2], 2));
        $this->assertSame('>', Keyset::comparator(false));
        $this->assertSame('<', Keyset::comparator(true));
    }

    public function test_cursor_round_trips(): void
    {
        $cursor = SignedCursor::encode(new KeysetPosition('2030-01-01T09:00:00.000Z', 'abc'), 'filters-hash', self::SECRET);

        $position = SignedCursor::decode($cursor, 'filters-hash', self::SECRET);

        $this->assertNotNull($position);
        $this->assertSame('2030-01-01T09:00:00.000Z', $position->sortValue);
        $this->assertSame('abc', $position->id);
    }

    public function test_tampered_forged_mismatched_and_malformed_cursors_are_rejected(): void
    {
        $cursor = SignedCursor::encode(new KeysetPosition('Dr. A', 'id-1'), 'hash-a', self::SECRET);
        [$payload, $signature] = explode('.', $cursor);
        $forgedPayload = Base64Url::encode((string) json_encode(['k' => 'Dr. Z', 'id' => 'id-9', 'f' => 'hash-a']));

        $this->assertNull(SignedCursor::decode($cursor, 'hash-b', self::SECRET), 'bound to filters');
        $this->assertNull(SignedCursor::decode($cursor, 'hash-a', 'another-secret-0123456789abcdef0123'), 'wrong secret');
        $this->assertNull(SignedCursor::decode($forgedPayload.'.'.$signature, 'hash-a', self::SECRET), 'forged payload');
        $this->assertNull(SignedCursor::decode($payload, 'hash-a', self::SECRET), 'no signature');
        $this->assertNull(SignedCursor::decode('!!!.???', 'hash-a', self::SECRET), 'not base64url');
        $this->assertNull(SignedCursor::decode('a.b.c', 'hash-a', self::SECRET), 'too many parts');
    }

    public function test_sort_parsing_uses_the_allowlist(): void
    {
        $allowed = ['startsAt' => 's.starts_at'];

        $asc = SortOrder::parse(null, $allowed, 'startsAt');
        $desc = SortOrder::parse('-startsAt', $allowed, 'startsAt');

        $this->assertNotNull($asc);
        $this->assertNotNull($desc);
        $this->assertSame(['s.starts_at', 'asc'], [$asc->column, $asc->direction()]);
        $this->assertSame(['s.starts_at', 'desc', '-startsAt'], [$desc->column, $desc->direction(), $desc->canonical()]);
        $this->assertNull(SortOrder::parse('createdAt', $allowed, 'startsAt'));
        $this->assertSame(['startsAt', '-startsAt'], SortOrder::acceptedValues($allowed));
    }

    public function test_unknown_query_keys(): void
    {
        $this->assertSame(['color'], QueryAllowlist::unknownKeys(['size' => '2', 'color' => 'red'], ['size', 'cursor']));
        $this->assertSame([], QueryAllowlist::unknownKeys(['size' => '2'], ['size']));
    }

    public function test_canonical_json_ignores_key_order(): void
    {
        $this->assertSame(
            CanonicalJson::encode(['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]),
            CanonicalJson::encode(['a' => ['x' => [3, 1], 'y' => 2], 'b' => 1]),
        );
        $this->assertNotSame(CanonicalJson::encode([1, 3]), CanonicalJson::encode([3, 1]));
    }
}
