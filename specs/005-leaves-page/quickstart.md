# Quickstart: Personnel Leaves Page

**Feature**: 005-leaves-page | **Date**: 2026-12-09

## Prerequisites

```bash
composer install && npm install && npm run development
php artisan module:tenants-migrate --tenants=<key>   # applies the unique account-link index
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<key>
# ^ grants manage-leaves to general-manager / hr-manager / hr-assistant (idempotent)
```

Sign in at `/r/login` with: an HR-manager account (manage rights), a department-manager
account (e.g. team-lead managing a department), and a plain employee account
(own-records tier).

## Manual verification flow

1. **Scoped list (US1)**: open Personnel → Leaves (the formerly dead navbar link — now
   active-styled). Rows render member, type, status, start, end — newest start first.
   As HR you see the whole organization; as a department manager you see your own plus
   your departments' members; as an employee only your own records. Filter by type
   alone, by status alone, by member name alone, by date range, then combined; "Clear
   Filters" restores your full scope; the name filter never surfaces out-of-scope
   members. Records of deactivated members stay listed (in scope). The empty state
   renders for an employee with no records.
2. **Request (US2)**: as the employee, request a leave (pick type, start, end) — the
   row appears immediately as pending; you are recorded as the member (no member field
   in the form). Try an inverted range, and an overlap with your own pending/approved
   leave — both refused with field-level errors in the active language; an overlap with
   only a *rejected* leave is accepted. Requesting retroactive or same-day dates works.
3. **Withdraw (US2)**: withdraw your pending request — gone in one action, no
   confirmation. A decided (approved/rejected) own record shows no withdraw control.
4. **Decide, record, correct (US3)**: as HR, approve one pending request (status flips
   instantly), reject another, then re-approve the rejected one (decisions are
   revisable). Record a leave directly for an active member — stored as approved. Edit
   a record's member/type/dates — status and creation date stay unchanged. Delete a
   record — bootbox confirmation, then gone. As the employee, none of these controls
   render and direct POSTs to the manage routes are refused (403).
5. **Retention (US4)**: record a leave for a member, then attempt permanent removal of
   that member — refused, deactivation offered, the leave stays listed. Open that
   member's profile: the recent-leaves timeline shows the approved leaves, with the
   amber "today, on leave" entry for a leave covering today, agreeing with the page.
6. **Cross-page visibility (US5)**: open Personnel → Notices and Personnel → Attendance
   with the same three accounts — the same tiers apply (notices: own = issued or
   concerning you; attendance: your own punches; HR sees all; the attendance export
   follows the scoped feed). Everything else on those pages behaves as before.
7. **Bilingual/RTL**: switch to العربية — the whole page mirrors and renders Arabic
   (labels, type/status colors, empty state, validation errors); mixed-direction names
   stay readable. Switch back — English unchanged.

## Automated tests

```bash
php artisan test tests/Feature/Ruby/LeavePageTest.php       # list, filters, scoping tiers
php artisan test tests/Feature/Ruby/LeaveLifecycleTest.php  # request/withdraw/decide/record/edit/delete
php artisan test tests/Feature/Ruby/VisibilityScopeTest.php # notices + attendance retrofit
php artisan test tests/Feature/Ruby/AccountContractTest.php # account-contract refusals (FR-020)
php artisan test                                             # full suite green (incl. updated classes)
```
