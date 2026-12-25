# Agent Lanes

Per-tool notes for this repo. The shared rules stand in AGENTS.md. The lane map stands in MODEL-ROUTING.md.

## Antigravity

- Lane: the fit test (Slice 0) and the site shell (Slice 1), whole-application work. Also the test-host deploys, each as its own issue (Slice 1B precedent; Slice 2D; owner ruling Dec 18, 2026).
- Works on its own branch. Deploys to the test host only (test.justicedataviz.com), by the route recorded in the Slice 1 deploy records. Never touches the live domain.
- Hands off a working tree plus a short record: what was built, what was checked, what was not checked.

## OpenCode Go

- Lane: main implementation (Slices 1 to 5 and 9 to 14 builds; Slice 6 Admin core builds 6A, 6D to 6J, and the 6L diff review; Slice 7 builds 7A to 7D and 7F to 7J; Slice 8 lanes are set by its own planning set), plus the review pass where a slice routes it here. Since its usage limit was reached in Slice 7, later builds in that slice ran in Codex by lane ruling.
- Model is named per prompt: strongest build model for large work, strongest single-run model for the engine and the ICE aggregation, Flash-class for small edits, Haiku-class for review.
- A review pass reads the diff only. It does not rewrite the work it reviews.

## Mistral Vibe

- Lane: tests, data validation scripts, pipeline first drafts, document first drafts. Slice checks and independent validation run here.
- Local mode with tight permissions. No broad shell access. No secrets, no production values, no Hostinger credentials in its workspace, ever.
- Its drafts are drafts: a build lane or the planning lane verifies them before they count as done.

## Claude Code

- Lane: planning, and the slice review pass where a lane ruling or starter sends it here. Architecture, slice planning sets, issue creation, acceptance criteria, document amendments. See CLAUDE.md.
- Does not implement on this project.

## Codex

- Lane: merging and cutover. Merges branches, verifies remote tips, runs the Slice 15 cutover.
- Writes feature code only when a per-issue lane ruling moves a build here, or the MODEL-ROUTING.md exit rule fires for a work class. The scorecard records it.
