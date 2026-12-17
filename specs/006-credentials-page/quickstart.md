# Quickstart: Staff Credentials (Visas & Residencies)

**Feature**: 006-credentials-page | **Date**: 2026-12-17

## Prerequisites

```bash
composer install && npm install && npm run production
php artisan module:tenants-migrate --tenants=<key>   # creates the 3 credential tables
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\CredentialTypeSeeder" --tenants=<key>
# ^ seeds the four fixed types (visa / civil-id / driving-license / educational-certificate) — idempotent
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<key>
# ^ grants manage-credentials to general-manager / hr-manager / hr-assistant — idempotent
```

Sign in at `/r/login` with: an HR-manager account (manage rights), a department-manager
account without the manage permission (own-records tier — the deliberate no-department-
tier case), and a plain employee account (own-records tier).

## Manual verification flow

1. **Scoped list (US1)**: open Personnel → Credentials (the formerly dead "Visas"
   navbar link — now labeled Credentials and active-styled). Rows render member, type
   (localized badge), document title, start date, end date (or the never-expires
   indicator) and status — newest start first. As HR you see the whole organization;
   as a department manager without the permission you see **only your own**
   credentials (no department tier — the deliberate difference from leaves/notices/
   attendance); as an employee only your own. Filter by member name alone, by type
   alone, by status alone (upcoming / current / expiring soon / expired), then
   combined; "Clear Filters" restores your full scope; the name filter never surfaces
   out-of-scope members. Credentials of deactivated members stay listed (in scope).
   The empty state renders for a member with no credentials.
2. **Statuses (US1)**: verify a future-dated row reads upcoming, a covering-today row
   reads current (text-warning "expiring soon" when its end date is within 30 days), a
   past-dated row reads expired, and a certificate recorded without an end date reads
   current with the never-expires indication.
3. **Record (US2)**: as HR, record a credential — pick the member, the type, the
   document title, upload the file, set start and (optionally) end dates. The row
   appears immediately with its status. Try an inverted range (end before start) and
   a missing file/title — both refused with field-level errors in the active language.
   A record without an end date stores as never-expiring. As the employee, no record
   control renders and direct POSTs to the manage routes are refused (403).
4. **Maintain the history (US3)**: as HR, edit a credential — change the type, title
   or dates (the row's status re-derives after the save), reassign it to a different
   active member (the file follows its document), or replace the document file (the
   original is preserved on metadata-only edits). Download a credential's document
   from the list — the stored file streams. Delete a credential — bootbox
   confirmation, then the credential, its document and the stored file are all gone;
   a plain document of the same member (uploaded through the staff form) is
   untouched. As the employee, only the download action renders on your own rows.
5. **Member self-view (US4)**: as the employee, open the page — exactly your own
   credentials, read-only (download allowed, everything else absent); searching a
   colleague's name in the member filter returns nothing.
6. **Retention (FR-015)**: record a credential for a member, then attempt permanent
   removal of that member — refused (documents count in the retention rule),
   deactivation offered, the credential stays listed in scope.
7. **Bilingual/RTL**: switch to العربية — the page mirrors and renders Arabic
   (labels, type names, statuses, empty state, validation errors; the navbar word is
   المستندات الرسمية); mixed-direction member names stay readable. Switch back —
   English unchanged.

## Automated tests

```bash
php artisan test tests/Feature/Ruby/CredentialPageTest.php       # list, filters, two tiers
php artisan test tests/Feature/Ruby/CredentialLifecycleTest.php  # record/edit/delete/download
php artisan test tests/Feature/Ruby/CredentialTypeTest.php       # seeder shape + idempotency
php artisan test                                                 # full suite green
```
