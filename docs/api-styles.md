# REST vs GraphQL vs gRPC for this API

## REST (chosen)

The domain is a small set of resources (doctors, slots, appointments) with a handful of
state-changing actions (book, cancel, reschedule). REST maps onto that directly:

- **HTTP semantics do real work here.** Status codes carry the contract (409 for a taken slot,
  422 for a slot in the past, 429 for rate limits). Idempotency keys are a standard header
  pattern, and GETs are cacheable by any proxy or CDN.
- **Access control per route.** Each route declares its roles and ownership in middleware, so a
  review can see who can call what from [routes/api.php](../routes/api.php).
- **Any client can use it.** Browsers, mobile apps and `curl` all speak it with no client
  library, and the OpenAPI document is generated from the code.
- **Response shapes are fixed and small.** The one place clients need joined data (an
  appointment with doctor, specialty and slot) is served by one query on the server.

Weakness: a screen that needs several resources makes several calls, and fields can't be
trimmed per client.

## GraphQL

Pick it when **many different clients need different shapes of a richly connected graph**: a
patient portal, a doctor dashboard and partner integrations, each asking for different fields
across doctors, clinics, reviews and insurance in one round trip.

The trade-offs for this API would be:

- Every query hits one endpoint and returns 200, so the 409/422/429 contract moves into an
  `errors` array, and HTTP caching and per-route rate limiting stop working.
- Authorization moves from routes to every resolver field.
- Arbitrary nested queries need depth and cost limits, plus DataLoader-style batching to avoid
  N+1.
- Mutations still need the same transactions and idempotency.

That is a lot of machinery for three resources.

## gRPC

Pick it for **internal service-to-service calls**: low latency, high throughput, strict schemas
and streaming. Examples here would be a notification service that consumes booking events, or a
scheduling engine that other backends call to check availability in bulk. Protobuf contracts
give typed clients in every language, and HTTP/2 multiplexes requests.

It is a poor fit for this public API. Browsers need gRPC-Web and a proxy, payloads aren't
human-readable for debugging, and the HTTP status vocabulary that clients localize from would
have to be rebuilt in gRPC status codes and error details.

## Summary

| Need | Choose |
| --- | --- |
| Public, resource-oriented API with clear status codes and caching | **REST** |
| Many client types composing different views of a large graph | GraphQL (often as a gateway in front of REST/gRPC services) |
| Internal, high-volume, typed calls between services; streaming | gRPC |
