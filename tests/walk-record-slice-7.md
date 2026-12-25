# Slice 7Q — Pre-Walk and Owner Walk Record (Issue #86, Milestone 16)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (`"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-23` (`2026-12-22` CST)
- **Repo / Origin:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), fresh isolated clone
- **Verified `main` pin:** `221a13f1a1c168176be83226a33724d439531bd9` (merged `#85` WCAG fixes and guard re-baseline)
- **Branch:** `slice-7/owner-walk` (cut from `221a13f1a1c168176be83226a33724d439531bd9`)
- **Walk surface:** `https://test.justicedataviz.com` (test host only; never the live domain)
- **Start comment on `#86`:** https://github.com/cfornesa/justicedataviz/issues/86#issuecomment-7981421344
- **Status:** Automated pre-walk **complete**; record stands **ready for the owner's eight groups**. Issue `#86` remains **OPEN**.

> **Which tree the host serves:** `test.justicedataviz.com` serves the **Act 1 deploy tree** (the `#83` deploy, from `main` `c00bbe36` with its cache-bust). The `#85` WCAG fixes (`90dbfbc1` / `221a13f1`) are **NOT** on the host yet; they deploy at Act 2 after this walk and its fixes. Every pre-walk result below is read against the Act 1 tree. Where a check touches a surface `#85` changed in code, Section 2.5 records the host state verbatim with the line `fixed in code at 221a13f1; host proof at Act 2` — neither as a fresh finding nor as passed on the host.

---

## 1. Automated Pre-Walk Summary

| Check | Target / Limit | Measured Result | Verdict |
| --- | --- | --- | --- |
| **Routes & containment** | `22` public routes `200`; `7` signed-out admin/unknown `404`; `7` pending-store paths `404`; `/sources` lists all 6 slugs | `22/22` HTTP `200` (`0` PHP errors; `0` `<script>` on all 6 `?view=plain`); `7/7` HTTP `404`; `7/7` HTTP `404`; `6/6` slugs on `/sources` | **PASS** |
| **Full pull served** | `15,550` records, `712` weeks across Police surfaces | `police-rooms.json`: `712` / `15,550`; `meta=1`: `712` weeks, `165` months, `jdv-query/2`, facet sums `15,550` each; query API: `15,550` (`Batch 1 of 778`); `police-all-records.json`: `15,550`; `police-all-records.csv`: `15,550` data rows | **PASS** |
| **Parity controls** | Filters, 6 sorts, batches of 20, Plain View parity, plaque/dialogs/embed, `390×844` parity | TX `1,530` (`1/77`); combo `19` (`1/1`); zero-match `0`; Reset `15,550`; `6/6` sorts match API; Batch 1→2→1 `0` overlap; Plain View `20/20` exact order match (filtered & unfiltered, `0` `<script>`); plaque/single-dialog/embed OK; `390×844` parity OK | **PASS** |
| **F5 — Desktop (`1280×800`)** | First batch after `Show records` `≤ 2,000 ms` | Cold `renderMs` median **`651.3 ms`** (`639.6–682.8`); Warm median **`983.5 ms`** (`774.9–1,199.9`); `photosMs` Cold median `1,264.2 ms` / Warm `1,016.4 ms` | **PASS** |
| **F5 — Phone (`390×844`)** | First batch after `Show records` `≤ 3,000 ms` | Cold `renderMs` median **`661.7 ms`** (`639.4–873.2`); Warm median **`770.4 ms`** (`624.3–1,056.8`); `photosMs` Cold median `1,292.8 ms` / Warm `1,188.0 ms` | **PASS** |
| **No-photo bare load** | `0` photo requests before `Show records` | Desktop `1280×800`: **`0`** `/data/img/police/`, **`0`** `/assets/img/profile/`, **`0`** external images, **`0`** record queries before Show (`3` cached `.jpg`, `2` profile `.svg`, `0` external after Show). Phone `390×844`: identical **`0`** before Show (`3` cached `.jpg`, `2` profile `.svg`, `0` external after Show) | **PASS** |
| **Standing cron entries** | Must not break (Slice 6 state) | Not read or modified (no host/hPanel access in this pre-walk; Slice 7Q is read-only over HTTP) | **not run** |
| **Signed-in admin actions** | Must not break (Slice 6 state) | Not exercised (no admin sign-in or mutation in pre-walk; covered by Owner Group 7) | **not run** |
| **Live domain (`justicedataviz.com`)** | Guardrail: never touch | Not touched | **not run** |

*Non-`#85` pre-walk observations (non-blocking, recorded with numbers in Section 2.6):*
1. `Download data` dialog displays `size unavailable` for all-records files even though `HEAD /data/police-all-records.{json,csv}` return HTTP `200`.
2. Cold fresh-profile Chrome loads encounter Hostinger `hcdn`'s initial HTTP `403` auto-proceed browser check (~`3.1–3.3 s` before the `200` document arrives; `bareWaitMs` `3,766–4,028 ms` cold vs `512–589 ms` warm).
3. `/favicon.ico` returns HTTP `404` (network log entry on fresh loads).
4. Host `status-police-murders.json` keeps the page notice reading `"Source data is stale. Last good: 2026-12-23T00:36:25Z"`.

---

## 2. Detailed Pre-Walk Evidence

### 2.1 Routes, Containment, and Full-Pull Parity

**Method:** Standalone Node.js `v24.15.0` `fetch` script against `https://test.justicedataviz.com` (`2026-12-23T05:56:53Z`).

**22 Public / Signed-Out Routes (`22/22` HTTP `200`, `0` PHP errors):**

| Path | Status | Content-Type | Bytes | `<script>` count |
| --- | ---: | --- | ---: | ---: |
| `/` | `200` | `text/html; charset=utf-8` | `6,623` | — |
| `/sources` | `200` | `text/html; charset=utf-8` | `10,745` | — |
| `/api/query.php?exhibit=police-murders` | `200` | `application/json; charset=utf-8` | `9,197` | — |
| `/owner-admin/` | `200` | `text/html; charset=utf-8` | `746` | — |
| `/police-murders` | `200` | `text/html; charset=utf-8` | `39,849` | — |
| `/police-murders?view=plain` | `200` | `text/html; charset=utf-8` | `94,369` | `0` |
| `/police-murders/embed` | `200` | `text/html; charset=utf-8` | `39,230` | — |
| `/government-killings` | `200` | `text/html; charset=utf-8` | `3,259` | — |
| `/government-killings?view=plain` | `200` | `text/html; charset=utf-8` | `3,194` | `0` |
| `/government-killings/embed` | `200` | `text/html; charset=utf-8` | `2,451` | — |
| `/gaza` | `200` | `text/html; charset=utf-8` | `2,932` | — |
| `/gaza?view=plain` | `200` | `text/html; charset=utf-8` | `2,933` | `0` |
| `/gaza/embed` | `200` | `text/html; charset=utf-8` | `2,164` | — |
| `/media-mentions` | `200` | `text/html; charset=utf-8` | `2,960` | — |
| `/media-mentions?view=plain` | `200` | `text/html; charset=utf-8` | `2,735` | `0` |
| `/media-mentions/embed` | `200` | `text/html; charset=utf-8` | `2,190` | — |
| `/ice` | `200` | `text/html; charset=utf-8` | `3,106` | — |
| `/ice?view=plain` | `200` | `text/html; charset=utf-8` | `2,953` | `0` |
| `/ice/embed` | `200` | `text/html; charset=utf-8` | `2,324` | — |
| `/incarceration` | `200` | `text/html; charset=utf-8` | `3,174` | — |
| `/incarceration?view=plain` | `200` | `text/html; charset=utf-8` | `3,040` | `0` |
| `/incarceration/embed` | `200` | `text/html; charset=utf-8` | `2,378` | — |

- **`/sources` slug check:** `6/6` present (`police-murders`, `government-killings`, `gaza`, `media-mentions`, `ice`, `incarceration`).
- **Signed-out admin & unknown paths (`7/7` HTTP `404`):** `/owner-admin/?v=cards` (`404`, `1,060` B), `/owner-admin/?v=pending` (`404`, `1,060` B), `/owner-admin/?v=edit` (`404`, `1,060` B), `/owner-admin/?v=edit&slug=police-murders` (`404`, `1,060` B), `/owner-admin/?v=log` (`404`, `1,060` B), `/owner-admin/police` (`404`, `1,022` B), `/does-not-exist` (`404`, `1,063` B).
- **Pending-store containment (`7/7` HTTP `404`):** `/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`, `/var/pending/police/pulls/pull-0458c24595ae3554/index.json`, `/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`, `/jdv-test/var/pending/police/withholds.json`, `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`, `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg` (all `404`, `1,022` B).

**Full-Pull Parity (`15,550` records, `712` weeks):**

| Surface | Status | Bytes | Key Read |
| --- | ---: | ---: | --- |
| `/data/police-rooms.json` | `200` | `385,251` | `schema: jdv-data/1`, `totals: { rooms: 712, records: 15550 }`, `sum(records[].count) = 15550`, `coverage: 2012-12-31..2026-08-23`, `updated_at: 2026-12-23T01:34:47Z` |
| `/api/query.php?exhibit=police-murders&meta=1` | `200` | `14,357` | `schema: jdv-query/2`, `712` weeks, `165` months, `source_max_date: 2026-08-18`, `pulled_at: 2026-12-23T00:36:25Z`, `store_version: 54aeae47d180`, `excluded_weeks: []`, `age_min: 1`, `age_max: 107`, `age_missing: 780`; facet sums: race `15,550` (`9` buckets), gender `15,550` (`9` buckets), state `15,550` (`51` buckets) |
| `/api/query.php?exhibit=police-murders` | `200` | `9,197` | `schema: jdv-query/2`, `match_count: 15550`, `period_count: 15550`, `batch: { number: 1, size: 20, count: 20, total: 778, first: 1, last: 20 }` |
| `/data/police-all-records.json` | `200` | `8,269,139` | `application/json`, `15,550` records |
| `/data/police-all-records.csv` | `200` | `2,987,043` | `text/plain`, `15,551` total rows (`1` header + `15,550` data rows, RFC 4180-parsed) |

---

### 2.2 Parity Controls, Plain View, Plaque, Dialogs, and Embed

**Method:** Headless `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome` driven via Chrome DevTools Protocol (CDP, SwiftShader WebGL enabled; `fallback: false` on loaded room), Desktop `1280×800` (`deviceScaleFactor: 1`) and Phone `390×844` (`deviceScaleFactor: 2`, `mobile: true`, touch enabled). Console errors: `0`; uncaught exceptions: `0`.

- **Arrive & Show gate (`1280×800`):** Filters render first; `batchnav.hidden = true`; `objectCount = 0`; button reads `"Show 15550 records"`. Clicking Show loads `"15550 matches of 15550 approved records"`, `"Batch 1 of 778"`, `objectCount = 20`, `Previous` disabled, `Next` enabled.
- **Named filters (`1280×800`):**
  - `State = TX`: dropdown opens (`aria-expanded="true"`), button updates to `"State (1)"`, `"1530 matches of 15550 approved records"`, `"Batch 1 of 77"` (exact match to API `1,530`).
  - Combined (`from=2020-01-01`, `to=2020-12-31`, `Race = Black`, `Gender = Male`, `State = TX`, `age_min = 20`, `age_max = 40`): `"19 matches of 15550 approved records"`, `"Batch 1 of 1"`, first record `Isaac Frazier` (`2020-12-25`, age `31`, ref `2020-12-21:4`) — exact match to API.
  - Zero-match (`age_max = 100` then `age_min = 99` within combined filter): `"0 matches of 15550 approved records"`, notice `"No approved records match these filters. Try fewer filters or a wider period."`, `objectCount = 0`, `0` errors. *(Note: setting `age_min = 99` before raising `age_max` triggers the UI's intentional auto-swap `40..99`, yielding `7` matches; re-verified cleanly with `age_max = 100` then `age_min = 99`.)*
  - `Reset`: restores `"15550 matches of 15550 approved records"`, `"Batch 1 of 778"`, button `"State"`, dates `2012-12-31` to `2026-08-23`, age inputs empty, sort `date_desc`.
- **Visitor sort list (`6/6` options match API `records[0]` exactly):**
  - `date_desc`: `Withheld/Unknown` (`2026-08-18`, `2026-08-17:1`)
  - `date_asc`: `Abel Gurrola` (`2013-01-01`, age `26`, `2012-12-31:21`)
  - `name_asc`: `A'Donte Washington` (`2015-02-23`, age `16`, `2015-02-23:22`)
  - `name_desc`: `Zyon Romeir Wyche` (`2020-04-09`, age `19`, `2020-04-06:18`)
  - `age_asc`: `Kohen Wiley` (`2026-06-14`, age `1`, `2026-06-08:2`)
  - `age_desc`: `Monroe Isadore` (`2013-09-07`, age `107`, `2013-09-02:6`)
- **Batches of 20:** `date_desc` Batch 1 (`20` records) → `Next` → `Batch 2 of 778` (`20` records, exact match to API `batch=2`, **`0` overlapping refs** with Batch 1, `Previous` and `Next` both enabled) → `Previous` → `Batch 1 of 778` (same `20` refs restored, `Previous` disabled).
- **Plain View parity:**
  - Filtered/sorted link from interactive page (`TX` + `name_asc`): `https://test.justicedataviz.com/police-murders?state%5B%5D=TX&sort=name_asc&view=plain` (`0` `<script>` tags, `1,530` matches, `20` rows, **20/20 exact order match** to API starting with `Aaliyah Anders`, `Aaron Carillo`, `Aaron Chase Sparks`; `20` story links; return link `"Interactive view"` present).
  - Unfiltered (`/police-murders?view=plain`): `0` `<script>` tags, `15,550` matches, `20` rows, **20/20 exact order match** to API `date_desc` Batch 1 (`Withheld/Unknown`, `Withheld/Unknown`, `Jose Osornio`, ...); `20` story links.
  - Invalid room (`/police-murders?view=plain&room=1999-01-01`): displays `"This room is not approved or does not exist"` (`role` attribute missing — see Section 2.5).
- **Focus Plaque, Single-Dialog Rule, Movement & Embed:**
  - Focus Plaque (`View record full size` button): opens `Record details` dialog (`Withheld/Unknown`, `Age` / `Date of incident` shown, explicit `"Source holds no date of birth"` note); `Next` ×2 reaches `Jose Osornio` (`hasStoryHref: true`); `Previous` steps back to `Withheld/Unknown`; `Escape` closes (`0` open).
  - Single-dialog rule: `Download data` (`1` open) → click `Info card` pill → `Download data` closes, `About this exhibit` opens (`1` open) → `Escape` (`0` open). `Help` → `How to use this room` (`1` open) → `Escape` (`0` open).
  - Movement/zoom/fullscreen controls present (`Move forward`, `Reset view`, `Expand view`), `0` JS errors on click (note `pointerdown` behavior in Section 2.5).
  - `/police-murders/embed`: `1280×800` (`objectCount: 20`, `headerCount: 0`, `footer` present with credit, `Updated: 2026-12-23 01:34 UTC`, `View full exhibit ↗`, `canvasCoversFooter: false`, `0` console errors); `840×630` (`objectCount: 20`, `footer` present in DOM, `canvasCoversFooter: true` — see Section 2.5).
- **Phone width (`390×844`) parity spot check:** `Show` → `15,550` (`Batch 1 of 778`, `objectCount: 20`); `TX` → `1,530` (`Batch 1 of 77`); `name_asc` → `Aaliyah Anders` (`2023-12-25:15`, exact API match); `Next` → `Batch 2 of 77`; `Reset` → `15,550` (`Batch 1 of 778`); `scrollWidth: 390 === innerWidth: 390`; `0` console errors / exceptions. *(Emulated browser proxy only — real physical-device judgment is Owner Group 8.)*

---

### 2.3 F5 Timing — First Batch After `Show records`

**Method:** Headless Google Chrome (`SwiftShader WebGL`), `3` cold-profile runs (fresh empty `--user-data-dir` per run) and `3` warm-profile runs (primed profile reused after batch-1 load) at both `1280×800` and `390×844` (`12` measured runs total). In-page `performance.now()` starts at `btn.click()` on `[data-pm-show]`; `renderMs` stops 2 `requestAnimationFrame` ticks after `objectCount === 20` and `[data-pm-batch]` equals `"Batch 1 of 778"`; `photosMs` stops 2 `rAF` ticks after all requested images finish loading (`3` cached `.jpg`); `apiMs` reads the `/api/query.php` batch-1 `PerformanceResourceTiming.duration`.

**Thresholds:** Desktop `1280×800` `≤ 2,000 ms`; Phone `390×844` `≤ 3,000 ms`.

| Viewport | Profile | Metric | Run 1 | Run 2 | Run 3 | Min / **Median** / Max | Limit | Result |
| --- | --- | --- | ---: | ---: | ---: | --- | ---: | --- |
| `1280×800` | Cold | `renderMs` | `651.3` | `682.8` | `639.6` | `639.6` / **`651.3`** / `682.8` ms | `≤ 2,000 ms` | **PASS** |
| `1280×800` | Cold | `photosMs` | `1,273.4` | `1,264.2` | `1,202.8` | `1,202.8` / **`1,264.2`** / `1,273.4` ms | `≤ 2,000 ms` | **PASS** |
| `1280×800` | Cold | `apiMs` | `402.5` | `426.5` | `382.9` | `382.9` / `402.5` / `426.5` ms | — | info |
| `1280×800` | Warm | `renderMs` | `774.9` | `983.5` | `1,199.9` | `774.9` / **`983.5`** / `1,199.9` ms | `≤ 2,000 ms` | **PASS** |
| `1280×800` | Warm | `photosMs` | `941.6` | `1,016.4` | `1,217.3` | `941.6` / **`1,016.4`** / `1,217.3` ms | `≤ 2,000 ms` | **PASS** |
| `1280×800` | Warm | `apiMs` | `385.6` | `401.1` | `371.1` | `371.1` / `385.6` / `401.1` ms | — | info |
| `390×844` | Cold | `renderMs` | `661.7` | `873.2` | `639.4` | `639.4` / **`661.7`** / `873.2` ms | `≤ 3,000 ms` | **PASS** |
| `390×844` | Cold | `photosMs` | `1,292.8` | `1,252.8` | `1,355.4` | `1,252.8` / **`1,292.8`** / `1,355.4` ms | `≤ 3,000 ms` | **PASS** |
| `390×844` | Cold | `apiMs` | `424.2` | `374.5` | `398.0` | `374.5` / `398.0` / `424.2` ms | — | info |
| `390×844` | Warm | `renderMs` | `1,056.8` | `624.3` | `770.4` | `624.3` / **`770.4`** / `1,056.8` ms | `≤ 3,000 ms` | **PASS** |
| `390×844` | Warm | `photosMs` | `1,139.0` | `1,188.0` | `1,405.3` | `1,139.0` / **`1,188.0`** / `1,405.3` ms | `≤ 3,000 ms` | **PASS** |
| `390×844` | Warm | `apiMs` | `398.2` | `382.9` | `449.1` | `382.9` / `398.2` / `449.1` ms | — | info |

- All `12/12` runs loaded `imagesRequested: 3, imagesLoaded: 3, imagesFailed: 0` with `fallback: false`.
- *Pre-click bare-load wait (separate from F5 post-Show):* Cold runs saw `1` initial Hostinger `hcdn` HTTP `403` browser check (`bareWaitMs`: `3,865–3,917 ms` desktop, `3,766–3,775 ms` phone). Warm runs saw `0` `403` responses (`bareWaitMs`: `512–586 ms` desktop, `526–589 ms` phone).

---

### 2.4 No-Photo Bare Load

**Method:** CDP `Network.requestWillBeSent` / `Network.responseReceived` log on a fresh Chrome profile at `https://test.justicedataviz.com/police-murders`. Held `2,000 ms` idle after the bare page reached `Show 15550 records` before clicking Show, then settled `1,500 ms` after Batch 1 rendered.

| Viewport | Phase | `/data/img/police/*` | `/assets/img/profile/*` | External Images | Non-`meta` `/api/query.php` | `objectCount` |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| `1280×800` | **Before Show** (`26` total reqs) | **`0`** | **`0`** | **`0`** | **`0`** | `0` |
| `1280×800` | **After Show** (`+6` new reqs) | `3` (all `200` `image/webp`) | `2` (all `200` `image/svg+xml`) | **`0`** | `1` (`200`) | `20` |
| `390×844` | **Before Show** (`26` total reqs) | **`0`** | **`0`** | **`0`** | **`0`** | `0` |
| `390×844` | **After Show** (`+6` new reqs) | `3` (all `200` `image/webp`) | `2` (all `200` `image/svg+xml`) | **`0`** | `1` (`200`) | `20` |

Post-Show files requested (identical at both widths):
- `/data/img/police/c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg` (`200`, `image/webp`)
- `/data/img/police/9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg` (`200`, `image/webp`)
- `/data/img/police/5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg` (`200`, `image/webp`)
- `/assets/img/profile/female.svg` (`200`, `image/svg+xml`)
- `/assets/img/profile/male.svg` (`200`, `image/svg+xml`)

Zero external photo requests, zero console errors, zero uncaught exceptions.

---

### 2.5 Surfaces Changed by `#85` Observed on the Act 1 Host

Per the host-tree note at the top, none of the rows below is a fresh finding and none is recorded as passed on the host. Each reflects the Act 1 tree currently served on `test.justicedataviz.com`:

| Observed on Act 1 Host | Status |
| --- | --- |
| `<select data-pm-sort>` lacks a programmatic `<label>` | fixed in code at 221a13f1; host proof at Act 2 |
| `Age` inputs labelled bare `"From"` / `"To"` | fixed in code at 221a13f1; host proof at Act 2 |
| No `.skip-link` on `/police-murders` | fixed in code at 221a13f1; host proof at Act 2 |
| `Download data` dialog header overlaps top-right `Help` button (`1280×800`: hdr `[838,1120,1252,1193]` vs Help `[1209,1109,1253,1153]`; `954×800`: hdr `[512,1492,926,1565]` vs Help `[883,1481,927,1525]`) | fixed in code at 221a13f1; host proof at Act 2 |
| `Read news story` button renders `rgb(224, 90, 71)` (`#e05a47`) | fixed in code at 221a13f1; host proof at Act 2 |
| Default profile SVG `alt` reads `"Default image. No photo is shown for this person."` (duplicates visible note) | fixed in code at 221a13f1; host proof at Act 2 |
| Movement cluster (`Move forward`) changes camera position on `pointerdown` without hold delay/drag-cancel | fixed in code at 221a13f1; host proof at Act 2 |
| Plain View renders duplicate `aria-label="Record batches"` on both `<nav>` landmarks | fixed in code at 221a13f1; host proof at Act 2 |
| Plain View invalid-room message (`?view=plain&room=1999-01-01`) uses plain `<p>` with no `role="alert"` | fixed in code at 221a13f1; host proof at Act 2 |
| `/police-murders/embed` has no `<h1>` and at `840×630` `<canvas>` covers `.embed-footer` (`hitFooterCenter = CANVAS`) | fixed in code at 221a13f1; host proof at Act 2 |
| Inconsistent link labels: `"Plain view"` vs `"Plain view (no JavaScript)"` and `"Interactive view"` vs `"View full exhibit ↗"` | fixed in code at 221a13f1; host proof at Act 2 |

---

### 2.6 Pre-Walk Findings (Outside `#85`)

**Blocking findings:** **None.** Every route answers (`22/22`, `7/7`, `7/7`), the full pull serves (`15,550` / `712`), parity controls hold, all F5 runs pass both lines (`651.3` / `983.5 ms` ≤ `2,000 ms` desktop; `661.7` / `770.4 ms` ≤ `3,000 ms` phone), and the bare page makes `0` photo requests before Show.

**Non-blocking observations carried for owner/Muse visibility:**
1. **`Download data` displays `size unavailable` for all-records files:** Both `HEAD /data/police-all-records.json` and `HEAD /data/police-all-records.csv` returned HTTP `200` with `failed: false` inside the CDP network tracker, yet the dialog showed `size unavailable` (observed in `#83` Step 7 as well).
2. **Cold-profile `hcdn` `403` retry before bare load:** Every brand-new empty Chrome profile receives one initial HTTP `403` browser-check document response on `/police-murders` that auto-proceeds (~`3.1–3.3 s`; `bareWaitMs` `3,766–4,028 ms` cold vs `512–589 ms` warm). Not a fault in app F5 timing, which measures post-Show load.
3. **`/favicon.ico` returns HTTP `404`:** Network log entry on fresh loads (unchanged since Slice 5).
4. **Stale-status notice on host:** `status-police-murders.json` causes `#pm-notice` to display `"Source data is stale. Last good: 2026-12-23T00:36:25Z"` on every query (existing host status state).

---

## 3. Owner Walk Groups (Verdicts Folded)

- **Verdict fold continuation date:** `2026-12-25` (rebased onto `main` `000f60e0aea67f0fa84047229e69e56b383b88df`)
- **Owner's verdicts (`#86` comment `8060137248`, Fri Dec 25, 2026, 01:47 CT — https://github.com/cfornesa/justicedataviz/issues/86#issuecomment-8060137248):**
  > "J1-J6 pass. Just that choosing a race on J6 did not properly update the record numbers, neither did choosing a specific timeline. This indicates underlying issue with the count of records for certain filters or after the initial load."
- **Muse browser pass — mechanical half (`#86` comment `7981762687`, Dec 23, 2026 ~00:05 CT — https://github.com/cfornesa/justicedataviz/issues/86#issuecomment-7981762687):** read-only pass on `https://test.justicedataviz.com` enumerating the six open owner judgments mapped from the eight groups — **J1:** Group 2 button label; **J2:** Groups 2 and 3 display lag; **J3:** Group 4 movement feel and name readability; **J4:** Group 5 likeness read; **J5:** Group 7 signed-in approval; **J6:** Group 8 real phone.
- **Finding verification and disposition:** `#86` comment `8060256666` (https://github.com/cfornesa/justicedataviz/issues/86#issuecomment-8060256666) and Issue `#93` (Slice 7T, Milestone 16, merged to `main` at `000f60e0aea67f0fa84047229e69e56b383b88df`, `#93` comment `8060732028`, closed by Muse as `completed` at `#93` comment `8060746915`).

All pre-walk sections above (header metadata, Act 1 tree note, Section 1, and Section 2 including the 11 rows marked `fixed in code at 221a13f1; host proof at Act 2`) stand unchanged.

| Group | Page | Look for | Pass sign | Fail sign | Verdict | Owner notes |
| --- | --- | --- | --- | --- | --- | --- |
| 1 Arrive | `/police-murders` | filters first | you know what to do without help | a room or week appears first | **PASS** | Muse mechanical pass (`7981762687`); accepted in full walk acceptance (`8060137248`: `"J1-J6 pass."`). |
| 2 Filter and sort | same | dates, State, sort, Reset | counts right at once; Reset clears all | lag, stuck filter | **PASS** | Muse exercised (`7981762687`, button label & display lag reserved); owner J1 & J2 Pass (`8060137248`). Pre-Show count-display staleness fixed in `#93` (`000f60e0`). |
| 3 Pages | same | 20 at a time, top controls | batch moves, order holds | repeats or gaps | **PASS** | Muse mechanical pass (`7981762687`, batch indicator lag noted); owner J2 Pass (`8060137248`). |
| 4 Move | same | cross, turn, zoom, fullscreen | manageable, view large enough | controls hidden or confusing; wrong icons | **PASS** | Muse exercised (`7981762687`, feel & name readability reserved); owner J3 Pass (`8060137248`). Settles `#78`. |
| 5 Records | same | Previous/Next, default images, labels | people read as people | image reads as a likeness | **PASS** | Muse exercised (`7981762687`, likeness read reserved); owner J4 Pass (`8060137248`). |
| 6 Without the room | `?view=plain`, `/sources` | same records, news links, link back | same order | missing link or record | **PASS** | Muse mechanical pass (`7981762687`); accepted in full walk acceptance (`8060137248`: `"J1-J6 pass."`). |
| 7 Approval | `/owner-admin/` | pull summary, withhold | you can judge and withhold | you cannot tell what you approve | **PASS** | Muse not exercised — signed-out `404` by design (`7981762687`); owner J5 Pass (`8060137248`). |
| 8 **Phone (real device)** | `/police-murders` | groups 1 to 6 on your phone | usable one-handed | cut off, unreachable, slow | **PASS (one finding → `#93` closed)** | Muse not run (`7981762687`); owner J6 Pass on real phone (`8060137248`). Finding verified display-only (`8060256666`), fixed in `#93` (`000f60e0`). Settles `#76`. |

### Group 1 — Arrive
- **Page:** `/police-murders`
- **Verdict:** **PASS**
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Exercised. Filters first, `"Show 15550 records"`, no room or week before the control. Mechanical pass.
- **Owner judgment / notes:** Accepted as part of the owner's full eight-group walk acceptance (`8060137248`: `"J1-J6 pass."`; no open owner judgment item remained after Muse's mechanical pass).

### Group 2 — Filter and sort
- **Page:** `/police-murders`
- **Verdict:** **PASS** (J1 Pass, J2 Pass)
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`; `#86` comment `8060256666`; `#93`
- **Muse browser pass (mechanical half):** Exercised, with two observations: (a) with State TX set, the header reads `"1530 matches of 15550"` while the Show records button still reads `"Show 15550 records"` (the click itself serves the right set: Batch 1 of 77, names sorted A–Z); (b) Reset clears the URL and sort at once, while the displayed count and room lag before refreshing to 15,550 / Batch 1 of 778. The end state is correct in both cases.
- **Owner judgment / notes:** J1 (button label) **Pass** and J2 (display lag across Groups 2 and 3) **Pass** — owner words (`8060137248`): `"J1-J6 pass."` Note: the pre-Show count-display staleness raised on J6/Group 8 also affects Group 2 filter count displays and is resolved in `#93` (merged to `main` at `000f60e0aea67f0fa84047229e69e56b383b88df`, closed by Muse as completed; host proof at `#83` Act 2 redeploy).

### Group 3 — Pages
- **Page:** `/police-murders`
- **Verdict:** **PASS** (J2 Pass)
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Exercised and passed mechanically. Batch size 20; Next and Previous move correctly; no name repeats between batches 1 and 2. The batch indicator lags the URL in the same way as Group 2 (reserved to the owner as J2).
- **Owner judgment / notes:** J2 (Groups 2 and 3 display lag) **Pass** — owner words (`8060137248`): `"J1-J6 pass."`

### Group 4 — Move
- **Page:** `/police-murders`
- **Verdict:** **PASS** (J3 Pass)
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Exercised. Cross, turn controls, zoom slider, Reset view, and Expand view all respond; controls stay visible. Name labels render as small text on plaques at reset view. Movement feel and name readability were reserved to the owner (J3).
- **Owner judgment / notes:** J3 (movement feel and name readability at reset view) **Pass** — owner words (`8060137248`): `"J1-J6 pass."` Settles the carried judgment from `#78`.

### Group 5 — Records
- **Page:** `/police-murders`
- **Verdict:** **PASS** (J4 Pass)
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Exercised. Record dialog opens, Previous and Next step correctly (records 10 and 11 of 15550), the default image carries its exact label (`"Default image. No photo is shown for this person."`), and withheld names read `"Withheld/Unknown"`. Whether people read as people (likeness read) was reserved to the owner (J4).
- **Owner judgment / notes:** J4 (likeness read / people read as people) **Pass** — owner words (`8060137248`): `"J1-J6 pass."`

### Group 6 — Without the room
- **Page:** `/police-murders?view=plain`, `/sources`
- **Verdict:** **PASS**
- **Date:** `2026-12-25` (Muse browser pass `2026-12-23`)
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Exercised. Plain View lists the same records with a news link on every row and links back to the interactive view both ways; `/sources` lists the exhibit at 15,550 records and 712 weeks. Mechanical pass.
- **Owner judgment / notes:** Accepted as part of the owner's full eight-group walk acceptance (`8060137248`: `"J1-J6 pass."`; no open owner judgment item remained after Muse's mechanical pass).

### Group 7 — Approval
- **Page:** `/owner-admin/`
- **Verdict:** **PASS** (J5 Pass)
- **Date:** `2026-12-25`
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`
- **Muse browser pass (mechanical half):** Not exercised. `/owner-admin/` returns the site `404` when signed out, which is the standing design; the group required the owner signed in.
- **Owner judgment / notes:** J5 (signed-in approval) **Pass** — owner words (`8060137248`): `"J1-J6 pass."`

### Group 8 — Phone (real device)
- **Page:** `/police-murders`
- **Verdict:** **PASS (with one finding, resolved in `#93`)** (J6 Pass)
- **Date:** `2026-12-25`
- **Sources:** `#86` comment `7981762687`; `#86` comment `8060137248`; `#86` comment `8060256666`; `#93`
- **Muse browser pass (mechanical half):** Not run by Muse (owner-only, real device).
- **Owner judgment / notes:** J6 (real phone) **Pass** — owner words (`8060137248`): `"J1-J6 pass. Just that choosing a race on J6 did not properly update the record numbers, neither did choosing a specific timeline. This indicates underlying issue with the count of records for certain filters or after the initial load."` Settles the carried judgment from `#76`. See Walk Finding and Disposition below.

### Walk Finding and Disposition

- **Finding (owner's words, `#86` comment `8060137248`, Fri Dec 25, 2026, 01:47 CT):**
  > "J1-J6 pass. Just that choosing a race on J6 did not properly update the record numbers, neither did choosing a specific timeline. This indicates underlying issue with the count of records for certain filters or after the initial load."
- **Test-host verification (`#86` comment `8060256666`, Dec 25, 2026, 01:47–01:52 CT, Muse):** Reproduced as **display-only**; the server counts are correct (checked via server-rendered Plain View and query endpoint):
  - **Race = Black alone:** before Show, header still read the full pull, button still read `"Show 15550 records"`, and no matches line appeared. After Show: `"3905 matches of 15550 approved records"`, Batch 1 of 196 (Count Wall first line stayed `"This period: 15550"`). Plain View agreed: **`3,905`**.
  - **Date range `2020-01-01` to `2020-12-31` alone:** same pre-Show staleness. After Show: `"1161 matches of 15550 approved records"`, Batch 1 of 59. Plain View agreed: **`1,161`**.
  - The pull summary line describes the whole pull (dates and pull date) and is not part of the fault.
- **Disposition:** Filed as **Issue `#93`** (Slice 7T, Milestone 16, branch `slice-7/count-display-fix`), built and proven locally at both phone (`390×844`) and desktop (`1280×800`) widths (pre-Show counts: Black **`3,905`**, year 2020 **`1,161`**, TX **`1,530`**, combined **`19`**, Reset **`15,550`**, zero photo requests on bare load), merged to `main` by plain fast-forward (with one-line guard commit on `tests/police_rooms_check.php` line 266) at **`000f60e0aea67f0fa84047229e69e56b383b88df`** (`000f60e0`, `#93` comment `8060732028`), and closed by Muse as **`completed`** (`#93` comment `8060746915`, `2026-12-25T08:16:04Z`). **Host proof lands at the `#83` Act 2 redeploy** (alongside the `#85` WCAG fixes).

---

## 4. Carried Judgments (Settled)

- **Phone behaviour (carried from `#76`, unverified since that build — settled by Group 8):**
  - **Verdict:** **Settled — PASS**
  - **Notes:** Settled by Group 8 (J6) on the owner's real phone (`#86` comment `8060137248`, `2026-12-25`: `"J1-J6 pass. Just that choosing a race on J6 did not properly update the record numbers, neither did choosing a specific timeline. This indicates underlying issue with the count of records for certain filters or after the initial load."`). The one finding raised on J6 was verified display-only (`8060256666`), fixed in `#93`, merged to `main` at `000f60e0aea67f0fa84047229e69e56b383b88df`, and closed by Muse as completed; host proof lands at the `#83` Act 2 redeploy.
- **Name readability at reset view (carried from `#78` — settled by Groups 4 and 5):**
  - **Verdict:** **Settled — PASS**
  - **Notes:** Settled inside Group 4 (J3: movement feel and name readability, reserved by Muse at `#86` comment `7981762687` and passed by the owner at `#86` comment `8060137248`, `2026-12-25`: `"J1-J6 pass."`).

---

## 5. Checked / Not Checked / Assumptions or Unverified

### Pre-Walk Record (`2026-12-23`, unchanged)

- **Checked:** Fresh clone of `cfornesa/justicedataviz`, `origin` URL `https://github.com/cfornesa/justicedataviz.git`, `main` pin `221a13f1a1c168176be83226a33724d439531bd9`, branch `slice-7/owner-walk`; `22/22` public/signed-out routes HTTP `200` (`0` PHP errors, `0` `<script>` on all 6 Plain Views, `6/6` slugs on `/sources`); `7/7` signed-out admin/unknown HTTP `404`; `7/7` pending-store HTTP `404`; full-pull parity (`15,550` records, `712` weeks) across `police-rooms.json`, `meta=1`, query API, `police-all-records.json`, and `police-all-records.csv`; headless Chrome CDP checks at `1280×800` and `390×844` for no-photo bare load, F5 timing (`3` cold + `3` warm per width), named filters (TX, combined, zero-match, Reset), all `6` sorts, Batch `1→2→1` (`0` overlap), Plain View parity (`20/20` order match filtered & unfiltered), invalid room message, Focus Plaque, single-dialog rule, movement/zoom/fullscreen button presence, embed (`1280×800` and `840×630`), and `390×844` parity spot check.
- **Not checked / not run (at pre-walk time):**
  - Physical phone hardware (**Owner Group 8**; remains UNVERIFIED until run).
  - Spoken screen-reader (VoiceOver) check (outside pre-walk; carried from `#85` to `#86`/`#87`).
  - Signed-in `/owner-admin/` approval & withhold screens (**Owner Group 7**; no admin sign-in or mutation performed in pre-walk).
  - Standing host cron entries (no host/hPanel access in this read-only pre-walk).
  - Live domain `justicedataviz.com` (never touched — guardrail).
  - Act 2 host proof of `#85` WCAG fixes (not deployed on the host yet; Section 2.5 tracks each observed surface).
- **Assumptions / unverified (at pre-walk time):**
  - Emulated `390×844` Chrome serves as a pre-walk layout and timing proxy only and does not replace Owner Group 8 on a real phone.
  - Zero code, host, database, cron, config, or secret files were read, modified, or committed. Only `tests/walk-record-slice-7.md` is added on `slice-7/owner-walk`.

### Verdict Fold Continuation (`2026-12-25`)

- **Checked:** Remote tips verified by `git ls-remote` (`main` `000f60e0aea67f0fa84047229e69e56b383b88df`, `slice-7/owner-walk` `79716e67c457be1232437a3c921666c202c1ca05`); clean rebase of `slice-7/owner-walk` onto `000f60e0aea67f0fa84047229e69e56b383b88df`; direct GitHub API read of `#86` comments `7981762687`, `8060137248`, `8060256666` and closed issue `#93` (`8060732028`, `8060746915`); byte-stability check of pre-walk sections (`## 1`, `## 2`, Act 1 tree note, 11 `#85` rows); full read-back of finished `tests/walk-record-slice-7.md`; one-file diff check against `main`.
- **Not checked / not run (after fold):**
  - Spoken screen-reader (VoiceOver) check (carried to `#87`).
  - Standing host cron entries (no host/hPanel access in `#86`).
  - Live domain `justicedataviz.com` (never touched — guardrail).
  - Act 2 host proof of `#85` WCAG fixes and `#93` count-display fix (both land at the `#83` Act 2 redeploy).
  - *(Owner Group 7 signed-in approval and Owner Group 8 physical-phone run are now **settled — PASS** via `8060137248`.)*
- **Assumptions / provenance:**
  - The J1–J6 labels in comment `8060137248` correspond 1:1 to the six open owner judgments listed at the end of comment `7981762687` (J1: Group 2 button label; J2: Groups 2 & 3 display lag; J3: Group 4 movement feel and name readability; J4: Group 5 likeness read; J5: Group 7 signed-in approval; J6: Group 8 real phone). Groups 1 and 6 passed mechanically in `7981762687` with no open owner judgment items and are accepted under the owner's full walk acceptance at `8060137248`.
  - Zero code, host, database, cron, config, or secret files were touched; only `tests/walk-record-slice-7.md` changes on `slice-7/owner-walk`.
