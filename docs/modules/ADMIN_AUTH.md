# Dashboard authentication

[Requirements](../PRD.md) · [User management](USER_MANAGEMENT.md) · [Roles and permissions](ROLES_PERMISSIONS.md)

## Account rules

- Both `admin` and `employee` sign in with an email address and password. Use the dashboard `users` identity only. A client account with the same email has an independent password and recovery flow.
- Create staff accounts through the dashboard. Do not expose public staff registration.
- Require an active user on every protected request. Disabling an account revokes its sessions and outstanding recovery codes. Reactivation requires a new login.
- Support profile viewing, profile editing, changing a known password and recovering a forgotten password by **email OTP**. The OTP is for recovery only.
- All new passwords must contain at least eight characters, one lowercase letter, one uppercase letter and one digit. Symbols are allowed and optional. Reuse `Password::min(8)->mixedCase()->numbers()` in creation, change and reset requests. At login verify the submitted credential against the stored hash.

## Proposed API contract

Prefix every path below with `/api/admin/auth`. Use Sanctum for authenticated requests. Select its browser session configuration when the dashboard and API domains are known.

| Method | Path | Access and input | Result |
| --- | --- | --- | --- |
| POST | `/login` | Public, `email` and `password` | 200, establish access and return the current user |
| POST | `/logout` | Authenticated | 204, end current session |
| GET | `/me` | Active staff | 200, current user with role and permissions |
| PATCH | `/me` | Active staff, proposed fields `name` and `avatar` | 200, updated profile |
| PUT | `/password` | Active staff, `currentPassword`, `password` and `passwordConfirmation` | 204, revoke other sessions |
| POST | `/forgot-password` | Public, `email` | 200, generic localized acknowledgment |
| POST | `/reset-password` | Public, `email`, `otp`, `password` and `passwordConfirmation` | 204, require a fresh login |

Use dedicated invokable controllers for operations such as login, logout and password recovery. A profile resource can use `show` and `update`. The profile endpoint must reject role, status and permission changes. Compare the camelCase confirmation field explicitly in the Form Request.

Return the user fields defined in [User management](USER_MANAGEMENT.md) plus the effective `permissions` array. Each permission includes `name` for UI checks and `aliasName` for display. The server checks permissions independently. Do not embed a fixed permission list in the dashboard.

Use generic localized failures for invalid credentials and inactive accounts. Return `401` for unauthenticated access, `403` for denied permissions, `422` for invalid input or an invalid recovery code and `429` for throttled requests. Rate-limit login, authenticated password changes, recovery requests and code verification.

## Email OTP recovery design

Use two requests for the full recovery flow. A resend repeats the first request. Verify and consume the code in the same operation that changes the password.

1. Normalize the email as on login. Apply throttling by normalized email and IP independently of whether the account exists. Return the same public response for validly formatted active, inactive and unknown addresses. Check response timing for observable differences during integration testing.
2. For an active staff member, generate a cryptographically random code. Bind it to that user and the password reset purpose. Store only a protected digest and invalidate the previous code. Send the code to the registered email outside the database transaction. Keep the code and password out of logs, URLs and API responses.
3. Accept `otp` as a string to preserve leading zeroes. Validate the new password before consuming the code. Recheck the active account and lock the recovery record while verifying it. Reject expired, replaced, exhausted and previously used codes with the same error.
4. Persist failed attempts even when verification fails. Exhaustion invalidates that code and leaves the account itself usable. A successful reset must update the password hash and consume the code atomically. Revoke existing sessions and require login again.
5. Invalidate pending codes on email change, password change or deactivation. A failed email delivery must invalidate only the failed issuance and allow a throttled retry. Do not introduce a queue for this phase.

**Proposed values, pending confirmation** — 6 numeric digits, 5 minutes of validity, 60 seconds between sends and 5 incorrect submissions per code. Keep rate limits across resends. The email delivery provider is undecided.

### Proposed persistence

| `admin_password_reset_otps` field | Purpose |
| --- | --- |
| `user_id` | Primary key and foreign key to `users.id`. One current recovery record per staff member |
| `code_digest` | Keyed digest bound to the user and recovery purpose |
| `expires_at` | Expiration time |
| `failed_attempts` | Count of unsuccessful checks for this issuance |
| `sent_at` | Timestamp for resend limits |

Delete the current record on successful use or invalidation. A missing record is an invalid code. Keep client recovery data separate.

## Acceptance tests to write

- [ ] A client cannot sign into the dashboard or reset a staff password with client credentials.
- [ ] Disabled users lose access on the next request. Re-enabling them never revives an old session.
- [ ] Logout ends the current session. A password change verifies the current password and revokes other sessions.
- [ ] Self-service edits cannot change role, permissions or activation status.
- [ ] Unknown, disabled and active emails receive the same acknowledgment. Only an active account receives an email.
- [ ] Verify leading zeroes, expiry, resends, exhausted attempts, throttling, mail failure and invalid confirmation.
- [ ] Two concurrent submissions of one correct OTP yield exactly one password change. The old password and existing sessions no longer work.
- [ ] Apply the same password boundary cases as the user creation tests.

## Implementation references

[Laravel 12 validation](https://laravel.com/docs/12.x/validation#validating-passwords) · [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum) · [OWASP password recovery guidance](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html)
