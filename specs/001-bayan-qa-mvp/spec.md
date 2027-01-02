# Feature Specification: BAYAN Phase 1 MVP — Multilingual Questions, Answers & Revision Review Platform

**Feature Branch**: `001-bayan-qa-mvp`

**Created**: 2026-12-26

**Status**: Draft

**Language**: English (`en`) — Per Constitution English-Only Repository Policy, this specification is authored in English; Arabic and English domain examples represent multilingual platform content.

**Input**: User request: Full Phase 1 MVP for BAYAN (`bayan-backend`), adopting the normalized multilingual data model (`LANGUAGES` and per-entity translation records) from `Diagram/Database-ER-Diagram-V2.mmd`, allowing Authenticated Users (in addition to Admins) to submit answers subject to mandatory Admin approval before publication, and (Amendment 2026-12-26) adopting **Spatie Permission** for persisted assignable Roles and granular Permissions instead of a single static role attribute on User.

## Clarifications

### Session 2026-12-26

- Q: Should newly created Questions and edits to own published Questions by Authenticated Users publish immediately or require Admin approval? → A: Option A — Every new Question and every edit to a published Question submitted by an Authenticated User MUST remain `pending` until explicitly approved by an Admin (Admins may publish directly).
- Q: How should Admins resolve a stale `base_version_id` conflict during version approval? → A: Option A — Direct approval of the stale version MUST be blocked; the Admin either rejects it with a mandatory `change_request` comment for resubmission against the latest approved version, or creates and approves a new manually merged version based on the latest approved version while marking the stale version `rejected` with an explanatory comment.
- Q: How should the platform behave when an item lacks an approved translation in the user's selected language? → A: Option B — Public listings and search results MUST include only items with approved translations in the selected language, while direct detail links MUST fall back to the default language's approved translation with a clear notice badge stating the requested translation is unavailable (never exposing pending/rejected drafts).
- Q: What deletion policy preserves revision history and linked scholarly content? → A: Option A — Questions, Answers, and Comments use soft deletion while keeping immutable version history intact; an Authenticated User CANNOT delete a Question that has any Answers (Admin only); user accounts are deactivated or anonymized instead of hard-deleted to preserve attribution lineage.
- Q: What content completeness gate is required to publish an Answer? → A: Option B — Authenticated Users may submit a `pending` Answer without methodology steps, but NO Answer (whether from an Authenticated User or an Admin) MAY be approved or published without `short_answer`, `detailed_answer`, and at least one ordered methodology step (type `1–7`).
- Q: How must user roles and authorization capabilities be modeled? → A: Stakeholder Requirement Addition — Replace the single static `role` field on `User` with persisted, assignable Roles and fine-grained Permissions (fulfilled via stakeholder-mandated **Spatie Permission**), enabling dynamic role/permission enforcement.
- Q: Which baseline roles must be seeded out-of-the-box at Phase 1 MVP launch? → A: Five seeded roles — `super-admin` (supreme protected authority including role/admin governance), `admin` (platform, taxonomy, language, user, and content administration), `reviewer` (scholarly moderation, diff comparison, and approval/rejection of questions, answers, and versions), `translator` (authoring and reviewing multilingual entity translations), and `user` (default contributor role assigned on registration).

## User Scenarios & Testing _(mandatory)_

### User Story 1 - Browse, Search & Read Multilingual Q&A Content (Priority: P1)

Any visitor (Guest, Authenticated User, or Admin) opens the platform, selects an active language (such as Arabic or English with correct reading direction), browses published questions, filters by hierarchical category or thematic tag, searches simultaneously across questions, answers, tags, and categories, and reads full question details together with published dual-tier answers (a concise short answer and a detailed scholarly answer) decomposed into ordered epistemological methodology steps and linked related questions.

**Why this priority**: Public discovery and trustworthy, structured reading of verified answers are the core value proposition of BAYAN and deliver immediate standalone value as the MVP foundation.

**Independent Test**: Seed published questions, answers, methodology steps, categories, tags, and related links in Arabic and English; verify that an unauthenticated Guest can browse, switch language, search across all four content vectors, view short and detailed answers with ordered methodology steps, and navigate to related questions without seeing unpublished or pending drafts.

**Acceptance Scenarios**:

1. **Given** published questions exist with approved Arabic and English translations, **When** a Guest browses the listing or searches in a selected active language, **Then** only items with approved translations for that selected language appear with the corresponding reading direction (right-to-left or left-to-right).
2. **Given** a visitor opens a direct link to a published question that lacks an approved translation in the selected language, **When** the detail page loads, **Then** the platform displays the default language's approved translation alongside a clear notice badge indicating the requested translation is unavailable (never showing pending or rejected drafts).
3. **Given** a published question has matching text in its title/body, its approved answer, an assigned tag, or an assigned category, **When** a visitor searches for that keyword in the selected active language, **Then** the question appears in the ranked results regardless of which of the four vectors matched.
4. **Given** a visitor opens a published question detail page, **When** the page loads, **Then** the visitor sees the question content, assigned categories and tags, related questions, and every approved answer displaying both its short summary and detailed explanation alongside its ordered methodology steps (1–7).
5. **Given** an answer, question translation, or methodology step is still pending review or rejected, **When** a Guest views the platform or runs a search, **Then** the pending or rejected content is completely hidden from public discovery.

---

### User Story 2 - Register, Authenticate & Manage Own Questions and Comments (Priority: P2)

A Guest registers an account or signs in to become an Authenticated User. Once signed in, the user submits new questions (in one or more active languages, held `pending` Admin approval), assigns relevant categories and tags, proposes edits to their own published questions (also held `pending` Admin approval), deletes their own questions, and adds, edits, or deletes their own discussion comments on questions in a specified active language.

**Why this priority**: Community inquiry submission and scholarly discussion turn BAYAN from a static archive into a living knowledge platform while keeping ownership rules strict.

**Independent Test**: Register a new user, sign in, create a question with categories and tags, post a discussion comment on a question, edit and delete own content, and confirm that attempts to modify or delete another user's question or comment are denied.

**Acceptance Scenarios**:

1. **Given** a Guest provides valid registration details, **When** they register and sign in, **Then** they are automatically assigned the default Authenticated User role and its baseline contributor permissions without being able to self-assign an Admin role or elevated permissions.
2. **Given** an Authenticated User submits a question with a valid active language, title, body, category, and tags, **When** the submission passes validation, **Then** the question and its initial translation are saved under that user's ownership in a `pending` status awaiting Admin approval and remain hidden from public discovery and search until approved.
3. **Given** an Authenticated User edits their own published question, **When** the edit is submitted, **Then** a new `pending` version snapshot linked to the current base version is created for Admin review while the live published question remains unchanged until approved.
4. **Given** an Authenticated User creates a comment on a published question with a valid active language, **When** submitted, **Then** the comment appears under that question and can be edited or deleted only by its author or an Admin.
5. **Given** an Authenticated User attempts to edit or delete a question or comment owned by another user, **When** the action is submitted, **Then** the platform rejects the action and leaves the record unchanged.

---

### User Story 3 - Submit Community Answers Subject to Admin Approval (Priority: P2)

An Authenticated User submits a proposed answer (containing short and detailed content plus optional ordered methodology steps from the 7-methodology framework) to a published question. Because community answers require scholarly verification before publication, the submitted answer and its translations are held in a pending review state and never appear publicly until an Admin reviews and approves them. Admins can also author and publish official answers directly or revise them through the same tracked review lifecycle.

**Why this priority**: Enables collaborative scholarly contribution as requested by the stakeholder while preserving BAYAN's academic accuracy and editorial trust.

**Independent Test**: Sign in as an Authenticated User, submit an answer to a published question, verify it is visible only to its author and Admins with a pending status (hidden from Guests and search), then sign in as an Admin, approve the answer, and verify it immediately becomes publicly visible and searchable.

**Acceptance Scenarios**:

1. **Given** an Authenticated User submits an answer to a published question with short and detailed text in an active language, **When** the submission succeeds, **Then** the answer is recorded in a pending state awaiting Admin approval and is NOT shown to public visitors or included in public search results.
2. **Given** an Authenticated User submits an answer with ordered methodology steps, **When** the Admin inspects the submission, **Then** each step's methodology category (Descriptive, Experimental, Analytical, Comparative, Historical, Inductive, or Deductive), step order, name, and description are preserved for review.
3. **Given** an Admin approves a pending user-submitted answer, **When** the approval completes, **Then** the answer and its reviewed translation/steps become publicly visible, the reviewer and approval timestamp are recorded, and the author is notified of the outcome.
4. **Given** an Admin rejects a pending user-submitted answer, **When** the rejection is submitted with a mandatory rejection comment, **Then** the answer remains hidden from the public, its status becomes rejected, and the author can view the feedback comment.
5. **Given** an Admin creates a new official answer directly, **When** the Admin chooses to publish it, **Then** the platform verifies that it contains `short_answer`, `detailed_answer`, and at least one ordered methodology step (`1–7`), and only then saves it with approved status and full reviewer attribution.

---

### User Story 4 - Suggest Non-Destructive Edits & Inspect Revision History (Priority: P3)

An Authenticated User (or Admin) proposes improvements to an existing published question, answer, comment, methodology step, or any entity translation (question, answer, category, tag, or methodology step translation) without overwriting live published content. Each edit suggestion is stored as a pending version snapshot linked to the base version it started from. Users and reviewers can inspect the chronological version history and audit trail of approved revisions.

**Why this priority**: Preserves academic trustworthiness and prevents destructive overwrites while empowering the community to propose corrections, improved translations, and updated citations.

**Independent Test**: Select a published question translation and a published answer translation, submit edit suggestions as an Authenticated User, verify that live public text remains unchanged while pending version snapshots referencing the base version are recorded, and confirm that version history displays revision numbers, statuses, submitters, and timestamps accurately.

**Acceptance Scenarios**:

1. **Given** a published question, answer, methodology step, comment, or translation already exists, **When** an Authenticated User submits a suggested edit, **Then** a new pending version snapshot is created linked to the current base version while the live published record stays completely unchanged.
2. **Given** a user submits a translation for an entity in another active language, **When** the new translation is saved, **Then** it tracks its translator, review status, and links into the version history for moderation before publication.
3. **Given** multiple approved and pending versions exist for an item, **When** an Authenticated User or Admin views its version history, **Then** revisions appear in sequential order with revision number, status (pending, approved, rejected), submitter, reviewer (when reviewed), and timestamps.
4. **Given** a Guest views a published question or answer, **When** they inspect its public revision lineage, **Then** they see only approved revision metadata (revision number, approval date, summary lineage) and never unapproved pending content or private rejection discussions.

---

### User Story 5 - Review, Compare, Approve & Reject Versions (Priority: P3)

An Admin opens the moderation queue, inspects pending answers and suggested edits across all versionable entities and translations, compares the base version side by side against the proposed snapshot at field level, checks for concurrent edit conflicts, and either approves the change (atomically promoting the snapshot to the live record) or rejects / requests revisions with a mandatory typed review comment (`change_request`, `rejection`, or `general` note).

**Why this priority**: The editorial approval workflow is what guarantees 100% scholarly auditability and prevents unverified or conflicting edits from corrupting published encyclopedia entries.

**Independent Test**: Create two competing pending edit proposals based on the same version; as Admin, compare the first proposal against the live version and approve it (verifying atomic promotion and audit metadata); then attempt to approve the stale second proposal and verify the system detects the base-version conflict instead of silently overwriting the first approval. Reject a proposal without a comment and verify the action is blocked; reject with a comment and verify the feedback is stored and delivered.

**Acceptance Scenarios**:

1. **Given** pending versions exist across questions, answers, methodology steps, comments, or translations, **When** an Admin views the moderation queue, **Then** pending items can be filtered by entity type, language, and status and opened for detailed inspection.
2. **Given** an Admin opens a pending version for review, **When** comparing versions, **Then** the system clearly highlights field-by-field differences between the referenced base version and the proposed snapshot.
3. **Given** the referenced base version still matches the target record's latest approved version, **When** an Admin approves the pending version, **Then** the live record updates atomically, the version is marked approved with reviewer identity and timestamp, and no partial state is written if any validation or update fails.
4. **Given** another version has already been approved since the pending version's base version was created, **When** an Admin attempts to approve the stale pending version, **Then** the system blocks direct approval, flags a conflict, and requires the Admin either to reject it with a mandatory `change_request` comment for resubmission against the latest approved version or to create and approve a new manually merged version based on the latest approved version while marking the stale version `rejected` with an explanatory comment.
5. **Given** an Admin attempts to reject a pending version or request changes, **When** no review comment is provided, **Then** the platform blocks the action until a typed comment (`rejection` or `change_request`) is entered.
6. **Given** an Admin approves or rejects a version or pending answer, **When** the decision completes, **Then** the submitting user is notified of the decision and can read any review comments.

---

### User Story 6 - Manage Languages, Categories, Tags, Related Links, Users & Roles/Permissions (Priority: P3)

An Admin manages the active platform languages (code, name, reading direction, active flag, and default language), hierarchical categories (parent-child structure, question or answer type, unique slug, and per-language translations), multilingual tags (unique slug and per-language translations), semantic related-question links, persisted roles and granular permissions, and user account status/role/permission assignments. Admins can also moderate or remove any question, answer, or comment.

**Why this priority**: Taxonomy, language management, and granular role-and-permission governance keep the encyclopedia structured, multilingual-ready for future languages beyond Arabic and English, extensible to specialized editorial roles (such as translator or reviewer), and securely moderated.

**Independent Test**: As an Admin, add a new active language, create a parent and child category with translations, create tags with translations, link two related questions, create or update a role's granular permissions, and assign roles/permissions or active status on a user; verify that an Authenticated User lacking the required permission or a Guest receives an unauthorized denial when attempting any administrative action, and verify that the last active Admin cannot strip their own administrative role.

**Acceptance Scenarios**:

1. **Given** an Admin creates or updates a language record, **When** marking a language as default, **Then** the platform guarantees exactly one default active language at any time and applies its reading direction (`ltr` or `rtl`).
2. **Given** an Admin creates a category with an optional parent category, unique slug, and category type (question or answer), **When** saved, **Then** the category can be assigned to the corresponding entity type without allowing duplicate slugs or self-referential circular parent chains.
3. **Given** an Admin creates a tag with a unique slug and translations, **When** assigned to questions, **Then** questions become discoverable under that tag across all translated languages.
4. **Given** an Admin links two questions as related, **When** a visitor views either question, **Then** the related question link is visible and self-links or duplicate links are prevented.
5. **Given** an Admin assigns or revokes roles or granular permissions on a user account (or defines a custom editorial role with specific permissions), **When** saved, **Then** the user's effective server-side capabilities immediately reflect the updated role and permission set without requiring code changes.
6. **Given** an Authenticated User lacking the required permission or a Guest attempts to manage languages, categories, tags, related links, users, or roles/permissions, **When** the request is evaluated, **Then** access is denied server-side.

---

### Edge Cases

- What happens when a question has an approved Arabic translation but no approved English translation yet? Public English listings and English search results omit that question; opening its direct detail link falls back to the default language's approved translation with a clear notice badge indicating the requested English translation is unavailable (without exposing pending drafts).
- What happens when an Admin tries to deactivate or delete the current default language? The system MUST block deactivation/deletion until another active language is designated as default.
- What happens when a category hierarchy attempt creates a cycle (e.g., assigning a category as its own parent or descendant's parent)? The system MUST reject the change and preserve the existing valid tree.
- What happens when a user submits an answer or edit suggestion with missing required fields, duplicate methodology step orders within the same answer, or an invalid methodology type (outside 1–7)? The system MUST reject the submission with clear field-level validation feedback.
- What happens when an Admin attempts to approve or publish an Answer (from either a User or an Admin) that is missing `short_answer`, `detailed_answer`, or at least one ordered methodology step (`1–7`)? The platform blocks publication and reports the missing required publication components.
- What happens when an Authenticated User tries to submit a duplicate pending translation for the same entity and language? Either update the user's own pending draft or create a sequential pending version snapshot linked to the base version—never creating conflicting duplicate active published translations for the same entity-language pair.
- What happens when two Admins simultaneously attempt to approve different pending versions of the same record? Only the first approval succeeds; the second is blocked by a base-version conflict and MUST be rejected with a `change_request` comment or manually merged into a new version based on the newly approved version (never silently overwriting it).
- What happens when an entity has been soft-deleted while a pending edit proposal still references it? The reviewer sees the deleted target status and approval is blocked cleanly without creating orphaned records or destroying historical revision lineage.
- What happens when an Authenticated User tries to delete their own Question that already has Answers? The system rejects the deletion and informs the user that Questions with Answers can only be removed by an Admin.
- What happens when a user links a question to itself or links the same pair twice in related questions? The system MUST reject self-links and prevent duplicate associations.
- What happens when a contributor attempts to inject elevated role assignments, permission lists, ownership identifiers, or pre-approved statuses during registration, content creation, or edit submission? The system MUST ignore or reject client-supplied privileged attributes and enforce server-determined ownership, default role assignment, and initial status.
- What happens when an attempt is made to revoke the `super-admin` role or deactivate the last remaining active `super-admin` account (or when a non-`super-admin` attempts to modify a `super-admin` account)? The system MUST block the action to prevent administrative lockout and privilege escalation.
- What happens when a search query is empty, contains only whitespace/punctuation, or matches no records? The system returns a clear empty-result state (or default paginated browsing when empty) without error.

## Requirements _(mandatory)_

### Functional Requirements

- **FR-001**: System MUST support configurable active languages with unique language code, display name, reading direction (`ltr` or `rtl`), active flag, and exactly one active default language.
- **FR-002**: System MUST store translatable content for questions, answers, categories, tags, and methodology steps in normalized per-entity translation records linked to a language, tracking translation status, translator, reviewer, and review timestamp.
- **FR-003**: System MUST allow Guests, Authenticated Users, and Admins to browse published questions and search simultaneously across four vectors: questions (title/body translations), answers (short/detailed translations), tags (translated names), and categories (translated names/descriptions). Public listings and search MUST filter strictly to approved translations in the selected active language, while direct detail links fall back to the default language's approved translation with an explicit unavailable-translation notice badge when needed.
- **FR-004**: System MUST display answers in dual progressive tiers—a concise short answer and a detailed scholarly explanation—alongside ordered epistemological methodology steps, where each step specifies a methodology type from 1 to 7 (Descriptive, Experimental, Analytical, Comparative, Historical, Inductive, Deductive), a positive step order, and localized name and description translations.
- **FR-005**: System MUST support self-referential hierarchical categories with unique slug, category type (`Question` or `Answer`), and polymorphic category assignments enforcing type consistency and rejecting parent-child cycles.
- **FR-006**: System MUST support multilingual tags with unique slugs attached to questions, and bidirectional related-question links preventing self-links and duplicate pairings.
- **FR-007**: System MUST allow Guests to register and sign in as Authenticated Users, and MUST validate all inputs strictly (required fields, lengths, uniqueness, valid active language, valid methodology codes) while returning clear, consistent validation feedback.
- **FR-008**: System MUST allow Authenticated Users to submit new questions, propose edits to their own questions, and manage their own comments (with each comment specifying its language), holding every user-submitted new question and every edit to a published question in a `pending` review state hidden from public discovery until explicitly approved by an Admin. Admins may create and publish questions directly.
- **FR-009**: System MUST allow Authenticated Users to submit answers (with short/detailed content and optional ordered methodology steps) to published questions, placing every user-submitted answer in a pending review state that remains hidden from public discovery until explicitly approved by an Admin.
- **FR-010**: System MUST allow Admins to author and directly publish official answers as well as review, approve, or reject user-submitted answers, recording reviewer identity and timestamp on every decision. The system MUST block approval or publication of ANY answer (whether authored by an Authenticated User or an Admin) unless it includes both `short_answer` and `detailed_answer` plus at least one ordered methodology step (type `1–7`).
- **FR-011**: System MUST support non-destructive edit proposals across questions, answers, comments, methodology steps, and all five translation types by creating immutable pending version snapshots linked to a sequential version number, base version reference, submitter, and status (`pending`, `approved`, `rejected`).
- **FR-012**: System MUST provide Admins with a field-by-field comparison between a pending version's base version and proposed snapshot before deciding.
- **FR-013**: System MUST execute version approvals atomically so that promoting a snapshot to the live record, verifying base-version freshness (blocking direct approval of stale proposals and requiring either a `change_request` rejection or a new manually merged version based on the latest approved version), setting reviewer attribution, and recording the decision either all succeed together or all roll back cleanly.
- **FR-014**: System MUST require a typed review comment (`rejection` or `change_request`) whenever an Admin rejects a pending version or answer, and support `general` review comments linked to any version.
- **FR-015**: System MUST expose approved revision history (version number, status, timestamps, and approved lineage) to readers, while restricting pending/rejected version details and private review comments strictly to the submitter and Admins.
- **FR-016**: System MUST allow authorized Admins to manage languages, categories, tags, related-question links, roles and granular permissions, user account status and role/permission assignments, and moderate (edit/delete) any question, answer, or comment.
- **FR-017**: System MUST notify Admins (or reviewers holding moderation permissions) when a new question, new answer, or edit proposal enters the pending review queue, and notify submitting users when their question, answer, or version proposal is approved or rejected (including any review comment).
- **FR-018**: System MUST enforce all role, granular permission, and ownership rules strictly server-side, never trusting client-supplied ownership identifiers, role names, permission lists, approval statuses, or reviewer fields, and never exposing credentials, tokens, or internal error details.
- **FR-019**: System MUST enforce the seven editorial standards conceptually across content workflows—source citations in detailed answers, contextual framing, clear distinction between facts and interpretations, fair representation, clear perspective separation, respectful tone via moderation, and transparent living corrections via immutable version history.
- **FR-020**: System MUST use soft deletion for Questions, Answers, and Comments so immutable `Versions` and `Version Comments` history remain intact; Authenticated Users MUST NOT be allowed to delete a Question that has any associated Answers (only Admins may soft-delete such Questions); user accounts with historical records MUST be deactivated or anonymized rather than hard-deleted.
- **FR-021**: System MUST model authorization using persisted, assignable Roles and fine-grained named Permissions rather than a single static role attribute on User—seeding five baseline roles at launch (`super-admin`, `admin`, `reviewer`, `translator`, and `user`) mapped to explicit domain permissions (covering question/answer submission, direct publishing, scholarly review/version moderation, translation authoring/review, language/taxonomy management, user management, and role/permission governance), automatically assigning the default `user` role on registration, supporting multi-role and direct-permission assignments, and preventing deactivation or removal of `super-admin` authority from the last active `super-admin`.

### Role & Authorization Boundaries _(include if feature accesses protected data or actions)_

- **Guest**:
    - Allowed: Browse published questions; search across questions, answers, tags, and categories; switch active language; view published question details, approved dual-tier answers, ordered methodology steps, related questions, published comments, and approved revision lineage; register and sign in.
    - Denied: Create/edit/delete questions, answers, or comments; submit edit proposals; view pending or rejected answers/versions/review comments; perform any administrative or moderation action.
- **Authenticated User**:
    - Allowed: Everything allowed to Guests; create new questions and propose edits to their own questions (both held `pending` Admin approval before public display); delete their own questions (only when the question has zero answers) and their own comments; create/edit/delete their own comments (own records only); submit new answers and methodology steps held pending Admin approval; propose non-destructive edits and translations for existing questions, answers, comments, methodology steps, and translations; view their own pending/rejected submissions, associated review comments, and full version history of items they own or proposed.
    - Denied: Publish their own questions or answers directly without Admin approval; delete their own question once it has any answers; edit or delete another user's questions, answers, or comments; approve or reject versions or answers; manage languages, categories, tags, related-question links, users, or roles/permissions (unless explicitly granted the corresponding granular permission).
- **Translator (`translator` role)**:
    - Allowed: Everything allowed to Authenticated Users (`user`), plus author, propose, and review/approve/reject entity translations (`Question Translation`, `Answer Translation`, `Category Translation`, `Tag Translation`, `Response Methodology Step Translation`) within translation moderation queues.
    - Denied: Approve core non-translation Question/Answer structure without reviewer permission; manage languages, categories, tags, related links, users, or roles/permissions.
- **Scholarly Reviewer (`reviewer` role)**:
    - Allowed: Everything allowed to Authenticated Users (`user`), plus access the moderation queue, compare base and proposed versions, add review comments, and approve or reject pending questions, answers, methodology steps, translations, and versions (enforcing the Q5 answer completeness gate and mandatory rejection comments).
    - Denied: Manage languages, categories, tags, users, or roles/permissions (unless also granted those administrative permissions).
- **Admin (`admin` role)**:
    - Allowed: Full editorial and operational management—browse and search including pending/rejected records; author and publish official questions and answers directly; perform all `reviewer` and `translator` moderation actions; manage languages, categories, tags, related-question links, and non-`super-admin` user accounts; moderate any question, answer, or comment.
    - Denied: Modify or deactivate `super-admin` accounts, assign/revoke the `super-admin` role, silently bypass audit history on reviewed records, or delete the sole default active language without selecting a replacement.
- **Super Admin (`super-admin` role)**:
    - Allowed: All `Admin` capabilities plus full governance over roles, permission mappings, and `admin` / `super-admin` role assignments.
    - Denied: Deactivating or revoking `super-admin` from the last remaining active `super-admin` account, or silently bypassing immutable version audit trails on reviewed content.

### Key Entities _(include if feature involves data)_

Aligned with the normalized 18-entity model in `Diagram/Database-ER-Diagram-V2.mmd`, extended with normalized Role & Permission entities replacing the static scalar `role` attribute on `User`:

- **User**: Platform account with name, unique email, protected credentials, and active/anonymized status; assigned one or more **Roles** and optional direct **Permissions**; owns questions, answers, comments, submitted versions, reviewed versions, and review comments.
- **Role**: Persisted named authorization role—seeded at launch with five baseline roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`)—grouping a set of **Permissions** and assignable to **Users**.
- **Permission**: Persisted fine-grained capability governing protected actions across questions, answers, comments, version moderation, languages, categories, tags, related links, and user/role administration; assignable to **Roles** and/or directly to **Users**.
- **Language**: Configurable active locale with unique code (e.g., `ar`, `en`), display name, active flag, single default flag, and reading direction (`ltr` / `rtl`).
- **Question**: Core inquiry record authored by a user; connects to localized translations, answers, comments, polymorphic category assignments, tags, related questions, and version history.
- **Question Translation**: Per-language title, body, translation status, translator, reviewer, and review timestamp for a Question; independently versionable.
- **Answer**: Dual-tier response linked to a Question and author (either Authenticated User submitting for approval or Admin publishing directly); connects to localized translations, ordered methodology steps, polymorphic category assignments, and version history.
- **Answer Translation**: Per-language short answer, detailed answer, translation status, translator, reviewer, and review timestamp for an Answer; independently versionable.
- **Response Methodology Step**: Ordered reasoning step (`step_order`) belonging to an Answer with `methodology_type` (1–7: Descriptive, Experimental, Analytical, Comparative, Historical, Inductive, Deductive); versionable.
- **Response Methodology Step Translation**: Per-language name, description, translation status, translator, reviewer, and review timestamp for a Response Methodology Step; independently versionable.
- **Comment**: Scholarly discussion comment on a Question written by a user in a specific language code; versionable.
- **Category**: Self-referential hierarchical taxonomy node with optional parent, type (Question or Answer), and unique slug.
- **Category Translation**: Per-language name, description, translation status, translator, reviewer, and review timestamp for a Category; independently versionable.
- **Tag**: Cross-cutting thematic label with unique slug linked to questions via **Question Tag** associations.
- **Tag Translation**: Per-language name, translation status, translator, reviewer, and review timestamp for a Tag; independently versionable.
- **Category Assignment**: Polymorphic association linking a Category to a Question or Answer (respecting category type).
- **Question Tag**: Association pairing a Question with a Tag without duplicate pairs.
- **Related Question**: Bidirectional self-association linking a source Question to a related Question without self-links or duplicate pairs.
- **Version**: Immutable polymorphic revision record capturing target entity identity/type, sequential version number, optional base version reference, structured content snapshot, workflow status (`pending`, `approved`, `rejected`), submitter, reviewer, and timestamps.
- **Version Comment**: Editorial feedback attached to a Version with author, body text, and comment type (`general`, `change_request`, `rejection`).

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Visitors can locate relevant published content across questions, answers, tags, and categories with 95% of search queries returning results in under 200 milliseconds under expected MVP load.
- **SC-002**: 100% of publicly visible answers—whether authored by an Admin or contributed by an Authenticated User—have an explicit approved status with recorded reviewer identity, approval timestamp, `short_answer`, `detailed_answer`, and at least one ordered methodology step (`1–7`).
- **SC-003**: 0% of pending or rejected user-submitted questions, edits to published questions, user-submitted answers, unapproved translations, or proposed edit snapshots appear in public browsing or public search results before Admin approval.
- **SC-004**: 100% of live updates originating from suggested edits are traceable to an approved version snapshot linked to a base version and reviewer, with zero silent overwrites during concurrent approval attempts.
- **SC-005**: 100% of rejected version proposals and rejected user-submitted answers contain a non-empty typed review comment explaining the decision.
- **SC-006**: 100% of published records can support multiple active languages simultaneously (Arabic RTL and English LTR at launch) with zero structural changes required to introduce additional future languages.
- **SC-007**: A first-time Guest can search for a question, open it, switch language, and read both the short answer and detailed methodology steps in under 30 seconds.
- **SC-008**: An Admin can review a pending submission, compare current versus proposed content, and record an approval or commented rejection in under 2 minutes.
- **SC-009**: 100% of unauthorized requests (Guests writing content, users editing others' records, users self-approving questions or answers, or accounts lacking the required role/granular permission accessing moderation, direct publishing, taxonomy, or role-management controls) are blocked server-side.

## Assumptions

- **Initial Languages**: Arabic (`ar`, right-to-left) and English (`en`, left-to-right) are seeded as the initial active languages, with Arabic designated as the default language unless changed by an Admin.
- **Phase 1 Pillar Scope**: Phase 1 MVP delivers the Questions, Doubts & Responses pillar (with normalized multilingual translation tables, 7-methodology steps, taxonomy, related links, discussion comments, and polymorphic revision review). The broader encyclopedia pillars (Islam Core, Religions & Beliefs, Comparative Religion, Library & References, and Glossary) are out of scope for Phase 1 and deferred to later phases.
- **Single-Table Normalized Translation Pattern**: Per stakeholder decision and Constitution Principle III, all localized entity fields use dedicated translation tables linked to `LANGUAGES` rather than embedded multilingual maps inside core entity tables. Only the immutable revision `snapshot` on `VERSIONS` stores a structured snapshot payload.
- **Community Answers Moderation Rule**: Per stakeholder decision, Authenticated Users may submit full answers (including short/detailed content and optional methodology steps), **strictly held pending Admin approval** before becoming visible to the public. Direct immediate publishing is restricted to Admins.
- **Methodology Steps Publication Gate**: Authenticated Users may submit `pending` answers with zero or more methodology steps, but publication/approval of ANY answer (from either an Authenticated User or an Admin) strictly requires `short_answer`, `detailed_answer`, and at least one ordered methodology step (`1–7`). Admins can add missing steps or request revisions via typed review comments before approving.
- **Authentication Baseline**: Standard email/password registration, sign-in, session management, and optional multi-factor security already present in the application baseline will be reused for account authentication.
- **Stakeholder-Mandated Authorization Capability (Spatie Permission)**: Per explicit stakeholder directive (2026-12-26), persisted assignable Roles and fine-grained Permissions will be fulfilled using **Spatie Permission**, replacing the single scalar `users.role` field from `Database-ER-Diagram-V2.mmd` with normalized role and permission assignment records so future editorial roles (e.g., `translator`, `reviewer`) require zero schema rewrites. Package compatibility verification and explicit installation approval remain governed by Constitution Principles II and VII during planning/implementation.
- **Notifications Channel**: Pending-review alerts to Admins and decision alerts to submitters are delivered through in-app and/or email notifications without blocking core editorial approval actions.
- **Deleted Content Handling**: Questions, Answers, and Comments are soft-deleted to preserve immutable historical revision lineage, and accounts with authored/reviewed records are deactivated or anonymized rather than hard-deleted. If a target entity is soft-deleted while proposals remain pending, reviewers see the deleted status and stale approvals are safely blocked.
- **AI Capabilities Out of Scope**: AI-assisted research answers and automated citation generation are explicitly out of scope for Phase 1 MVP.
