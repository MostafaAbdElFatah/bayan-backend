# Implementation Plan: [FEATURE]

**Branch**: `[###-feature-name]` | **Date**: [DATE] | **Spec**: [link]

**Input**: Feature specification from `/specs/[###-feature-name]/spec.md`

**Note**: This template is filled in by the `/speckit-plan` command; its definition describes the execution workflow.

## Summary

[Extract from feature spec: primary requirement + technical approach from research]

## Technical Context

<!--
  ACTION REQUIRED: Replace the content in this section with the technical details
  for the project. The structure here is presented in advisory capacity to guide
  the iteration process.
-->

**Language/Version**: PHP `^8.3` (PHP 8.5 active runtime), TypeScript `^5.7`

**Primary Dependencies**: Laravel `^13.17`, Fortify `^1.45` (2FA & Passkeys), Wayfinder `^0.1`, Inertia.js `^3.0`, React `^19.2`, Tailwind CSS `^4.0`, Radix UI, Vite (`vite-plus`)

**Storage**: Relational SQL (PostgreSQL 16+ target production architecture; SQLite for local/isolated tests where DB-specific features permit)

**Testing**: Pest `^5.5`, `pest-plugin-laravel` `^5.0`, Larastan `^3.9`, Laravel Pint `^1.27` (plus approved `PCOV`/`Xdebug`, Pest Browser/Architecture/Snapshot plugins, and Infection PHP)

**Target Platform**: Linux server / web application (SSR-capable Inertia v3 + REST API endpoints)

**Project Type**: Feature-Based Laravel 13 web application & API backend (`bayan-backend`)

**Performance Goals**: [domain-specific, e.g., <200ms P95 search latency, zero N+1 regressions]

**Constraints**: [domain-specific, e.g., ACID transactions for version approvals, English-only repository artifacts, explicit approval before package installs]

**Scale/Scope**: [domain-specific, e.g., affected entities, endpoints, Inertia pages, roles]

## Constitution Check

_GATE: Must pass before Phase 0 research. Re-check after Phase 1 design._

- [ ] **Principle I (Feature-Based Architecture & Anti-Bloat)**: Places domain code inside `app/Features/{Feature}/` (creating only needed sub-directories; zero empty folders), puts only genuinely cross-feature code in `app/Shared/`, keeps top-level providers in `app/Providers/`, maintains unidirectional acyclic `DAG` dependencies (no circular deps or cross-feature HTTP imports), preserves Laravel framework roots (`database/`, `routes/`, `config/`, `bootstrap/`, `tests/`), and avoids fat controllers/models/services, duplicate logic, or speculative repositories/interfaces.
- [ ] **Principle II (Strict Modern PHP & Laravel Standards)**: Explicit parameter/return/property types, `TitleCase` backed enums, `readonly` DTOs where helpful, constructor property promotion, and native Laravel features preferred over new packages.
- [ ] **Principle III (Relational Integrity & Auditability)**: Explicit PK/FK/unique constraints and query-driven indexes; `JSON`/`JSONB` only where justified; reversible migrations (never editing deployed migrations); `DB::transaction` for atomic multi-write workflows.
- [ ] **Principle IV (Thin HTTP Boundaries & Security)**: Validation/normalization in `FormRequest` (+ reusable `Rule`), authorization via `Policies`/`Gates`/middleware, output via `API Resources` or typed Inertia props, never trusting client ownership/role fields.
- [ ] **Principle V (Pest-First Testing & 100% Target)**: Mandatory Pest `v5` Unit, Feature, Architecture, and regression tests targeting 100% line/branch coverage of relevant application code (measured with `PCOV`/`Xdebug`); zero skipped/weakened tests.
- [ ] **Principle VI (Evidence-Based Performance & Async Discipline)**: N+1 prevention via eager loading/pagination, explicit cache invalidation, and idempotent queued Jobs only for genuinely long-running side effects.
- [ ] **Principle VII (Phase-Gated Execution)**: Single approved phase scope with 9-point Pre-Phase Approval Request before starting and 11-point Phase Completion Report upon finishing; no unauthorized package installs.
- [ ] **English-Only Artifact Policy**: All specs, plans, tasks, code, comments, PHPDoc, migrations, tests, and docs authored in English (`en`).

## Project Structure

### Documentation (this feature)

```text
specs/[###-feature]/
├── plan.md              # This file (/speckit-plan command output)
├── research.md          # Phase 0 output (/speckit-plan command)
├── data-model.md        # Phase 1 output (/speckit-plan command)
├── quickstart.md        # Phase 1 output (/speckit-plan command)
├── contracts/           # Phase 1 output (/speckit-plan command)
└── tasks.md             # Phase 2 output (/speckit-tasks command - NOT created by /speckit-plan)
```

### Source Code (repository root)

<!--
  ACTION REQUIRED: Replace the placeholder tree below with the concrete layout
  for this feature. Delete unused options and expand the chosen structure with
  real paths (e.g., apps/admin, packages/something). The delivered plan must
  not include Option labels.
-->

```text
app/
├── Features/
│   └── {FeatureName}/   # Only sub-directories actually needed (zero empty folders)
│       ├── Actions/     # Single-purpose business operations
│       ├── Controllers/ # Thin orchestrators (~20–40 lines per action)
│       ├── DTOs/        # Immutable readonly payloads (only where helpful)
│       ├── Enums/       # Domain-specific TitleCase backed PHP enums
│       ├── Events/      # Domain events (where justified)
│       ├── Exceptions/  # Domain exceptions
│       ├── Jobs/        # Focused idempotent queued jobs
│       ├── Listeners/
│       ├── Middleware/  # Feature-specific middleware
│       ├── Models/      # Persistence, relationships, casts, simple scopes
│       ├── Policies/    # Feature authorization boundaries
│       ├── Requests/    # FormRequests for validation & input normalization
│       ├── Resources/   # Eloquent API Resources
│       ├── Services/    # Multi-action coordination (never God services)
│       └── Traits/      # Feature-scoped traits
├── Shared/              # Genuinely cross-feature / domain-agnostic code only
│   ├── Actions/
│   ├── Contracts/
│   ├── Controllers/     # Shared abstract base Controller
│   ├── DTOs/
│   ├── Enums/
│   ├── Exceptions/
│   ├── Helpers/
│   ├── Middleware/      # Global web middleware
│   ├── Policies/
│   ├── Services/
│   └── Traits/
└── Providers/
    └── AppServiceProvider.php

database/
├── factories/           # Bound via #[UseFactory] / #[UseModel]
├── migrations/
└── seeders/

resources/js/            # Inertia v3 + React 19 + TypeScript + Wayfinder
routes/
tests/
├── Unit/
├── Feature/
├── Browser/
└── Architecture/        # Enforces DAG boundaries, Shared purity & zero empty dirs
```

**Structure Decision**: Uses the domain-oriented Feature-Based Laravel 13 layout documented in the BAYAN Backend Constitution (`v2.0.0`, Principle I). Create ONLY directories containing concrete files; keep framework roots (`database/`, `routes/`, `config/`, `bootstrap/`, `resources/js/`, `tests/`) in standard Laravel locations.

## Complexity Tracking

> **Fill ONLY if Constitution Check has violations that must be justified**

| Violation                  | Why Needed         | Simpler Alternative Rejected Because |
| -------------------------- | ------------------ | ------------------------------------ |
| [e.g., 4th project]        | [current need]     | [why 3 projects insufficient]        |
| [e.g., Repository pattern] | [specific problem] | [why direct DB access insufficient]  |
