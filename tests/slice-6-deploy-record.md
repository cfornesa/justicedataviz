# Slice 6M — Test-Host Deploy and Slice Proof Record (Issue #67, Milestone 14)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-21` (local CST `2026-12-21`)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-6/host-deploy` (`git remote -v` verified `https://github.com/cfornesa/justicedataviz.git`)
- **Deployed host pin (`origin/main` at deploy):** `0b1e578c10253358f3bdefe5a46ab310ae8296d3`
- **Branch base / revisions re-run tip (`origin/main` after `#69` fixture fix):** `50263b38b62456f70151185c723b65c75a706034` (diff from `0b1e578c`: `tests/admin_revisions_test.php` `+1` line only)
- **Target:** `https://test.justicedataviz.com` ONLY (`/home/u276695328/jdv-test` and `/home/u276695328/domains/test.justicedataviz.com/public_html`). Live `justicedataviz.com`, `.htaccess`, and the three standing cron jobs were never altered. `jdv-test-config.php` was edited solely by the owner (Owner Step A + `php_binary` line change).
- **Deploy route:** Hostinger hPanel File Manager upload + hPanel Custom Cron Jobs (`hpanel.hostinger.com`). Temporary cron jobs were deleted immediately after every capture.
- **Overall Result:** **PASS** — P1 to P7 PASS; all carried checks (`#59`, `#63`, `#64`, `#69`) PASS; standing cron list AFTER matches BEFORE character-for-character; zero secrets/hashes/config values leaked anywhere. Issues `#67`, `#69`, and `#63` stay open for Muse to close on this verified record (`#59` already closed on this run's evidence).

### Issue `#67` comment index
- Step 1: `7909961584` · Step 2: `7910345953` · Step 3: `7910346350` · Step 4 pause (Owner Step A): `7910346822`
- Muse DB-guard ruling: `7910380518` · Revisions Run 1 stop: `7910668319` · Muse fixture ruling: `7910688075`
- Edit suite (`#64` + `#69` `L3 screen`) PASS: `7910779778`
- Step 4 PASS: `7911234472` · Step 5 PASS: `7911319662` · Step 6 SKIP (`ROUTE: R1`): `7911234914` · `#59` host store test PASS: `7911320088`
- Step 7 (`#65` scripts + host findings): `7911364871` · P1 & Step 8 pause: `7911365359` · Muse Step 7 rulings: `7911380900`
- Step 8 (Owner Step B): `7911463344` · P2 FAIL diagnosis (`php_binary`): `7911675587` · Muse `php_binary` ruling: `7911710411`
- P2 PASS: `7911784786` · P3 PASS: `7911869168` · P4 pause: `7911869624`
- Owner P4 approval: `7911944863` · Muse corrected P4 append-only ruling: `7924420505`
- P4 staged room list (`2026-07-27`): `7924594966` · P4 PASS: `7924632299` · P5 PASS: `7924714535`
- P6 PASS: `7924815644` · P7 & Step 16 PASS: `7924816174` · Revisions Run 2 (`50263b38`) PASS: `7925616166`

---

## Five-part summary

1. **Deliverables:** Slice 6 tree deployed at pin `0b1e578c10253358f3bdefe5a46ab310ae8296d3` (`31/31` files exact SHA-256; `public/_probe/refresh-route.php` excluded), `tests/slice-6-deploy-record.md` (this file, sole file added on `slice-6/host-deploy`), and one comment per step on `#67`.
2. **Functionalities:** Steps 1–16 completed in order (Step 6 skipped because `#56` proved `ROUTE: R1`; Step 4 paused for Owner Step A; Step 8 paused for Owner Step B; P4 posted the full staged `2026-07-27` room list before clicking Approve).
3. **Data structures and algorithms:** None changed. Five admin tables created by `scripts/admin_migrate.php`; six exhibit rows imported by `scripts/admin_import_current.php`.
4. **Testing:** P1–P7 all PASS on the test host (`https://test.justicedataviz.com`); carried checks discharged by number (`#59` S1–S7 on host test DB; `#64` E1–E9, Discard & history, Public route smoke and `#69` `L3 screen` on local MySQL `9.6.0` at `0b1e578c`; `#63` V1–V9 and `#69` L1–L6 on local MySQL `9.6.0` at `50263b38`, plus partial Run 1 at `0b1e578c`).
5. **Criteria / pass test:** **PASS.** Signed-out actions refused (`107/108` sweep exact; `HEAD /owner-admin/` `200` empty-body accepted as Hostinger `hcdn`/LiteSpeed host finding); forced-failure refresh changed zero data bytes; published revision matched served page (`F4 - F1 = +342 B`) and reverted cleanly (`F5 === F1`); owner approved Police week `2026-07-27` and lane refreshed Gaza from the admin page alone with public pages reflecting both; cron list AFTER equals BEFORE character-for-character; zero secrets/hashes/config values leaked.

---

## Step 1 — Preconditions, BEFORE baseline, cron list, pre-overwrite hashes, probe check (`7909961584`)

- Fresh clone verified: `origin` = `https://github.com/cfornesa/justicedataviz.git` (fetch and push).
- `git ls-remote origin refs/heads/main` matched pin `0b1e578c10253358f3bdefe5a46ab310ae8296d3`.
- Issues `#55`–`#66` CLOSED (`#66` confirmation CONFIRMED at comment `7909696977`); `#59`, `#63`, `#69` merged and open for carried DB checks. `#56` ended `ROUTE: R1`.
- Host PHP versions: CLI `/usr/bin/php` -> `/etc/cl.selector/php-cli` = `PHP 8.5.14 (cli)` (where `proc_open` is disabled; see P2); web SAPI = `PHP/8.3.38`; `/opt/alt/php83/usr/bin/php` = `PHP 8.3.38` (`disable_functions => no value => no value`).
- Probe-file check (`1A`, `2026-12-21 05:02:37` CST): **ABSENT** in both `public_html/_probe` and `jdv-test/public/_probe` (`No such file or directory`). Stop line not triggered.
- Pre-overwrite host SHA-256 (`1B`, `2026-12-21 05:03:20` CST) — **11/11 matched pin `0b1e578c`**:

| Host path | SHA-256 | Match vs `0b1e578c` |
| --- | --- | --- |
| `index.php` | `81703bf027005453b6b0f9cc8cab479fbd21387328b1ad2c2871d45688291745` | exact |
| `api/query.php` | `69c7b8ac7eb9ab890cce1949a6c010edf7314f84dee5c0244800abcd4bb5e605` | exact |
| `assets/engine/camera.js` | `dfa2e609fb899ba135e7fd94d6d9231519ea636f95622e26c8efd5eb9b24ee57` | exact |
| `assets/engine/controls.js` | `3e4561930d807dd693cec41d928c9242064f39aed9fdc9999689926040048ba4` | exact |
| `assets/engine/engine.css` | `6fa3617d5e9e208631c8adb1ac511ce5ebe222f909f1c0c2a4e4d3245ec76e63` | exact |
| `assets/engine/engine.js` | `7f50cfba6229afccf8bf8248fbece04447f06742eeba488215fa6993fdf9a0f1` | exact |
| `assets/engine/lens.js` | `e14995be5b4865125bad6ed9821321f6ce4885a61a8e6177061c354ae0a4dd15` | exact |
| `assets/engine/plaque.js` | `5cdd0df607d93216d78c569c2c922a011eea6d53c76c69513af39d3862fb613c` | exact |
| `assets/engine/room.js` | `d80ff265822f558c6514d6b6e0d67c08453a1800b75de9f7995dd3c38c259e0a` | exact |
| `assets/engine/textures.js` | `e9a99ff9ccee8c70e344d2250891842717fbf0341fd0666c6870f081f3d81126` | exact |
| `assets/engine/wall.js` | `8797bf9572aaaaaab348bb915eac9514b4d0c6e721fcbfddd9c6b0ace9d9eee5` | exact |

- Approved Police rooms BEFORE SHA-256 (`1C`, `2026-12-21 05:03:50` CST):
  - `data/police-latest-week.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163`
  - `data/police-rooms.json`: `ab163560b348cf9385e39374bff1cfbacb7bac8996da58d65b3c419feb61587b` (`1,604` B, 2 rooms)
  - `data/police-week-2026-08-03.json`: `62174eb79e95bd9aa7673894e1ac3e0df362930534e56235dca281ccd9adc1f8` (`13,747` B)
  - `data/police-week-2026-08-10.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (`10,602` B)
- `var/pending/police` BEFORE listing: `img/`, `police-latest-week.json` (`10,516` B), `police-week-2026-08-03.json` (`13,747` B), `police-week-2026-08-10.json` (`10,606` B), `review-2026-08-10.html` (`196,098` B).
- **No-break baseline (BEFORE upload):**
  - `php tests/admin_nobreak_check.php --url=https://test.justicedataviz.com --update-baseline`: **PASS** (`12` entries, zero 5xx responses). Note: `#65`'s script hardcodes `/gaza-daily-counts`, `/gaza-named-list`, and `/incarceration-landscape` (`404` on host).
  - Direct baseline of all 11 real public routes (all HTTP `200`): `/` (`6,611` B, `c00130a5...`), `/sources` (`10,256` B, `6b15b1ad...`), `/police-murders` (`15,269` B, `878af264...`), `/government-killings` (`3,251` B, `ce5fc508...`), `/gaza` (`2,924` B, `dcfc51a1...`), `/media-mentions` (`2,952` B, `61c414e1...`), `/ice` (`3,098` B, `23c45db6...`), `/incarceration` (`3,166` B, `4fbbcf65...`), `/police-murders?view=plain` (`8,898` B, `fe9f7c82...`), `/police-murders/embed` (`14,654` B, `b89b3e51...`), `/api/query.php?exhibit=police-murders` (`7,966` B, `e592a646...`).

### Standing cron list BEFORE any change (verbatim; 3 standing, 0 temp)
1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-20 06:00:01`)
3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Not run yet`)

*Note: Hostinger hPanel caps cron commands at 255 characters (raw and escaped), strips backslashes, and strips `%` from `stat -c "%a %n"`. Step 1 ran as three short jobs (`1A`, `1B`, `1C`), each deleted immediately after capture.*

---

## Step 2 — Upload Slice 6 tree and verify SHA-256 (`7910345953`)

- Built `s6.tgz` (`53,588` B, `31` files) from pin `0b1e578c10253358f3bdefe5a46ab310ae8296d3`.
- Exclusion check (`tar -tzf s6.tgz | grep -E 'police-|public/data/img|pending|jdv-test-config|\.htaccess|_probe'`): **0 matches**. Explicitly excluded: `public/_probe/refresh-route.php` (F7 ruling, `#66` comment `7909412713`), `public/data/police-*`, `public/data/img/`, pending/approved Police files, `jdv-test-config.php`, `.htaccess`.
- Uploaded to `/home/u276695328/jdv-test/`, extracted (`2A`, `2026-12-21 05:16:25` CST: `OK2A`), copied `public/owner-admin/index.php` into `public_html/owner-admin/index.php`, removed temp `public/` and `s6.tgz`.
- Programmatic SHA-256 verification (`2B-1` `05:16:48`, `2B-2` `05:17:11`, `2B-3` `05:17:33`): **`VERIFIED=31 MISMATCH=0`**. Full table:

| Path | Host SHA-256 (exact match to `0b1e578c`) |
| --- | --- |
| `lib/admin/auth.php` | `3ca4d49a515ec8aca655fe0cdffb57017441445c33de9f56356b91bb7a5bf0a7` |
| `lib/admin/bootstrap.php` | `553abae2efd6d2ddcdce2a44029671305c79d3e67034fd0c01c3bb8a9d63959d` |
| `lib/admin/cards.php` | `492eaedf85a07792b79b9877aef8daa887d6984d95d5351203cd7c315fe31117` |
| `lib/admin/cron_next.php` | `7b4c4191f1b1bc87b6947904e9ccab62a882fd0e0845a0a36f342d1d7e405f03` |
| `lib/admin/edit.php` | `685d03a2106f2e1c8f37572b0a76de70875b8b35dec21d28dc6d14fc1f90bdbe` |
| `lib/admin/exhibits.php` | `2b8aebc4fb74374aec9fcd330c9b72d85605a7fdeb3b005c997ae67c08dfab1c` |
| `lib/admin/police.php` | `505ac36f8216f44c525cbb12ac125a070524d9f1f146a85ff5a695976f26e6fe` |
| `lib/admin/revisions.php` | `e86281ecac09c8dc6b5aa9ce1ff03f7370397aff86ebdf44de509bf964050f87` |
| `lib/admin/routes.php` | `be4f23c7fc9bbadb6ab626ecd33735fadf40d54adbe6f8e5be69728e1247fe3f` |
| `lib/admin/runner.php` | `4e1f5c904bdabef4a09ad5b6d286c79d77faf2b0e57c9a4960932a5831f801d2` |
| `lib/admin/store.php` | `a4fe2b9be44188c55861a432daaca42f0c3d20da6c4e7fe41f663b181d938ee8` |
| `lib/admin/view.php` | `53193014a0d23c762ca704ac0a7feaad67a45af191dcc9d2de3994c2ae249901` |
| `sql/admin.sql` | `c2f0e79d8181fbfa578ed670cb709af8ab7ff724c25dec7fc5a7947a3c3fe9f9` |
| `scripts/admin_hash.php` | `b773f3986a951957afb7c59449144ab59980f79b5eb90eb8e8693487d0babc0c` |
| `scripts/admin_import_current.php` | `050bc11549a94ab5b623440bcb041dd2ac90e1ff7b8e19900a88de3d803562b7` |
| `scripts/admin_migrate.php` | `19bcdc76bc7fa4cf642aa274c2816c06148a09e1e4afbfbbc9763c902142bf90` |
| `scripts/admin_run.php` | `04af805c051d3787f49fe6846cfe25fca98d3e39dae7f3936f69d83f61709e6a` |
| `scripts/refresh_exhibit_body.php` | `263c14dae62f92c9c9654922d23692fb427f05f6406a502f3fd1ec1cce2c2e2f` |
| `scripts/seed_all_exhibits.php` | `b80ea69798eb4767aedf35db81a088353aad576acb3fe9b07de13ffd6239572b` |
| `tests/admin_auth_test.php` | `091f87068bc754397f7492043c2530d9bf3118e38f5867f16bef2a7ec2a15f8d` |
| `tests/admin_cards_test.php` | `662944f9bfb60cf26ccd60a2638b2b7c04b58f2b2a92ee8fd6d00fb5c49606ae` |
| `tests/admin_edit_test.php` | `f45589ddedfb674fcdc2fe97f2b168fe11d6bb42cb511ba21041845320e11752` |
| `tests/admin_mutation_check.php` | `da624c82e68bbf16363024409e96f06882831d450e1491ba1742c434ad49e793` |
| `tests/admin_nobreak_check.php` | `fb4380c40b9517405598d1cc358de7ecbbaffb39fda8d71776f12fa0b9f76810` |
| `tests/admin_police_test.php` | `3784d0686ee504a44a69a5589f0c6bb1181dda6f16268d7c9c11ae1ded5a1542` |
| `tests/admin_revisions_test.php` | `4d102c34d3ceb311b583e2d1f76be26845569c42c244785c3cd6e4b35c7db10c` |
| `tests/admin_runner_test.php` | `9158dfee1545160a32640e91f74063d61fc3344f9be29d39d9150aeb8c3d3b80` |
| `tests/admin_secrets_scan.php` | `1c60017230a2c52eb71d877e40a866b3db3e05102197f6f1840fa85072dd5130` |
| `tests/admin_signed_out_sweep.php` | `47c1e26800fa5824898b3e195ea28335a6eeee53d7def4534c1a52f210c7ab46` |
| `tests/admin_store_test.php` | `44f0ac7ed2205e467aa14e83a3268e61c3c8b17512172751fc4af7122171ca58` |
| `public_html/owner-admin/index.php` | `499da5a08e4a40df2576e5a3b966690818f2919c7d37d8625ed081c6a4d5121e` |

- `2B-4` (`05:17:53`): `public_html/_probe` confirmed **ABSENT**; `public_html/owner-admin/` held only `index.php` (`779` B).

## Step 3 — Private admin directories `0700` (`7910346350`)

- Created `var/admin`, `var/admin/sessions`, `var/admin/jobs` (`3A`, `05:18:27`).
- Verified modes via `ls -ld` (`3A-verify`, `05:18:45`): all three `drwx------` (`0700`).

## Step 4 — Owner Step A and verification (`7910346822`, `7911234472`)

- Owner saved the `admin` block (with hash generated locally via `scripts/admin_hash.php`) in `/home/u276695328/domains/test.justicedataviz.com/jdv-test-config.php`. No password or hash passed through this lane.
- `php -l` (`4A`, `05:38:36`): `No syntax errors detected in /home/u276695328/domains/test.justicedataviz.com/jdv-test-config.php`.
- `jdv_admin_config()` (`4C`, `05:40:12`): `CFG_OK`.
- Slice 3K grep counts under `public_html` (`4B-run`, `05:57:04`, via temporary secret-free CLI helper `jdv-test/h6m_ops.php`, deleted in Step 16): `files_scanned=54`, `host=0`, `database=0`, `username=0`, `password=0`, `admin_password_hash=0`.

## Step 5 — Migration and import (`7911319662`)

- `scripts/admin_migrate.php` (`5A`, `05:58:01`): created `admin_revisions`, `admin_publishes`, `admin_drafts`, `admin_actions`, `admin_jobs`.
- `scripts/admin_import_current.php` (`5B`, `05:58:31`): `imported=6`.
- `h6m_ops.php verify5` (`5C`, `05:58:50`): `admin_tables_present=5`, `admin_revisions=6`, `admin_publishes=6`, `admin_drafts=0`, `admin_actions=0`, `admin_jobs=0`, `exhibits_count=6`. Every exhibit (`police-murders`, `government-killings`, `gaza`, `media-mentions`, `ice`, `incarceration`): `rev_no=1`, `origin=seed`, `action=import`, `eq=1`.

## Step 6 — Runner cron: SKIPPED (`7911234914`)

- `#56` proved `ROUTE: R1` (detached PHP CLI worker). No runner cron added; standing cron list remains the 3 jobs from Step 1.

## Step 7 — `#65` cross-cutting scripts against `https://test.justicedataviz.com` (`7911364871`, ruling `7911380900`)

- `tests/admin_secrets_scan.php`: **PASS** — local (`47` files, `3` checks); host with `JDV_DB_CONFIG` (`7H-2`, `06:00:09`, `42` files + `Log tables scan: OK`, `4` checks).
- `tests/admin_mutation_check.php`: **PASS** (`6` checks, exit `0`).
- `tests/admin_nobreak_check.php`: exit `1` (`11/12` passed; `FAIL [N1]: sources (/sources)` `status=200`, same `10,256` B, hash `6b15b1ad...` -> `25abe9f9...`). Proven caused by standing Gaza daily cron (`0 12 * * *`) firing on schedule at `2026-12-21T12:00:01Z`–`12:00:02Z` (`/data/status/gaza.json` `last_good_at` advanced to `2026-12-21T12:00:02Z`, `/sources` updated to `2026-12-21`). Accepted by Muse (`7911380900`). All 10 other real public routes exact byte match; 3 stale script slugs exact `404` match.
- `tests/admin_signed_out_sweep.php`: exit `1` (`107/108` passed; `FAIL [A2]: HEAD /owner-admin/ expected 404, got 200`). Direct check showed `HTTP/1.1 200 OK`, `body_len=0`, `Server: hcdn`, `X-Powered-By: PHP/8.3.38`, `X-Robots-Tag: noindex, nofollow`, `set-cookie: jdv_admin=<redacted>; path=/owner-admin/; secure; HttpOnly; SameSite=Strict`. Accepted by Muse (`7911380900`) as a recorded host finding (no code change). Secondary observation: `HEAD /owner-admin/?v=cards` returned `404` with `set-cookie: jdv_admin=<redacted>`.
- Host DB counts BEFORE (`7H-1`, `05:59:49`) vs AFTER (`7H-3`, `06:02:46`): **identical** (`exhibits=6`, `admin_revisions=6`, `admin_publishes=6`, `admin_drafts=0`, `admin_actions=0`, `admin_jobs=0`, `jdvtest_tables_left=0`). `var/admin/` held only `jobs/` and `sessions/` (`0700`); no `throttle.json` lockout.

## Step 8 — Owner Step B (`7911365359`, `7911463344`)

- Owner signed in directly in the open browser tab on `https://test.justicedataviz.com/owner-admin/` (`2026-12-21 12:05:54Z`; re-login after ~7h idle timeout/server restart at `2026-12-21 19:50:18Z`). No password passed through this lane.
- Per Muse ruling (`7910380518`), the lane drove the signed-in session for P2–P5.

---

## Proof checks P1–P7

- **P1 (R1 signed-out) — PASS** (`7911364871`, `7911365359`, ruling `7911380900`): `107/108` sweep exact (`HEAD /owner-admin/` `200` empty-body accepted as host finding); zero DB mutations (`7H-1 === 7H-3`); browser fetch of `GET https://test.justicedataviz.com/owner-admin/` returned HTTP `200`, title `Owner sign in — Justice Data Viz`, login form only (`1` `input[type="password"]`, `1` hidden `input[name="csrf"]`, `Sign in` button, `0` `<a>` links, `0` console errors, `x-robots-tag: noindex, nofollow`, `cache-control: no-store, no-cache, must-revalidate`).
- **P2 (Refresh Gaza from admin page alone) — PASS** (`7911675587`, ruling `7911710411`, `7911784786`):
  - **Job `id=1` (failed first attempt, preserved in `admin_jobs`):** `12:07:49Z` -> `12:07:52Z`, `gaza · failed`, `exit_code=null`, `summary="Refresh failed"` (`1.log` `23` B). Root cause proven via `P2-diag2` + `P2-php83`: `/usr/bin/php` (`PHP 8.5.14`) disables `proc_open`, causing `lib/admin/runner.php:182` to throw `Error: Call to undefined function proc_open()`. Gaza files stayed byte-identical (`GAZA_MISMATCHES=0`). Owner updated `php_binary` to `/opt/alt/php83/usr/bin/php` (`PHP 8.3.38`, `disable_functions` empty).
  - **Job `id=2` (re-run, zero hPanel steps):** `12:19:17Z` -> `12:19:20Z`, `gaza · ok`, `success; last good: 2026-12-21T12:19:18Z`.
  - Sidecar `/data/status/gaza.json`: `last_good_at` `2026-12-21T12:00:02Z` -> `2026-12-21T12:19:18Z` (`state=ok`).
  - `gaza-daily-counts.json` (`251,151` B): `updated_at` `12:00:01Z` -> `12:19:17Z` (`721a503f...` -> `9159461625f7f1a81455b0b6caad23fcd8edf0a13df1aff5409abd22f15ab4f3`).
  - `gaza-infrastructure.json` (`411,775` B): `updated_at` `12:00:02Z` -> `12:19:18Z` (`05d25e33...` -> `bdc3e17fc758abc9d2d6cf7aabdfbd714dc5143fca1c6f671f6807fac60e4b79`).
  - `gaza-named-list.json` (`22,367,398` B): `updated_at` `2026-12-20T01:05:46Z` (`f6e4cb178b14d6bc0f1edbe79a8edcddca7e3215922ea3b10fc756cc03e90a2a`; layer sidecar updated `12:19:17Z`, upstream unchanged).
  - `/sources`: `Data status: current, last good update 2026-12-21`.
- **P3 (Forced failure drill + recovery) — PASS** (`7911869168`):
  - Created `var/admin/drill-gaza` (`P3-create`, `06:20:06` CST / `12:20Z`).
  - Job `id=3` (`12:20:36Z` -> `12:20:39Z`): `gaza · failed`, `failure: Fixture read failed; last good data kept; last good: 2026-12-21T12:19:18Z; stale: failed_pull`. Gaza card confirmed `last good data kept`. Sidecar: `state=stale`, `stale_reason="failed_pull"`, `last_good_at=2026-12-21T12:19:18Z`. `/sources`: `Data status: STALE. The last pull failed. Showing the last good file from 2026-12-21.`
  - Byte-identity vs P2 AFTER: **`GAZA_MISMATCHES=0`** (`gaza-daily-counts.json` `91594616...`, `gaza-infrastructure.json` `bdc3e17f...`, `gaza-named-list.json` `f6e4cb17...`).
  - Removed `var/admin/drill-gaza` (`P3-remove`, `06:21:19` CST; `No such file or directory`).
  - Recovery job `id=4` (`12:22:04Z` -> `12:22:07Z`): `gaza · ok`, `success; last good: 2026-12-21T12:22:04Z`. Sidecar cleared (`state=ok`, `stale_reason=null`, `last_good_at=2026-12-21T12:22:04Z`). `/sources` back to `Data status: current, last good update 2026-12-21`. Recovery SHA-256: `gaza-daily-counts.json` `8aaf6325...`, `gaza-infrastructure.json` `fe9b2044...`, `gaza-named-list.json` `f6e4cb17...`.
- **P4 (Approve Police week `2026-07-27`, 0 withholds) — PASS** (`7911869624`, `7911944863`, `7924420505`, `7924594966`, `7924632299`):
  - Initial Police `Refresh now` (`job id=5`, `12:22:24Z` -> `12:22:33Z`, `police-murders · ok`) left Pending empty because upstream MPV `source_newest` stops at `2026-08-18` (both `2026-08-10` and `2026-08-03` already approved).
  - Under owner approval (`7911944863`) and corrected append-only ruling (`7924420505`, no restore click): staged historical week `2026-07-27` (`P4-stage`, `19:52:07Z`; `13` records, `2026-07-27..2026-08-02`, `file_sha256=61375b4e4e71e947034dd1df13bdb1328c916fc70df3b32d61617a7102a6f0d8`, `content_sha256=ec295682f3d9e11da38f5b092117a07ad7593da3b1a3ed32755699d69c7e4e92`, 2 cached photos: `#5` Jason Anthony Green `14,161` B, `#12` Brian P. Conrad `1,895,011` B). Live approved files unchanged after staging. Full 13-row list posted at `7924594966` BEFORE approve click.
  - Approved from `/owner-admin/?v=week&week=2026-07-27` (`0` withholds, `19:54:19Z`, zero hPanel steps). Actions log row: `2026-12-21 19:54:19 · owner · approve · police-murders · 2026-07-27 · ok · Room approved; database updated`. Card: `Approved rooms: 3`, `Pending: 0`, `Newest approved week: 2026-08-10`.
  - Exact hash check (`BAD_COUNT=0`):
    - `police-week-2026-08-03.json`: `62174eb79e95bd9aa7673894e1ac3e0df362930534e56235dca281ccd9adc1f8` (**exact Step 1 match**)
    - `police-week-2026-08-10.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (**exact Step 1 match**)
    - `police-latest-week.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (**exact Step 1 match**)
    - `police-week-2026-07-27.json`: `7,193` B, `61375b4e4e71e947034dd1df13bdb1328c916fc70df3b32d61617a7102a6f0d8` (matches pending & index)
    - `police-rooms.json`: `2,144` B, `9ba8d373b738fcee5bb85fc97bd451f55d042d4056eea58004b0479cce10f45f` (`totals.rooms=3`, `totals.records=58`, `coverage=2026-07-27..2026-08-16`; `rec0_identical=YES`, `rec1_identical=YES`, `rec2_valid_2026_07_27=YES`)
  - Public verification: `/api/query.php?exhibit=police-murders&meta=1` (`store_version=9ba8d373b738`, `approved_weeks=["2026-08-10","2026-08-03","2026-07-27"]`), query `2026-07-27..2026-08-02` (`match_count=13`, `complete=true`), Plain View renders `Paul Andrew Terry`, `Brian P. Conrad`, `Jason Castillo`.
- **P5 (Revision proof on `police-murders`) — PASS** (`7924714535`):
  - `media-mentions` (placeholder) attempted first; empty `js`/`source_url` properly refused `Save draft` with `js: required`. Switched to `police-murders` (issue requires "one exhibit; recommended: Media Mentions").
  - `F1`: `15,269` B, `503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42`
  - `F2`: `15,269` B, `503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42` (`F1 === F2`)
  - `F3` (after Save draft rev 2, `19:56:08Z`, CSS comment `\n/* Slice 6M P5 revision proof */`): `15,269` B, `503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42` (`F3 === F1`)
  - `F4` (after Confirm Publish rev 2, `19:56:47Z`): `15,611` B, `be8979f27f0bb13d81c666197ee7c1d3fb07f107f73564ba0370795e940966ca` (`F4 !== F1`, `+342` B = exact rev 2 delta `13,963 - 13,621`, comment present)
  - `F5` (after Confirm Revert to rev 1, `19:57:18Z`): `15,269` B, `503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42` (`F5 === F1`, comment absent)
  - Rev 1 `body_sha256=1fd9115074e3c3538fa668751e60488d0a0c4d6a22efc136eddaca086649e713` (`13,621` B); rev 2 `body_sha256=b13b9b8b19671d2da76584ae0d8c68ef662ee40adb3973b32e0c1ef7172742c8` (`13,963` B). Police card AFTER: `Live revision 1`, `Drift no`.
- **P6 (No-break + cron equality) — PASS** (`7924815644`):
  - 5 unchanged live exhibits (HTTP `200`, exact byte match to Step 1): `/government-killings`, `/gaza`, `/media-mentions`, `/ice`, `/incarceration`.
  - 3 stale `#65` script slugs (exact baseline `404` match): `/gaza-daily-counts`, `/gaza-named-list` (real slug `/gaza` `200` exact), `/incarceration-landscape` (real slug `/incarceration` `200` exact).
  - 6 expected P2/P3/P4 deltas (all HTTP `200`): `/`, `/sources` (includes `12:00 UTC` Gaza cron delta), `/police-murders` (exact P5 `F1`/`F5`), `/police-murders?view=plain` (`8,898` -> `9,234` B for 3rd room `2026-07-27`), `/police-murders/embed`, `/api/query.php?exhibit=police-murders` (`store_version` `ab163560b348` -> `9ba8d373b738`, `approved_records` `45` -> `58`).
  - Cron list AFTER equals BEFORE character-for-character (`CRON_EXACT_MATCH=True`, `3` standing, `0` temp).
- **P7 (Secrets) — PASS** (`7924816174`):
  - `public_html` (`P7-1`, `13:58:19` CST): `files_scanned=59`, `host=0`, `database=0`, `username=0`, `password=0`, `admin_password_hash=0`.
  - `var/admin/jobs` (`P7-2`, `13:58:50` CST): `5` files (`1.log` `23` B, `2.log` `45` B, `3.log` `111` B, `4.log` `45` B, `5.log` `46` B), `host=0`, `database=0`, `username=0`, `password=0`, `admin_password_hash=0`.
  - Host `tests/admin_secrets_scan.php` with `JDV_DB_CONFIG` (`P7-3`, `13:59:10` CST): `PASSED: 4 checks` (`42` files, `Log tables scan: OK`).

---

## Carried checks (by issue and number)

| Issue | Suite / Environment | Checks | Result |
| --- | --- | --- | --- |
| `#59` | `tests/admin_store_test.php` — **host test database** (`jdvtest_*` prefix only; `jdvtest_tables_left=0`; `7911320088`) | `S1`, `S2`, `S3`, `S4`, `S5`, `S6`, `S7` | **PASS** (all 7) |
| `#64` | `tests/admin_edit_test.php` — **local** disposable Homebrew MySQL `9.6.0`, DB `jdv_test`, PHP `8.5.5` (`pdo_mysql`), pin `0b1e578c` (not run on host: drops/guards on empty DB, uses `git` + `php -S`; `7910779778`) | `E1`, `E2`, `E3`, `E4`, `E5`, `E6 form`, `E6 page`, `E7 validation`, `E7 form`, `E8`, `E9`, `Discard and history` (history-byte comparison did not reproduce), `Public route smoke` | **PASS** (`EXIT_EDIT=0`, `TABLES_AFTER_EDIT=0`) |
| `#69` | `tests/admin_edit_test.php` — **local** MySQL `9.6.0`, `jdv_test`, PHP `8.5.5`, pin `0b1e578c` (`7910779778`) | `L3 screen` (marker-dropping publish shows named refusal on screen) | **PASS** |
| `#63`, `#69` | `tests/admin_revisions_test.php` Run 1 (partial) — **local** MySQL `9.6.0`, `jdv_test`, PHP `8.5.5`, pin `0b1e578c` (`7910668319`) | Passed: `V1`–`V6`, `V7`, `V8 dry-run`, `V8 admin`, `V9 static`, `V9 legacy seed`, `L1`, `L2`. Stopped at line 209 (stale `$edit` fixture dropping `data-jdv-plain-link`, NOT a production defect). Not run in Run 1: `V9 admin seed`, `L3`–`L6`. | Partial stop (`exit 255`, `TABLES_AFTER_REVISIONS=0`) |
| `#63`, `#69` | `tests/admin_revisions_test.php` Run 2 (proof of record) — **local** MySQL `9.6.0`, `jdv_test`, PHP `8.5.5`, merged tip `50263b38` (not run on host: drops `exhibits`; `7925616166`) | `V1`, `V2`, `V3`, `V4`, `V5`, `V6`, `V7`, `V8 dry-run`, `V8 admin`, `V9 static`, `V9 legacy seed`, `V9 admin seed`, `L1`, `L2`, `L3`, `L4`, `L5`, `L6` | **PASS** (all 18; `EXIT_REVISIONS=0`, `TABLES_AFTER_REVISIONS=0`) |

---

## Step 16 — Final DB state, cleanup, and cron list AFTER (`7924816174`)

- `S16-verify5` (`13:59:38` CST): `admin_tables_present=5`, `admin_revisions=7`, `admin_publishes=8`, `admin_drafts=1`, `admin_actions=17`, `admin_jobs=5`. All 6 exhibits `eq=1` (`police-murders` `rev_no=1`, `origin=seed`, `action=revert`, `eq=1`; other 5 `rev_no=1`, `origin=seed`, `action=import`, `eq=1`).
- `S16-cleanA` (`14:00:12`) + `S16-cleanB` (`14:00:32`): `h6m_ops.php`, `h6m_read27.php`, `h6m_p2diag.php`, `var/admin/drill-gaza`, and `public_html/_probe` all absent (`No such file or directory`; `CLEAN_OK`).
- **Standing cron list AFTER reload (verbatim; 3 standing, 0 temp — exact character-for-character match to BEFORE):**
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-21 06:00:01`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Last run: 2026-12-21 08:30:01`)
  *(All three standing crons fired cleanly on schedule on `2026-12-21`.)*

---

## Rulings applied & findings for `#68`

### Rulings applied
1. `7910380518` (Muse): `admin_store_test.php` on host test DB; `admin_revisions_test.php` and `admin_edit_test.php` on local disposable Homebrew MySQL `9.6.0` (`jdv_test`); lane drives signed-in session for P2–P5.
2. `7910688075` (Muse): `tests/admin_revisions_test.php:209` stale `$edit` fixture fixed separately on `#69` (`50263b38`); host run continued without blocking.
3. `7911380900` (Muse): `/sources` delta accepted as scheduled `12:00 UTC` Gaza cron update; `HEAD /owner-admin/` `200` empty-body accepted as recorded host finding (no code change).
4. `7911710411` (Muse): `php_binary` updated by owner to `/opt/alt/php83/usr/bin/php` (`PHP 8.3.38`, `disable_functions` empty) instead of `/usr/bin/php` (`PHP 8.5.14`, `proc_open` disabled).
5. `7911944863` (owner) & `7924420505` (Muse): P4 corrected to single approve click for `2026-07-27` (0 withholds, append-only 3-room `police-rooms.json`; existing 3 approved files must match Step 1 exactly).

### Host findings & UX notes recorded for `#68`
- Hostinger `hcdn`/LiteSpeed returns `200 OK` (empty body) for `HEAD /owner-admin/`, and returns `404` **with** `set-cookie: jdv_admin=...` on signed-out `HEAD /owner-admin/?v=cards`.
- Hostinger CLI `/usr/bin/php` (`PHP 8.5.14`) disables `proc_open`, while `/opt/alt/php83/usr/bin/php` (`PHP 8.3.38`, matching web SAPI) leaves `disable_functions` empty. Note for `#68` / Slice 14 cutover: document `php_binary` explicitly, and consider making `lib/admin/runner.php` log non-secret error classes rather than silent `catch (Throwable) {}`.
- `jdv_admin_refresh_text()` displays `pending week built; approve it in Pending` on exit `0` even when `Pending: 0`.
- After approving a pending week, `?v=pending` removes the card so no inline flash banner displays there (gate result appears in `?v=log` and `?v=cards`).
- Browser `<textarea>` POST normalizes `\n` -> `\r\n`, causing a CSS-only edit to report `Changed fields: html, css, js`; reverting to rev 1 restores exact original `\n` bytes.
- Placeholder exhibit `media-mentions` has empty `js` and `source_url` in its seeded row, so `jdv_admin_validate_body()` rejects saving a CSS-only edit with `js: required`.
- `tests/admin_nobreak_check.php` (`#65`) hardcodes stale slugs `/gaza-daily-counts`, `/gaza-named-list`, and `/incarceration-landscape` instead of `/gaza` and `/incarceration`.

---

## Section 6 — Ramifications

- Slice 6 Admin Core is proven end-to-end on the real test host (Apache/LiteSpeed `PHP/8.3.38`, `hcdn`, real MySQL, detached R1 worker via `/opt/alt/php83/usr/bin/php`, real owner sign-in and approval).
- All carried database checks across `#59`, `#63`, `#64`, and `#69` are now discharged on real MySQL with zero open failures.
- The live domain `justicedataviz.com` was never touched; cutover stays in Slice 14.
- Two concrete deployment constraints surfaced on the test host instead of at cutover: `php_binary` must match a CLI binary without `proc_open` disabled (`/opt/alt/php83/usr/bin/php`), and `hcdn`/LiteSpeed `HEAD` semantics differ from local `php -S`.

### Checked / Not Checked / Assumptions or Unverified
- **Checked:** Host Steps 1–16 and P1–P7; `31/31` deployed SHA-256 matches; `0` secrets/hashes/config values across `public_html` (`59` files), `var/admin/jobs` (`5` logs), and host DB log tables; all three standing crons unchanged and observed running on schedule; `#59` on host DB; `#63`, `#64`, and `#69` on local MySQL `9.6.0` (`jdv_test`).
- **Not checked / out of scope:** Live domain `justicedataviz.com` (never touched); re-approval of `2026-08-10` (withdrawn by append-only ruling `7924420505`); `admin_revisions_test.php` and `admin_edit_test.php` on the live host DB (disallowed by destructive table guards, ruled local at `7910380518`); `media-mentions` publish/revert (placeholder row has empty `js`/`source_url`).
- **Assumptions / notes:** Host test `police-rooms.json` intentionally remains a 3-room index (`2026-08-10`, `2026-08-03`, `2026-07-27`, `58` records) per ruling `7924420505`. `admin_drafts` retains `1` row from P5 (revert updates `admin_publishes` and `exhibits` without deleting draft pointers). `admin_jobs` retains job `id=1` (failed first attempt under PHP `8.5.14`) alongside `id=2`–`5`.
