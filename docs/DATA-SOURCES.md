# Data Sources and Interpretability

One entry per exhibit: source, access, licence or credit, fields used, update cadence, and the honesty note that must stand on the site's Data and Sources page. Full rulings: PLAN.md sections 3 and 6.

Rule for every exhibit: a plaque shows only fields the source holds. No invented fields. Gaps in the source are shown as gaps.

## 1. Police Murders — Mapping Police Violence

- Access: free download (CSV and XLSX) from mappingpoliceviolence.org.
- Cadence: the source updates every weekend; records carry about a 2-week lag. Site refresh weekly; each pull is approved whole by the owner before it publishes.
- Verified Dec 18, 2026 (Slice 0 audit): the public XLSX at mappingpoliceviolence.us/s/MPVDatasetDownload.xlsx is stale. Its internal modified date is 2026-08-22, it holds 15,550 dated rows, and its maximum incident date is 2026-08-18. A weekly refresh against this file alone would never change. Settled (#15, owner ruling O3): the pipeline source is the public XLSX; the Airtable download route blocks scripts.
- Fields used: victim name, age, race, gender, image URL, date of incident, city, state, officers involved, news article link.
- Visitor filters (Slice 5, Dec 20, 2026): period (incident date, inclusive), race, gender, state, and age range. Groups combine by AND; values inside one group combine by OR.
- Only the approved pull is queryable. A pending pull is never read, and a withheld record or photo is absent from every public file. The period note states when an overlapping week is not approved.
- Name and race: the source's withheld literal and an empty value read `Withheld/Unknown`; the source does not separate the two. Such names sort last.
- Age rule: age is one inclusive range. A missing or non-numeric age (such as "Unknown") never matches an age bound, and still shows when no age bound is set.
- Honesty notes: the source holds no date of birth, so plaques show age only. Some image URLs are wrong or dead; a missing or broken photo falls back to a default profile image with the name. Photos are published with the whole pull, so a wrong one can appear before the owner withholds it.

## 2. Gaza — Tech for Palestine

- Access: free JSON and CSV, no key, at data.techforpalestine.org.
- Cadence: daily casualty counts update daily. The killed-in-Gaza named list updates only when Gaza's Ministry of Health releases a new list.
- Fields used: daily deaths and injuries; named list name, English name, date of birth, sex, age; infrastructure damage counts.
- Honesty notes: daily counts and the named list are two different datasets and can differ. The named list holds no per-person date of death and no photos. The two layers stay separate and labelled: counts by day on the timeline, names on a separate wall. A name card never sits on a specific death day. The source itself notes the named list is an undercount.

## 3. Media Mentions — the owner's aggregator

- Access: Google News search and Reddit search, run by the site's own scrape.
- Query design (owner, Dec 18, 2026): plain topic terms, one set per topic room. Starting terms: "Gaza", "Palestine", "Rohingya", plus terms for the Darfurian and Kivutian topics.
- Cadence: weekly scrape. Window: the trailing 30 days. The exhibit measures current attention; no long archive is built.
- Provenance: every story logs query term, platform, date pulled, outlet or subreddit, and URL. No story enters the exhibit without that record.
- Honesty note: the aggregator reflects its query list only. It is a sample of attention, not all coverage.

## 4. ICE Detentions and Deportations — layered sources (owner-locked, Dec 18, 2026)

- Canonical: Deportation Data Project (deportationdata.org). Free, CC0. Processed files for arrests, detainers, detention stays and stints, removals, encounters, facilities, 287(g) agreements. Release cycle about monthly. No API; the pipeline downloads processed files per release.
- Query route: the Hugging Face mirror of the DDP tables (Nason/ice-database, CC0), read by SQL through Datapond/DuckDB or the datasets API. Mirror totals must be verified against DDP release notes before publish.
- Freshness: Vera's GitHub archive of ICE detention statistics (vera-institute/ice-fytd-stats), cleaned CSVs, about twice a month. Aggregate detention counts only.
- Cross-check only: TRAC. Its bulk access is subscription; it is never a pipeline source.
- Honesty notes: records are anonymised; there are no names and no photos. Release files have had known errors in the past (the DDP flags these), so totals carry the release date.

## 5. Government Killings — TMK dataset (owner-ruled, Dec 18, 2026)

- Source: Targeted Mass Killing (TMK) dataset, Harvard Dataverse, version 1.2. Files: tmk_events_release_1.2.xls, tmk_annual_release_1.2.xlsx, tmk_codebook_update_1.2.pdf.
- Credit, required on the page: Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), "Introducing the Targeted Mass Killing Dataset for the Study and Forecasting of Mass Atrocities," Journal of Conflict Resolution 64(7-8).
- Scope: targeted mass killing episodes, 1946 to 2022. Fields used: perpetrator, target group, country, start and end dates, deaths, TMK ordinal severity, conflict type (civil war or international war), intent indicators, triggering-event and episode-ending descriptions.
- Cadence: static. Refresh only when TMK posts a new version.
- Honesty notes: the figures are TMK's as published. They replace the old dashboard's compiled figures, and the totals differ from the old dashboard by design, not by error. TMK counts targeted killing episodes; famine deaths and war deaths as such sit outside its rule.

## 6. Incarceration Landscape — Vera Institute and BJS

- Sources: Vera Institute Incarceration Trends dataset (county jail 1970 onward, county prison 1983 to 2019, state prison to 2022; CSVs on Vera's GitHub under Vera's licence terms). Vera built the dataset mainly from Bureau of Justice Statistics series. BJS direct series for the flow view: prisoners, probation, parole tables; NCVS API as context only.
- Cadence: on Vera releases (about yearly), plus a yearly BJS refresh.
- Unit: one county in one year. Aggregate counts only. No persons, no photos, no stories.
- Honesty notes: county prison data ends earlier than jail data. Small-county figures in non-census years are source estimates. Vera licence terms govern reuse of its dataset; BJS data is federal public data.
