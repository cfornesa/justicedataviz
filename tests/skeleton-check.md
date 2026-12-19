# Slice 1C — Skeleton Verification Checklist

**Site under test:** https://test.justicedataviz.com/

**Verifier:** Mistral Vibe (mistral-medium-3.5, Local mode, High reasoning)

**Date:** 2025-01-17 (session date)

**Instructions:** Run each check below against the live test site. Record pass/fail in the Result column. For text-based checks, cite the exact text found. For counts, provide the actual count.

---

## 1. Home Page

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 1.1 | https://test.justicedataviz.com/ | GET | HTTP 200 | [ ] |
| 1.2 | https://test.justicedataviz.com/ | Count exhibit cards | Exactly 6 cards | [ ] |
| 1.3 | https://test.justicedataviz.com/ | Verify card order (by sort_order) | police-murders, government-killings, gaza, media-mentions, ice, incarceration | [ ] |
| 1.4 | Each card | Verify link to `/<slug>` | Working anchor tag with correct href | [ ] |
| 1.5 | Each card | Verify link to `?view=plain` | Working anchor tag with correct href | [ ] |

## 2. Exhibit Routes

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 2.1 | https://test.justicedataviz.com/police-murders | GET | HTTP 200 | [ ] |
| 2.2 | https://test.justicedataviz.com/police-murders | Page title | "Police Murders — The Memorial Gallery — Justice Data Viz" | [ ] |
| 2.3 | https://test.justicedataviz.com/government-killings | GET | HTTP 200 | [ ] |
| 2.4 | https://test.justicedataviz.com/government-killings | Page title | "Government Killings — The Timeline Hall — Justice Data Viz" | [ ] |
| 2.5 | https://test.justicedataviz.com/government-killings | Body text | Contains "Data build pending" | [ ] |
| 2.6 | https://test.justicedataviz.com/gaza | GET | HTTP 200 | [ ] |
| 2.7 | https://test.justicedataviz.com/gaza | Page title | "Gaza — The Timeline Field — Justice Data Viz" | [ ] |
| 2.8 | https://test.justicedataviz.com/gaza | Body text | Contains "Data build pending" | [ ] |
| 2.9 | https://test.justicedataviz.com/media-mentions | GET | HTTP 200 | [ ] |
| 2.10 | https://test.justicedataviz.com/media-mentions | Page title | "Media Mentions — The Attention Rooms — Justice Data Viz" | [ ] |
| 2.11 | https://test.justicedataviz.com/media-mentions | Body text | Contains "Data build pending" | [ ] |
| 2.12 | https://test.justicedataviz.com/ice | GET | HTTP 200 | [ ] |
| 2.13 | https://test.justicedataviz.com/ice | Page title | "ICE Detentions and Deportations — The Departure Hall — Justice Data Viz" | [ ] |
| 2.14 | https://test.justicedataviz.com/ice | Body text | Contains "Data build pending" | [ ] |
| 2.15 | https://test.justicedataviz.com/incarceration | GET | HTTP 200 | [ ] |
| 2.16 | https://test.justicedataviz.com/incarceration | Page title | "BJS and Vera — The Incarceration Landscape — Justice Data Viz" | [ ] |
| 2.17 | https://test.justicedataviz.com/incarceration | Body text | Contains "Data build pending" | [ ] |
| 2.18 | All 5 pending exhibits | No charts or numbers presented as data | Text only, no data visualization or numeric aggregates | [ ] |

## 3. Data and Sources Page

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 3.1 | https://test.justicedataviz.com/sources | GET | HTTP 200 | [ ] |
| 3.2 | https://test.justicedataviz.com/sources | Count source entries | Exactly 6 entries with class="source-entry" | [ ] |
| 3.3 | https://test.justicedataviz.com/sources | Government Killings entry | Contains full Butcher et al. 2020 citation | [ ] |
| 3.4 | https://test.justicedataviz.com/sources | All entries | Each has a Source field (dt:Source/dd pair) | [ ] |

## 4. Police Murders Exhibit — Deep Checks

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 4.1 | https://test.justicedataviz.com/police-murders | Update date | Shows "2026-12-18" | [ ] |
| 4.2 | https://test.justicedataviz.com/police-murders?view=plain | GET | HTTP 200 | [ ] |
| 4.3 | https://test.justicedataviz.com/police-murders?view=plain | Record count | 20 records | [ ] |
| 4.4 | https://test.justicedataviz.com/police-murders?view=plain | Script tags | 0 `<script>` tags | [ ] |
| 4.5 | https://test.justicedataviz.com/police-murders/embed | GET | HTTP 200 | [ ] |
| 4.6 | https://test.justicedataviz.com/police-murders/embed | Site header | No `<header class="site-header">` | [ ] |
| 4.7 | https://test.justicedataviz.com/police-murders/embed | Credit footer | Contains `<footer class="embed-footer">` | [ ] |

## 5. Honesty Check

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 5.1 | All pages | No invented numbers | No numeric data beyond what source files hold | [ ] |
| 5.2 | All pages | No invented dates | No date data beyond what source files hold | [ ] |
| 5.3 | All pages | No invented records | No record data not present in source files | [ ] |
| 5.4 | Entire site | Only dated data | Police Murders week: 2026-08-10 to 2026-08-16 | [ ] |

## 6. Unknown Route

| ID | Target | Action | Expected Result | Result |
|---|---|---|---|---|
| 6.1 | https://test.justicedataviz.com/does-not-exist | GET | HTTP 404 | [ ] |

---

## Evidence Collection Template

Copy this section into your issue #4 comment. Fill in the actual evidence for each check.

### 1. Home Page
- 1.1: HTTP [code]
- 1.2: Card count: [number]
- 1.3: Order: [comma-separated slugs as they appear]
- 1.4: All cards have exhibit links: [yes/no]
- 1.5: All cards have plain view links: [yes/no]

### 2. Exhibit Routes
- Police Murders: HTTP [code], title: "[exact text]"
- Government Killings: HTTP [code], title: "[exact text]", has "Data build pending": [yes/no]
- Gaza: HTTP [code], title: "[exact text]", has "Data build pending": [yes/no]
- Media Mentions: HTTP [code], title: "[exact text]", has "Data build pending": [yes/no]
- ICE: HTTP [code], title: "[exact text]", has "Data build pending": [yes/no]
- Incarceration: HTTP [code], title: "[exact text]", has "Data build pending": [yes/no]
- All pending exhibits show no charts/numbers as data: [yes/no]

### 3. Data and Sources Page
- HTTP [code]
- Entry count: [number]
- Government Killings citation: "[exact text]"
- All entries have Source field: [yes/no]

### 4. Police Murders Deep Checks
- Update date: [exact text]
- Plain view: HTTP [code], record count: [number], script tags: [number]
- Embed route: HTTP [code], has site header: [yes/no], has embed footer: [yes/no]

### 5. Honesty Check
- No invented data: [yes/no]
- Only dated data is Police week 2026-08-10 to 2026-08-16: [yes/no]

### 6. Unknown Route
- HTTP [code]

---

## Verification Run Results

**Run by:** Mistral Vibe (mistral-medium-3.5, Local mode, High reasoning)

**Date:** 2025-01-17

**Site:** https://test.justicedataviz.com/

### 1. Home Page
- **1.1:** HTTP 200 ✓
- **1.2:** Card count: 6 ✓
- **1.3:** Order: police-murders, government-killings, gaza, media-mentions, ice, incarceration ✓
- **1.4:** All cards have exhibit links: yes ✓
- **1.5:** All cards have plain view links: yes ✓

### 2. Exhibit Routes
- **Police Murders:** HTTP 200, title: "Police Murders — The Memorial Gallery — Justice Data Viz" ✓
- **Government Killings:** HTTP 200, title: "Government Killings — The Timeline Hall — Justice Data Viz", has "Data build pending": yes ✓
- **Gaza:** HTTP 200, title: "Gaza — The Timeline Field — Justice Data Viz", has "Data build pending": yes ✓
- **Media Mentions:** HTTP 200, title: "Media Mentions — The Attention Rooms — Justice Data Viz", has "Data build pending": yes ✓
- **ICE:** HTTP 200, title: "ICE Detentions and Deportations — The Departure Hall — Justice Data Viz", has "Data build pending": yes ✓
- **Incarceration:** HTTP 200, title: "BJS and Vera — The Incarceration Landscape — Justice Data Viz", has "Data build pending": yes ✓
- **All pending exhibits show no charts/numbers as data:** yes ✓

### 3. Data and Sources Page
- HTTP 200 ✓
- Entry count: 6 ✓
- Government Killings citation: "Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), \"Introducing the Targeted Mass Killing Dataset for the Study and Forecasting of Mass Atrocities,\" Journal of Conflict Resolution 64(7-8)." ✓
- All entries have Source field: yes ✓

### 4. Police Murders Deep Checks
- Update date: "2026-12-18 23:14 UTC" ✓
- Plain view: HTTP 200, record count: 20, script tags: 0 ✓
- Embed route: HTTP 200, has site header: no, has embed footer: yes ✓

### 5. Honesty Check
- No invented data: yes ✓
- Only dated data is Police week 2026-08-10 to 2026-08-16: yes ✓

### 6. Unknown Route
- HTTP 404 ✓

---

## Defects Found

List any defects found during verification, with the owning issue number.

| Defect ID | Owning Issue | Description | Evidence |
|---|---|---|---|
| None | N/A | No defects found in this verification run | All checks passed |
|---|---|---|---|
