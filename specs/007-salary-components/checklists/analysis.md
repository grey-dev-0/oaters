# Pre-Implementation Analysis: Payroll Salary Components

**Feature**: 007-salary-components | **Date**: 2026-12-26 | **Scope**: cross-check of
spec.md ↔ plan.md ↔ tasks.md ↔ the live codebase, before implementation.

## Verification results (what was checked and passed)

| Check | Result |
|-------|--------|
| FR coverage (FR-001–FR-011) | ✅ every requirement maps to tasks (T005/T007/T011 page+gate, T006/T008 feed, T012–T016 writes + guard, T003 permission, T004/T019 localization) |
| Success criteria (SC-001–SC-005) | ✅ mapped (T011 SC-002, T017 SC-003, T004+T019 SC-004, T018 SC-005) |
| User stories & acceptance scenarios (3 / 15) | ✅ all covered incl. the view-tier-vs-manage-tier and empty-state cases |
| Spec edge cases (7) | ✅ all covered (one-language refusal, cross-type same-title acceptance, edit collision, cancelled delete, live guard, Arabic rendering, empty vocabulary) |
| Constitution principles I–VI | ✅ no violations; all-Ruby change set; schema consumed as-is with **zero migration** (verified live); dead references dropped per VI on the fully-completed models |
| Referenced codebase patterns | ✅ departments CRUD anatomy (controller, request+handle, two-language form `en[name]`/`ar[name]`, edit-fetch prefill, feed with locale-filtered translations + `withCount`), leaves type-filter/labels shape, `common::words.english/arabic` labels, `view-payroll` present in the permission matrix, nested route-group middleware supported, `components.blade.php` coexists with the `views/components/` directory without view-resolution conflicts (file vs. directory names differ) |
| Permission matrix mechanics (the inverse distribution) | ✅ traced against the seeder: GM/financial-manager/accountant receive it (finance exclusion lists must not mention it — automatic); hr-manager/hr-assistant gain explicit `whereNotIn` exclusions; director/team-lead/employee unaffected |
| Branch base | ✅ cut from synced `main` (PR #8's merge included) — the 006 stale-base lesson applied |

## Findings

### C1 — The Vite manifest build prerequisite is missing from the page-test task

**Severity**: MEDIUM (known, deterministic test failure). The page tests (T011)
render `r/components`, which loads `resources/js/ruby/components.js` through the
Vite manifest — the manifest currently has no `components.js` entry (verified:
`credentials.js` present, `components.js` absent), so the tests fail with
"Unable to locate file in Vite manifest" until `npm run development` runs. This
is the exact failure the 006 implementation hit and fixed reactively.
**Suggested remediation**: note the build step in T011 — run
`npm run development` once before the page tests (and before T019's walk).

### C2 — Dead factory references survive on the minimally-completed models

**Severity**: LOW (consistency gap). T001 drops the dead `HasFactory`/
`newFactory` references from `PayrollComponent`/`PayrollComponentLocale`
(the referenced factory classes exist nowhere — Constitution VI), but T002's
minimal completions of `SalaryComponent`/`PaymentComponent` leave theirs in
place (verified present on both models). The same dead-reference cleanup
should apply to all four models this feature touches.
**Suggested remediation**: extend T002 to drop the dead references on both
models, matching T001.

## Constitution re-check (post-design)

| Principle | Status |
|-----------|--------|
| I. Bounded ownership | ✅ all-Ruby change set |
| II. Business Blade over generic Vue | ✅ page/modal/actions in Ruby Blade; generic components untouched |
| III. Lava-first | ✅ payroll components are a Ruby concept; no Lava changes |
| IV. Tenant isolation & Sapphire auth | ✅ tenancy middlewares; first `view-payroll` enforcement; `can:` gates; idempotent per-tenant permission seeding; first-class reassignable permission |
| V. Schema as contract | ✅ schema verified live and consumed exactly as designed — no migration |
| VI. Simplicity / YAGNI | ✅ one form, no workflow, no seeding, no factory speculation (with C2 closing the last inconsistency) |

## Outcome

**2 findings**: C1 (MEDIUM — the Vite build prerequisite for the page tests),
C2 (LOW — dead factory references on the two minimally-completed models).
Nothing blocking.

**Amended (user decision, 2026-12-27)**: both findings are folded into the
task set — T011 pins the `npm run development` build step before the page
tests (C1), and T002 drops the dead factory references on
`SalaryComponent`/`PaymentComponent` (C2, matching T001's Constitution VI
cleanup). With the amendments, acceptance-test coverage matches the spec
one-to-one and the task set is ready for `/speckit.implement`.
