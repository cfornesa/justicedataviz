# AGENTS.md — Justice Data Viz

Rules for every agent working in this repo. Read this file, docs/PLAN.md, and your issue before you start.

## What this project is

Six interactive data exhibits that replace the Power BI site on justicedataviz.com. Host: Hostinger. Stack: PHP, MySQL, one `exhibits` table, JSON data files, Three.js inside exhibit pages. Plan of record: docs/PLAN.md. Architecture: docs/ARCHITECTURE.md. Sources: docs/DATA-SOURCES.md.

## Start rules

1. Work only in this repo, `cfornesa/justicedataviz`. Confirm the repo and branch before any command.
2. Work from your issue. Issues are created before implementation (docs/ISSUES.md). If your issue does not exist, stop and say so.
3. Work on the branch your issue names. Never work on `main` directly, except the Codex merge lane.
4. State your tool, model, and mode in your first record on the issue. The prompt you were given names them; do not change them mid-task.

## Working rules (Karpathy four)

1. **Think before coding.** State your assumptions. Ask when unsure. Do not guess silently.
2. **Simplicity first.** The smallest change that meets the issue. No speculative features, no parallel paths.
3. **Surgical changes.** Touch only the files your issue names. No unrelated edits, no drive-by fixes.
4. **Goal-driven execution.** Your issue's pass test is defined before you start. Prove it passes. Report what you checked, what you did not check, and what is assumption or unverified.

## Hard rules

- **No secrets.** Never write a password, API key, token, or database credential into any file, issue, prompt, or commit. Connection values live outside this repo.
- **No production access.** No agent connects to the live Hostinger database or the live domain. Test-path work only, until Slice 15.
- **Data honesty.** A plaque shows only fields its source holds (docs/DATA-SOURCES.md). Never invent a field, a date, or a figure. A failed data pull keeps the last good file; never publish an empty exhibit.
- **Staging discipline.** Stage and commit only the files your issue names. Never `git add -A`.
- **Finish the loop.** A build ends with: commit, push the named branch, verify the remote tip, and report all three on the issue.
- **Record as you go.** Evidence, gate results, and walk notes go on the issue when they happen.

## Close rules

An issue closes only when its pass lines pass and the evidence stands in an issue comment. A slice closes only when all its issues are closed and its scorecard line is written in docs/MODEL-ROUTING.md.
