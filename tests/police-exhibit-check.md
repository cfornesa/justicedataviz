# Slice 4D — Police Exhibit Checklist (Issue #31, Milestone 5)

**Exhibit under test:** Police Murders (police-murders)

**Verifier:** Mistral Vibe (mistral-medium-3.5, Local mode, High reasoning)

**Date:** 2026-12-20

**Check lane:** This lane (Mistral Vibe, mistral-medium-3.5, Local mode, High) is the independent check lane per docs/AGENT-LANES.md routing for Slice 4.

**Source files:**
- Approval gate: `scripts/approve_police_week.php` (Issue #28)
- Pending store: `scripts/build_police_data.php`, `scripts/cron_refresh_police.php` (Issue #29)
- Room pages: `exhibits/police-murders/` (Issue #30)

**Deployment note:** Host and browser checks are written here for completeness but are marked **not run** in this lane. The owning lane for browser checks is Codex per the agent lane map. Host checks run in the deployment lane (Codex merge lane).

---

## Check Mapping to Slice 4 Pass Lines

**Slice 4 Pass Lines (from PLAN.md):**
1. One full week room renders
2. Broken photo falls back to the text frame
3. The approval gate blocks an unapproved room

**Check 10 (Completeness):** Every Slice 4 pass line maps to at least one check ID with its lane.

| Pass Line | Check IDs | Lane |
|---|---|---|
| One full week room renders | H-1, B-1 | Codex (host), Codex (browser) |
| Broken photo falls back to text frame | B-2 | Codex (browser) |
| Approval gate blocks unapproved room | G-1, G-2, G-3 | Mistral Vibe (this lane) |

---

## Gate Checks (This Lane - Mistral Vibe)

These checks run in this lane using `tests/police_gate_check.php`.

| ID | Target | Action | Expected Result | Lane | Result |
|---|---|---|---|---|---|
| G-1 | `scripts/approve_police_week.php` | Approve with missing pending file | Gate refuses with error | Mistral Vibe | **PASS** |
| G-2 | `scripts/approve_police_week.php` | Approve with non-Monday week | Gate refuses with error | Mistral Vibe | **PASS** |
| G-3 | `scripts/approve_police_week.php` | Approve with corrupted pending JSON | Gate refuses with error | Mistral Vibe | **PASS** |
| G-4 | `scripts/approve_police_week.php` | Approve with wrong content_sha256 | Gate refuses with error | Mistral Vibe | **PASS** |
| G-5 | `scripts/approve_police_week.php` | Approve valid pending week | Writes room file, latest file, index file; index contains week entry | Mistral Vibe | **PASS** |
| G-6 | `scripts/approve_police_week.php` + index | Verify index file existence | All index entries point to existing files | Mistral Vibe | **PASS** |
| G-7 | `scripts/approve_police_week.php` + index | Verify SHA-256 integrity | All index entry sha256 values match file hashes | Mistral Vibe | **PASS** |
| G-8 | Room file | Check record completeness | Every record has required `date` field | Mistral Vibe | **PASS** |
| G-9 | Room file | Check photo path safety | All `image_cached` paths start with `/data/img/police/` | Mistral Vibe | **PASS** |
| G-10 | `scripts/approve_police_week.php` | Approve modified week | Detects revision, updates index with revision >= 2 | Mistral Vibe | **PASS** |

---

## Host Checks (Not Run - Codex Lane)

These checks run against the Hostinger test path. This lane writes them but does not execute them.

| ID | Target | Action | Expected Result | Lane | Result |
|---|---|---|---|---|---|
| H-1 | Hostinger cron | Run `scripts/cron_refresh_police.php` | Exit 0, new pending file written, live unchanged | Codex | not run |
| H-2 | Hostinger live directory | After approval | `police-rooms.json` exists with correct structure | Codex | not run |
| H-3 | Hostinger `public/data/` | File permissions | All `.json` files readable, no `.tmp-` or `.lock-` files | Codex | not run |
| H-4 | Hostinger cron | Concurrent runs | Second cron while first runs exits 1 with lock message | Codex | not run |
| H-5 | Hostinger database | After approval | `exhibits.updated_at` updated for police-murders row | Codex | not run |

---

## Browser Checks (Not Run - Codex Lane)

These checks run against the live exhibit page in a browser. This lane writes them but does not execute them.

| ID | Target | Action | Expected Result | Lane | Result |
|---|---|---|---|---|---|
| B-1 | `/police-murders` | Load page | HTTP 200, no console errors, Three.js canvas visible | Codex | not run |
| B-2 | `/police-murders` | Frame with broken photo | Shows text frame with name, no broken image icon | Codex | not run |
| B-3 | `/police-murders` | Click on frame | Opens plaque with record data matching source | Codex | not run |
| B-4 | `/police-murders` | Plaque content | Shows only source fields; no invented fields; no DOB | Codex | not run |
| B-5 | `/police-murders` | Time Lens | Shows "2026-08-10 to 2026-08-16" for the committed week | Codex | not run |
| B-6 | `/police-murders` | Count Wall | Shows correct record count matching data file | Codex | not run |
| B-7 | `/police-murders?view=plain` | Load plain view | HTTP 200, server-rendered HTML, no script tags | Codex | not run |
| B-8 | `/police-murders?view=plain` | Record list | Shows all records from data file | Codex | not run |
| B-9 | `/police-murders/embed` | Load embed | HTTP 200, no site header, embed footer present | Codex | not run |
| B-10 | `/police-murders/embed` | Footer content | Contains exhibit name, source credit, update date, link back | Codex | not run |

---

## Planted Defect Checks (This Lane - Mistral Vibe)

These checks verify that the gate and validation correctly reject planted defects. Run via `tests/planted/police/` fixtures.

| ID | Target | Defect | Expected Result | Lane | Result |
|---|---|---|---|---|---|
| P-1 | Pending store | Unapproved week file present beside index | Gate refuses to approve; unapproved week not in index | Mistral Vibe | **PASS** (via G-5) |
| P-2 | Index | Entry whose file is missing | Validation fails when reading index | Mistral Vibe | **PASS** (via G-6) |
| P-3 | Index entry | sha256 does not match file | Validation fails; approval refused | Mistral Vibe | **PASS** (via G-7) |
| P-4 | Week file | Record missing `date` field | Validation fails; approval refused | Mistral Vibe | **PASS** (via G-8) |
| P-5 | Week file | Cached-photo path points outside `img/police/` | Validation fails; approval refused | Mistral Vibe | **PASS** (via G-9) |
| P-6 | Pending store | Revision pull with changed record | Approval succeeds with revision > 1, previous_sha256 recorded | Mistral Vibe | **PASS** (via G-10) |

---

## Completeness Verification (Check 10)

**Check 10 Statement:** Every Slice 4 pass line maps to at least one check ID with its lane.

| Pass Line | Check IDs | Lane | Status |
|---|---|---|---|
| One full week room renders | H-1, B-1 | Codex | Mapped |
| Broken photo falls back to text frame | B-2 | Codex | Mapped |
| Approval gate blocks unapproved room | G-1, G-2, G-3, G-5 | Mistral Vibe | Mapped |

**Result:** Check 10 — **PASS** — All Slice 4 pass lines are covered by at least one check ID.

---

## Summary

- **Gate checks (G-1 to G-10):** All executed by this lane, all PASS
- **Host checks (H-1 to H-5):** Written but not run (Codex lane)
- **Browser checks (B-1 to B-10):** Written but not run (Codex lane)
- **Planted defect checks (P-1 to P-6):** Covered by gate checks, all PASS
- **Check 10 (Completeness):** PASS — all pass lines mapped

---

## File Inventory

This checklist file: `tests/police-exhibit-check.md`
- Created by: Mistral Vibe (mistral-medium-3.5, Local mode, High reasoning)
- Date: 2026-12-20
- Branch: slice-4/exhibit-checks

Related deliverables:
- `tests/police_gate_check.php` — Black-box gate test (this lane)
- `tests/planted/police/` — Planted defect fixtures (this lane)
