# Architecture

Ruled by the owner, Dec 18, 2026, subject to the Slice 0 fit test. Full text: PLAN.md section 11.

## Host

One host only: Hostinger Cloud Startup. Domain, files, database, and cron all live on this one account. No second serving path, no split stack. The domain is justicedataviz.com.

## Stack

- PHP and MySQL (MariaDB). No framework, no build step, no Node.
- Three.js for the exhibit spaces, inside exhibit pages only.
- One shared responsive CSS shell, mobile-first. The home page is plain exhibit cards. The site stays simple and not flashy, and every exhibit must work on any screen size and device.

## The exhibits table

One table, `exhibits`. One row per exhibit.

Fields: `id`, `slug`, `title`, `description`, `html`, `css`, `js`, `source_name`, `source_url`, `credit_line`, `data_path`, `updated_at`, `published`, `sort_order`, `embed_theme_default`.

A page request reads one row by slug and prints it into the shared page shell: CSS in the head, HTML in the body, JS at the end. Metadata fields are escaped on output. The HTML, CSS, and JS fields print as stored; they are owner-authored code, and only the owner writes rows.

## Data files

Source data never lives in the exhibits table. Each exhibit has a pipeline script that pulls its source, keeps only the fields the exhibit uses, and writes small dated JSON files (one per time window). The exhibit row points at its data file through `data_path`.

Why: Gaza holds 72,835 name records. ICE source files hold millions of rows before aggregation. Vera holds one row per county per year. Records in the table would bloat it and slow every page. JSON files serve fast and cache well.

A failed pull keeps the last good file and flags the exhibit as stale on the Data and Sources page. A pipeline never publishes an empty exhibit.

## Query layer

Added Dec 20, 2026 (Slice 5, rulings R1 to R10 on issue #41). Police is the first exhibit on it.

- Store: the approved week files and the room index in `public/data/`. This is the query store. The one-table rule stands: no new table, no copy, no second write in the approval path.
- Pending: the pending store (`var/pending/police`) is never opened by any query code. An unapproved week is invisible to every query.
- Integrity: each week file is checked against its index SHA-256 on read. A week that fails is excluded and listed in `period.excluded_weeks`, never silently dropped or counted.
- Endpoint: `GET /api/query.php?exhibit=police-murders`, schema `jdv-query/1`, read-only. Fields: `from`, `to` (YYYY-MM-DD, incident date, inclusive, both or neither), `race[]`, `gender[]`, `state[]`, `age_min`, `age_max`, `batch`, `v`, or `meta=1`. Any other field: HTTP 400 `unknown_field`. A badly formed value: 400 `bad_value`.
- Batches: fixed at 20. Sort is date descending, then name ascending by byte order, then file position ascending.
- Rules: AND across fields, OR inside one field. Age is one inclusive range; a missing or non-numeric age never matches an age bound. No `from` or `to` means the latest approved week.
- Counts: counted from the approved store, never estimated. The source all-time figure stays labelled as a source figure.
- Cache: `Cache-Control: no-cache`. The client reads `meta` first and adds the store version `v` to every query.
- Later exhibits: the shape is exhibit-neutral. `lib/query/_registry.php` maps an exhibit slug to its adapter. Only `police-murders` is registered. Gaza (Slice 8) and ICE (Slice 10) may register later, each by its own issue.
- Fit check line: F1 median 400 ms or less; F2 worst 1,000 ms or less; F3 peak memory 64 MB or less and under half the host memory limit; F4 batch 25 KB or less raw, meta 100 KB or less raw; F5 first rendered batch 2.0 s desktop, 3.0 s phone. Proven on a synthetic store of about 15,550 records, never served.
- Recorded fallback, only on a fit fail: first a MySQL projection rebuilt from the approved files behind the same `jdv_query_police` (a store swap, owner ruling). Only if that also fails, browser filtering for Police and Gaza only (owner ruling). Neither switch is silent.

## Embeds

The exhibit route with an embed flag strips the site chrome and adds the fixed credit footer: exhibit name, source credit, update date, link back to the full exhibit. A separate exhibits subdomain is optional, not required. All embeds load from the one host, so one data update reaches every embedded copy.

## Refresh split

Light pulls run as Hostinger cron PHP scripts: Tech for Palestine (daily), Mapping Police Violence (weekly), Media Mentions scrape (weekly). Heavy transforms run off the host and upload only the finished small JSON: ICE aggregation, TMK spreadsheet conversion, Vera and BJS yearly files. Data prep may happen elsewhere. Serving never splits.

## Security rules

- The database password never appears in a prompt, an issue, a commit, or this repo. Connection values live outside the repo, in the host configuration.
- All database queries use prepared statements.
- No public input reaches the exhibits table. Rows are written through phpMyAdmin or a password-held admin page only.

## Fit test (Slice 0, gates this architecture)

One real exhibit page on a Hostinger test path, with one real data file. Pass lines: page loads on phone and desktop; the 3D space runs; the embed route shows the credit footer; one cron refresh writes a new data file and a new update date. If the fit test fails, this architecture reopens.
