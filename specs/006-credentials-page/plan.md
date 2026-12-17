# Implementation Plan: Staff Credentials (Visas & Residencies)

**Branch**: `006-credentials-page` | **Date**: 2026-12-17 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/006-credentials-page/spec.md`

## Summary

Deliver the Personnel → Credentials page (the re-labeled, formerly dead "Visas" link) on a
**new Ruby-owned schema** following the user's extension design: a credential is a
document — `r_credentials` extends the existing `r_documents` one-to-one, its
non-auto-increment primary key also serving as the foreign key to its document (the
`r_applicants` ↔ `lc_contacts` precedent) — carrying a classification and a validity
window (start date; optional end date = never expires, natural for certificates).
Credential types live in a translatable types table (`r_credential_types` +
`r_credential_type_locales`, the degrees/vacancies pattern) seeded idempotently with the
four fixed system types (visa, civil ID, driving license, educational certificate,
EN/AR); a management page for extra tenant types is explicitly future work. The page
mirrors the leaves list anatomy (filters + server-side DataTables + modal + toast):
manage-credential holders record, edit (with optional file replacement),
confirmation-guarded delete and see the organization-wide list; every other member sees
and downloads their own credentials, read-only — the clarified two-tier rule with **no
department-manager tier**. Status (upcoming / current / expiring soon / expired) derives
from the dates; deleting a credential removes its document and stored file (the unit
rule), while plain documents remain untouched by this page.

## Technical Context

**Language/Version**: PHP 8.1+ (Laravel 10), Vue 3.5, Blade, Vite (rolldown), SCSS (Bootstrap 4.6)

**Primary Dependencies**: nwidart/laravel-modules, stancl/tenancy (module routes keep the
subdomain middlewares), spatie/laravel-permission (`manage-credentials` joins
`manage-notices`/`manage-leaves`), astrotomic/laravel-translatable (credential types),
yajra DataTables 2 (relation-column ordering via eager-load auto-joins — verified),
select2, bootbox

**Storage**: existing `r_documents` + `local` disk `r_documents/{hashName}` (unchanged
conventions); **one Ruby migration** creates `r_credential_types`,
`r_credential_type_locales` and `r_credentials`

**Testing**: PHPUnit feature tests on the staff harness (`StaffTestCase`: module schema
bootstrap incl. the new migration via `module:migrate`, tenancy bypass,
DatabaseTransactions, AJAX post helper, `sampleDocument()` upload helper with
`Storage::fake('local')`)

**Target Platform**: Laravel server-rendered page + Vue-enhanced admin UI (tenant module page)

**Project Type**: Modular monolith — an all-Ruby feature (no cross-module edits at all);
Common's `lc_contacts` consumed read-only through the existing relation chain

**Performance Goals**: server-side pagination/filtering on the existing DataTables flow (no new targets)

**Constraints**: constitution Principles I–VI; the user-directed schema design
(extension PK-is-FK, dynamic translatable types, four fixed protected seeds); the
two-tier visibility rule per user decision 2026-12-15/17; `manage-credentials`
distribution per the manage-notices precedent

**Scale/Scope**: 1 Ruby migration (3 tables); 3 new models + 1 model edit
(`Document::credential()`); 1 controller + 1 request class + 1 route group; 1 view +
1 modal + 1 actions partial + 1 JS bundle; 2 lang catalog additions + 1 word relabel;
2 seeder changes (new types seeder + permission matrix); 3 new test classes; navbar
relabel + active state

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | How |
|-----------|--------|-----|
| I. Bounded module ownership | ✅ | Everything lands in Ruby — migration, models, controller, request, views, strings, seeders, routes; the consumed entities (`lc_contacts` read via `document.applicant.contact`) are reached through Eloquent relations, exactly the pattern every Ruby page already uses; no other module is touched (a first: no Sapphire/Common/Common-migration edits at all) |
| II. Business Blade over generic Vue | ✅ | Business markup in `ruby::credentials` + `ruby::modals.credential-form` + `ruby::actions.credentials`; generic components (`vue-datatable`, `dt-filter`, `vue-form`, `vue-field` incl. its `file` type, select2, daterangepicker, bootbox) reused unchanged; row rendering and the manage-action wiring live in the page bundle (`credentials.js`) |
| III. Lava-first | ✅ | No new shared entity — credentials and credential types are an HR concept owned by Ruby; the document entity already lives in Ruby; no Lava changes |
| IV. Tenant isolation & Sapphire auth | ✅ | Routes inside the module's tenancy + `auth` + `can:ruby` group; write/delete routes behind `can:manage-credentials`; the two-tier scope is pure tenant-scoped query logic; the types seeder and permission re-seed run per tenant through the established `tenants:seed` command; the fixed types carry no tenant-specific data to leak |
| V. Schema as contract | ✅ | This feature *creates* schema by explicit user direction (the r_documents extension design) — shipped as one Ruby migration in the owning module with the three models added in the same change; `r_documents` itself is consumed exactly as-is (title, filename, applicant_id) |
| VI. Simplicity / YAGNI | ✅ | One form (no request/approval workflow — the HR holder is the recorder); the two-tier scope inlined in the controller (single consumer — no shared helper); no notifications, no balances, no types-management UI, no new generic components; the one added abstraction layer (the types table) is user-mandated and immediately consumed |

## Project Structure

### Documentation (this feature)

```text
specs/006-credentials-page/
├── spec.md                        # requirements (3 clarify decisions)
├── checklists/requirements.md     # 16/16
├── plan.md                        # this file
├── research.md                    # deduction + pattern decisions
├── data-model.md                  # new schema, rules, derived statuses
├── quickstart.md                  # manual + automated verification
└── tasks.md                       # /speckit.tasks output
```

### Source Code (repository root)

```text
Modules/Ruby/
├── App/Http/Controllers/CredentialController.php   # NEW — index, data (scoped feed),
│                                                    #     create/update, delete
├── App/Http/Requests/CredentialRecordRequest.php   # NEW — record/edit rules + messages
├── App/Models/Credential.php                       # NEW — extension model ($incrementing=false)
├── App/Models/CredentialType.php                   # NEW — Translatable seeded types
├── App/Models/CredentialTypeLocale.php             # NEW — locale rows
├── App/Models/Document.php                         # EDIT — credential() hasOne (1:1 reverse)
├── Database/migrations/2026_12_17_000001_create_credentials_tables.php  # NEW — 3 tables
├── Database/Seeders/CredentialTypeSeeder.php       # NEW — idempotent fixed four (EN/AR)
├── Database/Seeders/PermissionSeeder.php           # EDIT — manage-credentials + grants
├── routes/routes.php                               # +credentials group
└── resources/
    ├── views/credentials.blade.php                 # NEW — scoped list + filters
    ├── views/components/modals/credential-form.blade.php  # NEW — record/edit modal
    ├── views/actions/credentials.blade.php         # NEW — row actions (download; @can edit/delete)
    ├── views/master.blade.php                      # relabel Visas→Credentials + active state
    └── lang/{en,ar}/credentials.php                # NEW — page strings
    └── lang/{en,ar}/words.php                      # EDIT — visas→credentials

resources/js/ruby/credentials.js                    # NEW — page bundle (Vite auto-discovers)

tests/Feature/Ruby/
├── CredentialPageTest.php                          # list, filters, two tiers, gating
├── CredentialLifecycleTest.php                     # record/edit/delete/download, statuses
└── CredentialTypeTest.php                          # seeder idempotency + fixed-set shape
```

**Structure Decision**: identical to the leaves page shape (controller + request + view +
modal + page bundle + lang pair + seeder edits), minus the workflow routes and the
second (self-service) modal, plus the one migration and the two extra models the new
entity needs. No new generic components, no Core-app touches, no other-module edits.

## Complexity Tracking

No constitution violations. (Rejected alternatives: reusing
`ContactVisibility::ids` — it unions managed departments, which the user explicitly
excluded; a `withdrawn`-style stored status — statuses are derived from dates and
storing them invites drift; a separate credential-download route — the existing
`ruby::documents.download` route already serves the stored files and the scoped feed
governs which rows expose their URL; a `system` boolean on types — one nullable unique
`key` column covers protection, tests and badge colors with less machinery; ordering by
the derived status column — yajra would order by a non-stored column and 500, so the
status column is non-orderable by design.)

## Milestones

**M0 — Schema and seeds (foundational)**: the migration (types, type locales,
credentials); `CredentialType`/`CredentialTypeLocale`/`Credential` models;
`Document::credential()`; `CredentialTypeSeeder` (idempotent fixed four, EN/AR);
`manage-credentials` in `PermissionSeeder`; lang catalogs + word relabel;
`CredentialTypeTest`.

**M1 — The scoped record list (P1)**: routes + `CredentialController` index/data with
the two-tier scope and filters; `credentials.blade.php` + `credentials.js` + actions
partial; navbar relabel + active state; `CredentialPageTest`.

**M2 — Record (P2)**: `CredentialRecordRequest` + `postCreateOrUpdate` create path
(store file → transactional document + credential) + `credential-form` modal + JS
wiring; lifecycle tests for the create paths.

**M3 — Maintain the history (P3)**: edit path (metadata, optional file replacement,
status re-derivation), guarded delete (document cascade + file removal), download
action from the row; lifecycle tests.

**M4 — Self-view and guarantees (P4)**: tier tests for plain members and
department-managers-without-permission; fixed-set protection assertions; full suite +
Pint; bilingual/RTL e2e pass; spec status flip.

## Testing Strategy

- **Feature tests** (`StaffTestCase` harness; types seeded ad-hoc per test via the
  seeder, like `makeDegree()`): list renders all columns newest-start-first; each
  filter alone and combined (member, type, status incl. expiring-soon) narrows exactly
  within scope; the two tiers see exactly own (members and department managers without
  the permission) or organization-wide (manage holders), and the member filter never
  surfaces out-of-scope rows; records of deactivated members stay listed with names;
  never-expires rows read current with the indicator; status derives correctly
  (upcoming/current/expiring/expired) across record and edit; record stores the file,
  the document and the credential as one unit (upload via `sampleDocument()`,
  `Storage::assertExists`); inverted ranges and missing fields refuse with localized
  422s; edit preserves the file unless replaced and re-derives status; delete removes
  credential + document + stored file while a plain document of the same member
  survives; the row's download URL streams the stored file; unauthorized POSTs to
  manage routes return 403 while the list stays open to every module user; Arabic
  validation messages localize.
- **Type guarantees** (`CredentialTypeTest`): the seeder creates exactly the four fixed
  keyed types with EN/AR names, is re-runnable without duplicates, and no route exists
  that mutates them (the protection is structural — no surface).
- **Manual/e2e**: quickstart.md flow on the dockerized LEMP + Orca browser (EN + AR/RTL
  walk, the two tiers, mixed-direction names).
- **Regression guards**: full suite green; Pint clean on touched files.

## Rollout

Single stacked PR (`006-credentials-page` → `main`). Deploy: `composer install` (no new
deps), `npm run production`, then for each existing tenant:

```bash
php artisan module:tenants-migrate --tenants=<key>   # creates the 3 tables
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\CredentialTypeSeeder" --tenants=<key>
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<key>
```

Both seeders are idempotent (`firstOrCreate`/`updateOrCreate` on stable keys), so
re-running is safe. No data backfill — existing plain documents stay plain; the
credentials list starts empty and fills as HR records. The navbar relabel replaces the
dead "Visas" link with "Credentials" (user decision, 2026-12-17).
