# Basic E-commerce API

Laravel 12 REST API for one Next.js store and one React dashboard. This repository contains the backend only.

## What runs today

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/health` | JSON liveness check |
| GET | `/sanctum/csrf-cookie` | Initialize a first-party session |
| POST | `/api/admin/auth/login` | Sign in with staff email and password |
| GET | `/api/admin/auth/me` | Read the active user's profile, role and permissions |
| POST | `/api/admin/auth/logout` | Invalidate the current session and return 204 |
| PUT | `/api/admin/auth/password` | Check the current password, rotate this session and revoke other sessions |
| POST | `/api/admin/auth/forgot-password` | Request a six-digit email code with a generic acknowledgment |
| POST | `/api/admin/auth/reset-password` | Consume the code and require a fresh login |

### Staff management

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/admin/users` | Paginate and filter by status, role ID and name or email |
| GET | `/api/admin/users/{user}` | Read one staff record including its avatar URL |
| POST | `/api/admin/users` | Create an account and assign exactly one seeded role |
| PUT | `/api/admin/users/{user}` | Update name, email, role and optional avatar |
| PATCH | `/api/admin/users/{user}/status` | Set the target status to 0 or 1 |
| GET | `/api/admin/roles` | Read the two role options |

The seeder creates `admin` and `employee` without adding accounts or granting permissions. A fresh installation denies management requests until the [permission mapping](docs/modules/ROLES_PERMISSIONS.md#access-checks-and-deferred-grants) is approved and seeded. There are no default credentials or public staff registration.

See the [user management contract](docs/modules/USER_MANAGEMENT.md) for request fields and examples. For public avatars run `php artisan storage:link` once and configure `APP_URL`. Allow uploads of at least 5 MiB at the PHP and HTTP server layers, with extra headroom for the multipart request. Send avatar changes as multipart POST with `_method=PUT` when needed.

### Clients and saved addresses

The [client contract](docs/modules/CLIENTS.md#api-contract) covers dashboard contact management under `/api/admin/clients`, customer registration and sessions under `/api/storefront/auth`, and customer addresses under `/api/storefront/addresses`. Both frontends use the first-party CSRF cookie flow. Set `PHONE_COUNTRY_CODE` before importing contacts. Local numbers default to Egypt (`20`). Customer codes use the SMTP mailer.

Only clients without linked orders can be soft-deleted. Reactivate a suspended customer before deleting or replacing the phone. Eligible deletion releases the contact details for a new record. Guest checkout and the Orders tab are scheduled for the orders phase.

### Categories

Use the [category API](docs/modules/CATEGORIES.md) for dashboard management at `/api/admin/categories` and public browsing at `/api/storefront/categories`. Run `php artisan migrate` and set up the public storage link for images. Staff need explicit category grants. The [product plan](docs/modules/PRODUCTS.md) allows unclassified products, a root alone or a root and child. The existing child-only guard will be extended in the products phase. An active assignment blocks deactivation of the affected category path.

## Local setup

Use PHP 8.2 or newer within the locked dependencies' supported versions, Composer 2 and a dedicated MySQL database. Enable PDO MySQL, mbstring, fileinfo, XML and the extensions reported by Composer. The default tests also need PDO SQLite.

1. Install the locked dependencies with `composer install`.
2. Copy `.env.example` to `.env` if needed. Set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` for a new development database.
3. Run `php artisan key:generate` once for the new local environment.
4. Run `php artisan migrate --seed`. Repeated role seeding preserves existing role IDs, staff assignments and grants.
5. Run `php artisan serve` and open [the API health check](http://localhost:8000/api/health).

The local defaults allow browser origins `http://localhost:5173` and `http://localhost:3000`. Keep the API and browser on the same hostname in development. Configure `CORS_ALLOWED_ORIGINS` with explicit origins including the scheme. Configure `SANCTUM_STATEFUL_DOMAINS` with hostnames and ports. Confirm deployment domains and the shared cookie domain before using the dashboard across subdomains.

### Dashboard sessions

Use a first-party browser session. With Axios, configure `withCredentials: true`, `withXSRFToken: true` and `Accept: application/json`. Request the CSRF cookie, sign in with `email` and `password`, then request `/api/admin/auth/me`. Send the current CSRF token on write requests. The dashboard uses the session cookie and receives no bearer token.

A staff account must be active and have one role. Login attempts are limited to 5 per minute for a normalized email and IP pair, and 30 per minute per IP. Invalid credentials, inactive accounts and missing roles produce the same validation failure. Use `role.name` for logic, `role.aliasName` for display and `permissions` for UI checks.

### Password changes and recovery

Use the [dashboard authentication contract](docs/modules/ADMIN_AUTH.md#approved-api-contract) for the JSON request fields. Send the OTP as a six-character string. Keep passwords and codes in the request body. The code expires in five minutes. Request another after 60 seconds. Five incorrect attempts invalidate the code.

Keep `SESSION_DRIVER=database` on the application database and use a shared cache such as `CACHE_STORE=database` across API instances. Apply the new migration with `php artisan migrate`. Keep the same application key on each instance.

Recovery explicitly uses Laravel's `smtp` mailer to avoid writing codes to the default log mailer. Point `MAIL_HOST` and `MAIL_PORT` at an SMTP capture service for local work. For delivery, configure the provider's SMTP scheme, host, port, credentials and sender in the environment. Delivery runs after the response in the same PHP process. No queue worker is needed. A failed SMTP send invalidates that issuance. The HTTP acknowledgment does not confirm delivery.

## Verification

- `composer test` runs the suite with in-memory SQLite by default. Use a dedicated disposable database for any MySQL override. Tests recreate tables.
- `php artisan route:list --path=api` lists the implemented application endpoints.
- `composer check-platform-reqs` verifies the actual PHP runtime against installed packages.
- `vendor/bin/pint --dirty` formats changed PHP files.
- `php artisan boost:install --guidelines --mcp` generates local agent guidelines and MCP settings. Laravel Boost is a development dependency. Keep generated editor files local.

## Project documentation

[Backend standards](STANDARDS.md) · [Requirements](docs/PRD.md) · [Handoff and test results](docs/HANDOFF.md) · [Authentication](docs/modules/ADMIN_AUTH.md) · [Users](docs/modules/USER_MANAGEMENT.md) · [Roles and permissions](docs/modules/ROLES_PERMISSIONS.md) · [Client API](docs/modules/CLIENTS.md) · [Categories](docs/modules/CATEGORIES.md)

The application skeleton comes from [Laravel](https://github.com/laravel/laravel/tree/v12.12.2). See the [Laravel notice](docs/LARAVEL_NOTICE.md).
