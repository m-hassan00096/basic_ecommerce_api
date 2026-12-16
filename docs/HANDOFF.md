# Development handoff

**16 December 2026 · Dashboard access and staff management**

Work on `development`. The repository currently contains standards and design documents. Laravel, Boost and the Spatie packages have not been installed. Migrations, endpoints, seeders and automated tests remain to be written. No application tests have run.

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

## Next work

1. Initialize Laravel 12 on `development`, preserve the documentation and configure Laravel Boost as a development dependency.
2. Verify compatible PHP and package versions. Confirm the dashboard and API domains for Sanctum and the email provider for OTP delivery.
3. Implement the staff schema and one-role assignment, followed by authentication, recovery, user management and the read-only role selector. Determine the actual grants before deploying access controls. Keep application Jobs, Events and Listeners outside the initial implementation.
4. Convert each acceptance checklist into tests. Exercise simultaneous OTP submissions and last-admin changes against MySQL. Check request and response casing, localized errors, permissions, session invalidation and query counts.
5. Update the PRD and this handoff with the changes and actual test results at the end of each stage.
