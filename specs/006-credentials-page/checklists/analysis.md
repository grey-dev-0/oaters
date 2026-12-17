# Pre-Implementation Analysis: Staff Credentials (Visas & Residencies)

**Feature**: 006-credentials-page | **Date**: 2026-12-17 | **Scope**: cross-check of
spec.md ↔ plan.md ↔ tasks.md ↔ the live codebase, before implementation.

## Verification results (what was checked and passed)

| Check | Result |
|-------|--------|
| FR coverage (FR-001–FR-015) | ✅ every requirement maps to at least one task (T006–T008 page/route, T007/T012 scope+feed, T013–T019 writes, T022 fixed-set guarantees) |
| Success criteria (SC-001–SC-007) | ✅ mapped (T012 filters, T012/T007 SC-003, T005+T024 SC-004, T021 SC-005/SC-006, T023 SC-007) |
| User stories & acceptance scenarios (4 / 24) | ✅ all covered; US4's read-only own-view and filter-no-leak cases live in T012 |
| Spec edge cases (10) | ⚠️ 8 covered; 2 test gaps → findings C1/C4 |
| Constitution principles I–VI | ✅ no violations; notably this feature touches Ruby only (no cross-module edits); Principle III verified — no Lava equivalent of credentials exists (documents already Ruby's) |
| Referenced codebase patterns | ✅ `scopeActiveRecruit` (Contact:194), `vue-field type="file"` + `vue-form hasFiles` multipart, `setAppends(['download_url'])` profile pattern, `sampleDocument()` + `Storage::fake('local')` harness helper, `ContactRequest` documents store/removal flow, `tenants:seed --class`, bootbox/toast/draw loop, `:values` select filters, `Route::is` active-state list |
| Relation-column ordering (the design's riskiest mechanic) | ✅ verified **empirically on the live leaves feed**: yajra's Eloquent engine auto-joins eager-loaded relations for ordering (`EloquentDataTable::resolveRelationColumn` → `joinEagerLoadedColumn`, BelongsTo case handled) — ordering by `contact.name` returns 200 with correct alphabetical asc/desc; the 3-hop `document.applicant.contact.name` chain resolves the same way. Consequence encoded in the plan: the derived `status` column is non-orderable (an appended attribute is not a stored column) |
| Relabel blast radius | ✅ `ruby::words.visas` has exactly one consumer (the dead nav item) + the `Route::is` list — both handled by T005/T008; no other visa vocabulary exists in code |
| Retention rule (FR-015) | ✅ `ContactController::hasHistory()` already counts documents — inherited, only regression-guarded (T021) |
| Permission distribution (FR-012) | ✅ the PermissionSeeder matrix mirrors manage-notices/manage-leaves exactly (GM/HR-manager/HR-assistant in; financial-manager/accountant excluded via `whereNotIn`; director/team-lead/employee read tier) |
| Suite baseline | ✅ 133 passing at 3966bd8 (PR #7 merge); T023 expects 133 + new classes |

## Findings

### A1 — Feature branch was cut from stale local main (fixed in-session)

**Severity**: HIGH (if unfixed) → **resolved**: local `main` sat at 97ddebe (the PR #6
merge) while `origin/main` had advanced to 3966bd8 (PR #7 — the datatable alignment
fix). `006-credentials-page` was therefore missing PR #7's changes, and a PR from it
would have shown a diff reverting the alignment fix. Caught during this analysis and
remediated immediately: the branch had zero commits, so its pointer was reset to
`origin/main` (`git reset --hard origin/main` → 3966bd8); untracked spec files were
unaffected. **No residual action.** (Lesson for the session: `git fetch/pull` after a
remote merge before cutting the next feature branch.)

### C1 — Two spec edge cases lack test coverage tasks

**Severity**: MEDIUM (test-coverage gap). The spec's edge cases "a renewal overlaps
the old credential (same member, same type, both covering today) → both listed as
current; no uniqueness enforced" and "same-day start/end (one-day validity) → valid"
encode deliberate YAGNI decisions, but no task asserts them — a future "helpful"
uniqueness constraint or a same-day boundary regression would pass unnoticed.
**Suggested remediation**: extend T017 (CredentialLifecycleTest) with both cases:
record two overlapping same-type credentials (both store, both read current) and one
same-day credential (stored, reads current).

### C2 — The type filter/column key is implied but not pinned in the tasks

**Severity**: MEDIUM (drift risk during implementation). Leaves' precedent names the
filter and column `type` (a real column there). For credentials the stored column is
`credential_type_id`; the `dt-filter` and `dt-column` must share that exact key for
the F-104-guarded filter binding (`columns.{name}.search.value`) to reach the
controller's `whereIn`. An implementer following the leaves shape literally could
name it `type` — not a column on `r_credentials` — and the filter would silently
misbind. **Suggested remediation**: pin the key in T009's blade task: `dt-filter
name="credential_type_id"` + `dt-column name="credential_type_id"` (as T007's filter
logic already assumes).

### C3 — `download_url` serialization mechanism is ambiguous in T007

**Severity**: LOW (mechanism choice, but with a blast-radius fork). T007 says "each
row's document `setAppends(['download_url'])`" without naming the mechanism. Adding
`download_url` to `Document::$appends` globally would change **every** serialization
of the model (the profile already appends it manually — harmless duplication — but
any future central-context serialization would attempt route generation for a
tenant-scoped route and throw). The scoped, precedented mechanism is a per-feed
`editColumn` (the profile's `setAppends` applied only where the feed serializes
rows). **Suggested remediation**: note in T007 that the append is applied per-row via
the feed (editColumn), not via `Document::$appends`.

### C4 — No assertion that plain documents never appear in the credentials feed

**Severity**: LOW (negative-boundary test gap). FR-007's "plain documents MUST NOT
appear on this page" is structural (the feed is credential-based), but no test pins
the boundary: a future refactor of the feed toward the documents table would regress
it silently. **Suggested remediation**: one extra assertion in T012 — seed a plain
document (no credential) for an in-scope member and assert the feed returns no row
for it.

## Constitution re-check (post-design)

| Principle | Status |
|-----------|--------|
| I. Bounded ownership | ✅ all-Ruby change set; no other module touched |
| II. Business Blade over generic Vue | ✅ page/modal/actions in Ruby Blade; generic components untouched |
| III. Lava-first | ✅ no Lava equivalent of credentials; no Lava changes |
| IV. Tenant isolation & Sapphire auth | ✅ tenancy middlewares inherited; `can:` gates; per-tenant seeders idempotent |
| V. Schema as contract | ✅ new schema is user-directed, ships as Ruby migration + models in one change; existing tables consumed as-is |
| VI. Simplicity / YAGNI | ✅ one form, inline two-tier scope, no notifications/types-UI/balances; the `key` column is justified three ways (research.md) |

## Outcome

**4 findings**: A1 (HIGH, resolved in-session — branch base reset to `origin/main`),
C1 (MEDIUM), C2 (MEDIUM), C3 (LOW), C4 (LOW). Nothing blocking.

**Amended (user decision, 2026-12-17)**: C1–C4 are folded into the task set —
T007 pins the per-row `download_url` editColumn mechanism (C3), T009 pins the
`credential_type_id` filter/column key (C2), T012 asserts the plain-document
negative boundary (C4), and T017 asserts the overlap-allowed and same-day edge
cases (C1). With the amendments, acceptance-test coverage matches the spec
one-to-one and the task set is ready for `/speckit.implement`.
