# Slice 4F — Test-Host Deploy Record (Issue #33, Milestone 5)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-20` (local `2026-12-20` CST)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-4/host-deploy`
- **Deployed tip (`origin/main` pin):** `531f392de20e363499d894d1c83b79fc0c35511f` (includes Slice 4A–4D, 4E review #32 `FOLLOW-UP CLOSED`, and fixes #38 and #39)
- **Target:** `https://test.justicedataviz.com` ONLY (`/home/u276695328/jdv-test` and `/home/u276695328/domains/test.justicedataviz.com/public_html`). Live `justicedataviz.com`, `jdv-test-config.php`, `.htaccess`, and `public_html/assets/` were never touched.
- **Deploy route:** Hostinger hPanel File Manager upload + hPanel Custom Cron Jobs (`hpanel.hostinger.com`).
- **Status at this commit:** **COMPLETE (Steps 1–10)** — week `2026-08-10` approved under owner decision `#issuecomment-7882424173` and runner direction `#issuecomment-7882435834`, published to `test.justicedataviz.com`, and verified. Issue #33 stays open for Muse's verification and close.
- **Issue comments:** Start record `#issuecomment-7881884906`; Steps 1–2 `#issuecomment-7882050480`; Steps 3–5 `#issuecomment-7882084938`; Step 7 stop `#issuecomment-7882182878`; Owner approval `#issuecomment-7882424173`; Step 8 runner direction `#issuecomment-7882435834`; Step 8 approval run `#issuecomment-7882477328`.

## Preconditions verified

- `origin/main` confirmed at `531f392de20e363499d894d1c83b79fc0c35511f` via `git ls-remote origin refs/heads/main`.
- Issues #24, #25, #32, and #28 all confirmed `CLOSED`.
- Slice 3 scorecard line present in `docs/MODEL-ROUTING.md` at `531f392`.
- `public/assets/engine/` diff between Slice 3 (`5a9e0628`) and `531f392` is empty.

---

## Step 1 & Interim Step 10 — Cron list BEFORE and AFTER Step 7 stop

### BEFORE (read verbatim before any change; total: 3, zero temporary jobs)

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
   - Status: `Not run yet`

3. **Media (weekly)**
   - Schedule: `30 14 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'
     ```
   - Status: `Not run yet`

### AFTER Step 7 stop (re-read verbatim after reload; total: 3, zero temporary jobs)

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
   - Status: `Not run yet`

3. **Media (weekly)**
   - Schedule: `30 14 * * 1`
   - Command:
     ```sh
     /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'
     ```
   - Status: `Not run yet`

**Open note (from issue #33):** hPanel's cron clock is UTC; `0 8 * * 1` fires Mondays 08:00 UTC (02:00 CT). This run records the entry text as found without changing it.

---

## Step 2 — Deployed tree (`531f392de20e363499d894d1c83b79fc0c35511f`)

Uploaded `s4.tgz` (25,064 B; 10 files from `531f392de20e363499d894d1c83b79fc0c35511f`) to `/home/u276695328/jdv-test/` via hPanel File Manager (`1 file uploaded to jdv-test`). Extracted via temp cron (`2026-12-20 00:39:10`, output `EXTRACT_OK`, ignoring macOS `LIBARCHIVE.xattr.com.apple.provenance` headers), moved `public_html/index.php` into `../domains/test.justicedataviz.com/public_html/index.php`, removed temp `public_html/` and `s4.tgz`, and deleted the temp cron job.

Host `sha256sum` verification (temp cron `2026-12-20 00:40:09`, deleted):

| Deployed path | Repo bytes | Host SHA-256 (exact match to `531f392`) |
| --- | ---: | --- |
| `exhibits/police-murders/exhibit.html` | 591 | `1c41fb9c812f4fd57060294aaf0f268bb349c2588bcee4d176720572fc1ecc80` |
| `exhibits/police-murders/exhibit.css` | 1,692 | `b617a1ea299ae8ac658fdf3b7a2f7ee51c31495a3e3f1e369e8f9eb85a8a8cb8` |
| `exhibits/police-murders/exhibit.js` | 7,882 | `cd704fb4f2a90cd3df7a2b3e3107bb74c2e27571f8938e6108c958631b60f6ac` |
| `lib/shapes/police-rooms.php` | 2,233 | `b2a0e97dae412fead2ffa61ac835bedbb96aabc8209ad70e4d3b5581d8dfdd02` |
| `scripts/approve_police_week.php` | 11,329 | `8f6a4758ee031cc9a15c2a3ffd1391cf0db4206856339434a2f4fd24f25df7ac` |
| `scripts/build_police_data.php` | 27,402 | `592124a469cb0afb3f6a477dca447fec5a65306e2534cf6dcfeec8b93143a198` |
| `scripts/cron_refresh_police.php` | 1,511 | `f47bce1727bbf0d0fb118a9f346e80c5ce9d76dd1ee728bd486ef0865acbf19f` |
| `scripts/review_police_week.php` | 3,709 | `d2f41ee617af7e54bf6dd43b983dfabd1270a302fbb2b1e0c1a6815a47cdb93a` |
| `scripts/refresh_exhibit_body.php` | 4,145 | `4424b8332814d6569f9e84c83c42ff001bd1f6e8bea3a12a2b73dd1f41557806` |
| `../domains/test.justicedataviz.com/public_html/index.php` | 31,948 | `d08a4b50c839e80c20ffcecfde03aa7a7a21ea2c7d1d878aae464aeb78fdc5ac` |

Not touched: `jdv-test-config.php`, `.htaccess`, `public_html/assets/`, and pre-existing Slice 0 leftover `scripts/seed_police_murders.php` (`c41333a707b19c0ef0fadf09976ac0a1298ae218443a23e14913cb209630a32d`).

---

## Step 3 — Pending store outside web root

- **Path:** `/home/u276695328/jdv-test/var/pending/police` (beside `scripts/` and `lib/`, outside `/home/u276695328/domains/test.justicedataviz.com/public_html`). Stop line **NOT** triggered.
- **Directory listing** (temp cron `2026-12-20 00:40:34`, deleted):
  ```text
  /home/u276695328/jdv-test
  drwxr-xr-x 3 u276695328 o1006430626 4096 Dec 20 06:27 lib
  drwxr-xr-x 2 u276695328 o1006430626 4096 Dec 20 06:27 scripts
  drwxr-xr-x 2 u276695328 o1006430626 4096 Dec 20 06:40 var/pending/police
  -rw-r--r-- 1 u276695328 o1006430626    9 Dec 20 06:40 var/pending/police/probe-4f.txt
  ```
- **Plain GET 404 probe (while `probe-4f.txt` existed):**
  - `404 https://test.justicedataviz.com/var/pending/police/probe-4f.txt`
  - `404 https://test.justicedataviz.com/jdv-test/var/pending/police/probe-4f.txt`
  - `404 https://test.justicedataviz.com/pending/police/probe-4f.txt`
- **Probe removal** (temp cron `2026-12-20 00:41:47`, deleted): `rm -f var/pending/police/probe-4f.txt`; directory confirmed empty.

---

## Step 4 — `refresh_exhibit_body.php --slug=police-murders`

- **`--dry-run`** (temp cron `2026-12-20 00:42:09`, deleted):
  ```text
  slug=police-murders
  exhibit.html bytes=591 sha256=1c41fb9c812f4fd57060294aaf0f268bb349c2588bcee4d176720572fc1ecc80
  exhibit.css bytes=1692 sha256=b617a1ea299ae8ac658fdf3b7a2f7ee51c31495a3e3f1e369e8f9eb85a8a8cb8
  exhibit.js bytes=7882 sha256=cd704fb4f2a90cd3df7a2b3e3107bb74c2e27571f8938e6108c958631b60f6ac
  ```
- **Real run** (temp cron `2026-12-20 00:42:28`, deleted):
  ```text
  slug=police-murders
  exhibit.html bytes=591 sha256=1c41fb9c812f4fd57060294aaf0f268bb349c2588bcee4d176720572fc1ecc80
  exhibit.css bytes=1692 sha256=b617a1ea299ae8ac658fdf3b7a2f7ee51c31495a3e3f1e369e8f9eb85a8a8cb8
  exhibit.js bytes=7882 sha256=cd704fb4f2a90cd3df7a2b3e3107bb74c2e27571f8938e6108c958631b60f6ac
  rows_affected=1
  ```

---

## Step 5 — Pre-gate files moved (R11)

Moved out of `../domains/test.justicedataviz.com/public_html/data/` into `/home/u276695328/jdv-test/var/pending/police/` (temp crons `2026-12-20 00:42:49` and `00:43:09`, deleted):

| File | SHA-256 BEFORE move | SHA-256 AFTER move | Match |
| --- | --- | --- | --- |
| `police-latest-week.json` | `9acc8b092a09048abbef44396e1f5a104fa81139c01c8775a991a6944a0e5e65` | `9acc8b092a09048abbef44396e1f5a104fa81139c01c8775a991a6944a0e5e65` | exact |
| `police-week-2026-08-10.json` | `9acc8b092a09048abbef44396e1f5a104fa81139c01c8775a991a6944a0e5e65` | `9acc8b092a09048abbef44396e1f5a104fa81139c01c8775a991a6944a0e5e65` | exact |
| `img/5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg` | `bde0e1e1d4848a12307cebf450f4acdf5d00538df91aa43633ba68b1913beaab` | `bde0e1e1d4848a12307cebf450f4acdf5d00538df91aa43633ba68b1913beaab` | exact |
| `img/9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg` | `bb7bc459089c7f9d36d253653b7b90dd71ce6a60241c89be662ebf0a0d9ebf51` | `bb7bc459089c7f9d36d253653b7b90dd71ce6a60241c89be662ebf0a0d9ebf51` | exact |
| `img/c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg` | `4403acfd9e67e6ec3471492bbf47638ace2290a5794b9608b1cfb7c587f009e6` | `4403acfd9e67e6ec3471492bbf47638ace2290a5794b9608b1cfb7c587f009e6` | exact |

- Post-move directory check: `public_html/data/police*` -> `No such file or directory`; `public_html/data/img/police/` empty.
- Post-move plain GETs: all 6 URLs (`/data/police-latest-week.json`, `/data/police-week-2026-08-10.json`, `/data/police-rooms.json`, and all 3 `/data/img/police/*.jpg`) returned `404`.
- Pre-approval page checks: `/police-murders` (browser) HTTP `200`, `#pm-room-state` = `No approved room yet`, 0 JS console/page errors (only expected 404 fetch of `/data/police-rooms.json`); `/police-murders?view=plain` (`curl`) HTTP `200` with `<p>No approved room yet</p>`.

---

## Step 6 — Standing cron run (temp job) & second unapproved week

### Part A — Standing Police cron command executed once as temp job (`2026-12-20 00:44:53`, deleted)

`tail -n 3 cron.log` (temp cron `2026-12-20 00:45:15`, deleted):
```text
police-murders published
police-murders published
[2026-12-20 06:44:59 UTC] OK refresh slug=police-murders records=20 week=2026-08-10..2026-08-16 pending=police-week-2026-08-10.json state=new
```

- Pending file written: `var/pending/police/police-week-2026-08-10.json` (`10,606` B) plus 3 photos in `var/pending/police/img/` (`36,416` B, `37,809` B, `65,720` B).
- Public data check (temp cron `2026-12-20 00:45:45`, deleted): `public_html/data/police*` -> `No such file or directory`; `public_html/data/img/police/` empty; only `public_html/data/status/police-murders.json` (`360` B) updated:
  ```json
  {
      "schema": "jdv-status\/1",
      "exhibit": "police-murders",
      "state": "stale",
      "stale_reason": "source_behind",
      "last_good_at": "2026-12-20T06:44:59Z",
      "last_attempt_at": "2026-12-20T06:44:59Z",
      "last_error": null,
      "source_newest": "2026-08-18",
      "files": [
          "police-week-2026-08-10.json"
      ],
      "run_place": "host"
  }
  ```

### Part B — Deliberately unapproved second week `--week=2026-08-03` (temp cron `2026-12-20 00:47:02`, deleted)

```text
police-murders published
police-murders published
[2026-12-20 06:47:02 UTC] Wrote 25 records (2026-08-03 to 2026-08-09) to /home/u276695328/jdv-test/var/pending/police/police-week-2026-08-03.json (source max date: 2026-08-18, total parsed: 15550)
```

- Pending file written: `var/pending/police/police-week-2026-08-03.json` (`13,747` B) plus 7 additional photos in `var/pending/police/img/` (10 total cached images across both weeks).
- Note on `status/police-murders.json` after Step 6 Part B (read over HTTPS after Step 7): `"state": "stale"`, `"stale_reason": "source_behind"`, `"last_good_at": "2026-12-20T06:47:02Z"`, `"source_newest": "2026-08-18"`, `"files": ["police-week-2026-08-03.json"]`, `"run_place": "local"` (because `build_police_data.php` does not define `JDV_POLICE_RUN_PLACE`).

---

## Step 7 — Review sheet for `2026-08-10`

- **Command** (temp cron `2026-12-20 00:46:35`, deleted):
  `/usr/bin/php scripts/review_police_week.php --week=2026-08-10 --live-dir=$D/public_html/data`
- **Output:** `/home/u276695328/jdv-test/var/pending/police/review-2026-08-10.html`
- **Filename:** `review-2026-08-10.html`
- **Size / mode:** `196,098` bytes (`-rw------- 1 u276695328 o1006430626`), shown in hPanel File Manager as `191.5 KB` under `/jdv-test/var/pending/police`.
- **SHA-256:** `ec6bd280958c7a89f1f1e656ed7d369acf2158eb2bd03c4ea8ecef3d048653fe` (temp cron `2026-12-20 00:47:25`, deleted).
- **Web accessibility:** `404 https://test.justicedataviz.com/var/pending/police/review-2026-08-10.html` (outside `public_html`; accessible to owner via hPanel File Manager).

---

## Pre-approval testing results (Checks 1–5)

### Check 1 — Police cron entry identical before and after
- **Pre-approval (at Step 7 stop):** **PASS** (exact string match; 3 standing jobs, 0 temp jobs).
- **Final (Step 10, after approval):** **PASS** — exact character-for-character match to Step 1 (see Step 10 below).

### Check 2 — Pending store not web-served & unapproved room files return 404
- **Result:** **PASS** (all 11 plain GETs returned `404`):
  - `404 https://test.justicedataviz.com/data/police-week-2026-08-03.json`
  - `404 https://test.justicedataviz.com/data/police-week-2026-08-10.json`
  - `404 https://test.justicedataviz.com/data/police-latest-week.json`
  - `404 https://test.justicedataviz.com/data/police-rooms.json`
  - `404 https://test.justicedataviz.com/var/pending/police/police-week-2026-08-03.json`
  - `404 https://test.justicedataviz.com/var/pending/police/police-week-2026-08-10.json`
  - `404 https://test.justicedataviz.com/var/pending/police/review-2026-08-10.html`
  - `404 https://test.justicedataviz.com/data/img/police/5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg`
  - `404 https://test.justicedataviz.com/data/img/police/9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg`
  - `404 https://test.justicedataviz.com/data/img/police/c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg`
  - `404 https://test.justicedataviz.com/data/img/police/7d5b72c78454d71cc093a1422fc40cc572b4f05c.png`

### Check 3 — Pre-approval & post-approval room state
- **Pre-approval:** **PASS**
  - `/police-murders` (browser, refreshed after Steps 6–7): HTTP `200`, `#pm-room-state` = `No approved room yet`, `0` JS console/page errors; only expected `404` fetch of `/data/police-rooms.json`.
  - `/police-murders?view=plain`: HTTP `200`, `No approved room yet` present (`1` match).
  - `/police-murders?view=plain&room=2026-08-03`: HTTP `200`, `No approved room yet` present (`1` match).
  - `/police-murders?view=plain&room=2026-08-10`: HTTP `200`, `No approved room yet` present (`1` match).
  - Zero `police-*.json` room files reachable under `/data/`.
- **Post-approval:** **PASS** (see Steps 9–10 below) — `police-rooms.json`, `police-week-2026-08-10.json`, and `police-latest-week.json` all return HTTP `200` with matching SHA-256 hashes; `/police-murders` renders the approved room in 3D with `0` JS errors and `0` failed network requests; `/police-murders?view=plain` shows `Approved rooms`, `2026-08-10 to 2026-08-16 · 20 records`, `20` table rows, and zero mention of `2026-08-03`; `?view=plain&room=2026-08-03` shows `This room is not approved or does not exist`.

### Check 4 — All routes HTTP 200 (`/does-not-exist` 404)
- **Result:** **PASS**
  - `200 https://test.justicedataviz.com/`
  - `200 https://test.justicedataviz.com/sources`
  - `200 https://test.justicedataviz.com/police-murders`
  - `200 https://test.justicedataviz.com/police-murders?view=plain`
  - `200 https://test.justicedataviz.com/police-murders/embed`
  - `200 https://test.justicedataviz.com/government-killings`
  - `200 https://test.justicedataviz.com/gaza`
  - `200 https://test.justicedataviz.com/media-mentions`
  - `200 https://test.justicedataviz.com/ice`
  - `200 https://test.justicedataviz.com/incarceration`
  - `404 https://test.justicedataviz.com/does-not-exist`

### Check 5 — Credential grep counts (NO credential values printed or recorded)

Temp jobs `O`–`T` piped each key from `jdv-test-config.php` directly into `grep -rFlf -` (zero values printed):

| Key | `domains/test.justicedataviz.com/public_html` | `jdv-test` | Combined (`public_html` + `jdv-test`) |
| --- | ---: | ---: | ---: |
| `host` | `0` (Temp Job S, `00:50:28`) | `1` — filename-only match: `jdv-test/lib/db.php` (Temp Job T, `00:50:51`) | `1` (Temp Job O, `00:47:46`) |
| `username` | included in combined `0` | included in combined `0` | `0` (Temp Job P, `00:48:08`) |
| `database` | included in combined `0` | included in combined `0` | `0` (Temp Job Q, `00:48:29`) |
| `password` | included in combined `0` | included in combined `0` | `0` (Temp Job R, `00:48:50`) |

**Explanation of `host=1` in `jdv-test/lib/db.php`:** Line 75 of `lib/db.php` in repo commit `531f392` contains the hardcoded default fallback literal used when `$config['host']` is unset. No value from `jdv-test-config.php` was leaked, printed, or written into any deployed file; `public_html` returned `0` for `host`, and all other keys returned `0` across both trees.

---

## Step 8 — Approval run (under owner decision `#issuecomment-7882424173` & direction `#issuecomment-7882435834`)

- **Owner decision (`#issuecomment-7882424173`):** Approve week `2026-08-10` as it stands. No photo is withheld.
- **Runner direction (`#issuecomment-7882435834`):** Antigravity deploy lane executes the one-shot approve cron job mechanically under the recorded approval.
- **Temp Job U (schedule `0 0 1 1 *`, triggered `Run now`):**
  - Fired: `Last run: 2026-12-20 01:15:06` (`2026-12-20T07:15:06Z`)
  - Exact command (no `--withhold`, 236 chars):
    ```sh
    /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/approve_police_week.php --week=2026-08-10 --live-dir=$D/public_html/data >>approve.log 2>&1'
    ```
  - Deleted immediately after firing (`countAfterDeleteU: 3`).
- **`approve.log` verbatim output** (read via Temp Job V, `Last run: 2026-12-20 01:15:37`, deleted immediately, `countAfterDeleteV: 3`):
  ```text
  Room approved; database updated
  ```

---

## Step 9 — Post-approval records & unapproved room absence

### Published JSON files (all HTTP `200`, `server: hcdn`, `x-hcdn-cache-status: DYNAMIC`)

| URL | Bytes | `updated` | `updated_at` | Records | SHA-256 (origin disk = HTTPS) |
| --- | ---: | --- | --- | ---: | --- |
| `https://test.justicedataviz.com/data/police-rooms.json` | 1,064 | `2026-12-20` | `2026-12-20T07:15:06Z` | 1 room | `956e88fa0f1e65fac4706bea1ec2018358e1daab7b5433a4976db65c61624e9b` |
| `https://test.justicedataviz.com/data/police-week-2026-08-10.json` | 10,602 | `2026-12-20` | `2026-12-20T06:44:59Z` | 20 | `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` |
| `https://test.justicedataviz.com/data/police-latest-week.json` | 10,602 | `2026-12-20` | `2026-12-20T06:44:59Z` | 20 | `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` |

Cross-checks: `totals.rooms == 1` (`True`), `2026-08-03` absent from index (`True`), `sha256(room) == sha256(latest)` (`True`), `sha256(room) == police-rooms.json[0].sha256` (`True`), `room.content_sha256 == police-rooms.json[0].pull_sha256` (`5e2f0262dd4d79d5e0dfdce8f360ff08b392c77348960d2d734f70e636568a9f`, `True`), `photos_withheld == 0` (`True`).

### `police-rooms.json` verbatim

```json
{
    "source": {
        "name": "Mapping Police Violence",
        "url": "https://mappingpoliceviolence.org/",
        "release": null
    },
    "credit": "Data: Mapping Police Violence",
    "coverage": {
        "start": "2026-08-10",
        "end": "2026-08-16"
    },
    "totals": {
        "rooms": 1,
        "records": 20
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
        }
    ],
    "schema": "jdv-data/1",
    "exhibit": "police-murders",
    "layer": "rooms_index",
    "updated": "2026-12-20",
    "updated_at": "2026-12-20T07:15:06Z"
}
```

### Published photos (all HTTP `200`, `content-type: image/jpeg`)

| URL | Origin disk bytes / SHA-256 (Temp Job V, matches Step 5) | HTTPS `hcdn`-served bytes / SHA-256 (`curl`) |
| --- | --- | --- |
| `https://test.justicedataviz.com/data/img/police/5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg` | `36,416` B / `bde0e1e1d4848a12307cebf450f4acdf5d00538df91aa43633ba68b1913beaab` | `30,016` B / `6b20f116f7db58cf70873369775afe629d3cc88729e82f495167dd22c4abc71f` |
| `https://test.justicedataviz.com/data/img/police/9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg` | `37,809` B / `bb7bc459089c7f9d36d253653b7b90dd71ce6a60241c89be662ebf0a0d9ebf51` | `43,953` B / `de715425eb312337c54b91c444507e6269f0e844eace9db8b8302a8b6ac9d2e9` |
| `https://test.justicedataviz.com/data/img/police/c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg` | `65,720` B / `4403acfd9e67e6ec3471492bbf47638ace2290a5794b9608b1cfb7c587f009e6` | `72,131` B / `1e0208a51bbced1ab195a205042abe1728569ca716b31c37bf102858b0616671` |

*Host note:* All 3 files on origin disk match their Step 5 pre-gate SHA-256s byte-for-byte. Over HTTPS, Hostinger's CDN (`server: hcdn`, `x-hcdn-cache-status: EXPIRED`, no `etag`/`last-modified`) returns valid baseline JPEG image data (`400x500`, `399x501`, `1300x757`) with re-encoded byte lengths.

### `exhibits.updated_at` and rendered pages

- **`exhibits.updated_at` for `police-murders`:** **`2026-12-20 07:15:06`** (`2026-12-20 07:15 UTC`, changed from `2026-12-20 01:04:54`), verified via `datetime="2026-12-20 07:15:06"` on `/police-murders`, `/police-murders/embed`, and `/sources`.
- **`/police-murders` (browser):** HTTP `200`, `#pm-room-state` empty/hidden, `.pm-room-dressing` = `2026-08-10 to 2026-08-16 · Approved 2026-12-20T07:15:06Z`, `#pm-room-list` = `2026-08` / `2026-08-10 to 2026-08-16 · 20 records` (`href="?room=2026-08-10"`), visible `<canvas>` (`954×507.22`), Count Wall = `This window: 20 · All time: 15550`, `0` JS console/page errors, `0` failed network requests.
- **`/police-murders?view=plain` (`curl`):** HTTP `200`, `Approved rooms` present, `2026-08-10 to 2026-08-16 · 20 records` present, `20` table rows, `2026-08-03` absent (`False`).
- **`/police-murders?view=plain&room=2026-08-03` (`curl`):** HTTP `200`, `This room is not approved or does not exist`.

### Unapproved `2026-08-03` room & pending store (all HTTP `404`)

- `404 https://test.justicedataviz.com/data/police-week-2026-08-03.json`
- `404 https://test.justicedataviz.com/data/img/police/0ce4e7f0d6de6e03a91848fd50613da54827c7f8.jpg`
- `404 https://test.justicedataviz.com/data/img/police/22fe09dbb07b89e025627664fb9bb972b964fd12.jpg`
- `404 https://test.justicedataviz.com/data/img/police/5b146e79af97a6d1c1d2e3edc4d1c59b0b5d7aa2.jpg`
- `404 https://test.justicedataviz.com/data/img/police/7d5b72c78454d71cc093a1422fc40cc572b4f05c.png`
- `404 https://test.justicedataviz.com/data/img/police/908447dadd14de3c54726a71655537c8ba1cdd5f.jpg`
- `404 https://test.justicedataviz.com/data/img/police/d72198257dcd4594c4012520594169229323265f.jpg`
- `404 https://test.justicedataviz.com/data/img/police/d7900246f9768d8c5cc1f55fac2a683179a6e373.jpg`
- `404 https://test.justicedataviz.com/var/pending/police/police-week-2026-08-03.json`
- `404 https://test.justicedataviz.com/var/pending/police/police-week-2026-08-10.json`
- `404 https://test.justicedataviz.com/var/pending/police/review-2026-08-10.html`

### Post-approval Check 4 — All routes HTTP `200` (`/does-not-exist` `404`)

- `200` on `/`, `/sources`, `/police-murders`, `/police-murders?view=plain`, `/police-murders/embed`, `/government-killings`, `/gaza`, `/media-mentions`, `/ice`, `/incarceration`; `404` on `/does-not-exist`.

---

## Step 10 — Final Police cron entry comparison

Reloaded `https://hpanel.hostinger.com/websites/test.justicedataviz.com/advanced/cron-jobs` after deleting Temp Jobs U and V (`count = 3`, zero temp jobs remain):

- **Step 1 (BEFORE):** `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-19 19:04:49`)
- **Step 10 (AFTER):** `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-19 19:04:49`)
- **Comparison:** **EXACT MATCH** character-for-character. Standing Gaza (`0 12 * * *`, `Not run yet`) and Media (`30 14 * * 1`, `Not run yet`) jobs also unchanged.

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin `531f392de20e363499d894d1c83b79fc0c35511f`; closed preconditions (#24, #25, #32, #28) & Slice 3 scorecard; empty `public/assets/engine/` diff; standing cron list before Step 1, at Step 7 stop, and after Step 10; upload & SHA-256 verification of all 10 deployed files; `var/pending/police/` outside `public_html` + 404 probe & removal; `refresh_exhibit_body.php` dry-run and real run (`rows_affected=1`); R11 move of 5 pre-gate files with matching before/after SHA-256; Step 6 standing Police cron run (`state=new`, `2026-08-10..2026-08-16`) + `--week=2026-08-03` (25 records) into pending; Step 7 `review-2026-08-10.html` generation, SHA-256, File Manager visibility, and 404 check; Step 8 owner approval (`#issuecomment-7882424173`), runner direction (`#issuecomment-7882435834`), Temp Job U execution (`Room approved; database updated`), and immediate deletion; Step 9 index/room/latest hashes, 3 public photos (disk + `hcdn`), `exhibits.updated_at` (`2026-12-20 07:15:06`), `/police-murders` 3D render (`0` JS/network errors), Plain View checks, and 11 `404` checks for `2026-08-03` and pending store; Step 10 exact Police cron match; Check 4 HTTP 200 sweep (pre- and post-approval); Check 5 credential grep counts (`public_html=0` all 4 keys; `jdv-test=0` for `username`/`database`/`password` and `1` for `host` strictly in `jdv-test/lib/db.php`).
- **Not run / out of scope:** Anything on live `justicedataviz.com`; browser walk (Slice 4H); phone viewport visual walk of the approved room; scheduled Monday `0 8 * * 1` firing against the now-approved index.
- **Assumptions / notes:** `review-2026-08-10.html` has mode `0600` (from `tempnam()`), readable by the File Manager owner account `u276695328` and never web-served. `status/police-murders.json` carries `"run_place": "local"` after the Step 6 Part B direct `build_police_data.php` run; the next scheduled `cron_refresh_police.php` run will restore `"run_place": "host"`. Hostinger's `hcdn` CDN re-encodes served `image/jpeg` bytes in transit; origin disk bytes match Step 5 SHA-256s identically. All temporary cron jobs (A–V) were deleted immediately after capture; 3 standing jobs remain.
