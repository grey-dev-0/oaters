# Feature Specification: Staff Credentials (Visas & Residencies)

**Feature Branch**: `006-credentials-page`

**Created**: 2026-12-15

**Status**: Implemented

**Input**: User description: "Let's start the new spec 6 to implement Ruby's Visas (Residencies) management page, based on the currently set schema." — corrected in-session: no visa/residency structure exists in the schema, so this feature **creates** it, following the user-directed credential design below.

## Context

Ruby tracks personnel documents today through a generic documents contract: every staff
member (a recruited contact) can have uploaded documents — a title and a stored file — and
the member profile already offers their download. There is no notion of *what* a document
is or *when* it stops being valid, which is exactly what visas and residencies need: a
record of the member's current residency and their previous ones, each with its start and
end date.

This feature generalizes that need into **credentials**: an auxiliary extension of the
existing documents contract, not a replacement. A document *can be* a credential, but every
credential *is* a document — one uploaded file — extended with a classification (its type)
and a validity window (start date, and an end date for things that expire). The credential
is therefore identified by the very document it extends, and deleting a credential removes
that document.

Credential types are dynamic by design: a types entity seeded with the four fixed system
types — **visa, civil ID, driving license, educational certificate** — each translatable
like the module's other name-bearing entities (degrees, vacancies, departments). Managing
additional tenant-defined types is explicitly a later feature; this one only reserves the
structure for it.

The navbar already links a "Visas" entry under the Personnel menu — today a dead link. The
page's scope broadened to all credential types, so the feature delivers that entry as the
Credentials page.

## Clarifications

### Session 2026-12-15

- Q: Who can see the credentials page and its records, and who may download the underlying
  documents (civil IDs and visas being sensitive)? → A: Two tiers only, with no
  department-manager tier: every member can access the page and their **own** credentials —
  read-only, own-document downloads included; the manage-credentials holders (general
  manager, HR manager, HR assistant) see the organization-wide list with full manage
  rights. A department manager without the permission sees only their own credentials,
  exactly like any other member.

### Session 2026-12-17

- Q: What should the Personnel navbar entry (today's dead "Visas" link) and its page be
  labeled in the menu? → A: "Credentials" — relabeled from "Visas"; one label covering all
  four credential types and any future ones, with its Arabic translation.
- Q: Should a member without the manage permission be able to download the document files
  of their own credentials, or only view the credential details? → A: Yes — each member
  may download the files of their own credentials; manage-permission holders may download
  any.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Review the Credentials Record (Priority: P1)

An HR user opens Personnel → Credentials and sees every credential within their visibility
scope as one list: who it belongs to (member), its type (visa, civil ID, driving license,
educational certificate), the document's title, its validity window (start date and end
date — or the indication that it does not expire), and its derived status: **upcoming**
(starts in the future), **current** (valid today) or **expired** (ended in the past). A
current credential approaching its end is flagged as **expiring soon**, so the renewal
queue is visible at a glance. Within their scope, users narrow the list by the member, by
type and by status, and clear the filters to restore the full scope. Credentials that
belong to deactivated members remain visible to every viewer whose scope includes them —
the list is the organization's credential history, not a view of current staff.

**Why this priority**: reviewability is the feature's unblocker — the moment validity dates
become browsable and filterable, the current and previous residencies the user asked for
exist as a record, even before the page can record anything new.

**Independent Test**: Can be fully tested by seeding credentials of every type and status,
opening the page, and verifying each column renders, each status derives correctly from the
dates (including expiring-soon and never-expires), each filter narrows alone and combined,
and the empty state shows when no records match.

**Acceptance Scenarios**:

1. **Given** one or more credentials exist, **When** the user opens Personnel →
   Credentials, **Then** the list shows one row per credential — member, type, document
   title, start date, end date (or never-expires), status — ordered by start date, newest
   first.
2. **Given** credentials with start dates in the future, covering today, and ending in the
   past, **When** the user views the list, **Then** each row shows the matching status —
   upcoming, current or expired — derived from the dates alone.
3. **Given** a current credential whose end date falls within the next thirty days,
   **When** the user views the list, **Then** the row is visually distinguishable from
   other current credentials.
4. **Given** a credential without an end date (for example an educational certificate),
   **When** the user views the list, **Then** the row reads as current and shows the
   never-expires indication instead of an end date.
5. **Given** the list holds multiple members, types and statuses, **When** the user applies
   the member, type and/or status filters (alone or combined), **Then** only matching
   credentials remain, and combined filters narrow together.
6. **Given** a credential belongs to a deactivated member, **When** a viewer whose scope
   includes the member opens the list, **Then** the credential is still visible with the
   member's name.
7. **Given** no credentials exist or a filter matches nothing, **When** the user opens the
   page or applies that filter, **Then** a clear empty state is shown instead of a blank
   table.
8. **Given** the same records are viewed by a regular member, by a department manager who
   does not hold the manage permission, and by a manage-permission holder, **When** each
   opens the list, **Then** the member and the department manager each see only their own
   credentials, while the manage-permission holder sees the organization-wide list.

---

### User Story 2 - Record a Credential (Priority: P2)

An HR authority user (holder of the page's manage permission) records a member's
credential: they pick the member, the type, give the document a title, upload the
document's file, and set the validity window — the start date, and the end date when the
credential expires (left empty for one that does not, such as an educational certificate).
The record is stored immediately as the authoritative entry — there is no request or
approval workflow, because the HR authority *is* the recorder — and it appears in the list
right away. The system refuses inconsistent input (an end date before the start date,
missing required fields) with an explanation in the active language. Recording is limited
to manage-permission holders; a regular member never records credentials, not even their
own.

**Why this priority**: recording is the first new data this page contributes — the current
residency entered on day one and every renewal after it.

**Independent Test**: Can be fully tested by submitting a valid record (file, type,
dates), a never-expiring record (no end date), a record with an inverted date range and a
record missing each required field, verifying only the valid ones are stored and listed.

**Acceptance Scenarios**:

1. **Given** a manage-permission holder, **When** they submit a record with a member, a
   type, a title, an uploaded file, a start date and an end date, **Then** the credential
   is stored, its document is retrievable, and the row appears in the list immediately.
2. **Given** a type that does not expire, **When** the holder submits the record without an
   end date, **Then** the credential is stored as never-expiring and reads as current.
3. **Given** a submitted record whose end date precedes its start date, **When** the holder
   submits, **Then** the record is refused with a validation error in the active language
   and nothing is stored.
4. **Given** a submitted record missing the member, type, title, file or start date,
   **When** the holder submits, **Then** the record is refused with an explanation per
   missing field.
5. **Given** a user without the manage permission, **When** they open the page, **Then** no
   record action is offered to them.

---

### User Story 3 - Maintain the Credential History (Priority: P3)

A manage-permission holder keeps the record trustworthy over time. They edit a credential
— change its type, title or validity window, and optionally replace the document's file
(the original file is preserved unless replaced) — and the row's status re-derives from the
new dates immediately. They download a credential's document straight from the list. When a
record is wrong or void they delete it: one confirmation guards the permanent removal,
which takes the credential *and* its underlying document — the stored file included — with
it, because a credential cannot exist without its document. Plain documents that were never
extended into credentials (a recruitment CV, for instance) are never shown on this page and
never touched by its actions.

**Why this priority**: correctness of the history is what makes the renewal queue and the
previous-residencies trail dependable; it needs the record action to exist first.

**Independent Test**: Can be fully tested by editing each field (verifying the status
re-derives and the file survives an edit that does not replace it), downloading the
document, and deleting a credential — verifying the confirmation, the removal of both
credential and document, and that a plain document of the same member is untouched.

**Acceptance Scenarios**:

1. **Given** a current credential, **When** the holder edits its end date to a past date,
   **Then** the row's status becomes expired after the save.
2. **Given** a credential with its original document file, **When** the holder edits the
   title or dates without replacing the file, **Then** the same file remains downloadable.
3. **Given** a credential, **When** the holder downloads it from the list, **Then** the
   document's file is retrieved as stored.
4. **Given** a credential, **When** the holder chooses delete, **Then** an explicit
   confirmation is required before anything is removed.
5. **Given** a confirmed delete, **When** the removal completes, **Then** the credential
   and its document are both permanently gone from the list and from the member's
   documents, and the stored file is deleted.
6. **Given** a member holds a plain document that is not a credential, **When** any
   credential of that member is deleted, **Then** the plain document and its file remain
   intact.
7. **Given** a user without the manage permission, **When** they view the list, **Then** no
   edit, delete or replace action is offered on any row.

---

### User Story 4 - Member Self-View of Credentials (Priority: P4)

A regular member opens Personnel → Credentials and sees their own credentials — the
validity window and status of their own residency, civil ID, driving license and
certificates — read-only: no record, edit or delete action is available to them, but they
may download their own documents, and no one else's credentials are reachable to them in
any way.

**Why this priority**: member-facing transparency is valuable but separable — the page is
fully useful to the HR authority without it — and it is deliberately narrow: own records
only, with no department-manager tier, keeping exposure of these sensitive documents to
the minimum the user chose.

**Independent Test**: Can be fully tested by signing in as a member without the manage
permission and verifying they see exactly their own credentials, can download their own
documents, and can neither surface nor act on anyone else's (including through the member
filter).

**Acceptance Scenarios**:

1. **Given** a regular member with credentials of their own, **When** they open the page,
   **Then** they see exactly their own credentials, read-only, and no others.
2. **Given** a regular member, **When** they search the member filter for a colleague's
   name, **Then** no credential of that colleague is returned.
3. **Given** a regular member, **When** they download one of their own credentials,
   **Then** their own document file is retrieved as stored.

---

### Edge Cases

- What happens when a credential's end date is left empty? It never expires — it reads as
  current and shows the never-expires indication; the expiring-soon flag never applies to
  it.
- What happens when the end date precedes the start date? Refused with a localized
  validation error on every path (record and edit); nothing is stored.
- What happens when a renewal overlaps the old credential (same member, same type, both
  covering today)? Both are listed as current — the history keeps every record; validity
  is per-record and no uniqueness of "the one current credential" is enforced.
- What happens when a credential's start and end are the same day? A one-day validity is
  accepted.
- What happens when a member is deactivated? Their credentials remain listed, filterable
  and manageable within viewers' scopes; permanent removal of the member stays governed by
  the existing retention rule (which already counts documents).
- What happens when the document's stored file is missing at download time? The existing
  document-download failure behavior applies — a graceful, localized error, never a raw
  system page.
- What happens when the uploaded file is rejected (size/type limits)? The record is
  refused before anything is stored, with the failure explained in the active language,
  following the established document-upload conventions.
- What happens when a member has documents but none are credentials? Nothing of theirs
  appears on this page — plain documents are invisible to it.
- What happens when an Arabic member name or type label renders in the list? The
  established bidirectional text handling keeps columns readable under both interface
  languages.
- What happens when editing a credential into a different type? The row re-classifies
  (and re-derives status) after the save; type is never frozen.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The credentials page MUST be reachable from the existing Personnel navbar
  entry — replacing today's dead link, re-labeled from "Visas" to "Credentials" (user
  decision, 2026-12-17) — for every signed-in user with module access, the own-records
  tier of FR-014 being the minimum.
- **FR-002**: The list MUST show one row per credential with the member's name, the
  credential type, the document title, the start date, the end date (or the never-expires
  indication), and the derived status, ordered by start date, newest first.
- **FR-003**: The list MUST be filterable by member (text search by name, matching all
  members within the viewer's scope, including deactivated ones), by type and by status —
  with filters combinable and a one-action clear that restores the viewer's full
  unfiltered scope.
- **FR-004**: Status MUST derive from the validity dates alone as three localized states
  — upcoming, current, expired — and a current credential whose end date falls within the
  next thirty days MUST be visually distinguishable as expiring soon.
- **FR-005**: The four fixed credential types (visa, civil ID, driving license,
  educational certificate) MUST render as localized, visually distinguishable labels, and
  MUST be protected from tenant-side modification as non-editable seeded records; the type
  structure MUST accommodate tenant-defined types added by a future feature without
  schema change.
- **FR-006**: Recording a credential MUST require the member, the type, the document
  title, an uploaded document file and the start date, with the end date optional (empty
  = never expires); the record MUST be stored immediately as authoritative (no request or
  approval workflow) and appear in the list immediately.
- **FR-007**: Every credential MUST be backed by exactly one document: the record's
  stored file is the document's file, the credential's identity is the document's, and
  deleting a credential MUST remove the underlying document and its stored file; plain
  documents (not extended into credentials) MUST NOT appear on this page nor be affected
  by any of its actions.
- **FR-008**: Editing a credential MUST allow changing the member, type, title and
  validity dates, and optionally replacing the document file — preserving the original
  file otherwise — with the row's status re-derived after the save.
- **FR-009**: Deletion MUST require an explicit confirmation and MUST remove the
  credential and its document permanently.
- **FR-010**: Downloading a credential's document file MUST be available from the list for
  the viewer's own credentials and, for manage-permission holders, for every credential in
  their organization-wide scope (FR-014).
- **FR-011**: Record and edit validation MUST enforce an end date on or after the start
  date whenever an end date is provided, MUST enforce the FR-006 required fields, and
  MUST explain every refusal in the active interface language.
- **FR-012**: Recording, editing and deleting MUST be limited to users holding a dedicated
  manage-credentials permission, following the manage-notices and manage-leaves precedent
  in both distribution (general manager, HR manager, HR assistant) and behavior.
- **FR-013**: Every user-facing string this feature introduces MUST ship in both English
  and Arabic, and the page MUST mirror (right-to-left) under Arabic by inheriting the
  established language mechanism; dates MUST display in the established d/m/Y convention.
- **FR-014**: The credentials list MUST respect a two-tier visibility scope: every
  signed-in user with module access sees their own credentials — read-only, including
  downloading their own documents — and holders of the manage-credentials permission see
  the organization-wide list with full manage rights. No intermediate tier exists: a
  member who manages departments but lacks the permission sees only their own credentials,
  exactly like any other member, and no credential outside the viewer's tier may be
  reachable, including through the member filter.
- **FR-015**: Credentials MUST survive member deactivation and remain listed, filterable
  and manageable within viewers' scopes, and permanent member removal MUST keep being
  refused by the existing retention rule (which already counts documents) — no regression
  from this feature.

### Key Entities *(include if feature involves data)*

- **Credential**: A staff member's document extended with a classification and a validity
  window — a type, a start date and an optional end date (empty = never expires). One-to-one
  with the document it extends: the credential *is* that document, cannot exist without it,
  and is removed with it. Its status (upcoming / current / expired) is always derived from
  the dates, never stored.
- **Document**: The existing personnel-document entity — a titled, stored file belonging
  to a staff member. Unchanged by this feature; a document becomes a credential only by
  being extended with credential data.
- **Credential Type**: The credential's classification. Seeded with the four fixed system
  types — visa, civil ID, driving license, educational certificate — each carrying a
  localized name in every supported interface language; extensible with tenant-defined
  types by a future feature.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A manage-permission holder records a member's complete credential — member,
  type, title, file, dates — in under one minute.
- **SC-002**: On a list of hundreds of credentials, filtering by member, type and status
  alone and combined returns exactly the matching credentials within the viewer's scope
  with no mismatched rows.
- **SC-003**: Every credential whose end date falls within the next thirty days is
  identifiable in a single filtered view — the renewal queue requires no manual date
  inspection.
- **SC-004**: 100% of the page's user-facing strings render in the active language, and
  the page mirrors correctly under Arabic with no clipped or dead controls.
- **SC-005**: Every credential ever recorded remains downloadable to its owner and to
  manage-permission holders across edits that do not replace the file.
- **SC-006**: The credential↔document coupling holds 100%: no credential without its
  document, no plain document affected by the page, no orphaned file after a confirmed
  delete.
- **SC-007**: The full automated regression suite stays green with new coverage for every
  user story and edge case above.

## Assumptions

- Naming (user decision, 2026-12-17): the Personnel navbar entry is re-labeled from
  "Visas" to "Credentials" (with its Arabic translation) because the page's scope covers
  all credential types, visas/residencies being the primary one; the underlying word entry
  and dead link are replaced by this feature.
- Credential visibility (user decision, 2026-12-15): two tiers only — every member
  accesses the page and sees their own credentials read-only, and the manage-credentials
  holders see the organization-wide list; the sibling pages' department-manager tier
  deliberately does NOT apply, keeping these sensitive documents (civil IDs, visas) out of
  manager reach. Own-document download is included in the member's read-only access
  (user decision, 2026-12-17; consistent with members already downloading their own
  documents from their profile).
- HR-authoritative recording (informed default): there is no self-service request or
  approval workflow — credentials are recorded directly by the manage-permission holders,
  mirroring how notices are issued; regular members never write credentials, including
  their own.
- Expiring-soon window (informed default): thirty days, fixed — no settings surface is
  added for it.
- Never-expiring credentials (informed default): an empty end date means the credential
  does not expire (natural for educational certificates); it reads as current and never
  flags as expiring.
- Overlapping credentials (informed default): validity is per-record; renewals may overlap
  their predecessors and both read as current. No uniqueness of "the one current
  credential per member and type" is enforced, and no overlap warning is raised (YAGNI).
- Delete semantics (informed default, per the user's design): the credential and its
  document are one unit — a confirmed delete removes both the database records and the
  stored file.
- Fixed-type protection (informed default): the four seeded types are system records,
  non-editable and non-deletable from the tenant side, following the seeded
  measurement-units precedent; tenant-defined types arrive with the future management
  page.
- Retention (verified): the existing member-removal retention rule already counts
  documents, so members holding credentials are refused permanent removal with no new
  work — this feature only must not regress it.
- File conventions (informed default): document uploads follow the module's existing
  document storage and download conventions (disk, naming, size/type handling), and this
  feature introduces no new storage location.
