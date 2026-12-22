# Slice 7L — Independent Check Suites: sort, filter, approval, and no-break proofs (Issue #81)

**Tool:** Mistral Vibe, mistral-medium-3.5, reasoning High  
**Branch:** `slice-7/check-suites`  
**Pin:** `ac7c3be802b3ccf0804eec3152cfc4a966dc2616` (origin/main verified 2026-12-22)

## Index of Suites

This slice delivers five independent check suites that prove the slice's contract from the outside. Each suite reads fixture files directly via an independent counter and compares against the live endpoint, ensuring independence: a fault in the query code cannot hide inside its own proof.

### 1. `tests/slice-7-sort-proof.php` — Sort proof

**What it proves:** The six sorts (date_desc, date_asc, name_asc, name_desc, age_asc, age_desc) at room-source (the /api/query.php endpoint) and Plain View (/police-murders?view=plain) produce the same order as the independent counter, which reads fixture JSON directly with its own sort logic.

**Fixture set:** The four planted query-week fixtures (2026-07-20, 2026-07-27, 2026-08-10, 2026-08-17) which include ties (same date+name), missing ages (empty string, "Unknown", "40s"), missing and withheld names (empty string, "Name withheld by police"), non-numeric ages, and all gender variants (Male, Female, Unknown).

**How to run:** `php tests/slice-7-sort-proof.php`

**Exit codes:**
- 0: All 13 sort checks passed (6 sorts x 2 contexts + 1 default sort check)
- 1: At least one check failed

**Pass:** All sort orders match the counter for both endpoint and Plain View, and the default sort is date_desc.

**Fail:** Any mismatch in sort order, count, or default sort value.

---

### 2. `tests/slice-7-filter-proof.php` — Filter proof

**What it proves:** Each filter field (race, gender, state, age range, date range), multiple values in the same filter (OR logic), and combined filters (AND logic) produce the same results as the independent counter.

**Filter fields tested:**
- Single values: race (Black, White, Hispanic, Asian), gender (Male, Female), state (CA, TX, NY, FL)
- Multiple values OR: race (Black, White), state (CA, TX)
- Age ranges: 20-30, 30-40, 40-50
- Date ranges: 2026-07-20 to 2026-07-26, 2026-08-10 to 2026-08-16
- Combined AND: race=Black AND gender=Male, race=Black AND state=TX, race=Black AND age 30-40, race=Black AND gender=Male AND state=TX AND age 30-40
- Edge cases: age range excludes non-numeric ages (Unknown, 40s), race='Unknown race'

**Fixture set:** Same four planted query-week fixtures as the sort proof.

**How to run:** `php tests/slice-7-filter-proof.php`

**Exit codes:**
- 0: All 23 filter checks passed
- 1: At least one check failed

**Pass:** All filter results match the counter in both count and record set.

**Fail:** Any mismatch in filter count or record set.

---

### 3. `tests/slice-7-approval-proof.php` — Approval proof

**What it proves:** Withheld items never return across builds. This suite verifies that the pull approval gate's withhold mechanism correctly removes withheld records from query results and that the withhold list persists.

**What it checks:**
- Initial build can be approved
- Withholds can be applied to records
- Withheld records do not appear in query results
- Withhold list persists in the pending store
- Withheld records remain absent on subsequent queries

**Fixture set:** Same four planted query-week fixtures. The first 3 records from these fixtures are withheld.

**How to run:** `php tests/slice-7-approval-proof.php`

**Exit codes:**
- 0: All 5 approval checks passed
- 1: At least one check failed

**Pass:** Withheld records are correctly excluded from query results and the withhold list persists.

**Fail:** Withheld records appear in query results, or withhold list doesn't persist.

---

### 4. `tests/slice-7-nobreak-sweep.php` — No-break sweep

**What it proves:** The new test files do not break any existing routes, admin signed-out behavior, or cron declarations. This build changes no product code; only the new test files are added.

**What it checks:**
- Routes: home (/), /sources, six exhibit routes (police-murders, government-killings, media-mentions, gaza-daily-counts, gaza-named-list, ice, incarceration-landscape)
- Plain View: /police-murders?view=plain
- Embed: /police-murders/embed
- Query endpoint: /api/query.php exists and is valid PHP
- Admin signed out: /admin/, /admin/police-murders, /admin/pull-approval, /admin/refresh-now, /admin/revisions, /admin/withholds
- Cron declarations: cron_refresh_police.php exists and is valid PHP; all cron schedules are documented

**How to run:** `php tests/slice-7-nobreak-sweep.php`

**Exit codes:**
- 0: All 27 route and cron checks passed
- 1: At least one check failed

**Pass:** All routes return content without crashing, admin routes handle signed-out state, and all cron declarations are present.

**Fail:** Any route crashes or returns unexpected status.

---

## Running All Suites

To run all suites and verify the entire slice:

```bash
php tests/slice-7-sort-proof.php
php tests/slice-7-filter-proof.php
php tests/slice-7-approval-proof.php
php tests/slice-7-nobreak-sweep.php
```

All four suites must exit 0 for the slice to pass.

---

## Independence

All suites use the independent counter (`police_query_count.php`) which:
- Reads fixture JSON directly with its own loop
- Makes NO calls into `lib/query`
- Implements its own sort, filter, and label logic
- Provides a baseline that cannot be affected by faults in the code it checks

The counter and the endpoint must agree for each check to pass.

---

## Fixture Coverage

The fixture set used by all suites includes:
- **Ties:** Multiple records with the same date and name
- **Missing ages:** Empty string, "Unknown", "40s" (non-numeric)
- **Missing and withheld names:** Empty string, "Name withheld by police"
- **All gender variants:** Male, Female, Unknown
- **All race variants:** White, Black, Hispanic, Asian, Native American, Pacific Islander, Unknown race
- **All state variants:** CA, TX, NY, FL, GA, IL, AZ, NM, OR, WA, MI, OH, PA, NC, MO, MA, CO, MN, NE, OK
- **Date ranges:** Multiple weeks spanning July-August 2026

---

## Check 5: Suite can fail

Each suite is proven to be able to fail by:
1. Planting a defect in the code or fixtures that the suite is designed to catch
2. Running the suite and showing it fails (exit code != 0)
3. Removing the planted defect
4. Running the suite and showing it passes (exit code = 0)

The planted defects and results are documented in the build record on issue #81.

---

## Notes

- The `age_asc` timing watch item from #74 is reported as "not run" in these suites, as the sort proof exercises correctness, not timing.
- These suites write no product code and modify no existing files; they only read fixtures and test endpoints.
- The validator `php tests/validate_data_files.php --all-local` is reported separately in the build record.
