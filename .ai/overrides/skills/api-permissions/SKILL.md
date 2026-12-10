---
name: api-permissions
description: 'Use when adding, changing, or retiring permission records in permission migrations, choosing between the web and API guards, or adding, changing, or removing authenticated API endpoints that use permission checks. Covers API permission allowlist maintenance and preventing non-API features from receiving API-guard permissions. Do not use for authorization changes unrelated to permission records or API endpoints.'
user-invocable: false
license: Elastic-2.0
metadata:
    author: canyongbs
---

# API Permissions

## Identify API permission use

- Treat the registered authenticated API routes and their controllers as the source of truth. Compare the route list with the API documentation to catch missing or undocumented endpoints; schemas alone do not establish an endpoint.
- Trace each endpoint through its controller and any downstream policy or Gate checks to the exact permission names it uses. Count only checks reached by the endpoint; a policy method that no API handler calls does not justify an API permission.
- Account for permissions shared across endpoints or resources. For example, advisory severity and status endpoints use the `settings` permission family, while advisory and advisory-update endpoints share the `advisories` family.
- Do not infer API support from a URL containing `/api/`. Distinguish authenticated API-guard routes from public endpoints and routes using web authentication.

## Choose permission guards

- Add a permission with the `api` guard only when an authenticated API endpoint actually checks that ability.
- Do not mirror permissions into the `api` guard just because a feature adds a permission for the web application. For a web-only or otherwise non-API feature, create only the permission records required for that surface; do not create an API-guard copy.
- A matching web permission, permission group, model, or feature name is not evidence that an API permission is needed. `PermissionDescription` describes web-guard permissions and is not an API permission inventory.
- A licensed feature still needs API permissions when its authenticated endpoints are implemented and those endpoints check them; licensing availability is a separate access check.

## Maintain the allowlist

- Keep the API permission allowlist and its focused regression test aligned with the permissions required by the supported authenticated API endpoints. The current cleanup allowlist is in `database/migrations/2026_12_07_234802_seed_permissions_prune_unused_api_permissions.php`.
- Maintain the final expected API permission set in `app-modules/authorization/tests/Tenant/Unit/ApiPermissionAllowlistTest.php`. This test must run against a tenant after the full migration history so it catches unsupported permissions introduced by later seed migrations.
- When changing API endpoints or their authorization, review both additions and removals from the allowlist. Do not retain a permission solely because it exists in the web guard or because an unused policy method declares it.
- Do not edit a permanent migration after it has shipped. For a later API feature, add only the required API permissions through a new permission migration and update the focused test that asserts the API permission set.
- When removing API permissions, leave web-guard records intact and account for existing assignments and the permission cache.

## Verify

- Confirm the allowlist matches endpoint authorization, not merely permission groups or policy declarations.
- Run `app-modules/authorization/tests/Tenant/Unit/ApiPermissionAllowlistTest.php` and affected API authorization tests. In API tests, use `Tests\actingAsApiUser()` rather than mocking a Sanctum token.
- Keep the Bruno collection synchronized when API routes change, following `.ai/rules/api.md`.
