# Feature Specification: Project Foundation

**Feature Branch**: `001-project-foundation` (no git repository yet; spec directory only)

**Created**: 2026-12-20

**Status**: Draft

**Input**: User description: "Project foundation: NestJS skeleton, config validation, logger, health checks, CI"

## User Scenarios & Testing *(mandatory)*

This feature has no end-user (patient or clinic staff) functionality. Three groups use it:

- **Operators:** people who deploy and run the service.
- **Developers:** people who build features on top of it.
- **API clients:** consumers who need predictable responses.

Every later feature (booking, doctors, auth) depends on this foundation.

### User Story 1 - Service starts only with complete, valid configuration (Priority: P1)

An operator deploys the service to an environment. The service checks its configuration before
it starts doing anything. If any required setting is missing or malformed, the service refuses
to start. It reports every problem at once, by setting name, and never reveals any setting's
value. If the configuration is valid, the service starts and accepts requests on its versioned
API base path.

**Why this priority**: a service running on guessed or default settings fails silently in
production. This is a safety guarantee, and every other story depends on the service running.

**Independent Test**: start the service once with a complete configuration and confirm it
accepts requests. Then start it with one setting removed, and once with one setting malformed.
Confirm it exits with a failure status and names the offending settings.

**Acceptance Scenarios**:

1. **Given** all required settings are present and valid, **When** the service starts,
   **Then** it becomes ready to accept requests and logs a structured startup entry.
2. **Given** one or more required settings are missing, **When** the service starts,
   **Then** it exits with a non-zero status and names every missing setting in one report.
3. **Given** a setting has an invalid value (for example a non-numeric port), **When** the
   service starts, **Then** it exits with a non-zero status, names the setting and the
   expected format, and does not print the supplied value.
4. **Given** a required setting is absent, **When** the service starts, **Then** no built-in
   fallback value is substituted.

---

### User Story 2 - Operators can see whether the service and its dependencies are healthy (Priority: P1)

An operator or orchestrator (load balancer, container scheduler) needs to know two things:

- **Liveness:** whether the process is alive.
- **Readiness:** whether the service can actually do useful work. That means its database,
  cache and background job queue are all reachable.

The readiness check tests each dependency and reports its status individually. Traffic can then
be routed away from an instance that has lost a dependency.

**Why this priority**: without truthful health signals, unhealthy instances keep receiving
traffic, and outages are diagnosed slowly.

**Independent Test**: run the service with all dependencies up and confirm both checks report
healthy. Stop the database and confirm readiness reports unhealthy, names the database as the
failing dependency, and keeps reporting the others as healthy. Liveness stays healthy
throughout.

**Acceptance Scenarios**:

1. **Given** all dependencies are reachable, **When** the readiness check is called,
   **Then** it reports overall healthy, with a healthy status for each dependency.
2. **Given** the database is unreachable, **When** the readiness check is called, **Then** it
   reports overall unhealthy with a failure status, marks the database unhealthy, and still
   reports the cache and queue status.
3. **Given** a dependency is unreachable, **When** the liveness check is called, **Then** it
   still reports healthy, because the process itself is alive.
4. **Given** a dependency check hangs, **When** the readiness check is called, **Then** that
   dependency is reported unhealthy once a bounded timeout expires, and the check still
   returns.
5. **Given** any health response, **When** it is inspected, **Then** it contains no secrets,
   connection strings, hostnames or internal error details.

---

### User Story 3 - Every request is traceable through structured logs (Priority: P1)

A developer or operator investigates a failed request. Every log entry produced while handling
that request carries the same correlation identifier, which is also returned to the client in
the response. Each entry has a consistent structure: level, timestamp, message, context and
metadata. Errors are logged with their stack trace, error code, request route and acting user
when known.

**Why this priority**: in production, logs are the main diagnostic tool. Unstructured or
uncorrelated logs make incidents slow to resolve.

**Independent Test**: send a request with a client-supplied correlation identifier and confirm
that every log line for it, and the response, carry that identifier. Send a request without
one and confirm an identifier is generated and returned. Trigger an error and confirm the log
entry contains the stack trace and error code, and the client response does not.

**Acceptance Scenarios**:

1. **Given** a request carries a correlation identifier, **When** it is processed, **Then**
   every log entry for that request and the response carry that same identifier.
2. **Given** a request without a correlation identifier, **When** it is processed, **Then** a
   new unique identifier is generated, used in all its log entries and returned in the
   response.
3. **Given** any log entry, **When** it is inspected, **Then** it is a single machine-parseable
   record with level, ISO-8601 UTC timestamp, message, context and correlation identifier
   (when request-scoped), and contains no emojis.
4. **Given** an unexpected error occurs during a request, **When** it is logged, **Then** the
   entry includes the stack trace, error code, route, method and user identifier (when
   known).
5. **Given** a log entry would include sensitive fields (passwords, tokens, secrets,
   authorization headers), **When** it is written, **Then** those fields are redacted.

---

### User Story 4 - API clients receive consistent, localizable error responses (Priority: P2)

An API client calls an unknown route, sends a malformed request, or hits an unexpected server
fault. Every one of these errors has the same response shape: status, a stable error code the
client can use to look up a localized message, a human-readable message, and the correlation
identifier. Internal details such as stack traces and queries are never exposed.

**Why this priority**: every later feature returns errors. Fixing the shape now prevents each
feature from inventing its own. It ranks below P1 because the service can run without it.

**Independent Test**: call a non-existent route, send a malformed request body, and force an
internal error. Confirm all three responses share the same shape, carry stable codes, and leak
no internals.

**Acceptance Scenarios**:

1. **Given** a request to a route that does not exist, **When** it is processed, **Then** the
   client receives a not-found response with a stable error code and the correlation
   identifier.
2. **Given** a request body that is malformed or contains unknown fields, **When** it is
   processed, **Then** the client receives a validation error with a stable error code and
   field-level details.
3. **Given** an unexpected internal failure, **When** the response is returned, **Then** it
   carries a generic internal-error code and message with no stack trace, query or internal
   identifier.
4. **Given** any client error (4xx), **When** the response is inspected, **Then** it includes
   a stable reference code suitable for client-side localization.

---

### User Story 5 - Every change is automatically verified before it can be merged (Priority: P2)

A developer pushes a change or opens a pull request. An automated pipeline checks code style,
type safety, unit tests, integration tests against real database and cache instances, database
migrations (apply, roll back, re-apply), and the production build. Any failure is reported and
blocks merging.

**Why this priority**: the constitution makes these gates mandatory. They matter most once
features start landing, so this ranks just after the runtime guarantees.

**Independent Test**: push a change that breaks one test and confirm the pipeline fails and
identifies the failing stage. Push a clean change and confirm every stage passes.

**Acceptance Scenarios**:

1. **Given** a change with a failing unit or integration test, **When** the pipeline runs,
   **Then** it fails and identifies the failing stage.
2. **Given** a change with a lint or type error, **When** the pipeline runs, **Then** it fails
   before the test stages finish.
3. **Given** a migration that cannot be rolled back cleanly, **When** the pipeline runs,
   **Then** the migration stage fails.
4. **Given** a clean change, **When** the pipeline runs, **Then** every stage passes and the
   production build is produced.

---

### User Story 6 - Developers can run the service locally in minutes (Priority: P3)

A new developer clones the repository. Following the documented steps, they start the local
dependencies, supply configuration from a documented example, apply migrations, and run the
service and its tests. The project layout follows the structure fixed by the constitution, so
new feature modules have an obvious home.

**Why this priority**: it speeds up development but is not a production guarantee.

**Independent Test**: on a clean machine with only the documented prerequisites, follow the
README. Reach a running service with passing tests without outside help.

**Acceptance Scenarios**:

1. **Given** a fresh clone and the documented prerequisites, **When** a developer follows the
   README, **Then** the service runs locally and the full test suite passes.
2. **Given** the example configuration file, **When** it is inspected, **Then** it lists
   every required setting with a description and contains no real secrets.

---

### Edge Cases

- **Dependency down at startup:** the service still starts (liveness healthy), reports
  not-ready, and becomes ready automatically once the dependency recovers, without a restart.
- **Dependency drops after startup:** readiness turns unhealthy within one check, recovers
  automatically on reconnection, and the process does not crash.
- **Shutdown signal:** the service stops accepting new requests, finishes in-flight requests
  within a bounded grace period, closes its dependency connections, logs the shutdown, and
  exits cleanly. During this period readiness reports not-ready.
- **Bad client correlation id:** an excessively long or malformed identifier is replaced with
  a generated one, so it cannot be used for log injection.
- **Unhandled failure:** an uncaught error or rejected async operation outside a request is
  logged with full context at fatal or error level, not swallowed.
- **Oversized body:** a request body over the size limit is rejected with the standard error
  shape and a stable code.
- **Valid but nonsensical settings:** these are rejected at startup, for example a pool size
  of 0 or a port outside the valid range.

## Requirements *(mandatory)*

### Functional Requirements

#### Configuration

- **FR-001**: The service MUST validate all required configuration against a declared schema
  before starting any listener or connection.
- **FR-002**: The service MUST refuse to start (non-zero exit) when any required setting is
  missing or invalid. It MUST report all failures together, by setting name, without printing
  their values.
- **FR-003**: The service MUST NOT substitute built-in fallback values for any required
  setting.
- **FR-004**: Security-sensitive parameters (secrets, credentials, hashing cost, token
  lifetimes) MUST be supplied only through configuration and MUST NOT appear in source code.
- **FR-005**: The repository MUST include an example configuration file listing every required
  setting with a description, and no real values for secrets.

#### Health

- **FR-006**: The service MUST expose a liveness check that reports process health without
  depending on external systems.
- **FR-007**: The service MUST expose a readiness check that actively probes the database,
  cache and background-job queue. It MUST report each one's status individually and an overall
  status.
- **FR-008**: Each dependency probe MUST have a bounded timeout. A slow or hung dependency MUST
  be reported unhealthy and MUST NOT block the check.
- **FR-009**: Health responses MUST NOT include secrets, connection details or internal error
  messages.
- **FR-010**: Health checks MUST be reachable without authentication. They MUST be exempt from
  request logging noise, by logging at debug level or sampling.

#### Logging & tracing

- **FR-011**: All application logging MUST go through one shared structured logger. It emits
  one machine-parseable record per entry, with level, ISO-8601 UTC timestamp, message, context
  (module) and metadata. Emojis are not allowed.
- **FR-012**: The service MUST accept a correlation identifier from an incoming request header,
  or generate one when it is absent or invalid. It MUST attach the identifier to every log
  entry for that request and return it in a response header.
- **FR-013**: Error logs MUST include the stack trace, error code, request method and route,
  and acting user identifier when known.
- **FR-014**: The logger MUST redact known sensitive fields (passwords, tokens, secrets,
  authorization and cookie headers) from all entries.
- **FR-015**: The log level MUST be set through configuration.
- **FR-016**: Each completed request MUST be logged once, with method, route, status code,
  duration and correlation identifier.

#### Errors

- **FR-017**: All error responses MUST use one envelope with status code, stable error code,
  human-readable message, correlation identifier, and optional field-level details. On 4xx
  responses the stable error code is the reference clients use for localization.
- **FR-018**: Error codes MUST come from one central catalogue of stable identifiers, which is
  append-only: a code is never renamed or reused.
- **FR-019**: Unexpected errors MUST be returned to clients as a generic internal error with no
  stack traces, queries or internal identifiers, and MUST be logged in full server-side.
- **FR-020**: Request bodies MUST be validated against strict contracts. Unknown fields MUST be
  rejected, and body size MUST be capped.

#### Runtime & structure

- **FR-021**: All API routes MUST be served under a versioned base path (for example `/v1`).
  Health checks MAY sit outside it.
- **FR-022**: The service MUST apply baseline HTTP security protections: security response
  headers, an explicit cross-origin allowlist from configuration, and request size limits.
- **FR-023**: The service MUST shut down gracefully on termination signals. It stops accepting
  new requests, drains in-flight ones within a configured grace period, and closes dependency
  connections.
- **FR-024**: The project MUST follow the folder structure and layering fixed by the
  constitution (feature modules, shared infrastructure, framework-agnostic utilities,
  migrations, tests).
- **FR-025**: The foundation MUST provide shared building blocks that later features reuse:
  - an HTTP status constant set;
  - the error-code catalogue;
  - time utilities;
  - a dependency "ping" capability for each infrastructure client.
- **FR-026**: The foundation MUST include database migration tooling with a baseline migration,
  so later features add migrations in a consistent way.

#### Continuous integration

- **FR-027**: An automated pipeline MUST run on every push and pull request. It runs install,
  a dependency vulnerability check (failing on high or critical findings), lint, type check,
  unit tests, integration tests (against real database and cache instances), migration
  apply/rollback/re-apply, and production build.
- **FR-028**: Any failing pipeline stage MUST mark the run as failed and block merging.

#### Developer experience

- **FR-029**: The repository MUST provide a documented way to start local dependencies
  (database, cache) and a README covering setup, configuration, running, testing and
  migrations.

#### Tests for this feature

- **FR-030**: The foundation itself MUST ship with tests:
  - integration tests covering health (healthy and degraded), the error envelope, and
    correlation identifier propagation;
  - unit tests for configuration validation.

### Key Entities

This feature stores no business data. The conceptual entities are:

- **Configuration setting**: a named, typed value supplied by the environment. Attributes: name,
  expected format or range, required flag, sensitivity (secret or not).
- **Dependency health status**: the result of probing one dependency. Attributes: dependency
  name, status (healthy or unhealthy), response time.
- **Log entry**: one structured record. Attributes: level, timestamp, message, context,
  correlation identifier, metadata, and error details (stack, code) when applicable.
- **Error response**: the client-facing error envelope. Attributes: status, stable error code,
  message, correlation identifier, optional details.
- **Correlation identifier**: a unique id per request that links client responses, log entries
  and future background jobs.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: In 100% of tested startups with a missing or invalid required setting, the
  service refuses to start and names every offending setting. In none of them is a setting
  value printed.
- **SC-002**: Health checks respond within 1 second even when a dependency is down or hanging.
- **SC-003**: After a dependency becomes unavailable, readiness reports it unhealthy on the
  next check. After it recovers, readiness reports healthy on the next check, without a
  restart.
- **SC-004**: 100% of log entries produced while handling a request carry that request's
  correlation identifier, and 100% of log entries are machine-parseable records.
- **SC-005**: 100% of error responses across the tested scenarios (unknown route, validation
  failure, internal fault, oversized body) share the same envelope and carry a stable error
  code. None expose stack traces or internal details.
- **SC-006**: The verification pipeline completes in under 10 minutes for the foundation
  codebase. A change with a failing check is never shown as mergeable.
- **SC-007**: A developer new to the project can go from fresh clone to a running service with
  passing tests in under 15 minutes, using only the README.
- **SC-008**: On a termination signal, in-flight requests complete successfully within the
  grace period, and the process exits cleanly.

## Assumptions

- The technology stack, folder structure, logging format and error conventions are fixed by the
  project constitution (v1.0.0) and are not re-decided here.
- The background job queue uses the same cache/broker infrastructure as the cache. Its
  readiness probe checks that the queue's connection can be reached. No job processors are
  built in this feature.
- The CI platform is GitHub Actions, the most common default. Moving to another platform would
  change only the pipeline definition, not the stages.
- Local dependencies run in containers. Developers have a container runtime and the documented
  runtime version installed.
- Health endpoints are unauthenticated, which is standard for orchestrator probes. Because they
  expose only status values, this leaks nothing sensitive.
- The baseline migration creates no business tables. It only establishes migration tooling and
  history.
- Out of scope, each delivered by the first feature that needs it:
  - authentication and authorization;
  - rate limiting;
  - idempotency;
  - pagination/filtering helpers;
  - caching with stampede protection;
  - background job processors;
  - business modules.
- Deployment manifests (container images for production, infrastructure definitions) are out of
  scope. A production build artifact is the deliverable.
