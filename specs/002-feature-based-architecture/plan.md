# Implementation Plan: Business Feature-Based Architecture Refactoring

**Branch**: `refactor/feature-based-architecture` (`002-feature-based-architecture`) | **Date**: 2026-12-26 | **Spec**: [specs/002-feature-based-architecture/spec.md](./spec.md)

**Input**: Feature specification from `/specs/002-feature-based-architecture/spec.md` (including `Session 2026-12-26` Clarifications `Q1`–`Q5`)

## Summary

Incrementally refactor `bayan-backend` from centralized technical-layer directories (`app/Actions`, `app/Concerns`, `app/Enums`, `app/Http/*`, `app/Models`) into a domain-oriented **Feature-Based Architecture** (`app/Features/{Auth,Users,...}`, `app/Shared/{Controllers,Enums,Middleware,Traits}`, and `app/Providers/*`) under the existing `App\` PSR-4 root, with **zero behavioral, route, API contract, or database schema changes**. Execution proceeds one verified slice at a time (Constitution Principle I amendment → `Shared` foundation → `Features/Users` → `Features/Auth` → feature-aligned `tests/` & Pest `v5` `DAG` architecture rules → English architecture documentation & `001-bayan-qa-mvp` task-path synchronization), creating only populated directories on disk (`0` empty folders).

## Technical Context

**Language/Version**: PHP `^8.3` (PHP `8.5` active runtime), TypeScript `^5.7`

**Primary Dependencies**: Laravel `^13.17`, `spatie/laravel-permission` `^8.6`, Laravel Fortify `^1.45` (2FA & Passkeys), Laravel Wayfinder `^0.1.14`, Inertia.js `^3.0`, React `^19.2`, Tailwind CSS `^4.0`, Radix UI, Vite (`vite-plus`)

**Storage**: Relational SQL (PostgreSQL `16+` production target; SQLite `:memory:` for isolated Pest runs) — **zero schema or migration modifications in this feature**

**Testing**: Pest `^5.5` (including native `arch()` architecture testing), `pest-plugin-laravel` `^5.0`, Larastan `^3.9` (Level 7), Laravel Pint `^1.27`, TypeScript `tsc --noEmit`

**Target Platform**: Linux server / web application (SSR-capable Inertia v3 + `/api/v1` REST API)

**Project Type**: Feature-Based Laravel 13 web application & API backend (`bayan-backend`)

**Performance Goals**: Zero runtime overhead (`0` extra service providers, `0` extra database queries, static Composer PSR-4 autoloading, native PHP 8 `#[UseFactory]`/`#[UseModel]` attributes and built-in `Gate` policy discovery)

**Constraints**: `100%` preservation of existing routes, HTTP status codes, payloads, middleware ordering, rate limits (`120`/`30`/`6` per minute), and database schema (`FR-016`); `0` empty directories (`SC-002`); `0` circular dependencies (`FR-015` `DAG`); `0` speculative repositories/interfaces; English-only repository artifacts (`en`); explicit user approval required before each execution phase (`Principle VII`)

**Scale/Scope**: 18 existing `app/` PHP classes (16 relocated into `app/Shared/*`, `app/Features/Users/*`, and `app/Features/Auth/*`; 2 providers updated in place under `app/Providers/*`), 1 empty `app/Console/Commands` tree removed, 6 framework/config/route/database reference files updated, 3 Wayfinder TypeScript imports updated, 13 existing Pest test files aligned/updated, 1 English architecture guide created (`docs/architecture/feature-based-architecture.md`), and governance/path synchronization across `.specify/memory/constitution.md` + `specs/001-bayan-qa-mvp/{plan.md,tasks.md}`

## Constitution Check

_GATE: Evaluated before Phase 0 research AND re-verified after Phase 1 design (`research.md`, `data-model.md`, `contracts/architecture-boundaries.md`, `quickstart.md`)._

- [x] **Principle I (Architecture & Anti-Bloat — Approved Amendment Scoped via Clarification Q5)**: Current Constitution `v1.0.0` Principle I prescribes flat technical folders (`app/Actions`, `app/Models`, etc.) and forbids domain-module trees. Per explicit stakeholder mandate and Clarification Q5 (`Option A`), Slice 1 formally amends Principle I (with explicit user approval under the Governance Amendment Procedure, bumping Constitution `v1.0.0` → `v2.0.0`) to codify `app/Features/*` + `app/Shared/*` + `app/Providers/*` while preserving every anti-bloat rule (SOLID single responsibility, thin ~20–40 line controllers, lean models, focused actions, cohesive non-God services, and zero speculative repositories/interfaces). Logged transparently in `Complexity Tracking` below.
- [x] **Principle II (Strict Modern PHP & Laravel Standards)**: Retains PHP `8.5` strict typing, `#[UseFactory]` / `#[UseModel]` / `#[Fillable]` / `#[Hidden]` PHP 8 attributes, explicit parameter/return types, Larastan Level 7, Pint formatting, and zero new Composer/NPM packages.
- [x] **Principle III (Relational Integrity & Auditability)**: Zero database schema or historical migration mutations (`FR-016`).
- [x] **Principle IV (Thin HTTP Boundaries & Security)**: Preserves `FormRequest` validation, `Gate`/Spatie middleware aliases, `RateLimiterType` quotas, Fortify 2FA/Passkeys, and Wayfinder typed routes unchanged.
- [x] **Principle V (Pest-First Testing & 100% Target)**: All `61` existing Pest tests (`542` assertions) remain green at every slice checkpoint, and `tests/Architecture/LayerArchitectureTest.php` is expanded to enforce Feature-Based `DAG` boundaries, `Shared` purity, and zero legacy top-level namespaces.
- [x] **Principle VI (Evidence-Based Performance & Async Discipline)**: Zero extra runtime indirection, wrappers, or unnecessary service providers (`FR-012`).
- [x] **Principle VII (Phase-Gated Execution & Dependency Gate)**: Zero new packages; execution will proceed strictly one user-approved phase/slice at a time following `/speckit-tasks`.
- [x] **English-Only Artifact Policy**: All generated specification, research, migration model, contract, quickstart, and planned documentation/code edits are 100% authored in English (`en`).

## Project Structure

### Documentation (this feature)

```text
specs/002-feature-based-architecture/
├── spec.md                              # Clarified feature specification (18 FRs, 5 Q&A clarifications)
├── checklists/
│   └── requirements.md                  # 16/16 passing Spec Quality Checklist
├── plan.md                              # This implementation plan
├── research.md                          # Complete 18-class audit & 6 resolved technical decisions
├── data-model.md                        # 9-domain ownership catalog, DAG & 18-class migration mapping
├── quickstart.md                        # Slice checkpoint & final verification commands
├── contracts/
│   └── architecture-boundaries.md       # Internal DAG/Shared rules & external non-regression contract
└── tasks.md                             # Generated next via /speckit-tasks (NOT created by /speckit-plan)
```

### Source Code (repository root — concrete post-refactoring state with zero empty directories)

```text
app/
├── Features/
│   ├── Auth/
│   │   ├── Actions/
│   │   │   ├── CreateNewUser.php
│   │   │   └── ResetUserPassword.php
│   │   ├── Controllers/
│   │   │   └── SecurityController.php
│   │   └── Requests/
│   │       ├── PasswordUpdateRequest.php
│   │       └── TwoFactorAuthenticationRequest.php
│   └── Users/
│       ├── Controllers/
│       │   └── ProfileController.php
│       ├── Models/
│       │   └── User.php
│       ├── Requests/
│       │   ├── ProfileDeleteRequest.php
│       │   └── ProfileUpdateRequest.php
│       └── Traits/
│           └── ProfileValidationRules.php
│   # Future BAYAN domains (Languages, Questions, Answers, Comments, Categories, Tags, Versioning)
│   # are cataloged in data-model.md and docs/architecture/feature-based-architecture.md,
│   # and created ONLY as their concrete files are implemented in 001-bayan-qa-mvp (T008+).
├── Providers/
│   ├── AppServiceProvider.php
│   └── FortifyServiceProvider.php
└── Shared/
    ├── Controllers/
    │   └── Controller.php
    ├── Enums/
    │   ├── RateLimiterType.php
    │   └── RoleName.php
    ├── Middleware/
    │   ├── HandleAppearance.php
    │   └── HandleInertiaRequests.php
    └── Traits/
        └── PasswordValidationRules.php

bootstrap/
├── app.php                              # Updated Shared\Middleware imports
└── providers.php                        # Unchanged

config/
└── auth.php                             # Updated Features\Users\Models\User import

database/
├── factories/
│   └── UserFactory.php                  # Updated User import + #[UseModel(User::class)]
├── migrations/                          # Unchanged
└── seeders/
    └── DatabaseSeeder.php               # Updated User import

docs/
└── architecture/
    └── feature-based-architecture.md    # English architecture reference guide (FR-018, AC-012)

resources/js/
├── actions/                             # Regenerated via wayfinder:generate
├── components/
│   └── delete-user.tsx                  # Updated Wayfinder ProfileController import
└── pages/
    └── settings/
        ├── profile.tsx                  # Updated Wayfinder ProfileController import
        └── security.tsx                 # Updated Wayfinder SecurityController import

routes/
├── api.php                              # Unchanged
├── console.php                          # Unchanged
├── settings.php                         # Updated ProfileController & SecurityController imports
└── web.php                              # Unchanged

tests/
├── Architecture/
│   └── LayerArchitectureTest.php        # Upgraded Feature-Based DAG & Shared boundary rules
├── Feature/
│   ├── Auth/                            # Existing 6 auth tests + migrated SecurityTest.php
│   ├── Shared/
│   │   └── RateLimitingTest.php         # Migrated from tests/Feature/RateLimitingTest.php
│   ├── Users/
│   │   └── ProfileUpdateTest.php        # Migrated from tests/Feature/Settings/ProfileUpdateTest.php
│   ├── DashboardTest.php
│   └── ExampleTest.php
└── Unit/
    └── ExampleTest.php
```

**Structure Decision**: Adopts the stakeholder-mandated `app/Features/{FeatureName}/*`, `app/Shared/*`, and `app/Providers/*` organization while strictly omitting unpopulated directories (`Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`, `Languages`, and unused sub-layers) until concrete classes are added, keeping standard Laravel roots (`bootstrap/`, `config/`, `database/`, `routes/`, `resources/`, `tests/{Unit,Feature,Architecture}`) intact.

## Complexity Tracking

| Governance Item                                              | Why Needed                                                                                                                                                                                                                              | Simpler / Prior Alternative Rejected Because                                                                                                                                                                                                       |
| ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Constitution Principle I Amendment (`v1.0.0` → `v2.0.0`)** | Stakeholder explicitly mandated refactoring from technical-layer folders into `app/Features/*` + `app/Shared/*` and confirmed in Clarification Q5 (`Option A`) that Principle I and `001-bayan-qa-mvp` task paths must be synchronized. | Keeping flat `app/Actions`, `app/Models`, `app/Http/*` folders was rejected by the stakeholder because growing multi-pillar BAYAN domains (9+ features, 24 tables, 35+ actions) scatter cohesive domain logic across global technical directories. |
