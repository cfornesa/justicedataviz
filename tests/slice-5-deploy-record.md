# Slice 5I — Test-Host Deploy and Endpoint Fit Proof Record (Issue #49, Milestone 13)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-21` (local `2026-12-20` CST)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-5/host-deploy` (`git remote -v` verified `https://github.com/cfornesa/justicedataviz.git`)
- **Deployed tip (`origin/main` pin):** `495df8e38f977a5aa4709ec2fa9c9f141d5d0cff` (includes Slice 5A–5H, review fixes #52 and #53, and fit store generator repair #54)
- **Target:** `https://test.justicedataviz.com` ONLY (`/home/u276695328/jdv-test` and `/home/u276695328/domains/test.justicedataviz.com/public_html`). Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, and standing cron jobs were never touched.
- **Deploy route:** Hostinger hPanel File Manager upload + hPanel Custom Cron Jobs (`hpanel.hostinger.com`).
- **Status at this commit:** **COMPLETE — Steps 1–9 PASS; F1–F4 PASS.** Issue `#49` stays open for Muse's verification and close.
- **Issue comments:** Pre-flight hold `#issuecomment-7897531883`; Hold release `#issuecomment-7897684783`; Start & Step 1 `#issuecomment-7897777306`; Step 2 `#issuecomment-7897827965`; Step 3 `#issuecomment-7897908230`; Step 4 `#issuecomment-7897929630`; Steps 5–6 `#issuecomment-7897938492`; Step 7 `#issuecomment-7897958531`; Step 8 `#issuecomment-7898085773`; Step 9 `#issuecomment-7898122059`.

---

## Step 1 — Preconditions and BEFORE cron list (`2026-12-21T00:36:25Z`)

- Fresh clone created; `git remote -v` confirmed `origin` = `https://github.com/cfornesa/justicedataviz.git` (fetch and push).
- `git ls-remote origin refs/heads/main` and `git rev-parse origin/main` both returned `495df8e38f977a5aa4709ec2fa9c9f141d5d0cff`.
- Branch `slice-5/host-deploy` cut from `495df8e38f977a5aa4709ec2fa9c9f141d5d0cff`.
- Issues `#41`–`#48`, `#52`, `#53`, and `#54` confirmed `CLOSED`; `#47` close verdict confirmed `READY` (re-review comment `7897228348`).
- Standing owner ruling `O2` (`#41`, comment `7885249149`) and hold release (`#49`, comment `7897684783`) govern Step 7: approve week `2026-08-03` on the test host only, as it stands, no photo withheld.
- Standing owner ruling `O3` (`#41`, comment `7885249149`) sets F1–F4 pass lines.

### Standing cron list BEFORE any change (read verbatim; total: 3, zero temporary jobs)

1. **Police (weekly)**
   - Schedule: `0 8 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'
     ```
   - Status: `Last run: 2026-12-19 19:04:49`

2. **Gaza (daily)**
   - Schedule: `0 12 * * *`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'
     ```
   - Status: `Last run: 2026-12-20 06:00:01`

3. **Media (weekly)**
   - Schedule: `30 14 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'
     ```
   - Status: `Not run yet`

**Step 1 result:** **PASS**.

---

## Step 2 — Pre-overwrite host hashes (`2026-12-20 18:39:02` CST / `2026-12-21T00:39:02Z`)

- **Command:** `/bin/sh -c 'cd /home/u276695328/domains/test.justicedataviz.com/public_html;sha256sum assets/engine/* index.php'`
- **Note:** An initial attempt without `/bin/sh -c '...'` did not start (`never_ran`, deleted). Wrapping in `/bin/sh -c '...'` matched the standing job format and ran cleanly. Temp job deleted immediately after output capture (3 standing jobs remain).

| Host path | Host SHA-256 | Slice 3 / 4F SHA-256 (`531f392`) | Match |
| --- | --- | --- | --- |
| `assets/engine/camera.js` | `dfa2e609fb899ba135e7fd94d6d9231519ea636f95622e26c8efd5eb9b24ee57` | `dfa2e609fb899ba135e7fd94d6d9231519ea636f95622e26c8efd5eb9b24ee57` | exact |
| `assets/engine/controls.js` | `2cda533175aafabdcd8f0fea95db9db34beffa63f5a03e3cdb001036de6cec1a` | `2cda533175aafabdcd8f0fea95db9db34beffa63f5a03e3cdb001036de6cec1a` | exact |
| `assets/engine/engine.css` | `f4fcd64d95dcdfac60983a078b65ca39b129d1e32b6ac3090d21273976608139` | `f4fcd64d95dcdfac60983a078b65ca39b129d1e32b6ac3090d21273976608139` | exact |
| `assets/engine/engine.js` | `d318892764582cea1f37abfd8ef068d1f95fd8da024ba57f2abfea632fa0709a` | `d318892764582cea1f37abfd8ef068d1f95fd8da024ba57f2abfea632fa0709a` | exact |
| `assets/engine/lens.js` | `e14995be5b4865125bad6ed9821321f6ce4885a61a8e6177061c354ae0a4dd15` | `e14995be5b4865125bad6ed9821321f6ce4885a61a8e6177061c354ae0a4dd15` | exact |
| `assets/engine/plaque.js` | `5cdd0df607d93216d78c569c2c922a011eea6d53c76c69513af39d3862fb613c` | `5cdd0df607d93216d78c569c2c922a011eea6d53c76c69513af39d3862fb613c` | exact |
| `assets/engine/room.js` | `d80ff265822f558c6514d6b6e0d67c08453a1800b75de9f7995dd3c38c259e0a` | `d80ff265822f558c6514d6b6e0d67c08453a1800b75de9f7995dd3c38c259e0a` | exact |
| `assets/engine/textures.js` | `e9a99ff9ccee8c70e344d2250891842717fbf0341fd0666c6870f081f3d81126` | `e9a99ff9ccee8c70e344d2250891842717fbf0341fd0666c6870f081f3d81126` | exact |
| `assets/engine/wall.js` | `85ff13a0e6b56a40a684904d216a65b8dc162b05f1b6c171c7c0304cfe308a23` | `85ff13a0e6b56a40a684904d216a65b8dc162b05f1b6c171c7c0304cfe308a23` | exact |
| `index.php` | `d08a4b50c839e80c20ffcecfde03aa7a7a21ea2c7d1d878aae464aeb78fdc5ac` | `d08a4b50c839e80c20ffcecfde03aa7a7a21ea2c7d1d878aae464aeb78fdc5ac` | exact |

**Step 2 result:** **PASS** (stop line not triggered; 9/9 engine files + `index.php` matched Slice 3 / 4F byte-for-byte).

---

## Step 3 — Upload Slice 5 tree and verify host SHA-256

- Built `s5.tgz` (`29,944` B; 11 files from `495df8e38f977a5aa4709ec2fa9c9f141d5d0cff`; verified via `tar -tzf` — **zero** `public/data/police-*.json`, **zero** `public/data/img/`, **zero** pending/approved Police files, **zero** `jdv-test-config.php`, **zero** `.htaccess`).
- Uploaded via hPanel File Manager to `/home/u276695328/jdv-test/` (`1 file uploaded to jdv-test`). Note: re-staged into `browser_sandbox/uploads/s5.tgz` immediately before upload because the sandbox clears `uploads/` on subagent turn exit.
- Extracted and verified via 4 sequential temporary cron jobs (all deleted immediately; 3 standing jobs remain):
  - **Job 3A** (`2026-12-20 18:42:34` CST): `STEP3A_OK` (extracted tarball, ignoring macOS `LIBARCHIVE.xattr.com.apple.provenance` extended headers; created `public_html/api/`, placed `api/query.php` and `index.php`).
  - **Job 3B** (`2026-12-20 18:43:04` CST): `STEP3B_OK` (moved 4 changed engine files into `public_html/assets/engine/`; removed temporary `public/` and `s5.tgz`).
  - **Job 3C** (`2026-12-20 18:43:30` CST): `sha256sum exhibits/police-murders/* lib/query/*`
  - **Job 3D** (`2026-12-20 18:43:55` CST): `sha256sum api/query.php index.php assets/engine/*`

| Host path | Repo bytes | Host SHA-256 (exact match to `495df8e3`) | Status |
| --- | ---: | --- | --- |
| `jdv-test/exhibits/police-murders/exhibit.css` | 1,671 | `f65306c9ad6814b48f0d7b3b25e2b83389d34244d91ddb42b6df9bfa505d0858` | deployed |
| `jdv-test/exhibits/police-murders/exhibit.html` | 1,555 | `4443926793331a095d7a105184684bdfdd5a44b0d4bbef8b072c7a63e09d11b6` | deployed |
| `jdv-test/exhibits/police-murders/exhibit.js` | 10,147 | `5fb84d62e43b5667a9a89fccdec0ffa966172145514f79a03069992844aa1af3` | deployed |
| `jdv-test/lib/query/_registry.php` | 264 | `59c8d08c50163d277f0ff48f6e310825d4f5ed502b13df74f8b51d377973aaef` | deployed |
| `jdv-test/lib/query/police-murders.php` | 11,416 | `619b8f026266c658bb61ecd3733aea7985b129a9f658f39d668a49f050e61eb0` | deployed |
| `public_html/api/query.php` | 2,827 | `69c7b8ac7eb9ab890cce1949a6c010edf7314f84dee5c0244800abcd4bb5e605` | deployed |
| `public_html/index.php` | 37,725 | `81703bf027005453b6b0f9cc8cab479fbd21387328b1ad2c2871d45688291745` | deployed |
| `public_html/assets/engine/controls.js` | 14,051 | `3e4561930d807dd693cec41d928c9242064f39aed9fdc9999689926040048ba4` | deployed |
| `public_html/assets/engine/engine.css` | 7,523 | `6fa3617d5e9e208631c8adb1ac511ce5ebe222f909f1c0c2a4e4d3245ec76e63` | deployed |
| `public_html/assets/engine/engine.js` | 19,520 | `7f50cfba6229afccf8bf8248fbece04447f06742eeba488215fa6993fdf9a0f1` | deployed |
| `public_html/assets/engine/wall.js` | 2,608 | `8797bf9572aaaaaab348bb915eac9514b4d0c6e721fcbfddd9c6b0ace9d9eee5` | deployed |
| `public_html/assets/engine/camera.js` | 6,328 | `dfa2e609fb899ba135e7fd94d6d9231519ea636f95622e26c8efd5eb9b24ee57` | unchanged |
| `public_html/assets/engine/lens.js` | 955 | `e14995be5b4865125bad6ed9821321f6ce4885a61a8e6177061c354ae0a4dd15` | unchanged |
| `public_html/assets/engine/plaque.js` | 3,467 | `5cdd0df607d93216d78c569c2c922a011eea6d53c76c69513af39d3862fb613c` | unchanged |
| `public_html/assets/engine/room.js` | 10,327 | `d80ff265822f558c6514d6b6e0d67c08453a1800b75de9f7995dd3c38c259e0a` | unchanged |
| `public_html/assets/engine/textures.js` | 6,070 | `e9a99ff9ccee8c70e344d2250891842717fbf0341fd0666c6870f081f3d81126` | unchanged |

**Step 3 result:** **PASS** (11/11 deployed + 5/5 unchanged engine files matched repo SHA-256 exactly).

---

## Step 4 — `refresh_exhibit_body.php --slug=police-murders`

- **Job 4A (`--dry-run`, `2026-12-20 18:45:01` CST / `2026-12-21T00:45:01Z`, deleted):**
  ```text
  slug=police-murders
  exhibit.html bytes=1555 sha256=4443926793331a095d7a105184684bdfdd5a44b0d4bbef8b072c7a63e09d11b6
  exhibit.css bytes=1671 sha256=f65306c9ad6814b48f0d7b3b25e2b83389d34244d91ddb42b6df9bfa505d0858
  exhibit.js bytes=10147 sha256=5fb84d62e43b5667a9a89fccdec0ffa966172145514f79a03069992844aa1af3
  ```
- **Job 4B (real run, `2026-12-20 18:45:29` CST / `2026-12-21T00:45:29Z`, deleted):**
  ```text
  slug=police-murders
  exhibit.html bytes=1555 sha256=4443926793331a095d7a105184684bdfdd5a44b0d4bbef8b072c7a63e09d11b6
  exhibit.css bytes=1671 sha256=f65306c9ad6814b48f0d7b3b25e2b83389d34244d91ddb42b6df9bfa505d0858
  exhibit.js bytes=10147 sha256=5fb84d62e43b5667a9a89fccdec0ffa966172145514f79a03069992844aa1af3
  rows_affected=1
  ```

**Step 4 result:** **PASS** (`rows_affected=1`, bytes and SHA-256 match `495df8e3`).

---

## Step 5 — Cache and version (R8) (`2026-12-21T00:46:07Z`–`00:46:21Z`)

- `GET /police-murders` -> HTTP `200` (`15,269` B), contains `engine.js?v=1.2.0`: **`True`**.
- `GET /assets/engine/engine.js` (bare, first request `00:46:07Z`) -> HTTP `200` (`15,813` B, SHA-256 `d318892764582cea1f37abfd8ef068d1f95fd8da024ba57f2abfea632fa0709a` — stale `hcdn` edge copy under `cache-control: public, max-age=604800`).
- `GET /assets/engine/engine.js` (bare, `00:46:21Z`, `hou-edge2`, `x-hcdn-cache-status: MISS`) -> HTTP `200`, SHA-256 `7f50cfba6229afccf8bf8248fbece04447f06742eeba488215fa6993fdf9a0f1` (exact repo match), line 42: `const ENGINE_VERSION = '1.2.0';`.
- `GET /assets/engine/engine.js?v=1.2.0` (`00:46:21Z`, `hou-edge1`, `x-hcdn-cache-status: MISS`) -> HTTP `200`, SHA-256 `7f50cfba6229afccf8bf8248fbece04447f06742eeba488215fa6993fdf9a0f1` (exact repo match), line 42: `const ENGINE_VERSION = '1.2.0';`.
  *(Real-world evidence for R8's `?v=1.2.0` cache-busting bump.)*
- `GET /data/police-rooms.json` -> HTTP `200` (`1,064` B), SHA-256 `956e88fa0f1e65fac4706bea1ec2018358e1daab7b5433a4976db65c61624e9b` (first 12 hex: `956e88fa0f1e`), `totals={'rooms': 1, 'records': 20}`.
- `GET /api/query.php?exhibit=police-murders&meta=1` -> HTTP `200` (`816` B), `cache-control: no-cache`, `store_version=956e88fa0f1e` (matches SHA-256[:12]), `approved_weeks=['2026-08-10']`.
- `GET /api/query.php?exhibit=police-murders&v=956e88fa0f1e` -> HTTP `200`, `cache-control: no-cache`, `match_count=20`, `store_version=956e88fa0f1e`, `batch_count=20`.
- `GET /api/query.php?exhibit=police-murders&v=000000000000` -> HTTP `200`, `cache-control: no-cache`, `match_count=20`, `store_version=956e88fa0f1e`, `batch_count=20`.
- Both `v=` responses returned identical records and identical SHA-256 (`same_records_both_v=True`, `same_sha256_both_v=True`).

**Step 5 result:** **PASS**.

---

## Step 6 — Pending never served (run BEFORE Step 7) (`2026-12-21T00:46:07Z`)

- `GET /api/query.php?exhibit=police-murders&from=2026-08-03&to=2026-08-09` -> HTTP `200`, `match_count=0`, `records_len=0`, `period={'from': '2026-08-03', 'to': '2026-08-09', 'weeks_in_period': ['2026-08-03'], 'approved_weeks': [], 'complete': False, 'excluded_weeks': []}`.
- All 13 pending/unapproved URLs returned HTTP **`404`**:
  - `404` `/data/police-week-2026-08-03.json`
  - `404` `/var/pending/police/police-week-2026-08-03.json`
  - `404` `/var/pending/police/police-week-2026-08-10.json`
  - `404` `/var/pending/police/review-2026-08-10.html`
  - `404` `/jdv-test/var/pending/police/police-week-2026-08-03.json`
  - `404` `/pending/police/police-week-2026-08-03.json`
  - `404` `/data/img/police/0ce4e7f0d6de6e03a91848fd50613da54827c7f8.jpg`
  - `404` `/data/img/police/22fe09dbb07b89e025627664fb9bb972b964fd12.jpg`
  - `404` `/data/img/police/5b146e79af97a6d1c1d2e3edc4d1c59b0b5d7aa2.jpg`
  - `404` `/data/img/police/7d5b72c78454d71cc093a1422fc40cc572b4f05c.png`
  - `404` `/data/img/police/908447dadd14de3c54726a71655537c8ba1cdd5f.jpg`
  - `404` `/data/img/police/d72198257dcd4594c4012520594169229323265f.jpg`
  - `404` `/data/img/police/d7900246f9768d8c5cc1f55fac2a683179a6e373.jpg`

**Step 6 result:** **PASS**.

---

## Step 7 — Approve week `2026-08-03` on test host under ruling O2

- **Authority:** Owner ruling `O2` (`#41`, comment `7885249149`) and hold release (`#49`, comment `7897684783`): test host only, as it stands, no photo withheld.
- **Temp cron job** (`2026-12-20 18:46:53` CST / `2026-12-21T00:46:53Z`, deleted immediately; 3 standing jobs remain):
  ```sh
  /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/approve_police_week.php --week=2026-08-03 --live-dir=$D/public_html/data'
  ```
- **Verbatim output:**
  ```text
  Room approved; database updated
  ```

### Resulting `police-rooms.json` (`2026-12-21T00:47:35Z`, HTTP `200`, `1,604` B)

- **SHA-256:** `ab163560b348cf9385e39374bff1cfbacb7bac8996da58d65b3c419feb61587b` (rotated `store_version`: `956e88fa0f1e` → `ab163560b348`)

```json
{
  "source": {
    "name": "Mapping Police Violence",
    "url": "https://mappingpoliceviolence.org/",
    "release": null
  },
  "credit": "Data: Mapping Police Violence",
  "coverage": {
    "start": "2026-08-03",
    "end": "2026-08-16"
  },
  "totals": {
    "rooms": 2,
    "records": 45
  },
  "records": [
    {
      "week_start": "2026-08-10",
      "week_end": "2026-08-16",
      "month": "2026-08",
      "file": "police-week-2026-08-10.json",
      "count": 20,
      "sha256": "82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163",
      "pull_sha256": "5e2f0262dd4d79d5e0dfdce8f360ff08b392c77348960d2d734f70e636568a9f",
      "approved_at": "2026-12-20T07:15:06Z",
      "revision": 1,
      "previous_sha256": null,
      "photos_withheld": 0
    },
    {
      "week_start": "2026-08-03",
      "week_end": "2026-08-09",
      "month": "2026-08",
      "file": "police-week-2026-08-03.json",
      "count": 25,
      "sha256": "62174eb79e95bd9aa7673894e1ac3e0df362930534e56235dca281ccd9adc1f8",
      "pull_sha256": "d8bd4850e13e9dbfabde3ec24c002198ff8f860f2b2f64df5a721c94fea55db0",
      "approved_at": "2026-12-21T00:46:53Z",
      "revision": 1,
      "previous_sha256": null,
      "photos_withheld": 0
    }
  ],
  "schema": "jdv-data/1",
  "exhibit": "police-murders",
  "layer": "rooms_index",
  "updated": "2026-12-21",
  "updated_at": "2026-12-21T00:46:53Z"
}
```

- Cross-checks:
  - `GET /api/query.php?exhibit=police-murders&meta=1`: HTTP `200`, `cache-control: no-cache`, `store_version=ab163560b348` (`sv_match=True`), `approved_weeks=['2026-08-10', '2026-08-03']`, raw `1,029` B.
  - `GET ...&from=2026-08-03&to=2026-08-16&batch=1`: `match_count=45`, `period_count=45`, `batch={'number': 1, 'requested': 1, 'size': 20, 'count': 20, 'total': 3, 'first': 1, 'last': 20}`, raw `8,007` B.
  - `GET ...&from=2026-08-03&to=2026-08-16&batch=2`: `match_count=45`, `period_count=45`, `batch={'number': 2, 'requested': 2, 'size': 20, 'count': 20, 'total': 3, 'first': 21, 'last': 40}`, raw `8,407` B.
  - `GET ...&from=2026-08-03&to=2026-08-16&batch=3`: `match_count=45`, `period_count=45`, `batch={'number': 3, 'requested': 3, 'size': 20, 'count': 5, 'total': 3, 'first': 41, 'last': 45}`, raw `3,037` B.
  - `GET ...&from=2026-08-03&to=2026-08-09`: `match_count=25`, `batch={'number': 1, 'requested': 1, 'size': 20, 'count': 20, 'total': 2, 'first': 1, 'last': 20}`, `period.complete=True`, raw `8,380` B.
  - `GET /api/query.php?exhibit=police-murders` (default latest week): `match_count=20`, `totals.approved_records=45`, raw `7,966` B.

**Step 7 result:** **PASS** (2 approved weeks, 45 records, 20/20/5 batching verified, `photos_withheld=0` on both).

---

## Step 8 — Fit proof, compute (F1 to F4), and real-store HTTP sizes

- **Generator:** `tests/fit/build_fit_store.php` (SHA-256 `180de32329af8a4c97b0cfb267507fc6649ddd1c5991aa12f49b48b493e38525`, exact match to `495df8e3`).
- **Synthetic store location:** `/home/u276695328/jdv-test/var/fit-store` (outside `public_html`).
  - `15,550` records, `689` weeks (`2013-01-07..2026-03-22`), `159` months, marked `FIT FIXTURE — NOT APPROVED DATA`.
  - While present on disk (between Job 8A `18:48:53` and cleanup Job 8C `18:50:45`), all 4 candidate web URLs returned HTTP **`404`**:
    - `404` `/var/fit-store/police-rooms.json`
    - `404` `/jdv-test/var/fit-store/police-rooms.json`
    - `404` `/fit-store/police-rooms.json`
    - `404` `/var/fit-store/police-latest-week.json`
- **Host execution note:** First benchmark attempt (Job 8B `2026-12-20 18:49:46`) printed the header (`php_version=8.5.14`, `index_rooms=689 index_records=15550`) and stopped because Hostinger disables PHP `exec()`. Job 8C (`18:50:45`) removed `var/fit-store`, `var/fit_bench.php`, `tests`, and `s5-fit.tgz`. Re-run rebuilt via Job 8D (`18:52:27`), executed 8 isolated `/usr/bin/php var/fit_bench.php --worker $c var/fit-store 2>&1` processes in a direct shell `for` loop (Job 8E `18:52:58`, no PHP `exec()`), and cleaned up via Job 8F (`18:53:26`). All temp jobs (8A–8F) were deleted immediately.
- **Host PHP CLI environment:** PHP `8.5.14`, `memory_limit=3072M` (half = `1,536.00` MB).

### Isolated worker results (Job 8E, `2026-12-20 18:52:58` CST / `2026-12-21T00:52:58Z`)

| Case | Time (ms) | Peak memory (bytes) | Raw JSON (bytes) | Matches | Batch | Excluded |
| --- | ---: | ---: | ---: | ---: | --- | ---: |
| `f1_1` | `242.35` | `52,428,800` | `23,174` | `15,550` | `1/778 (20)` | `0` |
| `f1_2` | `235.92` | `52,428,800` | `23,174` | `15,550` | `1/778 (20)` | `0` |
| `f1_3` | `218.95` | `52,428,800` | `23,174` | `15,550` | `1/778 (20)` | `0` |
| `f1_4` | `236.12` | `52,428,800` | `23,174` | `15,550` | `1/778 (20)` | `0` |
| `f1_5` | `244.58` | `52,428,800` | `23,174` | `15,550` | `1/778 (20)` | `0` |
| `f2_last` | `246.85` | `52,428,800` | `20,961` | `15,550` | `778/778 (10)` | `0` |
| `f2_combo` (`Black`, `TX`, age `20..40`) | `176.39` | `35,651,584` | `20,522` | `8` | `1/1 (8)` | `0` |
| `meta` (`689` weeks, `159` months) | `174.15` | `33,554,432` | `12,398` | — | — | `0` |

### F1 to F4 thresholds (O3) vs measured host results

| Line | Metric | Measured | Limit | Result |
| --- | --- | ---: | ---: | --- |
| **F1** | All-approved, no filters, batch 1 (median of 5: `[218.95, 235.92, 236.12, 242.35, 244.58]`) | **`236.12` ms** | `≤ 400` ms | **PASS** |
| **F2** | Worst of {batch 1 max `244.58`, last batch `246.85`, combined `176.39`} | **`246.85` ms** | `≤ 1,000` ms | **PASS** |
| **F3** | Peak memory (`memory_get_peak_usage(true)`) | **`50.00` MB** (`52,428,800` B) | `≤ 64` MB and `< 1,536` MB | **PASS** |
| **F4 (batch)** | Full 20-record batch raw JSON bytes (689-week fit store) | **`23,174` B** | `≤ 25,600` B (`25` KB) | **PASS** |
| **F4 (meta)** | `meta` raw JSON bytes (689 weeks, 159 months) | **`12,398` B** | `≤ 102,400` B (`100` KB) | **PASS** |

### Real-store HTTP response sizes (`curl`, uncompressed raw JSON bytes)

- `/api/query.php?exhibit=police-murders` (latest week, 20 records): **`7,966` B**
- `/api/query.php?exhibit=police-murders&from=2026-08-03&to=2026-08-16&batch=1` (20 records): **`8,007` B**
- `/api/query.php?exhibit=police-murders&from=2026-08-03&to=2026-08-16&batch=2` (20 records): **`8,407` B**
- `/api/query.php?exhibit=police-murders&from=2026-08-03&to=2026-08-16&batch=3` (5 records): **`3,037` B**
- `/api/query.php?exhibit=police-murders&meta=1` (2 weeks): **`1,029` B**

### Cleanup proof (Job 8F, `2026-12-20 18:53:26` CST)

`rm -rf var/fit-store var/fit_bench.php tests s5-fit.tgz;ls -la var/`:
```text
total 12
drwxr-xr-x 3 u276695328 o1006430626 4096 Dec 21 00:53 .
drwxr-xr-x 9 u276695328 o1006430626 4096 Dec 21 00:53 ..
drwxr-xr-x 3 u276695328 o1006430626 4096 Dec 20 06:40 pending
```

**Step 8 result:** **PASS** (F1–F4 all pass, zero excluded weeks, fit store and temp scripts completely removed).

---

## Step 9 — Route sweep, credential grep counts, and AFTER cron list

### HTTP route sweep (`curl`)

- `200` `/`
- `200` `/sources`
- `200` `/police-murders`
- `200` `/police-murders?view=plain`
- `200` `/police-murders/embed`
- `200` `/government-killings`
- `200` `/gaza`
- `200` `/media-mentions`
- `200` `/ice`
- `200` `/incarceration`
- `200` `/api/query.php?exhibit=police-murders`
- `404` `/does-not-exist`

### Credential grep counts (4F Check 5; ZERO credential values printed or recorded)

Executed via temporary `cred_count.php` (uploaded to `/home/u276695328/jdv-test/`, Job 9A `2026-12-20 18:55:03` CST; used instead of inline escaped `grep` because hPanel strips backslashes on save). Deleted immediately via Job 9B (`18:55:29` CST); `ls -la /home/u276695328/jdv-test` confirmed `cred_count.php`, `tests`, and `s5*.tgz` absent.

| Key | `domains/test.justicedataviz.com/public_html` | `jdv-test` |
| --- | ---: | ---: |
| `host` | `0` | `1` — filename-only match: `jdv-test/lib/db.php` |
| `username` | `0` | `0` |
| `database` | `0` | `0` |
| `password` | `0` | `0` |

**Explanation of `host=1` in `jdv-test/lib/db.php`:** Same hardcoded default fallback literal on line 75 of `lib/db.php` recorded in Slice 4F (used when `$config['host']` is unset). No credential value from `jdv-test-config.php` was leaked, printed, or written into any deployed file; `public_html` returned `0` on all four keys.

### Standing cron list AFTER all changes (reloaded verbatim; total: 3, zero temporary jobs)

1. **Police (weekly — identical character-for-character to BEFORE)**
   - Schedule: `0 8 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'
     ```
   - Status: `Last run: 2026-12-19 19:04:49`

2. **Gaza (daily)**
   - Schedule: `0 12 * * *`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'
     ```
   - Status: `Last run: 2026-12-20 06:00:01`

3. **Media (weekly)**
   - Schedule: `30 14 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'
     ```
   - Status: `Not run yet`

**Comparison:** Standing Police cron schedule, command, and `Last run` are **exact match** character-for-character BEFORE vs AFTER. Gaza and Media entries also unchanged. Zero temporary cron jobs remain.

**Step 9 result:** **PASS**.

---

## Pass / Fail summary

- **Step 1 (Preconditions & BEFORE cron list):** **PASS**
- **Step 2 (Pre-overwrite engine & index hashes):** **PASS**
- **Step 3 (Upload 11 files, verify 16 SHA-256 hashes, no repo Police data uploaded):** **PASS**
- **Step 4 (`refresh_exhibit_body.php --slug=police-murders` dry-run + real, `rows_affected=1`):** **PASS**
- **Step 5 (Cache & version R8):** **PASS**
- **Step 6 (Pending never served, before Step 7):** **PASS**
- **Step 7 (Approve week `2026-08-03` under O2, 2 weeks / 45 records, 20/20/5):** **PASS**
- **Step 8 (Fit proof F1–F4, real-store sizes, cleanup):** **PASS** (F1 `236.12` ms, F2 `246.85` ms, F3 `50.00` MB, F4 batch `23,174` B / meta `12,398` B)
- **Step 9 (HTTP 200/404 sweep, credential grep counts, AFTER cron match):** **PASS**
- **Overall verdict:** **PASS**

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin `495df8e38f977a5aa4709ec2fa9c9f141d5d0cff`; closed preconditions (`#41`–`#48`, `#52`, `#53`, `#54`) and `#47` `READY`; BEFORE and AFTER standing cron lists verbatim; pre-overwrite hashes of 9 engine files + `index.php`; upload & host SHA-256 verification of 11 deployed + 5 unchanged engine files; `refresh_exhibit_body.php` dry-run and real run (`rows_affected=1`); R8 version/cache checks including stale `hcdn` edge observation on bare `engine.js` and fresh `MISS` on `?v=1.2.0`; `match_count: 0` and 13/13 HTTP `404` checks before Step 7; Step 7 mechanical approval of `2026-08-03` under ruling O2 (`photos_withheld=0`, `totals: 2 rooms / 45 records`, `store_version` rotated to `ab163560b348`, 20/20/5 batching); Step 8 synthetic fit store (`15,550` records, `689` weeks, 4/4 HTTP `404` while on disk, 8 isolated PHP CLI worker runs, F1–F4 pass, zero excluded weeks, real-store raw JSON sizes, cleanup verified); Step 9 12-route HTTP 200/404 sweep, credential grep counts (zero secrets printed, `cred_count.php` removed), and exact BEFORE/AFTER Police cron match.
- **Not run / out of scope:** Browser walk and F5 timing at 1280 px and 390 px (belongs to `#50` / Slice 5J); independent host validation (belongs to `#51` / Slice 5K); anything on the live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified notes:**
  - `memory_limit=3072M` in Step 8 was read from the host PHP `8.5.14` CLI binary in cron rather than web FPM; peak memory (`50.00` MB) is under the `64.00` MB absolute cap regardless.
  - One Hostinger `hcdn` edge node served a stale cached copy of bare `/assets/engine/engine.js` (`d3188927...`) on the first request at `00:46:07Z` under `cache-control: public, max-age=604800`; `/assets/engine/engine.js?v=1.2.0` served the new file (`7f50cfba...`, `ENGINE_VERSION = '1.2.0'`) on a cache miss, as did `hou-edge2` bare 14 seconds later.
  - Minor command-shape adaptations: temp cron commands wrapped in `/bin/sh -c '...'` (required by Hostinger); `s5.tgz`, `s5-fit.tgz`, and `cred_count.php` re-staged into `browser_sandbox/uploads/` immediately before each upload (cleared on subagent turn exit); Step 8 ran 8 direct shell `--worker` calls instead of PHP `exec()` (disabled on Hostinger); Step 9 used temporary `cred_count.php` instead of inline escaped `grep` (hPanel strips backslashes on save).
  - All temporary cron jobs and uploaded scratch files/directories (`s5.tgz`, `s5-fit.tgz`, `var/fit-store`, `var/fit_bench.php`, `tests/`, `cred_count.php`) were removed immediately after use; 3 standing cron jobs remain.
