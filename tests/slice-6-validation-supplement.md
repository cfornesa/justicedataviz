# Slice 6N validation supplement

Tool Codex · Model GPT Luna 6.1 · Mode Medium (prompt routing).
Issue #68 · Milestone 14 · Base 50263b38b62456f70151185c723b65c75a706034.
Branch slice-6/validation-supplement.

## 1. Deliverables

This record is the sole repository change. The first validation record and its accepted findings remain in place. The [Muse assessment](https://github.com/cfornesa/justicedataviz/issues/68#issuecomment-7926422638) defines the supplement.

## 2. Functionalities

Independent checks only. No site fixes, host changes, signed-in requests or production access. N1, N8, N9 and N10 use the deploy record and issue comments. Live requests use GET without credentials or a cookie jar. Local database work used a new isolated MySQL instance.

## 3. Data structures and algorithms

None changed.

## 4. Testing

Evidence and results follow. Record references are to [#67](https://github.com/cfornesa/justicedataviz/issues/67). Deploy record read with git show origin/slice-6/host-deploy:tests/slice-6-deploy-record.md at 0f831750b64c8a58f801e2d8d1555bea4bfb7124. First validation record read from origin/slice-6/validation at 4b50a83f12258dc35aaa57ac1b52dcd7c065eeff.

| Check | Result | Evidence and output |
| --- | --- | --- |
| N1 | PASS, from the record only | Deploy proof P1 signed-out sweep and login form, P2 Gaza refresh job 2 success, P3 failure job 3 and recovery job 4, P4 week approval and BAD_COUNT=0, P5 draft/publish/revert F1–F5, P6 public comparison and cron equality, P7 secret counts zero and scan 4 checks. Comments [P1 findings](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911380900), [P2](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911784786), [P3](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911869168), [P4](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924632299), [P5](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924714535), [P6](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924815644), [P7](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924816174). Owner [pre-approval](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911944863) and [append-only correction](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924420505) precede the click at 19:54:19Z. Room list posted at [7924594966](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924594966); no restore click. No missing P step or output found. |
| N2 | PASS | curl -sS against https://test.justicedataviz.com, GET only. /owner-admin/ 200, 738 B, one form, one password input, zero links. Each of /owner-admin/?v=cards, /owner-admin/?v=log, /owner-admin/?v=pending, /owner-admin/?v=week, /owner-admin/?v=photo, /owner-admin/?v=edit, /owner-admin/?v=history, /owner-admin/?v=job returned 404, 1052 B, identical plain site 404 body, zero forms. No form submitted. HEAD was not rerun; [7911380900](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911380900) accepts the host's empty HEAD 200. |
| N3 | PASS | Same curl GET requests, SHA-256 and byte lengths below. All 11 public routes 200. Unchanged exhibit hashes match the Step 1 prefixes ce5fc508, dcfc51a1, 61c414e1, 23c45db6, 4fbbcf65. Police matches P5 F1/F5. [P6](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924815644) explains home, Police, Plain View, embed and query deltas after P4 and /sources after Gaza cron and P2/P3/P4. [7911380900](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911380900) accepts the cron delta. The Police three-room index is accepted append-only under 7924420505. Step 1 gives abbreviated hashes for most routes, so comparisons to it use those prefixes and sizes. |
| N4 | PASS | git diff --name-status b8ed81f3 50263b38 -- lib/pipeline.php lib/query/police-murders.php lib/shapes/police-murders.php lib/shapes/police-rooms.php scripts/approve_police_week.php scripts/build_police_data.php scripts/cron_refresh_police.php scripts/pull_gaza.php scripts/pull_media.php tests/police_gate_check.php tests/police_approval_test.php returned no rows. The slice-owned scripts/refresh_exhibit_body.php and scripts/seed_all_exhibits.php changed. Refresh routes through the publisher. Seed preserves body fields on duplicate when admin tables exist, per [#63 ruling](https://github.com/cfornesa/justicedataviz/issues/63#issuecomment-7906135250). |
| N5 | PASS | rg -in over PHP for (update\\|delete\\s+from) followed by admin_revisions or admin_publishes: no matches. Dynamic SQL reviewed in revisions.php: append to both tables uses INSERT. rg -n -i 'update\\s+exhibits\|on duplicate key update\|refresh_on_duplicate' found production body UPDATE at revisions.php:234 only, in jdv_admin_apply_published; body field list at lines 6–10 and dynamic SET at 232–234. Other exhibits UPDATEs in police.php, approve_police_week.php and touch_exhibit.php change updated_at only. Seed duplicate guard at lines 223–237 preserves body fields when admin tables exist; initial INSERT is permitted. Test-only fixture writes at admin_revisions_test.php:138,145 and admin_cards_test.php:169 deliberately simulate legacy/drift on disposable databases. Test SQL is outside the published production path. rg -n for shell_exec, backtick and system( in runner.php and scripts/admin_run.php found only an SQL identifier quote in runner.php:15, no execution. Worker uses proc_open with command array. |
| N6 | PASS | git ls-tree/git show scan of 159 tracked paths and both record blobs, plus #55–#69 comment bodies fetched through GitHub. Patterns covered bcrypt/Argon2 prefixes, token formats (GitHub, sk, AWS), quoted password, hash, user, host, database, API key and token assignments. Repo prefix hits: tests/admin_secrets_scan.php 4 and tests/slice-6-checks.md 4, pattern definitions and examples. Quoted config literal matches: config/db.example.php 5 (4 placeholders, 1 local address), tests/admin_mutation_check.php 1 (test fixture), tests/probe_refresh_route_test.php 5 (local test fixtures). Both record blobs zero matches. Comments: one quoted config literal at #67/7910346822, a config path reference. Zero full hash or token matches in comments. Config key and field names are not secret values. No actual host config was read. The local scan is pattern-based and cannot verify unknown host values. |
| N7 | PASS | tests/slice-6-checks.md prerequisites: isolated MySQL 9.6.0 on loopback, fresh jdv_supp_test, external JDV_DB_CONFIG with runtime-generated local admin hash, php scripts/admin_migrate.php created five tables, php scripts/seed_all_exhibits.php rows_after=6. php -S localhost:8000 -t public, no router. In documented order: php tests/admin_secrets_scan.php exit 0, PASSED 4 checks (47 files, log tables OK); php tests/admin_nobreak_check.php --url=http://localhost:8000 --update-baseline exit 0, 12 entries, then same without update exit 0, PASSED 12; php tests/admin_signed_out_sweep.php --url=http://localhost:8000 exit 0, PASSED 108; php tests/admin_mutation_check.php --url=http://localhost:8000 exit 0, PASSED 6. PHP 8.5 emitted warnings in secrets scan and sweep snapshot code; exit and headline as recorded. Initial run had incorrect relative code_root in the disposable config and 500s on admin GET. Corrected to absolute path and reran all four successfully. Database dropped and servers stopped. Generated baseline removed. |
| N8 | PASS, from the record only | P5 table: F1=F2=F3=F5, 15,269 B, SHA-256 503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42. F4 15,611 B, be8979f27f0bb13d81c666197ee7c1d3fb07f107f73564ba0370795e940966ca. F4 differs by +342 B, equal to revision size 13,963 minus 13,621, comment present; revert comment absent. All five hashes have 64 hex characters and equality and size claims agree. [P5](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924714535). |
| N9 | PASS, from the record only | P3 failure: GAZA_MISMATCHES=0 vs P2 after, state=stale, stale_reason=failed_pull, last_good_at=12:19:18Z. Recovery job 4 state=ok, stale_reason=null, last_good_at=12:22:04Z, sources current. [P3](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7911869168). |
| N10 | PASS, from the record only | Compared Step 1 and Step 16 cron schedule and command strings. Three identical standing entries, 0 temporary, CRON_EXACT_MATCH=True. Last-run annotations advance on two jobs; schedule and command text is identical character for character. Step 6 skipped runner cron under ROUTE R1. [P6](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924815644), [final](https://github.com/cfornesa/justicedataviz/issues/67#issuecomment-7924816174). |
| N11 | PASS | Read git diff b8ed81f3 50263b38 (44 files, 5,771 insertions, 40 deletions), including admin routes, cards, police, runner, revisions and seed. Scope is login, storage, cards, per-week approval, refresh, revisions, docs and tests. No AI surface, visitor controls, sorting or WCAG implementation added. Admin police route accepts one week and calls the existing gate; no bulk back-week approval. R5 defers bulk to Slice 14. No out-of-scope implementation found. |
| N12 | PASS | Read docs/PLAN.md section 13 and docs/ARCHITECTURE.md Admin at pin against [#57](https://github.com/cfornesa/justicedataviz/issues/57). PLAN supersedes #48 order, maps milestones and lists 5 Dynamic data and filters, 6 Admin core, 7 AI studio and control parity, 8 Government Killings, 9 Gaza, 10 Media Mentions, 11 ICE, 12 Incarceration Landscape, 13 Embed system, 14 Cutover. ARCHITECTURE Admin records R1 login, R2 storage, R3 refresh route, R4 gate reuse, R5 bulk deferred, R6 theme only, R7 revision projection, R8 lanes, and owner confirmations. No gap found. |

### N3 live response output

GET, status, bytes, SHA-256.

~~~text
/owner-admin/ 200 738 2935c036e09f411ae921c98991834c0cbfe57acf7b066e7631ee4faa9dca3808 forms=1 password=1 links=0
/owner-admin/?v=cards 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=log 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=pending 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=week 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=photo 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=edit 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=history 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/owner-admin/?v=job 404 1052 f2e2c2e4609084a0ea2fa6384319cff7d58c6fe28d616770a6038a1aa9190b62 forms=0 password=0 links=6
/ 200 6611 d4e3e4e66301ae500c45fa7870768ba8502572abcf0b216dceb266e332771043
/sources 200 10256 635fca28deac6f892698b3e955d19c7c27cba2d8b19612e0ec63318c9baae90e
/police-murders 200 15269 503cceda5d2866646684c6eecfc2666295272b12b652364e61589e8212fe0e42
/government-killings 200 3251 ce5fc508c1cd25a30ae1dd6e77c8072dd55a8d2abf3bafc82a29deba9693566c
/gaza 200 2924 dcfc51a1f2e31604c3a1afabf506a25ee90543c611522a82c3ed75d48803085c
/media-mentions 200 2952 61c414e1df7add3dd5648c3d967289dcbfddcea657d1bb40a81f80c19956ca96
/ice 200 3098 23c45db61aaba5a366cdff0218dc0f42632ed8c5460ddb7816a1b31c5e0d3391
/incarceration 200 3166 4fbbcf6586875aa657c2734508a3dbc63ad4a0decc4e89f843d1c2a27b5c9e0d
/police-murders?view=plain 200 9234 d264f963131ff225c99681c5ffe9e650df1be55ff2fbc1080bc425271cd5fea6
/police-murders/embed 200 14654 32a5756a2cf176ade74a4e0d8eda10217b1f7a2cc53cbdd91bd297188ea5ad71
/api/query.php?exhibit=police-murders 200 7966 4fe94eb8811eaf10f7dbf90c3ce6dfa12910217c4ec79597ce740c2daf8d935a
~~~

### Limits

Signed-in actions, host file contents and cron configuration were checked from the record only. The live host responses are a point-in-time sample. No production domain was contacted. The requested model label is the prompt's routing label.

## 5. Criteria / pass test

PASS. N1–N12 pass with the four specified record-only checks. The first record's accepted parts remain accepted. Test fixture writes in N5 are disclosed above.

## 6. Ramifications

This supplement supplies the missing checks for Muse's decision on #68 and Milestone 14. The issue remains open for Muse. No fixes were made.
