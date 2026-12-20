# Slice 5C — Query Checks, Fixtures, and Hand-Count Proof (Issue #43)

Tool: Mistral Vibe, mistral-medium-3.5, reasoning High
Branch: slice-5/query-checks
Pin: 8c47df3dcf739ff972a066a209fa3c5f68a5d4d8

## GET-only Checks for Host Validation (#51) Reuse

The following checks are designed to be run via HTTP GET requests only. They are suitable for reuse by the host validation lane (#51).

### 1. Basic Endpoint Response
- **Request**: `GET /api/query.php?exhibit=police-murders`
- **Expected**: HTTP 200, JSON response with `schema: jdv-query/1`
- **Purpose**: Verify endpoint is operational

### 2. Empty Filter Set (Default - Latest Week)
- **Request**: `GET /api/query.php?exhibit=police-murders&meta=1`
- **Expected**: HTTP 200, JSON with `approved_weeks` array, `facets`, `store_version`
- **Purpose**: Verify metadata endpoint returns approved weeks

### 3. Full Week Range Query
- **Request**: `GET /api/query.php?exhibit=police-murders&from=2026-08-10&to=2026-08-16`
- **Expected**: HTTP 200, `period.from=2026-08-10`, `period.to=2026-08-16`, `period.weeks_in_period=[2026-08-10]`, `match_count` = count for that week (20), `period_count` = 20
- **Purpose**: Verify full-week range returns correct counts

### 4. Single Day Query
- **Request**: `GET /api/query.php?exhibit=police-murders&from=2026-08-10&to=2026-08-10`
- **Expected**: HTTP 200, `match_count` = number of records on 2026-08-10 (4), `period_count` = 4
- **Purpose**: Verify single-day range returns that day's records only

### 5. Race Filter
- **Request**: `GET /api/query.php?exhibit=police-murders&race[]=Black`
- **Expected**: HTTP 200, `match_count` > 0, all returned records have `race=Black`
- **Purpose**: Verify race filter works

### 6. State Filter
- **Request**: `GET /api/query.php?exhibit=police-murders&state[]=TX`
- **Expected**: HTTP 200, `match_count` > 0, all returned records have `state=TX`
- **Purpose**: Verify state filter works

### 7. Age Range Filter
- **Request**: `GET /api/query.php?exhibit=police-murders&age_min=30&age_max=40`
- **Expected**: HTTP 200, `match_count` > 0, all returned records have age between 30-40 (numeric only, excludes Unknown and 40s)
- **Purpose**: Verify age range filter works

### 8. Combined Filters
- **Request**: `GET /api/query.php?exhibit=police-murders&race[]=Black&state[]=TX&age_min=30&age_max=40`
- **Expected**: HTTP 200, all returned records match ALL criteria (AND logic)
- **Purpose**: Verify combined filters work with AND logic

### 9. Multiple Races (OR)
- **Request**: `GET /api/query.php?exhibit=police-murders&race[]=Black&race[]=White`
- **Expected**: HTTP 200, all returned records have race=Black OR race=White
- **Purpose**: Verify multiple values in same filter work with OR logic

### 10. Batch Navigation
- **Request**: `GET /api/query.php?exhibit=police-murders&from=2026-07-27&to=2026-08-02&batch=2`
- **Expected**: HTTP 200, `batch.number=2`, `batch.size=20`, `batch.count` = 5 (for 25-record week), `batch.total=2`
- **Purpose**: Verify batch pagination works for multi-page results

### 11. Empty Result Set
- **Request**: `GET /api/query.php?exhibit=police-murders&race[]=NonExistentRace`
- **Expected**: HTTP 200, `match_count=0`, `records=[]`, `batch.total=0`
- **Purpose**: Verify empty result set returns HTTP 200 with empty records

### 12. Unknown Field
- **Request**: `GET /api/query.php?exhibit=police-murders&unknown_field=value`
- **Expected**: HTTP 400, JSON with `error.code=unknown_field`
- **Purpose**: Verify unknown fields are rejected

### 13. Bad Value
- **Request**: `GET /api/query.php?exhibit=police-murders&age_min=abc`
- **Expected**: HTTP 400, JSON with `error.code=bad_value`, `error.field=age_min`
- **Purpose**: Verify bad values are rejected

### 14. Bad Method
- **Request**: `POST /api/query.php`
- **Expected**: HTTP 405, `Allow: GET, HEAD` header
- **Purpose**: Verify only GET and HEAD methods are allowed

### 15. Too Long Query
- **Request**: `GET /api/query.php?exhibit=police-murders&` + (query string > 1000 characters)
- **Expected**: HTTP 414, JSON with `error.code=too_long`
- **Purpose**: Verify over-long queries are rejected

### 16. HEAD Method
- **Request**: `HEAD /api/query.php?exhibit=police-murders&meta=1`
- **Expected**: HTTP 200, no body, `Content-Type: application/json` header
- **Purpose**: Verify HEAD method works and returns no body

### 17. Sort Order Verification
- **Request**: `GET /api/query.php?exhibit=police-murders&from=2026-08-23&to=2026-08-23`
- **Expected**: HTTP 200, records sorted by date DESC, then name ASC, then file order (position)
- **Purpose**: Verify R2 sort order (date DESC, name ASC, position ASC)

### 18. Unknown Age with Bounds
- **Request**: `GET /api/query.php?exhibit=police-murders&age_min=10&age_max=99`
- **Expected**: HTTP 200, records with `age=Unknown` or `age=40s` are NOT in results
- **Purpose**: Verify Unknown and 40s ages never match when bounds are set

### 19. Unknown Age without Bounds
- **Request**: `GET /api/query.php?exhibit=police-murders&race[]=Asian`
- **Expected**: HTTP 200, records with `age=Unknown` and `race=Asian` ARE in results
- **Purpose**: Verify Unknown ages appear when no age bounds are set

### 20. Withheld Photo
- **Request**: `GET /api/query.php?exhibit=police-murders&from=2026-07-20&to=2026-07-26`
- **Expected**: HTTP 200, at least one record has `image_url=""` and no `image_cached` field
- **Purpose**: Verify withheld photos are returned with empty image_url and no image_cached

---

## Fixtures Created

1. **query-week-2026-07-27.json** - 25 records (pages into 2 batches: 20 + 5)
   - Includes ages: 19, 20, 22-50, Unknown, 40s
   - Multiple races: White, Black, Hispanic, Asian, Native American
   - Multiple genders: Male, Female
   - Multiple states: NY, CA, TX, IL, AZ, CO, MI, FL, etc.
   - Two records with same date (2026-08-02) and different names

2. **query-week-2026-07-20.json** - 20 records
   - Includes withheld photo (Person Withheld - image_url="", no image_cached)
   - Includes Unknown ages
   - Includes 40s age
   - Two records with same name (Dual Name) on different dates

3. **query-week-2026-08-10.json** - 20 records (from existing planted fixtures)
   - Real MPV data format
   - Some records with photos, some without

4. **query-week-2026-08-17.json** - 15 records
   - Two records with same date AND same name (Same Day Name)
   - Diverse states: MA, WA, OR, MN, MO, NE, OK, PA, etc.
   - Diverse races: White, Black, Hispanic, Asian
   - Diverse genders: Male, Female
   - Includes Unknown and 40s ages

---

## Count Verification

The independent counter (`police_query_count.php`) provides:
- `match_count`: Number of records matching all filters
- `period_count`: Number of records in the date range (before applying other filters)
- `records`: Array of all matching records sorted in R2 order

This is used by `police_query_test.php` to verify that endpoint counts match the independent count.
