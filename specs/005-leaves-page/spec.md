# Feature Specification: Personnel Leaves Page (sick / casual / annual)

**Feature Branch**: `005-leaves-page`

**Created**: 2026-12-09

**Status**: Implemented

**Input**: User description: "Let's implement Ruby's \"Leaves\" page in spec #5, it provides the functionality to manage personnel leaves by HR managers, and request leaves by all personnel, it supports multiple types of leaves like annual, sick, emeergency, etc.."

**Context**: The `r_leaves` table already exists (Ruby module) with the member it concerns, a type of
`sick` / `casual` / `annual`, a nullable decision status, and a start/end date range — but no page,
route, controller or view has ever been built for it. The navbar already links a Leaves entry under
the Personnel menu (currently a dead link), the member-removal retention check already counts
leaves, the member profile modal already renders an approved-leaves timeline (latest entries with
a current/on-leave marker) fed by this table, and a view-leaves privilege is pre-granted to every
role down to employee. This feature deduces the workflow — members request, HR decides — and
delivers the page.

## Clarifications

### Session 2026-12-09

- Q: Should the leaves page support only the three leave types already in the data contract — sick, casual and annual — or should a distinct "emergency" type be added? → A: Keep the schema's three types (sick, casual, annual) — "casual" covers the description's "emergency"; no schema change.
- Q: Who should be able to see the full organization-wide leave list — everyone with page access, or only managers and HR while regular employees see just their own leaves? → A: Scoped visibility: manage-permission holders (HR authority) see the organization-wide list; department managers see their departments' members' records; everyone else sees only their own records. The same rule applies to the notices and attendance pages, and this feature delivers it on all three pages.
- Q: Should members be able to withdraw their own pending leave requests before HR decides, or must every change go through HR? → A: Members may withdraw their own pending requests (single action, removed immediately); decided records remain manageable by HR only.
- Q: Which roles should hold the manage-leaves permission — the permission that unlocks approving, rejecting, recording, editing and deleting, and with it the organization-wide visibility tier? → A: General manager, HR manager and HR assistant — the same distribution as the manage-notices permission.
- Q: Should contactless user accounts be handled at the page level, or prevented from existing at all? → A: Prevented structurally — user account creation must require an existing, unlinked personnel contact (account-contract hardening) with a one-to-one, uniquely constrained contact↔account link; page-level handling remains only as defense-in-depth.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Review the Leaves Record (Priority: P1)

Any user with access to the module opens Personnel → Leaves and sees the leave records within their
visibility scope as one dated list: who it concerns (member), its type (sick, casual or annual), its
decision status (pending, approved or rejected) and its start/end dates. The scope follows one rule
for everyone: each viewer sees at least their own records; a member who manages one or more
departments additionally sees the records of those departments' members; and the module's HR
authority — the holders of the page's manage permission — sees the organization-wide list. Within
their scope, users narrow the list with filters — by the member it concerns, by type, by status and
by start-date range — and clear them to see their full scope again. Pending records stand out at a
glance, because they are the queue awaiting a decision. Records that concern deactivated members
remain visible to every viewer whose scope includes them, because the list is the organization's
leave history, not a view of current staff.

**Why this priority**: the record list is the core value even before anything can be requested or
decided from the page itself; making existing data reviewable is the unblocker for trust in the
feature.

**Independent Test**: Can be fully tested by opening the leaves page with existing records present,
verifying each column renders, applying each filter alone and combined, confirming records of
deactivated members still appear within scope, and verifying that a regular employee, a department
manager and a manage-permission holder each see exactly their own, department or
organization-wide set of records.

**Acceptance Scenarios**:

1. **Given** one or more leaves exist, **When** the user opens Personnel → Leaves, **Then** the
   list shows one row per record — member, type, status, start date, end date — ordered by start
   date, newest first.
2. **Given** the list holds multiple types, statuses and members, **When** the user applies the
   member, type, status and/or date-range filters (alone or combined), **Then** only matching
   records remain, and combined filters narrow together.
3. **Given** a leave concerns a deactivated member, **When** a viewer whose scope includes the
   member opens the list, **Then** the record is still visible with the member's name.
4. **Given** no leaves exist yet, **When** the user opens the page, **Then** a clear empty state is
   shown instead of a blank table.
5. **Given** pending records exist, **When** the user views the list, **Then** pending records are
   visually distinguishable from decided ones without applying any filter.
6. **Given** the same records are viewed by a regular employee, a member who manages departments,
   and a manage-permission holder, **When** each opens the list, **Then** the employee sees only
   their own records, the department manager additionally sees their departments' members'
   records, and the manage-permission holder sees the organization-wide list.

---

### User Story 2 - Request a Leave (Priority: P2)

Any signed-in member linked to a personnel profile requests a leave for themselves from the page:
they pick the type (sick, casual or annual), the start date and the end date, and submit. The
system records the member automatically — the signed-in member's own profile — because a request
is always self-service, never on someone else's behalf. The request is stored as pending and
appears in the list immediately. The system refuses requests whose dates are inconsistent (end
before start) or that overlap another pending or approved leave of the same member, explaining the
conflict in the active language. Requesting is open to every user with page access; no management
privilege is needed. A member can also withdraw a request of their own while it is still pending —
a single action that removes it — so an honest mistake needs no HR round-trip. Once a decision is
made (approved or rejected), the record belongs to the formal history and only HR can change or
remove it.

**Why this priority**: self-service requesting removes the manual channel (verbal, paper, chat)
that feeds the table today; it is the first new data this page contributes.

**Independent Test**: Can be fully tested by submitting a valid request, a same-day request, an
inverted date range and an overlapping request, verifying only the valid ones are stored as
pending.

**Acceptance Scenarios**:

1. **Given** a signed-in member with a linked profile, **When** they submit a request with a type,
   a start date and an end date, **Then** it is stored as pending and appears in the list
   immediately.
2. **Given** the member already holds a pending or approved leave overlapping the requested dates,
   **When** they submit the request, **Then** it is refused with a field-level error naming the
   conflict and nothing is stored.
3. **Given** the member's only overlapping leave was rejected, **When** they submit a new request
   for the same dates, **Then** the request is accepted — a rejection never blocks a new request.
4. **Given** a submitted request has an end date before its start date, **When** the form is
   validated, **Then** a field-level error renders in the active language and nothing is stored.
5. **Given** account provisioning refuses to create a sign-in identity without an existing,
   unlinked personnel profile (FR-020), **When** members sign in, **Then** every viewer of the
   page carries a linked profile — a contactless identity cannot exist; the request boundary
   still refuses gracefully with a localized error as defense-in-depth against legacy data.
6. **Given** a member holds a pending request of their own, **When** they withdraw it, **Then** it
   is removed from the list immediately with a single action — no confirmation round-trip.
7. **Given** a decided record of their own (approved or rejected), **When** the member views the
   list, **Then** no withdraw control renders — decided records are manageable by HR only.

---

### User Story 3 - Decide, Record and Correct Leaves (Priority: P3)

An HR user authorized to manage leaves (a dedicated permission) resolves the queue and keeps the
records accurate. They approve or reject a pending request with a single action, and the decision
is reflected immediately; a decision remains revisable — a rejected record can be approved later
and vice versa — until the record is deleted. They record a leave directly on behalf of an active
member (for example one agreed verbally), which is stored as approved because HR is the granting
authority. They correct a record's member, type or dates — the record's status and original
creation remain unchanged — and they delete a wrongly created record after an explicit
confirmation. Users without the permission see none of these controls.

**Why this priority**: deciding and recording is what turns the request queue into a working HR
tool; without it, pending requests could never become approved leaves.

**Independent Test**: Can be fully tested by approving one pending request, rejecting another,
recording a leave for a member, editing the recorded leave and deleting a spare record with
confirmation.

**Acceptance Scenarios**:

1. **Given** a pending request, **When** the authorized user approves or rejects it, **Then** the
   status changes immediately and the list reflects the new state.
2. **Given** the user holds the manage-leaves permission, **When** they record a leave for an
   active member with a type and valid, non-overlapping dates, **Then** the record is stored
   directly as approved and appears in the list immediately.
3. **Given** a record exists, **When** the user edits its member, type or dates, **Then** the
   change is saved while the record's status and original creation date remain unchanged, and the
   new values pass the same validation as a fresh record.
4. **Given** a record was created in error, **When** the user chooses to delete it and confirms,
   **Then** the record is permanently removed from the list.
5. **Given** the user submits an incomplete or invalid management form (missing member, type or
   dates; inverted range; overlapping the target member's pending or approved leaves), **When**
   the form is validated, **Then** field-level errors render in the active language and nothing is
   stored.
6. **Given** the user does not hold the manage-leaves permission, **When** they view the page,
   **Then** no approving, rejecting, recording, editing or deleting controls render.

---

### User Story 4 - Leaves Anchor the Member's Permanent Record (Priority: P4)

A member who has any leave record — pending, approved or rejected — cannot be permanently removed
from the organization, because their leave history must be retained; the removal flow offers
deactivation instead, exactly like attendance history and notices. This guarantee already exists
in the removal logic; this feature makes it reachable in practice by allowing leaves to be
recorded at all. The member profile's existing leave timeline (latest approved leaves with the
current/on-leave marker) keeps reflecting exactly what this page records.

**Why this priority**: the guarantee protects the integrity of the member's history; it matters
once the first leave is recorded, not before.

**Independent Test**: Can be fully tested by recording a leave for a member, then attempting
permanent removal of that member and confirming it is refused while deactivation remains
available and the leave stays visible.

**Acceptance Scenarios**:

1. **Given** a member has at least one leave (any status), **When** an attempt is made to
   permanently remove the member, **Then** removal is refused with the established feedback and
   deactivation is offered instead.
2. **Given** a member was deactivated after leaves were recorded, **When** any viewer whose scope
   includes the member opens the leaves page, **Then** all of that member's records remain
   visible.
3. **Given** a member is currently on an approved leave that covers today, **When** their profile
   is opened, **Then** the timeline shows the current leave with the on-leave marker, agreeing
   with the leaves page.

---

### User Story 5 - One Visibility Rule Across the Personnel Pages (Priority: P5)

The leaves page's visibility rule is not a leaves-only policy: within this feature, the notices and
attendance pages adopt the same three tiers. Everyone sees at least their own records — for
notices, the records they issued or that concern them; for attendance, their own attendance
records. A member who manages one or more departments additionally sees those departments'
members' records, and the holders of each page's manage permission see the organization-wide list.
Nothing else on those pages changes: their columns, filters and management actions behave exactly
as accepted in specs 002 and 004.

**Why this priority**: the alignment is mandated by the visibility decision and rides on the model
the leaves page establishes; it lands last so the shared mechanism is proven once.

**Independent Test**: Can be fully tested by opening the notices and attendance pages as a regular
employee, a department manager and a manage-permission holder, verifying each sees exactly the
records within their tier on both pages with all other behavior unchanged.

**Acceptance Scenarios**:

1. **Given** a regular employee, **When** they open the notices page, **Then** they see only the
   records they issued or that concern them, and on the attendance page only their own attendance
   records.
2. **Given** a member who manages at least one department, **When** they open the notices or
   attendance page, **Then** they additionally see the records of their departments' members.
3. **Given** the holder of the corresponding page's manage permission, **When** they open the
   notices or attendance page, **Then** they see the organization-wide list.
4. **Given** any of the three tiers, **When** the notices and attendance pages render, **Then**
   every other behavior of those pages matches the accepted specs 002 and 004 — columns, filters,
   management actions, language and mirroring.

---

### Edge Cases

- Can a signed-in user lack a linked personnel profile? Not by the account contract —
  provisioning requires an existing, unlinked contact and the contact↔account link is uniquely
  constrained (FR-020). As defense-in-depth against legacy data, the request boundary still
  refuses with a localized error and the navbar falls back to the username instead of failing.
- What about a same-day leave (start date equals end date)? It is valid — a one-day leave.
- What about retroactive requests (dates in the past)? They are allowed — sick leave is commonly
  filed after recovery; no future-only restriction applies.
- Which records block an overlapping request or record? Only the member's pending and approved
  leaves; rejected leaves never create conflicts.
- What happens when editing a record whose member was deactivated? The current member stays a
  valid prefilled value; only changing the member restricts the choices to active members.
- Can a record of a deactivated member still be managed? Yes — deciding, correcting and deleting
  stay available so the historical trail remains accurate.
- What happens when two authorized users act on the same pending record nearly at once? The second
  action must never corrupt the record — the list reflects the actual current state after refresh,
  with no partially applied updates.
- What happens when HR decides a request the requester withdraws at the same moment? Whichever
  action lands first wins; the other fails cleanly, and no half-decided record survives.
- How does long or mixed-direction text (English member names inside an Arabic page) behave? It
  must remain readable, per the established bidi handling.
- What happens when an approved leave covering today is deleted? The member's on-leave indication
  disappears from the profile timeline immediately.
- What does a viewer with no manage permission, no managed departments and no records see? Their
  own empty list with the request flow intact — the page must not dead-end for the lowest tier.
- What does a department manager who belongs to none of the departments they manage see? Their own
  records plus their managed departments' records — the own-records minimum always applies.
- Can the member name filter surface out-of-scope records? No — name search matches only members
  within the viewer's scope, on all three pages.
- What happens when a viewer holds multiple tiers (a manage-permission holder who also manages
  departments)? The broadest tier applies; tiers never hide each other's records.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The leaves page MUST be reachable from the existing Personnel → Leaves navbar entry
  for signed-in users with module access; the entry must no longer be a dead link.
- **FR-002**: The list MUST show one row per record with member name, type, status, start date and
  end date, ordered by start date, newest first.
- **FR-003**: The list MUST be filterable by member (text search by name, matching all members
  within the viewer's visibility scope, including deactivated ones), by type, by status and by
  start-date range — with filters combinable and a one-action clear that restores the viewer's
  full unfiltered scope.
- **FR-004**: The three types (sick, casual, annual) MUST render as localized labels and MUST be
  visually distinguishable from each other at a glance.
- **FR-005**: Status MUST render as three localized states — pending, approved, rejected — that
  are visually distinguishable, with pending standing out as the undecided queue.
- **FR-006**: Requesting MUST require a type, a start date and an end date; the member MUST be
  recorded automatically as the signed-in member's profile and MUST NOT be a form input; the
  request MUST be stored as pending and appear in the list immediately.
- **FR-007**: Request, record and edit validation MUST enforce an end date on or after the start
  date, and MUST refuse any date range that overlaps a pending or approved leave of the same
  member; rejected leaves MUST NOT create conflicts.
- **FR-008**: Approving and rejecting MUST each be a single action available to permission
  holders on any record not already in that status, and the change MUST be reflected in the list
  immediately.
- **FR-009**: Recording a leave on behalf of a member MUST require an active member, a type and
  valid, non-overlapping dates, and MUST store the record directly as approved.
- **FR-010**: Editing MUST allow changing member, type and dates while preserving the record's
  status and original creation date, re-validating the FR-007 rules for the target member.
- **FR-011**: Deletion by permission holders MUST require an explicit confirmation and MUST remove
  the record permanently.
- **FR-012**: Approving, rejecting, recording, editing and deleting MUST be limited to users
  holding a dedicated manage-leaves permission, following the manage-notices precedent; viewing
  the record list and submitting a request stay open to every user with page access, with each
  viewer seeing only the records within their visibility scope (FR-017).
- **FR-013**: Form validation errors MUST render in the active interface language.
- **FR-014**: Every user-facing string this page introduces MUST ship in both English and Arabic,
  and the page MUST mirror (right-to-left) under Arabic by inheriting the established language
  mechanism.
- **FR-015**: Records MUST survive member deactivation and remain listed, filterable and
  manageable; a member holding any leave MUST be refused permanent removal per the existing
  retention rule.
- **FR-016**: The existing member-profile leave timeline MUST continue to reflect approved leaves
  — including the current/on-leave marker for a leave covering today — with no regression from
  this feature.
- **FR-017**: The leaves list MUST respect a three-tier visibility scope: every viewer sees at
  least their own records; a member who manages one or more departments additionally sees the
  records of those departments' members; holders of the manage-leaves permission see the
  organization-wide list. The broadest applicable tier applies, and no record outside the
  viewer's scope may be reachable, including through the member filter.
- **FR-018**: The same three-tier visibility scope MUST be applied to the notices and attendance
  pages within this feature — "own records" meaning, for notices, the records the viewer issued or
  that concern them and, for attendance, the viewer's own records — with organization-wide
  visibility held by the corresponding page's manage-permission holders and all other accepted
  behavior of those pages unchanged.
- **FR-019**: Members MUST be able to withdraw their own pending requests with a single action
  that removes the record immediately; withdrawal MUST NOT be offered on decided (approved or
  rejected) records nor on other members' records — those remain manageable by manage-permission
  holders only (FR-012).
- **FR-020**: User account creation MUST require an existing personnel contact that has no
  linked account yet, and MUST create the account and the contact link atomically; the
  contact↔account link MUST be one-to-one, uniquely constrained at the data level. Sapphire
  owns the account-provisioning contract; the unique link constraint ships as a Common
  migration on the personnel contact table.

### Key Entities *(include if feature involves data)*

- **Leave**: A dated absence of a personnel member — a type (`sick` / `casual` / `annual`) and a
  start/end date range, carrying a decision status (pending when requested, approved or rejected
  once HR decides). Belongs to exactly one member; anchors the member's permanent history
  alongside attendance, documents and notices.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A member can submit a valid leave request in under one minute (pick type, pick
  dates, submit).
- **SC-002**: An authorized user can resolve any pending request with a single action in under
  ten seconds from the list.
- **SC-003**: On a list of hundreds of records, filtering by each dimension alone and combined
  returns exactly the matching records within the viewer's scope with no mismatched rows.
- **SC-004**: 100% of the page's user-facing strings render in the active language, and the page
  mirrors correctly under Arabic with no clipped or dead controls.
- **SC-005**: Overlap protection holds 100% across every path (request, record, edit): no member
  ever holds two overlapping non-rejected leaves.
- **SC-006**: Permanent removal of a member holding leaves (any status) is refused 100% of the
  time, while deactivation remains available and the records stay visible.
- **SC-007**: The member profile's leave timeline and the leaves page agree on every approved
  leave, including the on-leave marker for a leave covering today.
- **SC-008**: Visibility scoping holds 100% across the leaves, notices and attendance pages: no
  user ever sees, or surfaces through filters, a record outside their tier (own, managed
  departments, or organization-wide).

## Assumptions

- Leave-type vocabulary (user decision, 2026-12-09): the three supported types are the schema's
  `sick`, `casual` and `annual`, where `casual` is the short-notice personal leave the description
  calls "emergency". No new type is added — the existing `r_leaves` schema and `Leave` model are
  consumed as-is (no migration), the schema being the contract per the constitution, and matching
  the existing member-profile timeline and language labels.
- Structural account linkage (user decision, 2026-12-09): enforcing contact existence at user
  creation adds one Common migration (the unique contact↔account link constraint) and one
  hardening of Sapphire's account-provisioning contract; the `r_leaves` schema itself stays
  untouched.
- Status semantics are deduced from the schema's nullable status column and the profile timeline
  (which lists only approved leaves): null = pending request, approved = granted, rejected =
  declined.
- Self-withdrawal (user decision, 2026-12-09): withdrawing a pending request removes it outright —
  the schema has no withdrawn status and an undecided request carries no history value; decided
  records (approved or rejected) form the formal trail and stay manageable by HR only.
- Visibility model (user decision, 2026-12-09): the list is scoped, not organization-wide. Every
  viewer sees at least their own records; a member who manages one or more departments (per the
  organization structure) additionally sees those departments' members' records; and the holders
  of the page's manage permission (the module's HR authority: general manager, HR manager and HR
  assistant) see the organization-wide list.
  Roles holding only view privileges (for example financial manager, accountant) fall into the
  own-records tier unless they manage departments — a deliberate tightening accepted with the
  decision.
- Privilege model (user decision, 2026-12-09; following the manage-notices decision of
  2026-11-27): approving, rejecting, recording, editing and deleting require a dedicated
  manage-leaves permission granted through the module's permission system to the general manager,
  HR manager and HR assistant roles; viewing and requesting require only page access, with viewing
  scoped per the visibility model above.
- Cross-page scope alignment (user decision, 2026-12-09): applying the visibility model to the
  notices and attendance pages is part of this feature's delivery, not a follow-up spec; those
  pages' other accepted behavior (specs 002 and 004) is unchanged.
- Requests are strictly self-service: the signed-in user's linked contact is the member the leave
  concerns. Contactless accounts cannot exist by the account contract (user decision, 2026-12-09,
  FR-020); the request boundary's localized refusal and the navbar's username fallback remain as
  defense-in-depth against legacy data.
- HR-recorded leaves are stored directly as approved (HR is the granting authority); a rejection is
  recorded by acting on a request, or by rejecting a record afterwards.
- The schema records no requester or decider identity beyond the member concerned — no per-record
  attribution of who requested or who decided is displayed.
- No note or reason is captured with a rejection (the schema has no such field), and there is no
  email/push delivery to requesters (notices precedent); the decision reaches the requester as a
  visible status change in the list.
- Retroactive requests are allowed (sick leave is commonly filed after recovery); no future-only
  restriction applies.
- No list export in this feature (unlike attendance) — the schema shows no export-shaped signals
  (notices precedent); it can be added later without schema change.
- Leave balances and entitlement accounting (days remaining per type per year) are out of scope —
  the schema has no balance columns.
- The page reuses the module's shared list, filter and modal building blocks, and the language
  switcher from spec 003 is inherited with no per-page work.
