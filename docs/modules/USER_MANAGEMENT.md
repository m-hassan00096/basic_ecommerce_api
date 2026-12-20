# User management

[Requirements](../PRD.md) · [Authentication](ADMIN_AUTH.md) · [Roles and permissions](ROLES_PERMISSIONS.md)

**Current implementation** — All six endpoints were merged into `development` through [PR #2](https://github.com/m-hassan00096/basic_ecommerce_api/pull/2). Access is denied until matching permissions are granted. Role assignments for business permissions remain deferred.

## Dashboard behavior

Authorized staff can list, view, create and edit dashboard users, assign one of the two seeded roles and change account status. Retain disabled users and their historical relationships. Do not offer hard delete, soft delete or a `DELETE /users/{user}` route.

The list has exactly four visible data columns in this order.

| Column | Data from the API | Control |
| --- | --- | --- |
| Name | `name` | Shared search box |
| Email | `email` | Same search box |
| Status | `status` rendered as a localized label | Exact status filter |
| Role | `role.aliasName` | Role selector using the selected ID |

Use `id` for row actions. Keep the avatar on the form and detail view. A password is write-only. Do not add a phone number or a last-login column. Clear the current page when filters change and show an empty result if no users match.

## Field rules and storage

The six business fields are name, email, password, role, status and avatar. Only the avatar is optional on creation.

| Field | API input | MySQL storage | Validation and behavior |
| --- | --- | --- | --- |
| Name | `name` | `users.name VARCHAR(150)` | Required on creation, trim whitespace, reject blank input |
| Email | `email` | `users.email VARCHAR(255) UNIQUE` | Required, valid and unique among staff. Normalize consistently on write and login. Editing the same record can retain its own email |
| Password | `password` | `users.password VARCHAR(255)` | Required on creation. Store a Laravel password hash. Use the dedicated change and recovery flows after creation |
| Role | `roleId` | Spatie `model_has_roles` | Require exactly one existing dashboard role ID. Return a singular `role` object. Do not duplicate the role on `users` |
| Status | `status` | `users.status TINYINT UNSIGNED` | Use the `UserStatus` integer enum. `0` means inactive, `1` means active. Require an explicit value on creation |
| Avatar | `avatar` | `users.avatar VARCHAR(255) NULL` | Optional upload. Store a generated path and expose the URL as `avatarUrl` or `null` on detail |

Use `id` as the primary key and keep `created_at` and `updated_at` as technical timestamps. Keep customer identities in `clients`. Disabled accounts retain their email uniqueness. No `deleted_at` or duplicate activation flag.

**Password** — At least 8 characters with lowercase, uppercase and a digit. Symbols are optional. Apply the same rule in all password-setting flows. See [Authentication](ADMIN_AUTH.md).

**Avatar** — Accept only PNG, JPG, JPEG and WebP up to and including 5 MB. Use Laravel file validation with `image`, `mimes:png,jpg,jpeg,webp`, `extensions:png,jpg,jpeg,webp` and `max:5120` in KiB. Validate file content and extension. Reject invalid images, GIF and SVG. Use the same rules for creation and replacement through user management.

On update, an omitted avatar keeps the current image. Generate a fresh storage name for replacements. If the database write fails, clean up the new file. Remove the old file only after a successful commit.

## Approved API contract

All paths use the `/api/admin` prefix. Require authenticated active staff and the matching server-side capability. Permission assignments are still open.

| Method | Path | Request | Successful response |
| --- | --- | --- | --- |
| GET | `/users` | Filters and pagination below | 200, paginated list |
| GET | `/users/{user}` | User ID | 200, detail including `avatarUrl` |
| POST | `/users` | `name`, `email`, `password`, `roleId`, `status` and optional `avatar` | 201, created user |
| PUT | `/users/{user}` | User form fields `name`, `email`, `roleId` and optional `avatar` | 200, updated user |
| PATCH | `/users/{user}/status` | Explicit target `status` | 200, resulting status |
| GET | `/roles` | Read-only selector | 200, the two role options |

Register the update route explicitly so only PUT reaches `UserController@update`. Within the protected admin group, use the following route definitions with the appropriate permission checks.

```php
Route::apiResource('users', UserController::class)->only(['index', 'show', 'store']);
Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
Route::patch('users/{user}/status', UpdateUserStatusController::class)->name('users.status');
```

- Send a normal PUT request for JSON. For an avatar replacement, use a multipart POST to the same user URL with `_method=PUT` when method spoofing is needed. Preserve the existing avatar when it is omitted.
- Keep password changes and status changes separate from the general update. The invokable status controller sets the explicit target status. Repeating the request leaves that status unchanged.
- The dashboard profile is read-only. Access to a user record through the management endpoint requires user management authorization, even when the record belongs to the caller.

### List query

Use **Spatie Query Builder**. Support individual filters and combinations. The example requests inactive users with a selected role ID and a matching name or email.

```http
GET /api/admin/users?filter[status]=0&filter[role]=2&filter[search]=alex&page=1&perPage=20
```

- `filter[status]` is an exact enum filter. Preserve the value `0` when checking whether a filter was supplied.
- `filter[role]` matches the selected role ID through the Spatie relationship. Resolve the ID from the selector and avoid hardcoded IDs or aliases.
- `filter[search]` is a trimmed partial match against the name **or** email. Group both fields in one callback so they cannot bypass other filters or access restrictions.
- Combine conditions as `authorized scope AND status AND role AND (name matches OR email matches)`. Omit absent conditions. Use parameters for search values.
- Paginate in MySQL. Eager-load roles. Use a stable default order by descending user ID. The page size defaults to 20 and accepts 1 through 100. The first page is 1. Custom sorting, unsupported filters and invalid pagination produce a 422 response. Treat commas, percent signs and underscores in search terms literally.

Example list item inside the shared `ApiResponse` collection. The ID and alias are illustrative.

```json
{
  "id": 41,
  "name": "Alex Hassan",
  "email": "alex@example.com",
  "status": 0,
  "role": {
    "id": 2,
    "name": "employee",
    "aliasName": "Employee"
  }
}
```

## Write safeguards

- Validate the requested role against the staff guard and authorize assignment separately from editing ordinary fields. Never accept direct permission grants.
- Create the account and assign its role in one transaction. On role change replace the assignment atomically. Revoke outstanding recovery codes when changing email.
- Prevent self-deactivation and self-promotion. Reject an attempt to disable or demote the last active `admin`. Serialize competing changes to the active admin set and check the invariant inside the transaction.
- Revoke access when disabling a user. Re-enabling restores login eligibility only. Retain historical references.

### Concurrency and access

Management writes lock the shared `web` admin role row first, then reload and lock the actor and target inside the transaction. This serializes checks against the last active admin. An inactive actor or a stale grant cannot authorize the next write. See the [current checks](ROLES_PERMISSIONS.md#access-checks-and-deferred-grants).

An existing account without a role remains visible with `role: null` for authorized repair. It cannot sign in. Staff login and protected requests require one supported role on the staff guard.

## Acceptance coverage

- [x] The list presents only the four requested columns. A changed role alias appears without changing authorization.
- [x] Search matches either field. When filtering inactive employees, an active admin matching only by email stays excluded. Test status `0`, role-only queries, combined filters, blank search, pagination and no results.
- [x] Reject malformed input and duplicate staff emails. The uniqueness check is scoped to the staff table.
- [x] Accept an eight-character password containing all three classes and no symbol. Reject seven characters or any missing required class.
- [x] Accept each supported image format at the size boundary. Reject an oversized image, an invalid image and unsupported extensions. Verify replacement rollback.
- [x] Reject an invalid role, unauthorized role change, self-deactivation and the loss of the last active admin, including concurrent requests.
- [x] Verify user edits via PUT and multipart `_method=PUT`. Omitting the avatar preserves its current path. A PATCH on the general user URL returns `405`.
- [x] The status subresource accepts PATCH. Repeating the same target state is safe. Updating the user cannot bypass status or password controls.
- [x] No deletion route exists. A caller with profile access alone cannot edit a user through the management API.
- [x] A failed role assignment rolls back user creation. Query count stays bounded as the page grows.

- [ ] Verify separate identities sharing an email once the client module exists.

## Implementation references

[Laravel 12 file validation](https://laravel.com/docs/12.x/validation#validating-files) · [Spatie Query Builder filters](https://spatie.be/docs/laravel-query-builder/v6/features/filtering)
