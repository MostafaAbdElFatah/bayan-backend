---
description: 'Task list template for feature implementation'
---

# Tasks: [FEATURE NAME]

**Input**: Design documents from `/specs/[###-feature-name]/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md, data-model.md, contracts/

**Tests**: MANDATORY per Constitution Principle V. Every feature MUST include automated Pest `v5` tests (Unit, Feature, Architecture when structural code changes, and regression tests for fixes) targeting 100% relevant application coverage.

**Language**: All task descriptions, artifacts, code, comments, tests, and docs MUST be authored in English (`en`).

**Phase Gate**: Obtain explicit user approval before starting any implementation phase (Constitution Principle VII). Present the 9-point Pre-Phase Approval Request and stop until approved.

**Organization**: Tasks are grouped by user story to enable independent implementation and testing of each story.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: Which user story this task belongs to (e.g., US1, US2, US3)
- Include exact file paths in descriptions

## Path Conventions

- **Feature-Based Laravel 13 backend (`bayan-backend`)**: `app/Features/{FeatureName}/{Layer}/`, `app/Shared/{Layer}/`, `app/Providers/` alongside standard framework roots `database/`, `routes/`, `resources/js/`, and `tests/`
- Create ONLY directories containing concrete files (zero empty folders) and avoid circular dependencies, `Shared` bloat, or speculative repository directories (Constitution `v2.0.0` Principle I)

<!--
  ============================================================================
  IMPORTANT: The tasks below are SAMPLE TASKS for illustration purposes only.

  The /speckit-tasks command MUST replace these with actual tasks based on:
  - User stories from spec.md (with their priorities P1, P2, P3...)
  - Feature requirements from plan.md
  - Entities from data-model.md
  - Endpoints from contracts/

  Tasks MUST be organized by user story so each story can be:
  - Implemented independently
  - Tested independently
  - Delivered as an MVP increment

  DO NOT keep these sample tasks in the generated tasks.md file.
  ============================================================================
-->

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Project initialization and basic structure

- [ ] T001 Confirm approved phase scope and directory layout per `plan.md` (no speculative folders or packages)
- [ ] T002 Verify required Laravel/Composer/NPM dependencies (request explicit approval before installing any package)
- [ ] T003 [P] Confirm quality tooling baseline (`vendor/bin/pint`, `composer types:check`, `npm run types:check`, `php artisan test`)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Core infrastructure that MUST be complete before ANY user story can be implemented

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

Examples of foundational tasks (adjust based on your project):

- [ ] T004 Create/update reversible migrations with explicit PK/FK/unique constraints and indexes in `database/migrations/`
- [ ] T005 [P] Configure authentication/authorization framework (`Policies`/`Gates`/Fortify) in `app/Features/{Feature}/Policies/` and `bootstrap/app.php`
- [ ] T006 [P] Define routing and middleware boundaries in `routes/`, `app/Shared/Middleware/` (global), and `app/Features/{Feature}/Middleware/` (feature-scoped)
- [ ] T007 Create base Eloquent models, backed `TitleCase` enums, factories, and repeatable seeders in `app/Features/{Feature}/Models/`, `app/Features/{Feature}/Enums/` (or `app/Shared/Enums/`), `database/factories/`, `database/seeders/`
- [ ] T008 Configure exception handling and logging without leaking sensitive details in `bootstrap/app.php`
- [ ] T009 Verify environment configuration keys in `.env.example` and `config/`

**Checkpoint**: Foundation ready - user story implementation can now begin in parallel

---

## Phase 3: User Story 1 - [Title] (Priority: P1) 🎯 MVP

**Goal**: [Brief description of what this story delivers]

**Independent Test**: [How to verify this story works on its own]

### Tests for User Story 1 (MANDATORY — Constitution Principle V) ⚠️

> **NOTE: Write these tests FIRST where TDD applies, verify assertions are meaningful, and target 100% coverage of relevant application code**

- [ ] T010 [P] [US1] Unit tests for Actions/Services/DTOs/Rules in `tests/Unit/`
- [ ] T011 [P] [US1] Feature tests for HTTP/API/Inertia flows, validation, authorization, and transactions in `tests/Feature/`
- [ ] T012 [P] [US1] Architecture test checks (thin controllers, layer rules, naming) in `tests/Architecture/`

### Implementation for User Story 1

- [ ] T013 [P] [US1] Create/update Eloquent models, relationships, casts, and scopes in `app/Features/{Feature}/Models/`
- [ ] T014 [P] [US1] Create Form Requests (and reusable DTOs/Rules if justified) in `app/Features/{Feature}/Requests/` and `app/Features/{Feature}/DTOs/`
- [ ] T015 [US1] Implement focused Action/Service (with `DB::transaction` for atomic multi-writes) in `app/Features/{Feature}/Actions/` or `app/Features/{Feature}/Services/`
- [ ] T016 [US1] Implement thin Controller, routes, and API Resource / Inertia response in `app/Features/{Feature}/Controllers/`, `routes/`, and `app/Features/{Feature}/Resources/`
- [ ] T017 [US1] Add Policy authorization checks and explicit error handling in `app/Features/{Feature}/Policies/`
- [ ] T018 [US1] Verify Pest tests pass for US1 (`php artisan test --compact`)

**Checkpoint**: At this point, User Story 1 should be fully functional and testable independently

---

## Phase 4: User Story 2 - [Title] (Priority: P2)

**Goal**: [Brief description of what this story delivers]

**Independent Test**: [How to verify this story works on its own]

### Tests for User Story 2 (MANDATORY — Constitution Principle V) ⚠️

- [ ] T019 [P] [US2] Unit tests for US2 Actions/Services/Rules in `tests/Unit/`
- [ ] T020 [P] [US2] Feature tests for US2 endpoints, validation, and authorization in `tests/Feature/`

### Implementation for User Story 2

- [ ] T021 [P] [US2] Create/update Eloquent model in `app/Features/{Feature}/Models/`
- [ ] T022 [US2] Implement focused Action/Service in `app/Features/{Feature}/Actions/` or `app/Features/{Feature}/Services/`
- [ ] T023 [US2] Implement thin Controller and API Resource / Inertia endpoint in `app/Features/{Feature}/Controllers/` and `app/Features/{Feature}/Resources/`
- [ ] T024 [US2] Integrate with User Story 1 components (if needed)

**Checkpoint**: At this point, User Stories 1 AND 2 should both work independently

---

## Phase 5: User Story 3 - [Title] (Priority: P3)

**Goal**: [Brief description of what this story delivers]

**Independent Test**: [How to verify this story works on its own]

### Tests for User Story 3 (MANDATORY — Constitution Principle V) ⚠️

- [ ] T025 [P] [US3] Unit tests for US3 Actions/Services/Rules in `tests/Unit/`
- [ ] T026 [P] [US3] Feature tests for US3 endpoints, validation, and authorization in `tests/Feature/`

### Implementation for User Story 3

- [ ] T027 [P] [US3] Create/update Eloquent model in `app/Features/{Feature}/Models/`
- [ ] T028 [US3] Implement focused Action/Service in `app/Features/{Feature}/Actions/` or `app/Features/{Feature}/Services/`
- [ ] T029 [US3] Implement thin Controller and API Resource / Inertia endpoint in `app/Features/{Feature}/Controllers/` and `app/Features/{Feature}/Resources/`

**Checkpoint**: All user stories should now be independently functional

---

[Add more user story phases as needed, following the same pattern]

---

## Phase N: Polish & Cross-Cutting Concerns

**Purpose**: Improvements that affect multiple user stories

- [ ] TXXX [P] Format modified PHP files with `vendor/bin/pint --dirty --format agent`
- [ ] TXXX [P] Run static analysis (`composer types:check`) and TypeScript check (`npm run types:check`)
- [ ] TXXX Execute full affected Pest suite (Unit, Feature, Architecture, Browser/Snapshot as applicable) and record actual coverage
- [ ] TXXX Review Mandatory Code Review Checklist (Architecture, Code Quality, PHP, Security, Testing)
- [ ] TXXX Performance & N+1 query review (eager loading, indexes, pagination, cache invalidation)
- [ ] TXXX Security hardening review (authorization boundaries, validation, secret exposure, rate limiting)
- [ ] TXXX Deliver 11-point Phase Completion Report and STOP before the next phase

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies - can start immediately
- **Foundational (Phase 2)**: Depends on Setup completion - BLOCKS all user stories
- **User Stories (Phase 3+)**: All depend on Foundational phase completion
    - User stories can then proceed in parallel (if staffed)
    - Or sequentially in priority order (P1 → P2 → P3)
- **Polish (Final Phase)**: Depends on all desired user stories being complete

### User Story Dependencies

- **User Story 1 (P1)**: Can start after Foundational (Phase 2) - No dependencies on other stories
- **User Story 2 (P2)**: Can start after Foundational (Phase 2) - May integrate with US1 but should be independently testable
- **User Story 3 (P3)**: Can start after Foundational (Phase 2) - May integrate with US1/US2 but should be independently testable

### Within Each User Story

- Within each user story: tests are MANDATORY per Constitution Principle V (never optional)
- Models before Actions/Services; FormRequests before Controllers; Actions/Services before endpoints
- Story complete and quality gates green before moving to next priority

### Parallel Opportunities

- All Setup tasks marked [P] can run in parallel
- All Foundational tasks marked [P] can run in parallel (within Phase 2)
- Once Foundational phase completes, all user stories can start in parallel (if team capacity allows)
- All tests for a user story marked [P] can run in parallel
- Models within a story marked [P] can run in parallel
- Different user stories can be worked on in parallel by different team members

---

## Parallel Example: User Story 1

```bash
# Launch mandatory tests for User Story 1 together:
Task: "Unit tests for Actions/Services/DTOs/Rules in tests/Unit/"
Task: "Feature tests for HTTP/API/Inertia flows in tests/Feature/"
Task: "Architecture test checks in tests/Architecture/"

# Launch independent models and FormRequests for User Story 1 together:
Task: "Create/update Eloquent models in app/Features/{Feature}/Models/"
Task: "Create Form Requests in app/Features/{Feature}/Requests/"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Complete Phase 1: Setup
2. Complete Phase 2: Foundational (CRITICAL - blocks all stories)
3. Complete Phase 3: User Story 1
4. **STOP and VALIDATE**: Test User Story 1 independently
5. Deploy/demo if ready

### Incremental Delivery

1. Complete Setup + Foundational → Foundation ready
2. Add User Story 1 → Test independently → Deploy/Demo (MVP!)
3. Add User Story 2 → Test independently → Deploy/Demo
4. Add User Story 3 → Test independently → Deploy/Demo
5. Each story adds value without breaking previous stories

### Parallel Team Strategy

With multiple developers:

1. Team completes Setup + Foundational together
2. Once Foundational is done:
    - Developer A: User Story 1
    - Developer B: User Story 2
    - Developer C: User Story 3
3. Stories complete and integrate independently

---

## Notes

- [P] tasks = different files, no dependencies
- [Story] label maps task to specific user story for traceability
- Each user story should be independently completable and testable
- Verify tests fail before implementing
- Commit after each task or logical group
- Stop at any checkpoint to validate story independently
- Avoid: vague tasks, same file conflicts, cross-story dependencies that break independence
