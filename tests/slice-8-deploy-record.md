# Slice 8L — Test-Host Deploy Record (Admin Track Only, Issue #110, Milestone 15)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier ("Orchestrator — Gemini Neon High")
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-28` (`2026-12-28T06:57:36Z` start)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-8/host-deploy`
- **Verified `origin/main` pin:** `861e5167aee3051aab5ab0a0de2d882db7ae4fa6` (verified via `git ls-remote origin refs/heads/main`)
- **Last deployed base:** `d939cbac293a13a2b26a7b6e8214596f8b7ac957` (Slice 7N Act 4, `#96`)
- **Scope:** **ADMIN TRACK ONLY** (governed by `#110` scope record `issuecomment-8142062969`). Deploys merged `#97`, `#99`, `#100`, `#101`, `#102`, `#103` to `https://test.justicedataviz.com` (`u276695328`, Hostinger Cloud Startup) via hPanel File Manager + hPanel Custom Cron Jobs. Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, `public_html/data/`, `var/pending/police/`, and `/home/u276695328/jdv-police-photo-cache` are never touched.
- **Not applicable in this run (`issuecomment-8142062969`):**
  - AI migration and provider key placement: **not applicable** — admin track only (AI track `#106`–`#108` is not built).
  - Owner walk item "one AI proposal approve and revert": **not applicable** — deferred to a later deploy after `#108`.
  - `scripts/refresh_exhibit_body.php`: **not run / not needed** — zero files under `exhibits/` changed since Act 4.
- **Pass test:** Test host serves the merged tip (`861e5167` + surgical `?v=1.8.0` cache-bust on `lib/admin/view.php`), all 9 deployed file SHA-256 digests match, standing cron list is identical BEFORE and AFTER, all automated checks pass (public no-break routes, signed-out admin sweep, pending/config not web-reachable, corrected `/sources` `#97` honesty note), and Police record and week counts are at parity BEFORE and AFTER.
- **Kill lines:** Any hash mismatch; any cron change; any host config value exposed or reachable; any touch of the live domain; any upload of `public/data/police-*` or photos from the repo.
- **Assumptions:**
  - `lib/honesty_notes.php` lives at `/home/u276695328/jdv-test/lib/honesty_notes.php` with no shadow copy under `domains/test.justicedataviz.com/lib/` (verified in Step 2).
  - `public/assets/shell.css` (`?v=1.6.0`) and `public/assets/design/tokens.css` (`?v=1.3.0`) did not change since Act 4, so only the new `admin.css` reference in `lib/admin/view.php` needs a cache-bust bump (`?v=1.0.0` → `?v=1.8.0`).
  - Pre-existing Slice 6 `HEAD /owner-admin/` returning `200` (expected `404` in `tests/admin_signed_out_sweep.php`) is recorded verbatim if unchanged; no test or unrelated file is modified.
  - Pre-existing untracked workspace files (`VALIDATION-RECORD-slice-3L.md`, `lib/query/police-murders.php.backup`, `slice-6d-work/`, `slice-6e-work/`) are left untouched and never staged.

---

## Step 0 — Verify Pin, Cut Branch & Derive Exact 9-File Deploy Set (`2026-12-28T06:57:36Z`)

- `git ls-remote origin refs/heads/main` → `861e5167aee3051aab5ab0a0de2d882db7ae4fa6` (exact pin match).
- `git ls-remote origin refs/heads/slice-8/host-deploy` → empty (confirmed absent remotely).
- Cut branch `slice-8/host-deploy` from `861e5167aee3051aab5ab0a0de2d882db7ae4fa6`; `git rev-parse HEAD` confirmed exact match.
- `git diff --stat d939cbac293a13a2b26a7b6e8214596f8b7ac957..861e5167aee3051aab5ab0a0de2d882db7ae4fa6`: 25 files changed (`9` deployable code/asset files, `16` excluded non-deployable files: `AGENTS.md`, `README.md`, `assets/logo-justice-data-viz.jpg`, 6 `docs/*`, 7 `tests/*`).
- Zero `public/data/police-*` files, zero photos, zero `exhibits/*` files, zero `sql/*` files, and zero config/htaccess files in the deploy set.

### Exact 9-File Deploy Set (Pin `861e5167` SHA-256 & Bytes)

| # | Source path | Host destination | Bytes (pin) | Pin `861e5167` SHA-256 | Issue(s) |
| ---: | --- | --- | ---: | --- | --- |
| 1 | `lib/admin/cards.php` | `jdv-test/lib/admin/cards.php` | `15,086` | `deff9929f503ab4813c440b0705d0429a5d6e147a5c85649677ef628387a2e6e` | `#99`, `#103` |
| 2 | `lib/admin/edit.php` | `jdv-test/lib/admin/edit.php` | `19,175` | `8205e5582027caec811b8ff29c7ed609047d8c5160ac3e1ddb3daa7ecfa0c39d` | `#100`, `#103` |
| 3 | `lib/admin/police.php` | `jdv-test/lib/admin/police.php` | `53,420` | `9fc24bd084098f1d0013b088f91ad357ca9f12b4a194a6cdcb9cffb7fc6bca25` | `#101`, `#102` |
| 4 | `lib/admin/routes.php` | `jdv-test/lib/admin/routes.php` | `8,548` | `a3a39548043c363d82c85c66c6a0187b0585929ca21bc59b92224830a0cb2c84` | `#100` |
| 5 | `lib/admin/store.php` | `jdv-test/lib/admin/store.php` | `4,392` | `532b2721e52494f54203f62b173459d860b15bd45707d5a303b8ed8e8988937a` | `#103` |
| 6 | `lib/admin/view.php` | `jdv-test/lib/admin/view.php` | `15,647` | `4a8f43a8f34829f1070ad3ace02384d09cee69abaa9ffec99250353c360e6b24` | `#99`, `#103` (+ Step 1 `?v=1.8.0` bump) |
| 7 | `lib/honesty_notes.php` | `jdv-test/lib/honesty_notes.php` | `1,542` | `e08a6bcae731ad06d672295f61c8a3e7a60802f37125a60a2255bf4ab0b1d4f5` | `#97` |
| 8 | `scripts/build_police_data.php` | `jdv-test/scripts/build_police_data.php` | `47,184` | `aff498cb906be04c37d3ae2fdf6f4aa90d15ec356478df48cd790248749f8da9` | `#102` |
| 9 | `public/assets/design/admin.css` | `public_html/assets/design/admin.css` | `4,654` | `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` | `#99`, `#103` (NEW) |

Unchanged referenced assets (not uploaded):
- `public/assets/shell.css`: `13,107` B, `1b2f2b19b5d131d753b0e0e0da4f55a9ee43b007a703df78706f1b1b67398901` (`?v=1.6.0`)
- `public/assets/design/tokens.css`: `1,259` B, `e2a658720a3c375e36272868b0cf894c48d2df0cfa5b28cd0c5c06c2ea1d6bf8` (`?v=1.3.0`)

Issue `#110` Step 0 comment: `issuecomment-8142185141`.

---

## Step 1 — Surgical Cache-Bust Bump & Local Verification

- Edited `lib/admin/view.php` line 22 ONLY (`+1/-1`):
  - `/assets/design/admin.css?v=1.0.0` → `/assets/design/admin.css?v=1.8.0`
  - `shell.css?v=1.6.0` and `tokens.css?v=1.3.0` left unchanged.
- Commit on `slice-8/host-deploy`: `d5724974ecb75831bee24de69cd25de70fdb5360` (`Bump cache-busting query version for Slice 8L admin deploy (#110)`).
- Updated `lib/admin/view.php`: `15,647` B, SHA-256 `1acdf4b03478848c8de8f6f0e71314a245cf2f9b9d54b668effd9544967bcb1b` (pin `861e5167` was `4a8f43a8f34829f1070ad3ace02384d09cee69abaa9ffec99250353c360e6b24`).
- Local verification:
  - `php -l` on all 8 deploy PHP files (`cards.php`, `edit.php`, `police.php`, `routes.php`, `store.php`, `view.php`, `honesty_notes.php`, `build_police_data.php`): **PASS** (`No syntax errors detected`).
  - `php tests/slice-7-nobreak-sweep.php`: **PASS** (`Passed: 27, Failed: 0`).
  - `php tests/admin_log_test.php`: **PASS** (`L1–L6, A1–A2, D1–D2`).
  - `php tests/admin_auth_test.php`: **PASS** (`A1–A8`).
  - `php tests/admin_cards_test.php`: **PASS** (`C1–C8`).
  - `php tests/admin_runner_test.php`: **PASS** (`R1–R9`).

---

## Step 2 — Host BEFORE State (`https://test.justicedataviz.com` & hPanel `u276695328`)

### Standing Cron List BEFORE (verbatim; total count: 3, temp jobs: 0)
1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (Last run: `2026-12-21 02:00:01`)
2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (Last run: `2026-12-27 06:00:01`)
3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (Last run: `2026-12-21 08:30:01`)

### Host BEFORE File Hashes & Preconditions (Temp Crons B1, B2 — wrapped in `/bin/sh -c '...'`, deleted immediately)
- `lib/admin/cards.php`: `590c4cc26224aa66f88883f74103f6236538bf55e246d88d2a3c4de47192e0d2`
- `lib/admin/edit.php`: `685d03a2106f2e1c8f37572b0a76de70875b8b35dec21d28dc6d14fc1f90bdbe`
- `lib/admin/police.php`: `ab8df1899c1c73d43c7b24eeab2a5e127ce0fc24aa85b7afadbab9fd0f948ba1`
- `lib/admin/routes.php`: `be4f23c7fc9bbadb6ab626ecd33735fadf40d54adbe6f8e5be69728e1247fe3f`
- `lib/admin/store.php`: `a4fe2b9be44188c55861a432daaca42f0c3d20da6c4e7fe41f663b181d938ee8`
- `lib/admin/view.php`: `572fe56faa74b347f6e6f023f84ce4fcf63649f938f4b52d5aa62294b3b13570`
- `lib/honesty_notes.php`: `3dfae9bfc7b74859f4096147bfcef38bc18e7850a028f940f4ca37db972447eb`
- `scripts/build_police_data.php`: `7b1568249f0b7af9029f0da05aa7961011cbe4c3ed0f544f136b16aaee175b91`
- `domains/test.justicedataviz.com/public_html/assets/design/admin.css`: absent (`No such file or directory`).
- `domains/test.justicedataviz.com/lib/honesty_notes.php`: absent (`No such file or directory` — no shadow copy).
- `find /home/u276695328/jdv-test/lib/admin -type l`: empty (`0` symlinks).
- `domains/test.justicedataviz.com/public_html/data/police-rooms.json`: `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`.
- Reloaded cron count after B1/B2 delete: `3` standing jobs, `0` temp jobs.

### HTTP BEFORE Snapshot (22 public/signed-out routes + 5 parity surfaces)
- All `22/22` public/signed-out routes returned HTTP `200` (zero retries):
  - `/`: `200`, `6,721` B, `f51f5854e545556bf27a5f0ae4a39c10d2d21a943a1977659801f646ccbbbb61`
  - `/sources`: `200`, `10,975` B, `4e23f86dfa0086fd0d4c6e8ffbd12deb3ece8a3d8116a5b77693e9f87648b855` (`has_old_note: true`, `has_new_note: false`)
  - `/police-murders`: `200`, `41,117` B, `1e1a029fc59cbc84a1b882baa93b454b069d053cf433ee1fb6910f5c4700d9bd`
  - `/government-killings`: `200`, `3,325` B, `d20b14e70dfcc887a1dd01a4e659aea09520d7bed6cf799efb3033421ba52b17`
  - `/gaza`: `200`, `2,998` B, `28b3bcff753b6dae74ba65d96b226f7a3b43473cd2e6d5325266f57ccf7344db`
  - `/media-mentions`: `200`, `3,026` B, `61c29ed6bd7413491cf067c89e93f24aa97ede2b246d3f7c35f5b3b75f7f0347`
  - `/ice`: `200`, `3,172` B, `6686afc53ed56ca3cfaad4f7f7d19158ea918ca3bd669572d7361aaca9a264aa`
  - `/incarceration`: `200`, `3,240` B, `2654fd66bc220bf207f8f426b319bd849bf1fedfa78d5dba82ededfcc142d023`
  - `/police-murders?view=plain`: `200`, `94,502` B, `9516d7b09885dedb36a3be76c0f1a1f3e17ddcdf28f3a14fc960f83a01a0f972`
  - `/government-killings?view=plain`: `200`, `3,294` B, `3ddc0fe9715ff6ac8c4070f242c4fa434824f00bcd8aaf71d4e2005627dcb07a`
  - `/gaza?view=plain`: `200`, `3,033` B, `f0ca7363cd7bfc62b105b4048738e1323e56b5c23ebe4986cd07dfbbb4feeacd`
  - `/media-mentions?view=plain`: `200`, `2,835` B, `3c4511f71c86d81e35cb9d82002cc4e9082596ee87269e48ae2b4e1dfad581b7`
  - `/ice?view=plain`: `200`, `3,053` B, `bbd932cc66a01b391dc30eb626ff7185da66bae47f5b2f273b195499eec569c9`
  - `/incarceration?view=plain`: `200`, `3,140` B, `c002a0a619f08f9840385e61d079c6038151a0f27594256906add42cf44de714`
  - `/police-murders/embed`: `200`, `40,580` B, `9d89ed06977bd4445345c7ee395b4120e8ac69e0c7c96cc126b1bf7fd015760c`
  - `/government-killings/embed`: `200`, `2,601` B, `cd4549a2ac4dfb37475048632bc543982a424889ace600f351627238b3de6654`
  - `/gaza/embed`: `200`, `2,300` B, `c684a874c12cfd935a27f86e646edd4987b721171f5230a020d7d1fd988840b2`
  - `/media-mentions/embed`: `200`, `2,337` B, `71104c931b0d9a58dc23b92e36711cb6fdafe9309305b287b305a4e53331c01d`
  - `/ice/embed`: `200`, `2,487` B, `6d8acff861d5cac4dcb26ef4c266d5e4f0eb46dd8478a9b87511983341236a51`
  - `/incarceration/embed`: `200`, `2,531` B, `1f7d567e1cf9058a2021393ccde7c70a23d2e063c83e7dba49f0bf5d39784be8`
  - `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `86ea0d0972c8d21af356d488c8c1813a384eb09e0a8781dba56b6d425a7dc6c0`
  - `/owner-admin/`: `200`, `746` B, `a41fe77fc8cb8e7317ff316096083cc3dcda93ccd65fc85f421f929e6cfc244c` (`has_password_input: true`, `leaks: []`, stylesheet: `/assets/shell.css?v=1.6.0` only; no `tokens.css`, no `admin.css`)
- Police 5-surface parity BEFORE (all exact SHA-256 matches to Slice 7N Act 4):
  - `/data/police-rooms.json`: `200`, `385,251` B, `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`, `updated_at: 2026-12-23T01:34:47Z`
  - `/api/query.php?exhibit=police-murders&meta=1`: `200`, `14,357` B, `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320`, `store_version: 54aeae47d180`, facets race `15,550`, gender `15,550`, state `15,550`
  - `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `86ea0d0972c8d21af356d488c8c1813a384eb09e0a8781dba56b6d425a7dc6c0`, `match_count: 15550`, `period_count: 15550`
  - `/data/police-all-records.json`: `200`, `8,269,139` B, `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427`, `15,550` records
  - `/data/police-all-records.csv`: `200`, `2,987,043` B, `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72`, `15,550` data rows

Issue `#110` Step 2 comment: `issuecomment-8142378434`.

---

## Step 3 — Clean Tarball, Upload, Extract, 9/9 Hash Verification & Cron Equality

- **Tarball:** `s8l.tgz` (`42,161` B, SHA-256 `f419b66e713d3ad8d5050377b7efa012de765dd46aeabf4cd88aad56173e8ecb`), built with Python `tarfile` (`USTAR_FORMAT`). Programmatically verified `9` files, `0` symlinks, `0` AppleDouble (`._*`) entries, `0` `police-`/`/data/`/`/img/`/`config`/`.htaccess` entries.
- **Upload:** Uploaded via hPanel File Manager (`test.justicedataviz.com`) to `/home/u276695328/jdv-test/` (`1 file uploaded to jdv-test`, `41.2 KB`).
- **Temp cron `D1` (`2026-12-28 01:33:19`, deleted HTTP `204`):** `LINKS=0 FILES=9`.
- **Temp cron `D2` (`2026-12-28 01:34:00` scheduled / `01:34:01` `Run now`, deleted HTTP `204`):** Executed `cp -rP` for both `jdv-test/` and `public_html/` and removed `.s8l-stage` + `s8l.tgz` on the scheduled `01:34:00` run; the `Run now` fire 1 s later reported `cp: cannot stat '.s8l-stage/jdv-test/.': No such file or directory` because the first run had already cleaned them up.
- **Diagnostic temp cron `I1` (`2026-12-28 01:35:10`, deleted HTTP `204`):** Confirmed `.s8l-stage` and `s8l.tgz` absent. Subsequent read-only jobs (`H1`, `H2`) used schedule `0 0 1 1 *` to avoid double-runs.
- **Temp crons `H1` (`01:35:56`) & `H2` (`01:36:22`), both deleted HTTP `204`:** **`9/9` exact SHA-256 match, `MISMATCH=0`**, `public_html/data/police-rooms.json` unchanged.

### Per-File BEFORE and AFTER Host SHA-256 Table (`9/9` exact match)

| # | Host path | BEFORE SHA-256 | AFTER SHA-256 | Expected (pin `861e5167` / bump `d5724974`) | Result |
| ---: | --- | --- | --- | --- | --- |
| 1 | `jdv-test/lib/admin/cards.php` | `590c4cc26224aa66f88883f74103f6236538bf55e246d88d2a3c4de47192e0d2` | `deff9929f503ab4813c440b0705d0429a5d6e147a5c85649677ef628387a2e6e` | `deff9929f503ab4813c440b0705d0429a5d6e147a5c85649677ef628387a2e6e` | **MATCH** |
| 2 | `jdv-test/lib/admin/edit.php` | `685d03a2106f2e1c8f37572b0a76de70875b8b35dec21d28dc6d14fc1f90bdbe` | `8205e5582027caec811b8ff29c7ed609047d8c5160ac3e1ddb3daa7ecfa0c39d` | `8205e5582027caec811b8ff29c7ed609047d8c5160ac3e1ddb3daa7ecfa0c39d` | **MATCH** |
| 3 | `jdv-test/lib/admin/police.php` | `ab8df1899c1c73d43c7b24eeab2a5e127ce0fc24aa85b7afadbab9fd0f948ba1` | `9fc24bd084098f1d0013b088f91ad357ca9f12b4a194a6cdcb9cffb7fc6bca25` | `9fc24bd084098f1d0013b088f91ad357ca9f12b4a194a6cdcb9cffb7fc6bca25` | **MATCH** |
| 4 | `jdv-test/lib/admin/routes.php` | `be4f23c7fc9bbadb6ab626ecd33735fadf40d54adbe6f8e5be69728e1247fe3f` | `a3a39548043c363d82c85c66c6a0187b0585929ca21bc59b92224830a0cb2c84` | `a3a39548043c363d82c85c66c6a0187b0585929ca21bc59b92224830a0cb2c84` | **MATCH** |
| 5 | `jdv-test/lib/admin/store.php` | `a4fe2b9be44188c55861a432daaca42f0c3d20da6c4e7fe41f663b181d938ee8` | `532b2721e52494f54203f62b173459d860b15bd45707d5a303b8ed8e8988937a` | `532b2721e52494f54203f62b173459d860b15bd45707d5a303b8ed8e8988937a` | **MATCH** |
| 6 | `jdv-test/lib/admin/view.php` | `572fe56faa74b347f6e6f023f84ce4fcf63649f938f4b52d5aa62294b3b13570` | `1acdf4b03478848c8de8f6f0e71314a245cf2f9b9d54b668effd9544967bcb1b` | `1acdf4b03478848c8de8f6f0e71314a245cf2f9b9d54b668effd9544967bcb1b` (`d5724974`) | **MATCH** |
| 7 | `jdv-test/lib/honesty_notes.php` | `3dfae9bfc7b74859f4096147bfcef38bc18e7850a028f940f4ca37db972447eb` | `e08a6bcae731ad06d672295f61c8a3e7a60802f37125a60a2255bf4ab0b1d4f5` | `e08a6bcae731ad06d672295f61c8a3e7a60802f37125a60a2255bf4ab0b1d4f5` | **MATCH** |
| 8 | `jdv-test/scripts/build_police_data.php` | `7b1568249f0b7af9029f0da05aa7961011cbe4c3ed0f544f136b16aaee175b91` | `aff498cb906be04c37d3ae2fdf6f4aa90d15ec356478df48cd790248749f8da9` | `aff498cb906be04c37d3ae2fdf6f4aa90d15ec356478df48cd790248749f8da9` | **MATCH** |
| 9 | `public_html/assets/design/admin.css` | *(absent — new file)* | `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` | `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` | **MATCH** |

- `public_html/assets/design/admin.css`: `-rw-r--r-- 1 u276695328 o1006430626 4654 Dec 28 07:33`.
- `public_html/data/police-rooms.json`: `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` (unchanged vs BEFORE).

### Standing Cron List AFTER (reloaded verbatim; **EXACT MATCH** to BEFORE — 3 standing jobs, 0 temp jobs)
1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (Last run: `2026-12-21 02:00:01`)
2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (Last run: `2026-12-27 06:00:01`)
3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (Last run: `2026-12-21 08:30:01`)

Issue `#110` Step 3 comment: `issuecomment-8143088318`.

---

## Step 4 — Post-Deploy Automated Checks on `https://test.justicedataviz.com`

### A. Cache-Bust Asset Verification (`3/3` exact HTTP SHA-256 match)
- `GET /owner-admin/`: `200`, `1,246` B, `has_password_input: true`, `leaks: []` (none of `Exhibit cards`, `Actions log`, `Edit exhibits`, `Pending pulls`, `Sign out`), stylesheet links:
  - `<link rel="stylesheet" href="/assets/shell.css?v=1.6.0">`
  - `<link rel="stylesheet" href="/assets/design/tokens.css?v=1.3.0">`
  - `<link rel="stylesheet" href="/assets/design/admin.css?v=1.8.0">`
- `GET /assets/design/admin.css?v=1.8.0`: `200`, `text/css`, `4,654` B, `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` (**MATCH**).
- `GET /assets/design/tokens.css?v=1.3.0`: `200`, `text/css`, `1,259` B, `e2a658720a3c375e36272868b0cf894c48d2df0cfa5b28cd0c5c06c2ea1d6bf8` (**MATCH**).
- `GET /assets/shell.css?v=1.6.0`: `200`, `text/css`, `13,107` B, `1b2f2b19b5d131d753b0e0e0da4f55a9ee43b007a703df78706f1b1b67398901` (**MATCH**).

### B. Public No-Break Routes (`22/22` HTTP `200`, zero retries)
- All `22/22` routes returned HTTP `200` (home `/`, `/sources`, all 6 exhibits, all 6 `?view=plain`, all 6 `/embed`, `/api/query.php?exhibit=police-murders`, `/owner-admin/`).
- Byte-for-byte SHA-256 identical to BEFORE on `19/19` unchanged routes.
- Only 3 expected diffs:
  1. `/sources`: `10,975` → `10,987` B (`+12` B, `#97` honesty note).
  2. `/police-murders?view=plain`: `94,502` → `94,514` B (`+12` B, `#97` honesty note rendered in Plain View).
  3. `/owner-admin/`: `746` → `1,246` B (admin card shell, `tokens.css?v=1.3.0`, `admin.css?v=1.8.0`, fresh CSRF token).

### C. Corrected `/sources` Honesty Note (Issue `#97`)
- `GET /sources`: exact UTF-8 match for `"the source holds no date of birth, so plaques show age only. When a photo is missing or cannot be loaded, the gallery shows a default profile image with the person’s name."` (`has_new_note: true`, `has_old_note: false` — `"falls back to a plain frame with the name in text"` absent).
- `GET /police-murders?view=plain`: `has_new_note: true`, `has_old_note: false`.

### D. Signed-Out Admin Sweep
- Direct `GET` (zero cookies): **`10/10` HTTP `404`**, zero admin content leaked:
  - `/owner-admin/?v=cards`, `?v=pending`, `?v=photos&pull=pull-0458c24595ae3554`, `?v=photo&pull=pull-0458c24595ae3554&name=002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`, `?v=edit`, `?v=edit&slug=police-murders`, `?v=history&slug=police-murders`, `?v=log`, `?v=job&id=1`, `/owner-admin/police`.
- Direct `POST /owner-admin/` (signed out, zero cookies/CSRF): **`9/9` HTTP `404`**, zero admin content leaked:
  - `publish_revision`, `save_draft`, `publish`, `approve`, `withhold`, `resolve`, `refresh`, `revert`, `discard_draft`.
- `php tests/admin_signed_out_sweep.php --url=https://test.justicedataviz.com`:
  ```text
  admin_signed_out_sweep FAILED: 1 failures, 107 passes
  FAIL [A2]: HEAD /owner-admin/ expected 404, got 200
  ```
  *(Matches Slice 7N Act 1 baseline verbatim — pre-existing Slice 6 `HEAD /owner-admin/` behavior, zero new failures.)*

### E. Pending Store, Photo Cache & Config Not Web-Reachable (`8/8` HTTP `404`)
- `/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json` → `404`
- `/var/pending/police/pulls/pull-0458c24595ae3554/index.json` → `404`
- `/var/pending/police/withholds.json` → `404`
- `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json` → `404`
- `/jdv-test/var/pending/police/withholds.json` → `404`
- `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg` → `404`
- `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg` → `404`
- `/jdv-test-config.php` → `404`

### F. Police Parity BEFORE vs AFTER (`5/5` exact match, `parity_diffs: []`)

| Surface | Status | Bytes | SHA-256 (BEFORE = AFTER) | Records / Weeks |
| --- | ---: | ---: | --- | --- |
| `/data/police-rooms.json` | `200` | `385,251` | `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` | `15,550` records / `712` rooms |
| `/api/query.php?exhibit=police-murders&meta=1` | `200` | `14,357` | `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320` | `712` approved weeks / `165` months; facets race/gender/state all `15,550`; `excluded_weeks: []` |
| `/api/query.php?exhibit=police-murders` | `200` | `9,197` | `86ea0d0972c8d21af356d488c8c1813a384eb09e0a8781dba56b6d425a7dc6c0` | `match_count: 15550`, `period_count: 15550` |
| `/data/police-all-records.json` | `200` | `8,269,139` | `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427` | `15,550` records |
| `/data/police-all-records.csv` | `200` | `2,987,043` | `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72` | `15,550` data rows |

---

## Owner Walk Status

| Walk item | Status | Notes |
| --- | --- | --- |
| Exhibit cards | **not run** | Owner walk pending (real phone and desktop) |
| Pending page | **not run** | Owner walk pending (real phone and desktop) |
| Photo review | **not run** | Owner walk pending (real phone and desktop) |
| Withhold and resolve | **not run** | Owner walk pending (real phone and desktop) |
| Straight publish | **not run** | Owner walk pending (real phone and desktop) |
| Actions log | **not run** | Owner walk pending (real phone and desktop) |
| `/sources` note | **not run** | Automated text check passed (`#97`); owner visual check pending |
| AI migration & provider key | **not applicable** | Admin track only (`issuecomment-8142062969`); AI track `#106`–`#108` not built |
| One AI proposal approve and revert | **not applicable** | Deferred to a later deploy after `#108` (`issuecomment-8142062969`) |

---

## Verdict & Checked / Not Checked / Assumptions or Unverified

- **Automated deploy verdict:** **PASS** (Issue `#110` remains **OPEN** pending the owner walk; no merge performed in this run).
- **Checked:** `origin/main` pin `861e5167aee3051aab5ab0a0de2d882db7ae4fa6`; `slice-8/host-deploy` absent remotely before creation; 1-line `?v=1.8.0` bump commit `d5724974ecb75831bee24de69cd25de70fdb5360`; `php -l` (8/8), `slice-7-nobreak-sweep.php` (27/27), `admin_log_test.php`, `admin_auth_test.php` (A1–A8), `admin_cards_test.php` (C1–C8), `admin_runner_test.php` (R1–R9); clean tarball `s8l.tgz` (`9` files, `0` symlinks, `0` forbidden); host preconditions (no shadow `honesty_notes.php`, `0` symlinks); `9/9` host AFTER SHA-256 exact match; `police-rooms.json` unchanged; standing cron list BEFORE/AFTER exact match (`3` jobs, `0` temp); `3/3` served CSS HTTP SHA-256 match; `22/22` public routes HTTP `200`; `#97` note on `/sources` and `/police-murders?view=plain`; direct signed-out admin `10/10` GET `404` & `9/9` POST `404`; `admin_signed_out_sweep.php` (`107` pass, `1` pre-existing `HEAD /owner-admin/` `200`); `8/8` pending/cache/config `404`; `5/5` Police parity (`15,550` records / `712` weeks, `parity_diffs: []`).
- **Not checked / not run:** All 7 admin-track owner walk groups (owner's on real phone and desktop); AI migration/key/proposal walk (`not applicable`, `issuecomment-8142062969`); `refresh_exhibit_body.php` (no `exhibits/` file changed); signed-in browser checks of admin screens; live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - Zero credentials, passwords, tokens, API keys, or host config values were read, printed, hashed, stored, or committed anywhere in this run.
  - Pre-existing untracked workspace files (`VALIDATION-RECORD-slice-3L.md`, `lib/query/police-murders.php.backup`, `slice-6d-work/`, `slice-6e-work/`) were left untouched and never staged.
  - `tests/admin_signed_out_sweep.php`'s single failure (`HEAD /owner-admin/` → `200`) matches Slice 7N Act 1 exactly and was left untouched per surgical scope.




---

# Slice 8L — Test-Host Redeploy Record (`2026-12-31`, Issue #114 Navigation Fix, Issue #110, Milestone 15)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier ("Orchestrator — Gemini Neon High")
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-31` (`2026-12-31T03:07:53Z` record write)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-8/host-deploy`
- **Verified `origin/main` pin:** `a9a599b7661f9dc360a86c5ba9ea47b491f2e901` (verified via `git ls-remote origin refs/heads/main`)
- **Branch base before merge:** `1902a84cf5e60e63f27f3e4a91cf09221121d9fc` (`origin/slice-8/host-deploy`)
- **Merge commit on `slice-8/host-deploy`:** `0c22bafbee52b74fa36902d46294d320ca981009` (`Merge main (a9a599b7, #114) into slice-8/host-deploy for #110 redeploy`)
- **Expected conflict resolution:** Single conflict in `lib/admin/view.php` (`admin.css?v=1.8.0` from commit `d5724974` vs `?v=1.9.0` on `main`). Resolved in favor of `main`'s text (`?v=1.9.0`); zero other conflicts. `git diff a9a599b7661f9dc360a86c5ba9ea47b491f2e901..0c22bafbee52b74fa36902d46294d320ca981009` touches only `tests/slice-8-deploy-record.md`.
- **Scope:** **TEST HOST ONLY** (`https://test.justicedataviz.com`, `u276695328`, Hostinger Cloud Startup via hPanel File Manager + Custom Cron Jobs). Deploys the `#114` admin navigation fix (`lib/admin/police.php`, `lib/admin/view.php`, `public/assets/design/admin.css`; `tests/admin_auth_test.php` is test-only and not deployed). Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, `public_html/data/`, `var/pending/police/`, and `/home/u276695328/jdv-police-photo-cache` were never touched. Zero `public/data/police-*` files or photos uploaded. No cache-bust edit needed (`main` already carries `admin.css?v=1.9.0`). No AI migration and no provider key in this run. No merge to `main`.
- **Pass test:** Test host serves the merged tip (`a9a599b7661f9dc360a86c5ba9ea47b491f2e901`), 3/3 deployed file SHA-256 digests match, standing cron list is identical BEFORE and AFTER, `admin.css` serves at `?v=1.9.0`, all automated checks pass (public no-break routes, signed-out admin sweep with `HEAD /owner-admin/ 200` reported as standing Slice 6 baseline, pending store/config not web-reachable, signed-out navigation spot check), and Police counts are at parity BEFORE and AFTER (`15,550` records, `712` weeks).
- **Kill lines:** Any hash mismatch; any cron change; any host config value exposed or reachable; any touch of the live domain; any upload of police data files or photos from the repo.

## Step 1 — Pin Verification, Merge & Local Verification

- `git ls-remote origin refs/heads/main` → `a9a599b7661f9dc360a86c5ba9ea47b491f2e901` (exact pin match).
- `git ls-remote origin refs/heads/slice-8/host-deploy` → `1902a84cf5e60e63f27f3e4a91cf09221121d9fc`.
- `git merge a9a599b7661f9dc360a86c5ba9ea47b491f2e901 --no-commit` produced `UU lib/admin/view.php` only; resolved via `git checkout --theirs lib/admin/view.php` (line 23 reads `<link rel="stylesheet" href="/assets/design/admin.css?v=1.9.0">`).
- `git diff a9a599b7661f9dc360a86c5ba9ea47b491f2e901 -- lib/admin/police.php lib/admin/view.php public/assets/design/admin.css tests/admin_auth_test.php`: empty.
- Local verification:
  - `php -l lib/admin/police.php lib/admin/view.php`: **PASS** (`No syntax errors detected`).
  - `php tests/admin_auth_test.php`: **PASS** (`A1–A8`). *(Required running outside sandbox to bind local test server.)*
  - `php tests/slice-7-nobreak-sweep.php`: **PASS** (`Passed: 27, Failed: 0`).
- Issue `#110` Step 0 redeploy comment: `issuecomment-8242426302`.

## Step 2 — Clean Tarball & BEFORE State

- **Tarball:** `s8l-redeploy.tgz` (`20,280` B, SHA-256 `45234ca7da2ba4f97636758f87a5bc6e1dc5d8f776c5aadfd8a619a80fe32a5b`), built with Python `tarfile` (`USTAR_FORMAT`). Programmatically verified `3` regular files, `0` symlinks, `0` AppleDouble (`._*`) entries, `0` forbidden paths (`police-`, `/data/`, `/img/`, `config`, `.htaccess`).
- **Standing Cron List BEFORE (verbatim; total count: 3, temp jobs: 0):**
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (Last run: `2026-12-28 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (Last run: `2026-12-30 06:00:01`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (Last run: `2026-12-28 08:30:01`)
- **Host BEFORE SHA-256 (temp cron `R-B1`, schedule `0 0 1 1 *`, deleted HTTP `204`; reloaded count `3`):**
  - `jdv-test/lib/admin/police.php`: `9fc24bd084098f1d0013b088f91ad357ca9f12b4a194a6cdcb9cffb7fc6bca25` (exact match to Dec 28 deploy)
  - `jdv-test/lib/admin/view.php`: `1acdf4b03478848c8de8f6f0e71314a245cf2f9b9d54b668effd9544967bcb1b` (exact match to Dec 28 `d5724974`)
  - `public_html/assets/design/admin.css`: `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` (exact match to Dec 28 deploy)
  - `public_html/data/police-rooms.json`: `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` (exact match to Dec 28 deploy)
  - `LINKS=0`
- **HTTP BEFORE:** `22/22` routes HTTP `200`; `/owner-admin/` served login form only with `/assets/design/admin.css?v=1.8.0` (`4,654` B, `d36600d2...`), zero leaks. Police 5-surface parity BEFORE: `15,550` records, `712` weeks.
- Issue `#110` Step 2 redeploy comment: `issuecomment-8242488263`.

## Step 3 — Upload, Extract, Deploy 3 Files, Hash Verification & Cron Equality

- **Upload:** `s8l-redeploy.tgz` (`20,280` B / `19.8 KB` shown in File Manager) uploaded via hPanel File Manager (`test.justicedataviz.com`) to `/home/u276695328/jdv-test/`.
- **Extract (`R-D1`, schedule `0 0 1 1 *`, deleted HTTP `204`):** `L=0 F=3`, listed only `.s8lr/jdv-test/lib/admin/police.php`, `.s8lr/jdv-test/lib/admin/view.php`, `.s8lr/public_html/assets/design/admin.css`.
- **Copy & cleanup (`R-D2`, schedule `0 0 1 1 *`, deleted HTTP `204`):** `COPY_DONE`; `.s8lr` and `s8l-redeploy.tgz` confirmed removed (`No such file or directory`). *(Command shortened to fit Hostinger's 255-char escaped API limit.)*
- **AFTER hashes (`R-H1`, schedule `0 0 1 1 *`, deleted HTTP `204`):** **`3/3` exact SHA-256 match**, `L=0`, `public_html/data/police-rooms.json` unchanged.

### Per-File BEFORE and AFTER Host SHA-256 Table (`3/3` exact match)

| # | Host path | BEFORE SHA-256 | AFTER SHA-256 | Expected (pin `a9a599b7`) | Bytes (pin) | Result |
| ---: | --- | --- | --- | --- | ---: | --- |
| 1 | `jdv-test/lib/admin/police.php` | `9fc24bd084098f1d0013b088f91ad357ca9f12b4a194a6cdcb9cffb7fc6bca25` | `1c2bc25c96c4d5c8740baf7e1c5cc39b01f5bc45f6e837cf621ff2f3812eb2c6` | `1c2bc25c96c4d5c8740baf7e1c5cc39b01f5bc45f6e837cf621ff2f3812eb2c6` | `54,381` | **MATCH** |
| 2 | `jdv-test/lib/admin/view.php` | `1acdf4b03478848c8de8f6f0e71314a245cf2f9b9d54b668effd9544967bcb1b` | `3daddac129ead26eff98d768feba7dfde1121a8aeb91d20c2f435c59eadcd99a` | `3daddac129ead26eff98d768feba7dfde1121a8aeb91d20c2f435c59eadcd99a` | `20,285` | **MATCH** |
| 3 | `public_html/assets/design/admin.css` | `d36600d20ece78ebb9639e7bcad816a9c0ee028150d0bce6f11c02b932bb0fd2` | `ac9ee6186a853e6ad6c6bd1b7b9e25a9b01191187718ce3a0a5f15f91e2a1d77` | `ac9ee6186a853e6ad6c6bd1b7b9e25a9b01191187718ce3a0a5f15f91e2a1d77` | `5,882` | **MATCH** |

- `public_html/assets/design/admin.css`: `-rw-r--r-- 1 u276695328 o1006430626 5882 Dec 31 03:04`.
- `public_html/data/police-rooms.json`: `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` (unchanged vs BEFORE).

### Standing Cron List AFTER (reloaded verbatim; **EXACT MATCH** to BEFORE — 3 standing jobs, 0 temp jobs)
1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (Last run: `2026-12-28 02:00:01`)
2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (Last run: `2026-12-30 06:00:01`)
3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (Last run: `2026-12-28 08:30:01`)

*(An intermediate unwrapped `R-H1` attempt `Oew3xADzls` that only returned `L=0` was also deleted with HTTP `204`.)*
- Issue `#110` Step 3 redeploy comment: `issuecomment-8242605289`.

## Step 4 — Post-Deploy Automated Checks on `https://test.justicedataviz.com` (Signed Out Only)

### A. Cache-Bust Asset Verification (`3/3` exact HTTP SHA-256 match)
- `GET /owner-admin/`: `200`, `1,246` B, `has_password_input: true`, `leaks: []` (none of `Exhibit cards`, `Actions log`, `Edit exhibits`, `Pending Police pulls`, `Pending pulls`, `Photo review`, `Withhold a record`, `Sign out`, `admin-nav`), stylesheet links:
  - `/assets/shell.css?v=1.6.0`
  - `/assets/design/tokens.css?v=1.3.0`
  - `/assets/design/admin.css?v=1.9.0` (and NOT `?v=1.8.0`)
- `GET /assets/design/admin.css?v=1.9.0`: `200`, `text/css`, `5,882` B, `ac9ee6186a853e6ad6c6bd1b7b9e25a9b01191187718ce3a0a5f15f91e2a1d77` (**MATCH**).
- `GET /assets/design/tokens.css?v=1.3.0`: `200`, `text/css`, `1,259` B, `e2a658720a3c375e36272868b0cf894c48d2df0cfa5b28cd0c5c06c2ea1d6bf8` (**MATCH**).
- `GET /assets/shell.css?v=1.6.0`: `200`, `text/css`, `13,107` B, `1b2f2b19b5d131d753b0e0e0da4f55a9ee43b007a703df78706f1b1b67398901` (**MATCH**).

### B. Public No-Break Routes (`22/22` HTTP `200`)
- All `22/22` routes returned HTTP `200`: home `/`, `/sources`, all 6 exhibits, all 6 `?view=plain` (including Plain View for Police), all 6 `/embed`, `/api/query.php?exhibit=police-murders`, `/owner-admin/`.
- All `21/21` public routes are byte-for-byte SHA-256 identical to BEFORE.
- Only diff: `/owner-admin/` (`1,246` B, `e1cc6033...` → `68063dc5...`, `?v=1.8.0` → `?v=1.9.0` + fresh CSRF token).
- `#97` honesty note verified present on both `/sources` and `/police-murders?view=plain` (`has_new_note: true`, `has_old_note: false`).

### C. Signed-Out Admin Sweep
- Direct `GET` (zero cookies): **`10/10` HTTP `404`**, zero admin content leaked.
- Direct `POST /owner-admin/` (zero cookies/CSRF): **`9/9` HTTP `404`**, zero admin content leaked.
- `php tests/admin_signed_out_sweep.php --url=https://test.justicedataviz.com`:
  ```text
  admin_signed_out_sweep FAILED: 1 failures, 107 passes
  FAIL [A2]: HEAD /owner-admin/ expected 404, got 200
  ```
  *(Standing Slice 6 host baseline — reported as baseline, NOT as a new failure; zero new failures.)*

### D. Pending Store, Photo Cache & Config Containment (`8/8` HTTP `404`)
- `/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json` → `404`
- `/var/pending/police/pulls/pull-0458c24595ae3554/index.json` → `404`
- `/var/pending/police/withholds.json` → `404`
- `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json` → `404`
- `/jdv-test/var/pending/police/withholds.json` → `404`
- `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg` → `404`
- `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg` → `404`
- `/jdv-test-config.php` → `404`

### E. Police Parity BEFORE vs AFTER (`5/5` exact match)

| Surface | Status | Bytes | SHA-256 (BEFORE = AFTER) | Records / Weeks |
| --- | ---: | ---: | --- | --- |
| `/data/police-rooms.json` | `200` | `385,251` | `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` | `15,550` records / `712` rooms |
| `/api/query.php?exhibit=police-murders&meta=1` | `200` | `14,357` | `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320` | `712` approved weeks; facets race/gender/state all `15,550`; `excluded_weeks: []` |
| `/api/query.php?exhibit=police-murders` | `200` | `9,197` | `e9a435a66d94ca7220f205823656e46f2f4c0eb8f35a92df931ca03ddc80f958` | `match_count: 15550`, `period_count: 15550` |
| `/data/police-all-records.json` | `200` | `8,269,139` | `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427` | `15,550` records |
| `/data/police-all-records.csv` | `200` | `2,987,043` | `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72` | `15,550` data rows |

### F. Navigation Spot Check (Signed Out Only)
- Public pages are unchanged (`21/21` byte-for-byte SHA-256 identical to BEFORE).
- Signed-out `/owner-admin/` renders only the login form with `admin.css?v=1.9.0` and zero admin navigation links (`leaks: []`). Did not sign in.

## Owner Re-Walk Status (Dec 31, 2026 Redeploy)

| Walk item | Status | Notes |
| --- | --- | --- |
| Exhibit cards | **not run** | Owner re-walk pending (real phone and desktop) |
| Pending page | **not run** | Owner re-walk pending (real phone and desktop) |
| Photo review | **not run** | Owner re-walk pending (real phone and desktop) |
| Withhold and resolve | **not run** | Owner re-walk pending (real phone and desktop) |
| Straight publish | **not run** | Owner re-walk pending (real phone and desktop) |
| Actions log | **not run** | Owner re-walk pending (real phone and desktop; includes signed-in look settling #114 finding (a)) |
| `/sources` note | **not run** | Automated text check passed (`#97`); owner visual check pending |
| AI migration & provider key | **not applicable** | No AI migration or provider key in this run |
| One AI proposal approve and revert | **not applicable** | Deferred to a later deploy after `#108` |

## Verdict & Checked / Not Checked / Assumptions or Unverified

- **Automated redeploy verdict:** **PASS** (Issue `#110` remains **OPEN** pending the owner re-walk; no merge to `main` performed).
- **Checked:** `origin/main` pin `a9a599b7661f9dc360a86c5ba9ea47b491f2e901`; merge commit `0c22bafbee52b74fa36902d46294d320ca981009` on `slice-8/host-deploy` (single conflict `lib/admin/view.php` resolved to `main` `?v=1.9.0`); `php -l`, `admin_auth_test.php` (A1–A8), `slice-7-nobreak-sweep.php` (27/27); clean tarball `s8l-redeploy.tgz` (`3` files, `0` symlinks, `0` forbidden); host BEFORE hashes matched Dec 28 deploy (`3/3` + `police-rooms.json`, `LINKS=0`); host AFTER hashes matched pin `a9a599b7` (`3/3`, `police-rooms.json` unchanged, `L=0`); standing cron list BEFORE/AFTER exact match (`3` jobs, `0` temp); `3/3` served CSS HTTP SHA-256 match including `admin.css?v=1.9.0`; `22/22` public/signed-out routes HTTP `200` (`21/21` public identical); `#97` note present; direct signed-out admin `10/10` GET `404` & `9/9` POST `404`; `admin_signed_out_sweep.php` (`107` pass, `1` standing Slice 6 baseline `HEAD /owner-admin/ 200`); `8/8` pending/cache/config `404`; `5/5` Police parity (`15,550` records, `712` weeks); signed-out navigation spot check.
- **Not checked / not run:** Owner re-walk on real phone and desktop (all 7 admin-track items above — Muse brings the list next); signed-in admin pages (did not sign in); AI migration/provider key/proposal walk (`not applicable`); live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - Zero credentials, passwords, tokens, API keys, or host config values were read, printed, hashed, stored, or committed in this run.
  - Pre-existing untracked workspace files (`VALIDATION-RECORD-slice-3L.md`, `lib/query/police-murders.php.backup`, `slice-6d-work/`, `slice-6e-work/`) were left untouched and never staged.
  - Note on `/api/query.php?exhibit=police-murders`: its SHA-256 was identical BEFORE (`e9a435a6...`) and AFTER (`e9a435a6...`) this redeploy (different from the Dec 28 snapshot's `86ea0d09...`), with identical `9,197` B, `match_count: 15550`, and `period_count: 15550`.
