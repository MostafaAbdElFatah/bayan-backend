<!--
Sync Impact Report
- Version change: 1.0.0 → 2.0.0
- Rationale: MAJOR bump — backward-incompatible redefinition of Principle I from flat conventional Laravel folders (which prohibited domain-module trees) to a domain-oriented Feature-Based Architecture (`app/Features/*`, `app/Shared/*`, `app/Providers/*`).
- Modified principles:
  - I. Conventional Laravel Architecture & Anti-Bloat → I. Domain-Oriented Feature-Based Architecture & Anti-Bloat
  - IV. Thin HTTP Boundaries & Security-by-Default (clarified Feature-owned FormRequests, Policies, and Middleware vs. Shared/global Middleware)
  - V. Comprehensive Pest-First Testing & 100% Coverage Target (NON-NEGOTIABLE) (clarified Feature-Based DAG and Shared-purity architecture assertions)
- Added sections:
  - Laravel Compatibility & Migration Guardrails (within Principle I)
  - Architecture Decision & Domain Ownership Summary (Business Domains, Shared Admission Gate, Dependency Rules)
- Removed sections: None
- Templates requiring updates:
  - ✅ updated: .specify/templates/plan-template.md
  - ✅ updated: .specify/templates/tasks-template.md
  - ✅ verified (no changes required): .specify/templates/spec-template.md
  - ✅ verified (no changes required): .specify/templates/checklist-template.md
  - ✅ verified (no changes required): .agents/skills/speckit-*/SKILL.md
  - ⚠ pending (out of /speckit-constitution scope — update via feature workflows): specs/001-bayan-qa-mvp/{plan.md,tasks.md}, specs/002-feature-based-architecture/{spec.md,plan.md,research.md,tasks.md}, docs/architecture/feature-based-architecture.md
- Follow-up TODOs: None
-->

# BAYAN Backend Constitution

## Core Principles

### I. Domain-Oriented Feature-Based Architecture & Anti-Bloat

All application business code MUST be organized around cohesive business **Features** rather than
centralized technical-layer folders, while preserving Laravel's standard framework roots and
single `"App\\": "app/"` PSR-4 autoloading root:

```text
app/
├── Features/
│   ├── Auth/          # Authentication, credentials, account access
│   ├── Users/         # User profiles and account management
│   ├── Questions/     # Question lifecycle and management
│   ├── Answers/       # Answer management
│   ├── Comments/      # Comment management
│   ├── Categories/    # Category management and hierarchy
│   ├── Tags/          # Tag management and assignments
│   └── Versioning/    # Version creation, review, approval, rejection, comparison, comments
├── Shared/            # Genuinely reusable cross-feature foundations only
│   ├── Actions/
│   ├── Contracts/
│   ├── DTOs/
│   ├── Enums/
│   ├── Exceptions/
│   ├── Middleware/
│   ├── Services/
│   ├── Traits/
│   ├── Helpers/
│   ├── Policies/
│   └── Controllers/   # Shared abstract base Controller when needed
└── Providers/
    └── AppServiceProvider.php
```

**Domain & `Shared` Boundary Rules**:

- **Zero empty directories & minimal layers**: Each Feature MUST contain ONLY the sub-directories
  it actually needs (e.g., `Actions/`, `Controllers/`, `Requests/`, `Middleware/`, `Models/`,
  `Enums/`, `Services/`, `Policies/`, `Resources/`, `DTOs/`, `Events/`, `Listeners/`, `Jobs/`,
  `Exceptions/`, `Traits/`). Empty placeholder folders and unimplemented domain folders MUST NOT
  be created.
- **Extensibility without restructuring**: New business domains (such as `Languages` when
  implemented) MUST be added directly under `app/Features/{FeatureName}/` without restructuring
  existing unrelated Features.
- **Strict `Shared` admission gate**: `app/Shared/` MUST contain ONLY genuinely reusable,
  domain-agnostic or cross-feature components (such as global web middleware, cross-feature value
  catalogs/enums, shared abstract base controller, or domain-agnostic validation traits used by
  multiple Features). Feature-specific logic, single-domain validation rules, and single-domain
  enums MUST NOT be placed in `Shared`.
- **No circular dependencies (`DAG`)**: Features MUST avoid circular dependencies. Cross-feature
  dependencies MUST flow unidirectionally (Directed Acyclic Graph) toward public domain records,
  enums, actions, or DTOs; importing another Feature's HTTP boundary or internal presentation/
  authorization classes (`Controllers`, `Requests`, `Policies`, `Resources`) is prohibited.
- **Service Providers**: Application-level Service Providers MUST remain in `app/Providers/`.
  Feature-specific Service Providers MUST NOT be introduced unless a Feature has a proven
  registration requirement that standard auto-discovery or central bootstrap cannot satisfy.
- **Enums**: Enums MUST be classified by domain ownership, placing single-domain enums in their
  owning Feature's `Enums/` directory and genuinely cross-feature enums in `app/Shared/Enums/`.

**SOLID & Anti-Bloat Rules**:

- Controllers MUST remain thin orchestrators (review threshold: ~20–40 lines per action) with zero
  business logic, zero direct database manipulation, and zero complex queries, delegating to
  focused `Actions` or cohesive `Services`.
- Eloquent Models MUST focus strictly on persistence, relationships, casts, and simple scopes
  without embedding business workflows or heavy query logic.
- Single-purpose business operations MUST live in focused `Actions`; multi-action coordination MUST
  live in cohesive `Services` (never giant resource "God services").
- Repository classes, unnecessary interfaces, and forced Clean Architecture layers MUST NOT be
  introduced automatically; add abstractions only when solving a proven persistence or multi-driver
  boundary problem.
- Duplicate business logic MUST be avoided.
- Methods SHOULD stay within ~10–30 lines and files within ~200 lines unless cohesion clearly
  justifies more; code MUST NOT be split arbitrarily solely to satisfy line counts.

**Laravel Compatibility & Framework-Root Invariants**:

- Standard framework-level directories (`database/{migrations,factories,seeders}`, `routes/`,
  `config/`, `bootstrap/`, `resources/js/`, `tests/`) MUST remain in their standard Laravel
  locations unless there is a justified architectural reason to move them.
- Migrations and refactoring changes MUST preserve Composer PSR-4 autoloading, Eloquent models and
  relationships, route registration, middleware registration and aliases, policy discovery (native
  `Gate::guessPolicyName()` / `#[UsePolicy]`), model-factory bindings (`#[UseFactory]` /
  `#[UseModel]`), Service Container bindings, dependency injection, events/listeners, observers,
  jobs/notifications, Artisan commands, and third-party package integrations (e.g., Fortify,
  Spatie Permission, Wayfinder).
- Architectural refactorings MUST preserve existing business behavior, API endpoint contracts,
  routes, authorization rules, and database schema (`zero` unintended breaking changes) and MUST
  proceed incrementally—analyzing the codebase and dependencies first, migrating one Feature at a
  time, updating all namespaces/imports/registrations consistently, and validating each slice
  before advancing. Never perform blind file moves.
- Architecture documentation MUST explain the directory structure, domain boundaries, `Shared`
  placement criteria, dependency rules, and conventions for adding new Features.

Rationale: Organizing around cohesive business domains makes feature code easy to locate, extend,
and reason about as BAYAN grows, while strict `Shared` purity, acyclic dependency rules, and
anti-bloat guardrails prevent premature Clean Architecture ceremony and cross-feature coupling.

### II. Strict Modern PHP & Idiomatic Laravel Standards

Code MUST target modern PHP (`^8.3` constraint, PHP 8.5 runtime) and Laravel 13 conventions,
enforced continuously via Laravel Pint (`PSR-12` / project preset) and Larastan static analysis:

- Explicit parameter type hints, return type declarations, typed properties, and curly braces on
  all control structures MUST be used everywhere.
- Fixed value sets MUST use `TitleCase` backed PHP Enums; structured cross-layer payloads SHOULD
  use immutable `readonly` DTOs where they add clarity over validated arrays.
- Constructor property promotion and container dependency injection MUST be preferred over global
  state or static coupling; empty zero-parameter constructors MUST be omitted.
- Native Laravel capabilities (Form Requests, Eloquent API Resources, Policies, Events, Queues,
  Cache, Wayfinder typed routes, Inertia v3 props) MUST be used before proposing any third-party
  package.

Rationale: Strong typing, static analysis, and native framework primitives eliminate whole classes
of runtime defects and dependency maintenance debt.

### III. Relational Integrity, Multilingual Schema & Auditability

Database architecture MUST prioritize normalization, referential integrity, and query-driven
indexing before application convenience:

- Every table MUST define explicit primary keys, foreign key constraints with deliberate cascade
  or restrict semantics, unique constraints, minimal nullability, and indexes matched to real
  access paths.
- `JSON`/`JSONB` columns MUST be used only where structurally justified (such as immutable
  polymorphic `VERSIONS` snapshots) and MUST NOT replace normalized relational entities.
- Every migration MUST carry an intention-revealing name, implement safe rollback (`down()`) where
  feasible, and NEVER mutate already-deployed historical migrations.
- Multi-write operations that must succeed or fail atomically (including version approvals,
  translation publishing, and audit trail recording) MUST execute inside explicit `DB::transaction`
  boundaries.
- Realistic Eloquent Factories and repeatable, secret-free Seeders MUST separate essential
  reference data from development/demo fixtures.

Rationale: BAYAN's multilingual encyclopedic content and non-destructive revision lineage depend
on database-enforced invariants rather than fragile application-only checks.

### IV. Thin HTTP Boundaries & Security-by-Default

Every HTTP and Inertia entry point MUST enforce validation, authorization, and output shaping at
the boundary:

- Input validation and normalization MUST reside in `FormRequest` classes owned by their
  respective Feature (`app/Features/{Feature}/Requests/`, plus reusable `Rule` objects where
  justified); raw `Request` instances MUST NOT be passed deep into Actions or Services.
- Feature-specific Middleware and `Policies` MUST reside inside their owning Feature, while global
  application-wide Middleware MUST reside in `app/Shared/Middleware/` or framework bootstrap.
- Authorization MUST be enforced via Laravel `Policies`, `Gates`, and middleware; client-supplied
  ownership IDs, role flags, or permission attributes MUST NEVER be trusted.
- Responses MUST serialize through Eloquent `API Resources` or typed Inertia v3 page contracts
  with accurate HTTP status codes, pagination, and zero leaked secrets, tokens, or production
  exception stack traces.
- Authentication, 2FA, passkeys, rate limiting, mass-assignment protection, and file-upload
  hardening MUST follow Laravel Fortify and framework security best practices.

Rationale: Isolating untrusted input and access control at the perimeter keeps core Actions pure,
testable, and resilient against privilege escalation.

### V. Comprehensive Pest-First Testing & 100% Coverage Target (NON-NEGOTIABLE)

Testing with Pest PHP (`v5`) is mandatory across every development phase and MUST NEVER be
deferred or treated as optional:

- Every new feature MUST ship with automated tests, and every bug fix MUST include a regression
  test before completion.
- The test suite MUST organize coverage across `Unit` (Actions, Services, DTOs, rules, edge
  cases), `Feature` (HTTP/API endpoints, Inertia flows, auth/authz, transactions, validation),
  `Architecture` (enforcing Feature-Based `DAG` boundaries, `Shared` purity, zero circular
  dependencies, zero empty directories, thin controllers, and anti-bloat rules via Pest
  Architecture testing),
  `Browser` (critical end-to-end workflows), `Snapshots` (stable normalized payloads), and
  `Mutation` testing (Infection PHP) plus external load/stress verification (`k6`/JMeter/Locust)
  where applicable.
- Relevant application code MUST target **100% line and measurable branch coverage** verified via
  `PCOV` or `Xdebug`. Any genuinely untestable or generated code below 100% MUST be explicitly
  documented and justified.
- Assertions MUST NEVER be weakened, tests MUST NEVER be deleted or skipped to force green builds,
  and test passage or coverage numbers MUST NEVER be claimed without actual command execution.

Rationale: High-trust scholarly and versioned editorial workflows require provable behavioral,
architectural, and mutation-resilient verification.

### VI. Evidence-Based Performance & Asynchronous Discipline

Performance work MUST be driven by measurement rather than premature complexity:

- Queries MUST prevent `N+1` regressions through deliberate eager loading, column selection,
  pagination, and index verification against execution plans.
- Caching MUST only be introduced with an explicit invalidation strategy and MUST NEVER expose
  stale or sensitive user-scoped data.
- Long-running side effects (mail, notifications, heavy indexing) SHOULD run as small, focused,
  idempotent queued Jobs with explicit retry and failure handling; straightforward synchronous
  operations MUST NOT be over-engineered into event/queue chains without clear benefit.

Rationale: Evidence-led tuning preserves sub-200ms responsiveness while honoring simplicity.

### VII. Phase-Gated Execution & Explicit Approval Protocol (NON-NEGOTIABLE)

All engineering work MUST proceed strictly one approved phase at a time with zero unauthorized
execution:

- No phase (including Phase 0 read-only analysis), feature implementation, package installation,
  schema migration, or out-of-scope file edit MAY begin without explicit user approval.
- Before any phase begins, the engineer MUST present a **9-point Pre-Phase Approval Request**
  covering: (1) objective, (2) planned tasks, (3) expected affected files/directories,
  (4) dependencies on prior phases, (5) validation strategy, (6) testing strategy, (7) required
  package installations, (8) risks/architectural decisions, and (9) an explicit approval prompt,
  then **STOP**.
- Silence or prior-phase approval MUST NEVER be interpreted as authorization for the next phase.
- Upon finishing an approved phase, the engineer MUST run all relevant checks and deliver an
  **11-point Phase Completion Report** (summary, files created/modified/deleted, architectural
  decisions, commands executed, test breakdown, measured coverage, code quality review,
  outstanding issues, and next-phase proposal), then **STOP**.

Rationale: Strict phase gates guarantee human architectural oversight, predictable scope control,
and clean rollback points across complex delivery milestones.

## Technology Stack & English-Only Artifact Policy

- **Backend Runtime & Framework**: PHP `^8.3` (PHP 8.5 active runtime), Laravel `^13.17`, Laravel
  Fortify `^1.45` (2FA & Passkeys), Laravel Wayfinder `^0.1`.
- **Frontend & SPA Layer**: Inertia.js `^3.0`, React `^19.2`, TypeScript `^5.7`, Tailwind CSS
  `^4.0`, Radix UI primitives, Vite (`vite-plus`).
- **Persistence**: Relational SQL database (PostgreSQL 16+ target production architecture; SQLite
  supported for local/isolated test execution where DB-specific features permit).
- **Quality & Verification Tooling**: Pest `^5.5`, `pest-plugin-laravel` `^5.0`, Larastan `^3.9`,
  Laravel Pint `^1.27`, Laravel Boost `^2.11`, plus approved additions for `PCOV`/`Xdebug`, Pest
  Architecture/Browser/Snapshot plugins, and Infection PHP.
- **Dependency Gate**: Installing, upgrading, or removing any Composer or NPM package MUST receive
  explicit user approval after verifying compatibility and confirming Laravel lacks a native
  solution.
- **English-Only Repository Policy**: Every artifact committed or generated in the workspace—
  including Spec Kit files (`constitution.md`, `spec.md`, `plan.md`, `tasks.md`, checklists), PHP
  and TypeScript source code, identifiers, comments, PHPDoc, migrations, tests, commit messages,
  and technical documentation—MUST be authored in **English (`en`)**. Arabic (`ar`) is reserved
  exclusively for direct user conversation when requested and for bilingual domain data payloads/seed
  content.

## Phased Implementation Lifecycle & Quality Gates

Engineering delivery follows the eleven sequential phases defined in `project.md`:

- **Phase 0**: Project Analysis & Architecture (strictly read-only assessment; zero mutations).
- **Phase 1**: Migrations, Factories & Seeders.
- **Phase 2**: Eloquent Models, Relationships, Casts, Enums & Scopes.
- **Phase 3**: Form Requests, Validation Rules & DTOs.
- **Phase 4**: Business Logic (`Actions` & coordinating `Services` with `DB::transaction`).
- **Phase 5**: Thin Controllers, Routes (Wayfinder-compatible) & API Resources / Inertia Responses.
- **Phase 6**: Authentication, Authorization (`Policies`/`Gates`), Rate Limiting & Security
  Hardening.
- **Phase 7**: Events, Listeners, Idempotent Queued Jobs, Notifications & Scheduling.
- **Phase 8**: Comprehensive Pest Suite Consolidation (Unit, Feature, Browser, Architecture,
  Snapshot, Stress, Mutation & 100% Coverage Verification).
- **Phase 9**: Evidence-Based Performance & Query/Cache Optimization.
- **Phase 10**: Technical Documentation & Final Holistic Audit.

**Decision Priority Order**: Whenever trade-offs arise, resolve them strictly in this order:
`1. Maintainability → 2. Readability → 3. Security → 4. Correctness → 5. Testability → 6. Scalability → 7. Performance → 8. Simplicity`.

**Mandatory Pre-Completion Quality Gate**: No phase or task MAY be marked complete until:

1. Modified PHP files are formatted via `vendor/bin/pint --dirty --format agent`.
2. Static analysis (`composer types:check` / `phpstan analyse`) and TypeScript checks
   (`npm run types:check`) pass without regressions.
3. All affected Pest test groups (including architecture tests when structural code changes) are
   executed and pass, and the Mandatory Code Review Checklist (Architecture, Code Quality, PHP,
   Security, Testing) is verified clean.

## Governance

This Constitution supersedes ad-hoc habits, generic starter templates, and conflicting defaults
across all specifications, implementation plans, task lists, and code reviews in `bayan-backend`.

- **Amendment Procedure**: Any modification to this Constitution requires (1) documented technical
  rationale, (2) explicit user approval before editing `.specify/memory/constitution.md`, (3) an
  updated Sync Impact Report comment, and (4) synchronous propagation across `.specify/templates/*`
  and affected active specs.
- **Versioning Policy**: Constitution versions follow Semantic Versioning (`MAJOR.MINOR.PATCH`):
    - `MAJOR`: Backward-incompatible governance changes, principle removals, or redefinitions.
    - `MINOR`: Addition of a new principle/section or materially expanded normative obligations.
    - `PATCH`: Wording clarifications, formatting refinements, or typo fixes with no rule change.
- **Compliance Review**: Every `/speckit-plan` Constitution Check, `/speckit-analyze` audit, pull
  request, and Phase Completion Report MUST explicitly verify adherence to Principles I–VII. Any
  justified exception (such as a necessary repository abstraction or <100% coverage on generated
  code) MUST be logged in the plan's `Complexity Tracking` table and approved by the user.
- **Runtime Guidance**: Day-to-day framework and tool conventions in `AGENTS.md` and the phased
  delivery protocol in `project.md` complement this Constitution; if any conflict arises, this
  Constitution's non-negotiable principles and explicit user instructions govern.

**Version**: 2.0.0 | **Ratified**: 2026-12-26 | **Last Amended**: 2026-12-26
