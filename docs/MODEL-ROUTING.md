# Model Routing — the Extra-Tools-First Challenge

Ruled by the owner, Dec 18, 2026 (PLAN.md section 12). This project is built with OpenCode Go, Mistral Vibe, and Antigravity as the working lanes. Codex is limited to merging. Claude Code is limited to planning. The aim: use the owner's access to these services, and reduce dependence on Codex and Claude Code, which carry AugmentrART and the other projects.

## Standing rule

The unit is the prompt, not the phase. Every prompt or starter states at the top the specific tool, the exact model, and the mode to use. Model names below come from the Dec 5, 2026 routing check; re-check the current best model per lane at each starter and record the name used in the scorecard.

## Lanes

| Work | Tool | Model class | Mode | Notes |
| --- | --- | --- | --- | --- |
| Planning, architecture, issue creation | Claude Code | Claude Sonnet (current) | Plan Mode | No implementation in this lane. |
| Fit test, site shell, whole-app work | Antigravity | Gemini Neon, High tier (picker entry "Orchestrator — Gemini Neon High"; verified in the owner's picker Dec 18, 2026) | Orchestrator | Branch only. Antigravity's unit is a whole web application. |
| Main implementation: PHP shell, table, pipeline, exhibit pages | OpenCode Go | GLM-5.3 (`opencode-go/glm-5.3`; Go lineup checked Dec 17, 2026; picker presence verified by the owner Dec 18, 2026) | Build agent, Default variant (High is reserved for hard runs; the Go plan's shared monthly usage cap is the binding budget) | The promotion lane: scope beyond small edits is earned here. |
| Hardest single runs: Three.js engine, ICE aggregation | OpenCode Go | Kimi K3.1 Pro (`opencode-go/kimi-k3.1-pro`) | Standard | One run, one deliverable. |
| Fast small edits | OpenCode Go | DeepSeek V4.1 Flash (`opencode-go/deepseek-v4.1-flash`) | Standard | Small, named scope only. |
| Tests, data validation, pipeline first drafts | Mistral Vibe | mistral-medium-3.5 (exact picker entry, verified Dec 18, 2026) | Local, tight permissions, reasoning set to High (this model offers only High or Off in the picker, verified Dec 18, 2026; Off is not used for agent runs) | No broad shell access. No secrets in its workspace. |
| Review, second opinion per slice | OpenCode Go | Claude Haiku 5.5 (Go lineup) | Standard | One pass per slice, before merge. |
| Merging, tip verification, cutover | Codex | GPT Luna class | Medium | Merges only. No feature code unless the exit rule fires. |

## Guardrails

- No lane touches Hostinger production credentials. The database password never appears in a prompt, an issue, or a commit.
- All extra-tool work happens on branches. Nothing reaches the live domain before Slice 13.
- Every deliverable is verified against its issue's pass lines before it goes to the merge lane. Verification is diff-scoped against the last verified version.

## Exit rule

The challenge is an experiment, not a trap. If one lane fails the same gate twice, that work class moves to Codex, and the failure is recorded in the scorecard. The project does not stall to protect the experiment.

## Scorecard

One line per slice, written when the slice closes.

| Slice | Lane and model used | Result (pass / pass with rework / fail) | Rework size | Notes |
| --- | --- | --- | --- | --- |
| 0 — Fit Test | Antigravity — Gemini Neon, High tier (Orchestrator — Gemini Neon High) | pass | None | Standalone PHP/HTML subdomain `test.justicedataviz.com` on Cloud Startup; web PHP 8.3.38, CLI PHP 8.5.14. All 4 Part 5 lines pass; cron refresh & failure rule verified on host; data week `2026-08-10..2026-08-16` confirmed from MPV XLSX max date `2026-08-18`. |
| 1 — Skeleton Site | 1A seed rows — OpenCode Go GLM-5.3 (opencode-go/glm-5.3), Default variant, Build agent; 1B site shell — Antigravity, Gemini Neon High, Orchestrator; 1C verification — Mistral Vibe, mistral-medium-3.5, reasoning High, local mode | PASS (1A, 1B, 1C) | none | 1A lane had no host route; deploy split to Antigravity by design. 1C found zero defects in 28 checks. Mistral 5 Flash (Preview) is the named candidate for a later scored comparison run in the Vibe lane. |
| 2 — Shared Engine | Nine issues (#5–#13). 2A OpenCode Go Kimi K3.1 Pro; 2B OpenCode Go DeepSeek V4.1 Flash; 2C OpenCode Go Claude Haiku 5.5; 2D Antigravity Gemini Neon High; 2E Mistral Vibe mistral-medium-3.5; 2F OpenCode Go Kimi K3.1 Pro; 2G Claude Code Claude Haiku 5.5; 2H Claude Code in Chrome, Claude Sonnet 5.5; 2I Mistral Vibe mistral-medium-3.5 and Antigravity Gemini Neon High | pass with rework | Two engine fix rounds, script fixes, and verification corrections | Kimi passed the 2A build and both fix rounds after one stopped GLM mis-start with no code carried forward. DeepSeek passed the 2B script and script fixes. Haiku passed the 2C review and three follow-up reads, with F1 and F2 blocking an unready deploy. Gemini passed the 2D deploy and redeploy and the 2E browser run and re-run. Mistral passed with corrections on the 2E checklist and HTTP checks. Its first check 2 read the wrong tree, and Muse posted the run record after correction. 2F Kimi passed in one build run, proving U2 first. 2G Haiku passed with READY and one ruling question, run in Claude Code as the owner-ruled fallback after OpenCode Go weekly usage was spent. 2H Sonnet passed in Claude Code in Chrome as the owner-ruled fallback after Antigravity could not fetch the branch. One credential exposure occurred in a session screenshot; the owner rotated the password and recorded it. 2I Mistral passed with corrections. Its first run redefined the new checks as code reads, and its records twice reached the owner unposted. Muse posted the records after correction. Antigravity passed the 2I browser run with 19 of 19 runnable checks and no defects. The device item remains terminally indeterminate. |
| 3 — Pipeline Skeleton | OpenCode Go, Codex, Mistral Vibe, Claude Code, Antigravity | PASS | Review and deploy fixes | Slice 3 — Pipeline Skeleton: routed to OpenCode Go for 3A, 3C, 3D, 3E, 3F, 3G, 3H, 3I; all eight ran in Codex (GPT Luna 6.1, Medium) under per-issue lane rulings recorded on each issue, because the OpenCode Go pool was spent for the week (owner correction Dec 19, 2026: no usage until about Dec 21). 3B ran in Mistral Vibe (mistral-medium-3.5, High) as routed; Route A settled by owner ruling O3 after the Airtable route proved unreachable to scripts. 3J review ran in Claude Code (Haiku 5.5, Medium) under the Slice 2 2G precedent: NOT READY, then READY WITH FINDINGS after fix #26, then FOLLOW-UP CLOSED after guard #27; 3M, 3N, and the deploy fix 3O ran in Codex (GPT Luna 6.1, Medium). 3K deploy ran in Antigravity as routed, after the owner's gate amendment and one-shot cron proof. 3L validation ran in Mistral Vibe as routed: all checks pass, no defects. Verdict: PASS for every lane that ran; the review lane earned its seat (two real core defects and one deploy-blocking defect set found and fixed before the slice closed). |
| 4 — Police Murders | Codex, Claude Code, Antigravity, Mistral Vibe | PASS | Review fixes, CSS fix, harness fix | Slice 4 — Police Murders Exhibit: eight issues (#28 to #35) plus fixes #37, #38, #39, and #40, all closed with evidence. 4A, 4B, and 4C built in Codex (GPT Luna 6.1, Medium) under per-issue lane rulings, the OpenCode Go pool being spent. 4D checks ran in Codex though routed to Mistral Vibe; the work verified clean and the lane correction stands recorded on #31. 4E review ran in Claude Code (Haiku 5.5, Medium): NOT READY, then fixes #38 (planted fixtures) and #39 (room hash verification), then FOLLOW-UP CLOSED by a confirmation review in the same lane. 4F deploy and the first room approval ran in Antigravity (Gemini Neon High, Orchestrator) as routed; the week of 2026-08-10 stands approved on the test host under the owner's recorded approval. 4G host validation ran in Mistral Vibe as routed: 9 pass and 1 indeterminate, the cron-entry item verified by Muse from the merged deploy record; the lane's record reached the owner unposted and Muse posted it. 4H browser pass ran in Antigravity as routed: all runnable checks pass at desktop and phone sizes, the physical-phone item terminally indeterminate, and two CSS overlaps filed and fixed under #40 before the slice closed. #37 closed the suite harness defect class: every Police suite exits 0 in a clean checkout. Verdict: PASS for every lane that ran; the review lane earned its seat (three real defects found and fixed before the deploy). |
| 5 — Dynamic Data and Filters | | | | |
| 6 — Owner Admin Overlay | | | | |
| 7 — Government Killings | | | | |
| 8 — Gaza | | | | |
| 9 — Media Mentions | | | | |
| 10 — ICE | | | | |
| 11 — Incarceration Landscape | | | | |
| 12 — Embed System | | | | |
| 13 — Cutover | | | | |
