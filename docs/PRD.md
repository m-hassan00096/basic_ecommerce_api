# Basic E-commerce API · Product requirements

**Phase 1 — Dashboard access and staff management**

**State** — Requirements recorded. Database and API designs are proposals. Implementation has not started.

One business sells the same catalog through two Next.js storefronts. A single React dashboard manages the business through a Laravel 12 monolith backed by MySQL. Dashboard staff use `users`. Storefront customers use `clients`.

## Scope and decisions

| ID | Confirmed requirement | Detailed design |
| --- | --- | --- |
| AUTH-01 | Staff sign in by email and password. Staff identities are separate from clients. | [Dashboard authentication](modules/ADMIN_AUTH.md) |
| AUTH-02 | Recover a forgotten password with an OTP delivered to the staff member's email. | [Recovery flow](modules/ADMIN_AUTH.md#email-otp-recovery-design) |
| USER-01 | Each user has a name, email, password, role, status and avatar. Disable accounts through `status`. Retain their records. | [Fields and storage](modules/USER_MANAGEMENT.md#field-rules-and-proposed-storage) |
| USER-02 | New passwords require at least 8 characters, lowercase, uppercase and a digit. Avatar formats are PNG, JPG, JPEG and WebP, with a 5 MB maximum. | [Validation](modules/USER_MANAGEMENT.md#field-rules-and-proposed-storage) |
| USER-03 | The table displays name, email, status and role. Use Spatie Query Builder for status and role filters and a single search across name or email. | [List query](modules/USER_MANAGEMENT.md#list-query) |
| ROLE-01 | Use only `admin` and `employee`. Each staff member has one role. Role and permission names drive logic. Store a separate `alias_name` for each display label. | [Roles and permissions](modules/ROLES_PERMISSIONS.md) |
| ROLE-02 | Seed roles, permissions and their assignments. Defer management screens and APIs for roles and permissions. | [Seeder contract](modules/ROLES_PERMISSIONS.md#seeder-contract) |

## User journeys

1. An authorized operator creates a staff member and selects a seeded role. A failed role assignment leaves no partial user.
2. The operator filters staff by role and status and searches within those results. Selecting a row opens the details.
3. The operator disables an account. The record stays visible in the inactive list and access ends. Reactivation permits a fresh login.
4. A staff member requests a recovery code by email and uses it once to set a new password. An expired or reused code cannot change credentials.

## Design choices awaiting confirmation

| Topic | Working proposal |
| --- | --- |
| Employee permissions | Explicitly deferred by the owner. No permission matrix has been approved. |
| Status | Integer-backed `UserStatus` with `0` inactive and `1` active |
| Avatar | Optional on creation. Keep the previous image when omitted on update |
| Email OTP | 6 digits, 5 minutes, 60-second resend interval and 5 incorrect attempts per code |
| Staff profile | Allow self-service name and avatar updates. Keep email changes in the authorized user-edit flow pending review |

Endpoint names, validation details beyond the approved rules and database types are design proposals. The next review can cover the field and endpoint contracts while permission assignments remain deferred.

## Delivery checklist

- [x] Establish [backend standards](../STANDARDS.md) for Laravel 12 and Laravel Boost.
- [x] Record the three module specifications, proposed schema, API contracts and acceptance scenarios.
- [ ] Review the proposed contracts and resolve the details needed for implementation.
- [ ] Initialize Laravel 12 and development tooling, then implement and test each module.
- [ ] Confirm the permission matrix before enabling staff management for real users.
- [ ] Verify end-to-end behavior with the React dashboard.

Later phases cover clients, addresses, categories, products and variants, shared inventory, checkout, shipping, orders and online payment. Each needs its own business review. See the [handoff](HANDOFF.md) for the current stopping point.
