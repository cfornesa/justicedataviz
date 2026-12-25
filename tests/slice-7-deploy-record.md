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


---

# Act 2 — Redeploy of Fixed Tree (`#85` WCAG + `#93` Count Display Fix)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-25` (local `2026-12-25` CST)
- **Repo / Branch:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), branch `slice-7/host-deploy-act2`
- **Act 1 deployed base:** `c00bbe36`
- **Verified `origin/main` pin:** `fa4661355bc2413ab71da6b96dbd3b73b65dcbd0` (verified via `git ls-remote origin main` and `git fetch origin`)
- **Cache-bust commit on branch:** `4c564a61a30d8e7f49b301a41c8973bf3c18247d` (`Bump cache-busting query versions for Slice 7N Act 2 deploy (#83)`, 7 files, `+17/−17`)
- **Target host:** `https://test.justicedataviz.com` (`u276695328`, Cloud Startup Hosting) ONLY. Code-only redeploy: no pull rebuild, no approval step, no description edit, no admin save/publish/withhold. Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, `public_html/data/`, `var/pending/police/`, and `/home/u276695328/jdv-police-photo-cache` were untouched.
- **Host PHP binary:** `/opt/alt/php83/usr/bin/php` (never `/usr/bin/php`).
- **Act 2 Verdict:** **PASS** (Issue `#83` remains **OPEN** for Muse verification, record branch merge, and the post-redeploy `#84`/`#93` re-check pass).
- **Act 2 issue comments:** Step 0 `issuecomment-8061184080`; Proof and Closing Record comments posted with this commit.

---

## Act 2 — Step 0: Derived Deploy File Set & `?v=1.6.0` Cache-Bust Bumps

Diff `c00bbe36..fa466135` contains 8 commits and 16 files: **12 deployable code/asset files** (from `#85` WCAG fixes merged at `221a13f1` and `#93` count display fix merged at `000f60e0`) plus **4 test/record files excluded** (`tests/admin_edit_test.php`, `tests/police_rooms_check.php`, `tests/slice-7-wcag-audit.md`, `tests/walk-record-slice-7.md`). Two additional files (`lib/admin/view.php`, `public/assets/engine/controls.js`) entered the Step 0 set strictly under the Act 1 cache-bust rule to bump `?v=` references to changed `shell.css` and `overlay.js`.

### Cache-bust version bumps (`4c564a61a30d8e7f49b301a41c8973bf3c18247d`, 7 files, `+17/−17`)
1. `exhibits/police-murders/exhibit.js` line 663: `/assets/engine/engine.js?v=1.3.0` → `?v=1.6.0`
2. `lib/admin/view.php` lines 19, 74: `/assets/shell.css?v=1.5.0` → `?v=1.6.0`
3. `public/index.php` lines 214, 240, 301, 444, 743, 886: `/assets/shell.css?v=1.5.0` → `?v=1.6.0`
4. `public/assets/engine/controls.js` line 1: `../design/overlay.js?v=1.4.0` → `?v=1.6.0`
5. `public/assets/engine/engine.js` lines 1, 3, 5, 6, 46: `./room.js?v=1.4.0`, `./plaque.js?v=1.5.0`, `./controls.js?v=1.4.0`, `../design/overlay.js?v=1.4.0`, and `ENGINE_VERSION = '1.5.0'` (versions `engine.css`, `tokens.css`, `overlay.css`) → all `1.6.0`
6. `public/assets/engine/plaque.js` line 1: `../design/overlay.js?v=1.4.0` → `?v=1.6.0`
7. `public/assets/engine/room.js` line 1: `./camera.js?v=1.4.0` → `?v=1.6.0`

### Step 0 file set (14 files) & host SHA-256 verification (`14/14` exact match, `MISMATCH=0`)

| Source path | Host destination | Bytes | Committed & Host SHA-256 (`4c564a61`) | Reason |
| --- | --- | ---: | --- | --- |
| `exhibits/police-murders/exhibit.css` | `jdv-test/exhibits/police-murders/exhibit.css` | `7,014` | `9f46a366833f052613087c47ac01670a5c0d865ca50f79f9a7c7549f87b351a6` | `#85` WCAG |
| `exhibits/police-murders/exhibit.html` | `jdv-test/exhibits/police-murders/exhibit.html` | `3,461` | `7d7cc563a8706d50b08e9368ac94771d2cbae350709dc409b87022192a0d70d6` | `#85` WCAG |
| `exhibits/police-murders/exhibit.js` | `jdv-test/exhibits/police-murders/exhibit.js` | `28,604` | `8888c0e9eab2c9f4a4de23e0e3abd642f102ec1c7f764b16cb9b2fe2252292fc` | `#85` + `#93` + `?v=1.6.0` |
| `lib/admin/view.php` | `jdv-test/lib/admin/view.php` | `3,834` | `572fe56faa74b347f6e6f023f84ce4fcf63649f938f4b52d5aa62294b3b13570` | `?v=1.6.0` for `shell.css` |
| `public/index.php` | `public_html/index.php` | `39,149` | `158d56ab7e0ff79cf46b01d2ea3c46673cf7a7deb5509f9eefac3f9806220259` | `#85` + `?v=1.6.0` for `shell.css` |
| `public/assets/shell.css` | `public_html/assets/shell.css` | `13,107` | `1b2f2b19b5d131d753b0e0e0da4f55a9ee43b007a703df78706f1b1b67398901` | `#85` WCAG |
| `public/assets/design/overlay.css` | `public_html/assets/design/overlay.css` | `16,949` | `aadcae1394da3e8b05d9c8242563a211ce00c51371ea71c0e45947005be36899` | `#85` WCAG |
| `public/assets/design/overlay.js` | `public_html/assets/design/overlay.js` | `18,983` | `f40cfdfe42bd0a4bc4f1f6fb1b5cdcc482b32b2ab54ab9604991bce0e791bb78` | `#85` WCAG |
| `public/assets/engine/camera.js` | `public_html/assets/engine/camera.js` | `14,444` | `279674329d8ebca9aadcd5c60479cfa245f6a4922081cb4fa089af5280fcf18f` | `#85` WCAG |
| `public/assets/engine/controls.js` | `public_html/assets/engine/controls.js` | `25,368` | `d28a4135fb92c758d4e1484a4445b5cc230479f52272a9613ca89c0eee33f458` | `?v=1.6.0` for `overlay.js` |
| `public/assets/engine/engine.css` | `public_html/assets/engine/engine.css` | `6,244` | `c18238f26ff47ac4f09de4edb64c0cb42011f79ae20aa6623c88e0170223c07a` | `#85` WCAG |
| `public/assets/engine/engine.js` | `public_html/assets/engine/engine.js` | `25,143` | `b98c3c5b07ec8cef874777369126bae89206eab32abab9292d27551ee0679948` | `#93` + `?v=1.6.0` |
| `public/assets/engine/plaque.js` | `public_html/assets/engine/plaque.js` | `7,074` | `2fd1c62fe1b08dd89b4f0f2c18d6aee6635cea68957ff415937f658649e8b7b7` | `#85` + `?v=1.6.0` |
| `public/assets/engine/room.js` | `public_html/assets/engine/room.js` | `14,259` | `ecb8c7c36947339af36a1bbb254eee81acba915265cde88d90a563e279f030fa` | `#85` + `?v=1.6.0` |

### Local checks after cache-bust commit
- `php -l public/index.php lib/admin/view.php`: **PASS**
- `php tests/admin_auth_test.php`: **PASS** (`A1–A8`)
- `php tests/slice-7-nobreak-sweep.php`: **PASS** (`27/27`)
- `php tests/police_rooms_check.php`: checks `1–10` PASS; stopped at expected literal assertion line `123` (`await import('/assets/engine/engine.js?v=1.3.0')`) caused solely by the authorized `?v=1.6.0` bump (and line `263` pin `acfeefed` unchanged on branch; `tests/police_rooms_check.php` and `tests/admin_edit_test.php` left untouched per surgical scope).

---

## Act 2 — Upload, Deploy & Police Body Refresh

- **Tarball:** `s7n-act2.tgz` (`55,894` B, SHA-256 `3d70b676a429dd21b6c1a6635a2fe9ee2544bd80d3584c558b38db9c703fd922`), `files=14`, `symlinks=0`, `forbidden=0`.
- **Extract & copy (temp crons A2-1 `02:40:37`, A2-2 `02:41:44`, deleted immediately):** `LINKS=0`, `14` files, `cp -rP`, cleaned `.s7n2` and `s7n-act2.tgz` → `DEPLOY_OK`.
- **Host SHA-256 (temp crons A3-1 `02:42:14`, A3-2 `02:42:54`, A3-3 `02:43:27`, deleted immediately):** **`14/14` exact match, `MISMATCH=0`**.
- **Body refresh (temp crons A4-1 `--dry-run` `02:44:02`, A4-2 live `02:44:34`, `/opt/alt/php83/usr/bin/php`, deleted immediately):** `exhibit.html` (`3,461` B), `exhibit.css` (`7,014` B), `exhibit.js` (`28,604` B) exact SHA-256 match, **`rows_affected=1`** (owner's published description preserved).

---

## Act 2 — Post-Deploy Proof (Section 4)

### A. Served HTTP asset hashes (`10/10` exact match) & HTML checks
- `ASSETS_OK=10/10`: `/assets/shell.css?v=1.6.0`, `/assets/design/overlay.css?v=1.6.0`, `/assets/design/overlay.js?v=1.6.0`, `/assets/design/tokens.css?v=1.6.0` (unchanged `e2a65872...`), `/assets/engine/camera.js?v=1.6.0`, `/assets/engine/controls.js?v=1.6.0`, `/assets/engine/engine.css?v=1.6.0`, `/assets/engine/engine.js?v=1.6.0`, `/assets/engine/plaque.js?v=1.6.0`, `/assets/engine/room.js?v=1.6.0` — all HTTP `200`, byte-for-byte SHA-256 match to `4c564a61`.
- `/police-murders` (`200`, `41,053` B): `/assets/shell.css?v=1.6.0` `True`, `/assets/engine/engine.js?v=1.6.0` `True`, owner description `"All 15,550 dated records from Mapping Police Violence, across 712 weeks, rendered as an interactive Three.js memorial space."` preserved (`True`), `previewCounts` `True`, `exhibit.{css,html,js}` exact match `True`.
- `/owner-admin/` (`200`): `/assets/shell.css?v=1.6.0` `True`.

### B. Five-surface parity (`5/5` exact match to BEFORE)
- `/data/police-rooms.json`: `200`, `385,251` B, `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`, `712` rooms / `15,550` records, `2012-12-31..2026-08-23`.
- `/api/query.php?exhibit=police-murders&meta=1`: `200`, `14,357` B, `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320`, `jdv-query/2`, `store_version: 54aeae47d180`, `712` weeks / `165` months, `excluded_weeks: []`.
- `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `86ea0d0972c8d21af356d488c8c1813a384eb09e0a8781dba56b6d425a7dc6c0`, `jdv-query/2`, `match_count: 15550`, `period_count: 15550`, batch `1/778`.
- `/data/police-all-records.json`: `200`, `8,269,139` B, `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427`, `15,550` records.
- `/data/police-all-records.csv`: `200`, `2,987,043` B, `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72`, `15,550` data rows (`csv.reader`).

### C. Routes sweep, signed-out admin direct, and pending containment
- **Public & signed-out routes:** **`ROUTES_200_OK=22/22`** (`/`, `/sources`, all 6 exhibits, all 6 `?view=plain`, all 6 `/embed`, `/api/query.php?exhibit=police-murders`, `/owner-admin/`).
- **Direct signed-out admin:** **`ADMIN_404_OK=7/7`** (`/owner-admin/?v=cards|pending|edit|edit&slug=police-murders|log`, `/owner-admin/police`, `/does-not-exist`).
- **Pending-store & photo-cache containment:** **`PENDING_404_OK=7/7`** (`/var/pending/police/pulls/pull-0458c24595ae3554/{manifest,index}.json`, `/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`, `/jdv-test/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`, `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`).

### D. Browser exercise (short form, `1280×800`, fresh tab, no admin actions)
- **Console errors:** `0`. Loaded changed assets all `?v=1.6.0` (HTTP `200`).
- **Filters first on arrival:** `Filter and sort` open (`aria-expanded="true"`), `"Show 15550 records"` visible, room empty, `0` `/data/img/police/` photo requests before Show. Header read `"15550 matches of 15550 approved records"`; Count Wall read `"This period: 15550 · All approved: 15550 · Source all time: 15550 (count of dated rows in the source file pulled in this run, 2026-08-18)"`.
- **One filter (`State` → `TX`) & `#93` count preview:** Before clicking Show (`0` photo requests), header updated to `"1530 matches of 15550 approved records"`, Show button to `"Show 1530 records"`, and Count Wall to `"This period: 1530 · 1530 matches of 15550 approved records"`. After Show: `Batch 1 of 77`, 20 frames rendered, `9` local image requests (`8` `/data/img/police/*.jpg`, `1` `/assets/img/profile/male.svg`), `0` external image URLs.
- **One sort (`name_asc`):** URL `?state%5B%5D=TX&sort=name_asc`, first record/frame `Aaliyah Anders`.
- **One batch move + reset:** `Next 20 records` → `Batch 2 of 77` → `Previous 20 records` → `Batch 1 of 77` → `Reset` → `15550 matches of 15550 approved records` / `Batch 1 of 778`.
- **Single-dialog rule:** `Download data` opens `1` dialog; `#85` full-viewport modal backdrop (`div.jdv-dialog`) intercepts clicks on occluded toolbar buttons (closing the open dialog on backdrop click, `0` dialogs); `Info card` opens `1` dialog; `Escape` closes either dialog to `0`.
- **Notes recorded:** selected-frame pill (`"Selected frame: Aaron Carillo"`) persisted across `Next`/`Previous`/`Reset` and overlapped the bottom edge of the open `Download data` dialog; two `HEAD` probes on `/data/police-all-records.{json,csv}` showed initial `net::ERR_ABORTED` before subsequent `200`; stale notice `"Source data is stale. Last good: 2026-12-23T00:36:25Z"` shown as expected.

### E. Footprint AFTER (temp crons A5-1/2/3, deleted immediately) & Cron list BEFORE vs AFTER

| Path | Apparent bytes (`du -sb`) | Delta vs Act 1 | Allocated (`du -sk`) | Details |
| --- | ---: | ---: | ---: | --- |
| `jdv-test/var/pending/police/pulls` | `9,003,819` | `0` B | `13,076` KB | `pull-0458c24595ae3554` |
| `jdv-test/var/pending/police/img` | `322,695,780` | `0` B | `334,716` KB | `3,245` files |
| `public_html/data/police-gens` | `40,577,900` | `0` B | `48,244` KB | 2 kept gens (`current -> gen-20261223013447-e77caca7`) |
| `public_html/data/img/police` | `322,699,876` | `0` B | `335,084` KB | `3,245` files |
| **Active two-copy store total** | **`694,977,375`** | **`0` B** | — | **`662.78` MiB** |
| `/home/u276695328/jdv-police-photo-cache` | `322,703,972` | `0` B | `334,628` KB | `3,245` files |
| **Combined total (all 3 photo copies + store)** | **`1,017,681,347`** | **`0` B** | — | **`970.54` MiB** |

- **Symlinks verified:** `police-rooms.json`, `police-latest-week.json`, `police-all-records.json`, `police-all-records.csv`, and all weekly files (`2012-12-31..2026-08-17`) → `police-gens/current/<name>`.
- **`df -B1 /home/u276695328` (`/dev/sda4`, shared FS):** `7,324,394,008,576` B available (`69%`).
- **hPanel Cloud Startup Resources Usage:** `19.75 GB / 200 GB` (`180.25 GB` free, `10%`), `108,175 / 2,000,000` inodes (`5%`) — account-wide delta `+0.15 GB` / `+1,455` inodes since Act 1 (`19.6 GB` / `106,720`), reflecting other files/daily Gaza cron on the 28-website account (Police store and cache are `0` B changed).
- **Standing cron list BEFORE vs AFTER (reloaded verbatim; exact match, `3` standing jobs, `0` temp jobs):**
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-24 06:00:01`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Last run: 2026-12-21 08:30:01`)

---

## Act 2 — Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin `fa4661355bc2413ab71da6b96dbd3b73b65dcbd0`; diff `c00bbe36..fa466135` (`12` deployable + `2` cache-bust files); branch `slice-7/host-deploy-act2` & cache-bust commit `4c564a61` (`7` files, `+17/−17`); `php -l`, `admin_auth_test.php`, `slice-7-nobreak-sweep.php`; `s7n-act2.tgz` (`14` files, `0` symlinks, `0` forbidden); `14/14` host SHA-256; `refresh_exhibit_body.php` dry-run & live (`rows_affected=1`); `10/10` served HTTP `?v=1.6.0` SHA-256; HTML checks incl. preserved owner description; `5/5` parity vs BEFORE; `22/22` public routes HTTP `200`; `7/7` direct signed-out admin HTTP `404`; `7/7` pending/cache containment HTTP `404`; short-form desktop browser exercise (filters first, `#93` count preview, `TX`, `name_asc`, `Next`/`Previous`/`Reset`, single-dialog + `Escape`); footprint (`0` B delta across all Police paths); reloaded BEFORE/AFTER cron equality.
- **Not checked / not run:** `17` failed WCAG row re-check (`#84` audit lane); phone-width `#93` count re-read (`#86` re-check pass); any admin action (explicitly out of scope for Act 2); `tests/admin_signed_out_sweep.php` (Act 1 noted pre-existing `HEAD /owner-admin/` `200`); `tests/admin_edit_test.php` (unchanged); live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - `tests/police_rooms_check.php` lines `123` (`?v=1.3.0`) and `263` (`acfeefed`) were intentionally left untouched per surgical scope, matching Act 1; Muse/Codex rule their pin moves at merge.
  - Because the browser subagent HUD reports console errors (not a separate warning count), console warnings were not independently enumerated.
  - No host credential, password, token, or config value from `jdv-test-config.php` was read, printed, stored, or committed anywhere in Act 2.


---

# Act 3 — Redeploy of `#94` (Contrast Remainder) and `#95` (Toast Dismissal)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-25` (local `2026-12-25` CST)
- **Repo / Branch:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), branch `slice-7/host-deploy-act3`
- **Act 2 deployed base:** `4c564a61a30d8e7f49b301a41c8973bf3c18247d` (`?v=1.6.0`)
- **Verified `origin/main` pin:** `a0ffe882d75147dd1cd56c7d4d09cf1d1208f552` (verified via `git ls-remote origin refs/heads/main`)
- **Cache-bust commit on branch:** `d85a3974bfcf813ca1fe0d81e623cad6cff02ca2` (`Bump cache-busting query versions for Slice 7N Act 3 deploy (#94, #95)`, 4 files, `+7/−7`)
- **Target host:** `https://test.justicedataviz.com` (`u276695328`, Cloud Startup Hosting) ONLY. Code-only redeploy: no pull rebuild, no approval step, no description edit, no admin save/publish/withhold. Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, `public_html/data/`, `var/pending/police/`, and `/home/u276695328/jdv-police-photo-cache` were untouched.
- **Host PHP binary:** `/opt/alt/php83/usr/bin/php` (never `/usr/bin/php`).
- **Act 3 Verdict:** **PASS** (Issues `#94` and `#95` remain **Closed** as merged; do not merge `slice-7/host-deploy-act3` here — separate Codex starter).
- **Act 3 issue comments:**
  - `#94`: Step 0 `issuecomment-8072973068`; Proof `issuecomment-8073267336`; Closing record posted with this commit.
  - `#95`: Step 0 `issuecomment-8072973529`; Proof `issuecomment-8073267676`; Closing record posted with this commit.

---

## Act 3 — Step 0: Derived Deploy File Set & `?v=1.7.0` Cache-Bust Bumps

Diff `4c564a61..a0ffe882` contains **4 deployable code/asset files** (from `#94` merged at `2cd865b2` and `#95` merged at `a0ffe882`) plus **4 excluded non-deployable files** (`tests/admin_edit_test.php`, `tests/police_rooms_check.php`, `tests/slice-7-deploy-record.md`, `tests/slice-7-wcag-recheck.md`). Four additional files (`controls.js`, `plaque.js`, `engine.js`, `exhibit.js`) entered the Step 0 set strictly under the standing cache-bust rule to bump `?v=` references to changed `overlay.js`, `overlay.css`, `engine.css`, and `engine.js`.

### Cache-bust version bumps (`d85a3974bfcf813ca1fe0d81e623cad6cff02ca2`, 4 files, `+7/−7`)
1. `public/assets/engine/controls.js` line 1: `../design/overlay.js?v=1.6.0` → `?v=1.7.0`
2. `public/assets/engine/plaque.js` line 1: `../design/overlay.js?v=1.6.0` → `?v=1.7.0`
3. `public/assets/engine/engine.js` lines 3, 5, 6, 50: `./plaque.js?v=1.7.0`, `./controls.js?v=1.7.0`, `../design/overlay.js?v=1.7.0`, and `ENGINE_VERSION = '1.7.0'` (versions `engine.css`, `tokens.css`, `overlay.css`)
4. `exhibits/police-murders/exhibit.js` line 663: `/assets/engine/engine.js?v=1.6.0` → `?v=1.7.0`

(`shell.css`, `public/index.php`, `lib/admin/view.php`, `room.js`, `camera.js`, and `exhibit.html` are unchanged and untouched.)

### Step 0 file set (8 files) & host SHA-256 verification (`8/8` exact match, `MISMATCH=0`)

| Source path | Host destination | Bytes | Committed & Host SHA-256 (`d85a3974`) | Reason |
| --- | --- | ---: | --- | --- |
| `exhibits/police-murders/exhibit.css` | `jdv-test/exhibits/police-murders/exhibit.css` | `7,078` | `e02a97ddfd717726a4c01d7c073c144fc27636e236a7162d7b7a2ec0c6387565` | `#94` contrast |
| `exhibits/police-murders/exhibit.js` | `jdv-test/exhibits/police-murders/exhibit.js` | `28,604` | `1e9822016be8c86becfd19b3e5990a622a73eafb770c7a49bdff0b8ddc3c346f` | `?v=1.7.0` for `engine.js` |
| `public/assets/design/overlay.css` | `public_html/assets/design/overlay.css` | `16,992` | `428e41dd126ee82b106435cf572df4bc9818819373616debfdd0a19a1d48aea4` | `#94` contrast + `#95` toast |
| `public/assets/design/overlay.js` | `public_html/assets/design/overlay.js` | `19,300` | `a935cebec6f7343c6b70d233e6c63ba1430ea7c559f8467cb5a075ed77cf1650` | `#95` toast dismissal |
| `public/assets/engine/controls.js` | `public_html/assets/engine/controls.js` | `25,368` | `e5429cadc8228cd7b55d84d7f05065a81e3968821434652aa14a793c64ea1281` | `?v=1.7.0` for `overlay.js` |
| `public/assets/engine/engine.css` | `public_html/assets/engine/engine.css` | `6,332` | `bbc9f2141b1c4f8a7f424209dff689caadd8445258994121013d5a11e89a107b` | `#94` contrast + `#95` toast |
| `public/assets/engine/engine.js` | `public_html/assets/engine/engine.js` | `25,143` | `c9fb84bcce2e9a35895a5a98a1b187503bffe5430f91b2aa583af0804577d388` | `?v=1.7.0` bump |
| `public/assets/engine/plaque.js` | `public_html/assets/engine/plaque.js` | `7,074` | `b554cc7df77f9f8d8b50ef05875c92cf3bc2330517a6694a6d95e346153b04b2` | `?v=1.7.0` for `overlay.js` |

### Local checks after cache-bust commit
- `php tests/slice-7-nobreak-sweep.php`: **PASS** (`27/27`, exit `0`)
- `php tests/admin_auth_test.php`: **PASS** (`A1–A8`, exit `0`)
- `php tests/admin_edit_test.php`: **E9 PASS**, **E7 validation PASS** (exit `0`; E1–E6, E7 form, E8 require disposable DB)
- `php tests/police_rooms_check.php`: PASS `1–10`; stopped at expected literal assertion line `123` (`?v=1.6.0` vs `?v=1.7.0`). Test files left untouched per surgical scope (guard rebaselines belong to the Codex merge starter).

---

## Act 3 — Upload, Deploy & Police Body Refresh

- **Tarball:** `s7n-act3.tgz` (`33,385` B, SHA-256 `4f48dace4c07ab173ffe928c9f6de806b1e1ca58930e9166c80b68f55bf69d5f`), `files=8`, `symlinks=0`, zero AppleDouble/forbidden files.
- **Note on Hostinger Cron API limit:** hPanel enforces a 255-char cron command limit (`HTTP 422`), so extract/copy, hash, and footprint steps each ran as two sub-255-char one-shot temporary crons, deleted immediately after viewing output.
- **Extract & copy (`12:07:19` / `12:08:40`):** `LINKS=0 FILES=8`, `DEPLOY_OK`.
- **Host SHA-256 (`12:11:28` / `12:12:07`):** **`8/8` exact match, `MISMATCH=0`**; `data/police-rooms.json` unchanged (`54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`).
- **Body refresh (`--dry-run` `12:12:45`, live `12:13:24`, `/opt/alt/php83/usr/bin/php`, both deleted immediately):** `exhibit.html` (`3,461` B, `7d7cc563...`), `exhibit.css` (`7,078` B, `e02a97dd...`), `exhibit.js` (`28,604` B, `1e982201...`), **`rows_affected=1`** (owner's published description preserved).

---

## Act 3 — Post-Deploy Proof (Section 4)

### A. Served HTTP asset hashes (`7/7` exact match) & HTML checks
- `ASSETS_OK=7/7`: `/assets/design/overlay.css?v=1.7.0`, `/assets/design/overlay.js?v=1.7.0`, `/assets/engine/controls.js?v=1.7.0`, `/assets/engine/engine.css?v=1.7.0`, `/assets/engine/engine.js?v=1.7.0`, `/assets/engine/plaque.js?v=1.7.0`, `/assets/design/tokens.css?v=1.7.0` (`e2a65872...`) — all HTTP `200`, byte-for-byte SHA-256 match to `d85a3974`.
- `/police-murders` (`200`, `41,117` B): `/assets/engine/engine.js?v=1.7.0` `True`, `/assets/shell.css?v=1.6.0` `True`, owner description `"All 15,550 dated records from Mapping Police Violence, across 712 weeks, rendered as an interactive Three.js memorial space."` preserved (`True`), inline `exhibit.css` exact match `True`, inline `exhibit.js` exact match `True`.
- `/owner-admin/` (`200`, `746` B): `/assets/shell.css?v=1.6.0` `True`.

### B. Five-surface parity (`5/5` exact match to Act 2)
- `/data/police-rooms.json`: `200`, `385,251` B, `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`, `712` rooms / `15,550` records, `2012-12-31..2026-08-23`.
- `/api/query.php?exhibit=police-murders&meta=1`: `200`, `14,357` B, `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320`, `jdv-query/2`, `store_version: 54aeae47d180`, `712` approved weeks / `165` approved months, `excluded_weeks: []`, facets race `15,550` (`9`), gender `15,550` (`9`), state `15,550` (`51`).
- `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `86ea0d0972c8d21af356d488c8c81813a384eb09e0a8781dba56b6d425a7dc6c0`, `jdv-query/2`, `match_count: 15550`, `period_count: 15550`.
- `/data/police-all-records.json`: `200`, `8,269,139` B, `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427`, `15,550` records.
- `/data/police-all-records.csv`: `200`, `2,987,043` B, `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72`, `15,550` data rows.

### C. Routes sweep, signed-out admin direct, and pending containment
- **Public & signed-out routes:** **`ROUTES_200_OK=22/22`**.
- **Direct signed-out admin:** **`ADMIN_404_OK=7/7`**.
- **Pending-store & photo-cache containment:** **`PENDING_404_OK=7/7`**.

### D. Footprint AFTER (`12:13:55` / `12:14:24`) & Standing Cron List BEFORE vs AFTER

| Path | Apparent bytes (`du -sb`) | Delta vs Act 2 | Allocated (`du -sk`) |
| --- | ---: | ---: | ---: |
| `jdv-test/var/pending/police/pulls` | `9,003,819` | `0` B | `13,076` KB |
| `jdv-test/var/pending/police/img` | `322,695,780` | `0` B | `334,716` KB |
| `public_html/data/police-gens` | `40,577,900` | `0` B | `48,244` KB |
| `public_html/data/img/police` | `322,699,876` | `0` B | `335,084` KB |
| `/home/u276695328/jdv-police-photo-cache` | `322,703,972` | `0` B | `334,628` KB |

- **Symlinks verified:** `police-rooms.json`, `police-latest-week.json`, `police-all-records.json`, `police-all-records.csv` all point to `police-gens/current/<name>`.
- **`df -B1 /home/u276695328` (`/dev/sda4`, shared FS):** `7,387,280,031,744` B available (`68%`).
- **hPanel Cloud Startup Resources Usage:** BEFORE `19.62 GB / 200 GB` (`180.38 GB` free, `10%`), `108,249` inodes → AFTER `19.62 GB / 200 GB` (`180.38 GB` free, `10%`), `108,251` inodes (`+2` inodes; `0` B disk delta).
- **Standing cron list BEFORE vs AFTER (reloaded verbatim; exact match, `3` standing jobs, `0` temp jobs):**
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-25 06:00:01`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Last run: 2026-12-21 08:30:01`)

### E. `#94` Host Proof — WCAG 1.4.11 Non-Text Contrast (PASS, all >= `3:1`)

Headless Chrome + SwiftShader WebGL (`playwright-core` installed outside repo) on live `https://test.justicedataviz.com`, `?v=1.7.0` assets verified loaded HTTP `200`:

| Group | Theme | Border | Adjacent | Host Ratio | Line (`>= 3:1`) |
| --- | --- | --- | --- | ---: | --- |
| `.jdv-below-row .jdv-code-box` | dark overlay (both) | `#66758a` | `#090e18` | **`4.12:1`** | PASS |
| `.jdv-below-row .jdv-code-box` (inner) | dark overlay (both) | `#66758a` | `#05080d` | **`4.28:1`** | PASS |
| `.jdv-engine .jdv-count-wall` | light | `#66758a` | `#e8edf4` | **`3.99:1`** | PASS |
| `.jdv-zoom-icon` | light | `#66758a` | `#e8edf4` | **`3.99:1`** | PASS |
| `.jdv-zoom-slider` | light | `#66758a` | `#e8edf4` | **`3.99:1`** | PASS |
| `.pm-switch-mark` off-state border | light | `#66758a` | `#f6f7f9` | **`4.38:1`** | PASS |

Frozen spot checks on host: `.jdv-pill` `4.12:1`, `.pm-slider-track` `5.73:1` dark / `3.07:1` light, `.pm-switch-mark` off fill `4.28:1` dark / `4.19:1` light, Plain View `.plain-switch input` `7.70:1`, `.jdv-overlay-button` `3.99:1` light (`4.12:1` dark vs `#090e18`), `.pm-controls fieldset` `7.70:1` dark (vs `#0c0f14`) / `7.03:1` light (vs `#f6f7f9`).

### F. `#95` Host Proof — `.jdv-toast` Dismissal, Layering, Empty State & Word Wrap (PASS)

- **Live-region semantics preserved:** `role="status"`, `aria-live="polite"`, `aria-atomic="true"` on every tested viewport.
- **Disappearance within `3.5 s` bound (+ margin):**
  - `390×844`: `"Selected frame: Withheld/Unknown"` → empty (`""`, `opacity: "0"`, `paddingTop: "0px"`, `borderTopWidth: "0px"`) in **`3,560 ms`**.
  - `954×800`: `"Selected frame: Withheld/Unknown"` → empty in **`3,590 ms`**.
  - `1280×800`: `"Selected frame: Withheld/Unknown"` → empty in **`3,587 ms`**.
- **No resurrection (`9/9`):** `Next 20 records`, `Previous 20 records`, and `Reset` left `.jdv-toast` empty (`""`) at `390×844`, `954×800`, and `1280×800`.
- **Immediate dismissal & zero dialog overlap (`12/12`):** with `.jdv-toast` live (`beforeLive: true`), opening `Download data`, `Help`, `Info card`, and `Record details` cleared `.jdv-toast` immediately (`toastText: ""`, `toastOpacity: "0"`, **`overlapArea: 0`**) at all three viewports.
- **Light-theme embed empty pill (`/police-murders/embed?theme=light`, `840×630`):** before selection, `text: ""`, `opacity: "0"`, `paddingTop: "0px"`, `paddingLeft: "0px"`, `borderTopWidth: "0px"`, `width: 0`, `height: 0`.
- **320 px embed whole-word wrap (`/police-murders/embed`, `320×568`):** `overflowWrap: "normal"`, `left: 68.1`, `right: 308` (`<= 320`), `width: 239.9`, `height: 38.8`, **`brokenWords: []`**, dismissed in **`3,544 ms`**.

---

## Act 3 — Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin `a0ffe882d75147dd1cd56c7d4d09cf1d1208f552`; diff `4c564a61..a0ffe882` (`4` deployable + `4` cache-bust files); branch `slice-7/host-deploy-act3` & cache-bust commit `d85a3974` (`4` files, `+7/−7`); `slice-7-nobreak-sweep.php` (`27/27`), `admin_auth_test.php` (`A1–A8`), `admin_edit_test.php` (E9/E7 PASS), `police_rooms_check.php` (expected line `123` stop); `s7n-act3.tgz` (`8` files, `0` symlinks); `8/8` host SHA-256 + `police-rooms.json` unchanged; `refresh_exhibit_body.php` dry-run & live (`rows_affected=1`); `7/7` served HTTP `?v=1.7.0` SHA-256; HTML checks incl. preserved owner description and exact inline `exhibit.{css,js}`; `5/5` parity vs Act 2; `22/22` public routes HTTP `200`; `7/7` direct signed-out admin HTTP `404`; `7/7` pending/cache containment HTTP `404`; footprint (`0` B delta across all Police paths); reloaded BEFORE/AFTER cron equality; `#94` host proof (all 3 border groups >= `3.99:1`); `#95` host proof (timing, no resurrection, 12/12 modal dismissal & `0` overlap, light embed empty pill, 320 px whole-word wrap).
- **Not checked / not run:** spoken screen-reader output (`#87` independent validation lane); physical phone hardware; any admin action (out of scope for Act 3); live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - `tests/police_rooms_check.php` lines `123` (`?v=1.6.0`) and `266` (`102d342c`) were intentionally left untouched per surgical scope; Codex merge starter rebaselines them.
  - Initial cold headless Chrome loads logged the same single transient Hostinger `hcdn` HTTP `403` documented in `tests/slice-7-wcag-recheck.md` (plus one `404` on `/police-murders` initial context), then loaded cleanly with all `?v=1.7.0` assets HTTP `200` and zero JS errors.
  - No host credential, password, token, or config value from `jdv-test-config.php` was read, printed, stored, or committed anywhere in Act 3.


---

# Act 4 — Redeploy of `#96` (Shared Photo Withhold Guard)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-25` (local `2026-12-25` CST)
- **Fresh clone / Branch:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), branch `slice-7/host-deploy-act4`
- **Verified `origin/main` pin:** `d939cbac293a13a2b26a7b6e8214596f8b7ac957` (verified via `git ls-remote origin refs/heads/main`; branch confirmed absent remotely before creation)
- **Target host:** `https://test.justicedataviz.com` (`u276695328`, Cloud Startup Hosting) ONLY. One-file server-side deploy (`scripts/approve_police_week.php`). No cache-bust bump, no `refresh_exhibit_body.php`, no admin action, no data change, and no withhold exercise. Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, standing cron jobs, `public_html/data/`, `var/pending/police/`, and `/home/u276695328/jdv-police-photo-cache` were untouched.
- **Act 4 Verdict:** **PASS** (Issue `#96` remains **Closed** as merged; do not merge `slice-7/host-deploy-act4` here — separate Codex starter).
- **Issue `#96` comments:** Step 0 `issuecomment-8075481631`; Proof and Closing comments posted with this commit.

---

## Act 4 — One-File Deploy & SHA-256 Proof

| Source path | Standing host path | Pinned tree bytes & SHA-256 (`d939cbac`) | Host BEFORE (`14:16:53`) | Host AFTER (`14:20:04`) | Byte delta |
| --- | --- | --- | --- | --- | ---: |
| `scripts/approve_police_week.php` | `/home/u276695328/jdv-test/scripts/approve_police_week.php` | `42,121` B · `13b11e4ea2acf4d2e9186a72b5dad0168c0a9842b9c67795501e0d69e036c8fc` | `41,785` B · `ef6960bc41fcbfabd4bb85f99fe435aef41c6727059b237e28a9577f57cfc628` | `42,121` B · `13b11e4ea2acf4d2e9186a72b5dad0168c0a9842b9c67795501e0d69e036c8fc` | **`+336` B** |

- `php -l scripts/approve_police_week.php`: **No syntax errors detected**.
- **Tarball:** `s7n-act4.tgz` (`9,225` B, SHA-256 `922311345721f3f7024f22b3dd21b45d7d4f0bf8cbf2651ccceb32ddc97edf3a`), `LINKS=0 FILES=1` (`14:19:05`), `DEPLOY_OK` (`14:19:35`).
- **Host unchanged data check (`14:20:04`):** `domains/test.justicedataviz.com/public_html/data/police-rooms.json` = `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956` (exact match).
- **Body refresh:** not run (no exhibit body changed).

---

## Act 4 — Standing Proofs

### A. Routes, containment & five-surface parity
- **Public & signed-out routes:** **`ROUTES_200_OK=22/22`**.
- **`/police-murders` HTML check:** HTTP `200` (`41,117` B), still serves `/assets/engine/engine.js?v=1.7.0` and the owner's published description unchanged.
- **Direct signed-out admin:** **`ADMIN_404_OK=7/7`**.
- **Pending-store & photo-cache containment:** **`PENDING_404_OK=7/7`**.
- **Five-surface parity (`5/5`, `15,550` records / `712` weeks, exact match to Act 2 64-char SHA-256 digests):**
  - `/data/police-rooms.json`: `200`, `385,251` B, `54aeae47d1804178f0f1e9e6138149108a6f08d7a603e5079152072df317c956`, `712` rooms / `15,550` records.
  - `/api/query.php?exhibit=police-murders&meta=1`: `200`, `14,357` B, `ed47f55573cf05e0aad6c129b39c0c08151381f259111cffe64215eac003c320`, `jdv-query/2`, `712` approved weeks / `165` approved months, `excluded_weeks: []`, `store_version: 54aeae47d180`, facets all sum to `15,550`.
  - `/api/query.php?exhibit=police-murders`: `200`, `9,197` B, `86ea0d0972c8d21af356d488c8c1813a384eb09e0a8781dba56b6d425a7dc6c0`, `jdv-query/2`, `match_count: 15550`, `period_count: 15550`. *(Note: matches Act 2 line 319 verbatim; Act 3 line 443 contains a duplicated `c8` transcription typo left untouched because Acts 1–3 are preserved verbatim.)*
  - `/data/police-all-records.json`: `200`, `8,269,139` B, `706df710360aa4e37cf24fd78d507b2bfa1df62aa60161199db562d357bb2427`, `15,550` records.
  - `/data/police-all-records.csv`: `200`, `2,987,043` B, `5fe34b9424dce517ce9999e4e1234d0e665b8bf8d63fab6c2c6b8fd2120cfb72`, `15,550` data rows.

### B. Footprint delta vs Act 3 (`14:20:31` / `14:20:58` / `14:21:29`) & Standing Cron Comparison

| Path | Apparent bytes (`du -sb`) | Delta vs Act 3 | Allocated (`du -sk`) |
| --- | ---: | ---: | ---: |
| `jdv-test/var/pending/police/pulls` | `9,003,819` | `0` B | `13,076` KB |
| `jdv-test/var/pending/police/img` | `322,695,780` | `0` B | `334,716` KB |
| `public_html/data/police-gens` | `40,577,900` | `0` B | `48,244` KB |
| `public_html/data/img/police` | `322,699,876` | `0` B | `335,084` KB |
| `/home/u276695328/jdv-police-photo-cache` | `322,703,972` | `0` B | `334,628` KB |

- **Deployed script delta:** `scripts/approve_police_week.php` `+336` B (`41,785` → `42,121` B).
- **Symlinks verified:** `police-rooms.json`, `police-latest-week.json`, `police-all-records.json`, `police-all-records.csv` all point to `police-gens/current/<name>`.
- **`df -B1 /home/u276695328` (`/dev/sda4`, shared FS):** `7,382,339,616,768` B available (`68%`).
- **hPanel Cloud Startup Resources Usage:** BEFORE `19.62 GB / 200 GB` (`180.38 GB` free, `10%`), `108,299` inodes → AFTER `19.62 GB / 200 GB` (`180.38 GB` free, `10%`), `108,303` inodes (`0` GB disk delta, `+4` account-wide inodes).
- **Standing cron list BEFORE vs AFTER (reloaded verbatim; exact match, `3` standing jobs, `0` temp jobs):**
  1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
  2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-25 06:00:01`)
  3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Last run: 2026-12-21 08:30:01`)

---

## Act 4 — Checked / Not Checked / Assumptions or Unverified

- **Checked:** fresh clone `origin` URL; `origin/main` pin `d939cbac293a13a2b26a7b6e8214596f8b7ac957`; branch `slice-7/host-deploy-act4` absent remotely before creation; `php -l scripts/approve_police_week.php`; `s7n-act4.tgz` (`1` file, `0` symlinks); host BEFORE SHA-256 (`ef6960bc...`, `41,785` B) and AFTER SHA-256 (`13b11e4e...`, `42,121` B, exact match to `d939cbac`); `data/police-rooms.json` unchanged; `ROUTES_200_OK=22/22`; `/police-murders` `?v=1.7.0` and owner description unchanged; `ADMIN_404_OK=7/7`; `PENDING_404_OK=7/7`; `PARITY_OK=5/5`; footprint (`0` B delta on all Police store/cache paths, `+336` B on the one script); reloaded BEFORE/AFTER cron equality (`3` standing, `0` temp).
- **Not checked / not run:** live withhold exercise on host data (explicitly excluded; `#96` proof stands on local rig and merge regression check); `refresh_exhibit_body.php` (no exhibit body changed); live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - The `#96` fix changes server-side `scripts/approve_police_week.php` only; no client assets changed, so `?v=1.7.0` stays in place.
  - No host credential, password, token, or config value from `jdv-test-config.php` was read, printed, stored, or committed anywhere in Act 4.
