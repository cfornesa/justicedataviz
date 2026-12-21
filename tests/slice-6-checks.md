# Slice 6K — Admin Cross-Cutting Checks

This document describes the five cross-cutting check scripts for Slice 6 (Admin core), their run order, and what each check proves.

## Prerequisites

Every server-dependent check in this file — the signed-out sweep, the mutation check, and the no-break check (both its baseline creation and its comparison) — requires a server backed by a configured test database. Against an unconfigured server the admin entry returns 500 and the checks fail for that reason alone; that failure is a setup failure, not a check result.

The exact setup steps the scripts assume, verified against the code as it stands on this branch:

1. **Disposable configuration:** Create a config file in the shape that `jdv_find_config_path()` (in `lib/db.php`) reads. This function searches for a file by:
   - The `JDV_DB_CONFIG` environment variable path first, if set and readable
   - Otherwise, candidate paths: `~/jdv-test-config.php`, then parent directories of `__DIR__` (lib) and `DOCUMENT_ROOT` up to 5 levels, looking for `jdv-test-config.php`
   - The config file must return an array with a `database` section (host, database, username, password, charset) and an `admin` section (password_hash, code_root, data_dir, pending_dir, php_binary)

2. **Admin migration:** Run `php scripts/admin_migrate.php` (CLI only) to create the admin tables (`jdvtest_admin_revisions`, `jdvtest_admin_publishes`, `jdvtest_admin_drafts`, `jdvtest_admin_actions`, `jdvtest_admin_jobs`). This script uses `jdv_get_pdo()` from `lib/db.php` which reads the config via `jdv_find_config_path()`.

3. **Exhibit seed:** Run `php scripts/seed_all_exhibits.php` (CLI only) to populate the `exhibits` table. This script also uses `jdv_get_pdo()` for the database connection. Safe to re-run; uses upsert keyed on slug.

4. **Throwaway database:** The run may create and drop tables; use a dedicated test database that can be reset between runs.

5. **Direct serving:** Start the PHP development server with `php -S localhost:8000 -t public` — no router script argument. This ensures admin requests go through `public/owner-admin/index.php` which loads the admin bootstrap.

## Run Order

The checks must be run in this order to ensure proper setup and baseline establishment:

1. **admin_secrets_scan.php** — Fast, no dependencies, validates no secrets in codebase
2. **admin_nobreak_check.php** — Requires running server, establishes baselines
3. **admin_signed_out_sweep.php** — Requires running server, tests all routes unsigned
4. **admin_mutation_check.php** — Requires running server, tests mutation protection

## Check Descriptions

### 1. admin_secrets_scan.php

**Purpose:** Verify that no passwords, hash prefixes, tokens, or config values are committed to the repository, appear in test output, are logged in the database, or are exposed in job logs.

**What it proves:**
- No bcrypt hash prefixes (`$2y$`, `$2a$`) in PHP files
- No Argon2 hash prefixes (`$argon2i$`, `$argon2id$`) in PHP files
- No password assignments in config files (only `CHANGE_ME` placeholders)
- No tokens or API keys in PHP files
- `scripts/admin_hash.php` does NOT accept a password argument (reads from config only)
- No password/secrets in `admin_actions` table
- No password/secrets in `admin_jobs` table

**Exit codes:**
- 0: All checks passed (no secrets found)
- 1: At least one secret pattern detected

**Dependencies:** None (runs on filesystem and database if available)

---

### 2. admin_nobreak_check.php

**Purpose:** Verify that exhibit routes, home, sources, Plain View, embed, and query endpoints return the same status codes and body content as the baseline from `main` at pin `412856299882dd728003b89f9428d0eb727433bd`.

**What it proves:**
- Six exhibit routes return expected status and content
- Home page (`/`) returns expected status and content
- Sources page (`/sources`) returns expected status and content
- Plain View (`/<slug>?view=plain`) returns expected status and content
- Embed routes (`/<slug>/embed`) return expected status and content
- Query endpoint (`/api/query.php?exhibit=police-murders`) returns expected status and content
- No regressions in page rendering

**Cron expectations (printed for manual host comparison):**
- Police refresh: every 15 minutes (`*/15 * * * *`)
- Government killings: daily at 03:00 UTC (`0 3 * * *`)
- Media mentions: daily at 04:00 UTC (`0 4 * * *`)
- Gaza daily counts: every 6 hours (`0 */6 * * *`)
- ICE: daily at 05:00 UTC (`0 5 * * *`)

**Usage:**
```bash
# First run: establish baseline (requires configured test database server)
php admin_nobreak_check.php --url=http://localhost:8000 --update-baseline

# Subsequent runs: compare against baseline
php admin_nobreak_check.php --url=http://localhost:8000
```

**Exit codes:**
- 0: All routes match baseline
- 1: At least one route differs from baseline, or baseline creation failed on 5xx response

**Dependencies:** Running PHP server at the specified URL with configured test database. Baseline creation (`--update-baseline`) refuses to write a baseline if any response has a 5xx status.

---

### 3. admin_signed_out_sweep.php

**Purpose:** Verify that when signed out, only `GET /owner-admin/` returns the login form (200 OK), and all other routes return 404 with zero database or file changes.

**What it proves:**
- `GET /owner-admin/` returns 200 with login form (contains `type="password"`)
- All other routes (`/owner-admin/` with POST, HEAD, PATCH, query strings, guessable paths) return 404
- Guessable paths tested:
  - `/owner-admin/?v=cards`
  - `/owner-admin/?v=log`
  - `/owner-admin/?v=pending`
  - `/owner-admin/?v=week`
  - `/owner-admin/?v=photo`
  - `/owner-admin/?v=edit`
  - `/owner-admin/?v=history`
  - `/owner-admin/?v=job`
- All paths tested with:
  - Methods: GET, POST, HEAD, PATCH
  - Query variants: none, `?test=1`, `?token=fake123`
- Database snapshots before and after show zero changes
- File system snapshots before and after show zero changes

**Route table source:** The script reads routes from `lib/admin/routes.php` (explicit routes) and includes guessable paths from side-effect route handlers (`jdv_admin_police_routes()`, `jdv_admin_refresh_routes()`, `jdv_admin_edit_routes()`).

**Exit codes:**
- 0: All signed-out requests behave correctly
- 1: At least one request returned unexpected status

**Dependencies:** Running PHP server at the specified URL with configured test database.

---

### 4. admin_mutation_check.php

**Purpose:** Verify that every route that changes state is POST-only, and that mutations are protected by CSRF and Origin checks.

**What it proves:**
- GET requests to mutation routes do not change state (return login form or 404)
- POST requests without CSRF token are refused with no change
- POST requests with foreign Origin header are refused with no change
- Mutation routes tested:
  - Login (`action=login`)
  - Logout (`action=logout`)
  - Refresh (`action=refresh`)
  - Approve (`action=approve`)
  - Edit actions (`save_draft`, `publish`, `revert`, `discard_draft`, `publish_revision`)
- Database snapshots before and after show zero changes

**Exit codes:**
- 0: All mutation protections are in place
- 1: At least one mutation was not properly protected

**Dependencies:** Running PHP server at the specified URL with configured test database.

---

## Testing (K1-K3)

### K1: Each script passes on the merged tip locally

Run all four scripts against a local `php -S` server started with direct serving (no router script argument):

```bash
# Start server in background using direct serving
php -S localhost:8000 -t public &
SERVER_PID=$!
sleep 2

# Run all checks
php tests/admin_secrets_scan.php
php tests/admin_nobreak_check.php --url=http://localhost:8000 --update-baseline
php tests/admin_signed_out_sweep.php --url=http://localhost:8000
php tests/admin_mutation_check.php --url=http://localhost:8000

# All must exit 0
kill $SERVER_PID
```

### K2: Each script fails on a planted defect

Create temporary defects and verify each check catches them:

```bash
# For admin_signed_out_sweep.php
# Plant: Add a route that returns 200 when signed out
# Edit lib/admin/routes.php to add: ['name' => 'leak', 'path' => '/owner-admin/leak', 'method' => 'GET', 'auth' => false]
# Run: php tests/admin_signed_out_sweep.php --url=http://localhost:8000
# Expected: exit 1 (fails because /owner-admin/leak returns 200 instead of 404)
# Revert the edit

# For admin_mutation_check.php
# Plant: Make login accept GET
# Edit lib/admin/bootstrap.php to allow GET login
# Run: php tests/admin_mutation_check.php --url=http://localhost:8000
# Expected: exit 1 (fails because GET can mutate)
# Revert the edit

# For admin_secrets_scan.php
# Plant: Add a password hash to a config file
# echo "\$2y\$10\$somehash" >> config/config.local.php
# Run: php tests/admin_secrets_scan.php
# Expected: exit 1 (fails because hash prefix detected)
# Revert the edit (rm config/config.local.php)

# For admin_nobreak_check.php
# Plant: Modify an exhibit file
# echo "modified" >> public/data/police-murders.json
# Run: php tests/admin_nobreak_check.php --url=http://localhost:8000
# Expected: exit 1 (fails because hash differs)
# Revert: git checkout public/data/police-murders.json
```

All planted defects must be detected and then reverted.

### K3: Sweep route list matches route table exactly

Verify that the route list used by `admin_signed_out_sweep.php` matches the actual route table in `lib/admin/routes.php`:

```bash
# Count explicit routes in routes.php (5 routes)
# Count guessable paths (8 paths)
# Count methods per path
# Total: 5 + 8 * 2 + 4 extra methods = 29+ checks
# Run sweep and verify all routes are tested
```

The sweep's route list must be derived from the route table, so adding a route without updating the table will cause the sweep to fail.

---

## Existing Suite Compatibility

All existing test suites must continue to exit 0 in a clean checkout:

- `tests/admin_auth_test.php`
- `tests/admin_cards_test.php`
- `tests/admin_police_test.php`
- `tests/admin_runner_test.php`
- `tests/admin_edit_test.php`
- `tests/admin_revisions_test.php`
- `tests/admin_store_test.php`
- `tests/pipeline_core_test.php`
- `tests/deploy_fix_test.php`
- `tests/police_pending_test.php`
- `tests/police_approval_test.php`
- `tests/police_rooms_check.php`
- `tests/police_gate_check.php`
- `tests/police_query_test.php`
- `tests/probe_refresh_route_test.php`
- `php tests/validate_data_files.php --all-local`

Note: Database-backed suites report checks as "not run" and exit 0 when `JDV_TEST_DB` is not set.

---

## Notes

- The `admin_nobreak_check.php` baseline must be created from `main` at pin `412856299882dd728003b89f9428d0eb727433bd` with the same fixtures, on a database-configured server.
- The `#64` history-byte comparison flag (comments 7906731947 and 7908412330) remains open and is not addressed by these checks.
- No production code changes are made by these checks; defects found are reported as comments on the owning issue.
- The scripts are designed to run on both local `php -S` servers with direct serving (`-t public`, no router script) and the test host in #67 and #68.
