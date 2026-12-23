# Slice 7N — Test-Host Deploy, First Full Pull, Owner Approval, Parity Proof on Host — Act 1 (Issue #83, Milestone 16)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-23` (local `2026-12-22` CST)
- **Repo / Branch:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), branch `slice-7/host-deploy`
- **Merged `origin/main` pin:** `60a7f29dccd37da54a8659e760e31734b2d28390` (verified via `git ls-remote origin refs/heads/main`)
- **Cache-bust commit on branch:** `60454091281f0c54f3d5ae3179fbbef03c049351` (`Bump cache-busting query versions for Slice 7 deploy (#83)`)
- **Target host:** `https://test.justicedataviz.com` (`u276695328`, Cloud Startup Hosting) ONLY. Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, and `/home/u276695328/jdv-police-photo-cache` were never touched, moved, or deleted.
- **Host PHP binary:** `/opt/alt/php83/usr/bin/php` (never `/usr/bin/php`).
- **Act 1 Verdict:** **PASS** (Issue `#83` remains **OPEN** for Act 2 — the redeploy after accessibility audit `#84` and walk `#86` fixes).
- **Issue `#83` comments:** Step 1 `issuecomment-7973128557`; Steps 2–3 `issuecomment-7973451621`; Step 4 `issuecomment-7973549586`; Step 5 `issuecomment-7973795650`; Muse Slice 8 notes `issuecomment-7973977399`; Publish-path diagnosis `issuecomment-7974369584`; Muse Clicks 1–4 withhold exercise `issuecomment-7975129589`; Step 7 summary and Act 1 closing record posted with this commit.

---

## 1. Deliverables

- `tests/slice-7-deploy-record.md` (this file) on `slice-7/host-deploy`.
- Deployed code/asset tree (`60454091281f0c54f3d5ae3179fbbef03c049351`: `60a7f29d` + 5-file cache-bust commit) to `test.justicedataviz.com` under the copy rule (30 code/asset files only; zero `public/data/police-*` or photos uploaded).
- First full pull built on the host (`pull-0458c24595ae3554`) and approved by the owner (`15,550` records, `712` weeks — exact match to manifest).
- Per-step comments on issue `#83` plus Act 1 closing record.

## 2. Functionalities

1. Deployed the verified merged tip (`60a7f29d`) plus the surgical 5-file `?v=` cache-bust bump (`60454091`), verifying `30/30` host SHA-256 digests and zero symlinks at upload destinations.
2. Published the Police exhibit body through `scripts/refresh_exhibit_body.php --slug=police-murders` (calls Slice 6 `jdv_admin_apply_published()`).
3. Warmed `var/pending/police/img/` non-destructively via `cp -rn` from the preserved 7E cache (`/home/u276695328/jdv-police-photo-cache`) and ran the resumable full-pull builder (`scripts/cron_refresh_police.php` on `/opt/alt/php83/usr/bin/php`).
4. Owner approved `pull-0458c24595ae3554` in `/owner-admin/` and updated the stale Police description (revision 5 published).
5. Exercised all four clicks of the withhold path (record withhold + resolve, photo withhold + resolve) on `Alexander James Russom` (`2025-01-15`, Mountain City, TN) — authorized by the owner and executed by Muse (`issuecomment-7975129589`).
6. Completed the full Step 7 verification sweep, browser overlay/dialog/single-dialog/fullscreen exercise, bare-page photo request log, post-publish disk footprint read, and verbatim standing cron comparison.

## 3. Data structures and algorithms

None.

---

## Step 1 — Preconditions & Host BEFORE State (`2026-12-23T00:10Z`–`00:17Z`)

- `git ls-remote origin refs/heads/main` returned `60a7f29dccd37da54a8659e760e31734b2d28390` (exact pin match).
- Branch `slice-7/host-deploy` cut from `60a7f29dccd37da54a8659e760e31734b2d28390`. Local untracked workspace files (`VALIDATION-RECORD-slice-3L.md`, `slice-6d-work/`, `slice-6e-work/`) were left untouched and never staged.
- **Served code BEFORE:** Matched Slice 6 (`0b1e578c10253358f3bdefe5a46ab310ae8296d3`) across 21/21 checked existing files (`public_html/assets/engine/engine.js` verified 64-char SHA-256 `7f50cfba6229afccf8bf8248fbece04447f06742eeba488215fa6993fdf9a0f1` via HTTP after a 63-char transcription drop in the hPanel modal). `public_html/assets/design` and `public_html/assets/img/profile` did not exist yet.
- **Served store BEFORE (`public_html/data/`):** `police-gens` absent (flat files). 3 rooms / `58` records (`2026-08-10`: `20`, `2026-08-03`: `25`, `2026-07-27`: `13`):
  - `police-rooms.json`: `9ba8d373b738fcee5bb85fc97bd451f55d042d4056eea58004b0479cce10f45f` (`2,144` B)
  - `police-latest-week.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (`10,602` B)
  - `police-week-2026-08-10.json`: `82e9954b643b49bb4b8293c14bd45a23a89e163` (`10,602` B)
  - `police-week-2026-08-03.json`: `62174eb79e95bd9aa7673894e1ac3e0df362930534e56235dca281ccd9adc1f8` (`13,747` B)
  - `police-week-2026-07-27.json`: `61375b4e4e71e947034dd1df13bdb1328c916fc70df3b32d61617a7102a6f0d8` (`7,193` B)
  - `img/police/`: `12` files
- **Pending store BEFORE (`jdv-test/var/pending/police/`):** `img/` (`2,979,025` B), `police-latest-week.json`, `police-week-2026-07-27.json`, `police-week-2026-08-03.json`, `police-week-2026-08-10.json`, `review-2026-08-10.html` (no `pulls/` dir yet).
- **Preserved 7E photo cache (`/home/u276695328/jdv-police-photo-cache`):** `3,245` files, `322,703,972` B (`307.75` MiB), regular directory outside web roots.
- **Symlink check BEFORE:** zero symlinks across `jdv-test/exhibits/police-murders`, `jdv-test/lib/admin`, `jdv-test/lib/query`, `jdv-test/scripts`, and `public_html/assets`; `ls -ld` confirmed `public_html`, `public_html/data`, `public_html/assets`, `public_html/assets/engine`, `public_html/index.php`, `public_html/assets/shell.css`, `jdv-test`, `jdv-test/var/pending/police`, and `jdv-police-photo-cache` are all regular dirs/files.
- **hPanel Cloud Startup Resources Usage BEFORE:** Disk `18.9 GB of 200 GB used` (`9%`, `181.1 GB` free); Inodes `97,896 / 2,000,000` (`5%`, `1,902,104` free).
- **Admin signed-out state BEFORE:** `GET /owner-admin/` → `200` (`738` B); `GET /owner-admin/?v=cards` → `404`; `GET /owner-admin/?v=pending` → `404`.
- **`/police-murders` HTML BEFORE:** `200` (`15,269` B), served stale description `"One week of records from Mapping Police Violence, rendered as an interactive Three.js memorial space (Slice 0 fit test)."`, imported `/assets/engine/engine.js?v=1.2.0`, linked bare `/assets/shell.css`.

### Exact 30-File Upload Set (listed before uploading; copy rule satisfied)

- To `/home/u276695328/jdv-test/` (10 files): `exhibits/police-murders/{exhibit.css,exhibit.html,exhibit.js}`, `lib/admin/{cards.php,police.php,view.php}`, `lib/query/police-murders.php`, `scripts/{approve_police_week.php,build_police_data.php,cron_refresh_police.php}`.
- To `/home/u276695328/domains/test.justicedataviz.com/public_html/` (20 files): `index.php`, `assets/shell.css`, `assets/design/{LICENSE-lucide.txt,README.md,capabilities.js,icons.js,overlay.css,overlay.js,tokens.css}`, `assets/engine/{camera.js,controls.js,engine.css,engine.js,plaque.js,room.js,textures.js,wall.js}`, `assets/img/profile/{female.svg,male.svg,unidentified.svg}`.
- Excluded: zero `public/data/police-*`, zero photos, zero `jdv-test-config.php`, zero `.htaccess`, zero symlinks.

---

## Step 2 — Surgical Cache-Bust Commit (`60454091281f0c54f3d5ae3179fbbef03c049351`)

Only the 5 named version-string files were edited (12 insertions / 12 deletions, query strings only):
1. `public/assets/engine/engine.js`: `./wall.js?v=1.2.0` → `./wall.js?v=1.5.0`
2. `public/assets/engine/room.js`: `./textures.js` → `./textures.js?v=1.5.0`
3. `public/assets/engine/plaque.js`: `../design/overlay.js?v=1.3.0` → `../design/overlay.js?v=1.4.0`, `./textures.js` → `./textures.js?v=1.5.0`
4. `public/index.php`: all 6 `href="/assets/shell.css"` (lines 213, 239 [500 error page], 300, 443, 742, 885) → `href="/assets/shell.css?v=1.5.0"`
5. `lib/admin/view.php`: both 2 `href="/assets/shell.css"` (lines 19, 74) → `href="/assets/shell.css?v=1.5.0"`

(`exhibits/police-murders/exhibit.js` left at `?v=1.3.0` because the host last served `?v=1.2.0` and `tests/police_rooms_check.php:123` asserts `?v=1.3.0`.)

Local verification after edits:
- `php -l public/index.php lib/admin/view.php`: PASS.
- `php tests/admin_auth_test.php`: PASS (A1–A8).
- `php tests/slice-7-nobreak-sweep.php`: PASS (27/27).
- `php tests/police_rooms_check.php`: checks 1–19 PASS; line 263 (`FAIL 8 engine unchanged` vs historical commit pin `f8a5c1573e211a9a78e41c06a0794b297b398bc1`) tripped specifically by the authorized `?v=` edits on `engine.js`, `room.js`, and `plaque.js`. `tests/police_rooms_check.php` was left untouched per Option A / #83 surgical scope (Muse rules its move at merge).

---

## Step 3 — Upload, Symlink-Safe Extract & 30/30 SHA-256 Verification

- Tarball: `s7n.tgz` (`92,245` B, SHA-256 `8825f12873e5e63c06b4a672314756192bf4c2ba0be7b0b24ed48c201943cc5f`), `files=30 symlinks=0 forbidden=0`.
- Extracted to `.s7n-stage`, `find .s7n-stage -type l` empty, copied via `cp -rP`, cleaned up `.s7n-stage` and `s7n.tgz`.
- Result: **`DEPLOYED_VERIFIED=30/30 MISMATCH=0`**, `lens.js` unchanged (`e14995be5b4865125bad6ed9821321f6ce4885a61a8e6177061c354ae0a4dd15`), all 5 `public_html/data/police-*.json` unchanged (`DATA_UNCHANGED=True`).

| Path | Bytes | Host SHA-256 (exact match to `60454091`) |
| --- | ---: | --- |
| `jdv-test/exhibits/police-murders/exhibit.css` | 6,106 | `67d216f9f5503edac2d0888450ef21d5e34cd7516e315d219f8db390502dc577` |
| `jdv-test/exhibits/police-murders/exhibit.html` | 3,425 | `e8412a688fa64733060927fdae6e97f3eeebcf0e283d2c515d56a3946b2f7946` |
| `jdv-test/exhibits/police-murders/exhibit.js` | 27,363 | `5f0cf7d14b26bd9ed5e0b96bff81d21a1ff8129c0d28a6373fa2391ecb6a32b9` |
| `jdv-test/lib/admin/cards.php` | 7,618 | `590c4cc26224aa66f88883f74103f6236538bf55e246d88d2a3c4de47192e0d2` |
| `jdv-test/lib/admin/police.php` | 28,904 | `ab8df1899c1c73d43c7b24eeab2a5e127ce0fc24aa85b7afadbab9fd0f948ba1` |
| `jdv-test/lib/admin/view.php` | 3,834 | `b8a9bc4510132b779238108e8d0754eab698cc354bc04f44c29465b6031da377` |
| `jdv-test/lib/query/police-murders.php` | 14,812 | `12da31a7b02c2cd11510bd167067c6981ffedc692a788fa81fe74e5d01a27c67` |
| `jdv-test/scripts/approve_police_week.php` | 41,785 | `ef6960bc41fcbfabd4bb85f99fe435aef41c6727059b237e28a9577f57cfc628` |
| `jdv-test/scripts/build_police_data.php` | 45,766 | `7b1568249f0b7af9029f0da05aa7961011cbe4c3ed0f544f136b16aaee175b91` |
| `jdv-test/scripts/cron_refresh_police.php` | 1,745 | `16fc20d253b0eed7e0a49b51bcecb253fe2e60b5b00eafe2bb8e1fc5d46b1a28` |
| `public_html/index.php` | 38,540 | `4ea5f38ae60c1cb844f7581edbce616d28cce6103db0a154f795225082cc2e3d` |
| `public_html/assets/shell.css` | 12,069 | `932423442a3fc10cc0726b44ef31a3598b9e73c06b2c7a9d6144e071ff754756` |
| `public_html/assets/design/LICENSE-lucide.txt` | 3,928 | `069d4668f27dcc150d28cc6c69f6275abf33abec3d5027b2fdb383e34627947e` |
| `public_html/assets/design/README.md` | 4,092 | `1ff0b1c72516c73f1b9eb515e8b2e1029336b1175ea4f1875de56352fb785dae` |
| `public_html/assets/design/capabilities.js` | 1,928 | `93af418e5e0476999100d92d4f25afd7fcf38f78f06eef1c1f928df6a7925cd4` |
| `public_html/assets/design/icons.js` | 3,148 | `cd005c52c26d8ace62552d9ba4713ee900c8076a543257ff8af1220973c872e9` |
| `public_html/assets/design/overlay.css` | 16,151 | `b940af708f4f59965ce989d59428fc6a85213c8a223fb819c4e9fd6faa15a62e` |
| `public_html/assets/design/overlay.js` | 16,790 | `f47a0bb8c956fd737e4ed401831b22ff047b441e6c7bbe535c08584bad79d3dd` |
| `public_html/assets/design/tokens.css` | 1,259 | `e2a658720a3c375e36272868b0cf894c48d2df0cfa5b28cd0c5c06c2ea1d6bf8` |
| `public_html/assets/engine/camera.js` | 13,249 | `9a793b4f7e32648beaebd7e39d8a53016b8b89fdad6f9e901048117d2f09ff41` |
| `public_html/assets/engine/controls.js` | 25,368 | `5545aaf4df27f9d5508650f93edcd741a2a1b1722a405b0975174abdc1bc55d4` |
| `public_html/assets/engine/engine.css` | 5,042 | `935bc156d4e12206ead0ab89d91a75c02463e2d20ca8eaf157914589f2c6c9f3` |
| `public_html/assets/engine/engine.js` | 25,065 | `7f0389c51ab8759f4855437d51aa0d86d7359fdad94280817671befda141453a` |
| `public_html/assets/engine/plaque.js` | 7,090 | `e2c15dfad1f8b8629fe598d4691e9b2451de1164e9cd87a9b2158aa7052a1317` |
| `public_html/assets/engine/room.js` | 14,070 | `6dd05e004425415837e7659388b2c96005695c4dd5605882f202d0a75f090a84` |
| `public_html/assets/engine/textures.js` | 9,704 | `9574f2961f04b73717bc1660e7df1e2f9b5127fddf00e2a0a254bc6ddbd84424` |
| `public_html/assets/engine/wall.js` | 2,396 | `01e0df4a99ae9cf3fcbe3e0b75806581a3703abdf3cf5a90a904ac4ae4415202` |
| `public_html/assets/img/profile/female.svg` | 305 | `58dbcaa0e15788f88636e3f520f6aa75e039b732cc83e7c3eff77a455ccb3544` |
| `public_html/assets/img/profile/male.svg` | 288 | `bfa072eb1a4f562180eb6b63c173489081e4b23cdb20612aa8bf304c1c97b3a4` |
| `public_html/assets/img/profile/unidentified.svg` | 384 | `0cf6e2ac39349d8c12280c0c4eb7935bb6ed294c741cdf24836b907c91d9adee` |

---

## Step 4 — Publish Police Exhibit Body (`refresh_exhibit_body.php`)

- Ran `--dry-run` (`2026-12-22 18:30:01` CST) then live (`2026-12-22 18:30:28` CST) with `/opt/alt/php83/usr/bin/php`:
  - `exhibit.html`: `3,425` B, `e8412a688fa64733060927fdae6e97f3eeebcf0e283d2c515d56a3946b2f7946`
  - `exhibit.css`: `6,106` B, `67d216f9f5503edac2d0888450ef21d5e34cd7516e315d219f8db390502dc577`
  - `exhibit.js`: `27,363` B, `5f0cf7d14b26bd9ed5e0b96bff81d21a1ff8129c0d28a6373fa2391ecb6a32b9`
  - Live result: **`rows_affected=1`**.
- Verified HTTP: `/police-murders` served `/assets/shell.css?v=1.5.0` and `/assets/engine/engine.js?v=1.3.0`; `/owner-admin/` served `/assets/shell.css?v=1.5.0`.

---

## Step 5 — First Full Pull on Host (Resumable)

- Confirmed `jdv-test/var/pending/police/img` is a regular dir (`drwxr-xr-x`), not a symlink. Warmed non-destructively with `cp -rn` from `/home/u276695328/jdv-police-photo-cache/.` (`WARM_EXIT=0`; preserved cache untouched at `3,245` files / `322,703,972` B).
- Ran `scripts/cron_refresh_police.php` with `/opt/alt/php83/usr/bin/php` via one-shot temp cron (deleted right after start; `PID 131402` survived under `timeout -s 9 1800` and exited `0` at `2026-12-23 00:36:26 UTC`, ~5 min):
  ```text
  [2026-12-23 00:36:26 UTC] OK refresh slug=police-murders pull=pull-0458c24595ae3554 records=15550 weeks=712 undated=0 photos=3245 fetched=0 failed=3892 diff=+15485/-0/~0 approved=58 pending=pulls/pull-0458c24595ae3554
  ```
- **Manifest facts (`manifest.json`):** `schema: jdv-pull-manifest/1`, `pull_id: pull-0458c24595ae3554`, `pulled_at: 2026-12-23T00:36:25Z`, `source.route: xlsx`, `source.max_incident_date: 2026-08-18`, `source.sha256: 0458c24595ae355488b1763b073a1fa34ae727b2660b845875283f8a1d037baf`, `coverage: 2013-01-01..2026-08-18`, `counts: { records: 15550, undated: 0, weeks: 712 }`, `diff: { approved_records: 58, added: 15485, removed: 0, changed: 0, short_pull: false, new_photos: 3239 }`, `photos: { count: 3245, fetched: 0, failed: 3892 }`, `total_bytes: 8,885,667`.
- **Pre-approval containment:** `8/8` pending/cache/generation/all-records URLs returned HTTP `404`; `police-rooms.json` stayed byte-identical (`9ba8d373b738...`, 3 rooms / `58` records); `api/query.php` returned `jdv-query/2`, `match_count: 58`.

---

## Step 6 — Owner Approval, Publish-Path Diagnosis & Clicks 1–4 Withhold Exercise

- **Approval:** Owner approved `pull-0458c24595ae3554` (`2026-12-23T00:48:08Z` / `AC id=24` `00:48:16Z`). Card read `approved`, `15,550` records, `712` weeks.
- **Publish-path diagnosis (`issuecomment-7974369584`):** Read-only DB inspection (`SELECT` only) confirmed `scripts/refresh_exhibit_body.php` is **not** required after an editor publish (`jdv_admin_apply_published()` updates `exhibits.description` in-transaction and `public/index.php` serves `DYNAMIC`). The earlier publish (`rev_no=4`, `00:46:48Z`) went live immediately but only dropped `" (Slice 0 fit test)"`. A subsequent **Publish** (`00:56:29Z`, `AC id=25`) logged `noop` (`target=null`) because `lib/admin/edit.php:69-93` separates `save_draft` and `publish` into two `<form>` tags, so unsaved textarea edits are discarded if **Publish** is clicked without **Save draft** first. Recorded as a Slice 8 editor redesign item alongside `#issuecomment-7973977399`.
- **Clicks 1–4 (`issuecomment-7975129589`, executed by Muse with owner authorization on signed-in browser):**
  - **Click 1 (description publish):** revision 5 published; all four routes serve `"All 15,550 dated records from Mapping Police Violence, across 712 weeks, rendered as an interactive Three.js memorial space."`
  - **Click 2 (withhold record — `Alexander James Russom`, `2025-01-15`, Mountain City, TN):** count `15,550 → 15,549`; absent from search and date query (`6 → 5`); photo returned site `404`. *(In-browser find on `police-all-records.json` did not run because that file view never loaded in the acting browser; equivalent evidence stands in date query and Plain View week counts `24 of 15550 → 23 of 15549`.)*
  - **Click 3 (resolve record):** count restored to `15,550`; record and photo served again.
  - **Click 4 (withhold photo, then resolve):** count held at `15,550`; record served without `image_cached`; clean fetch with no cache returned HTTP `404` (acting browser showed stale cached copy). Resolve restored `image_cached`, withhold list empty, clean fetch returned `HTTP/2 200 image/png`.
  - **Exercise notes:** (1) Both Withhold buttons apply immediately with no confirmation step (early probe click resolved before Click 2) — Slice 8 candidate. (2) Photo withhold verification must use a clean uncached fetch or served JSON, never the acting browser's cache.

---

## Step 7 — Post-Approval Parity, Sweep, Overlay/Photo Log, Footprint & Cron AFTER

### A. Parity, Cache-Busting, Pending Containment & Routes Sweep
- **Parity vs manifest (`15,550` / `712`):**
  - `/data/police-rooms.json`: `200`, `385,251` B, `rooms: 712`, `records: 15550`, coverage `2012-12-31..2026-08-23`, `updated_at: 2026-12-23T01:34:47Z`.
  - `/api/query.php?exhibit=police-murders&meta=1`: `200`, `14,357` B, `jdv-query/2`, `712` weeks, `165` months, `excluded_weeks: []`, `store_version: 54aeae47d180`, `source_max_date: 2026-08-18`, `age_min: 1`, `age_max: 107`, `age_missing: 780`; facet sums: race `15,550` (`9` buckets), gender `15,550` (`9` buckets), state `15,550` (`51` buckets).
  - `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `jdv-query/2`, `match_count: 15550`, `period_count: 15550`, batch `1/778` (size `20`).
  - `/data/police-all-records.json`: `200`, `application/json`, `8,269,139` B, `15,550` records, `Alexander James Russom` present (keys omit `image_url`/`image_cached` by design).
  - `/data/police-all-records.csv`: `200`, `text/plain`, `2,987,043` B, `15,550` data rows, `Alexander James Russom` present.
  - `/api/query.php?exhibit=police-murders&from=2025-01-15&to=2025-01-15`: `6` matches; Russom carries `image_cached: "/data/img/police/3c5468b21ca3edc8e9de440f0625acff8401fba6.png"`, clean `curl -I` → `HTTP/2 200 content-type: image/png`.
- **Cache-bust HTTP SHA-256:** **`ASSETS_OK=18/18`** (all 18 `?v=` CSS/JS/SVG URLs return `200` and exact SHA-256 match to `60454091`).
- **Pending store not web-reachable:** **`PENDING_404_OK=7/7`** (`/var/pending/police/pulls/pull-0458c24595ae3554/{manifest,index}.json`, `/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`, `/jdv-test/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`, `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`).
- **Routes sweep:** **`ROUTES_200_OK=22/22`** (`/`, `/sources`, all 6 exhibits, all 6 `?view=plain`, all 6 `/embed`, `/api/query.php?exhibit=police-murders`, `/owner-admin/`).
- **Signed-out admin sweep:** **`ADMIN_404_OK=7/7`** via direct `curl` (`/owner-admin/?v=cards|pending|edit|edit&slug=police-murders|log`, `/owner-admin/police`, `/does-not-exist`). `php tests/admin_signed_out_sweep.php --url=https://test.justicedataviz.com`: **`107` passes, `1` failure** (`FAIL [A2]: HEAD /owner-admin/ expected 404, got 200` — untouched Slice 6 host behavior).

### B. Browser Overlay, Dialog, Fullscreen & Bare-Page Photo Request Log
- **Console errors / warnings:** `0` / `0` across `/police-murders`, `/police-murders?view=plain`, and `/police-murders/embed`.
- **Loaded `?v=` assets:** `shell.css?v=1.5.0`, `engine.css?v=1.5.0`, `tokens.css?v=1.5.0`, `overlay.css?v=1.5.0`, `engine.js?v=1.3.0`, `lens.js?v=1.2.0`, `room.js?v=1.4.0`, `wall.js?v=1.5.0`, `camera.js?v=1.4.0`, `capabilities.js?v=1.3.0`, `controls.js?v=1.4.0`, `overlay.js?v=1.4.0`, `plaque.js?v=1.5.0`, `textures.js?v=1.5.0`, `icons.js?v=1.4.0`, plus unversioned `three.module.min.js`.
- **Bare-page photo request log:**
  - Before `"Show 15550 records"` (empty room): `0` `/data/img/police/`, `0` `/assets/img/profile/`, `0` external image URLs.
  - After `"Show 15550 records"` (Batch 1/778, 20 frames): `3` `/data/img/police/*.jpg` (`c844c8ea...`, `9212dc88...`, `5508f38f...`, all `200`), `2` `/assets/img/profile/*.svg` (`female.svg`, `male.svg`, all `200`), **`0` external photo URLs**.
- **Overlay exercise:** Filters (`TX` → `1,530`, Batch `1/77`; `Reset` → `15,550`, Batch `1/778`); Sort (`date_desc` → `name_asc` `"A'Donte Washington"` → `date_desc`); Batch nav (`2/778` → `1/778`); Guide (`Help`) dialog; Download dialog (batch JSON/CSV + all-approved JSON/CSV + citation); Embed code & `Copy page link`; Screenshot (`677.8 kB` PNG download); Movement cluster + Zoom slider + `Reset view`; Focus Plaque (via button & canvas click; explicitly states no date of birth).
- **Single-dialog rule:** Download open (`1`) → clicked `Info card` → Download closed, `"About this exhibit"` opened (`1`) → `Escape` closed (`0`).
- **Fullscreen (`Expand view`):** clicked with `0` errors; native fullscreen did not enter (`aria-pressed=null`, `stageClass="exhibit-root"`) — blocked/ignored by the embedded webview.
- **Plain View & Embed:** HTTP `200`, `0` console errors, `15,550` matches; Embed footer shows name, source credit, `Updated: 2026-12-23 01:34 UTC`, and `View full exhibit ↗`.
- **Browser-observed notes (for `#84` / `#86`):**
  - `HEAD /data/police-all-records.json` (bare load) and `HEAD` for both all-records files (`/embed`) showed `net::ERR_ABORTED`, so Download dialog displayed `size unavailable` for all-records files (direct `GET` returns `200`).
  - At `954×800`, the Download dialog header overlapped the top-right `Help` button (`Info card` pill stayed clickable).

### C. Post-Publish Footprint Read & Standing Cron Comparison

| Path | Apparent bytes (`du -sb`) | Apparent MiB | Allocated (`du -sk`) | Files / Details |
| --- | ---: | ---: | ---: | --- |
| `jdv-test/var/pending/police/pulls` | `9,003,819` | `8.59` | `13,076` KB | `pull-0458c24595ae3554` |
| `jdv-test/var/pending/police/img` | `322,695,780` | `307.75` | `334,716` KB | `3,245` files |
| `public_html/data/police-gens` | `40,577,900` | `38.70` | `48,244` KB | 2 kept gens (`gen-20261223013214-419952a3`, `current -> gen-20261223013447-e77caca7`) |
| `public_html/data/img/police` | `322,699,876` | `307.75` | `335,084` KB | `3,245` files |
| **Active two-copy store total** | **`694,977,375`** | **`662.78`** | — | **vs 7E `632.97` MiB (1 gen) / `641.33` MiB (2-gen proj.); under `2 GB`** |
| `/home/u276695328/jdv-police-photo-cache` (preserved) | `322,703,972` | `307.75` | `334,628` KB | `3,245` files (3rd copy, untouched) |
| **Combined total (all 3 photo copies + store)** | **`1,017,681,347`** | **`970.54`** | — | **includes preserved 7E cache** |

- **Symlinks verified:** `police-rooms.json`, `police-latest-week.json`, `police-all-records.json`, and `police-all-records.csv` all point to `police-gens/current/<name>`.
- **`df -B1 /home/u276695328` (`/dev/sda4`, shared FS):** `7,430,984,359,936` B available (`68%`).
- **hPanel Cloud Startup Resources Usage:** BEFORE `18.9 GB / 200 GB` (`9%`, `181.1 GB` free, `97,896` inodes) → AFTER `19.6 GB / 200 GB` (`10%`, `180.4 GB` free, `106,720` inodes) — delta `+0.7 GB`, `+8,824` inodes.
- **Standing Cron Jobs BEFORE vs AFTER:** **EXACT MATCH (3 standing jobs, 0 temp jobs)**:
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (Last run: `2026-12-21 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (Last run: `2026-12-22 06:00:02`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (Last run: `2026-12-21 08:30:01`)

---

## 5. Criteria / pass test

- **Act 1 Verdict: PASS.**
  - Merged tip verified (`60a7f29d`), cache-bust commit surgical (`60454091`), `30/30` host SHA-256 match, `18/18` HTTP asset SHA-256 match.
  - Approved count equals manifest (`15,550` records, `712` weeks) across `police-rooms.json`, `meta=1`, query endpoint, `police-all-records.json`, and `police-all-records.csv`.
  - Pending store not web-reachable (`7/7` HTTP `404`).
  - Cron list identical BEFORE vs AFTER (`3` standing jobs, `0` temp jobs).
  - Live domain, config values, `.htaccess`, and preserved 7E photo cache untouched.
- **Not closed:** Issue `#83` remains **OPEN** for Act 2 (redeploy after WCAG audit `#84` and walk `#86` fixes).

## 6. Ramifications

- **Two-copy photo footprint:** Today's active store (`662.78` MiB, 2 generations including `#79` all-records files) sits comfortably inside `2 GB` and `180.4 GB` free disk. Keeping `/home/u276695328/jdv-police-photo-cache` adds a 3rd photo copy (`307.75` MiB) bringing combined disk to `970.54` MiB; if all `7,137` URLs ever resolved, the two active copies alone would approach `~1.45 GB`. Watch item stands for Slice 8+.
- **Slice 8 admin UX findings collected on host:** (1) `save_draft` and `publish` are separate `<form>` elements so unsaved text is dropped if Publish is clicked first (`issuecomment-7974369584`); (2) Pending section design (`issuecomment-7973977399`); (3) both Withhold buttons apply immediately with no confirmation (`issuecomment-7975129589`).
- **Act 2 / `#84` / `#86` inputs:** (1) `Download data` dialog header overlaps the top-right `Help` button at `954×800`; (2) `HEAD /data/police-all-records.{json,csv}` showed `net::ERR_ABORTED` in browser network log (`size unavailable` in Download dialog); (3) legacy pin guard `tests/police_rooms_check.php:263` (`f8a5c157`) awaits Muse's ruling at merge; (4) `HEAD /owner-admin/` returns `200` (expected `404` in `admin_signed_out_sweep.php`, pre-existing Slice 6 behavior).

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin `60a7f29d`; branch `slice-7/host-deploy` & commit `60454091`; 21/21 BEFORE Slice 6 hashes; 30/30 deployed SHA-256 hashes; zero upload-target symlinks; `refresh_exhibit_body.php` dry-run & live (`rows_affected=1`); non-destructive cache warm & full pull `pull-0458c24595ae3554` (`15,550`/`712`, `fetched=0`, `EXIT=0`); pre-approval `8/8` HTTP `404` & unchanged store; read-only DB publish-path diagnosis; owner approval & Clicks 1–4 withhold exercise (`issuecomment-7975129589`); post-approval parity across rooms, `meta=1`, query, `police-all-records.json`, `police-all-records.csv`, and Russom clean photo fetch; `18/18` HTTP cache-bust asset SHA-256 match; `7/7` post-approval pending `404`; `22/22` routes HTTP `200` & `7/7` direct signed-out admin `404`; `admin_signed_out_sweep.php` (`107` pass, `1` fail `HEAD /owner-admin/`); bare-page photo log (`0` external URLs); full overlay/dialog/single-dialog/fullscreen browser exercise; Plain View & Embed browser check; host footprint (`du -sb`/`du -sk`, symlinks, `df -B1`, hPanel quota); verbatim BEFORE/AFTER cron comparison.
- **Not checked / not run:** in-browser find inside `police-all-records.json` during Click 2 (file view never loaded in Muse's browser; held by date query and Plain View week counts; verified restored post-Click 4 via direct `curl`); native Fullscreen entry inside embedded webview (clicked cleanly with 0 errors, blocked/ignored by webview); `window.JDV_ENGINE.getState()` / `performance.getEntriesByType('resource')` (disabled in isolated browser subagent sandbox; verified via network log, DOM, and screenshots); WCAG audit (`#84`); desktop/phone walk (`#86`); anything on live `justicedataviz.com`.
- **Assumptions / unverified:**
  - `police-all-records.json` omits `image_url`/`image_cached` by design (`#79`).
  - No host credential, password, token, or config value from `jdv-test-config.php` was read, printed, stored, or committed anywhere in this run.
  - Because `df -B1 /home/u276695328` measures shared `/dev/sda4`, plan-level disk fit relies on hPanel's Cloud Startup Resources Usage widget (`200 GB` quota).
