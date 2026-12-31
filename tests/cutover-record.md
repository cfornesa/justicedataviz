# Cutover Pre-Move Record — Justice Data Viz (Items 2–5)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier ("Orchestrator — Gemini Neon High")
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-31`
- **Repo / Branch:** `cfornesa/justicedataviz`, branch `slice-8/host-deploy`
- **Verified `origin/main` tip:** `a9a599b7661f9dc360a86c5ba9ea47b491f2e901` (verified via `git ls-remote origin refs/heads/main`)
- **Starting `origin/slice-8/host-deploy` tip:** `3c82fe9f2a48b769e51b2770feddb7963753434e` (verified via `git ls-remote origin refs/heads/slice-8/host-deploy`)
- **Record file choice:** Created a new file `tests/cutover-record.md` rather than appending to `tests/slice-8-deploy-record.md`, because Issue `#110` (Slice 8L test-host deploy) is closed and `tests/slice-8-deploy-record.md` is its closed deploy record. Cutover spans pre-move (items 2–5), the move (item 6+), and post-move checks (item 9+), and belongs in its own dedicated record.
- **Checklist path note:** `~/workspace/justicedataviz/cutover-checklist-2026-12-26.md` does not exist on this local machine (`/Users/Fornesus/Code/justicedataviz`). Checklist items 2–5 quoted in the starter governed this run.
- **Scope:** Cutover **PRE-MOVE** run covering items 2–5 only. Live domain (`justicedataviz.com` / `www.justicedataviz.com`) and Hostinger hPanel were inspected **read-only**. Zero changes were made to DNS, domain pointing, SSL, databases, cron jobs, website builder entries, or host files. **Item 6 (the move) is not run.**
- **Standing fact (Item 1):** **MET** — Issue `#110` is closed; the owner re-walk passed Dec 30, 2026; `origin/main` stands at `a9a599b7661f9dc360a86c5ba9ea47b491f2e901`; `https://test.justicedataviz.com` serves that tip (`PHP/8.3.38`, `Lifetime SSL` active, HTTP `301` → HTTPS); live `justicedataviz.com` still serves the Hostinger Website Builder (Zyro) site.
- **Pass test:** Items 2–5 each stand complete in this record — the old-address inventory is crawled with no unlisted address, the config placement and database question are answered with direct evidence, the signed-out sweep plan is written for the main domain, the SSL state is known, and the rollback steps are named with pre-move pointing settings recorded.
- **Kill lines:** Any change to DNS, domain pointing, or the live site in this run; any secret value in any file, record, or message; any deletion of the old site's files; an inventory built from a guess instead of a crawl.
- **Assumptions (Karpathy four):**
  - Only facts observed directly via `curl`, `dig`, `openssl s_client`, `git`, repo reads, and read-only hPanel inspection are recorded.
  - Zero credentials, passwords, hashes, tokens, API keys, or config file contents were read, printed, typed, or stored. Personal contact details from the old Zyro footer (phone/email) are intentionally omitted from this record.
  - Pre-existing untracked workspace entries (`VALIDATION-RECORD-slice-3L.md`, `lib/query/police-murders.php.backup`, `slice-6d-work/`, `slice-6e-work/`) are left untouched and never staged.
  - Where a step depends on host state that does not yet exist or requires owner-only values, that item is marked **NOT PASS** (not assumed or skipped) and named explicitly as an owner step.

---

## Summary Table (Items 2–5)

| Checklist item | Verdict | Headline evidence |
| --- | --- | --- |
| Item 1 — Ready on test host (standing) | **MET** *(prior)* | Issue `#110` closed, owner re-walk passed Dec 30, 2026; `origin/main` verified `a9a599b7661f9dc360a86c5ba9ea47b491f2e901`; test host serves `200` on `PHP/8.3.38`. |
| Item 2 — Old address inventory | **PASS** | Full crawl + Zyro `pageData` manifest + `robots.txt` + `sitemap.xml` + 38 path probes confirm a single-page site (`home`, slug `""`). Every reachable address mapped; 38 probed paths returned `404`. |
| Item 3 — Admin safety on main domain (pre-move) | **NOT PASS** | Blocked on owner pre-move prerequisites: `/home/u276695328/domains/justicedataviz.com/` does **not** exist yet (domain is bound to AI Website Builder), no config file placed (owner-only values), and no separate live MySQL database exists (only `u276695328_justicedataviz`, assigned to `test.justicedataviz.com`). Main-domain signed-out sweep plan is written and complete. |
| Item 4 — SSL | **PASS** | Public certs on `justicedataviz.com` & `www.justicedataviz.com` are valid today via Website Builder (Let's Encrypt `YE1`, expires `2027-03-17`, SANs cover apex + `www`). Cloud Startup hosting has **no** cert for apex/`www` yet; attaching it as PHP/HTML triggers automatic `Lifetime SSL` + `Force HTTPS` (proven on `test.justicedataviz.com`). HSTS (`max-age=63072000; includeSubDomains; preload`) is active today. |
| Item 5 — Rollback named before the move | **PASS** | Complete hPanel DNS zone (6 records), nameservers, SOA, public DNS resolution, and AI Builder binding (`siteId: A3Q72v150DT5n4BB`) captured; preservation rule (`Change domain`, never `Delete site`), numbered rollback steps, and dirty-state boundary defined. |
| Item 6 — Move | **not run** | Out of scope for this pre-move run. |

---

## Item 2 — Old Address Inventory — **PASS**

### Crawl Method & Structural Proof of Completeness
- Read-only `curl` inspection of `http://` and `https://` for both `justicedataviz.com` and `www.justicedataviz.com`.
- Read-only fetch of `/robots.txt` and `/sitemap.xml` on both apex and `www`.
- Parsed all `<a href>`, `<link rel="canonical">`, `<iframe>`, `<script src>`, `id="..."` anchors, and domain URLs in the served HTML (`144,600` B).
- Decoded all three hydrated Astro/Zyro `<astro-island>` JSON payloads (`pageData`):
  - `siteId`: `A3Q72v150DT5n4BB`
  - `template`: `ribot`, `version`: `199`, `buildDate`: `1774985792865`
  - `Last-Modified`: `Tue, 31 Mar 2026 19:36:35 GMT`
  - `meta.shouldAddWWWPrefixToDomain`: `true`
  - **`pageData.pages`**: contains **only one page** — `home` (`name: "Home"`, `slug: ""`, `type: "default"`, 7 layout blocks plus header/footer).
  - **`pageData.nav`**: contains only `home` (`isHidden: true`, `subItems: []`).
  - **`pageData.blogCategories`**: `{}` (empty).
  - **`pageData.languageSwitcherLanguages`**: `[]` (empty).
- `/sitemap.xml` contains **one** `<url>` entry: `<loc>https://www.justicedataviz.com</loc>` (`lastmod: 2026-03-31T19:36:38.000Z`, `priority: 1.0`).
- Probed 38 standard builder, feed, metadata, and exhibit paths; all 38 returned HTTP `404` ("Website Builder 404").

### Complete Public Address Inventory

| Address | Current status & response | What it shows now | Target on new app / named decision |
| --- | --- | --- | --- |
| `https://www.justicedataviz.com/` | `200 OK` (`144,600` B, SHA-256 prefix `0fae40038a765a0d`, canonical `https://www.justicedataviz.com/`) | Single-page Zyro portfolio ("Justice Data Viz - A Fornesus Project", H1 "Justice Means Transparency"), mission intro, 5 embedded Power BI sections: (1) *Palestinian Civilians Killed Since October 7* (2 Power BI embeds — note: iframe `title` attributes in the old HTML both read `"BLS Wage Dashboard"`), (2) *Recent Media Mentions of Globally Marginalized Groups*, (3) *Police Murders in the US Since 2013*, (4) *Government Killings of Civilians Since WWII*, (5) *ICE Deportations*, plus footer contact block/form (`zOVheq`). | `/` (Home / Lobby — lists exhibit cards linking to `/police-murders`, `/gaza`, `/media-mentions`, `/ice`, `/government-killings`, `/incarceration`, and `/sources`). |
| `http://justicedataviz.com/` | `301` → `https://www.justicedataviz.com/` | Redirects to canonical Zyro home page. | `/` over HTTPS on the canonical host chosen at cutover (alternate apex/`www` host 301-redirects to canonical; note `public/index.php` footer links to `https://justicedataviz.com`). |
| `https://justicedataviz.com/` | `301` → `https://www.justicedataviz.com/` | Redirects to canonical Zyro home page. | `/` over HTTPS on the canonical host chosen at cutover. |
| `http://www.justicedataviz.com/` | `301` → `https://www.justicedataviz.com/` | Redirects to canonical Zyro home page. | `/` over HTTPS on the canonical host chosen at cutover. |
| `https://www.justicedataviz.com/#portfolio` | Fragment on `/` (`id="portfolio"`) | Linked by the "Projects" button (`href="/#portfolio"`); scrolls to "Justice Data Portfolio". | `/` (Home / Lobby; client-side fragment lands on the exhibit cards page; no server redirect needed). |
| `https://www.justicedataviz.com/index.html` | `200 OK` (`144,600` B, SHA-256 prefix `0fae40038a765a0d` — byte-for-byte identical to `/`); apex `https://justicedataviz.com/index.html` `301` → `www` | Duplicate serve of the single-page Zyro home page. | `/` (Home / Lobby) — **Decision: 301 redirect to `/`.** *Move-time note:* `public/.htaccess` + `public/index.php` currently return `404` for `/index.html`, so add `RewriteRule ^index\.html$ / [R=301,L]` at cutover (or explicitly rule to accept `404`). |
| `https://www.justicedataviz.com/robots.txt` | `200 OK` (`76` B, `text/plain; charset=utf-8`, SHA-256 prefix `5dae52bce5a9577d`); apex `301` → `www` | `Sitemap: https://www.justicedataviz.com/sitemap.xml` / `User-agent: *` / `Disallow:`. | **Decision: retire to `404` at cutover**, or publish a minimal static `robots.txt` after cutover (allow-all; `/owner-admin/` already emits `X-Robots-Tag: noindex, nofollow` and must **never** be listed in `robots.txt`). |
| `https://www.justicedataviz.com/sitemap.xml` | `200 OK` (`331` B, `application/xml`, SHA-256 prefix `ea3999f817e00869`); apex `301` → `www` | Single `<loc>https://www.justicedataviz.com</loc>` (`lastmod: 2026-03-31T19:36:38.000Z`). | **Decision: retire to `404` at cutover** until a new sitemap covering `/`, `/sources`, and the 6 exhibit routes is published at or after cutover. |

### External Power BI Embed URLs Found on Old Home Page (Reference Only)
The old home page holds 6 `https://app.powerbi.com/view?r=...` iframes across its 5 portfolio sections (external Microsoft-hosted reports, not addresses on `justicedataviz.com`). They are retired from the home page when the new app replaces it.

### Builder-Internal Static Assets (Not Visitor/Search-Engine Pages)
- `/_astro-1774985780827/_slug_.EF61EKpi.css` and `/_astro-1774985780827/_slug_.z-jXICr9.css` — retire with Zyro.

### Probed Paths Returning `404` on Current Site (38 paths)
All returned HTTP `404` ("Website Builder 404"):
- Builder / metadata / feed paths (15): `/sitemap_index.xml`, `/sitemap-0.xml`, `/sitemap1.xml`, `/feed`, `/feed.xml`, `/rss.xml`, `/manifest.json`, `/site.webmanifest`, `/404`, `/404.html`, `/llms.txt`, `/humans.txt`, `/.well-known/security.txt`, `/favicon.ico`, plus parser-artifact probe `/&quot`.
- Common / new-app slug probes (23): `/home`, `/about`, `/contact`, `/projects`, `/portfolio`, `/sources`, `/data`, `/data-sources`, `/police`, `/police-murders`, `/gaza`, `/ice`, `/media`, `/media-mentions`, `/government-killings`, `/incarceration`, `/privacy`, `/privacy-policy`, `/terms`, `/blog`, `/store`, `/shop`, `/embed`.

*(Note: `public/index.php` already has a `301` redirect for `/data-sources` → `/sources`, which returned `404` on the old site.)*

### Sibling Subdomains in DNS (Outside Zyro Builder — Leave Untouched)
- `test.justicedataviz.com` (plus `www.test.justicedataviz.com`, `ftp.test.justicedataviz.com`) — staging PHP/HTML host on `u276695328`; untouched by cutover.
- `blog.justicedataviz.com` — `CNAME` → `target.substack-custom-domains.com` (TTL `14400`); currently fails TLS handshake (`sslv3 alert handshake failure` at Substack). Untouched by cutover.

---

## Item 3 — Admin Safety on the Main Domain (Pre-Move Proof) — **NOT PASS**

**Why NOT PASS today:** The main domain's separate PHP/HTML file space does **not yet exist** on Hostinger, so config placement outside that web root cannot be completed until the owner provisions it (which modifies domain/website binding and is outside this read-only pre-move run). Every sub-question is answered with direct evidence, and the post-move signed-out sweep plan is written in full.

### 3A. Main-Domain File Space & Web Root (hPanel Read-Only Evidence)
- **Cloud Startup plan:** `Cloud Startup Hosting` (`u276695328`, `server1819`, North America USA AZ, Website IPv4 `195.35.13.148`, PHP `8.3`, daily backups, expires `2027-12-20`, `20 of 200 GB` disk, `118K of 2M` inodes, `10%` resource usage).
- **Websites list entries matching `justicedataviz`:**
  1. `test.justicedataviz.com` — type `PHP/HTML`, created `Dec 18, 2026`, connected with `www.test.justicedataviz.com`, `Lifetime SSL` active.
  2. `justicedataviz.com` — type `AI Builder Manual`, created `2025-07-11`, edited `2026-12-18`. Its dashboard exposes only `Overview` — no `File Manager`, `Databases`, `Hosting SSL`, or `Performance -> CDN` sections.
- **File Manager evidence (`/home/u276695328/`):**
  - Top-level entries (13): directories `.config`, `domains`, `.git_clones`, `jdv-police-photo-cache`, `jdv-test`, `.logs`, `.npm`, `public_html`, `.ssh`, `.wp-cli`; files `.api_token` (`40 B`), `.msmtprc` (`181 B`), `.profile` (`701 B`). Zero `*-config.php` files exist at `/home/u276695328/`.
  - `/home/u276695328/domains/` lists 22 directories (including `test.justicedataviz.com`), and **`/home/u276695328/domains/justicedataviz.com/` does NOT exist**. Nor does `justicedataviz.com` appear in File Manager's `Switch website` dropdown.
  - Test host directory `/home/u276695328/domains/test.justicedataviz.com/` contains 3 items: `public_html/`, `DO_NOT_UPLOAD_HERE` (`0 B`), and `jdv-test-config.php` (`611 B`, Dec 21 — **not opened**).
  - Test host web root: `/home/u276695328/domains/test.justicedataviz.com/public_html`.
- **Expected main-domain file space once provisioned (owner step):**
  - After detaching `justicedataviz.com` from `AI Builder Manual` via `Change domain` (**NEVER** `Delete site`) and creating `justicedataviz.com` as a `PHP/HTML` website on Cloud Startup (`u276695328`), its file space will be `/home/u276695328/domains/justicedataviz.com/` with web root `/home/u276695328/domains/justicedataviz.com/public_html` — strictly separate from `test.justicedataviz.com`.

### 3B. Config Placement Outside Web Root & Lookup Pitfalls
- **Config placement status in this run:** **not run (owner step)** — `/home/u276695328/domains/justicedataviz.com/` does not exist yet, and secret values (database password, `admin.password_hash`) may only be set by the owner's hand.
- **Target path (outside web root):** `/home/u276695328/domains/justicedataviz.com/jdv-test-config.php`.
  - Why literal filename `jdv-test-config.php`: `lib/db.php` (`jdv_find_config_path()`) searches exclusively for `jdv-test-config.php` unless `JDV_DB_CONFIG` is set in the environment.
- **Critical lookup pitfall — DO NOT violate:**
  - `lib/db.php` checks `$HOME/jdv-test-config.php` (`/home/u276695328/jdv-test-config.php`) **before** walking up from `DOCUMENT_ROOT`. Never place a template or live `jdv-test-config.php` in `/home/u276695328/`, or it will override and break `test.justicedataviz.com`.
- **Code-root isolation note:**
  - `public/index.php`, `public/owner-admin/index.php`, and `public/api/query.php` check `dirname($root) . '/lib/...'` first (`/home/u276695328/domains/justicedataviz.com/lib/...`) before falling back to `/home/u276695328/jdv-test/lib/...`.
  - Deploying main-domain app code under `/home/u276695328/domains/justicedataviz.com/` (or a dedicated `/home/u276695328/jdv-live/` with matching `admin.code_root`, `admin.data_dir`, and `admin.pending_dir`) keeps `var/admin/sessions`, `var/admin/throttle.json`, `var/pending/police/`, and approved `public_html/data/` fully isolated from `jdv-test`.
- **Secret-free config structure (keys only; zero values — owner fills by hand):**
  - Top-level array keys: `host`, `database`, `username`, `password`, `charset` (`'utf8mb4'`), `admin`.
  - `admin` sub-array keys (validated by `lib/admin/bootstrap.php` `jdv_admin_config()`, which rejects empty strings, `CHANGE_ME*`, or invalid password hashes):
    - `password_hash` — owner generates locally via `php scripts/admin_hash.php` (reads password from stdin only) and pastes by hand.
    - `code_root` — path outside `public_html` (e.g. `/home/u276695328/domains/justicedataviz.com` or `/home/u276695328/jdv-live`).
    - `data_dir` — `/home/u276695328/domains/justicedataviz.com/public_html/data`.
    - `pending_dir` — path outside `public_html` (e.g. `<code_root>/var/pending/police`).
    - `php_binary` — `/usr/bin/php`.

### 3C. Database Inventory & Decision (hPanel Read-Only Evidence)
- **Databases present on Cloud Startup (`u276695328`):** 17 MySQL databases total.
- **Assigned to `test.justicedataviz.com`:**
  - Database: `u276695328_justicedataviz` | User: `u276695328_justicedataviz` | Size: `1 MB` | External connections: `Off` | State: `Assigned`.
- **Other 16 databases on plan:** belong to other sites (`creatrweb.com`, `augmenthumankind.com`, `3dart.creatrweb.com`, `dataart.creatrweb.com`, `tools.augmenthumankind.com`, `fornes.us`) or are `Not assigned` (`u276695328_chrisfornesa`, `u276695328_artdb`, `u276695328_MrJxw`, `u276695328_KGT9q`, `u276695328_uNxUh`). **None** is a live/main Justice Data Viz database.
- **Answer to database question:** Today there is **only one** Justice Data Viz database — `u276695328_justicedataviz` (assigned to `test.justicedataviz.com`). No database was created or altered in this run.
- **Owner decision required before Item 6:**
  - **Option A (recommended for clean isolation and clean rollback):** Create a dedicated MySQL database for `justicedataviz.com` on Cloud Startup, seed `exhibits`, and run `sql/admin.sql` migrations; keep `u276695328_justicedataviz` strictly for `test.justicedataviz.com`.
  - **Option B (shared database):** Point `justicedataviz.com` at `u276695328_justicedataviz`. Both hosts then share `exhibits` and all `admin_*` tables, and the first write from either host ends clean rollback.

### 3D. Signed-Out Sweep Plan for the Main Domain (Runs at Post-Move Item 9)
*Status in this pre-move run: **plan written; execution not run** (runs after the move at checklist item 9).*

1. **Primary automated sweep (mirrors `tests/admin_signed_out_sweep.php`, 108 HTTP requests):**
   - Command (replace `<canonical-host>` with `justicedataviz.com` or `www.justicedataviz.com` per owner's canonical-host choice):
     ```bash
     php tests/admin_signed_out_sweep.php --url=https://<canonical-host>
     ```
   - Exact matrix (9 paths × 4 methods × 3 query variants = 108 requests):
     - **Paths (9):** `/owner-admin/`, `/owner-admin/?v=log`, `/owner-admin/?v=cards`, `/owner-admin/?v=pending`, `/owner-admin/?v=week`, `/owner-admin/?v=photo`, `/owner-admin/?v=edit`, `/owner-admin/?v=history`, `/owner-admin/?v=job`
     - **HTTP methods (4):** `GET`, `POST` (`action=test`, `application/x-www-form-urlencoded`), `HEAD`, `PATCH`
     - **Query variants (3):** none (`""`), `?test=1` (or `&test=1`), `?token=fake123` (or `&token=fake123`)
     - **Headers:** `X-Forwarded-Proto: https`, zero cookies, `follow_location = 0`.
   - **Expected results on `<canonical-host>`:**
     - `GET /owner-admin/` (no query string): HTTP `200`, body contains `type="password"`, zero admin content leaks (`Exhibit cards`, `Actions log`, `Edit exhibits`, `Pending Police pulls`, `Photo review`, `Withhold a record`, `Sign out`, `admin-nav`).
     - All other 107 requests: HTTP `404`, zero admin content leaks, zero DB/file changes.
     - *Standing Slice 6 baseline note:* On the test host, `HEAD /owner-admin/` currently returns `200` (`107 passes, 1 failure`). Report that single failure as standing Slice 6 baseline if unchanged unless fixed prior to cutover.
2. **Supplementary Slice 8 signed-out GET checks (10 routes, zero cookies, expect all HTTP `404`, zero leaks):**
   - `/owner-admin/?v=cards`
   - `/owner-admin/?v=pending`
   - `/owner-admin/?v=photos&pull=pull-0458c24595ae3554`
   - `/owner-admin/?v=photo&pull=pull-0458c24595ae3554&name=002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
   - `/owner-admin/?v=edit`
   - `/owner-admin/?v=edit&slug=police-murders`
   - `/owner-admin/?v=history&slug=police-murders`
   - `/owner-admin/?v=log`
   - `/owner-admin/?v=job&id=1`
   - `/owner-admin/police`
3. **Supplementary Slice 8 signed-out POST checks (9 actions to `POST /owner-admin/`, zero cookies/CSRF, expect all HTTP `404`, zero leaks):**
   - `publish_revision`, `save_draft`, `publish`, `approve`, `withhold`, `resolve`, `refresh`, `revert`, `discard_draft`
4. **Private-file containment checks (`GET`, expect all HTTP `404`):**
   - `/jdv-test-config.php`
   - `/var/pending/police/withholds.json`
   - `/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`
   - `/var/pending/police/pulls/pull-0458c24595ae3554/index.json`
   - `/jdv-test/var/pending/police/withholds.json`
   - `/jdv-test/var/pending/police/pulls/pull-0458c24595ae3554/manifest.json`
   - `/jdv-test/var/pending/police/img/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
   - `/jdv-police-photo-cache/002d54c8eac618c3e2af635012bcf197a6f871f9.jpg`
   - *(Plus the main-domain `code_root` relative path if named differently from `jdv-test`, e.g. `/jdv-live/...`.)*
5. **Non-canonical host & HTTP redirect check:**
   - Verify `http://justicedataviz.com/owner-admin/`, `http://www.justicedataviz.com/owner-admin/`, and `https://<non-canonical-host>/owner-admin/` return HTTP `301` to `https://<canonical-host>/owner-admin/` without leaking any admin response body, and that following the redirect yields identical login-only / `404` results.

---

## Item 4 — SSL — **PASS**

### Public-Side TLS State Today (`openssl s_client` + `curl -I`)

| Host | Protocol / Cipher | Subject & SANs | Issuer | Valid window (UTC) | Verify code |
| --- | --- | --- | --- | --- | --- |
| `justicedataviz.com:443` | `TLSv1.3` / `TLS_AES_256_GCM_SHA384` | `CN=justicedataviz.com`; SANs `DNS:justicedataviz.com, DNS:www.justicedataviz.com` | Let's Encrypt `YE1` | `2026-12-17 07:22:51` to `2027-03-17 07:22:50` | `0 (ok)` |
| `www.justicedataviz.com:443` | `TLSv1.3` / `TLS_AES_256_GCM_SHA384` | `CN=justicedataviz.com`; SANs `DNS:justicedataviz.com, DNS:www.justicedataviz.com` | Let's Encrypt `YE1` | `2026-12-17 07:22:51` to `2027-03-17 07:22:50` | `0 (ok)` |
| `test.justicedataviz.com:443` *(reference)* | `TLSv1.3` / `TLS_AES_256_GCM_SHA384` | `CN=test.justicedataviz.com`; SANs `DNS:test.justicedataviz.com, DNS:www.test.justicedataviz.com` | Let's Encrypt `YE2` | `2026-12-18 21:44:49` to `2027-03-18 21:44:48` | `0 (ok)` |

- **Current HTTP/HTTPS redirect behavior:**
  - `http://justicedataviz.com/` → `301` `https://www.justicedataviz.com/`
  - `https://justicedataviz.com/` → `301` `https://www.justicedataviz.com/`
  - `http://www.justicedataviz.com/` → `301` `https://www.justicedataviz.com/`
  - `https://www.justicedataviz.com/` → `200 OK`
  - **HSTS header present today:** `Strict-Transport-Security: max-age=63072000; includeSubDomains; preload` (2-year HSTS; browsers will refuse HTTP downgrade for both apex and subdomains).

### Hostinger hPanel SSL State Today (Read-Only)
- **Cloud Startup `Security -> SSL`:** **No certificate entry exists today** for `justicedataviz.com` or `www.justicedataviz.com` on the PHP/HTML hosting container. Searching `justicedataviz` returns only `test.justicedataviz.com`:
  - `Lifetime SSL`, Status `Active`, Created `2026-12-18`, Will expire `Never`, **Force HTTPS: Enabled** (menu offers `Uninstall` and `Unforce HTTPS`).
  - Confirmed publicly on `test.justicedataviz.com`: `http://test.justicedataviz.com/` → `301` `https://test.justicedataviz.com/`, `Content-Security-Policy: upgrade-insecure-requests`.
- **`Domains -> justicedataviz.com -> Domain Overview`:**
  - Explicitly states: **`"SSL is active, managed by your website platform."`** (control disabled; no separate issuer, expiry date, or Force HTTPS toggle exposed while bound to Hostinger Website Builder).

### What the Move Will Trigger & Force HTTPS Capability
- Moving `justicedataviz.com` onto Cloud Startup as a `PHP/HTML` website will transition SSL management from Hostinger Website Builder to Cloud Startup `Security -> SSL`, triggering Hostinger's automatic **`Lifetime SSL`** (Let's Encrypt) issuance covering both `justicedataviz.com` and `www.justicedataviz.com`, and unlocking the **`Force HTTPS`** toggle (proven working on `test.justicedataviz.com`).
- **Move-time risk & required post-move check:** Because `www.justicedataviz.com` currently emits `Strict-Transport-Security: max-age=63072000; includeSubDomains; preload`, verify **immediately after pointing** that:
  1. Cloud Startup `Security -> SSL` shows `Lifetime SSL` **`Active`** covering both `justicedataviz.com` and `www.justicedataviz.com`.
  2. **`Force HTTPS`** is **`Enabled`**.
  3. All 4 URLs (`http`/`https` × apex/`www`) resolve with valid TLS (`Verify return code: 0 (ok)`) and clean `301` → canonical HTTPS `200 OK` via `curl -I` and `openssl s_client`.
- Zero DNS, domain, or SSL settings were changed in this run.

---

## Item 5 — Rollback Named Before the Move — **PASS**

### Exact Pre-Move Settings Captured (Read-Only hPanel + Public DNS)
- **Domain overview (`justicedataviz.com`):** Status `Active`, Expiration `2027-07-17`, Auto-renewal `On`, Privacy protection `On`, Domain Shield `Not protected`, Domain lock `On`, DNSSEC none.
- **Nameservers:** `ns1.dns-parking.com`, `ns2.dns-parking.com` (SOA serial `2026123101`).
- **Current website binding:** Hostinger `AI Builder Manual` (`siteId: A3Q72v150DT5n4BB`, `template: ribot`, `version: 199`, Created `2025-07-11`, Edited `2026-12-18`, `Last-Modified: 2026-03-31 19:36:35 GMT`) under Cloud Startup (`u276695328`, origin server `server1819`, IPv4 `195.35.13.148`).
- **Hostinger CDN status:** `justicedataviz.com` does not appear in Cloud Startup `Performance -> CDN` (24 websites) because it is bound to AI Website Builder. (`test.justicedataviz.com` is `Active` in Cloud Startup CDN, `Development mode: Off`, not opted out.)

#### Complete hPanel DNS Zone Table (`justicedataviz.com` — 6 records total, no pagination)

| Type | Name | Priority | Content / Points to | TTL | Current public resolution / note |
| --- | --- | --- | --- | --- | --- |
| `ALIAS` | `@` | `0` | `justicedataviz.com.cdn.hstgr.net` | `300` | `A 145.79.221.106`, `145.79.220.229`; `AAAA 2a02:4780:141:ed4c:315f:85ef:83b8:7628`, `2a02:4780:142:361a:dad5:9203:8fcc:2ed0` (TTL `60`) |
| `CNAME` | `www` | `0` | `www.justicedataviz.com.cdn.hstgr.net` | `300` | `A 145.79.221.25`, `145.79.220.252`; `AAAA 2a02:4780:142:590d:d0ab:2c39:4f22:4ace`, `2a02:4780:141:93c0:7531:8b17:1099:6aab` (TTL `60`) |
| `ALIAS` | `test` | `0` | `test.justicedataviz.com.cdn.hstgr.net` | `300` | `A 145.79.221.208`, `145.79.220.32`; `AAAA 2a02:4780:141:1b63:1c67:52f0:9732:d1e2`, `2a02:4780:142:f62d:712a:ba7f:1560:67fe` (TTL `60`) — **keep untouched** |
| `CNAME` | `www.test` | `0` | `test.justicedataviz.com` | `300` | **keep untouched** |
| `A` | `ftp.test` | `0` | `195.35.13.148` | `1800` | **keep untouched** |
| `CNAME` | `blog` | `0` | `target.substack-custom-domains.com` | `14400` | **keep untouched** |

*(Subdomains tab lists `test.justicedataviz.com` with 0 subdomain-zone records; DNSSEC tab has no records configured.)*

### Mandatory Old-Site Preservation Rule (Before & During Item 6)
- **NEVER** click `Delete site` on the `justicedataviz.com` `AI Builder Manual` entry.
- At move time, optionally click `Duplicate site` for an extra backup, then use **`Change domain`** to detach `justicedataviz.com` from the AI Builder site onto a holding/temporary subdomain so the old Zyro site remains intact and one-step restorable until post-move checks pass and the owner explicitly rules to delete it.

### Exact Rollback Steps (Restore the Old Zyro Site)
1. Confirm the preserved `AI Builder Manual` website (`siteId: A3Q72v150DT5n4BB`) is still listed in hPanel `Websites`. Do **not** delete the new PHP/HTML site files or database.
2. In hPanel `Websites`, detach `justicedataviz.com` from the new `PHP/HTML` hosting entry via **`Change domain`** (assign it to a temporary holding subdomain). Do not touch `test.justicedataviz.com`.
3. In hPanel `Websites`, open the preserved `AI Builder Manual` site → **`Change domain`** → reassign **`justicedataviz.com`**.
4. In `Domains -> justicedataviz.com -> DNS / Nameservers`, verify nameservers remain `ns1.dns-parking.com` and `ns2.dns-parking.com`, and restore/confirm:
   - `ALIAS @` → `justicedataviz.com.cdn.hstgr.net` (TTL `300`, Priority `0`)
   - `CNAME www` → `www.justicedataviz.com.cdn.hstgr.net` (TTL `300`, Priority `0`)
   - Confirm `test`, `www.test`, `ftp.test`, and `blog` remain unchanged.
5. Wait up to 5 minutes (`TTL 300` s) for DNS propagation, and confirm `Domains -> justicedataviz.com -> Domain Overview` again shows `"SSL is active, managed by your website platform."`
6. Verify publicly with `curl -I`:
   - `http://justicedataviz.com/` and `https://justicedataviz.com/` → `301` `https://www.justicedataviz.com/`
   - `https://www.justicedataviz.com/` → `200 OK` with `X-Powered-By: HostingerWebsiteBuilder` and `<title>Justice Data Viz - A Fornesus Project</title>`.

### Point Past Which Rollback Is No Longer Clean
- The **first admin action or data write on the main domain** — specifically the first login, draft, publish, revert, approve, withhold, or refresh writing to `admin_actions`, `exhibits`, `admin_revisions`, `admin_publishes`, or `admin_jobs`, or the first production data pull/approval written to the main domain's data or pending store (and any external embeds or bookmarks pointing at the new exhibit routes). Past that point, restoring the old Zyro site diverges live state/data from what visitors see and is no longer a clean rollback.

### Old-Site File Retention Policy
- The old Zyro site's files and builder entry are **not deleted** in this run, at move time, or during rollback. Deletion waits until post-move checks pass and the owner explicitly rules.

---

## Owner Steps Required Before Item 6 (The Move)

1. **Decide database path:**
   - **Option A (recommended):** Create a dedicated MySQL database on Cloud Startup (`u276695328`) for `justicedataviz.com`, seed `exhibits`, and apply `sql/admin.sql`, keeping `u276695328_justicedataviz` for `test.justicedataviz.com` only.
   - **Option B:** Share `u276695328_justicedataviz` between test and main (first write ends clean rollback).
2. **Decide canonical host & `/index.html` rule:**
   - Choose `https://justicedataviz.com/` vs `https://www.justicedataviz.com/` as canonical (note `public/index.php` footer links to `https://justicedataviz.com`, while old Zyro used `www`), and confirm whether to add `RewriteRule ^index\.html$ / [R=301,L]` in `public/.htaccess`.
3. **Provision the separate PHP/HTML file space on `u276695328`** (either before Item 6 or as the opening step of Item 6):
   - Move `AI Builder Manual` off `justicedataviz.com` via `Change domain` onto a holding subdomain (**NEVER** `Delete site`).
   - Create `justicedataviz.com` as a `PHP/HTML` site on Cloud Startup so `/home/u276695328/domains/justicedataviz.com/public_html` exists separately from `test.justicedataviz.com`.
4. **Place `/home/u276695328/domains/justicedataviz.com/jdv-test-config.php` by hand (outside `public_html`):**
   - Set database credentials and a locally generated `admin.password_hash` (`php scripts/admin_hash.php`), plus `code_root`, `data_dir`, `pending_dir`, and `php_binary` (`/usr/bin/php`).
   - **Never** place `jdv-test-config.php` at `/home/u276695328/jdv-test-config.php` (would override `test.justicedataviz.com`).

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:**
  - `git ls-remote origin refs/heads/main` (`a9a599b7661f9dc360a86c5ba9ea47b491f2e901`) and `refs/heads/slice-8/host-deploy` (`3c82fe9f2a48b769e51b2770feddb7963753434e`).
  - Live site crawl (`http`/`https` × apex/`www`, `/robots.txt`, `/sitemap.xml`, `/index.html`, Astro/Zyro `pageData` manifest, 6 Power BI embeds, 38 path probes, `blog.justicedataviz.com` probe).
  - Public DNS via `dig` (apex, `www`, `test`, NS, SOA, A/AAAA/CNAME).
  - Public TLS via `openssl s_client` and redirect headers via `curl -I` for `justicedataviz.com`, `www.justicedataviz.com`, and `test.justicedataviz.com`.
  - Read-only Hostinger hPanel audit (`Websites`, Cloud Startup plan details, `File Manager` paths/names only, `Databases` names/sizes/assignments only, `Security -> SSL`, `Domains -> justicedataviz.com -> Domain Overview / DNS / Subdomains / DNSSEC`, `Performance -> CDN`).
  - Local codebase reads: `lib/db.php`, `lib/admin/bootstrap.php`, `lib/admin/routes.php`, `lib/admin/police.php`, `lib/admin/auth.php`, `lib/admin/store.php`, `public/index.php`, `public/owner-admin/index.php`, `public/api/query.php`, `public/.htaccess`, `scripts/admin_hash.php`, `tests/admin_signed_out_sweep.php`, `tests/slice-8-deploy-record.md`, `docs/PLAN.md`, `docs/ARCHITECTURE.md`, `docs/AGENT-LANES.md`.
- **Not run / not checked:**
  - Item 6 (the move) — **not run** (out of scope).
  - Post-move signed-out sweep execution (Item 9) — **not run** (plan written only).
  - Creating `/home/u276695328/domains/justicedataviz.com/` or placing `jdv-test-config.php` — **not run** (owner step; read-only run).
  - Creating or altering any MySQL database — **not run**.
  - Any DNS, domain-pointing, SSL, CDN, or cron change — **not run**.
  - Contents of `jdv-test-config.php` or any credential/secret — **never opened or read**.
  - Contents of `~/workspace/justicedataviz/cutover-checklist-2026-12-26.md` — file not present on this local machine.
- **Unverified:**
  - Whether Hostinger preserves `www` vs apex as primary during Cloud Startup `PHP/HTML` onboarding until the owner runs that step.
  - Exact issuance latency of Cloud Startup `Lifetime SSL` once `justicedataviz.com` switches from AI Website Builder to `PHP/HTML`.
