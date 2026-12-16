# Development handoff

**16 December 2026 · Dashboard access and staff management**

Review `feature/admin-auth` against `development`. The pre-split snapshot is on `backup/pre-admin-auth-split-9b2c7dd`. Follow the [branching strategy](../STANDARDS.md#8-git-branching-strategy) for subsequent modules. See the [setup guide](../README.md) for the current endpoints and local configuration. The module documents describe the approved target. Only the features listed below are implemented.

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
- Dashboard login, read-only profile and logout use first-party Sanctum sessions. A disabled or unassigned user loses access on the next protected request. A password change preserves only the rotated current session. A reset requires a fresh login.
- Forgot password, email OTP and password reset use one protected digest per account. SMTP runs outside the transaction after the response. Failures remove only the matching issuance.
- Use transactional Eloquent model updates for staff edits. Password changes and deactivation automatically revoke stored sessions, personal access tokens and pending codes. Email changes clear pending codes. Bulk updates bypass these checks.

| Verification on PHP 8.2.32 | Result |
| --- | --- |
| In-memory SQLite | 43 tests passed, 343 assertions |
| MySQL 8.4.13, disposable database | 43 tests passed, 343 assertions |
| Migrations, two seeder runs and rollback | Passed on MySQL |
| Clean install from composer.lock | Passed, including config, route and view cache builds |
| HTTP session smoke test | Missing CSRF token returned 419. Login and profile returned 200, logout returned 204 and subsequent profile access returned 401. |
| Password change over HTTP | The current browser stayed signed in. The second browser lost access. |
| Concurrent OTP reset on MySQL | Two PHP servers received the same code with different passwords. One returned 204 and one returned 422. Both old sessions lost access and only the winning password worked. |
| Local SMTP capture | A six-digit code arrived. The same acknowledgment was returned for unknown, disabled and enabled staff. Delaying SMTP by one second did not hold up the client response. |
| Composer validation, platform check and Pint | Passed |

Boost MCP returned version-specific documentation and the staff schema. This Boost release did not expose Application Info. Use Artisan and Composer for the installed versions.

## Next work

1. Review the auth pull request before merging into `development`. Configure the selected SMTP provider and test response timing in the deployed environment before enabling live recovery.
2. Start `0001-feature/user-management` from the updated `development` after integration. Implement the staff management endpoints, including transactional single-role assignment, search, pagination, validated avatar uploads and the role selector. Exercise last-admin changes concurrently on MySQL.
3. Preserve the deferred permission decision. Confirm actual grants before enabling management actions. The current seeder intentionally leaves grants untouched.
4. Confirm the dashboard and API domains and verify real React integration. Production deployment and live email delivery have not been performed.
