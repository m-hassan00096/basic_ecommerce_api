# ecommerce_basic · Backend development standards

**Laravel 12 · Monolithic REST API · MySQL**

The current project serves one Next.js store and one React dashboard through a Laravel 12 API. Use a single catalog, customer directory, inventory and order flow. Keep store identifiers and channel selection out of the current data model and API.

These standards apply to new endpoints and changes to existing endpoints. Code snippets illustrate conventions. They do not define which features or permissions a module must offer.

## Laravel 12 and Laravel Boost

Build the API with **Laravel 12.x**. Follow Laravel 12 conventions for application structure, routing, validation, Eloquent and testing. Prefer built-in framework features when they meet the requirements.

Use [Laravel Boost](https://laravel.com/docs/12.x/boost) as a development dependency for AI-assisted work. During initial project setup, run the following commands from the Laravel project root.

```bash
composer require laravel/boost --dev
php artisan boost:install
```

- Before implementing a change, confirm the installed framework and package versions. Use Boost’s **Application Info** when available. Boost 2.11.1 uses `php artisan about` and `composer show --direct` for this check in our workflow.
- Follow Boost’s generated guidelines and use **Search Docs** to check that the APIs you plan to use are available in those versions.
- Review the code against these project standards and run the relevant tests on Laravel 12.

## 1. Tiny Controllers

**Keep controllers tiny.** Each endpoint receives input, delegates the operation and returns the HTTP response. Apply the same rule to resource controllers and invokable controllers.

| Responsibility | Where it belongs |
| --- | --- |
| Authentication and route access | Middleware |
| Input validation and request authorization | Form Request |
| Resource ownership | Queries scoped to the authenticated actor |
| Business rules, writes and transaction boundaries | Action |
| Shared operations and payment provider integration | Service |
| Relationships, casts and reusable query scopes | Eloquent model |
| Public fields and field names | API Resource or Resource Collection |
| HTTP response format and status | `ApiResponse` and `HttpStatusCodeEnum` |
| Exception mapping and localized error responses | Central exception handler |

Keep inline validation, multi-step writes, transaction management, payment calls and response field mapping out of controllers. Moving that logic into private controller methods still leaves it in the controller.

### Use Laravel API resource methods

Resource controllers must use only the following public endpoint methods. Implement the subset the resource supports.

| HTTP method | Example path | Controller method | Purpose |
| --- | --- | --- | --- |
| GET | `/products` | `index` | List, search, filter, sort and paginate |
| POST | `/products` | `store` | Create a product |
| GET | `/products/{product}` | `show` | Read one product |
| PUT / PATCH | `/products/{product}` | `update` | Replace or partially update a product |
| DELETE | `/products/{product}` | `destroy` | Remove a product when deletion is supported |

- Use plural resource paths and singular controller names, such as `/products` and `ProductController`.
- Use `Route::apiResource()` with `only()` or `except()` when a resource supports a subset. If only one of PUT or PATCH is supported, register that update route explicitly and exclude `update` from the resource registration.
- Reserve `create` and `edit` for HTML form routes. Keep methods such as `getAll`, `getById`, `save`, `delete` and `searchProducts` out of API controllers.
- Keep search on `index`. For example, use `GET /products?filter[search]=linen`.

### Use invokable controllers when needed

When a distinct operation falls outside the resource methods, give it a dedicated controller with one public endpoint method, `__invoke()`. Name the class after the operation, such as `LoginController`, `LogoutController` or `ChangePasswordController`.

The following examples assume an authenticated admin route group with the relevant permission checks. Imports and route prefixes are omitted.

```php
Route::apiResource('products', ProductController::class)
    ->only(['index', 'store', 'show', 'update']);

Route::put('auth/password', ChangePasswordController::class);
```

The product route above deliberately excludes deletion. The password route points directly to the invokable class.

**Resource example — ProductController**

```php
public function store(
    StoreProductRequest $request,
    CreateProductAction $action,
): JsonResponse {
    $product = $action->execute($request->validated());

    return ApiResponse::success(
        data: new ProductResource($product),
        status: HttpStatusCodeEnum::CREATED,
    );
}
```

**Single operation — ChangePasswordController**

```php
public function __invoke(
    ChangePasswordRequest $request,
    ChangePasswordAction $action,
): JsonResponse {
    $action->execute($request->user(), $request->validated());

    return ApiResponse::success(
        message: __('auth.password_changed'),
        status: HttpStatusCodeEnum::OK,
    );
}
```

The helper signatures and enum cases illustrate the intended contract. Actions return application results or raise exceptions. They never construct HTTP responses.

## 2. Project structure

Keep Laravel's standard directory layout. Group related classes by feature when useful.

| Location | Convention |
| --- | --- |
| `routes/api.php` | Register the admin and storefront route groups |
| `routes/admin.php` | Dashboard routes |
| `routes/storefront.php` | Customer-facing routes for the store |
| `app/Http/Controllers/Admin/` | Dashboard controllers |
| `app/Http/Controllers/Storefront/` | Storefront controllers |
| `app/Http/Requests/`, `app/Http/Resources/`, `app/Http/Middleware/` | HTTP input, output and access checks |
| `app/Actions/`, `app/Services/`, `app/Models/` | Use cases, integrations and persistence |
| `app/Enums/`, `app/Exceptions/`, `app/Helpers/` | Typed values, exceptions and shared helpers |
| `lang/{locale}/`, `tests/Feature/` | Translations and API feature tests |

Keep the initial implementation synchronous. Defer application Jobs, Events, Listeners, Repositories and Policies until a concrete requirement justifies them.

## 3. API contract

- Use English identifiers. Use `camelCase` for public request and response keys, validation error keys, filters, sort fields and pagination metadata. Use `snake_case` for database columns.
- Use a Form Request for input rules. Pass only validated fields and explicitly map writable fields. Derive the authenticated actor from the request.
- Use API Resources for model data and Resource Collections for lists. Expose fields explicitly. Avoid returning raw models or database rows.
- Use `ApiResponse` for a consistent JSON envelope and `HttpStatusCodeEnum` for HTTP statuses. Preserve pagination metadata and avoid nested `data.data` wrappers.
- Localize user-facing messages, including validation and business errors. Keep translation keys stable.
- Handle exceptions centrally. Keep SQL, stack traces, credentials and provider internals out of client responses.

| Meaning | HTTP status |
| --- | --- |
| Success with a response body | 200 |
| Resource created | 201 |
| Success with an empty response body | 204 |
| Authentication required | 401 |
| Permission denied | 403 |
| Resource missing or outside the caller's visible scope | 404 |
| Conflict with current state | 409 |
| Validation failed | 422 |
| Rate limit exceeded | 429 |

A `204` response has no JSON envelope. For a successful deletion that returns a message, use `200`.

## 4. Index endpoints

Use **Spatie Query Builder** (`spatie/laravel-query-builder`) for filtering, search and sorting. Apply pagination in the database.

```http
GET /products?filter[search]=linen&filter[categoryId]=8&sort=-createdAt&page=2&perPage=20
```

1. Start with the records the caller may access. Group search conditions so an `orWhere` cannot bypass that scope.
2. Allowlist filters and sorts. Explicitly implement `filter[search]` over the approved searchable fields.
3. Map public names such as `categoryId` and `createdAt` to `category_id` and `created_at`.
4. Validate and cap `perPage`. Use a deterministic order with a unique tie-breaker.
5. Eager-load the relationships the response needs. Keep database queries out of Resource serialization.

## 5. Authentication and authorization

- Use **Laravel Sanctum** for authentication and **Spatie Laravel Permission** (`spatie/laravel-permission`) for dashboard roles and permissions.
- Enforce access on the backend. Check the permission for the operation even when the dashboard hides its button.
- Enforce customer ownership for list, detail and write operations. Look up an order through the authenticated client's orders. Never trust a submitted `clientId` as proof of ownership.
- Keep dashboard and storefront access separate. Check the domain setup for each frontend. Sanctum SPA cookie authentication requires the frontend and API to share a parent domain.

## 6. Database and commerce integrity

- Use foreign keys and unique constraints for database invariants. Index frequent lookups and joins.
- Use booleans for two-state flags and integer-backed PHP enums with `TINYINT` for small numeric status sets. Document the meaning of each public enum value.
- Calculate totals on the server using exact monetary values. Preserve the purchased variant, unit price and quantity on each order line.
- Wrap related writes in a transaction. For shared stock, lock the affected variant rows or use a conditional atomic update. Check availability inside the protected operation.
- Make checkout retries idempotent. Enforce uniqueness in the database, return the original result for a matching retry and reject a reused key with different input.
- Keep external payment calls outside database transactions. Verify provider callbacks, match the order, amount and currency, and process each confirmed payment only once.

## 7. Pull request checklist

Apply the checks relevant to the change.

- [ ] The change follows Laravel 12 conventions and uses APIs supported by the installed package versions.
- [ ] Each route uses an allowed resource method or a dedicated `__invoke()` controller.
- [ ] Controllers delegate business logic. Form Requests validate input and Resources shape output.
- [ ] Public keys use `camelCase`, database fields use `snake_case` and messages are localized.
- [ ] Feature tests cover success, invalid input and relevant authentication, permission and ownership failures.
- [ ] List tests cover supported filters, search, sorting and pagination. Check query counts for N+1 regressions.
- [ ] Critical writes have rollback and retry tests. When two customers request the last unit, only one purchase can succeed.
- [ ] Replaying a payment callback leaves the order, payment and stock unchanged after the first successful processing.

## 8. Git branching strategy

| Branch | Purpose |
| --- | --- |
| `main` | Production releases |
| `development` | Integration of reviewed features |
| `NNNN-<type>/<topic>` | Numbered work branch, starting with `0001-feature/user-management` |

Before creating any new work branch, check the remote branches and pull request history, including closed pull requests. Take the next unused number above the highest prefix across **all** branch types. Use four digits with leading zeroes. For example, after `0001-feature/user-management`, the next branch starts with `0002-`. Never recycle a number from a merged or deleted branch. Record the branch name in the handoff so its number survives cleanup.

Keep `main` and `development` as the permanent branch names. Existing branches such as `feature/admin-auth` and the pre-split backup retain their original names.

1. Start each feature from the latest `development`. Use lowercase names with hyphens. Keep framework setup separate from module changes.
2. Commit the feature code, migrations, tests and related documentation together on its branch. Update the PRD and handoff to distinguish planned work from verified behavior.
3. Run focused checks and the full suite. Test database changes on a disposable MySQL database. Review the diff and open a pull request targeting `development` with test results and setup notes.
4. Merge after review and successful checks. Release from `development` to `main` through a separate pull request. Preserve shared history and avoid force pushes.

## Framework references

[Laravel 12 controllers](https://laravel.com/docs/12.x/controllers) · [API Resources](https://laravel.com/docs/12.x/eloquent-resources) · [Sanctum](https://laravel.com/docs/12.x/sanctum) · [Spatie Permission](https://spatie.be/docs/laravel-permission) · [Spatie Query Builder](https://spatie.be/docs/laravel-query-builder)
