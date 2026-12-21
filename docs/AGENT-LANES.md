# Agent Lanes

Per-tool notes for this repo. The shared rules stand in AGENTS.md. The lane map stands in MODEL-ROUTING.md.

## Antigravity

- Lane: the fit test (Slice 0) and the site shell (Slice 1), whole-application work. Also the test-host deploys, each as its own issue (Slice 1B precedent; Slice 2D; owner ruling Dec 18, 2026).
- Works on its own branch. Deploys to the test host only (test.justicedataviz.com), by the route recorded in the Slice 1 deploy records. Never touches the live domain.
- Hands off a working tree plus a short record: what was built, what was checked, what was not checked.

## OpenCode Go

- Lane: main implementation (Slices 1 to 5 and 8 to 13 builds; Slice 6 Admin core builds 6A, 6D to 6J, and the 6L diff review; Slice 7 lanes are set by its own planning set), plus the review pass per slice.
- Model is named per prompt: strongest build model for large work, strongest single-run model for the engine and the ICE aggregation, Flash-class for small edits, Haiku-class for review.
- A review pass reads the diff only. It does not rewrite the work it reviews.

## Mistral Vibe

- Lane: tests, data validation scripts, pipeline first drafts, document first drafts.
- Local mode with tight permissions. No broad shell access. No secrets, no production values, no Hostinger credentials in its workspace, ever.
- Its drafts are drafts: a build lane or the planning lane verifies them before they count as done.

## Claude Code

- Lane: planning only. Architecture, slice planning sets, issue creation, acceptance criteria. See CLAUDE.md.
- Does not implement on this project.

## Codex

- Lane: merging and cutover only. Merges branches, verifies remote tips, runs the Slice 14 cutover.
- Writes feature code only when the MODEL-ROUTING.md exit rule fires for a work class. When it does, the scorecard records it.
