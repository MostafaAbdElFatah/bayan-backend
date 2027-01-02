# Feature Specification: Business Feature-Based Architecture Refactoring

**Feature Branch**: `refactor/feature-based-architecture` (`002-feature-based-architecture`)

**Created**: 2026-12-26

**Status**: Clarified / Ready for Implementation

**Language**: English (`en`) — Per Constitution English-Only Repository Policy, write all specification artifacts in English (Arabic reserved for bilingual domain data examples when required).

**Input**: Stakeholder architectural refactoring specification: Reorganize the BAYAN backend application from centralized technical-layer folders into an incremental, domain-oriented Feature-Based Architecture (`Features` covering `Auth`, `Users`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, and `Versioning`, alongside a strictly minimal `Shared` foundation and top-level application `Providers`), creating only directories actually needed while preserving 100% of existing business behavior, external contracts, stored data structures, authorization rules, and automated test verification.

## Clarifications

### Session 2026-12-26

- Q: How should ownership of account security settings (password change, two-factor authentication, passkeys) and shared credential/profile validation rules be divided between `Auth`, `Users`, and `Shared`? → A: Option A — `Auth` owns all credential and authentication-factor workflows (registration, password reset, password update, two-factor authentication, passkeys); `Users` owns the `User` identity record, profile update/deletion lifecycle, and `ProfileValidationRules` (reused unidirectionally via `Auth -> Users`); `PasswordValidationRules` resides in `Shared/Traits` because it is domain-agnostic and consumed by both `Auth` and `Users` (eliminating an `Auth <-> Users` circular dependency without duplicating rules). _(Superseded and refined by the follow-up clarification below.)_
- Q: Where should `PasswordValidationRules` reside to resolve the contradiction between `spec.md` and `research.md`/`tasks.md` and prevent an `Auth <-> Users` circular dependency (since `ProfileDeleteRequest` in `Users` calls `currentPasswordRules()` while `CreateNewUser` in `Auth` calls `ProfileValidationRules` in `Users`)? → A: Option A — Move `PasswordValidationRules` to `Shared/Traits` (`app/Shared/Traits/PasswordValidationRules.php`) while keeping `ProfileValidationRules` inside `Features/Users/Traits/` (`Auth -> Users -> Shared` unidirectional `DAG`).
- Q: What cross-feature dependency rule must govern interactions between distinct Business Features? → A: Option A — Controlled unidirectional Directed Acyclic Graph (`DAG`): a Business Feature may reference a lower-level feature's public domain records, value catalogs, domain operations, and data transfer payloads unidirectionally without cycles, while importing another feature's HTTP boundary or internal presentation/authorization classes (request handlers, input validation requests, access policies, response representations) is strictly prohibited.
- Q: Where should platform language management and granular role/permission governance reside within the Feature-Based domain catalog? → A: Option A — Catalog `Languages` as a dedicated Business Feature (`Features/Languages`, created on disk only when its first concrete file is implemented), house custom role and permission catalog administration under `Features/Auth`, keep user-to-role/permission assignment lifecycle under `Features/Users`, and place cross-cutting `RoleName` and `PermissionName` value catalogs in `Shared/Enums`.
- Q: How should the automated test directory hierarchy align with the Feature-Based organization? → A: Option A — Retain the top-level test suite categories (`Unit`, `Feature`, `Architecture`) and organize tests beneath `Feature` and `Unit` into subdirectories matching active Business Features and `Shared` (creating only populated directories).
- Q: Should this refactoring synchronize project governance (Constitution Principle I) and active Phase 1 MVP planning artifacts (`001-bayan-qa-mvp`) with the new Feature-Based structure? → A: Option A — Yes: codify Feature-Based Architecture (`Features/*` + `Shared/*` + `Providers/*`) in Constitution Principle I (ratified as `v2.0.0`) and synchronize active `001-bayan-qa-mvp` (`plan.md` and `tasks.md`) target file paths for migrated `T007`–`T008` and upcoming tasks (`T009+`).
- Q: How should the newly added `app/Enums/PermissionName.php` (19 active classes instead of 18, marked `[X] T008` in `001-bayan-qa-mvp/tasks.md`) be handled, and where should the `001-bayan-qa-mvp` path-sync threshold start? → A: Option A — Include `app/Enums/PermissionName.php` in the `002` migration scope targeting `app/Shared/Enums/PermissionName.php` (19 classes total, leaving zero files in legacy `app/Enums/`), and synchronize `001-bayan-qa-mvp/tasks.md` paths for migrated completed tasks `T007`–`T008` as well as upcoming tasks `T009+`.

## User Scenarios & Testing _(mandatory)_

### User Story 1 - Locate and Maintain Capabilities Within Cohesive Business Features Without Behavioral Regression (Priority: P1)

Platform maintainers and contributors open a single business feature boundary (such as Authentication or Users) to find all components that fulfill that domain's responsibilities—request entry handlers, input validation rules, business operations, domain records, and access policies—while end users experience zero change in sign-in, registration, multi-factor security, profile management, rate limiting, or response contracts.

**Why this priority**: Concentrating domain responsibilities in one predictable home while guaranteeing zero user-facing or data-level regressions is the primary business value of the refactoring and delivers an immediately verifiable baseline on existing active features.

**Independent Test**: Map and relocate the currently active business domains (Authentication, Users, and genuinely cross-cutting Shared foundations), leaving unimplemented future domains free of empty placeholder folders; execute the full verification suite and user journeys (registration, sign-in, two-factor authentication, passkeys, profile update/deletion, security settings, and rate limiting) to confirm 100% behavioral parity.

**Acceptance Scenarios**:

1. **Given** an active business capability (such as account authentication or user profile management), **When** a contributor inspects that capability's feature boundary, **Then** its owning request handlers, input validation rules, business operations, domain records, and feature-specific policies reside together inside that feature rather than scattered across global technical folders.
2. **Given** a planned business domain in the domain catalog has no implemented components yet (or a feature does not need optional sub-layers such as background jobs or custom exceptions), **When** the repository structure is inspected, **Then** zero empty feature directories or empty sub-directories exist.
3. **Given** end users and external clients interact with existing routes, forms, authentication flows, and rate-limited endpoints after a feature migration, **When** identical valid and invalid requests are submitted, **Then** the platform produces identical status codes, payloads, redirects, authorization outcomes, and stored data effects as before the refactoring.

---

### User Story 2 - Enforce Strict Shared Boundaries and Acyclic Domain Ownership (Priority: P1)

Engineering reviewers and contributors classify every existing and planned component as either owned by one authoritative business feature (`Auth`, `Users`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`) or placed in `Shared` strictly because multiple distinct features genuinely reuse it, preventing `Shared` from becoming a catch-all dumping ground and preventing circular dependencies between features.

**Why this priority**: Without explicit domain ownership criteria and acyclic dependency rules, a feature-organized codebase rapidly degrades into tightly coupled cross-feature tangle or a bloated shared layer.

**Independent Test**: Audit every component in `Shared` and every active `Feature` against the domain ownership catalog and automated boundary checks; verify that every item in `Shared` is genuinely cross-cutting (used by two or more features or global request handling), zero single-feature logic resides in `Shared`, and zero circular dependencies exist between features.

**Acceptance Scenarios**:

1. **Given** a component (such as a validation rule, value catalog, operation, or access policy) serves only a single business domain, **When** component placement is evaluated, **Then** the component resides inside its owning business feature and is prohibited from being placed in `Shared`.
2. **Given** a component provides genuinely cross-cutting platform capability (such as global request-pipeline filters, platform-wide rate-limit tiers, or baseline role identifiers referenced across multiple features), **When** component placement is evaluated, **Then** it resides in `Shared` (or top-level application bootstrap/providers where global registration applies) with clear ownership rationale.
3. **Given** two distinct business features interact (for example, `Questions` referencing `Users` or `Categories`), **When** dependency direction is inspected, **Then** dependencies follow a unidirectional Directed Acyclic Graph (`DAG`) targeting only public domain records, value catalogs, operations, or data payloads—never importing another feature's request handlers, input validation requests, access policies, or response representations, and introducing zero circular references.

---

### User Story 3 - Migrate Incrementally One Feature at a Time with Verified Checkpoints (Priority: P2)

Engineering leads and reviewers execute and approve the refactoring through controlled, sequential stages—analyzing the full codebase, publishing a complete component-to-destination mapping, migrating one feature boundary at a time, and verifying every reference, registration, relationship, policy, and test after each slice rather than performing blind bulk file moves.

**Why this priority**: Incremental, checkpoint-verified migration eliminates big-bang integration failures and ensures the platform remains shippable and auditable at every intermediate step.

**Independent Test**: Execute the migration of a single feature slice from the approved component mapping, verify that all internal references, dependency resolution, route bindings, model associations, and automated tests pass green at that slice's checkpoint before starting the next feature slice.

**Acceptance Scenarios**:

1. **Given** the existing codebase before any structural edits begin, **When** the pre-migration analysis completes, **Then** 100% of existing application components have an explicit target destination and domain ownership rationale documented in a migration mapping.
2. **Given** a single feature slice has been migrated according to the approved mapping, **When** automated verification checks run at the slice checkpoint, **Then** all internal references, container resolutions, access policies, data relationships, and existing tests pass before the next feature slice begins.
3. **Given** any pre-existing failure or structural conflict is discovered during baseline analysis, **When** milestone results are reported, **Then** pre-existing issues are documented separately from migration changes and zero unverified claims of passage are made.

---

### User Story 4 - Extend the Platform with New Features Using Clear Architecture Documentation (Priority: P3)

A contributor adding a new business feature (or building upcoming BAYAN MVP domains such as `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, or `Versioning`) follows concise architecture documentation that explains feature boundaries, naming and placement rules, when `Shared` or top-level providers are warranted, and how to integrate new features without restructuring existing unrelated features.

**Why this priority**: Clear architectural documentation turns the refactored structure into a self-sustaining team standard so future growth stays consistent without architectural drift.

**Independent Test**: Give a contributor the published architecture guide and validate that they can determine the exact home for a new feature's request handlers, validation rules, operations, records, value catalogs, and policies—and verify compliance via automated architecture checks—without modifying unrelated feature folders.

**Acceptance Scenarios**:

1. **Given** a new business capability is introduced to the platform, **When** its components are created following the architecture guide, **Then** all domain-specific components are added inside the new or owning feature folder without restructuring existing unrelated features.
2. **Given** a contributor reviews the project documentation after refactoring completes, **When** they open the architecture guide, **Then** it clearly defines the folder layout, domain ownership boundaries, `Shared` inclusion criteria, thin-entry-handler and focused-operation conventions, and verification rules.

---

### Edge Cases

- **Rules or traits shared across two closely related domains**: When input validation rules are needed during both account registration/security (`Auth`) and profile updates/deletion (`Users`), `ProfileValidationRules` resides inside `Users` (because it depends on `User` email uniqueness and is consumed unidirectionally via `Auth -> Users`), whereas domain-agnostic `PasswordValidationRules` resides in `Shared/Traits` (consumed by both `Auth` and `Users`, preventing an `Auth <-> Users` circular dependency without duplicating rules).
- **Cataloged domains with zero existing classes today**: What happens for cataloged BAYAN domains (`Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`) that have not yet been implemented in source code at the time of refactoring? Their domain boundaries and future target paths are formally defined in the architecture specification and documentation, while **zero empty directories** are created on disk until each domain's first real component is implemented.
- **Stored and external references to relocated domain records**: What happens when configuration files, test factories, database seeders, authentication lookups, or polymorphic history records reference a relocated domain record (such as `User`)? Every reference and type mapping MUST be updated in lockstep so authentication, role/permission lookups, seeding, and stored record resolution continue working identically without altering stored database schemas.
- **Global versus feature-scoped request filters and policies**: How does the system distinguish global pipeline filters (such as appearance/theme handling or shared page-context hydration) from feature-specific guards? Pipeline filters that run across every request globally reside in `Shared` (or the application bootstrap boundary), whereas filters and access policies tied to a specific domain belong inside their owning feature.
- **Additional BAYAN platform domains (`Languages` and `Roles/Permissions`)**: Platform language management (`Language` record, active/default locale governance, and language endpoints/policies) is cataloged as its own dedicated `Languages` Business Feature (instantiated only when its first component is implemented), custom role and permission administration belongs to `Auth`, user role/permission assignments belong to `Users`, and cross-cutting `RoleName` and `PermissionName` catalogs reside in `Shared` (`FR-005`, `FR-013`).

## Requirements _(mandatory)_

### Functional Requirements

- **FR-001**: The application MUST organize domain-specific business components by cohesive **Business Feature** rather than exclusively by centralized technical component type.
- **FR-002**: Each Business Feature MUST own its related request entry handlers, business operations, input validation rules, domain records, domain value catalogs, coordinating services, access policies, response representations, and other domain-specific components, creating **only** the sub-directories that contain active files (zero empty directories).
- **FR-003**: The **Shared Foundation** (`Shared`) MUST contain only genuinely reusable, cross-cutting components consumed across multiple distinct features or global request pipelines.
- **FR-004**: Feature-specific business logic, single-domain validation rules, and single-domain value catalogs MUST NOT be placed in `Shared`.
- **FR-005**: The architecture MUST support introducing new Business Features independently without restructuring or moving unrelated existing Business Features.
- **FR-006**: Request entry handlers MUST remain thin orchestrators that delegate business operations to focused domain operations or coordinating services rather than embedding business workflows or complex data manipulation.
- **FR-007**: Business action components MUST represent meaningful, single-purpose domain operations without introducing speculative wrappers, unnecessary repositories, or artificial interface layers.
- **FR-008**: Input validation components MUST reside inside the Business Feature that owns the validated operation.
- **FR-009**: Feature-specific request filters and access authorization policies MUST reside inside their respective owning Business Features.
- **FR-010**: Application-wide request filters that apply globally across features MUST remain in an appropriate shared foundation or global application bootstrap location.
- **FR-011**: Application-level service registration providers MUST remain in the central top-level providers directory.
- **FR-012**: Feature-specific service registration providers MUST NOT be created unless a feature has a proven registration requirement that cannot be cleanly satisfied through standard auto-discovery or central bootstrap configuration.
- **FR-013**: Value catalogs (enumerations) MUST be classified by domain ownership, placing single-domain catalogs inside their owning Business Feature and placing genuinely cross-feature catalogs (such as global rate-limit tiers or platform-wide baseline role identifiers) in `Shared`.
- **FR-014**: All internal module namespaces, imports, configuration references, factory/seeder bindings, policy/route registrations, and dependency-injection references MUST be updated consistently whenever a component moves.
- **FR-015**: Business Features MUST maintain unidirectional Directed Acyclic Graph (`DAG`) dependency boundaries—permitting one-way references only to lower-level features' public domain records, value catalogs, domain operations, and data payloads while prohibiting circular dependencies and prohibiting cross-feature imports of request handlers, input validation requests, access policies, or response representations.
- **FR-016**: All existing business rules, external endpoint contracts, URL structures, request/response payloads, middleware ordering, authorization behavior, and database schemas MUST remain 100% unchanged during the refactoring.
- **FR-017**: The refactored directory and namespace layout MUST remain fully compatible with the active application runtime, autoloading standards, model/factory/policy resolution, route binding, and installed third-party packages while keeping framework-level roots (migrations, route entry files, configuration, bootstrap) and top-level test suite categories (`Unit`, `Feature`, `Architecture` organized internally into populated feature and `Shared` subdirectories) in their standard locations.
- **FR-018**: Clear architecture documentation MUST be authored in English explaining the feature-based directory structure, domain boundaries, `Shared` placement criteria, naming conventions, and incremental extension rules, paired with updated automated architecture boundary checks, alignment with the ratified Constitution `v2.0.0` Principle I (`app/Features/*` + `app/Shared/*` + `app/Providers/*`), and synchronized target paths across active MVP planning/task artifacts (`001-bayan-qa-mvp`, covering migrated `T007`–`T008` and upcoming `T009+`).

### Role & Authorization Boundaries _(preserved without modification)_

- **Guest**: Retains identical public access, sign-in/registration entry points, and rate-limit protections (`FR-016`); zero public or protected endpoints change visibility.
- **Authenticated User**: Retains identical account management, profile update/deletion, password update, two-factor authentication, passkey management, and session behavior (`FR-016`).
- **Editorial & Administrative Roles (`translator`, `reviewer`, `admin`, `super-admin`)**: Retain identical baseline role definitions and role/permission middleware guard behavior established in the platform baseline (`FR-016`).

### Key Entities

- **Business Feature**: A self-contained domain module representing a distinct area of business capability—cataloged across `Auth` (authentication, registration, password reset, password update, two-factor & passkey security, and custom role/permission administration), `Users` (user identity record, profile update/deletion lifecycle, profile validation rules, and user role/permission assignments), `Languages` (active/default platform locale management), `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, and `Versioning`—containing only the component sub-directories actively needed by that domain.
- **Shared Foundation (`Shared`)**: The controlled cross-cutting module holding genuinely multi-feature building blocks (such as base request handler abstractions, global request-pipeline filters, platform-wide rate-limiter types, cross-cutting `RoleName` / `PermissionName` baseline authorization catalogs, and domain-agnostic validation traits consumed by multiple features such as `PasswordValidationRules`).
- **Application Registration Layer (`Providers` & Standard Framework Roots)**: The top-level bootstrap, service registration, routing, configuration, and database migration roots that wire Business Features and Shared foundations into the application runtime without duplicating framework directories inside every feature.
- **Component Migration Mapping**: The pre-execution inventory matching every existing application class to its authoritative target Business Feature or Shared destination, its dependencies, and its verification checkpoint.
- **Architecture Reference Guide**: The living engineering specification documenting domain boundaries, dependency direction rules (`Feature -> Shared`, acyclic cross-feature rules), and conventions for adding new features cleanly.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: 100% of existing application components are accounted for in an explicit domain ownership mapping and reside in their authoritative Business Feature, `Shared`, or top-level `Providers` destination upon completion (`AC-001`, `AC-002`, `AC-003`).
- **SC-002**: 0 empty directories and 0 single-feature business components exist inside `Shared` (`AC-004`).
- **SC-003**: 0 circular dependencies exist between Business Features, and 100% of automated architecture boundary checks pass (`FR-015`).
- **SC-004**: 100% of existing user journeys, external endpoint contracts, middleware protections, rate-limiting quotas, and authorization checks behave identically before and after refactoring with zero database schema modifications (`AC-005`–`AC-009`, `AC-011`).
- **SC-005**: 100% of the existing automated verification suite (unit, feature, architecture, static type analysis, and code style checks) passes at every incremental feature-migration checkpoint and at final completion, with any pre-existing issues documented separately (`AC-010`).
- **SC-006**: Adding a new Business Feature requires changes in 0 unrelated Business Feature directories (`FR-005`).
- **SC-007**: Using the published architecture documentation (`AC-012`), a contributor can locate all components belonging to an active Business Feature or determine the exact target location for a new component in under 2 minutes.

## Assumptions

- **Stakeholder Target Layout Mandate**: Per explicit stakeholder specification, `app/` will be organized into `app/Features/{FeatureName}/...`, `app/Shared/...`, and `app/Providers/...` under the existing root `App\` PSR-4 namespace (requiring zero custom autoloader hacks while keeping `bootstrap/`, `config/`, `database/`, `routes/`, and `resources/` in their standard locations).
- **Current Repository Baseline vs. Planned BAYAN MVP Domains**: At the current milestone (immediately following `001-bayan-qa-mvp` Phase 1 + `RoleName` `T007` + `PermissionName` `T008`), the codebase contains **19 active classes** spanning `Auth`, `Users`, `Shared` (including both `app/Enums/RoleName.php` and `app/Enums/PermissionName.php` migrating to `app/Shared/Enums/`), and `Providers`, while `Languages`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, and `Versioning` are planned MVP domains not yet implemented in `app/`. Respecting the strict "do not create empty directories" mandate, only directories containing real migrated classes are created on disk during this refactoring, while all nine cataloged business domains (`Auth`, `Users`, `Languages`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`) are formally defined in the ownership catalog and architecture documentation so downstream `001-bayan-qa-mvp` tasks (`T009+`) build directly into `app/Features/*`.
- **Constitution Principle I & Active MVP Spec Synchronization**: Confirmed in Clarifications — Constitution Principle I has been ratified as `v2.0.0` codifying Feature-Based Architecture (`app/Features/*` + `app/Shared/*` + `app/Providers/*`, while preserving anti-bloat, SOLID, thin-handler, and no-speculative-repository principles). This refactoring remains responsible for updating `tests/Architecture/LayerArchitectureTest.php` and synchronizing target paths in `specs/001-bayan-qa-mvp/plan.md` and `specs/001-bayan-qa-mvp/tasks.md` (migrated `T007`–`T008` and upcoming `T009+`).
- **Security Settings Ownership Boundary**: Confirmed in Clarifications — `Features/Auth` owns all credential and authentication-factor workflows (registration, sign-in, password reset, authenticated password update, two-factor authentication, passkeys, `SecurityController`, and its requests), `Features/Users` owns the `User` domain record, `ProfileController`, profile update/deletion requests, and `ProfileValidationRules` (consumed unidirectionally by `Auth -> Users`), and `Shared/Traits` owns domain-agnostic `PasswordValidationRules` (consumed by both `Auth` and `Users` to preserve a strict `Auth -> Users -> Shared` `DAG`).
- **Strictly Non-Behavioral Scope**: Zero database migrations, zero endpoint URI/payload changes, zero new third-party packages, and zero speculative repositories, interfaces, or per-feature service providers are introduced by this refactoring.
