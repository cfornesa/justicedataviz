# Slice 7O — Post-Deploy WCAG 2.2 AA Re-Check on Test Host (Issues #85 and #83, Milestone 16)

- **Tool:** Antigravity
- **Model:** Gemini Neon, High tier (`"Orchestrator — Gemini Neon High"`)
- **Mode:** Orchestrator
- **Date (UTC):** `2026-12-25` (`2026-12-25` CST)
- **Repo / Origin:** `cfornesa/justicedataviz` (`https://github.com/cfornesa/justicedataviz.git`), fresh isolated clone
- **Verified `main` pin:** `a67b532b9a258772c93326274f0d94543fe5c22b` (exact match via `git ls-remote origin refs/heads/main`)
- **Branch:** `slice-7/wcag-recheck` (cut from `a67b532b9a258772c93326274f0d94543fe5c22b`; not merged here)
- **Audit record input:** `tests/slice-7-wcag-audit.md` on `main` (`a67b532b9a258772c93326274f0d94543fe5c22b`) — 17 failed rows, 3 indeterminate rows, 23 pass rows (not re-audited; contradiction check below)
- **Fix / deploy inputs:** `#85` build comments `7981129445` and `7981151723`; `#83` Act 2 deploy record in `tests/slice-7-deploy-record.md`
- **Target host:** `https://test.justicedataviz.com` (verified serving `?v=1.6.0` assets and `15,550` approved records across `712` weeks; coverage `2012-12-31` to `2026-08-23`). Live domain never touched.
- **Scan tools & versions (installed outside the repo):**
  - `axe-core` `4.14.1` (tags: `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`, `best-practice`)
  - `playwright-core` `1.66.1`
  - `Google Chrome` `159.0.8154.113` (headless, SwiftShader WebGL; 3D room verified `objectCount: 20`, `fallback: false`)
  - Chromium DevTools Protocol `Accessibility.getFullAXTree`
- **Scope:** Read-only host verification of the 17 previously failed rows, the 4 `aria-modal` dialogs, the `#93` count values at `390×844` and `1280×800`, the Act 2 frame-marker note, and the standing state of the 3 indeterminate rows. No admin sign-in, no data changes, no fixes made, no issues closed.

### Loaded `?v=1.6.0` Host Assets Confirmed
- `/assets/shell.css?v=1.6.0`
- `/assets/design/overlay.css?v=1.6.0`, `/assets/design/overlay.js?v=1.6.0`, `/assets/design/tokens.css?v=1.6.0`
- `/assets/engine/camera.js?v=1.6.0`, `/assets/engine/controls.js?v=1.6.0`, `/assets/engine/engine.css?v=1.6.0`, `/assets/engine/engine.js?v=1.6.0`, `/assets/engine/plaque.js?v=1.6.0`, `/assets/engine/room.js?v=1.6.0`
- Unchanged shared dependencies: `capabilities.js?v=1.3.0`, `icons.js?v=1.4.0`, `lens.js?v=1.2.0`, `textures.js?v=1.5.0`, `wall.js?v=1.5.0`

---

## Summary Counts

### Re-Check of the 17 Failed Rows from `tests/slice-7-wcag-audit.md`

| Verdict | Count |
| --- | ---: |
| `pass` | **16** |
| `fail` | **1** (`1.4.11`) |
| `not run` | **0** |
| **Total re-checked** | **17** |

### Other Standing Checks
- **`#93` count proof (before Show, both widths):** **PASS** (`15550`, `3905`, `1161`, `1530`, `19`, `15550` exact at `390×844` and `1280×800`; **`0` photo requests** before Show at both widths)
- **Frame-marker note (Item D):** **REPRODUCED** — `.jdv-toast` (`position: absolute; z-index: 50; pointer-events: none;`) persists indefinitely across 5 s wait, `Next 20 records`, `Previous 20 records`, and `Reset`, painting above `.jdv-dialog` (`z-index: 41`) and visually obscuring text in the open `Download data` dialog at `954×800` and `390×844` (detail in Section D)
- **3 indeterminate rows (Item E):** **`1.1.1`, `1.3.2`, `4.1.3` remain `indeterminate`** (home: **`#87`**; no real screen reader runs in this lane)
- **Automated `axe-core` `4.14.1`:** **`0` violations across all 15 scans** (14 initial surface/state scans + 1 expanded-embed scan)

---

## A. Re-Check of the 17 Failed Rows

| # | Criterion | Level | Name | Audit Failing Value (`tests/slice-7-wcag-audit.md`) | Host Re-Check Measurement (`?v=1.6.0` on `test.justicedataviz.com`) | Verdict |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | **1.3.1** | A | Info and Relationships | `<select data-pm-sort>` unlabeled (`select-name` critical); duplicate `aria-label="Record batches"` on Plain View (`landmark-unique` moderate); `/police-murders/embed` 0 headings (`page-has-heading-one` moderate); Plain View invalid-room `<p>` without `role="alert"`. | `axe` `select-name = 0`, `landmark-unique = 0`, `page-has-heading-one = 0` (`0` violations across all 15 scans). CDP AX tree: `/police-murders` and expanded `/police-murders/embed` expose `combobox` `"Sort records"`; Plain View exposes distinct `navigation` `"Record batches before table"` and `"Record batches after table"`; embed exposes `heading` level 1 `"Police Murders — The Memorial Gallery"`; `?view=plain&room=1999-01-01` renders `<p role="alert">This room is not approved or does not exist</p>` (AX `role="alert"`, `live="assertive"`, `atomic=true`). | **`pass`** |
| 2 | **1.3.4** | AA | Orientation | At `844×390`: `.jdv-overlay-cluster` overlapped `.jdv-hud` (`141.6×18.3 px`); embed `body.is-embed { overflow: hidden; }` painted `.jdv-canvas` over `.embed-footer` (`hitFooterCenter = CANVAS.jdv-canvas`). | At `390×844` and `844×390` (header collapsed & expanded): `/police-murders` `docSW === docCW`, HUD vs cluster **`0 px²`**, HUD vs zoom **`0 px²`**. On `/police-murders/embed` (dark & light) at `844×390`: `body.is-embed` computes `overflow: visible`, `height: 887.75px` (`docSW = 844`, `docSH = 888`), HUD vs cluster **`0 px²`**, HUD vs zoom **`0 px²`**, canvas vs `.embed-footer` **`0 px²`**, and both footer links sit below the canvas (`overlapCanvas = 0 px²`, reachable by scrolling). | **`pass`** |
| 3 | **1.4.1** | A | Use of Color | `shell.css` removed link underlines (`text-decoration: none`); inline links relied on color alone (`#8bb8ff` vs `#9aa5b5` = `1.23:1`, vs `#eef1f5` = `1.78:1`; light `#1d4ed8` vs `#151922` = `2.62:1`). | Computed `text-decoration-line: underline` at rest on `.jdv-download-citation a` (`"mappingpoliceviolence.org/"`), `.jdv-info-source a` (`"Mapping Police Violence"`), `.source-entry-meta dd a` (all 5 source links on `/sources`), `.exhibit-actions a`, `.pm-header a` (`"Plain view"`), `.jdv-record-story a` (`"Read news story"`), Home card `"Open exhibit"` / `"Plain view"`, and embed footer `"Data: Mapping Police Violence"`. | **`pass`** |
| 4 | **1.4.3** | AA | Contrast (Minimum) | `a "Read news story"` `#ffffff` on `#e05a47` = **`3.67:1`** (< `4.5:1`); `/police-murders/embed?theme=light` left `.pm-header` and 3D room dark. | **Story link:** `#ffffff` on `#a83224` (`16 px` weight `600`) = **`6.67:1`**. **Light embed (`?theme=light`):** `.pm-header` `#151922` on `#ffffff` = **`17.59:1`**, muted text `#4b5565` on `#ffffff` = **`7.54:1`**, link `#1d4ed8` on `#ffffff` = **`6.70:1`**, `.embed-heading` = **`17.59:1`**, `.embed-footer` `#4b5565` on `#ffffff` = **`7.54:1`**; 3D room visually verified light grey/blue background & floor in `embed-light-840x630.png`. **Dark `.pm-header`:** `#eef1f5` on `#141922` = **`15.55:1`**, muted `#9aa5b5` = **`7.07:1`**, link `#8bb8ff` = **`8.72:1`**. **HUD values (`.jdv-count-wall`):** `#eef1f5` on `rgba(12,15,20,0.86)` = **`16.93:1`** (over dark `#0c1017`), **`12.02:1`** (over light `#e8edf4`), **`11.58:1`** (conservative white). **Overlay controls:** `.jdv-overlay-button` `#ffffff` on `rgba(0,0,0,0.55)` = **`20.14:1`** (dark), **`5.38:1`** (light), **`4.76:1`** (white); `.jdv-zoom-icon` `rgba(255,255,255,0.82)` on `#0c1017` = **`12.84:1`**; `.jdv-pill` / `.jdv-download-item` `#ffffff` on `rgba(255,255,255,0.06)` over `#090e18` = **`16.65:1`**; `.jdv-code-box` `rgba(255,255,255,0.82)` on `rgba(0,0,0,0.45)` over `#090e18` = **`19.96:1`**. *(WebGL `drawImage` returned transparent pixels because `preserveDrawingBuffer` is false; light scene background confirmed visually in `embed-light-840x630.png` and HUD/buttons verified conservatively over `#ffffff`.)* | **`pass`** |
| 5 | **1.4.4** | AA | Resize Text | At `200%` root font (`1280×800`), `/police-murders` and embed showed `.jdv-overlay-cluster` overlapping `.jdv-hud` (`283.2×73.2 px`) and `.jdv-overlay-zoom` overlapping `.jdv-hud` (`88×18 px`). | At `html { font-size: 200% !important; }` (`1280×800`): `/police-murders` `docSW = 1280`, HUD vs cluster **`0 px²`**, HUD vs zoom **`0 px²`**; `/police-murders/embed` (dark & light) `docSW = 1280`, HUD vs cluster **`0 px²`**, HUD vs zoom **`0 px²`**, canvas vs footer **`0 px²`**. Visually confirmed in `police-200pct.png`. | **`pass`** |
| 6 | **1.4.10** | AA | Reflow | At `320×568`: Download dialog clipped `"All approved records — JSON/CSV"` (`15550 reco` cut off, `white-space: nowrap`); `.jdv-overlay-zoom` overlapped `.jdv-hud` (`44×29.1 px`); embed clipped controls & painted `.jdv-canvas` over `.embed-footer` (`hitFooterCenter = CANVAS.jdv-canvas`). | At `320×568`: `/police-murders` `docSW = 320`, HUD vs cluster **`0 px²`**, HUD vs zoom **`0 px²`**; Download dialog card `296 px` (`sw/cw = 294/294`), all 4 `.jdv-download-item` rows `262 px` (`sw/cw = 260/260`, `clipped: false`), `.jdv-download-meta` `white-space: normal`, `metaRight <= 273.3` inside card right `308` (`download-320x568.png` confirms zero clipping). Plain View `docSW = 320`. Embed at `320×568` (`docSW = 320`, HUD/cluster/zoom/footer overlaps all **`0 px²`**) and `840×630` (`canvas` ends `838.8`, `footer` starts `838.8`, overlap **`0 px²`**). Controls & footer remain reachable by scrolling (`embed-320x568.png`, `embed-840x630.png`). | **`pass`** |
| 7 | **1.4.11** | AA | Non-text Contrast | Overlay button borders `1.52:1`; `.jdv-pill` & **`.jdv-code-box`** `1.57:1`; `.pm-slider-track` `1.45:1`; `.pm-switch-mark` off `1.54:1` / checked `2.95:1`; `.pm-controls fieldset` `2.20:1`; Plain View `.plain-switch input` border `1.39:1` / fill `1.00:1`. | **Passing (fixed since audit):** `.jdv-overlay-button` border `#66758a` = **`4.06:1`** dark / **`3.99:1`** light; `.jdv-pill`, `.jdv-pill-static`, `.jdv-download-item` border `#66758a` vs `#090e18` = **`4.12:1`**; `.pm-slider-track` `#8794a8` = **`5.73:1`** dark (`#141922`) / **`3.07:1`** light (`#ffffff`), `.pm-slider-fill` `#18385e` vs track = **`3.87:1`**; `.pm-switch-mark` dark off `#69788e` vs `#0c0f14` = **`4.28:1`** (border `#8794a8` = `6.24:1`), dark checked `#377445` vs `#0c0f14` = **`3.42:1`**, light off `#69788e` vs `#f6f7f9` = **`4.19:1`**, light checked `#377445` vs `#f6f7f9` = **`5.23:1`**; `.pm-controls fieldset` border = **`7.07:1`** dark / **`7.54:1`** light; Plain View `.plain-switch input` border `#9aa5b5` vs `#0c0f14` = **`7.70:1`**. **STILL FAILING (finding for Muse to file):** **`.jdv-code-box`** (readonly embed-code `<input>` in `.jdv-below-row` on `/police-murders`) retains border `rgba(255,255,255,0.16)` over `#090e18` (`#30353d`) = **`1.56:1`** vs `#090e18` (**`1.62:1`** vs inner fill `rgba(0,0,0,0.45)` → `#05080d`, which itself is `1.05:1` vs `#090e18`). `#85` updated `.jdv-overlay-button, .jdv-pill, .jdv-pill-static, .jdv-download-item` in `overlay.css` but omitted `.jdv-code-box`. *(Also noted on `?theme=light`: `.jdv-count-wall`, `.jdv-zoom-icon`, and `.jdv-zoom-slider` borders `#8794a8` vs light scene `#e8edf4` = **`2.61:1`**, and `.pm-switch-mark` border `#8794a8` vs `#f6f7f9` = **`2.87:1`**, though their dark/slate fills exceed `3:1` against those light backgrounds.)* | **`fail`** |
| 8 | **1.4.13** | AA | Content on Hover or Focus | `::after` tooltips had `pointer-events: none` (not hoverable), stayed `opacity: "1"` on `Escape` (not dismissible), and `Move forward` clipped behind siblings (`ove forwa`). | `.jdv-overlay-button::after` computes `content: none`. Floating `SPAN.jdv-tip` (`z-index: 100`, `pointer-events: auto`, `#ffffff` on `#0c1017`, border `#8593a8`) tested on `Help` (`1280×800`), `Move forward` (`1280×800`), and `Download data` (`320×568`): all 3 rendered in-viewport with `hitCenter = SPAN.jdv-tip` (unclipped), survived moving pointer onto tooltip (`survivedHoverOnTip: true`), and removed from DOM on `Escape` (`dismissedOnEscape: true`). | **`pass`** |
| 9 | **2.4.1** | A | Bypass Blocks | Zero skip links on all 5 surfaces. | First `Tab` from top focused visible `A.skip-link` `"Skip to content"` (`141.8×44.8 px`, `l:0, t:0`) on all 5 surfaces (`/`, `/sources`, `/police-murders`, Plain View, Embed); `Enter` moved focus to `#content-start` (`/` and `/sources`) or `#exhibit-root` (`/police-murders`, Plain View, Embed). | **`pass`** |
| 10 | **2.4.3** | A | Focus Order | 3 of 4 `aria-modal` dialogs (`Download data`, `How to use this room`, `About this exhibit`) failed to trap `Tab`. | All 4 dialogs on `/police-murders` and all 3 visible dialogs on `/police-murders/embed` (`About this exhibit` / `Info card` absent on embed by design) kept focus inside over 15 `Tab` and 15 `Shift+Tab` presses (`escapedForward: false`, `escapedBackward: false`), closed on `Escape`, and returned focus to trigger. Full matrix in Section B. | **`pass`** |
| 11 | **2.4.6** | AA | Headings and Labels | Embed had 0 headings (`page-has-heading-one`); `<select data-pm-sort>` lacked explicit label; `age_min`/`age_max` read bare `"From"`/`"To"`. | `/police-murders/embed` renders `H1.embed-heading` `"Police Murders — The Memorial Gallery"` (`axe` `page-has-heading-one = 0`). Both `/police-murders` and expanded `/police-murders/embed` label `<select data-pm-sort>` `"Sort records"`, `age_min` `"Age from"`, and `age_max` `"Age to"` (verified in DOM `<label>` and CDP AX tree). | **`pass`** |
| 12 | **2.4.11** | AA | Focus Not Obscured (Minimum) | Embed footer links covered by `.jdv-canvas` at `840×630`, `320×568`, `844×390`; 3 modals leaked Tab behind backdrop; `Download data` header overlapped top-right `Help` (`1,442.5 px²`) at `954×800` and `1280×800`. | Embed footer links sit cleanly below `.jdv-canvas` (`overlapCanvas = 0 px²` at `840×630`, `320×568`, `844×390`). All `aria-modal` dialogs trap focus (zero obscured background focus). At `954×800` (header expanded & collapsed) and `1280×800`, `Download data`, `Help`, and `Info card` are centered: `headerVsHelp = 0 px²`, `cardVsHelp = 0 px²`, Close buttons (`45.2×44 px`) unobscured (`hitAtClose = path`). *(Modal backdrop `DIV.jdv-dialog` intentionally covers `Help` while open; `download-954x800.png` confirms centered layout.)* | **`pass`** |
| 13 | **2.5.2** | A | Pointer Cancellation | `camera.js` `bindHold()` moved camera immediately on `pointerdown` (`x: -0.886 → -1.865`); dragging off could not abort. | Tested `button[aria-label="Move forward"]` on host with `window.JDV_ENGINE.getState().camera`: **(1) Down + 100 ms + drag off + up:** `x:-0.532, z:-1.560` → `x:-0.532, z:-1.560` → `x:-0.532, z:-1.560` (no down-event motion). **(2) Hold 450 ms + drag off + up:** `x:-0.532, z:-1.560` → `x:-0.976, z:-2.861` (during hold) → **`x:-0.532, z:-1.560`** (exact starting pose restored). **(3) Normal click:** `x:-0.532, z:-1.560` at down+80 ms → `x:-0.936, z:-2.743` after `pointerup`. | **`pass`** |
| 14 | **2.5.8** | AA | Target Size (Minimum) | Embed footer links `177.6×15 px` / `110×18.7 px` (`minDist = 0`); Plain View `320×568` (`20` `<a>` and `38` checkbox `<input>` rects failed); Plain View `1280×800` (`21` checkbox `<input>` rects failed). | **Embed (`840×630` & `320×568`):** `0` undersized targets; footer links measure `177.6×32 px` and `96.7×32 px` (`overlapCanvas = 0 px²`). **`/police-murders` (`1280×800` & `320×568`):** `0` failing targets (`4` undersized inline/action links pass spacing exception). **Plain View (`1280×800` & `320×568`, `State` `<details>` closed and open):** **`0` failing visible targets** (`769` closed / `820` open). All `69` `<label class="plain-switch">` wrappers measure **`>= 99.1×44 px`** (`input` height `24 px`). `Apply filters` (`84.9×21 px`, `minEdgeDist = 14.5 px`) and `Reset` (`41.1×18 px`, `minEdgeDist = 16.0 px`) pass the `24 px` spacing-circle exception (`>= 12 px` from center to nearest other visible target edge). | **`pass`** |
| 15 | **3.2.4** | AA | Consistent Identification | `"Plain view"` vs `"Plain view (no JavaScript)"`; `"Open exhibit"` vs `"Open the exhibit: Police Murders — The Memorial Gallery"`; `"Interactive view"` vs `"View full exhibit ↗"`. | Verified live strings across all 5 surfaces: **Plain view** = `"Plain view"` on Home cards, `/sources`, `/police-murders` `.exhibit-actions`, `/police-murders` `.pm-header`, and `<noscript>`; **Police exhibit** = `"Open exhibit"` on Home cards, `/sources` (`aria-label="Open exhibit: Police Murders — The Memorial Gallery"`), and Plain View bottom link (same `aria-label`); **Interactive exhibit** = `"Interactive view"` on Plain View and embed footer. | **`pass`** |
| 16 | **3.3.2** | A | Labels or Instructions | `<select data-pm-sort>` lacked a programmatic label (only `<legend>Sort</legend>`). | `<select data-pm-sort>` labeled `"Sort records"`, `age_min` `"Age from"`, `age_max` `"Age to"` on `/police-murders` and `/police-murders/embed`; Plain View labels `"Age from"`, `"Age to"`, `"Sort"`. `axe` reports `0` label violations across all 15 scans. | **`pass`** |
| 17 | **4.1.2** | A | Name, Role, Value | Critical `axe` violation `select-name`: `<select data-pm-sort>` had no accessible name. | `axe` `select-name = 0` on `/police-murders` and `/police-murders/embed` (expanded & collapsed); CDP AX tree exposes `role="combobox"`, `name="Sort records"` on both surfaces. `0` WCAG A/AA `axe` violations across all 15 scans. | **`pass`** |

### Remaining Failure for Muse to File
- **`1.4.11 Non-text Contrast (AA)` — `.jdv-code-box`:** On `/police-murders` in `.jdv-below-row`, the readonly embed-code `<input>` (`.jdv-code-box`) still renders border `rgba(255, 255, 255, 0.16)` over `#090e18` (`#30353d`), measuring **`1.56:1`** vs `#090e18` and **`1.62:1`** vs its inner fill `rgba(0, 0, 0, 0.45)` (`#05080d`). Updating `.jdv-code-box` to `#66758a` (matching `.jdv-overlay-button`, `.jdv-pill`, `.jdv-pill-static`, and `.jdv-download-item` in `public/assets/design/overlay.css`) would bring it to `4.12:1`.
- **Related light-theme border observation (optional filing with `1.4.11`):** On `/police-murders/embed?theme=light`, `.jdv-count-wall`, `.jdv-zoom-icon`, and `.jdv-zoom-slider` borders `#8794a8` vs light scene `#e8edf4` measure `2.61:1`, and `.pm-switch-mark` outer border `#8794a8` vs `#f6f7f9` measures `2.87:1` (their dark/slate fills already exceed `3:1` against those adjacent light backgrounds).

---

## B. All Four `aria-modal` Dialogs (Focus Trap & Escape)

| Surface | Dialog | `aria-modal` | Focus Inside on Open | 15× `Tab` Escaped | 15× `Shift+Tab` Escaped | `Escape` Closed | Focus Returned to Trigger |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `/police-murders` (`1280×800`) | `Download data` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`button[aria-label="Download data"]`) |
| `/police-murders` (`1280×800`) | `How to use this room` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`button[aria-label="Help"]`) |
| `/police-murders` (`1280×800`) | `About this exhibit` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`button` `"Info card"`) |
| `/police-murders` (`1280×800`) | `Record details` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`canvas.jdv-canvas`) |
| `/police-murders/embed` (`840×630`) | `Download data` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`button[aria-label="Download data"]`) |
| `/police-murders/embed` (`840×630`) | `How to use this room` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`button[aria-label="Help"]`) |
| `/police-murders/embed` (`840×630`) | `About this exhibit` | — | — | — | — | — | *(Not present on embed: `Info card` trigger is not visible on embed by design.)* |
| `/police-murders/embed` (`840×630`) | `Record details` | `true` | Yes | **No** | **No** | Yes (`0` open) | Yes (`canvas.jdv-canvas`) |

---

## C. Count Values on the Host (Before Show — `#93` Proof)

Clean browser context per viewport on `https://test.justicedataviz.com/police-murders`. `Show` was never pressed. Network listener tracked all `/data/img/police/`, `/assets/img/profile/`, and external image URLs.

### Viewport `390×844` — Total photo requests before Show: **`0`**

| Filter State | Expected | Matches Line (`[data-pm-match]`) | Show Button Label (`[data-pm-show]`) | Count Wall Period Line (`.jdv-count-wall`) | Photo Requests |
| --- | ---: | --- | --- | --- | ---: |
| Initial arrival | `15550` | `15550 matches of 15550 approved records` | `Show 15550 records` | `This period: 15550` | `0` |
| `Race = Black` | `3905` | `3905 matches of 15550 approved records` | `Show 3905 records` | `This period: 3905` | `0` |
| `2020-01-01` to `2020-12-31` | `1161` | `1161 matches of 15550 approved records` | `Show 1161 records` | `This period: 1161` | `0` |
| `State = TX` | `1530` | `1530 matches of 15550 approved records` | `Show 1530 records` | `This period: 1530` | `0` |
| Combined (`2020`, `Black`, `Male`, `TX`, age `20–40`) | `19` | `19 matches of 15550 approved records` | `Show 19 records` | `This period: 19` | `0` |
| `Reset` | `15550` | `15550 matches of 15550 approved records` | `Show 15550 records` | `This period: 15550` | `0` |

### Viewport `1280×800` — Total photo requests before Show: **`0`**

| Filter State | Expected | Matches Line (`[data-pm-match]`) | Show Button Label (`[data-pm-show]`) | Count Wall Period Line (`.jdv-count-wall`) | Photo Requests |
| --- | ---: | --- | --- | --- | ---: |
| Initial arrival | `15550` | `15550 matches of 15550 approved records` | `Show 15550 records` | `This period: 15550` | `0` |
| `Race = Black` | `3905` | `3905 matches of 15550 approved records` | `Show 3905 records` | `This period: 3905` | `0` |
| `2020-01-01` to `2020-12-31` | `1161` | `1161 matches of 15550 approved records` | `Show 1161 records` | `This period: 1161` | `0` |
| `State = TX` | `1530` | `1530 matches of 15550 approved records` | `Show 1530 records` | `This period: 1530` | `0` |
| Combined (`2020`, `Black`, `Male`, `TX`, age `20–40`) | `19` | `19 matches of 15550 approved records` | `Show 19 records` | `This period: 19` | `0` |
| `Reset` | `15550` | `15550 matches of 15550 approved records` | `Show 15550 records` | `This period: 15550` | `0` |

**Result:** Exact match across every state at both `390×844` and `1280×800`, with **`0` photo requests** before `Show` at both widths.

---

## D. Named Look — Frame-Marker Note (`.jdv-toast`)

**Reproduction:** **YES — reproduced on the host.**

- **Element & stacking:** `<p class="jdv-toast" role="status" aria-live="polite" aria-atomic="true">` positioned with `position: absolute; z-index: 50;` (higher than `.jdv-dialog`'s `z-index: 41`). `pointer-events: none` allows clicks through to the dialog underneath (`elementFromPoint` returns `DIV.jdv-dialog-body`), so controls are not click-blocked, **but the pill paints visually on top of the dialog**.
- **Persistence sequence at `1280×800`:**
  1. Focus `canvas.jdv-canvas` and press `]` → `.jdv-toast` shows `"Selected frame: Withheld/Unknown"`, `opacity: 1`.
  2. Wait `5 s` → still visible (`opacity: 1`, `"Selected frame: Withheld/Unknown"`).
  3. Click `Next 20 records` (`Batch 2 of 778`) → still visible (`"Selected frame: Withheld/Unknown"`).
  4. Click `Previous 20 records` (`Batch 1 of 778`) → still visible (`"Selected frame: Withheld/Unknown"`).
  5. Click `Reset` (`Batch 1 of 778`) → still visible (`"Selected frame: Withheld/Unknown"`).
- **Effect on open `Download data` dialog (`z-index: 41`):**
  - **`1280×800` (room scrolled into view when opening dialog):** overlaps bottom edge of `.jdv-dialog-card` by **`239.9×23.1 px` (`5,540.7 px²`)** — visually sits just below `"Data: Mapping Police Violence"` over the card's bottom border/padding (does not obscure text in that capture).
  - **`954×800` (`download-954x800.png`):** `"Selected frame: Jose Osornio"` paints **directly over and visually obscures `"Data: Mapping Police Violence"`** inside the bottom of the open Download dialog.
  - **`390×844` (`frame-marker-download-390x844.png`):** overlaps `.jdv-dialog-card` by **`206×58 px` (`11,941.6 px²`)** and **visually obscures the end of `"mappingpoliceviolence.org/"` and `"Data: Mapping Police Violence"`**.
  - *(Note: if the page is scrolled up to the filter header after `Reset`, `.jdv-toast` sits below the viewport at `t: 1031.5` and does not overlap the fixed dialog.)*
- **Additional incidental observations:**
  - At `320×568` on `/police-murders/embed` (`embed-320x568.png`), `"Selected frame: Withheld/Unknown"` wraps mid-word (`Withheld/Unknow` / `n`) and visually overlaps the zoom slider track.
  - On `/police-murders/embed?theme=light` (`embed-light-840x630.png`), an empty dark pill renders at bottom center before any frame is selected.

---

## E. Standing Indeterminate Rows (3 — Home: `#87`)

1. **`1.1.1` Non-text Content (A) — `indeterminate`:** No real screen reader runs in this lane; spoken announcements for `<canvas>`, photos, and default SVGs remain unverified and belong to `#87`. *(Context only: host default profile SVG now renders `alt=""` alongside `.jdv-record-imagenote`.)*
2. **`1.3.2` Meaningful Sequence (A) — `indeterminate`:** No real screen reader runs in this lane; spoken reading order across positioned overlay layers remains unverified and belongs to `#87`.
3. **`4.1.3` Status Messages (AA) — `indeterminate`:** No real screen reader runs in this lane; spoken live-region announcements remain unverified and belong to `#87`. *(Context only: Plain View invalid-room `?view=plain&room=1999-01-01` now renders `<p role="alert">`.)*

---

## Pass-Row Contradiction Check (23 Untouched Pass Rows)

None of the 23 untouched pass rows from `tests/slice-7-wcag-audit.md` showed a contradiction on the surfaces touched by this pass (including `2.1.1 Keyboard`, `2.1.2 No Keyboard Trap`, `2.4.7 Focus Visible`, and `2.5.3 Label in Name` on `"Open exhibit"` / `aria-label="Open exhibit: ..."`).

---

## Checked / Not Checked / Assumptions or Unverified

- **Checked:** `origin/main` pin (`a67b532b9a258772c93326274f0d94543fe5c22b`); branch `slice-7/wcag-recheck`; `?v=1.6.0` served assets on `https://test.justicedataviz.com`; 15 `axe-core 4.14.1` scans (`0` violations); CDP `Accessibility.getFullAXTree` on Police, Plain View, Plain View invalid room, and Embed (collapsed & expanded); all 17 previously failed rows at audit viewports (`1280×800`, `954×800`, `840×630`, `844×390`, `390×844`, `320×568`, `200%` root font); all 4 `aria-modal` dialogs on Police and 3 visible dialogs on Embed; computed WCAG 2.x contrast ratios (text & non-text, dark & light); `2.5.2` pointer cancellation poses; `2.5.8` visible target sizes & spacing circles (`State` `<details>` closed and open); `#93` count preview values and `0` photo requests before `Show` at `390×844` and `1280×800`; Part D frame-marker persistence & dialog overlap; `<noscript>` `"Plain view"` string; visual inspection of all 13 screenshots.
- **Not checked / not run:** Real macOS VoiceOver speech output (`1.1.1`, `1.3.2`, `4.1.3` — deferred to `#87`); physical phone hardware; the 23 untouched pass rows (not re-audited except where touched); `/owner-admin/` (out of scope); the other 5 exhibit pages; live `justicedataviz.com` (forbidden).
- **Assumptions / unverified:**
  - Initial cold headless Chrome requests to `/police-murders` and `/police-murders/embed` logged one HTTP `403` (Hostinger `hcdn` edge check) before loading normally; `/` was navigated via the site header `Home` link inside the same context (as in the original `#84` audit) and loaded cleanly with `0` axe violations. No anti-bot gate or CAPTCHA was bypassed.
  - Because `preserveDrawingBuffer` is false on WebGL, `drawImage()` pixel sampling of the canvas returned transparent `[0,0,0,0]`; the light embed room background was confirmed visually in `embed-light-840x630.png`, and overlay text contrast was computed conservatively against `#e8edf4` and `#ffffff`.
  - No secrets, credentials, passwords, or config values were read, printed, stored, or committed. No host state was changed.
