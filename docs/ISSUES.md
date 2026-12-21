# Issue and Milestone Documentation

How work is planned, tracked, and closed on this repo. This mirrors the AugmentrART pattern at this project's lighter weight.

## Milestones

One milestone per slice. Every issue joins its slice milestone at creation. One slice, one milestone, no exceptions.

Created Dec 18, 2026. GitHub assigned the numbers in the original slice order: Slice 0 is milestone 1 through Slice 4 is milestone 5, then milestones 6 to 12 for the old Slices 5 to 11. Milestone 13 was added for the new Slice 5.

Owner ruling, Dec 20, 2026: the slice order changed (PLAN.md section 13). GitHub milestone numbers no longer follow slice numbers. Slice 5 is milestone 13. Milestones 6 to 12 are retitled to Slices 7 to 13, and a new milestone is created for Slice 6. The retitles are done by Muse on GitHub, not in this repo.

| Milestone | Scope |
| --- | --- |
| Slice 0 — Fit Test | One real exhibit page on a Hostinger test path, one real data file. Gates the architecture. |
| Slice 1 — Skeleton Site | Exhibits table, six seed rows, page shell, six routes, home cards, Data and Sources page. |
| Slice 2 — Shared Engine | Three.js shell, Time Lens, Focus Plaque, Count Wall, embed route with credit footer. |
| Slice 3 — Pipeline Skeleton | One data script per exhibit, dated JSON, stale-file rule, static sources landed. |
| Slice 4 — Police Murders Exhibit | Weekly gallery, owner approval gate. |
| Slice 5 — Dynamic Data and Filters (milestone 13) | Query layer, visitor-set periods and filters on Police. |
| Slice 6 — Owner Admin Overlay | Scope set by its own planning set. |
| Slice 7 — Government Killings Exhibit | TMK v1.2 Timeline Hall. |
| Slice 8 — Gaza Exhibit | Daily counts field, separate name wall, infrastructure panel. |
| Slice 9 — Media Mentions Exhibit | Topic-term queries, 30-day window, provenance log. |
| Slice 10 — ICE Exhibit | DDP aggregation, Vera detention freshness. |
| Slice 11 — Incarceration Landscape Exhibit | Vera county terrain, BJS flow mode. |
| Slice 12 — Embed System | Embed page, previews, code builder. |
| Slice 13 — Cutover | New site takes the domain. Old Power BI pages come down. |

## Issue creation comes before implementation

The planning lane (Claude Code, see MODEL-ROUTING.md) writes each slice's planning set and creates its GitHub issues before any implementation starts on that slice. No slice starts from the brief alone.

## Issue format

Every issue carries five parts:

1. **Deliverables.** The exact files, pages, or data outputs the issue produces.
2. **Functionalities.** What each deliverable does, in plain terms.
3. **Data structures and algorithms.** Tables, file shapes, and the method used. "None" is a valid entry when it is true.
4. **Testing.** The checks that prove the work, named before the work starts.
5. **Criteria / pass test.** The pass lines and kill lines. A result is pass, fail, or indeterminate; indeterminate is a terminal result, not a pass.

Each issue also names: its slice and milestone, its lane (tool, model, mode), its target user profile where relevant, what must not break, and its dependencies on earlier issues.

## Working rules for issues

- One issue, one lane. Work that needs two lanes is two issues.
- An issue's branch is named for the issue: `slice-<n>/<issue-slug>`.
- Runners stage and commit only the files the issue names. Never `git add -A`.
- A build is not done until it is committed, pushed, and the remote tip is verified.
- Record comments (evidence, gate results, walk notes) go on the issue as the work happens, not in a batch at the end.

## Close rules

- An issue closes only when its pass lines pass and the evidence stands in an issue comment.
- A slice is not done when its work is done. A slice is done when all its issues are closed and its scorecard line is written in MODEL-ROUTING.md.
- A milestone closes when its slice closes.
- The final slice, Cutover, closes only when all six exhibits pass the PLAN.md section 10 test on the live domain.
