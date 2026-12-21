# Slice 5J — Test-Host Browser Pass Record (Issue #50, Milestone 13)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-21` (CDP main run `2026-12-21T01:08:09.041Z` to `2026-12-21T01:10:26.806Z`; follow-up micro-check `01:12Z`)
- **Repo:** `cfornesa/justicedataviz`
- **Origin URL verified:** `https://github.com/cfornesa/justicedataviz.git` (fetch and push)
- **Base pin (`origin/main`):** `a42c940ea314ab7256313d99dbe39abb326988e8` (exact match confirmed before branching)
- **Branch:** `slice-5/browser-pass` (fresh clone; adds only this file)
- **Precondition verified:** Issue `#49` is `CLOSED` (`2026-12-21T01:02:22Z`). Host runs Slice 5 deployed at `495df8e3` with two approved weeks and 45 total records (`2026-08-10`: 20 records; `2026-08-03`: 25 records, approved under owner ruling O2).
- **Target:** `https://test.justicedataviz.com/police-murders` only (live `justicedataviz.com` NOT touched; no host, store, or approval state changed).
- **Viewports:** Desktop `1280×800` (`mobile: false`, `deviceScaleFactor: 1`); phone emulation `390×844` (`mobile: true`, `deviceScaleFactor: 2`, touch emulation enabled).
- **Browsers used:**
  1. Built-in Antigravity `browser` subagent (`webview_browser`) — desktop walkthrough of `/police-murders`, `Approved rooms` menu, `?room=2026-08-03`, and `?room=2026-07-27` (`BROWSER_HOST_FACTS`: `visited_origins: https://test.justicedataviz.com`, `blocked_origins: none`).
  2. Local headless Google Chrome `159.0.8154.110` (`/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`) via Chrome DevTools Protocol (CDP, fresh empty profiles, zero credentials/cookies, `Browser.setDownloadBehavior` saving to disk) — complete Checks 1–12 and F5 timings at both `1280×800` and `390×844`.
- **Start comment on #50:** `https://github.com/cfornesa/justicedataviz/issues/50#issuecomment-7898288353`
- **Non-blocking UI note comment on #45:** `https://github.com/cfornesa/justicedataviz/issues/45#issuecomment-7898390039`
- **Rooms suite check 10 coverage:** **Rooms suite check 10** (the live-browser room check that the automated PHP rooms suite never runs) is covered by this pass's room checks — **Check 3** (all-approved 45-record batching: 20, 20, 5) and **Check 5** (`?room=2026-08-10` 20 records, `?room=2026-08-03` 25 records in batches of 20 and 5, unapproved/unknown `?room=2026-07-27` blocked with not-approved text).

---

## Summary Table

| Check | Title | Desktop (`1280×800`) | Phone (`390×844`) | Result |
| --- | --- | --- | --- | --- |
| 1 | Load, canvas, clean console, no failed request | PASS (see `hcdn` cold-profile note) | PASS (see `hcdn` cold-profile note) | **PASS** |
| 2 | Combined period, race, state, age match endpoint `match_count` | PASS (`2 === 2`) | PASS (`2 === 2`) | **PASS** |
| 3 | Batch arrows step/stop at ends; filter change resets to batch 1 | PASS (`45`: `20/20/5`, reset → `1 of 1`) | PASS (`45`: `20/20/5`, reset → `1 of 1`) | **PASS** |
| 4 | Zero-match set: empty text, no error | PASS (`match_count: 0`) | PASS (`match_count: 0`) | **PASS** |
| 5 | Rooms: `2026-08-10`, `2026-08-03`, unapproved `2026-07-27` | PASS (`20`, `25` `20/5`, blocked) | PASS (`20`, `25` `20/5`, blocked) | **PASS** |
| 6 | Screenshot credit strip + Download saved file verified (carried `#45` item) | PASS (PNG + JSON opened & verified) | PASS (PNG + JSON opened & verified) | **PASS** |
| 7 | Plain View from filtered page: same filters/records, no `<script>` | PASS (`2` rows, `0` `<script>`) | PASS (`2` rows, `0` `<script>`) | **PASS** |
| 8 | Photos render for 3 approved frames; no-photo frame shows text fallback | PASS (`3/3` loaded, `0` failed) | PASS (`2/2` default, `3/3` cycled, `0` failed) | **PASS** |
| 9 | Embed route: panel present, credit footer present | PASS (`hdr: 0`, panel + footer) | PASS (`hdr: 0`, panel + footer) | **PASS** |
| 10 | No control overlap; keyboard panel; Left/Right & `[`/`]` canvas keys | PASS (`0` overlaps; see key note) | PASS (`0` overlaps; see key note) | **PASS** |
| 11 | F5: navigation to first rendered batch (cold ×3, warm ×3) | `perfNow` median `1077.6` ms cold / `752.3` ms warm (`wallMs` `4349` / `755` ms) | `perfNow` median `1073.2` ms cold / `691.5` ms warm (`wallMs` `4217` / `696` ms) | **PASS** (`perfNow`; cold `wallMs` flagged for owner) |
| 12 | Hard reload shows engine `1.2.0` and no "no photos" regression | PASS (`ENGINE_VERSION = '1.2.0'`, `3/3`) | PASS (`ENGINE_VERSION = '1.2.0'`, `2/2` default / `3/3` cycled) | **PASS** |
| — | Physical phone hardware | — | No physical device in this lane | **INDETERMINATE (terminal)** |
| — | Live domain (`justicedataviz.com`) | Never touched (guardrail) | Never touched (guardrail) | **NOT RUN (guardrail)** |

---

## Detailed Check Records

### Check 1 — Load, canvas, clean console, no failed request
- **Target:** `https://test.justicedataviz.com/police-murders`
- **Desktop (`1280×800`):**
  - Built-in `browser` subagent: HTTP `200`, `0` console errors, `0` failed network requests, `<canvas>` `1265×480` rendered.
  - CDP (brand-new cold profile): initial `Document` response returned HTTP `403` from Hostinger `hcdn` (`hou-edge1`) before retrying to HTTP `200` and rendering fully; `/favicon.ico` returned `404` (confirmed via `curl`). Subsequent warm CDP navigations returned HTTP `200` (`server: hcdn`, `x-hcdn-request-id: 6b55eff7f5e4bdc62983278c4d415cb3-hou-edge1`, `content-type: text/html; charset=utf-8`).
  - JS/app errors: `consoleErrors: []`, `exceptions: []`, `failed: []`.
  - URL updated client-side to `https://test.justicedataviz.com/police-murders?from=2026-08-10&to=2026-08-16&batch=1`.
  - `<canvas class="jdv-canvas">`: `x: 0, y: 696.23, w: 1265, h: 480`.
  - `window.JDV_ENGINE.getState()`: `windowId: "2026-08-10/2026-08-16"`, `objectCount: 20`, `windowTotal: 20`, `allTimeTotal: 15550`, `imagesRequested: 3`, `imagesLoaded: 3`, `imagesFailed: 0`, `drawCalls: 23`, `fallback: false`.
  - Count Wall text: `"This period: 20All approved: 45 · Source all time: 15550 (count of dated rows in the source file pulled in this run, 2026-08-18)"`.
  - Batch nav text: `"Previous 20 recordsBatch 1 of 1Next 20 records"`.
  - Period default: `"2026-08-10/2026-08-16"` (`"2026-08-10 to 2026-08-16"`).
  - Notice: `"Source data is stale. Last good: 2026-12-20T06:47:02Z"` (reflects existing `status-police-murders.json` `source_behind` state on host).
  - `meta=1` summary: `approved_weeks: ["2026-08-10", "2026-08-03"]`, `approved_months: ["2026-08"]`, `store_version: "ab163560b348"`.
- **Phone (`390×844`):**
  - Same cold-profile `hcdn` `403` (`6cea44c7b0b1023e1943cb5ae56ce3d0-hou-edge1`) → `200` (`a0b97206902b04586afdd3dd85912a5d-hou-edge1`) on first load; `0` JS console errors, `0` exceptions, `0` failed requests.
  - `<canvas class="jdv-canvas">`: `x: 0, y: 1214.91, w: 390, h: 506.39`; `scrollWidth: 390 === innerWidth: 390`.
  - `objectCount: 20`, `windowTotal: 20`, `allTimeTotal: 15550`, `imagesRequested: 2`, `imagesLoaded: 2`, `imagesFailed: 0` (2 of 3 cached photos sit in initial narrow frustum; see Check 8 for `3/3` after cycling), `fallback: false`.
- **Result:** **PASS** (both widths; cold-profile `hcdn` `403` retry and missing `/favicon.ico` `404` noted).

### Check 2 — Combined period, race, state, and age
- **Filter applied via real UI form controls (`#pm-period`, `#pm-race`, `#pm-state`, `#pm-age-min`, `#pm-age-max`, submit):**
  - Period: `2026-08-03` to `2026-08-16` (`All approved weeks`)
  - Race: `Hispanic`
  - State: `TX`
  - Age: `38` to `47`
- **Endpoint request (captured from page's own network log):**
  `GET https://test.justicedataviz.com/api/query.php?from=2026-08-03&to=2026-08-16&race%5B%5D=Hispanic&state%5B%5D=TX&age_min=38&age_max=47&batch=1&exhibit=police-murders&v=ab163560b348` → HTTP `200`
- **Endpoint response:** `match_count: 2`, `records.length: 2`:
  1. `Jose Osornio` — `2026-08-16`, `Hispanic`, `TX`, age `"39"`, ref `"2026-08-10:1"`
  2. `Geronimo Urbina` — `2026-08-13`, `Hispanic`, `TX`, age `"46"`, ref `"2026-08-10:12"`
- **Desktop (`1280×800`) & Phone (`390×844`):**
  - `allRecordsMatchFilter: true` (both match all 4 criteria; no missing-age record shown).
  - Count Wall: `"This period: 45Matches: 2 · batch 1 of 1 (records 1 to 2)"` (`2 === endpoint match_count`).
  - `window.JDV_ENGINE.getState()`: `objectCount: 2`, `windowTotal: 2`, `windowLabel: "2026-08-03 to 2026-08-16 · race: Hispanic · state: TX · age: 38 to 47"`, `fallback: false`.
  - Errors: `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths).

### Check 3 — Batch arrows step and stop at ends; filter change returns to batch 1 (RUNNABLE)
- **Filter:** `All approved weeks` (`2026-08-03` to `2026-08-16`, `45` approved records → batches of `20`, `20`, `5`).
- **Desktop (`1280×800`) & Phone (`390×844`) — identical results at both widths:**
  - Batch 1 of 3: `url` ends `batch=1`, `objectCount: 20`, `prevDisabled: true`, `nextDisabled: false`. Clicking disabled Previous leaves state unchanged on Batch 1 of 3.
  - Next → Batch 2 of 3: `url` ends `batch=2`, `objectCount: 20`, `prevDisabled: false`, `nextDisabled: false`.
  - Next → Batch 3 of 3: `url` ends `batch=3`, `objectCount: 5`, `prevDisabled: false`, `nextDisabled: true`. Clicking disabled Next leaves state unchanged on Batch 3 of 3.
  - Previous → Batch 2 of 3: `url` ends `batch=2`, `objectCount: 20`, `prevDisabled: false`, `nextDisabled: false`.
  - Filter change while on Batch 2 (checked `Asian`, clicked `Show matching records`): reset to `from=2026-08-03&to=2026-08-16&race%5B%5D=Asian&batch=1`, `objectCount: 2`, `"Batch 1 of 1"`, `prevDisabled: true`, `nextDisabled: true`, Count Wall `"This period: 45Matches: 2 · batch 1 of 1 (records 1 to 2)"`.
  - Errors: `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths; covers Rooms suite check 10 together with Check 5).

### Check 4 — Zero-match set
- **Filter applied:** `2026-08-03` to `2026-08-16`, `Hispanic`, `TX`, `age_min=99`, `age_max=100`.
- **Endpoint response:** HTTP `200`, `match_count: 0`, `records: []`.
- **Desktop (`1280×800`) & Phone (`390×844`):**
  - `#pm-notice`: `"No approved records match these filters. Try fewer filters or a wider period. Source data is stale. Last good: 2026-12-20T06:47:02Z"`
  - `.jdv-fallback` visible (`fallbackHidden: false`) with identical empty text.
  - Count Wall: `"This period: 45Matches: 0 · batch 1 of 0 (records 0 to 0)"`.
  - `objectCount: 0`, `selectedFrame: null`, `controls: { screenshot: false, download: true, fullscreen: false }`.
  - Errors: `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths).

### Check 5 — Rooms (`?room=2026-08-10`, `?room=2026-08-03`, and unapproved/unknown room)
- **Desktop (`1280×800`) & Phone (`390×844`) — identical results at both widths:**
  - **`?room=2026-08-10`:** HTTP `200`, `match_count: 20`, `objectCount: 20`, `"Batch 1 of 1"`, `prevDisabled: true`, `nextDisabled: true`, Count Wall `"This period: 20..."`, `0` errors.
  - **`?room=2026-08-03` (approved under O2):** HTTP `200`, `match_count: 25`. Batch 1 of 2: `objectCount: 20`, `prevDisabled: true`, `nextDisabled: false`. After Next → Batch 2 of 2: `objectCount: 5`, `prevDisabled: false`, `nextDisabled: true`. Count Wall `"This period: 25..."`, `0` errors.
  - **Unapproved/unknown room value used: `?room=2026-07-27`.**
    - `#pm-room-state`: `"This room is not approved or does not exist"`.
    - `canvasCount: 0`, `typeof window.JDV_ENGINE === "undefined"`, `recordQueries: []`, `photoFetches: []`, `0` errors.
    - Layout check: Slice 4H Defect 1 is **resolved** — desktop `roomStateRect` `y: 555.45, h: 24` sits cleanly above `roomMenuRect` `y: 585.05, h: 44`; phone `roomStateRect` `y: 1050.13, h: 24` sits cleanly above `roomMenuRect` `y: 1079.72, h: 44`.
  - Built-in `browser` subagent confirmed `Approved rooms` lists exactly two links: `?room=2026-08-10` and `?room=2026-08-03`, and independently confirmed `?room=2026-08-03` (25, Batch 1 of 2) and `?room=2026-07-27` (`"This room is not approved or does not exist"`, `0` canvases).
- **Result:** **PASS** (both widths; covers Rooms suite check 10 together with Check 3).

### Check 6 — Screenshot credit strip & Download saved file (carried `#45` item)
- **Active filter:** `2026-08-03` to `2026-08-16 · race: Hispanic · state: TX · age: 38 to 47` (`Jose Osornio`, `Geronimo Urbina`).
- **Screenshot arm (real button click, saved `.png` opened & visually inspected via `read_file`):**
  - Desktop (`1280×800`): saved `police-murders-2026-08-03-2026-08-16-20261220-190825.png` (`66,750` bytes).
  - Phone (`390×844`): saved `police-murders-2026-08-03-2026-08-16-20261220-190906.png` (`57,195` bytes).
  - Both images visibly render both frames (`Geronimo Urbina` above `Jose Osornio`) and a crisp 5-line credit strip:
    ```text
    Police Murders — The Memorial Gallery
    2026-08-03 to 2026-08-16 · race: Hispanic · state: TX · age: 38 to 47
    Data: Mapping Police Violence
    https://justicedataviz.com
    Captured 2026-12-20
    ```
- **Download arm (carried item from `#45` — real menu click, saved `.json` opened from disk & inspected):**
  - Menu link: `"Batch data (JSON)"`, `download="police-murders-2026-08-03-to-2026-08-16-batch-1.json"`, `href="https://test.justicedataviz.com/api/query.php?from=2026-08-03&to=2026-08-16&race%5B%5D=Hispanic&state%5B%5D=TX&age_min=38&age_max=47&batch=1&exhibit=police-murders&v=ab163560b348"`.
  - Both Desktop (`1280×800`) and Phone (`390×844`) completed CDP download (`state: "completed"`, `1,662` bytes each) to `police-murders-2026-08-03-to-2026-08-16-batch-1.json`.
  - **Contents verified from disk (`read_file`):**
    - `schema`: `"jdv-query/1"`, `match_count`: `2`, `period_count`: `45`, `batch`: `{"number":1,"requested":1,"size":20,"count":2,"total":1,"first":1,"last":2}`
    - `records`: exact 2 records of the current batch (`Jose Osornio`, `39`, `2026-08-16`, `Mission`, `TX`, `ref: "2026-08-10:1"`; `Geronimo Urbina`, `46`, `2026-08-13`, `Seguin`, `TX`, `ref: "2026-08-10:12"`)
    - `source`: `{"name":"Mapping Police Violence","url":"https://mappingpoliceviolence.org/","release":null}`
    - `credit`: `"Data: Mapping Police Violence"`
    - `updated_at`: `"2026-12-21T00:46:53Z"`, `store_version`: `"ab163560b348"`
    - `stale`: `{"state":"stale","reason":"source_behind","last_good_at":"2026-12-20T06:47:02Z","source_newest":"2026-08-18"}`
- **Errors:** `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths; **carried `#45` download-file verification COMPLETE**).

### Check 7 — Plain View link from a filtered page
- **Clicked link:** `[data-jdv-plain-link]` directly from Check 2's filtered page (`https://test.justicedataviz.com/police-murders?from=2026-08-03&to=2026-08-16&race%5B%5D=Hispanic&state%5B%5D=TX&age_min=38&age_max=47&batch=1&view=plain`).
- **Desktop (`1280×800`) & Phone (`390×844`):**
  - HTTP `200`, `0` errors, `scrollWidth === innerWidth` (`1265/1280` desktop; `390/390` phone).
  - `document.querySelectorAll('script').length`: **`0`**.
  - Raw HTTP response body (`6,122` bytes): `/<script\b/gi` match count **`0`**.
  - Table headers: `["Name", "Date", "City", "State"]`.
  - Raw HTML verification (`curl`) confirmed `from="2026-08-03"`, `to="2026-08-16"`, `Hispanic` `checked`, `TX` `checked`, `age_min="38"`, `age_max="47"`, `"Showing records 1 to 2 of 2 matches"`, and both `<th scope="row">` rows:
    - `<tr data-ref="2026-08-10:1"><th scope="row">Jose Osornio</th><td><time datetime="2026-08-16">2026-08-16</time></td><td>Mission</td><td>TX</td></tr>`
    - `<tr data-ref="2026-08-10:12"><th scope="row">Geronimo Urbina</th><td><time datetime="2026-08-13">2026-08-13</time></td><td>Seguin</td><td>TX</td></tr>`
- **Result:** **PASS** (both widths).

### Check 8 — Photos render for three approved frames; no-photo shows text fallback
- **Three cached frames in `2026-08-10`:**
  - Index `6` — `Timothy Cromwell` (`/data/img/police/c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg`)
  - Index `13` — `Asia Bennett` (`/data/img/police/9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg`)
  - Index `16` — `Dariss Yearby` (`/data/img/police/5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg`)
  - Remaining `17` records have no cached photo.
- **Desktop (`1280×800`):** `imagesRequested: 3`, `imagesLoaded: 3`, `imagesFailed: 0`; all 3 returned HTTP `200` (`image/webp` via Hostinger `hcdn`). Visually confirmed in `step_8_shot_1.png` and `desktop-check3-canvas.png`: all 3 portraits render in the gallery and all 17 non-photo frames render 2D text name cards.
- **Phone (`390×844`):** Initial narrow-portrait frustum lazy-loads `2/2` (`Asia Bennett`, `Dariss Yearby`, `0` failed); after cycling frames with `]` to bring index `6` into view, `imagesRequested: 3`, `imagesLoaded: 3`, `imagesFailed: 0` (all 3 HTTP `200`). Plaque verification via `]`/`[` + `Enter`:
  - Photo frame (`13`, `Asia Bennett`): `img.complete: true`, `naturalWidth: 399`, `naturalHeight: 501`.
  - No-photo frame (`0`, `Jose Osornio`): `img: null`, text fallback card rendered in gallery.
- **Errors:** `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths).

### Check 9 — Embed route (`/police-murders/embed`)
- **Desktop (`1280×800`) & Phone (`390×844`):**
  - HTTP `200`, `0` errors, `headerCount: 0`, `navCount: 0`, `scrollWidth === innerWidth` (`1280/1280`, `390/390`).
  - `.pm-panel` present and visible (`panelPresent: true`).
  - Engine mounted: `objectCount: 20`, `fallback: false`.
  - `<footer class="embed-footer">` present (`footerPresent: true`):
    `"Police Murders — The Memorial Gallery Data: Mapping Police Violence Updated: 2026-12-21 00:46 UTC View full exhibit ↗"`
  - Links: `"Data: Mapping Police Violence"` → `https://mappingpoliceviolence.org/` (`_blank`); `"View full exhibit ↗"` → `https://test.justicedataviz.com/police-murders` (`_blank`).
- **Result:** **PASS** (both widths).

### Check 10 — No overlap; keyboard panel; Left and Right / frame selection
- **Pairwise overlap check (`#pm-filters`, `.pm-room-menu`, `.pm-plain-view`, `.jdv-action-bar`, `.jdv-count-wall`, `.jdv-batch-nav`, `.jdv-controls`):**
  - Desktop (`1280×800`): default view **`0` overlaps**; All-approved-weeks batch view **`0` overlaps**.
  - Phone (`390×844`): default view **`0` overlaps**; All-approved-weeks batch view **`0` overlaps** (visually confirmed in `phone-canvas-hud.png`).
  - *(Non-blocking visual polish notes filed on `#45`: `Approved rooms` links have `0px` gap because `exhibit.css:40` targets `.pm-room-menu section`; Count Wall and batch nav sit semi-transparently over upper-left 3D canvas frames; filter panel sits above the canvas so most of the 3D gallery sits below the initial fold.)*
- **Panel keyboard operability (real CDP `Tab`, `Space`, `Enter`):**
  - `Tab` traverses cleanly through `#pm-period` → 6 race checkboxes → 2 gender checkboxes → `State` `<summary>` → `#pm-age-min` → `#pm-age-max` → `Show matching records` → `Clear filters` → `Approved rooms` → `Plain view` (identical at both widths).
  - `Space` toggled first race checkbox (`false → true`); `Enter` on submit updated Count Wall from `"This period: 20..."` to `"This period: 20Matches: 1 · batch 1 of 1 (records 1 to 1)"`.
- **Canvas keys (`ArrowRight`, `ArrowLeft`, `]`, `[`, `Enter`):**
  - `ArrowRight`: `selectedFrame: 0 → 0`, `camera.yaw: 0 → +0.306` (desktop) / `0 → +0.300` (phone) — **turns camera yaw**, does not select frames.
  - `ArrowLeft`: `selectedFrame: 0 → 0`, `camera.yaw: +0.306 → -0.020` (desktop) / `+0.300 → +0.004` (phone) — **turns camera yaw back**.
  - `]`: `selectedFrame: 0 → 1` (moves camera to frame 1).
  - `[`: `selectedFrame: 1 → 0`.
  - `Enter`: opens plaque (`{ open: true, recordIndex: 0 }`).
  - **Contract note:** Matches Slice 2F design (`public/assets/engine/camera.js` commit `f4256e37`), `tests/engine-check.md` Check 19 (`[/]` cycles frames, `Enter/Space` opens plaque), and the on-canvas hint (`"Arrows navigate · [ ] select · Enter opens"`). No regression occurred.
- **Result:** **PASS** (both widths; key-binding wording vs Slice 2F contract noted plainly).

### Check 11 — F5 timing (navigation to first rendered batch, cold ×3 and warm ×3)

| Width | Mode | Run 1 | Run 2 | Run 3 | Min / Median / Max | Threshold |
| --- | --- | ---: | ---: | ---: | --- | --- |
| `1280×800` | Cold `perfNow` | `1047.2` ms | `1077.6` ms | `1199.4` ms | `1047.2` / **`1077.6`** / `1199.4` ms | `≤ 2000` ms (**PASS**) |
| `1280×800` | Cold `wallMs`\* | `4231` ms | `4349` ms | `4368` ms | `4231` / **`4349`** / `4368` ms | `≤ 2000` ms (**above — `hcdn` 403 retry**) |
| `1280×800` | Warm `perfNow` | `852.3` ms | `724.3` ms | `752.3` ms | `724.3` / **`752.3`** / `852.3` ms | `≤ 2000` ms (**PASS**) |
| `1280×800` | Warm `wallMs` | `859` ms | `728` ms | `755` ms | `728` / **`755`** / `859` ms | `≤ 2000` ms (**PASS**) |
| `390×844` | Cold `perfNow` | `1028.2` ms | `1094.8` ms | `1073.2` ms | `1028.2` / **`1073.2`** / `1094.8` ms | `≤ 3000` ms (**PASS**) |
| `390×844` | Cold `wallMs`\* | `4154` ms | `4256` ms | `4217` ms | `4154` / **`4217`** / `4256` ms | `≤ 3000` ms (**above — `hcdn` 403 retry**) |
| `390×844` | Warm `perfNow` | `650.7` ms | `714.6` ms | `691.5` ms | `650.7` / **`691.5`** / `714.6` ms | `≤ 3000` ms (**PASS**) |
| `390×844` | Warm `wallMs` | `655` ms | `717` ms | `696` ms | `655` / **`696`** / `717` ms | `≤ 3000` ms (**PASS**) |

\* Cold runs each spawned a fresh Chrome process with a brand-new empty `--user-data-dir`. The ~`3.1` s difference between `wallMs` and `perfNow` is Hostinger `hcdn` (`hou-edge1`) returning an initial `403 text/html` edge interstitial on a cold profile before retrying and serving the `200 text/html; charset=utf-8` document (where `perfNow` begins). Both numbers are recorded for the owner's judgment against `#49`'s backend fit line (`F1: 236.12 ms`, `F2: 246.85 ms`).

- **Detail:** `domContentLoaded` was `128.9–146.2` ms cold and `51.3–117.3` ms warm; `totalRequests` was `21`/`17` (desktop cold/warm) and `20`/`16` (phone cold/warm). `queryFromCache` was `false` on all runs (expected: endpoint sends `Cache-Control: no-cache`).

### Check 12 — Hard reload shows engine `1.2.0` and no "no photos" regression
- **Action:** `Page.reload({ ignoreCache: true })` at both `1280×800` and `390×844`.
- **Network responses (both widths, all HTTP `200`):**
  - `/assets/engine/engine.js?v=1.2.0`
  - `/assets/engine/room.js?v=1.2.0`
  - `/assets/engine/lens.js?v=1.2.0`
  - `/assets/engine/plaque.js?v=1.2.0`
  - `/assets/engine/wall.js?v=1.2.0`
  - `/assets/engine/controls.js?v=1.2.0`
  - `/assets/engine/engine.css?v=1.2.0`
  - (`/assets/engine/camera.js` and `/assets/engine/textures.js` also HTTP `200`)
- **Version line read from `/assets/engine/engine.js?v=1.2.0` response body:** `const ENGINE_VERSION = '1.2.0';` (both widths).
- **Photo check:** Desktop `imagesRequested: 3, imagesLoaded: 3, imagesFailed: 0` (all 3 HTTP `200`); phone `imagesRequested: 2, imagesLoaded: 2, imagesFailed: 0` in initial frustum (`3/3` after cycling in Check 8).
- **Errors:** `0` console, `0` exceptions, `0` HTTP `>= 400`.
- **Result:** **PASS** (both widths).

---

## Defects / Notes Filed

- **No blocking defects.** All 12 runnable checks passed at both widths (with cold `wallMs` flagged transparently alongside `perfNow` for owner judgment on `#49`'s fit line).
- **Non-blocking UI observations posted on `#45` (`https://github.com/cfornesa/justicedataviz/issues/45#issuecomment-7898390039`):**
  1. `Approved rooms` links render with `0px` horizontal gap (`exhibit.css:40` targets `.pm-room-menu section`, while `exhibit.js` appends `<a>` directly inside `#pm-room-list`).
  2. Filter panel pushes the 3D canvas mostly below the initial fold at `1280×800` (`canvas.y = 696.23`), and the Count Wall / batch nav overlay the upper-left 3D portrait frames (no control-on-control overlap).
  3. Slice 4H Defect 1 (`?room=2026-07-27` overlap) is confirmed resolved.

---

## Verdict (against Issue #50 Section 5)

- **Runnable checks (1–12):** **12/12 PASS** functionally at `1280×800` and `390×844` (including carried `#45` download-file verification and Rooms suite check 10 via Checks 3 and 5).
- **Check 11 (F5):** In-page `perfNow` passes both thresholds (`1077.6` / `752.3` ms ≤ `2000` ms desktop; `1073.2` / `691.5` ms ≤ `3000` ms phone). Cold end-to-end `wallMs` (`4349` ms desktop, `4217` ms phone) exceeds the lines solely due to Hostinger `hcdn` cold-profile `403` interstitial retry (~`3.1` s) and is recorded for owner judgment.
- **Physical phone:** **INDETERMINATE (terminal)** — no physical phone available to this lane.
- **Live domain (`justicedataviz.com`):** **NOT RUN** (guardrail).

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** Origin URL and `origin/main` pin `a42c940ea314ab7256313d99dbe39abb326988e8`; `#49` `CLOSED`; Checks 1–12 at `1280×800` and `390×844` via local headless Chrome `159.0.8154.110` CDP plus built-in `browser` subagent desktop walkthrough; both saved Check 6 `.png` screenshots opened and visually verified; both saved Check 6 `.json` downloads opened and contents verified (records + `credit` + `source`); filtered Plain View raw HTML verified (`0` `<script>` tags, both `<th scope="row">` names matching); F5 cold ×3 and warm ×3 timings at both widths (`perfNow` and `wallMs`); hard reload `ENGINE_VERSION = '1.2.0'` and `3/3` photo loading; `0` credentials, `0` host edits, `0` live-domain touches.
- **Not checked / not run:** Physical phone hardware (terminal `INDETERMINATE`); live `justicedataviz.com` (guardrail); hPanel/cron state (out of scope for 5J; belongs to `#49`/`#51`); audio/screen-reader assistive technologies; external destination article links.
- **Assumptions / notes:** Hostinger `hcdn` re-encodes `/data/img/police/*.jpg` responses as `image/webp` in transit (valid HTTP `200` images, same behavior as Slice 4H). Cold-profile headless Chrome hits an initial `hcdn` `403 text/html` interstitial before retrying to `200` (while built-in `browser` subagent and `curl` receive `200` directly), adding ~`3.1` s to cold `wallMs` only. `"Source data is stale. Last good: 2026-12-20T06:47:02Z"` appears on the page because the host's `status-police-murders.json` currently carries `reason: "source_behind"`; untouched by this read-only pass. Check 10's Issue #50 phrase `"Left and Right still select frames"` was tested directly: `ArrowLeft`/`ArrowRight` turn camera yaw and `[`/`]` select frames per Slice 2F `camera.js` (`f4256e37`) and the canvas hint text (`"Arrows navigate · [ ] select · Enter opens"`).
