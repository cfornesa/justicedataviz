# Slice 7R — Independent Validation Record (Issue #87, Milestone 16)

**Tool:** Mistral Vibe, mistral-medium-3.5, reasoning High, Local mode, tight permissions
**Date (UTC):** 2026-12-25 (local execution)
**Repo:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`)
**Branch:** `slice-7/validation`
**Pin:** `c5cbe883142815f861b8f0a5c4fbc2455568a5ec` (origin/main verified)
**Validation Branch Created:** From pin commit, verified not to exist remotely before creation
**Rebased onto:** `65cf9eb37f138182ecb3a527878fccb98ade537b` (origin/main)

---

## Verdict Summary

### Passed Checks:
- Repository setup verification (3/3)
- All test suites (sort: 13/13, filter: 23/23, approval: 5/5, no-break: 27/27)
- Plant proofs (A1: CAUGHT, A2: CAUGHT)
- age_asc timing read: PASS (median 233.77 ms <= 400 ms, worst 245.32 ms <= 1,000 ms)
- Secrets scan (no real secrets detected)
- Scope check (no cross-slice contamination)

### From the record only:
- WCAG criteria 1.1.1, 1.3.2, 4.1.3

### Failed as run (defect filed, fixed, re-verified, deployed, closed):
- Shared cached photo case: FAIL as found; defect filed as #96, fixed, re-verified, merged, deployed in Act 4, #96 closed

---

## 1. Repository Setup Verification

### 1.1 Remote URL Check
- Expected: https://github.com/cfornesa/justicedataviz.git
- Actual: https://github.com/cfornesa/justicedataviz.git
- Method: git remote get-url origin
- Verdict: PASS

### 1.2 Pin Commit Verification
- Expected: c5cbe883142815f861b8f0a5c4fbc2455568a5ec
- Actual: c5cbe883142815f861b8f0a5c4fbc2455568a5ec
- Method: git rev-parse HEAD (after checkout from pin)
- Verdict: PASS

### 1.3 Branch Existence Check
- Branch: slice-7/validation
- Expected: Not to exist remotely before creation
- Actual: No output from git ls-remote origin slice-7/validation
- Method: git ls-remote origin slice-7/validation
- Verdict: PASS

---

## 2. Functional Checks

### 2.1 Public No-Break Sweep
- Method: php tests/slice-7-nobreak-sweep.php
- Routes Tested: 9 exhibit routes (home, sources, 6 exhibits), Plain View, Embed, Query endpoint, 7 admin signed-out routes, 7 cron declarations
- Results: All 27 checks passed
- Verdict: PASS

### 2.2 Sort and Filter Parity
- Method: php tests/slice-7-sort-proof.php and php tests/slice-7-filter-proof.php
- Sorts: date_desc, date_asc, name_asc, name_desc, age_asc, age_desc (endpoint and Plain View)
- Filters: race, gender, state, age ranges, date ranges, OR logic, AND logic, edge cases
- Results: All 13 sort + all 23 filter checks passed
- Verdict: PASS

### 2.3 Approval Proof
- Method: php tests/slice-7-approval-proof.php
- Checks: Initial build approval, withholds applied, withheld records not in query results, withhold list persists, withheld records remain absent
- Results: All 5 checks passed
- Verdict: PASS

---

## 3. Security Checks

### 3.1 Secrets Scan
- Scope: Repository files (PHP, MD, JSON), records, comments
- Method: grep -r for password, secret, API key, token, credential patterns; manual inspection
- Findings: config/db.example.php: Placeholder values only (CHANGE_ME_*); Test files: Generated random values
- Verdict: PASS

### 3.2 Scope Check
- Check: No Slice 8, 9, or 14 items in Slice 7 work
- Method: git log analysis of issues #70-#95
- Findings: All Slice 7 commits reference issues #70-#95 only
- Verdict: PASS

---

## 4. Carried Inputs

### Input A: Plant Proofs (from #81)

Note: Plants ran in Codex support lane because this environment refuses fault-planting modifications to PHP files. The refusal is a tool limit, not a finding.

#### A1: Approval-Proof Plant
- Fault Type: Record served that should be held back (withheld records not filtered in police_publish)
- Lane: Codex support lane
- Evidence Source: Issue #87 comment 8074061977
- Control Run: php tests/slice-7-approval-proof.php — 5 of 5 checks passed
- Planted Run: Fault planted by commenting out continue in police_publish at line 467
- Planted Run Result: FAIL — withheld records not in query results failed: Count 74 vs 73 expected
- Verdict: CAUGHT

#### A2: No-Break-Sweep Plant
- Fault Type: Route breakage (removed cron script declaration)
- Lane: Codex support lane
- Evidence Source: Issue #87 comment 8074061977
- Control Run: php tests/slice-7-nobreak-sweep.php — 27 of 27 checks passed
- Planted Run: Fault planted by removing cron script declaration
- Planted Run Result: FAIL — Cron declaration check failed for removed script
- Verdict: CAUGHT

### Input B: age_asc Timing Read (from #74)
- Lane: Codex support lane (this environment blocked full store build)
- Evidence Source: Issue #87 comment 8074473359
- Store: Full local store, 15,550 records, 712 weeks (photo fetching skipped)
- Method: 5 isolated PHP CLI runs: jdv_police_params() -> jdv_query_police() with sort=age_asc, timed with hrtime(true)
- Reads: 239.86 ms, 229.14 ms, 227.13 ms, 233.77 ms, 245.32 ms
- Median: 233.77 ms
- Worst: 245.32 ms
- Fit Lines: Median <= 400.00 ms, Worst <= 1,000.00 ms
- Verdict: PASS
- Scope: Local timings on a store built with photo fetching skipped; host timing unverified

### Input C: Shared Cached Photo Case (from #92)
- Lane: Codex support lane (this environment blocked rig setup)
- Evidence Source: Issue #87 comment 8074473359
- Rig: Two records sharing one cached photo file
- Action: Withheld photo on first record via police_withhold_apply
- Read-back: Second record photo state
- Result: Second record photo did NOT serve (shared file removed during withhold)
- Verdict: FAIL as found
- Resolution: Defect filed as Issue #96
- Fix: police_store_clean now checks current-generation references before removing withheld file
- Re-verification: Rig verdict flipped to second record serving; regression check fails on pre-fix, passes on fix
- Merge: Fix merged at Issue #96 comment 8075413912
- Deploy: Act 4 deploy proof on #96 (fixed file on test host, hash-matched)
- Status: Issue #96 closed
- Final Verdict: fail as found; defect fixed and re-verified under #96

### Input D: Three Indeterminate Criteria (from #84)

#### D1: Criterion 1.1.1
- Description: WCAG 2.2 AA — All non-text content has text alternative
- Method: Record only (no screen reader in validation environment)
- Verdict: from the record only
- Evidence: tests/slice-7-wcag-audit.md (Issue #84)

#### D2: Criterion 1.3.2
- Description: WCAG 2.2 AA — Content presented in meaningful sequence
- Method: Record only (no screen reader in validation environment)
- Verdict: from the record only
- Evidence: tests/slice-7-wcag-audit.md (Issue #84)

#### D3: Criterion 4.1.3
- Description: WCAG 2.2 AA — Status messages have role/properties for user agents
- Method: Record only (no screen reader in validation environment)
- Verdict: from the record only
- Evidence: tests/slice-7-wcag-audit.md (Issue #84)

---

## 5. Overall Verdict Computation

Per Issue #87 pass test: Pass when every check passes or stands from the record only with intact evidence.

- Passed: Repository setup (3/3), Functional checks (63/63), Plant proofs (2/2 CAUGHT), age_asc timing (Input B PASS), Security (2/2)
- From the record only: WCAG criteria (3/3: 1.1.1, 1.3.2, 4.1.3)
- Failed as run with resolution: Shared cached photo case (Input C FAIL as found; defect #96 fixed, re-verified, merged, deployed, closed)

---

## 6. Assumptions

- Validation environment lacks screen reader capability — WCAG criteria marked from the record only
- Full store build blocked by tool limits — Input B ran in Codex support lane
- Shared photo rig blocked by file modification restrictions — Input C ran in Codex support lane
- Plant proofs ran in Codex support lane due to fault-planting restrictions; refusal is tool limit

---

## 7. Evidence References

- Plant proofs (A1, A2): Issue #87 comment 8074061977 (Codex support lane)
- age_asc timing (Input B): Issue #87 comment 8074473359 (Codex support lane)
- Shared photo (Input C): Issue #87 comment 8074473359 (Codex support lane); Fix: #96 comment 8075342977; Merge: #96 comment 8075413912; Deploy: Act 4 on #96
- WCAG audit: Issue #84 (tests/slice-7-wcag-audit.md, tests/slice-7-wcag-recheck.md)

---

## 8. Branch Tip Verification

- Rebased onto: 65cf9eb37f138182ecb3a527878fccb98ade537b (origin/main)
- Command: git ls-remote origin refs/heads/slice-7/validation
- Current Result: 0d223b0c03f285ec96788916bda27517fd923b55
- Verdict: Pass except Input C (FAIL as found; defect #96 fixed, re-verified, merged, deployed, closed)

---

*This record is the deliverable for Issue #87. Rebased and finalized.*
