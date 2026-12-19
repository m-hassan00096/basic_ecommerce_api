# Clients and delivery addresses

[Product requirements](../PRD.md) · [Development handoff](../HANDOFF.md) · [Backend standards](../../STANDARDS.md)

**Planning draft · 19 December 2026**

The current scope is one online store, one React dashboard and a Laravel 12 API. Staff use `users`. Customers use `clients`. This document proposes the first customer workflow. No client endpoint or migration is live yet.

## First customer journey

A customer can browse products before entering personal details. At checkout they supply a recipient, phone number and delivery address. A signed-in customer can reuse a saved address. The order keeps a copy of the delivery details so a future address edit cannot redirect an existing order.

Start with the staff directory and address book. Decide how customers identify themselves before adding registration, recovery or checkout. Keep the dashboard and customer sessions independent even if both accounts use the same email.

## Decisions for review

| Decision | Suggested starting point | Consequence |
| --- | --- | --- |
| Checkout | Allow guest checkout and optional accounts | A guest order stores its own contact and delivery details. Matching an email or phone alone never attaches a guest order to an existing account. |
| Sign-in | Email and password with email OTP recovery | Require a normalized unique email for a registered customer. Phone remains a contact field. Confirm this before setting database uniqueness and nullability. |
| Addresses | Multiple addresses and one default per customer | Selecting a new default replaces the previous one in one transaction. First address becomes the default. |
| Dashboard access | List, view, create, edit and change status using separate permissions | Confirm which actions the business wants. Keep role grants deferred. |
| Inactive accounts | Block sign-in and revoke client sessions | Preserve customer and order history. Decide guest checkout policy independently. |

## Proposed data

| Record | Fields | Rules |
| --- | --- | --- |
| Client | `id`, `name`, `phone`, `email`, `status` | Keep phone as a string. Normalize contact details consistently. Use an integer status with 0 inactive and 1 active. Credential fields depend on the sign-in decision. |
| Client address | `id`, `clientId`, `recipientName`, `phone`, `city`, `area`, `addressLine`, `isDefault` | Confirm supported shipping locations before requiring an area. Derive ownership from the authenticated customer or an authorized dashboard route. |
| Order delivery details | Recipient, contact number and delivery address at checkout | Save a snapshot during order creation. Changes to an address book affect future checkouts. |

Use camelCase at the API boundary and snake_case in MySQL. A client has no staff role, dashboard permission or staff recovery code. Do not store customer credentials or saved addresses in list responses.

## Proposed dashboard API

| Method | Path | Behavior |
| --- | --- | --- |
| GET | `/api/admin/clients` | Show name, phone, email and status. Allow partial search across the first three and exact status filtering. |
| GET | `/api/admin/clients/{client}` | Show one customer and their saved delivery addresses. |
| POST | `/api/admin/clients` | Create a customer record if dashboard creation is approved. |
| PUT | `/api/admin/clients/{client}` | Edit allowed contact fields. Handle changes to a verified login identifier separately. |
| PATCH | `/api/admin/clients/{client}/status` | Set an explicit target status and preserve history. |

Use Spatie Query Builder, group search conditions under the status filter, and paginate in the database. Start with the existing staff defaults of 20 results per page, a maximum of 100 and descending ID. Resolve access before loading detail records. Keep storefront actions in `routes/storefront.php`.

## Delivery sequence

1. Confirm account, contact and checkout rules. Finalize required fields, normalization, uniqueness and who can edit them.
2. Build client storage, the dashboard list and detail. Check pagination, permissions and query counts on SQLite and MySQL.
3. Implement approved writes, status transitions and address operations. Lock the parent client when changing the default address.
4. Add the chosen storefront sign-in and recovery flow. Enforce customer ownership on each saved address and future order.
5. Integrate the delivery snapshot and guest behavior during checkout. Keep order and payment work in their own phases.

## Acceptance checks

- [ ] A staff account and a customer can use the same email without sharing login, sessions or recovery codes.
- [ ] An unauthorized employee cannot access customer records. A customer cannot read or edit another customer's address by changing an ID.
- [ ] Searching a name, phone or email respects the selected status, including 0. Query count stays bounded when page size grows.
- [ ] Concurrent changes to the default address leave exactly one default when addresses exist.
- [ ] Changing a saved address leaves existing order delivery details unchanged.
- [ ] If guest checkout is enabled, a guest cannot obtain account data or order history by entering someone else's contact details.
