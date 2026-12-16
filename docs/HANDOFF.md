# Development handoff

**16 December 2026 · Dashboard access and staff management**

Use `development` as the integration branch. Work on `feature/admin-auth` for staff authentication. See the [setup guide](../README.md) for the current endpoints and local configuration. The module documents describe the approved target. Only the features listed below are implemented.

## Start here

1. Read [STANDARDS.md](../STANDARDS.md) for the Laravel 12 and Laravel Boost workflow, controller rules, API conventions and testing expectations.
2. Read [PRD.md](PRD.md) for approved requirements and the deferred permission matrix.
3. Review [Dashboard authentication](modules/ADMIN_AUTH.md), [User management](modules/USER_MANAGEMENT.md) and [Roles and permissions](modules/ROLES_PERMISSIONS.md). These files define the data model, routing contracts, access checks and acceptance scenarios.

## Approved scope

- Keep the two roles `admin` and `employee`. Do not introduce a separate super-admin role. Apply last-active-admin safeguards to `admin`.
- The seeder defines the role catalog and grants. Assigning a seeded role on a staff form is in scope. Editing the roles or their grants in the dashboard is deferred.
- The owner explicitly postponed defining employee privileges. Preserve that decision. The example permission keys are proposals only.
- Keep `GET /api/admin/auth/me` read-only. Omit the profile update route and dashboard edit controls. Keep `PUT /api/admin/auth/password` for password changes.
- Use `PUT /api/admin/users/{user}` for staff edits. Register `update` explicitly outside the API resource so general edits cannot also use PATCH. Keep `PATCH /api/admin/users/{user}/status` for status changes.
- Use `status` for activation (`0` inactive and `1` active), with no deletion endpoint. Prevent self-deactivation, self-promotion and loss of the last active admin. Use `alias_name` for both role and permission display text and map it to `aliasName` in the API.
- Use a 6-digit email OTP for password recovery. It expires after 5 minutes, permits a resend after 60 seconds and becomes invalid after 5 incorrect attempts. Keep dashboard recovery separate from client recovery.
- The table shows four data columns. The avatar is optional on the user form and visible on detail. Preserve it when omitted on update. Phone and last-login are outside the current field list.

## Implemented and verified

- Laravel 12.77.0, Sanctum 4.5.0, Spatie Permission 6.25.0, Spatie Query Builder 6.4.4 and development-only Boost 2.11.1. Composer resolves dependencies for PHP 8.2.
- Centralized API responses, camelCase pagination, exception rendering, localized English messages, separate admin and storefront route files, and a JSON health check. The storefront group is empty.
- Staff schema, password hashing, status enum, unique email, optional avatar, database sessions and one role per model. Both Spatie tables have aliases. Repeated seeding preserves assignments and grants. No default staff user or business grants.

## Verification

All 9 foundation tests passed with 36 assertions on both SQLite and MySQL 8.4.13. Migration, repeat seeding and rollback passed on MySQL. The suite covers JSON responses, error handling, pagination, staff data constraints, status codes and repeatable role seeding. Only the JSON health route is registered under `/api`. Sanctum remains available for future first-party sessions.

## Next work

1. Complete dashboard authentication on `feature/admin-auth`. Keep session and recovery tests with the implementation. Integrate through a reviewed pull request.
2. Start `feature/user-management` from the updated integration branch after authentication lands. Exercise role assignment, activation and last-admin protections against MySQL.
3. Keep role grants deferred until the owner defines the actual permissions.
