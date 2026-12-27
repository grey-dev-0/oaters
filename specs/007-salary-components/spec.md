# Feature Specification: Payroll Salary Components

**Feature Branch**: `007-salary-components`

**Created**: 2026-12-26

**Status**: Implemented

**Input**: User description: "Let's move on to the next spec 007, where we implement the Payroll's Salary Components page in Ruby, these would be the definitions of components comprising employees' salaries, let's check the current schema - preferably from the database as all migrations have already run there - to see if we need to change it or use it as is to define the components mentioned."

## Context

The payroll domain's schema was designed up front and is live on every tenant
(verified against the database): salary records extend each member one-to-one
(the same PK-is-FK pattern as applicants and credentials), payroll **component
definitions** carry a classification and a translatable title, salary
compositions attach definitions to a member's salary with amounts, and payment
runs record what was actually paid. What has never existed is any page for it —
the navbar already links Payroll → Components (`r/components`), today a dead
link, and a payroll view right sits unused in the permission matrix.

This feature delivers the **definitions** page: the management surface for the
component vocabulary that salaries will be composed from — for example a Basic
(component of type *basic*), Housing and Transport (of type *allowance*), a
Performance Bonus (of type *incentive*). Attaching components with amounts to
members' salaries is the future Salaries page's job; recording payments comes
after that. Compositions and payments matter here in one way only: a
definition in use cannot be deleted away from them.

The schema verdict from the database check: the definitions tables are
consumed **as-is** (the schema-as-contract principle) — the classification
lives in the type column and the title ships per locale through the locale
table, exactly the established translatable-entity pattern. The one open
schema question — whether the type vocabulary should gain a *deduction* class
— is carried as a clarification.

## Clarifications

### Session 2026-12-26

- Q: Should the component-type vocabulary keep the schema's three classes, or
  be extended with a fourth? → A: Keep the schema's three classes — basic,
  allowance, incentive — as the contract of record; no schema change. A
  deduction class can be added by a future feature the moment net-salary
  arithmetic needs it.
- Q: Which roles should hold the manage permission for component definitions? → A:
  The payroll-domain distribution: general manager, financial manager and
  accountant. The permission itself stays a first-class, freely reassignable
  right — the seeding grants this initial distribution through the standard
  permission machinery, and any future role-management capability can
  reassign it to other roles without code changes.
- Q: Who should be able to open the components page — everyone with module
  access, or only the holders of the payroll view right? → A: The payroll
  view right — general manager, financial manager, HR manager, HR assistant
  and accountant; employees, directors and team leads cannot reach the page.
  The first route to enforce the payroll view permission, setting the
  audience pattern for the payroll section's pages.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Review the Component Definitions (Priority: P1)

A user with the payroll view right opens Payroll → Components (the formerly
dead link) and sees the organization's component vocabulary as one list: the
definition's title in the active language, its type as a colored, localized
label (basic, allowance or incentive), and how many salary compositions use
it — so the list itself shows which definitions are load-bearing. A type
filter narrows the list to one class, and clearing it restores the full list.
When no definitions exist yet, a clear empty state shows instead of a blank
table.

**Why this priority**: the vocabulary is the prerequisite for every future
payroll feature — salaries compose from it; making it reviewable first gives
the payroll module its first live surface.

**Independent Test**: Can be fully tested by seeding definitions of every
type (some referenced by compositions, some not), opening the page, and
verifying each column renders, the usage counts are right, the type filter
narrows exactly, and the empty state shows on a clean tenant.

**Acceptance Scenarios**:

1. **Given** one or more definitions exist, **When** the user opens Payroll →
   Components, **Then** the list shows one row per definition — title, type
   label, usage count — ordered readably by type then title.
2. **Given** definitions of several types, **When** the user filters by one
   type, **Then** only that type's definitions remain, and clearing the filter
   restores the full list.
3. **Given** a definition is used by salary compositions, **When** the user
   views the list, **Then** the row shows the number of uses.
4. **Given** no definitions exist, **When** the user opens the page, **Then** a
   clear empty state is shown instead of a blank table.
5. **Given** a user without the payroll view right, **When** they attempt to
   reach the page, **Then** it is not available to them.

---

### User Story 2 - Record a Component Definition (Priority: P2)

A user holding the manage permission records a new definition: they pick the
type (basic, allowance or incentive) and give the title in **both** interface
languages — an English title and an Arabic title, the established pattern for
organization-created translatable names. The definition is stored immediately
and appears in the list. The system refuses a definition missing either
title or the type, and refuses an exact duplicate — the same type carrying
the same title — explaining the conflict in the active language. Recording is
limited to manage-permission holders; viewing stays open to the payroll view
tier.

**Why this priority**: the page's first contribution of new data — the
vocabulary grows from HR/finance's own hand instead of code.

**Independent Test**: Can be fully tested by submitting a valid definition
(both titles + type), one missing each field, and an exact duplicate of an
existing definition, verifying only the valid ones are stored and listed.

**Acceptance Scenarios**:

1. **Given** a manage-permission holder, **When** they submit a definition
   with a type and both titles, **Then** it is stored and appears in the list
   immediately.
2. **Given** a submission missing the type, the English title or the Arabic
   title, **When** the holder submits, **Then** it is refused with a
   field-level explanation in the active language.
3. **Given** a definition exists, **When** the holder submits a new one with
   the same type and the same title in either language, **Then** it is
   refused as a duplicate.
4. **Given** a user without the manage permission, **When** they view the
   page, **Then** no record action is offered and direct submissions are
   refused.

---

### User Story 3 - Maintain the Definitions (Priority: P3)

A manage-permission holder keeps the vocabulary correct: they edit a
definition's type or either title — including definitions already in use,
since the classification is descriptive, not structural — and the list
reflects the change immediately. When a definition is genuinely obsolete they
delete it: one confirmation guards the removal, which is **refused while any
salary composition or payment still references the definition**, with the
usage explained — deleting a definition in use would silently strip it from
every salary that composes it, and the guard exists precisely to prevent
that. A definition with no references anywhere is removed permanently.

**Why this priority**: the vocabulary must stay trustworthy as salaries start
composing from it; corrections and safe retirement complete the lifecycle.

**Independent Test**: Can be fully tested by editing type and titles of used
and unused definitions, deleting an unused one (gone), and attempting to
delete a used one (refused with the usage explained; compositions intact).

**Acceptance Scenarios**:

1. **Given** a definition (used or not), **When** the holder edits its type
   or either title, **Then** the row reflects the change after the save and
   existing compositions are unaffected.
2. **Given** a definition referenced by salary compositions or payments,
   **When** the holder chooses delete and confirms, **Then** the removal is
   refused with the usage explained and the definition remains.
3. **Given** a definition no composition or payment references, **When** the
   holder chooses delete and confirms, **Then** it is permanently removed
   from the list.
4. **Given** any delete attempt, **When** the holder confirms, **Then** no
   salary composition is ever silently stripped — the refusal in scenario 2
   is the only outcome for a used definition.

---

### Edge Cases

- What happens when a title is provided in only one language? Refused — both
  titles are required (the organization-names precedent).
- What happens when the same title is submitted under a different type?
  Accepted — the duplicate rule keys on type **and** title together.
- What happens when an edited title collides with another definition of the
  same type? Refused with the duplicate explanation, nothing changed.
- What happens when the delete's confirmation is cancelled? Nothing — the
  definition stands.
- What happens when a definition's last reference disappears (a future
  salaries page removes the composition)? The definition becomes deletable —
  the guard is live, not remembered.
- What happens when an Arabic title renders in the list? The title of the
  active language renders, and mixed-direction titles stay readable.
- What happens on a tenant with zero definitions? The empty state; the record
  action still works.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The components page MUST be reachable from the existing Payroll
  → Components navbar entry — today a dead link — and MUST be limited to
  users holding the payroll view right (general manager, financial manager,
  HR manager, HR assistant and accountant; user decision, 2026-12-26 — the
  first route in the module to enforce the payroll view permission).
- **FR-002**: The list MUST show one row per definition with the title
  resolved in the active language, the type as a localized, visually
  distinguishable label, and the number of salary compositions using the
  definition.
- **FR-003**: The list MUST be filterable by type, with a one-action clear
  that restores the full list.
- **FR-004**: The three component types (basic, allowance, incentive) MUST
  render as localized, visually distinguishable labels; the schema's type
  vocabulary is the contract of record — no schema change (user decision,
  2026-12-26).
- **FR-005**: Recording MUST require the type and the title in both supported
  interface languages; the definition MUST be stored immediately and appear
  in the list.
- **FR-006**: Editing MUST allow changing the type and either title of any
  definition, including definitions in use, without affecting existing
  compositions.
- **FR-007**: Deletion MUST require an explicit confirmation and MUST be
  refused while any salary composition or payment references the definition,
  with the usage explained in the active language; unreferenced definitions
  are removed permanently. No deletion may ever silently strip compositions.
- **FR-008**: The system MUST refuse an exact duplicate — the same type with
  the same title in the same language — on record and on edit, explaining the
  conflict in the active language.
- **FR-009**: Recording, editing and deleting MUST be limited to users
  holding a dedicated manage permission, seeded to the payroll-domain
  distribution — general manager, financial manager and accountant (user
  decision, 2026-12-26). The permission MUST remain a first-class,
  role-reassignable right: it grants through the standard permission
  machinery like every manage permission, so any future role-management
  capability can reassign it to other roles without feature changes.
- **FR-010**: Every user-facing string this page introduces MUST ship in both
  English and Arabic, and the page MUST mirror (right-to-left) under Arabic by
  inheriting the established language mechanism.
- **FR-011**: Definitions are organization data — no system-seeded rows: every
  definition is editable and deletable (subject to FR-007), created by the
  organization's own users.

### Key Entities *(include if feature involves data)*

- **Payroll Component (definition)**: A named ingredient of salaries — a
  classification (basic, allowance or incentive) plus a title in every
  supported interface language. The vocabulary salaries compose from.
- **Usage**: The references a definition accrues — salary compositions (a
  member's salary attaching the definition with an amount) and payment
  records. Drives the list's usage column and guards deletion.
- **Salary (context, future feature)**: A member's salary record — the
  composition target. Read here only as the usage relationship; its page is
  future work.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A manage-permission holder records a complete definition in
  under one minute (type + two titles, submit).
- **SC-002**: On a vocabulary of dozens of definitions, the type filter
  returns exactly the matching definitions every time.
- **SC-003**: The deletion guard holds 100%: no definition referenced by any
  composition or payment is ever removed, and no removal ever strips a
  composition.
- **SC-004**: 100% of the page's user-facing strings render in the active
  language, and the page mirrors correctly under Arabic with no clipped or
  dead controls.
- **SC-005**: The full automated regression suite stays green with new
  coverage for every user story and edge case above.

## Assumptions

- Schema (user decision, 2026-12-26; verified against the live database): the
  definitions tables are consumed exactly as designed — the type column as
  the classification (basic, allowance, incentive — the contract of record),
  the locale table for titles, no timestamps on definitions (the degrees
  precedent). **No migration ships with this feature.**
- Both-language titles (informed default): recording and editing require the
  title in English and Arabic — the established pattern for user-created
  organization names (departments).
- Scope boundary (informed default): this page manages **definitions only**.
  Attaching components with amounts to members' salaries (the composition
  table) belongs to the future Salaries page, and payment runs come later —
  here those tables are read only as usage counts for the delete guard and
  the list column.
- No seeding (informed default): definitions are organization-created data,
  unlike the fixed system types of the credentials feature — nothing is
  seeded, and the empty state is the honest first screen.
- List ordering (informed default): grouped readably by type, then title —
  no timestamps exist on the definitions to order by recency.
- View gate (user decision, 2026-12-26): the page requires the payroll view
  right — the payroll audience (general manager, financial manager, HR
  manager, HR assistant, accountant). This is the first route to enforce the
  payroll view permission, setting the audience pattern for the payroll
  section's future pages; the manage tier (FR-009) sits on top of it.
- The schema-contract models for the payroll tables are incomplete skeletons
  today (no table bindings or relations); completing the ones this page
  consumes is plan-level work, exactly as the leaves and credentials
  features completed theirs.
