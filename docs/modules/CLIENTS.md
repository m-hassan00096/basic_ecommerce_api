# Clients and delivery addresses

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**Business review · 19 December 2026** — This is the design for `0002-feature/clients`. The approved behavior is listed first. The schema, route names and test plan below describe future work. No customer endpoints or migrations have been shipped.

## Customer types

| Situation | What is saved | Access |
| --- | --- | --- |
| Staff records a customer without a login | Name and unique phone are required. Email is optional and unique when provided. Staff can add addresses from the dashboard. | No password or login. The record can be active or suspended. |
| Customer has an online account | A client with a name, unique phone, unique email, verified email and password hash. | Email and password sign-in after OTP verification. The client manages their profile and addresses. |
| Guest places an order | The order captures delivery details with `client_id = null`. Checkout creates no client or credentials. | No access to saved addresses, account information or order history through contact matching. |

A record can exist without credentials. Keep that separate from the active or suspended state. A guest order stays independent even if a client later registers using the same number. The staff and client identity systems remain separate.

## Dashboard

Authorized administrators can create, inspect, edit, suspend, reactivate and soft-delete clients. Soft deletion preserves historical orders. Never give a client an employee role or accept direct grants from a client request. Employee access is still undecided.

### Directory

| Visible column | API field | How it is used |
| --- | --- | --- |
| Name | `name` | Shared search |
| Phone | `phone` | Shared search |
| Email | `email` | Shared search |
| Status | `status` | Exact filter |

Return `id` for row actions. Use the four visible columns above. The detail response can also expose `hasAccount` to distinguish an active contact without credentials from a customer who can sign in.

Use Spatie Query Builder with grouped partial search, an exact status filter and SQL pagination. Keep the existing defaults of 20 records per page, up to 100, ordered by descending ID. Exclude soft-deleted clients. Group name, phone and email under a single OR condition inside the authorized scope and status filter. Preserve `0` when filtering inactive clients. Search a canonical phone representation to tolerate formatting differences.

```http
GET /api/admin/clients?filter[search]=alex&filter[status]=0&page=1&perPage=20
```

### Client detail

1. **Basic information** shows name, phone, email, status and whether an online account exists. Separate contact edits from status changes and credential operations.
2. **Addresses** lists the client's saved addresses. Staff can add, edit, delete and designate a default. Load this tab separately from the list.
3. **Orders** is deferred to the orders module. Include orders explicitly linked to this client. Never infer ownership from a guest phone number.

## Customer account

- Customers register with name, phone, email and a password. Both normalized phone and email must be unique among client identities. A matching staff email is valid because it belongs to a separate identity system.
- Verify registration with an email OTP before granting access. Email is the only sign-in identifier. Verify the password at login. Phone is a contact field and is used for guest checkout restrictions. Implement logout, email OTP password recovery, password reset, authenticated password change, profile retrieval and profile editing.
- Customer profile editing is available to the signed-in customer. The dashboard staff profile stays read-only. Derive the client from the authenticated session. Keep status, role and ownership fields out of customer edits.
- Suspending a client blocks sign-in, revokes existing client access and invalidates outstanding challenges. A suspended phone is also blocked at guest checkout. Reactivation does not restore old sessions.
- Treat an email change as a change to the login identity. Verify the new email before enabling it for sign-in or recovery. Reset requests cannot turn a contact without credentials into an online account.

**Proposed OTP settings** — Reuse the dashboard defaults of six digits, five minutes of validity, a 60-second resend interval and five failed attempts. Separate registration, login email changes and password recovery by purpose. Keep customer codes independent from staff codes. Store protected digests, rate-limit requests, invalidate replaced codes and consume a successful code with the associated write in one transaction. Exclude codes and passwords from responses and logs.

### Activating an existing contact

If a customer requests registration with a phone already held by a client without credentials, verify ownership before enabling access on the existing record. Keep the same client ID, saved addresses and explicitly linked orders. Do not link guest orders. A phone match alone cannot establish ownership.

**Proposed verification flow** — If the existing record has a verified email, send the activation OTP to that address. If the record has no verified email, require an authorized administrator to confirm ownership before sending an OTP to the new address. A code sent to a newly supplied email proves access to that mailbox only. Recheck the client status and uniqueness constraints when consuming the challenge and setting the password. Do not activate a suspended or deleted record through registration.

## Address rules

The customer and an authorized administrator can manage the address book. Each address has exactly five business fields.

| API key | Database column | Rule |
| --- | --- | --- |
| `governorate` | `governorate` | Required |
| `city` | `city` | Required |
| `address` | `address` | Required detailed delivery address |
| `notes` | `notes` | Optional extra instructions |
| `isDefault` | `is_default` | Boolean controlled by the default-address rules |

1. The first address becomes the default automatically.
2. If the client has any addresses, exactly one is the default. Selecting a new default replaces the previous one. Selecting it again is safe.
3. If the default is deleted, promote a remaining address automatically. Use the lowest remaining ID for deterministic selection. Deleting the only address leaves an empty book.
4. Lock the parent client before changing addresses. Apply the change and default selection in one transaction. Scope the address lookup to the selected client. A customer cannot access another customer's addresses.
5. A later edit or deletion never changes the delivery details already saved on an order.

## Guest checkout

**Required** — Customer name, phone, governorate, city and detailed address. Delivery notes are optional. No email, password or sign-in is required. The checkout implementation belongs to the cart and orders phases.

1. Normalize the submitted phone using the same rule as client creation, editing and registration. Keep it as a string. Resolve the supported country format before implementing normalization.
2. Check for a suspended client with that phone on the server, including a suspended contact without a login. Repeat the check when committing the order. Reject it before creating an order, reserving inventory or starting payment. Use a generic checkout error that reveals no client data.
3. A match to an active client permits guest checkout. Keep `client_id` null. Never return saved addresses, overwrite the client record or link a guest order based on that match.
4. Copy the supplied name, phone, governorate, city, address and optional notes to the order. For an authenticated order, use the selected owned address and preserve the same delivery fields as a snapshot.

The guest restriction applies to the submitted phone number. It cannot identify a person using a different number.

## Decisions for review

**Open decision — reusing contact details after soft deletion.** The following recommendation is pending approval.

- Reserve the normalized phone and any stored email on the deleted client. Prevent automatic re-registration, linking and restoration on a match.
- After verifying the original customer's identity, allow an authorized administrator to restore the same record. Keep any prior suspension in place until explicitly lifted. A suspended number remains blocked at guest checkout.
- If a phone number has been reassigned to another person, an administrator can review and release that number separately. Preserve the original record and its history. The new holder receives no access to that history.
- Use suspension for a purchasing ban. Keep soft deletion for archiving. Preserve already placed orders in both cases.

## Proposed database design

Start with one client row per persistent customer. Derive `hasAccount` from credential state instead of storing another status flag. A guest does not require a row in this table.

| Table | Columns and constraints |
| --- | --- |
| `clients` | `id` primary key, `name`, normalized `phone` as a unique string, nullable normalized `email` unique when present and required for online accounts, nullable `password` hash, nullable `email_verified_at`, indexed `status` as an unsigned tiny integer, `created_at`, `updated_at`, `deleted_at` |
| `client_addresses` | `id`, indexed `client_id` referencing `clients.id`, `governorate`, `city`, `address`, nullable `notes`, boolean `is_default`, timestamps |
| `client_otp_challenges` | Challenge ID, purpose, target email, client reference where applicable, protected digest, expiry, failed attempts and send time. A registration challenge can exist before account creation. |
| Future `orders` | Nullable `client_id` referencing a known customer, plus a delivery snapshot independent of the address book. Preserve orders when a client is soft-deleted. |

Use a `ClientStatus` integer enum with `0` suspended and `1` active. A customer may sign in only with an active, non-deleted record, verified email and valid password. Store no placeholder passwords. Exclude secrets from serialization. Enforce uniqueness in the database and translate concurrent conflicts into field validation errors.

**Design choices to confirm** — Treat governorate and city as text for the initial address form. Reference tables and shipping rates are outside this change. Use the existing password rule of at least eight characters with uppercase, lowercase and a digit. Confirm whether deleted clients reserve their identifiers before finalizing the unique indexes.

## Proposed API contract

Use Laravel API resources, tiny controllers, Form Requests and Actions. Use a dedicated invokable controller for status changes, default selection and individual authentication operations. Follow the shared `ApiResponse` format and camelCase convention. Paths below are planned.

### Dashboard clients

Require an active authenticated staff session and server-side authorization for each operation.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/admin/clients` | Paginated directory with search and status filter |
| POST | `/api/admin/clients` | Create a contact with required `name` and `phone` and optional `email`, without login credentials |
| GET | `/api/admin/clients/{client}` | Basic information for the first tab |
| PUT | `/api/admin/clients/{client}` | Edit contact fields |
| PATCH | `/api/admin/clients/{client}/status` | Set an explicit active or suspended status |
| DELETE | `/api/admin/clients/{client}` | Soft-delete the client, revoke access and preserve history |

### Address book

Use `/api/admin/clients/{client}/addresses` for staff and `/api/storefront/addresses` for the authenticated client. Always resolve addresses through the owner. Requests cannot reassign an address to a different client.

| Method | Path relative to the address collection | Purpose |
| --- | --- | --- |
| GET | Collection | List this client's addresses |
| POST | Collection | Add an address and apply the first-address rule |
| PUT | `/{address}` | Edit delivery fields |
| DELETE | `/{address}` | Remove an address and reassign the default when necessary |
| PUT | `/{address}/default` | Make the selected address the default |

### Storefront authentication

Prefix these paths with `/api/storefront/auth`. Keep all credentials and verification challenges separate from dashboard staff.

| Method | Path | Purpose |
| --- | --- | --- |
| POST | `/register` | Start registration or route an existing contact through ownership verification |
| POST | `/verify-email` | Verify the challenge and finish registration |
| POST | `/resend-otp` | Replace a pending challenge subject to its cooldown |
| POST | `/login` | Authenticate with email and password. Reject phone as the login identifier |
| POST | `/logout` | End the current customer session |
| POST | `/forgot-password` | Request a password reset using email OTP |
| POST | `/reset-password` | Verify and consume the recovery code while replacing the password |
| PUT | `/password` | Verify the current password and change it |
| GET | `/me` | Read the signed-in client's profile |
| PUT | `/me` | Update the signed-in client's permitted profile fields |

## Delivery sequence

1. Settle the soft-deletion reuse policy. Add client storage and dashboard listing, detail, creation, edits, status and soft deletion.
2. Implement the address book, including concurrent default changes and ownership checks.
3. Implement client registration, email OTP verification, login, recovery, logout and profile management. Expose customer address operations using the authenticated client.
4. Integrate guest checkout and delivery snapshots with orders. Add the Orders tab when the order module is ready.

## Acceptance checks

These are planned tests. Run the applicable feature suite on SQLite and a disposable MySQL database. Exercise concurrency with independent connections on MySQL.

### Client records and access

- [ ] Staff can save more than one contact with distinct phone numbers and no email or password. Reject duplicate phones and duplicate supplied emails. These contacts cannot sign in or use password reset to obtain access.
- [ ] A matching phone or a code sent only to a new email cannot unlock an existing record. Successful ownership verification upgrades the same record exactly once without linking guest orders.
- [ ] Login accepts the registered email and password. Supplying the phone in place of the email fails.
- [ ] A registered client requires unique normalized email and phone. Duplicate and simultaneous submissions cannot create two records.
- [ ] A staff account and customer can share an email without sharing credentials, sessions, codes or permissions.
- [ ] The list returns the four display fields and row ID. Name, email and phone searches respect the selected status, including 0. Query counts stay bounded.
- [ ] Unauthorized staff cannot read or mutate clients. Updates cannot set credentials or override the dedicated status operation.
- [ ] Suspension revokes access. Reactivation requires a new sign-in. Soft deletion removes the record from the directory while retaining historical orders.

### Customer access and addresses

- [ ] Unverified registrations cannot sign in. Test correct, expired, replaced, exhausted, cross-purpose and replayed codes. Concurrent use succeeds once.
- [ ] The customer can read and edit their own profile. The dashboard profile remains read-only.
- [ ] Test first, additional, switched, deleted and last addresses through both authorized entry points. Concurrent changes leave one default whenever addresses remain.
- [ ] Changing an address ID or supplying another client's ID cannot expose or modify someone else's address.

### Checkout and orders

- [ ] A guest can order without email, credentials or notes. Reject missing name, phone or delivery address fields.
- [ ] A suspended phone, including an equivalent formatted number, blocks checkout before order, stock or payment writes. Recheck if the status changed after checkout began.
- [ ] Guest checkout creates no client. A contact match reveals no saved details and a later registration never auto-links guest orders.
- [ ] Address edits, address deletion and client soft deletion leave previous order delivery details intact. The Orders tab uses explicit links only.
