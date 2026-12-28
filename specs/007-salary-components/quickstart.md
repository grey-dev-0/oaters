# Quickstart: Payroll Salary Components

**Feature**: 007-salary-components | **Date**: 2026-12-26

## Prerequisites

```bash
composer install && npm install && npm run production
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<id>
# ^ grants manage-payroll-components to general-manager / financial-manager /
#   accountant (idempotent). No migration — the payroll schema is already live.
```

Sign in at `/r/login` with: a financial-manager or accountant account (the
payroll-domain manage tier), an HR-manager account (view tier — sees the page,
no manage actions), and a plain employee account (refused the page).

## Manual verification flow

1. **The list (US1)**: open Payroll → Components (the formerly dead navbar
   link — now active-styled). Rows render the definition's title in the
   active language, its type as a colored localized label (Basic, Allowance
   or Incentive) and the usage count, ordered by type then title. As the
   financial manager you see the page; as an HR manager you see it too but
   without manage actions; as an employee the page is refused. The empty
   state renders on a fresh tenant (the vocabulary starts empty by design).
2. **Record (US2)**: as the financial manager, record a definition — pick the
   type, give the English and Arabic titles, submit. The row appears
   immediately. Try one missing the type, the English title or the Arabic
   title — each refused with a field-level error in the active language.
   Record an exact duplicate (same type, same title in either language) —
   refused; the same title under a different type — accepted.
3. **Edit (US3)**: edit a definition — change the type or either title; the
   row re-renders with the change (the modal prefills both language titles).
4. **Delete and the guard (US4)**: delete an unreferenced definition — bootbox
   confirmation, then gone. Attempt to delete a definition referenced by a
   salary composition (or a payment) — refused with the usage explained and
   the definition (and its compositions) intact. (On a fresh tenant with no
   salaries, the guard's refusal needs a composed salary — the automated
   tests cover it; the manual check can use any seeded composition.)
5. **Bilingual/RTL**: switch to العربية — the page mirrors and renders
   Arabic (labels, type labels أساسي/بدل/حافز, the active-locale titles,
   empty state, validation errors); mixed-direction titles stay readable.
   The form's two title fields are explicitly English/Arabic in both
   languages. Switch back — English unchanged.

## Automated tests

```bash
php artisan test tests/Feature/Ruby/ComponentPageTest.php       # list, filter, usage, gates
php artisan test tests/Feature/Ruby/ComponentLifecycleTest.php  # create/edit/delete, duplicate, guard
php artisan test                                               # full suite green
```
