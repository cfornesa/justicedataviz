# Stale display check

PHP CLI render-function test with a stub PDO and synthetic fixture files copied
into a temporary public/data/status directory. The temporary copy of the
Sources renderer returned instead of exiting so its HTML could be captured.
No database or network was used by the render test.

Rendered lines, HTML entities decoded for readability

```
Data status: current, last good update 2026-12-18
Data status: STALE. The last pull failed. Showing the last good file from 2026-12-18.
Data status: STALE. The source's newest record is dated 2026-11-20.
Data status: not recorded
Data status: not recorded
```

The last two cases are invalid JSON and an absent file. An unknown schema
also returned not recorded.

The failed fixture's last_error passed through jdv_escape produced
`&lt;script&gt;x&lt;/script&gt;`. The rendered page contained no script tag.
The error is not displayed by the status line.

With a valid sentinel at public/data/x.json, the slug `../x` returned
not recorded. The slug check returns before constructing or reading a path.

PHP syntax check passed. The diff against the pinned base contains only
public/index.php and the named test and fixture files. Regression read
confirmed the home and exhibit rendering functions are unchanged.

The test-host forced failure (#24) was not run. No deployment, database,
live routes, or cron execution was checked. Dates use the date portion of
last_good_at and source_newest. A failed pull without a last good date
reports that the last good update is not recorded.
