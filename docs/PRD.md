# Basic E-commerce API · Product requirements

**Current work — Customer and address planning**

**State** — The Laravel foundation, dashboard authentication and staff management have merged into `development`. Role grants, live mail delivery and React integration remain open. See the [handoff](HANDOFF.md) for verification and outstanding work.

One online store uses Next.js, a React dashboard and a Laravel 12 monolith backed by MySQL. Dashboard staff use `users`. Customers use `clients`. The current plan has one catalog, one inventory and one order flow.

## Delivery plan

| Phase | Outcome | Status |
| --- | --- | --- |
| 1. Staff | Authentication, read-only profile and staff management | API merged into `development` |
| 2. [Clients and addresses](modules/CLIENTS.md) | Customer records, delivery addresses and account rules | Planning on `0002-feature/clients` |
| 3. Categories | Organize the product catalog | Proposed |
| 4. Products and variants | Products, options, SKUs, prices and stock | Proposed |
| 5. Cart and checkout | Validate quantities, delivery options and totals | Proposed |
| 6. Orders | Save delivery snapshots, manage status and prevent duplicate orders | Proposed |
| 7. Online payment | Provider integration, payment confirmation and duplicate callback handling | Proposed |

Review each phase before implementation. The [client plan](modules/CLIENTS.md#decisions-for-review) lists the account and checkout decisions that affect the next schema.

## Phase 1

### Scope and decisions

| ID | Confirmed requirement | Detailed design |
| --- | --- | --- |
| AUTH-01 | Staff sign in by email and password. Staff identities are separate from clients. | [Dashboard authentication](modules/ADMIN_AUTH.md) |
| AUTH-02 | Recover a forgotten password with an OTP delivered to the staff member's email. | [Recovery flow](modules/ADMIN_AUTH.md#email-otp-recovery-design) |
| AUTH-03 | The dashboard profile is read-only. Keep `GET /api/admin/auth/me` and a separate `PUT /api/admin/auth/password` for changing the password. | [Authentication endpoints](modules/ADMIN_AUTH.md#approved-api-contract) |
| USER-01 | Each user has a name, email, password, role, status and avatar. Disable accounts through `status`. Retain their records. | [Fields and storage](modules/USER_MANAGEMENT.md#field-rules-and-storage) |
| USER-02 | New passwords require at least 8 characters, lowercase, uppercase and a digit. Avatar formats are PNG, JPG, JPEG and WebP, with a 5 MB maximum. | [Validation](modules/USER_MANAGEMENT.md#field-rules-and-storage) |
| USER-03 | The table displays name, email, status and role. Use Spatie Query Builder for status and role filters and a single search across name or email. | [List query](modules/USER_MANAGEMENT.md#list-query) |
| USER-04 | Edit a staff record with `PUT /api/admin/users/{user}`. Change only its status with `PATCH /api/admin/users/{user}/status`. | [User endpoints](modules/USER_MANAGEMENT.md#approved-api-contract) |
| ROLE-01 | Use only `admin` and `employee`. Each staff member has one role. Role and permission names drive logic. Store a separate `alias_name` for each display label. | [Roles and permissions](modules/ROLES_PERMISSIONS.md) |
| ROLE-02 | Seed roles, permissions and their assignments. Defer management screens and APIs for roles and permissions. | [Seeder contract](modules/ROLES_PERMISSIONS.md#seeder-contract) |

### User journeys

1. An authorized operator creates a staff member and selects a seeded role. A failed role assignment leaves no partial user.
2. The operator filters staff by role and status and searches within those results. Selecting a row opens the details. Authorized operators edit users from this screen.
3. The operator disables an account. The record stays visible in the inactive list and access ends. Reactivation permits a fresh login.
4. A staff member requests a recovery code by email and uses it once to set a new password. An expired or reused code cannot change credentials.

### Approved operating rules

| Topic | Decision |
| --- | --- |
| Account status | `UserStatus` is an integer-backed enum. `0` means inactive and `1` means active. |
| Avatar | Optional at creation. Preserve the existing image when omitted on update. |
| Password recovery | Request an email OTP, then submit it with the new password. A 6-digit code expires after 5 minutes. Allow a resend after 60 seconds and invalidate the code after 5 wrong attempts. |
| Profile | Show the signed-in user's details without editing controls. Password changes have their own endpoint. |
| Admin safeguards | Prevent self-deactivation, self-promotion and any deactivation or role change that would remove the last active admin. |

**Deferred** — The role-to-permission matrix, including employee access, will be defined later. No grants are implied by the endpoint list.

### Delivery checklist

- [x] Establish [backend standards](../STANDARDS.md) for Laravel 12 and Laravel Boost.
- [x] Record the three module specifications, schema, API contracts and acceptance scenarios.
- [x] Approve the read-only profile, PUT user update, separate status change, account safeguards and recovery settings.
- [x] Initialize Laravel 12, Boost, Sanctum, Spatie Permission and Spatie Query Builder.
- [x] Add the staff, session and role schema, including both display aliases and the one-role constraint.
- [x] Verify login, read-only profile and logout with first-party sessions.
- [x] Verify password changes, email OTP recovery and session revocation on password changes or deactivation.
- [ ] Confirm the production SMTP provider and test delivery through the deployed environment.
- [x] Add the user management APIs and the read-only role selector.
- [ ] Confirm the permission matrix before enabling staff management for real users.
- [ ] Verify end-to-end behavior with the React dashboard.
