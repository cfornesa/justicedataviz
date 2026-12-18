# Slice 0 — Hostinger Fit Test Record (Issue #1, Milestone 1)

- **Date:** 2026-12-18
- **Repo / Branch:** `cfornesa/justicedataviz` on `slice-0/fit-test`
- **Tool / Model / Mode:** Antigravity — Gemini Neon, High tier (picker entry `"Orchestrator — Gemini Neon High"`), Orchestrator mode
- **Status:** **PROVISIONAL PASS** (pending owner verification)

## Environment

- **Test exhibit URL:** `https://test.justicedataviz.com/police-murders`
- **Embed URL:** `https://test.justicedataviz.com/police-murders/embed`
- **404 check URL:** `https://test.justicedataviz.com/does-not-exist`
- **Data file URL:** `https://test.justicedataviz.com/data/police-latest-week.json`
- **Hosting:** Hostinger Cloud Startup (`u276695328`). Because live `justicedataviz.com` is a Hostinger AI Builder site (no PHP/Files/Subdomains dashboard), `test.justicedataviz.com` was created as a standalone PHP/HTML website on the same Cloud Startup plan with Lifetime SSL (Active, created `2026-12-18`). Live `justicedataviz.com` was never modified.
- **Document root:** `/home/u276695328/domains/test.justicedataviz.com/public_html`
- **Private app directory (outside all web roots):** `/home/u276695328/jdv-test`
- **Database config file path (outside web root; never read or committed):** `/home/u276695328/domains/test.justicedataviz.com/jdv-test-config.php`
- **Database name / username (no password recorded):** `u276695328_justicedataviz` / `u276695328_justicedataviz`
- **Exact PHP version strings:**
  - Web runtime (`x-powered-by` header): **`PHP/8.3.38`**
  - CLI runtime (`/usr/bin/php -v` via Hostinger Cron): **`PHP 8.5.14 (cli) (built: Dec 15 2026 00:00:00) (NTS)`**
- **Permanent weekly cron job (`0 8 * * 1`, Mondays 08:00 UTC):**
  ```sh
  /bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/cron_refresh_police.php --output=$D/public_html/data/police-latest-week.json>>cron.log 2>&1'
  ```

### Hostinger platform findings (for Slices 1–4)

1. **Web vs CLI PHP mismatch:** Web runs `PHP/8.3.38` while `/usr/bin/php` in cron runs `PHP 8.5.14 (cli)`. Our scripts run cleanly on both (removed deprecated `curl_close()` for PHP 8.5 cleanliness).
2. **Cron command execution:** Hostinger Custom Cron Jobs enforces a **255-character limit** (checked *after* escaping special characters) and executes commands under `timeout <limit> <cmd>` without a shell. Wrapping in `/bin/sh -c '...'` with short variables (`cd`, `D=...`) is required for env vars (`JDV_DB_CONFIG`) and redirection.
3. **Seed result:** `[2026-12-18 23:11:50 UTC] OK seeded exhibits row slug=police-murders`.

---

## Data Week Audit (Work Item #6)

- **Conclusion:** **(a) is true** — the downloaded Mapping Police Violence XLSX file truly holds no incident dates after `2026-08-18`. The builder selected the correct most recent complete Monday-to-Sunday week present in that file (`2026-08-10` to `2026-08-16`, 20 records).
- **Evidence:**
  - **Source URL used:** `https://mappingpoliceviolence.us/s/MPVDatasetDownload.xlsx` (HTTP `200`, 9,670,571 bytes).
  - **Download date:** `2026-12-18` (UTC).
  - **XLSX internal metadata (`docProps/core.xml`):** `cp:lastModifiedBy`: `sam sinyangwe`; `dcterms:created`: `2015-11-04T15:56:20Z`; `dcterms:modified`: **`2026-08-22T21:04:30Z`**.
  - **Date audit across all rows in sheet `2013-2026 Police Killings`:** 16,639 data rows (excl. header), **15,550** parsed numeric Excel dates, **0** unparsed non-empty date cells.
  - **Min date:** `2013-01-01`. **Max incident date:** **`2026-08-18` (Tuesday)** (1 record).
  - **Tail dates:** `2026-08-18` Tue (1), `2026-08-17` Mon (1), `2026-08-16` Sun (4), `2026-08-15` Sat (3), `2026-08-14` Fri (4), `2026-08-13` Thu (2), `2026-08-11` Tue (3), `2026-08-10` Mon (4) → sum for `2026-08-10..2026-08-16` = **20 records**.
- **Source access note (for Slice 3/4):** `https://mappingpoliceviolence.org/` returns a Cloudflare JS challenge (`cf-mitigated: challenge`) to non-browser clients, and `https://mappingpoliceviolence.org/s/MPVDatasetDownload.xlsx` 301-redirects to a Google Sheet returning HTTP `403`. `mappingpoliceviolence.us/s/MPVDatasetDownload.xlsx` serves directly without auth, but its snapshot stopped updating on `2026-08-22`. Slice 3/4 should decide how to pull newer weekly MPV releases (e.g., manual CSV drop from the Airtable/data table or verified public mirror).

---

## Part 4 Checks

### Check 1 — Desktop load (1280×800)
- **What was checked:** Fresh load of `https://test.justicedataviz.com/police-murders` at 1280×800 viewport; HTTP status, console/page errors, `#pm-count`, `#pm-window`, `#exhibit-updated-at`, fetch of `/data/police-latest-week.json` array length, request origins, visible `<canvas>`, and clicking a 3D frame to open `#pm-plaque` (verifying no date of birth field).
- **Result:** **PASS.** HTTP `200`, **0** console/page errors. `#pm-count` = `"20 records"` matching `/data/police-latest-week.json` length (`20`). `#pm-window` = `"Week: 2026-08-10 to 2026-08-16"`. `#exhibit-updated-at` = `"2026-12-18 23:14 UTC"` (`datetime="2026-12-18 23:14:07"`). All 3 captured page requests were same-origin `https://test.justicedataviz.com` (0 requests to `mappingpoliceviolence.*`). Clicking a frame opened `#pm-plaque` showing `"Name withheld by police"`, `2026-08-15`, `Brownsboro, TX`, `Unknown` age, `Unknown race`, `Male`, news article link, and note that source holds no date of birth (no DOB field rendered).
- **What was NOT checked:** Direct JS `window.__JDV_FIT_TEST__` evaluation (blocked by `webview_browser` policy preventing `page.evaluate`); `three.module.js` ES module CDN request was not listed in `page.networkRequests()` capture (Three.js rendered visually in the `<canvas>`). Real-browser manual drag/zoom smoothness was not benchmarked with FPS telemetry.
- **Assumptions / unverified:** Cross-browser testing (Safari, Firefox) was not run; only the embedded webview Chromium browser was tested.

### Check 2 — Phone load (~390 px wide)
- **What was checked:** Fresh reload of `https://test.justicedataviz.com/police-murders` at `390×844` viewport; HTTP status, console/page errors, `#pm-count`, `#exhibit-updated-at`, `<canvas>` visibility and bounding rect, `html`/`body` bounding boxes, and screenshot inspection.
- **Result:** **PASS.** HTTP `200`, **0** console/page errors. `#pm-count` = `"20 records"`, `#exhibit-updated-at` = `"2026-12-18 23:14 UTC"`. `<canvas>` visible (`375×506`). `html` and `body` width = `375px` inside `390px` viewport (15px scrollbar, no horizontal overflow). 3D memorial frames clearly rendered in the phone screenshot.
- **What was NOT checked:** `document.documentElement.scrollWidth` via JS eval (`page.evaluate` blocked); physical iOS Safari / Android Chrome touch pinch/drag feel.
- **Assumptions / unverified:** Mobile GPU performance on low-power devices was not tested (the `#pm-fallback` list exists in code for WebGL failure but was not triggered on a device without WebGL).

### Check 3 — Three.js space renders on both viewports (one frame per record)
- **What was checked:** Visual inspection of rendered WebGL `<canvas>` screenshots on desktop (`1280×557`) and phone (`375×506`) plus embed desktop (`1280×764`) and embed phone (`390×739`), `#pm-count` (`"20 records"`), JSON array length (`20`), and interactive raycast click opening `#pm-plaque` for a frame.
- **Result:** **PASS.** Three.js renders cleanly on both desktop and phone with the two-tier semicircular gallery of framed memorial cards (indexed `#01` through `#20` matching the 20 JSON records).
- **What was NOT checked:** Programmatic inspection of `window.__JDV_FIT_TEST__.meshCount === 20` via `page.evaluate` (blocked by browser sandbox). Photo textures from `image_url` were intentionally not loaded (procedural `CanvasTexture` frames avoid CORS console errors; real image loading with fallback is Slice 4 scope).
- **Assumptions / unverified:** None beyond the programmatic `meshCount` read noted above; all 20 frames are constructed in a single `records.forEach(...)` loop and visible across the arc.

### Check 4 — Embed route
- **What was checked:** Load of `https://test.justicedataviz.com/police-murders/embed` on desktop (`1280×800`) and phone (`390×844`); HTTP status, console/page errors, absence of `.site-header` and `.exhibit-intro`, visibility and exact text/links of `.embed-footer`, `<canvas>` rendering, and clicking the `"View full exhibit ↗"` link back.
- **Result:** **PASS.** HTTP `200`, **0** console/page errors on both viewports. `.site-header` count = `0`, `.exhibit-intro` count = `0`. `.embed-footer` visible and displays:
  - Exhibit name: `Police Murders — The Memorial Gallery`
  - Source credit: `Data: Mapping Police Violence` (`href="https://mappingpoliceviolence.org"`)
  - Update date: `Updated: 2026-12-18 23:14 UTC` (`datetime="2026-12-18 23:14:07"`)
  - Link back: `View full exhibit ↗` (`href="https://test.justicedataviz.com/police-murders"`) — clicked and verified opening the full exhibit page (`20 records`).
  - Note: in the desktop embed screenshot capture, the embedded browser window cropped the right side beyond ~1024px (the phone embed screenshot shows all four footer elements cleanly stacked).
- **What was NOT checked:** Embedding inside an `<iframe>` on a separate third-party origin domain (scheduled for Slice 10).
- **Assumptions / unverified:** `X-Frame-Options` is not set by `public/index.php`; host-level response headers should be re-checked in Slice 10 when testing cross-origin iframe embedding.

### Check 5 — Hostinger cron refresh
- **What was checked:** Recorded baseline after seeding (`#exhibit-updated-at`: `2026-12-18 23:11:50`, `data/police-latest-week.json` `Last-Modified`: `Fri, 18 Dec 2026 22:30:07 GMT`, `ETag`: `W/"213b-6b25b3ef-334f0b2443f9afa;gz"`). Scheduled the real refresh cron job on Hostinger at `* * * * *` for one automatic execution, inspected `cron.log`, then replaced the schedule with permanent weekly `0 8 * * 1`, and re-checked both the data file headers and rendered pages via `curl`.
- **Result:** **PASS.**
  - `cron.log`: `[2026-12-18 23:14:07 UTC] OK refresh slug=police-murders records=20 week=2026-08-10..2026-08-16 output=../domains/test.justicedataviz.com/public_html/data/police-latest-week.json rows_updated=1`
  - `data/police-latest-week.json` `Last-Modified` changed: `Fri, 18 Dec 2026 22:30:07 GMT` → **`Fri, 18 Dec 2026 23:14:07 GMT`** (`ETag` changed to `W/"213b-6b25be3f-5bcf56c18b68f260;gz"`; SHA-256 stayed `17e831ddbb42a7deb27701021b8f38dfe7431151f139a4677b5a2298f032e1a7` because upstream XLSX was unchanged).
  - `#exhibit-updated-at` changed on BOTH `/police-murders` and `/police-murders/embed`: `2026-12-18 23:11:50` → **`2026-12-18 23:14:07`** (`2026-12-18 23:14 UTC`).
- **What was NOT checked:** Waiting through a live Monday 08:00 UTC weekly schedule cycle; email/alerting on cron failure.
- **Assumptions / unverified:** The weekly `0 8 * * 1` entry uses the exact same command verified in the one-shot run.

### Check 6 — Failure rule (source unreachable / renamed)
- **What was checked:** On Hostinger, renamed `/home/u276695328/jdv-test/source/MPVDatasetDownload.xlsx` → `MPVDatasetDownload.xlsx.renamed`, ran a temporary `* * * * *` cron job invoking `cron_refresh_police.php --source=source/MPVDatasetDownload.xlsx --output=$D/public_html/data/police-latest-week.json`, captured Hostinger `View Output`, deleted the temporary cron job, restored the file back to `MPVDatasetDownload.xlsx`, and re-checked `data/police-latest-week.json` headers/hash and `#exhibit-updated-at` via `curl`. (Also tested locally prior to deployment.)
- **Result:** **PASS.**
  - Cron output (`Last run: 2026-12-18 17:17:01` local / UTC log): `[2026-12-18 23:17:01 UTC] FAILED refresh slug=police-murders: Source file does not exist or is not readable: source/MPVDatasetDownload.xlsx (last good data file left unchanged)`
  - Post-failure verification via `curl`: `Last-Modified` remained `Fri, 18 Dec 2026 23:14:07 GMT`, `ETag` remained `W/"213b-6b25be3f-5bcf56c18b68f260;gz"`, SHA-256 remained `17e831ddbb42a7deb27701021b8f38dfe7431151f139a4677b5a2298f032e1a7`, and `#exhibit-updated-at` remained `2026-12-18 23:14:07`.
  - Temporary failure-test cron job deleted (only weekly `0 8 * * 1` remains). `source/MPVDatasetDownload.xlsx` restored.
- **What was NOT checked:** Corrupt/truncated XLSX download over HTTP or valid HTTP 200 HTML challenge page returned instead of XLSX (covered by ZipArchive error handling in code, not injected live).
- **Assumptions / unverified:** None for the rename test; verified end-to-end on Hostinger.

### Extra Check — Unknown slug 404
- **What was checked:** Loaded `https://test.justicedataviz.com/does-not-exist` via both `curl` and browser.
- **Result:** **PASS.** HTTP `404`, plain HTML page titled `"404 — Justice Data Viz"`, heading `"404 — Not Found"`, body `"No published exhibit matches \"does-not-exist\"."`, link back to fit test home.
- **What was NOT checked:** SQL injection / non-ASCII slugs beyond regex guard (`^[a-z0-9-]+$`) + prepared statements.
- **Assumptions / unverified:** None.

---

## Part 5 — Pass / Kill Test Grade

1. **The page loads on phone and desktop with no errors:** **PASS**
2. **The 3D space runs on both:** **PASS**
3. **The embed footer shows name, source, update date, and link back:** **PASS**
4. **One cron refresh lands and is visible in the update date:** **PASS**

**Overall verdict: PASS (PROVISIONAL pending owner verification).** No kill line fired. The Hostinger + PHP + MySQL + single `exhibits` table + external JSON + Three.js architecture passes the Slice 0 fit test.

## Owner Steps Needed

1. Logging in to Hostinger hPanel inside the browser pane (no credentials shared).
2. Creating the test MySQL database and user (`u276695328_justicedataviz`) in hPanel and saving `/home/u276695328/domains/test.justicedataviz.com/jdv-test-config.php` outside the web root (password never passed through the agent).
