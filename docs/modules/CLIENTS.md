# Clients and delivery addresses

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**Backend review · 19 December 2026** — `0002-feature/clients` implements contacts, customer accounts, access checks and address books. Guest checkout and the Orders tab depend on the upcoming cart and orders work. The React and Next.js screens are outside this repository.

## Customer types

| Situation | What is saved | Access |
| --- | --- | --- |
| Staff records a customer without a login | Name and unique phone are required. Email is optional and unique when provided. Staff can add addresses from the dashboard. | No password or login. The record can be active or suspended. |
| Customer has an online account | A client with a name, unique phone, unique email, verified email and password hash. | Email and password sign-in after OTP verification. The client manages their profile and addresses. |
| Guest places an order | The order captures delivery details with `client_id = null`. Checkout creates no client or credentials. | No access to saved addresses, account information or order history through contact matching. |

A record can exist without credentials. Keep that separate from the active or suspended state. A guest order stays independent even if a client later registers using the same number. The staff and client identity systems remain separate.

## Dashboard

Authorized administrators can create, inspect, edit, suspend, reactivate and soft-delete clients. Any linked order prevents deletion. Never give a client an employee role or accept direct grants from a client request. Employee access is still undecided.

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

- Customers submit name, phone and email, then choose a password when verifying the code. Both normalized phone and email must be unique among client identities. A matching staff email is valid because it belongs to a separate identity system.
- Verify registration with an email OTP before granting access. Email is the only sign-in identifier. Verify the password at login. Phone is a contact field and is used for guest checkout restrictions. Implement logout, email OTP password recovery, password reset, authenticated password change, profile retrieval and profile editing.
- Customer profile editing is available to the signed-in customer. The dashboard staff profile stays read-only. Derive the client from the authenticated session. Keep status, role and ownership fields out of customer edits.
- Suspending a client blocks sign-in, revokes existing client access and invalidates outstanding challenges. The checkout eligibility service rejects a suspended phone. The orders module must call it inside the order transaction. Reactivation does not restore old sessions.
- Treat an email change as a change to the login identity. Verify the new email before enabling it for sign-in or recovery. Reset requests cannot turn a contact without credentials into an online account.

**OTP settings** — Use the dashboard defaults of six digits, five minutes of validity, a 60-second resend interval and five failed attempts. Separate registration, login email changes and password recovery by purpose. Keep customer codes independent from staff codes. Store protected digests, rate-limit requests, invalidate replaced codes and consume a successful code with the associated write in one transaction. Exclude codes and passwords from responses and logs.

### Activating an existing contact

If a customer requests registration with a phone already held by a client without credentials, verify ownership before enabling access on the existing record. Keep the same client ID, saved addresses and explicitly linked orders. Do not link guest orders. A phone match alone cannot establish ownership.

An administrator with `activate_client_accounts` verifies ownership outside the API, then sends `email` and `ownershipConfirmed: true` to the activation endpoint. The customer submits the email, code, new password and confirmation with `purpose` set to `activation`. Recheck the locked contact, suspension and email availability before granting access. Contact detail changes invalidate outstanding invitations. A matching existing phone or email on the public registration endpoint produces the usual acknowledgment without an invitation.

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

1. Normalize the submitted phone using the same rule as client creation, editing and registration. Keep it as a string. Call `ClientEligibility::checkGuestPhone` within the order transaction. It applies `ClientPhone::normalize`. Validate the delivery input separately.
2. Check for a suspended client with that phone on the server, including a suspended contact without a login. Repeat the check when committing the order. Reject it before creating an order, reserving inventory or starting payment. Use a generic checkout error that reveals no client data.
3. A match to an active client permits guest checkout. Keep `client_id` null. Never return saved addresses, overwrite the client record or link a guest order based on that match.
4. Copy the supplied name, phone, governorate, city, address and optional notes to the order. For an authenticated order, use the selected owned address and preserve the same delivery fields as a snapshot.

The guest restriction applies to the submitted phone number. It cannot identify a person using a different number.

## Deletion and reuse

| State | Admin action | Effect |
| --- | --- | --- |
| Active, no linked orders | `DELETE` | Soft-delete, revoke access and release both identifiers. Re-registration creates a new ID with no previous addresses or credentials. |
| Any linked order, including historical rows | `DELETE` | Return 422 on `client`. Keep the client and order history. Use suspension to block access. |
| Suspended | Delete or replace the phone | Return 422 until explicitly reactivated. Keep the phone reserved for the guest restriction. |
| Suspended | Set status to 1 | Restore eligibility. Revoked sessions stay invalid. |

Deletion and address writes lock the client row. When the orders module lands, lock that same row before linking an order and check that it remains active. The deletion guard checks `orders.client_id` whenever the table exists. The test suite supplies a disposable schema fixture for this contract. There is no restoration, merge or archive API.

## Database design

Use one client row per persistent customer. Derive `hasAccount` from credential state instead of storing another status flag. A guest does not require a row in this table.

| Table | Columns and constraints |
| --- | --- |
| `clients` | `id` primary key, `name`, normalized `phone` unique among live clients, nullable normalized `email` unique among live clients when present and required for online accounts, nullable `password` hash, nullable `email_verified_at`, indexed `status` as an unsigned tiny integer, `session_version`, `live_key`, `created_at`, `updated_at`, `deleted_at` |
| `client_addresses` | `id`, indexed `client_id` referencing `clients.id`, `governorate`, `city`, `address`, nullable `notes`, boolean `is_default`, `default_key`, timestamps |
| `client_otp_challenges` | Challenge ID, purpose, target email, client reference where applicable, protected digest, expiry, failed attempts and send time. A registration challenge can exist before account creation. |
| Future `orders` | Nullable `client_id` referencing a known customer, plus a delivery snapshot independent of the address book. Block deletion if any linked order exists. |

Use a `ClientStatus` integer enum with `0` suspended and `1` active. A customer may sign in only with an active, non-deleted record, verified email and valid password. Store no placeholder passwords. Exclude secrets from serialization. Enforce uniqueness in the database and translate concurrent conflicts into field validation errors.

Generated `live_key` equals 1 for active and suspended records and NULL after deletion. Unique indexes on `(phone, live_key)` and `(email, live_key)` enforce the reuse rule in MySQL and SQLite. A generated `default_key` is 1 only for the selected default, otherwise NULL. A unique index on `(client_id, default_key)` prevents competing defaults.

Use text for city and governorate. The phone normalizer accepts Arabic and Latin digits and international prefixes `+` and `00`. For local numbers, `PHONE_COUNTRY_CODE` defaults to `20`. For example, `01012345678` and `+20 10 1234 5678` both store as `+201012345678`. Set this before accepting local input. The normalizer handles formatting and length only. It does not verify mobile ownership or carrier allocation.

## API contract

Use the shared JSON envelope, camelCase input, first-party session cookies and CSRF headers. Use `GET /sanctum/csrf-cookie` before the first write. The `client` session guard has its own authentication key. Checking its version on every protected customer route invalidates old sessions after credential changes, suspension or deletion. Client IDs do not populate the staff session ownership column.

### Dashboard clients

Require an active authenticated staff session and an explicit Spatie permission. The role mapping remains deferred. Tests grant permissions to isolated fixtures. The role seeder creates no business grants.

| Operation | Permission |
| --- | --- |
| List and read clients or addresses | `view_clients` |
| Create a contact | `create_clients` |
| Update details | `update_clients` |
| Suspend or reactivate | `change_client_status` |
| Delete | `delete_clients` |
| Add, edit, delete and select addresses | `manage_client_addresses` |
| Confirm ownership and send activation code | `activate_client_accounts` plus the `admin` role |

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/admin/clients` | Paginated directory with search and status filter |
| POST | `/api/admin/clients` | Create a contact with required `name` and `phone` and optional `email`, without login credentials |
| GET | `/api/admin/clients/{client}` | Basic information for the first tab |
| PUT | `/api/admin/clients/{client}` | Edit contact fields |
| PATCH | `/api/admin/clients/{client}/status` | Set an explicit active or suspended status |
| POST | `/api/admin/clients/{client}/activation` | Confirm ownership and request the activation code |
| DELETE | `/api/admin/clients/{client}` | Soft-delete an eligible client and return 204 |

Use `name`, `phone` and optional `email` on contact creation. Optional `status` defaults to 1. Supply name and phone on PUT. Online accounts require email. A different login email stays pending until confirmed by the signed-in customer. Staff cannot set a customer password. A status change accepts `status` only.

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
| POST | `/register` | Request a code with `name`, `phone` and `email` |
| POST | `/verify-email` | Use `email`, `otp`, `password` and `passwordConfirmation`. Optional `purpose` defaults to `registration`. Use `activation` for invitations |
| POST | `/resend-otp` | Send `email` and `purpose` (registration, activation or recovery) for a live challenge |
| POST | `/login` | Authenticate with email and password. Reject phone as the login identifier |
| POST | `/logout` | End the current customer session |
| POST | `/forgot-password` | Request a password reset using email OTP |
| POST | `/reset-password` | Send `email`, `otp`, `password` and `passwordConfirmation` |
| PUT | `/password` | Send `currentPassword`, `password` and `passwordConfirmation` |
| GET | `/me` | Read the signed-in client's profile |
| PUT | `/me` | Send `name`, `phone` and `email`. Include `currentPassword` to change the email |
| POST | `/verify-email-change` | Confirm `email` and `otp` while signed in. Other sessions are revoked |

Passwords require eight or more characters, uppercase and lowercase letters and a digit. OTPs are six-character strings. Registration, resend and recovery return a generic 200 response. SMTP failure invalidates the affected issuance. Verification, password reset, password change and logout return 204. Sign in separately after registration or password reset. The current session stays valid on authenticated password change. Wrong, expired or consumed codes return 422. A throttled request returns 429.

## Delivery sequence

1. Dashboard contacts, listing, permissions, updates, status and conditional deletion are implemented.
2. Both entry points share the address book operations and default selection rules.
3. Registration, contact activation, sessions, profile editing, recovery and password changes are implemented.
4. Integrate guest checkout, recheck eligibility on order creation and save immutable delivery snapshots during the cart and orders phases. Add the Orders tab with explicit client links.

## Acceptance checks

The feature suite ran on SQLite and disposable MySQL. Independent HTTP sessions exercised concurrent verification, reset and address changes on MySQL. See the [handoff](../HANDOFF.md) for results.

### Client records and access

- [x] Staff can save more than one contact with distinct phone numbers and no email or password. Reject duplicate phones and duplicate supplied emails. These contacts cannot sign in or use password reset to obtain access.
- [x] A matching phone or a code sent only to a new email cannot unlock an existing record. Successful ownership verification upgrades the same record exactly once without linking guest orders.
- [x] Login accepts the registered email and password. Supplying the phone in place of the email fails.
- [x] A registered client requires unique normalized email and phone. Duplicate and simultaneous submissions cannot create two records.
- [x] A staff account and customer can share an email. Authentication keys, permissions and codes stay separate.
- [x] The list returns the four display fields and row ID. Name, email and phone searches respect the selected status, including 0. Query counts stay bounded.
- [x] Unauthorized staff cannot read or mutate clients. Updates cannot set credentials or override the dedicated status operation.
- [x] Suspension revokes access. Reactivation requires a new sign-in. A linked order prevents deletion. Eligible deletion hides the row and allows independent re-registration.

### Customer access and addresses

- [x] Unverified registrations cannot sign in. Test correct, expired, replaced, exhausted, cross-purpose and replayed codes. Concurrent use succeeds once.
- [x] The customer can read and edit their own profile. The dashboard profile remains read-only.
- [x] Test first, additional, switched, deleted and last addresses through both authorized entry points. Concurrent changes leave one default whenever addresses remain.
- [x] Changing an address ID or supplying another client's ID cannot expose or modify someone else's address.

### Checkout and orders

- [ ] A guest can order without email, credentials or notes. Reject missing name, phone or delivery address fields.
- [ ] A suspended phone, including an equivalent formatted number, blocks checkout before order, stock or payment writes. Recheck if the status changed after checkout began.
- [ ] Guest checkout creates no client. A contact match reveals no saved details and a later registration never auto-links guest orders.
- [ ] Address edits, address deletion and client suspension leave previous order delivery details intact. The Orders tab uses explicit links only.
