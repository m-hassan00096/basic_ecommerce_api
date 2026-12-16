# Dashboard authentication

[Requirements](../PRD.md) · [User management](USER_MANAGEMENT.md) · [Roles and permissions](ROLES_PERMISSIONS.md)

**Integrated into `development` through [PR #1](https://github.com/m-hassan00096/basic_ecommerce_api/pull/1)** — All six endpoints below. See [session setup](../../README.md#dashboard-sessions) and [SMTP configuration](../../README.md#password-changes-and-recovery). Production mail delivery and React integration remain open.

## Account rules

- Both `admin` and `employee` sign in with an email address and password. Use the dashboard `users` identity only. A client account with the same email has an independent password and recovery flow.
- Create staff accounts through the dashboard. Do not expose public staff registration.
- Require an active user on every protected request. Disabling an account revokes its sessions and outstanding recovery codes. Reactivation requires a new login.
- The staff profile is read-only. Keep `GET /api/admin/auth/me` for the dashboard and omit the edit form and all profile write routes. Changing a known password and recovering a forgotten password by **email OTP** are separate operations.
- All new passwords must contain at least eight characters, one lowercase letter, one uppercase letter and one digit. Symbols are allowed and optional. Reuse `Password::min(8)->mixedCase()->numbers()` in creation, change and reset requests. At login verify the submitted credential against the stored hash.

## Approved API contract

Prefix every path below with `/api/admin/auth`. Use Sanctum for authenticated requests. Select its browser session configuration when the dashboard and API domains are known.

| Method | Path | Access and input | Result |
| --- | --- | --- | --- |
| POST | `/login` | Public, `email` and `password` | 200, establish access and return the current user |
| POST | `/logout` | Authenticated | 204, end current session |
| GET | `/me` | Active staff | 200, current user with role and permissions |
| PUT | `/password` | Active staff, `currentPassword`, `password` and `passwordConfirmation` | 204, revoke other sessions |
| POST | `/forgot-password` | Public, `email` | 200, generic localized acknowledgment |
| POST | `/reset-password` | Public, `email`, `otp`, `password` and `passwordConfirmation` | 204, require a fresh login |

Use dedicated invokable controllers for operations such as login, logout and password recovery. Register only `GET /me` for profile retrieval. Staff record changes go through the separately authorized [user management endpoint](USER_MANAGEMENT.md#approved-api-contract). Signing in alone never grants edit access. Compare the camelCase confirmation field explicitly in the Form Request.

Return the user fields defined in [User management](USER_MANAGEMENT.md) plus the effective `permissions` array. Each permission includes `name` for UI checks and `aliasName` for display. The server checks permissions independently. Do not embed a fixed permission list in the dashboard.

Use generic localized failures for invalid credentials and inactive accounts. Return `401` for unauthenticated access, `403` for denied permissions, `422` for invalid input or an invalid recovery code and `429` for throttled requests. Rate-limit login, authenticated password changes, recovery requests and code verification.

## Rate limits and session handling

| Endpoint | Current limits |
| --- | --- |
| Login | 5 per email and IP pair per minute, 30 per IP per minute |
| Change password | 5 per staff ID per minute, 30 per IP per minute |
| Forgot password | 1 per email per minute, 6 per email per hour, 20 per IP per minute |
| Reset password | 10 per email per 15 minutes, 30 per IP per minute |

Limits count requests, including successful ones. They use normalized email addresses and apply to unknown addresses too. A new code starts with zero incorrect submissions. The independent reset request limit carries across resends.

A password change rotates the current session. A reset revokes every session belonging to that account. Save staff changes through an Eloquent `User` instance inside the write transaction. The model's update hook invalidates outstanding codes on email change and clears codes, database sessions and personal access tokens on password change or deactivation. Bulk query updates bypass the hook.

## Email OTP recovery design

Use two requests for the full recovery flow. A resend repeats the first request. Verify and consume the code in the same operation that changes the password.

1. Normalize the email as on login. Apply throttling by normalized email and IP independently of whether the account exists. Return the same public response for validly formatted active, inactive and unknown addresses. Check response timing for observable differences during integration testing.
2. For an active staff member, generate a cryptographically random code. Bind it to that user and the password reset purpose. Store only a protected digest and invalidate the previous code. Send the code to the registered email outside the database transaction. Keep the code and password out of logs, URLs and API responses.
3. Accept `otp` as a string to preserve leading zeroes. Validate the new password before consuming the code. Recheck the active account and lock the recovery record while verifying it. Reject expired, replaced, exhausted and previously used codes with the same error.
4. Persist failed attempts even when verification fails. Exhaustion invalidates that code and leaves the account itself usable. A successful reset must update the password hash and consume the code atomically. Revoke existing sessions and require login again.
5. Invalidate pending codes on email change, password change or deactivation. A failed email delivery must invalidate only the failed issuance and allow a throttled retry. Do not introduce a queue for this phase.

**Approved OTP policy** — Use a 6-digit code that expires after 5 minutes. Require at least 60 seconds between sends. Invalidate the code on the fifth incorrect submission. Keep rate limits across resends. The email delivery provider is undecided.

### Recovery storage

| `admin_password_reset_otps` field | Purpose |
| --- | --- |
| `user_id` | Primary key and foreign key to `users.id`. One current recovery record per staff member |
| `code_digest` | Keyed digest bound to the user and recovery purpose |
| `expires_at` | Expiration time |
| `failed_attempts` | Count of unsuccessful checks for this issuance |
| `sent_at` | Timestamp for resend limits |

Delete the current record on successful use or invalidation. A missing record is an invalid code. Keep client recovery data separate.

The request schedules lookup, issuance and SMTP through Laravel's `defer` helper. The generic response includes its content length so clients can finish reading it before mail delivery. Check response timing again behind the deployed HTTP server and proxy. The database holds an HMAC of the purpose, user ID, registered email, issue time and code. Failed delivery deletes only the matching digest.

## Acceptance coverage

- [ ] A client cannot sign into the dashboard or reset a staff password with client credentials.
- [x] Disabled users lose access on the next protected request.
- [x] Revoking existing sessions when disabling a user prevents reactivation from restoring old access.
- [x] Login rotates the session and returns the authenticated user. Invalid credentials and inactive accounts receive the same generic error. Repeated attempts are throttled.
- [x] Logout ends the current session and returns an empty 204 response.
- [x] A password change verifies the current password and revokes other sessions.
- [x] `GET /me` returns the authenticated user, role and effective permissions. Requests to write to `/me` return `405` and leave the user unchanged.
- [x] Unknown, disabled and active emails receive the same acknowledgment. Only an active account receives an email.
- [x] Test six digits including leading zeroes, expiry at 5 minutes, a blocked resend after 59 seconds, an allowed resend after 60 seconds and invalidation on the fifth wrong attempt. Cover throttling, mail failure and invalid confirmation.
- [x] Two concurrent submissions of one correct OTP yield exactly one password change. The old password and existing sessions no longer work.
- [x] Change and reset accept eight mixed-case alphanumeric characters. Both reject a short password or a missing character class.
- [x] A write failure rolls back the password change, session and token revocation, and code consumption together.
- [x] Reuse the same password boundary cases for user creation.

## Implementation references

[Laravel 12 validation](https://laravel.com/docs/12.x/validation#validating-passwords) · [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum) · [OWASP password recovery guidance](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html)
