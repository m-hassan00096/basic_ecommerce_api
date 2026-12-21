# Development handoff

**21 December 2026 · One online store and one dashboard**

## Branch history

| Work | Branch | Status |
| --- | --- | --- |
| Dashboard authentication | `feature/admin-auth` | [PR #1](https://github.com/m-hassan00096/basic_ecommerce_api/pull/1) merged into `development` at `c76006d` |
| Staff management | `0001-feature/user-management` | [PR #2](https://github.com/m-hassan00096/basic_ecommerce_api/pull/2) merged into `development` at `8a69d87` |
| Clients and delivery addresses | `0002-feature/clients` | [PR #3](https://github.com/m-hassan00096/basic_ecommerce_api/pull/3) merged into `development` at `1149857` |
| Categories and subcategories | `0003-feature/categories` | [PR #4](https://github.com/m-hassan00096/basic_ecommerce_api/pull/4) merged into `development` at `9e4b204` |
| Products and variants | `0004-feature/products-and-variants` | [Requirements discussion](modules/PRODUCTS.md) based on `9e4b204`. Documentation only. |

The next prefix is `0005-` as of this revision. Recheck branches and pull requests before using it. Follow the [branching strategy](../STANDARDS.md#8-git-branching-strategy). The pre-split snapshot is on `backup/pre-admin-auth-split-9b2c7dd`.

## Current scope

Build for one Next.js store, one React dashboard and one Laravel 12 backend. Use a single customer directory, catalog, inventory and order flow. Keep customer identity independent from staff access.

Start with the [product requirements](modules/PRODUCTS.md#confirmed-requirements) and [operating rules](modules/PRODUCTS.md#confirmed-operating-rules). Tracking is a product choice. Keep balances, thresholds and movement history per variant. Manage variants through separate APIs and preserve their identities. Price and cost inherit independently. Staff choose which variants inherit a price change. Several variants may use the same product photo. Brand lifecycle rules are agreed. Defer discounts and switching tracked products to untracked.

Review [reusable options](modules/PRODUCTS.md#reusable-options), [partial photo selection and deletion](modules/PRODUCTS.md#photo-selection-and-deletion), [selective pricing examples](modules/PRODUCTS.md#applying-a-new-price) and [remaining defaults](modules/PRODUCTS.md#brands-and-other-defaults). Confirm how to preserve stock history when removing items. The option-level photo fallback, price freeze and upload limits remain proposals.

The [category API](modules/CATEGORIES.md) has merged into `development`. Apply the category migration with `php artisan migrate` and configure the public storage link for optional images. Ten dashboard routes require explicit operation permissions. Two storefront routes return visible categories by list or slug. The role seeder is unchanged.

Product classification is optional. Accept no selection, a root alone, or a root with one of its children. The [revised integration contract](modules/CATEGORIES.md#product-integration-contract) supersedes the earlier mandatory pair. The merged `CategoryUsage` service and `CategoryProductsTest` fixture still expect a child. Adapt both during implementation. An active assignment must prevent deactivation of every affected level. Inactive assignments still prevent hard deletion.

Read the [client API contract](modules/CLIENTS.md#api-contract) before integrating either frontend. The client module introduced three migrations. Apply them with `php artisan migrate`. Confirm `PHONE_COUNTRY_CODE` for local input and configure SMTP. The role seeder leaves existing assignments alone.

- A dashboard contact requires a name and unique phone. Email is optional and unique when supplied. Keep login capability independent of status. Verify ownership before converting a contact to an online account on the same client ID. Registered clients sign in with email and password only. Email OTP covers activation and recovery.
- A guest supplies name, phone and delivery address. Notes are optional. The future checkout must call the suspended-phone check. A permitted guest order has a null client reference and its own delivery details.
- The first tabs are Basic information and Addresses. The Orders tab follows the orders module. Saved addresses have governorate, city, detailed address, optional notes and one default when the book is non-empty.
- Dashboard staff profiles remain read-only. Customers can edit their own profiles. Keep the two identities and their OTP challenges separate.

## Start here

1. Read [STANDARDS.md](../STANDARDS.md) for the Laravel 12 and Laravel Boost workflow, controller rules, API conventions and testing expectations.
2. Read [PRD.md](PRD.md) for the delivery plan and the deferred permission matrix.
3. Review [Dashboard authentication](modules/ADMIN_AUTH.md), [User management](modules/USER_MANAGEMENT.md) and [Roles and permissions](modules/ROLES_PERMISSIONS.md). These files define the data model, routing contracts, access checks and acceptance scenarios.

## Approved staff scope

- Keep the two roles `admin` and `employee`. Do not introduce a separate super-admin role. Apply last-active-admin safeguards to `admin`.
- The seeder defines the role catalog and grants. Assigning a seeded role on a staff form is in scope. Editing the roles or their grants in the dashboard is deferred.
- The owner explicitly postponed defining employee privileges. Preserve that decision. The example permission keys are proposals only.
- Keep `GET /api/admin/auth/me` read-only. Omit the profile update route and dashboard edit controls. Keep `PUT /api/admin/auth/password` for password changes.
- Use `PUT /api/admin/users/{user}` for staff edits. Register `update` explicitly outside the API resource so general edits cannot also use PATCH. Keep `PATCH /api/admin/users/{user}/status` for status changes.
- Use `status` for activation (`0` inactive and `1` active), with no deletion endpoint. Prevent self-deactivation, self-promotion and loss of the last active admin. Use `alias_name` for both role and permission display text and map it to `aliasName` in the API.
- Use a 6-digit email OTP for password recovery. It expires after 5 minutes, permits a resend after 60 seconds and becomes invalid after 5 incorrect attempts. Keep dashboard recovery separate from client recovery.
- The table shows four data columns. The avatar is optional on the user form and visible on detail. Preserve it when omitted on update. Phone and last-login are outside the current field list.

## Implemented and verified through PR #2

- Laravel 12.77.0, Sanctum 4.5.0, Spatie Permission 6.25.0, Spatie Query Builder 6.4.4 and development-only Boost 2.11.1. Composer resolves dependencies for PHP 8.2.
- Centralized API responses, camelCase pagination, exception rendering, localized English messages, separate admin and storefront route files, and a JSON health check.
- Staff schema, password hashing, status enum, unique email, optional avatar, database sessions and one role per model. Both Spatie tables have aliases. Repeated seeding preserves assignments and grants. No default staff user or business grants.
- Dashboard login, read-only profile and logout use first-party Sanctum sessions. A disabled or unassigned user loses access on the next protected request. A password change preserves only the rotated current session. A reset requires a fresh login.
- Forgot password, email OTP and password reset use one protected digest per account. SMTP runs outside the transaction after the response. Failures remove only the matching issuance.
- Use transactional Eloquent model updates for staff edits. Password changes and deactivation automatically revoke stored sessions, personal access tokens and pending codes. Email changes clear pending codes. Bulk updates bypass these checks.
- Six staff management endpoints cover listing, detail, creation, PUT updates, explicit status changes and the role selector. The profile stays read-only. The user list uses Spatie Query Builder, eager loading and bounded database pagination.
- The management routes use [provisional permission names](modules/ROLES_PERMISSIONS.md#access-checks-and-deferred-grants). Neither role receives new grants. Tests use isolated permission fixtures. An operator needs an explicit grant even for edits to their own staff record.
- Avatar files use the public disk. A failed write removes the new upload. A successful replacement removes the old file after commit. Configure the storage link and server upload limits before browser testing.

| Verification on PHP 8.2.32 | Result |
| --- | --- |
| In-memory SQLite | 79 tests passed, 607 assertions |
| MySQL 8.4.13, disposable database | 79 tests passed, 607 assertions |
| Migrations, two seeder runs and rollback | Passed on MySQL |
| Clean install from composer.lock | Passed, including config, route and view cache builds |
| HTTP session smoke test | Missing CSRF token returned 419. Login and profile returned 200, logout returned 204 and subsequent profile access returned 401. |
| Password change over HTTP | The current browser stayed signed in. The second browser lost access. |
| Concurrent OTP reset on MySQL | Two PHP servers received the same code with different passwords. One returned 204 and one returned 422. Both old sessions lost access and only the winning password worked. |
| Local SMTP capture | A six-digit code arrived. The same acknowledgment was returned for unknown, disabled and enabled staff. Delaying SMTP by one second did not hold up the client response. |
| Staff directory | Query count stayed constant for pages of 1 and 15 users. Role, status and grouped search worked together. |
| Avatar boundaries and rollback | PNG, JPG, JPEG and WebP at 5 MiB passed. An extra byte failed. Simulated write and role assignment failures left no orphan upload. |
| Concurrent staff changes on MySQL | Independent sessions on two PHP servers demoted themselves at the same time (200, 422) or attempted to disable each other (200, 403). Each run retained one active admin. Concurrent creation for one email produced 201 and 422 and one record. |
| Composer validation, platform check and Pint | Passed |

Boost MCP returned version-specific documentation and the staff schema. This Boost release did not expose Application Info. Use Artisan and Composer for the installed versions.

## Client branch verification

| Check | Result |
| --- | --- |
| Full suite on PHP 8.2.32 | 104 tests and 941 assertions passed on SQLite and again on disposable MySQL 8.4.13. The earlier staff baseline had 79 tests. |
| Database | Fresh migration, two seeder runs and rollback passed. A temporary orders fixture verified protection for linked historical orders. The application does not create an orders table yet. |
| HTTP and local SMTP | Two PHP processes used separate cookie sessions, a shared database cache and database sessions. Missing CSRF returned 419. Registration and recovery codes arrived at a loopback SMTP capture. |
| Concurrent verification and recovery | Each simultaneous pair of submissions for one code returned 204 and 422. The password reset revoked both sessions. |
| Concurrent addresses | Two first-address writes returned 201. Six pairs of simultaneous default changes left exactly one selected address each time. |
| Customer directory | Query count stayed bounded for one and twenty returned clients. Grouped search respected status 0. |
| Future checkout | The eligibility service rejects equivalent formats of a suspended phone. The transaction, order snapshots, stock and payment integration remain open. |

## Category branch verification

| Check | Result |
| --- | --- |
| Focused suite | All 15 category tests passed with 181 assertions on SQLite and on MySQL 8.4.13. The SQLite run also passed with routes cached. |
| Full suite | 119 tests and 1,122 assertions passed on each database with PHP 8.2.32. |
| Independent MySQL connections | Six competing deactivation and active-product assignment attempts each allowed one valid write. Four delete versus child-create races left no orphans. Four concurrent pairs creating an identical child name under different roots succeeded with distinct slugs. |
| Schema and tooling | A fresh migration, role seeding and rollback with populated categories succeeded on disposable MySQL. SQLite rollback passed with nested records. Pint, Composer validation, platform checks, config cache and route cache passed. |
| Integration limits | Product guards use a temporary test schema. Product and order endpoints, historical order snapshots and the React and Next.js screens remain future work. |

## Next work

1. Continue [product decisions](modules/PRODUCTS.md#decisions-to-discuss) on `0004-feature/products-and-variants`. After decisions are settled, review a dashboard UI concept before writing application code. Keep the [checkout contract](modules/CLIENTS.md#guest-checkout) for the orders phase.
2. Keep the staff permission matrix deferred until the business grants are confirmed. Preserve existing assignments.
3. Verify the React integration and avatar storage link, then check domain and cookie settings for the dashboard and store.
4. Configure the chosen SMTP provider and test delivery in the deployed environment. Live delivery and deployment remain open.
