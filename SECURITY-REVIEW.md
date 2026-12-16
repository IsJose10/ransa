# Security review

**Date:** 2026-12-16
**Scope:** Read-only review of the current application code and worktree. No
exploitation or application changes were performed.

## Findings

### HIGH — Users can grant themselves the Administrator role

**Location:** [`apli_roles_l.php`](./apli_roles_l.php#L3), especially lines 5–13;
the role check is in [`conexion.php`](./conexion.php#L37).

The endpoint accepts role-assignment operations from any authenticated session
without verifying that the caller is an administrator. A caller who knows the
Administrator role ID can assign it to their own account. The shared
`ransaIsAdministrator()` check trusts membership in a role named
`Administrador`, so this can then unlock administrator-only endpoints such as
user creation and per-user application permission changes.

**Recommendation:** Enforce administrator authorization server-side before
changing role assignments, and review the other role-management endpoints for
the same missing check. Do not rely solely on a role name that users can assign
to themselves.

### HIGH — Application visibility is not enforced by `dotacion_api.php`

**Location:** [`contexto.php`](./contexto.php#L33) and
[`dotacion_api.php`](./dotacion_api.php#L4), particularly lines 58–65, 89–111,
and 156–170.

The per-user application exceptions filter the sidebar, but the API checks only
that a session is authenticated. A user whose application access is hidden can
still request collaborator or approval data directly and reach API mutations.
The API's CSRF token does not replace authorization; an authenticated user can
obtain their own token through the bootstrap GET action.

**Recommendation:** Check the caller's effective per-user application access on
every protected API action and reject requests without permission. Keep CSRF
validation as a separate control.

## Template usage

No unused Pug page or content template was found:

- All 35 files in `src/pug/pages/` are build entries and have matching
  navigation routes in `src/pug/partials/_nav-data.pug`.
- All 49 files in `src/pug/partials/content/` are included by page templates.
- The shared Pug layouts and navigation/header partials are referenced by the
  page templates.

`profile.pug` is used and linked in the navigation, but its profile screen is a
static template rather than a connected user-profile management module.

## Limitations

This was a static code review, not a penetration test. No application code,
permissions, or database records were changed as part of the review.
