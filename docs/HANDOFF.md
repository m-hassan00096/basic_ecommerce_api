# Development handoff

**16 December 2026 · Dashboard access and staff management**

Work on `development`. The repository currently contains standards and design documents. Laravel, Boost and the Spatie packages have not been installed. Migrations, endpoints, seeders and automated tests remain to be written. No application tests have run.

## Start here

1. Read [STANDARDS.md](../STANDARDS.md) for the Laravel 12 and Laravel Boost workflow, controller rules, API conventions and testing expectations.
2. Read [PRD.md](PRD.md) for approved business requirements and the separate list of design proposals.
3. Review [Dashboard authentication](modules/ADMIN_AUTH.md), [User management](modules/USER_MANAGEMENT.md) and [Roles and permissions](modules/ROLES_PERMISSIONS.md). Each includes its proposed schema or relationships, endpoint contract or access checks, and test scenarios.

## Decisions that supersede earlier suggestions

- Keep the two roles `admin` and `employee`. Do not introduce a separate super-admin role. Apply last-active-admin safeguards to `admin`.
- The seeder defines the role catalog and grants. Assigning a seeded role on a staff form is in scope. Editing the roles or their grants in the dashboard is deferred.
- The owner explicitly postponed defining employee privileges. Preserve that decision. The example permission keys are proposals only.
- Use `status` for activation, with no deletion endpoint. Use `alias_name` for both role and permission display text and map it to `aliasName` in the API.
- Use email OTP for password recovery. Keep dashboard recovery separate from client recovery.
- The table shows four data columns. Keep the avatar in the user form and detail design. Phone and last-login are outside the current field list.

## Next work

1. Review status encoding, optional avatar, recovery timings, profile editing and the proposed API payloads. Continue design without forcing an employee permission decision.
2. At project setup, preserve these files. Initialize Laravel 12 and configure Boost as a development tool. Confirm the PHP and package versions and the frontend domains before choosing Sanctum session settings.
3. Implement the staff schema and one-role assignment, followed by authentication, recovery, user management and the read-only role selector. Determine the actual grants before deploying access controls. Keep application Jobs, Events and Listeners outside the initial implementation.
4. Convert each acceptance checklist into tests. Exercise simultaneous OTP submissions and last-admin changes against MySQL. Check request and response casing, localized errors, permissions, session invalidation and query counts.
5. Update the PRD and this handoff with the changes and actual test results at the end of each stage.
