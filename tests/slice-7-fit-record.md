# Slice 7E — Fit Proof at Full Source Scale, on the Test Host (Issue #74, Milestone 16)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-22` (local `2026-12-21` CST)
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-7/fit-proof` (`git remote -v` verified `https://github.com/cfornesa/justicedataviz.git`)
- **Base pin (`origin/main`):** `c97c7308bdf10f0f62ab54a79e6f664c34cc8607` (verified via `git ls-remote origin main` and `git fetch origin`)
- **Target host:** `https://test.justicedataviz.com` (`u276695328`, Cloud Startup Hosting) ONLY. Live `justicedataviz.com`, `/home/u276695328/jdv-test/`, `/home/u276695328/domains/test.justicedataviz.com/public_html/`, config file, `.htaccess`, and standing cron entries were never touched.
- **Access route:** Hostinger hPanel File Manager + Custom Cron Jobs (`https://hpanel.hostinger.com`).
- **Host PHP binary:** `/opt/alt/php83/usr/bin/php` — `PHP 8.3.38 (cli) (built: Dec 15 2026 00:00:00) (NTS)` with Zend OPcache v8.3.38 (`memory_limit=512M`, `max_execution_time=0`, `disable_functions=` empty, `temp_dir=/tmp`, `curl=1`, `zip=1`, `xmlreader=1`, `mbstring=1`).
- **Overall verdict:** **PASS** — F1, F2, F3, F4, F6, F7 all PASS; all three containment checks PASS; F5 not run (walk issue `#86`).
- **Issue comments:** Step 1 `#issuecomment-7933097553`; Step 2 `#issuecomment-7933575645`; Step 3 `#issuecomment-7933632212`; Step 4 `#issuecomment-7933666213`; Step 5 and Final Record posted after this file is pushed.

---

## 1. Deliverables

- `tests/slice-7-fit-record.md` (this file), sole committed file on `slice-7/fit-proof`. No code changes anywhere.
- Per-step comments on issue `#74` (Steps 1–5 as work happened, plus final record comment).

## 2. Functionalities

Ran the unmodified Slice 7B builder (`jdv_build_police_data()`), Slice 7C pull approval gate (`police_approve_pull()`, with a no-op DB callback), and Slice 7D query layer (`jdv_police_meta()` / `jdv_query_police()` under schema `jdv-query/2`) on the test host against the real Mapping Police Violence download (`https://mappingpoliceviolence.us/s/MPVDatasetDownload.xlsx`), inside an isolated directory outside all web roots (`/home/u276695328/jdv-fit7e`). Never served the proof store. Removed `/home/u276695328/jdv-fit7e` after timing and disk checks, preserving only the fetched photo cache outside the web root at `/home/u276695328/jdv-police-photo-cache` (`3,245` files, `322,703,972` B). Read the standing cron list verbatim before and after.

## 3. Data structures and algorithms

None. This issue proves the built system at full source scale; it designs nothing and edits no code.

## 4. Testing — Fit Line Summary

| Line | Requirement (set before run) | Measured value | Limit | Method | Verdict |
| --- | --- | --- | --- | --- | --- |
| **F1** | All records (`15,550`), no filters, batch 1 (`20` records), each of 6 sorts, median of 5 | `date_desc` **`345.84` ms**; `date_asc` **`384.95` ms**; `name_asc` **`352.59` ms**; `name_desc` **`363.64` ms**; `age_asc` **`391.16` ms**; `age_desc` **`377.18` ms** | `≤ 400.00` ms per sort | 30 isolated `/opt/alt/php83/usr/bin/php` CLI runs calling `jdv_police_params()` → `jdv_query_police()` → `json_encode`, timed with `hrtime(true)` | **PASS** |
| **F2** | Worst of last batch (`778/778`, `10` records) and combined filter (`409` matches, batch `1/21`) across all 6 sorts | **`399.95` ms** (`f2_last_date_desc`; worst single run across all 47 incl. F1 spikes: `514.03` ms on `f1_date_desc_5`) | `≤ 1,000.00` ms | 12 isolated CLI runs (6 last batch + 6 combo filter), same dispatch & timing path | **PASS** |
| **F3** | Peak memory on query runs | **`54.00` MB** (`56,623,104` B `memory_get_peak_usage(true)`; `52.10` MB / `54,629,824` B `false`) | `≤ 64.00` MB (`67,108,864` B) | Max across all 47 isolated CLI runs (`memory_limit=512M`, half = `256` MB) | **PASS** |
| **F4 (batch)** | Raw JSON payload size, full 20-record batch | **`9,914` B** (`f1_date_asc_1`, `9.68` KiB) | `≤ 25,600` B (`25` KB) | `strlen($json)` of `json_encode($result, JSON_UNESCAPED_SLASHES)` | **PASS** |
| **F4 (meta)** | Raw JSON payload size, `meta=1` (`712` weeks, all facets) | **`14,357` B** (`14.02` KiB) | `≤ 102,400` B (`100` KB) | Same `strlen($json)` on `meta=1` (5 runs, median `251.38` ms) | **PASS** |
| **F5** | Browser first rendered batch time | **not run** | — | Out of scope for `#74`; measured in walk issue `#86` | **not run** |
| **F6** | Full-source build completes within host job limits, resumably | **`962.776` s** (`16` min `2.8` s), `EXIT_CODE=0`, single host cron job; `15,550` records, `712` weeks, `3,245` photos fetched / `3,892` failed | Completes within host job limits, resumably | `/opt/alt/php83/usr/bin/php` calling `jdv_build_police_data()` via one-shot locked temp cron 2A | **PASS** *(see note on resumability below)* |
| **F7** | Store plus photos `≤ 2 GB` and within plan free disk | Served store + photos (`live`): **`331,821,715` B (`316.45` MiB)**; full proof tree (`pending` + `live` + code): **`663,716,298` B (`632.97` MiB)**; plan free disk **`181.47 GB`** BEFORE / **`181.35 GB`** AFTER | `≤ 2 GB` and within plan free disk | Host `du -sb` / `du -sk`, `df -B1 /home/u276695328`, and hPanel Cloud Startup Resources Usage | **PASS** |

---

## Detailed Measurements

### A. Uploaded code verification (8/8 exact SHA-256 match to `c97c7308`)

| File (under `/home/u276695328/jdv-fit7e/code/`) | SHA-256 |
| --- | --- |
| `scripts/build_police_data.php` | `b2fe8a5951f1328e7c6b5ba77161f7e1a8ca0d3eb966fc501d5f1aabb821c340` |
| `scripts/approve_police_week.php` | `9eb27ba11fea13ed2da990f47cdb8b9d1912f1e0be62d2d3cdc989c91c7dfbea` |
| `lib/pipeline.php` | `2bc6e815a62743841cab7dad736b1f1900780113f7aadda86fbf8fea03279a75` |
| `lib/query/_registry.php` | `59c8d08c50163d277f0ff48f6e310825d4f5ed502b13df74f8b51d377973aaef` |
| `lib/query/police-murders.php` | `12da31a7b02c2cd11510bd167067c6981ffedc692a788fa81fe74e5d01a27c67` |
| `lib/shapes/_registry.php` | `961073c1dc15f5c2b6026faebba7ddf37cf6339842cbe710011c95845b5620c5` |
| `lib/shapes/police-murders.php` | `388021226e9f8a584cc267d606ec93883b5846598c68401cd494637d075bc5ae` |
| `lib/shapes/police-rooms.php` | `b2a0e97dae412fead2ffa61ac835bedbb96aabc8209ad70e4d3b5581d8dfdd02` |

### B. Full-source build (F6) and isolated proof approval

- **Build (`run_build.php` via temp cron 2A, `2026-12-22T01:32:01Z` → `2026-12-22T01:48:04Z`):**
  - Elapsed: **`962.776` s** (`EXIT_CODE=0`, single run — faster than the 7B laptop reference `1,143.9` s).
  - Peak memory: `54,595,584` B (`52.07` MiB `true`), `53,411,456` B (`50.94` MiB `false`) inside builder's `ini_set('memory_limit', '256M')`.
  - Pull ID: `pull-0458c24595ae3554`; source SHA-256: `0458c24595ae355488b1763b073a1fa34ae727b2660b845875283f8a1d037baf` (`route: xlsx`).
  - Records: `15,550` (`undated: 0`, `added: 15,543` [7 duplicate-key rows as in 7B], `removed: 0`, `changed: 0`, `short_pull: false`).
  - Weeks: `712` (`2013-01-01` to `2026-08-18`, `max_source_date: 2026-08-18`).
  - Photos: `3,245` fetched, `3,892` failed (`7,137` distinct URLs attempted once each), `0` leftover `.fetch-*` directories.
  - Pull JSON bytes (manifest `total_bytes`): `8,885,667` B (exact match to 7B reference).
  - *Resumability note:* Run 1 completed cleanly with `EXIT_CODE=0` in one host cron job, so mid-run photo resume was not triggered on the host. Resumability remains verified by the 7B unit tests and code inspection (`jdv_police_photo_step()` skips any URL whose SHA-1 file exists in the cache).
- **Isolated proof approval (`run_approve.php` via temp cron 2B, `2026-12-22T01:50:45Z` → `2026-12-22T01:50:51Z`):**
  - Elapsed: `5,996.68` ms (`6.00` s); peak memory `52,428,800` B (`50.00` MiB `true`) / `49,274,368` B (`46.99` MiB `false`).
  - Generation: `gen-20261222015046-592e286a`; `rooms_is_link: true`, `latest_is_link: true`, `rooms_target: police-gens/current/police-rooms.json`.
  - No-op DB callback (`static function (): void {}`) — MySQL and `public_html/data/` were untouched (even though `police_approve_pull()` returns the literal message string `"Pull approved; database updated"`).

### C. Query and meta benchmark (F1–F4)

- **Window:** `2026-12-22T01:51:57Z` → `2026-12-22T01:52:18Z` (`21` s total).
- **Dispatch:** 47 sequential isolated `/opt/alt/php83/usr/bin/php` processes (no PHP `exec()`), against `/home/u276695328/jdv-fit7e/live` (`store_version: 3d0ddc0e0353`, `schema: jdv-query/2`, `excluded_count: 0` on all 47 runs). Each worker runs `lib/query/_registry.php` → `jdv_police_params()` → `jdv_police_meta()` or `jdv_query_police()` → `json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)`, timed with `hrtime(true)`.
- **`meta=1` (5 runs):** `[239.43, 247.01, 251.38, 266.62, 274.44]` ms, median **`251.38` ms**, peak mem `37,748,736` B (`36.00` MiB `true`) / `35,184,808` B (`33.55` MiB `false`), raw **`14,357` B**.
  - `meta_facets.json` check: `712` weeks, `165` months, `coverage: 2012-12-31..2026-08-23`, `source_max_date: 2026-08-18`, `age_min: 1`, `age_max: 107`, `age_missing: 780`, `excluded_weeks: []`, race facet sums to `15,550` (`Unknown race` labelled `Withheld/Unknown`: `1,449`), gender facet sums to `15,550` (raw variants `Non-Binary`: `1`, `Non-binary`: `1`, `male`: `2`, carried to `#77`), `51` jurisdictions (`50` states + DC).

#### F1 — All approved (`15,550`), no filters, batch `1/778` (`20` records), median of 5 (limit ≤ `400.00` ms)

| Sort | Run 1–5 sorted (ms) | Median (ms) | Peak mem `true` (B) | Raw JSON (B) | Verdict |
| --- | --- | ---: | ---: | ---: | --- |
| `date_desc` | `322.19, 345.68, 345.84, 396.00, 514.03` | **`345.84`** | `56,623,104` | `9,197` | **PASS** |
| `date_asc` | `338.27, 352.00, 384.95, 394.67, 408.16` | **`384.95`** | `56,623,104` | `9,914` | **PASS** |
| `name_asc` | `344.86, 344.92, 352.59, 400.18, 401.58` | **`352.59`** | `56,623,104` | `9,722` | **PASS** |
| `name_desc` | `335.03, 348.98, 363.64, 395.36, 431.05` | **`363.64`** | `56,623,104` | `9,385` | **PASS** |
| `age_asc` | `344.79, 385.22, 391.16, 400.83, 442.45` | **`391.16`** | `56,623,104` | `9,444` | **PASS** |
| `age_desc` | `345.12, 361.62, 377.18, 389.18, 421.39` | **`377.18`** | `56,623,104` | `8,933` | **PASS** |

#### F2 — Last batch (`778/778`, `10` records) and combined filter (`from=2013-01-01`, `to=2026-08-31`, `race[]=Black`, `gender[]=Male`, `state[]=TX&state[]=CA`, `age_min=20`, `age_max=40`, `409` matches, batch `1/21`), limit ≤ `1,000.00` ms

| Case | Sort | Time (ms) | Peak mem `true` (B) | Raw JSON (B) | Matches |
| --- | --- | ---: | ---: | ---: | ---: |
| Last batch (`778`) | `date_desc` | **`399.95`** | `56,623,104` | `5,680` | `15,550` |
| Last batch (`778`) | `date_asc` | `357.37` | `56,623,104` | `5,145` | `15,550` |
| Last batch (`778`) | `name_asc` | `347.25` | `56,623,104` | `4,678` | `15,550` |
| Last batch (`778`) | `name_desc` | `348.22` | `56,623,104` | `4,719` | `15,550` |
| Last batch (`778`) | `age_asc` | `371.66` | `56,623,104` | `4,569` | `15,550` |
| Last batch (`778`) | `age_desc` | `392.81` | `56,623,104` | `4,570` | `15,550` |
| Combo filter (`1`) | `date_desc` | `243.25` | `37,748,736` | `9,826` | `409` |
| Combo filter (`1`) | `date_asc` | `259.48` | `37,748,736` | `9,003` | `409` |
| Combo filter (`1`) | `name_asc` | `272.88` | `37,748,736` | `9,175` | `409` |
| Combo filter (`1`) | `name_desc` | `324.01` | `37,748,736` | `8,997` | `409` |
| Combo filter (`1`) | `age_asc` | `245.93` | `37,748,736` | `9,092` | `409` |
| Combo filter (`1`) | `age_desc` | `257.61` | `37,748,736` | `8,774` | `409` |

### D. Disk usage and free disk (F7, measured `2026-12-22T01:54:02Z`)

| Path | Apparent bytes (`du -sb`) | Apparent MiB | Allocated (`du -sk`) | Contents |
| --- | ---: | ---: | ---: | --- |
| `pending/pulls` (`pull-0458c24595ae3554`) | `9,003,793` | `8.59` | `13,072` KB | `712` weeks + index + manifest |
| `pending/img` (photo cache) | `322,703,972` | `307.75` | `334,628` KB | `3,245` files |
| `pending` total | `331,711,989` | `316.34` | — | candidate + photo cache |
| `live/police-gens` (1 gen) | `9,034,685` | `8.62` | `13,104` KB | `gen-20261222015046-592e286a` + pointer |
| `live/img/police` (served copy) | `322,708,068` | `307.76` | `329,432` KB | `3,245` files |
| **`live` total (served store + photos)** | **`331,821,715`** | **`316.45`** | — | **15.45% of 2 GiB (16.59% of 2 GB)** |
| **`/home/u276695328/jdv-fit7e` total (all)** | **`663,716,298`** | **`632.97`** | — | **pending + live + code + logs** |

- **Projected 2-generation steady state** (1 candidate + 2 kept generations + pending cache + live photo copy): `672,485,203` B (`641.33` MiB / `672.49` MB).
- **Shared FS `df -B1 /home/u276695328` (`/dev/sda4`, `22,939,096,952,832` B total):**
  - BEFORE (`01:29:36Z`): `7,418,974,863,360` B available (`6.8T`, `68%`)
  - PEAK (`01:54:02Z`): `7,511,240,237,056` B available (`6.9T`, `68%`)
  - AFTER (`01:56:24Z`): `7,510,922,846,208` B available (`6.9T`, `68%`)
- **Plan-level account quota (hPanel `Cloud Startup Hosting`):**
  - BEFORE: `18.53 GB` of `200 GB` used (`9%`), **`181.47 GB` free (`91%`)**; `94,190 / 2,000,000` inodes (`5%`).
  - AFTER (with preserved photo cache): `18.65 GB` of `200 GB` used (`9%`), **`181.35 GB` free (`91%`)**; `95,198 / 2,000,000` inodes (`5%`).

---

## Containment Checks, No-Break Sweep, and Cleanup

### Containment Check 1 — Web-reachability: **PASS**
- **While proof store sat on disk** (`curl` against `https://test.justicedataviz.com`):
  - `404` `/jdv-fit7e/live/police-rooms.json`
  - `404` `/jdv-fit7e/live/police-gens/current/police-rooms.json`
  - `404` `/jdv-fit7e/pending/pulls/pull-0458c24595ae3554/manifest.json`
  - `404` `/jdv-fit7e/pending/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
  - `404` `/jdv-fit7e/live/img/police/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
  - `404` `/police-gens/current/police-rooms.json`
  - `404` `/data/img/police/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
- **After cleanup:**
  - `404` `/jdv-fit7e/live/police-rooms.json`
  - `404` `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
  - `404` `/police-gens/current/police-rooms.json`

### Containment Check 2 — Served store untouched: **PASS**
- Host filesystem (`domains/test.justicedataviz.com/public_html/data`): `police-gens` absent BEFORE and AFTER; all 5 `police-*.json` SHA-256 digests identical BEFORE vs AFTER:
  - `police-rooms.json`: `9ba8d373b738fcee5bb85fc97bd451f55d042d4056eea58004b0479cce10f45f` (`2,144` B, 3 rooms / 58 records)
  - `police-latest-week.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (`10,602` B)
  - `police-week-2026-08-10.json`: `82e9954b643b49bb4b8293c14bd45a23a84954ca060991ea37d541d02a89e163` (`10,602` B)
  - `police-week-2026-08-03.json`: `62174eb79e95bd9aa7673894e1ac3e0df362930534e56235dca281ccd9adc1f8` (`13,747` B)
  - `police-week-2026-07-27.json`: `61375b4e4e71e947034dd1df13bdb1328c916fc70df3b32d61617a7102a6f0d8` (`7,193` B)
- Public HTTP (`curl` BEFORE vs AFTER):
  - `MATCH` `/data/police-rooms.json`: `2,144` B, SHA-256 `9ba8d373b738fcee5bb85fc97bd451f55d042d4056eea58004b0479cce10f45f`
  - `MATCH` `/api/query.php?exhibit=police-murders&meta=1`: `1,130` B, SHA-256 `3209bd87c399c0a9daa2f8f66432d09efea2eeeb8dfbb3fb6621d0771fa1bb3a`
  - `MATCH` `/api/query.php?exhibit=police-murders`: `7,966` B, SHA-256 `4fe94eb8811eaf10f7dbf90c3ce6dfa12910217c4ec79597ce740c2daf8d935a`

### Containment Check 3 — Standing cron list BEFORE vs AFTER: **PASS**
Exact character-for-character match (3 standing jobs, 0 temporary jobs; all temp crons 1A, 2A, 2P, 2Q, 2B, 3A, 4A, 5A, 5B deleted immediately after use):
1. `0 8 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'` (`Last run: 2026-12-21 02:00:01`)
2. `0 12 * * *` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_gaza.php --output-dir=$D/public_html/data>>cron-gaza.log 2>&1'` (`Last run: 2026-12-21 06:00:01`)
3. `30 14 * * 1` — `/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;/usr/bin/php scripts/pull_media.php --output-dir=$D/public_html/data>>cron-media.log 2>&1'` (`Last run: 2026-12-21 08:30:01`)

### No-break HTTP sweep (`https://test.justicedataviz.com`): **PASS**
- `200`: `/`, `/sources`, `/police-murders`, `/police-murders?view=plain`, `/police-murders/embed`, `/government-killings`, `/gaza`, `/media-mentions`, `/ice`, `/incarceration`, `/api/query.php?exhibit=police-murders`, `/owner-admin/`
- `404`: `/owner-admin/police`, `/does-not-exist`

### Cleanup proof
- `mv /home/u276695328/jdv-fit7e/pending/img /home/u276695328/jdv-police-photo-cache && rm -rf /home/u276695328/jdv-fit7e` → `CLEAN_OK`
- `ls -ld /home/u276695328/jdv-fit7e`: `No such file or directory`
- Preserved photo cache outside web root: `/home/u276695328/jdv-police-photo-cache` (`322,703,972` B, `3,245` files)

---

## 5. Criteria / pass test

- **Pass lines:** F1 PASS, F2 PASS, F3 PASS, F4 PASS, F6 PASS, F7 PASS; Containment Checks 1, 2, 3 PASS; no-break HTTP sweep PASS.
- **F5 (browser first rendered batch):** not run here (measured in walk issue `#86`).
- **Result:** **PASS** — no fallback triggered; full-range ruling holds for `#75`, `#77`, `#78`, and downstream Slice 7 work.

## 6. Ramifications

- **Tight F1 margin on `age_asc`:** All six F1 medians pass `≤ 400.00` ms, but `age_asc` stands at `391.16` ms (`8.84` ms margin) and individual F1 runs spiked to `514.03` ms (`date_desc_5`). Future growth in the MPV dataset (~1,100–1,200 rows/year) could push unfiltered `age_asc` / `date_asc` medians past `400` ms on the JSON-per-request reader within roughly 1–2 years without either indexing/caching or revisiting the MySQL projection fallback. No action is taken here; this proof passes the current full range.
- **Photo cache disk budget:** The `3,245` fetched photos take `307.75` MiB (`~99.4` KiB average per photo). Storing both the pending cache and the live copy yields `~633` MiB combined today (`~641` MiB with 2 generations), comfortably under the `2 GB` line and `181.35 GB` free on Cloud Startup. Even if 100% of the `7,137` URLs resolved in future, two copies would be `~1.4` GB — approaching `2 GB`, so future photo-growth checks should keep an eye on the two-copy footprint.
- **Preserved photo cache:** `/home/u276695328/jdv-police-photo-cache` sits outside all web roots (`404` verified) so the first production back-fill at `#83` can reuse the `3,245` already-fetched files without re-downloading them.
- **Carried red suite:** `police_rooms_check` was not modified or re-run here; its carried `count()` failure at `public/index.php:583` remains assigned to `#75` and `#80`.

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin` URL and `origin/main` pin `c97c7308bdf10f0f62ab54a79e6f664c34cc8607`; branch `slice-7/fit-proof`; 8/8 host code SHA-256 matches; host `/opt/alt/php83/usr/bin/php` version `8.3.38` & ini limits; real-source full build (F6: `962.776` s, `15,550` records, `712` weeks, `3,245`/`3,892` photos, `8,885,667` pull bytes); isolated pull approval (`5,996.68` ms, no-op DB callback); 47 isolated CLI timing runs covering `meta` × 5, F1 × 6 × 5, F2-last × 6, F2-combo × 6 (F1–F4, `0` excluded weeks, `jdv-query/2`); `meta_facets.json` integrity; disk usage (`du -sb`/`du -sk`) and `df -B1` + hPanel Cloud Startup quota BEFORE/AFTER (F7); HTTP `404` on 7 paths during and 3 paths after cleanup; BEFORE/AFTER host & HTTP exact hash match of the served store; 14-route no-break HTTP sweep; verbatim BEFORE/AFTER cron list equality; complete removal of `/home/u276695328/jdv-fit7e` and preservation of `/home/u276695328/jdv-police-photo-cache`.
- **Not checked / not run:** F5 browser first rendered batch timing (belongs to walk issue `#86`); mid-run photo-step resume on the host (Run 1 exited `0` in one cron job, so kill-and-resume was not triggered live on the host); web-FPM (`litespeed`) HTTP timing of the full 712-week store (proof store was intentionally never served); `police_rooms_check` (carried red cause belongs to `#75` / `#80`); anything on the live domain `justicedataviz.com` (never touched).
- **Assumptions / unverified:**
  - CLI `/opt/alt/php83/usr/bin/php` (`PHP 8.3.38`, `memory_limit=512M`, OPcache CLI defaults) approximates web-FPM (`PHP 8.3.38`) compute cost; web-FPM adds minor HTTP/LSAPI framing overhead while keeping persistent OPcache warm.
  - Because `df -B1 /home/u276695328` reflects a shared `/dev/sda4` filesystem, plan-level disk fit relies on hPanel's Cloud Startup Resources Usage widget (`200 GB` quota).
  - The 7B reference numbers (`1,143.9` s, `48.1` MB, `8,885,667` B, `712` weeks, `3,245`/`3,892`) match the host build's data counts identically (`8,885,667` B, `712` weeks, `3,245`/`3,892`), confirming the exact same upstream source snapshot (`0458c24595ae3554...`).
  - No host credential, password, token, or config value from `jdv-test-config.php` was read, printed, stored, or committed anywhere in this run.
