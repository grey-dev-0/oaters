# Implementation Plan: Personnel Leaves Page

**Branch**: `005-leaves-page` | **Date**: 2026-12-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/005-leaves-page/spec.md`

## Summary

Deliver the Personnel → Leaves page on the existing (never-consumed) `r_leaves` schema:
a scoped, filterable, paginated list (member, type, status, start/end dates — newest
start first) where members request leaves (stored pending), withdraw their own pending
requests, and holders of a new `manage-leaves` permission decide (approve/reject —
revisable), record (stored approved), edit (status and creation preserved) and delete.
The feature also lands the clarified three-tier visibility rule (own records / managed
departments' members / manage-permission holders see all) on the leaves list **and**
retrofits it onto the notices and attendance pages through one shared server-side
helper. The page mirrors the attendance/notices list anatomy (filters + server-side
DataTables + modals + toast), so it inherits bilingual EN/AR strings and RTL from spec
003 with no new generic components; the only schema change is the Common-owned unique
account-link constraint that structurally guarantees every sign-in identity carries a
personnel profile (user decision, 2026-12-09).

## Technical Context

**Language/Version**: PHP 8.1+ (Laravel 10), Vue 3.5, Blade, Vite (rolldown), SCSS (Bootstrap 4.6)

**Primary Dependencies**: nwidart/laravel-modules, stancl/tenancy (module routes keep the
subdomain middlewares), spatie/laravel-permission (`manage-leaves`, `manage-notices`,
`manage-attendance-settings`), yajra DataTables 2, select2, bootbox

**Storage**: existing `r_leaves` (+ `lc_contacts`, `r_subordinates`, `r_departments` read-only
joins) — no `r_leaves` migration; **one Common migration** adds the unique account-link
constraint on `lc_contacts.user_id` (structural account linkage, FR-020)

**Testing**: PHPUnit feature tests on the staff harness (`StaffTestCase`: module schema
bootstrap, tenancy bypass, DatabaseTransactions, AJAX post helper)

**Target Platform**: Laravel server-rendered page + Vue-enhanced admin UI (tenant module page)

**Project Type**: Modular monolith — Ruby-owned page and scoping helper; Common entities
consumed; Sapphire permission layer

**Performance Goals**: server-side pagination/filtering on the existing DataTables flow (no new targets)

**Constraints**: constitution Principles I–VI; schema consumed as-is (Principle V);
`manage-leaves` gate and the three-tier visibility model per user decisions 2026-12-09;
self-withdrawal on own pending records only

**Scale/Scope**: 1 Common migration (unique account link); 1 controller + 2 request classes +
1 support class + 1 route group; 1 view + 2 modal components + 1 JS bundle; 2 lang catalog
extensions; 1 seeder edit; 2 blade fixes (navbar username fallback + active state, profile
timeline entry tag); Sapphire `AccountManager` hardening; retrofit edits to
`NoticeController`/`AttendanceController`; 3 new test classes + 6 existing test classes
updated (notices ×2, attendance ×3, `AccountContractTest`)

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | How |
|-----------|--------|-----|
| I. Bounded module ownership | ✅ | Ruby owns the page, controller, requests, views, strings, the visibility helper and the notices/attendance controller edits; `Contact`/`lc_contacts` consumed through existing relations (Lava entity); permissions via Sapphire's spatie layer (the established `can:` route pattern); the account-contract hardening lands in Sapphire's `AccountManager` — the explicit cross-module contract Ruby already consumes — with Sapphire named as owner (FR-020) |
| II. Business Blade over generic Vue | ✅ | Business markup in `ruby::leaves` + `ruby::modals.leave-form` / `leave-request-form`; generic components (`vue-datatable`, `dt-filter`, `vue-form`, `vue-field`, `select2`, bootbox, timeline) reused unchanged; row-conditional action visibility lives in the page bundle (`leaves.js`), never in generic components |
| III. Lava-first | ✅ | No new shared entity — `r_leaves` and the visibility policy belong to Ruby (permissions and departments are Ruby/Sapphire concepts); no Lava changes at all |
| IV. Tenant isolation & Sapphire auth | ✅ | Routes inside the module's tenancy + `auth` + `can:ruby` group; manage actions behind `can:manage-leaves`; the scoping helper is pure query logic inside the tenant connection (no cross-tenant surface) |
| V. Schema as contract | ✅ | `r_leaves` consumed exactly as designed — status null/1/0 becomes pending/approved/rejected by convention, and the model only gains a casts fix + a computed `current` append; the single schema change is the Common-owned unique index on the account link — a data-integrity constraint shipped as a Common migration per the owning-module rule |
| VI. Simplicity / YAGNI | ✅ | One new abstraction (the shared visibility helper) with three immediate consumers — leaves, notices, attendance — mandated by FR-017/FR-018; no balances, no export, no notifications, no new leave types, no new generic components |

## Project Structure

### Documentation (this feature)

```text
specs/005-leaves-page/
├── spec.md                        # requirements (4 clarify decisions)
├── checklists/requirements.md     # 16/16
├── plan.md                        # this file
├── research.md                    # deduction + pattern decisions
├── data-model.md                  # consumed schema, rules, state transitions
├── quickstart.md                  # manual + automated verification
└── tasks.md                       # /speckit.tasks output
```

### Source Code (repository root)

```text
Modules/Sapphire/
└── App/Services/AccountManager.php               # EDIT — provision hardening (FR-020)

Modules/Common/
└── Database/migrations/                          # NEW — unique index on lc_contacts.user_id

Modules/Ruby/
├── App/Http/Controllers/LeaveController.php     # NEW — index, data, request, withdraw,
│                                                 #     create/update, approve, reject, delete
├── App/Http/Controllers/NoticeController.php    # EDIT — scope noticesQuery (FR-018)
├── App/Http/Controllers/AttendanceController.php# EDIT — scope attendanceQuery (FR-018)
├── App/Http/Requests/LeaveRequest.php           # NEW — self-service request rules + messages
├── App/Http/Requests/LeaveRecordRequest.php     # NEW — HR record/edit rules + messages
├── App/Support/ContactVisibility.php            # NEW — shared three-tier scope resolver
├── App/Models/Leave.php                         # casts fix + `current` accessor + appends
├── Database/Seeders/PermissionSeeder.php        # +manage-leaves + role grants
├── routes/routes.php                            # +leaves group (can:manage-leaves on writes)
└── resources/
    ├── views/leaves.blade.php                   # NEW — scoped list + filters + request button
    ├── views/components/modals/leave-request-form.blade.php  # NEW — self-service modal
    ├── views/components/modals/leave-form.blade.php          # NEW — HR record/edit modal
    ├── views/actions/leaves.blade.php           # NEW — row actions partial (with @can)
    ├── views/master.blade.php                   # navbar username fallback + leaves active state
    ├── views/components/modals/profile.blade.php # template-entry → timeline-entry tag fix
    └── lang/{en,ar}/leaves.php                  # page strings (types already ship)

resources/js/ruby/leaves.js                      # NEW — page bundle (Vite auto-discovers)

tests/Feature/Ruby/
├── LeavePageTest.php                            # list, filters, scoping tiers, gating
├── LeaveLifecycleTest.php                       # request/withdraw/decide/record/edit/delete
├── VisibilityScopeTest.php                      # notices + attendance retrofit tiers
├── AccountContractTest.php                      # EDIT — provision refusal cases (FR-020)
├── NoticePageTest.php / NoticeLifecycleTest.php # EDIT — scope-aware
└── AttendanceTestCase.php / PunctualityColumnTest.php / AttendanceExportTest.php # EDIT
```

**Structure Decision**: identical to the notices/attendance page shape (controller +
request + view + modal + page bundle + lang pair + seeder edit), plus one shared support
class consumed by three controllers. No new generic components, no Core-app touches, no
shared-resource changes.

## Complexity Tracking

No constitution violations. (Rejected alternatives: per-page ad-hoc scoping — the same
rule duplicated three times, drift-prone; a `withdrawn` status — schema change for a
record class that is simply deletable; Vue-side visibility filtering — breaks the
server-side DataTables contract and leaks rows to the client; notifications/balances/
export — no schema signal, YAGNI; lifting the helper to Lava — no second consumer module
exists yet, premature.)

## Milestones

**M0 — Structural account linkage (foundational)**: `AccountManager::provision` refuses
missing or already-linked contacts and links atomically; Common unique-index migration on
`lc_contacts.user_id`; `AccountContractTest` extensions.

**M1 — The scoped record list (P1)**: `Leave` model completion; `ContactVisibility`
helper; routes + `LeaveController` index/data with the three-tier scope; leaves view +
filters + `leaves.js`; lang catalogs; `LeavePageTest`.

**M2 — Request and withdraw (P2)**: `leave-request-form` modal + `LeaveRequest` +
`postRequest` (pending, overlap-refused); `postWithdraw` (own pending, single action);
`leaves.js` request/withdraw wiring; lifecycle tests.

**M3 — Decide, record, correct (P3)**: `manage-leaves` seeding; `leave-form` modal +
`LeaveRecordRequest` + create (approved) / update (provenance-preserving) / approve /
reject / delete; row-conditional actions; lifecycle tests.

**M4 — Retention and the timeline marker (P4)**: profile timeline `timeline-entry` fix
(and the `current` accessor from M1) proven end-to-end; permanent-removal regression
tests.

**M5 — One visibility rule across the personnel pages (P5)**: notices/attendance query
scoping (export inherits the shared pipeline); `VisibilityScopeTest`; existing
notices/attendance tests updated; full suite + Pint; docs branch note; bilingual/RTL
e2e pass.

## Testing Strategy

- **Feature tests** (`StaffTestCase` harness): list renders all columns newest-start-first;
  each filter alone and combined (member, type, status, date range) narrows exactly within
  scope; the three tiers see exactly own / managed-departments / organization records on
  all three pages, and the member name filter never surfaces out-of-scope rows; request
  stores pending with the signed-in contact and refuses contactless users, inverted
  ranges and overlapping pending/approved leaves (rejected never blocks); withdraw
  removes own pending in one POST and fails cleanly on decided or foreign records;
  approve/reject flip status immediately and no-op cleanly when already decided; record
  stores approved; edit leaves status and `created_at` byte-stable; delete removes after
  the confirmed POST; unauthorized POSTs to manage routes return 403 while request,
  withdraw and list stay open; member with any-status leave refuses permanent removal
  (the live `hasHistory` branch); profile payload carries `current` for a leave covering
  today; validation errors localize under an Arabic session.
- **Account contract (structural guarantee)**: `AccountContractTest` extensions —
  provisioning with a missing contact or an already-linked contact is refused with no
  user row left behind (the bogus-id hole closes); the unique link constraint rejects a
  second contact for one account.
- **Existing-test impact (scoped feeds)**: the default `StaffTestCase` actor (hr-manager
  with only `ruby`, no contact) sees an empty feed under the new rule — attendance and
  notices tests are updated to grant the corresponding manage permission (org-wide tier)
  or link a viewer contact (own/department tier), plus explicit zero-scope assertions.
- **Manual/e2e**: quickstart.md flow on the dockerized LEMP + Orca browser (EN + AR/RTL
  walk, mixed-direction names, permission surfaces per tier).
- **Regression guards**: full suite green; Pint clean; docs branch updated (constitution
  documentation gate).

## Rollout

Single stacked PR (`005-leaves-page` → `main`, after PR stack 3). Deploy: `composer
install` (no new deps), `npm run production`, apply the Common migration
(`php artisan module:tenants-migrate --tenants=<key>` — the unique account-link index
fails loudly if any tenant already holds duplicate links, which would surface data
corruption, not break the deploy silently), then for each existing tenant re-run the
permission seeder to grant `manage-leaves`:

```bash
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<key>
```

(The seeder is idempotent via `firstOrCreate` + `syncPermissions`.) No data backfill —
existing seeded rows read as decided records (approved/rejected) and pending rows appear
once requests flow; accounts created before the hardening are unaffected by the contract
change (the unique index only constrains the link), with the request boundary and navbar
fallback as defense-in-depth for any legacy contactless row.
