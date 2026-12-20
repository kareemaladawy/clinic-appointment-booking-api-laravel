# Pagination decision

**Style:** cursor (keyset) pagination on every list endpoint.
**Page size:** query parameter `size`; default 20, maximum 100. Larger values are clamped to
100 rather than rejected, so `GET /v1/doctors?size=1000` returns 100 items. `size < 1` is a
validation error.

## Envelope

```json
{
  "data": [ ... ],
  "page": { "size": 20, "hasMore": true, "nextCursor": "eyJrIjoi...Q.8f3a..." }
}
```

`nextCursor` is `null` on the last page. There is no total count.

## How it works

- Every list sorts by `(sortKey, id)`. `id` is a unique UUIDv7, so the order is total and stable.
- The next page uses a row-value comparison, `(sortKey, id) > (:k, :id)` (`<` when descending),
  and fetches `size + 1` rows. The extra row only signals `hasMore`.
- The cursor is `base64url(json{k, id, f})` + `.` + `base64url(HMAC-SHA256(payload, CURSOR_SIGNING_SECRET))`.
  `f` is a hash of the list's filters and sort, so a cursor can't be forged, edited or replayed
  against a different query. A malformed, tampered or mismatched cursor is
  `400 INVALID_CURSOR` with `details[0].field = "cursor"`.
- Filters and sort fields are allowlisted per endpoint. Any unknown query parameter is
  `400 VALIDATION_FAILED` naming it.

Code: [app/Support/Pagination](../app/Support/Pagination) (pure helpers),
[CursorCodec](../app/Infrastructure/Pagination/CursorCodec.php) (holds the secret),
[CursorPageResource](../app/Infrastructure/Http/Resources/CursorPageResource.php) (envelope).

## Why

- **Speed at volume.** Keyset paging is O(page size) at any depth, with an index range scan.
  `OFFSET` makes the database read and discard every skipped row, so page 1,000 of 500,000 slots
  gets steadily slower.
- **Stability while data changes.** New bookings and slots arrive constantly. With offsets,
  an insert before the current position shifts every later page, causing duplicates or gaps.
  A keyset cursor marks a position in the order, so paging never repeats or skips.
- **No totals.** `COUNT(*)` on every request costs the same full scan that keyset paging avoids.
  No screen in this product needs "page 7 of 312".
- **Signed cursors.** Clients treat the cursor as opaque, and the server can change its format
  later without breaking them.

**Cost:** clients can't jump to an arbitrary page, only move forward. That suits infinite-scroll
and "next page" UIs, which is what booking flows use.
