# Roles and permissions

[Requirements](../PRD.md) · [Authentication](ADMIN_AUTH.md) · [User management](USER_MANAGEMENT.md)

**Current implementation** — The role seeder, both alias columns and a unique single-role constraint are present. The read-only role selector and permission checks are implemented. The role-to-permission mapping remains pending.

## Approved decisions

Use Spatie Laravel Permission for dashboard staff. Seed exactly two roles, `admin` and `employee`. Assign one role per user. The seeder owns the permission catalog and the mapping between roles and permissions. The dashboard assigns existing roles to users. It has no role editor, permission editor or grant management API in this phase.

**The business permissions of `employee` are deliberately deferred.** A role name does not imply permission to view, change or disable users. Do not invent a default grant, seed a placeholder matrix as an approved policy or add a third role. Keep the role-to-permission mapping open until the business rules are defined.

## Identity and presentation

| Record | Stable identifier | UI label | Example only |
| --- | --- | --- | --- |
| `roles` | `name` | `alias_name` | `admin` → Admin |
| `roles` | `name` | `alias_name` | `employee` → Employee |
| `permissions` | `name` | `alias_name` | `view_users` → View users |

- Keep `name` stable for logic, authorization checks and seed lookups. Use `alias_name` solely as display text. Changing it must preserve record IDs, assignments and effective access.
- Add `alias_name` to **both** Spatie tables. Expose it as `aliasName` on both API objects. The React dashboard displays the alias, uses the role ID for form and filter values, and checks permission names for UI visibility.
- Protect each operation on the server using permission names. A hidden button cannot enforce access. Keep the acting user's permissions separate from the edited user's role.
- Example aliases are editable in seed data. Final UI wording and language remain open.

## Schema and relationships

Use a single staff guard. Use the same configured guard for staff roles and permissions. Keep the package's unique key on `(name, guard_name)` for each table.

| Table | Key fields | Rule |
| --- | --- | --- |
| `users` | `id` | One staff identity, independent from `clients` |
| `roles` | `id`, `name`, `alias_name`, `guard_name` | Two seeded records. Use `VARCHAR(150)` for the required alias |
| `permissions` | `id`, `name`, `alias_name`, `guard_name` | One stable key per capability, with a required display label |
| `model_has_roles` | `model_type`, `model_id`, `role_id` | Map the staff model and ID to exactly one role |
| `role_has_permissions` | `role_id`, `permission_id` | The seeder controls this many-to-many mapping |
| `model_has_permissions` | Spatie default pivot | Leave unused for this phase. Keep access role-based |

Keep the package's normal tables and relationships. For the staff model, enforce the one-role rule in the create and update Actions with a transaction, a lock on an existing user during changes and a single-role replacement. Never append a second role. Do not add a parallel `users.role_id` column.

## Seeder contract

1. Define the two role keys and the approved permission keys with aliases in version-controlled seed data.
2. Clear Spatie's permission cache. Upsert by `name` and `guard_name`, updating the display label in place.
3. Sync the explicitly approved permission set for each role. An undecided mapping must never be interpreted as an instruction to clear existing grants. Preserve user-to-role assignments.
4. Refresh the permission cache after a successful seed. Run the seeder again in tests and assert stable counts, IDs, aliases and grants.

## Access checks and deferred grants

| Operation | Current check | Decision |
| --- | --- | --- |
| View own profile | Authenticated active user, `GET /api/admin/auth/me` | Read-only. No self-service profile editor |
| Change own password | Authenticated active user, `PUT /api/admin/auth/password` | Verify the current password |
| List and inspect staff | `view_users` | Grant mapping pending |
| Create a user with an initial role | `create_users` and `assign_user_roles` plus target role authorization | Grant mapping pending |
| Edit name, email or avatar via `PUT /api/admin/users/{user}` | `update_users` | Grant mapping pending |
| Replace a role | `update_users` and `assign_user_roles` plus target role authorization | Grant mapping pending |
| Change status via `PATCH /api/admin/users/{user}/status` | `change_user_status` | Grant mapping pending |
| Read the two role options | Any of `view_users`, `create_users` or `update_users` | Read-only lookup |
| Edit roles, permissions or grants | No endpoint | Deferred |

The backend checks these provisional names. Tests grant them only to isolated role fixtures. The production seeder preserves the deferred mapping. Editing name, email or avatar with the same role requires `update_users` alone.

**Interim restriction for review** — Only an active admin with the relevant permissions may assign the admin role or modify an existing administrator. This prevents an employee from promoting themselves or changing an administrator’s recovery email. The role name alone grants no management access.

## Acceptance coverage

- [x] Repeated seeding preserves users and assignments and creates exactly the two expected roles on a fresh database.
- [x] Changing only `alias_name` changes displayed text without changing any permission decision.
- [x] Both role and permission resources expose `name` and `aliasName`. The selector supplies IDs without hardcoding.
- [x] A role replacement leaves one active assignment. Invalid roles, wrong-guard roles and direct grants are rejected.
- [ ] Test both access and denial for each operation once its grants are decided. No role or permission mutation endpoints are registered.

## Implementation references

[Spatie custom fields](https://spatie.be/docs/laravel-permission/v6/advanced-usage/extending) · [Spatie seeding](https://spatie.be/docs/laravel-permission/v6/advanced-usage/seeding)
