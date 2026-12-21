# Basic E-commerce API · Product requirements

**Current work — Products, variants and brands discussion**

**State** — The Laravel foundation, dashboard authentication, staff management, clients and categories have merged into `development`. Role grants, live mail delivery and React integration remain open. See the [handoff](HANDOFF.md) for verification and outstanding work.

One online store uses Next.js, a React dashboard and a Laravel 12 monolith backed by MySQL. Dashboard staff use `users`. Customers use `clients`. The current plan has one catalog, one inventory and one order flow.

## Delivery plan

| Phase | Outcome | Status |
| --- | --- | --- |
| 1. Staff | Authentication, read-only profile and staff management | API merged into `development` |
| 2. [Clients and addresses](modules/CLIENTS.md) | Contact management, addresses, customer sessions and email OTP | API merged into `development` |
| 3. [Categories](modules/CATEGORIES.md) | Manage root categories and subcategories in the dashboard | API merged into `development` |
| 4. [Products and variants](modules/PRODUCTS.md) | Product data, brands, media, pricing and inventory | Discussion on `0004-feature/products-and-variants` |
| 5. Cart and checkout | Validate quantities, delivery options and totals | Proposed |
| 6. Orders | Save delivery snapshots, manage status and prevent duplicate orders | Proposed |
| 7. Online payment | Provider integration, payment confirmation and duplicate callback handling | Proposed |

## Phase 4 · Products and variants

| ID | Confirmed requirements |
| --- | --- |
| PROD-01 | Require a unique product name, slug, active flag and selling price. Cost is optional. Include `description` and `short_description`. |
| PROD-02 | Whenever a cost is present, the selling price must be strictly greater than cost. Equality is invalid. |
| PROD-03 | Use one gallery with exactly one primary photo and an optional video. Each variant may reference a photo in that gallery. Support shared references and a primary fallback. |
| PROD-04 | Allow no category, one root, or one root and one of its children. Reject a child alone or a mismatched pair. |
| PROD-05 | Simple products have one internal default variant. Support dynamic options for variable products. Use the variant ID as the sellable identity. |
| PROD-06 | Choose tracking per product. Keep balances and low-stock thresholds per variant. Prevent overselling and show sold-out options. Allow untracked products at creation. |
| PROD-07 | Preserve products and variants referenced by orders. Permit deactivation. Allow deletion when the product has no orders and warn if stock remains. |
| PROD-08 | Manage variants through separate APIs. Retain existing variant identities and data when adding combinations. |
| PROD-09 | Inherit price and cost independently with per-variant overrides. Allow selective price inheritance and validate all effective values together. |
| PROD-10 | Record inventory movements with quantity changes, before and after balances, actor, reason, timestamp and source reference. |
| BRAND-01 | A brand has a unique `name` and `is_active`. Product membership is optional through `brand_id`. Active products block brand deactivation. Any linked product blocks deletion. |

Discounts and switching tracked products to untracked are deferred. Finalize product decisions and review a dashboard UI concept before implementation. See [product decisions still to discuss](modules/PRODUCTS.md#decisions-to-discuss). This phase has no application code, migrations, routes or permission grants yet.

## Phase 3 · Categories

| ID | Confirmed scope |
| --- | --- |
| CAT-01 | Each category has a name, description, parent reference, image and independent active flag. Support root categories and their immediate children. |
| CAT-02 | Show one expandable row per root. Search both levels by name and include the parent of a matching child. |
| CAT-03 | Staff can create a root with a list of children. Editing a root changes only that root. |
| CAT-04 | Expose separate list, detail, create, update and delete operations for subcategories. |
| CAT-05 | Classification is optional. A product may belong to a root directly or to one of its children. Include direct and descendant product assignments in root checks. |
| CAT-06 | Block deactivation if any product in the branch is active. Retain child flags when hiding an eligible root. Prevent a move to an inactive parent while any product in the moved child is active. |
| CAT-07 | Hard-delete only empty categories. Children or products block deletion regardless of activity or purchase history. |
| CAT-08 | Enforce unique names among roots and among children of the same parent. Allow moves. Keep a stable, generated slug for both levels. |
| CAT-09 | Store one language. Images and descriptions are optional. Images accept PNG, JPG, JPEG and WebP up to 5 MiB. Manual ordering is deferred. |
| CAT-10 | Root-name matches show all children. A child-only match shows its root with matching children only. The storefront excludes hidden paths. |

See the [category API](modules/CATEGORIES.md) for examples and the [product integration contract](modules/CATEGORIES.md#product-integration-contract). The merged dependency tests use an isolated child-only schema fixture. Extending the guard for direct and empty assignments belongs to phase 4.

## Phase 2 · Clients and addresses

[Client requirements, data model and API contract](modules/CLIENTS.md)

| ID | Approved business behavior |
| --- | --- |
| CLIENT-01 | Staff can create a contact with a name and unique phone. Email is optional and unique when supplied. No credentials are required. Authorized administrators can edit, suspend, reactivate and soft-delete active clients who have no linked orders. Keep identifiers unique for active and suspended clients. An eligible deletion releases the phone and email for a new identity. |
| CLIENT-02 | The directory displays name, phone, email and status. Group partial search on name, phone and email under the exact status filter. |
| CLIENT-03 | Show basic details and addresses on separate tabs. Add the Orders tab in the orders phase. |
| CLIENT-04 | A registered client has a name, unique phone, unique email, password and status. Verify registration with an email OTP. Use email as the sole login identifier with a password. Use an email OTP for recovery. Support logout, password change and viewing and editing the client profile. |
| CLIENT-05 | Staff and the signed-in owner can manage addresses. Store governorate, city, address, optional notes and default selection. Make the first address the default and automatically replace a deleted default if any addresses remain. |
| CLIENT-06 | Verify ownership before enabling an online account on an existing contact. Keep the same client ID. Never grant access by matching a phone alone. |
| CHECKOUT-01 | Allow guest checkout with name, phone and delivery address. Notes are optional. Save a delivery snapshot with a null client reference. Do not create an account or match guest orders to a later registration. |
| CHECKOUT-02 | Block guest checkout for a suspended client's normalized phone. A phone match must never disclose account data. |

The [deletion rules](modules/CLIENTS.md#deletion-and-reuse) distinguish suspension, protected order history and eligible deletion. The guest phone eligibility service is available for checkout integration. Delivery snapshots, guest checkout and order history are scheduled for the corresponding later phases.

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
