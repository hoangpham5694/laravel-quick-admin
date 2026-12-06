# Changelog

## Unreleased

### Added

- Optional Shadcn Admin template based on Sat Naing’s v2.2.1, selected with `LQA_TEMPLATE=shadcn-admin`.

- Versioned CRUD schema overrides, opt-in async relation lookup, private uploads and transactional bulk deletion.
- Host generator templates, selective component publishing and tracked scaffold updates with diffs and backups.
- Optional Remember me on the LQA login form, with a configurable seven-day cookie lifetime.

- Laravel 12/13 admin package with isolated Inertia React UI, admin sessions, profile and account management, sidebar management, search and per-admin database notifications.
- Installer dry run, scaffold manifest and diagnostics. Optional reCAPTCHA v3 and Turnstile support on login.
- Inertia UI and CRUD generation from Eloquent models or database tables, including server-side search, sorting, filtering, pagination and route/menu integration.
- `lqa:export-menu` and `lqa:import-menu` for moving versioned menu snapshots between hosts.
- `lqa:generate-search-provider` for adding generated CRUD modules to Quick navigation.
- `lqa.super-user` middleware and Composer archive, CI and deploy/rollback fixtures.

### Authorization change

- Signed-in admins have CRUD access by default. A host can restrict regular admins with resource Gates and scope. Super users retain full access to generated CRUD.
- Admin-account management, menu management and routes attached to `lqa.super-user` require a super user.
- Before an upgrade, apply explicit restrictions to resources that previously relied on missing Gate or scope mappings to deny access. See the [upgrade guide](README.md#10-upgrade-published-scaffold-and-troubleshoot).
