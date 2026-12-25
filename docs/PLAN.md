# Justice Data Viz — Plan of Record

Snapshot: Dec 18, 2026. This file is the site shape brief as ruled by the owner on Dec 18, 2026 (shape, sources, architecture, build routing, slice plan). From this commit forward, this repo copy is canonical; planning updates land here first.

---

# Justice Data Viz — New Site Shape Brief

Status: Shape ruled by the owner, Dec 18, 2026. Exhibit 6 (BJS and Vera) ruled in on Dec 18, 2026.
Scope: The new site replaces the current Power BI site on the same domain, justicedataviz.com.
This brief builds out the overall shape for all six exhibits. No exhibit is built alone first.

## 1. Core idea

One exhibit engine. Six exhibits.

Every exhibit is a Three.js space that a visitor can enter, move through, and focus.
Every exhibit shares the same five parts. A visitor learns the controls once and can use every exhibit.

The five shared parts:

1. **Time Lens.** The visitor picks a day, a week, a month, a year, or a custom range. The space rebuilds for that time window only. This is the main control in every exhibit.
2. **The Space.** A Three.js room, hall, or field. One object in the space stands for one record, one story, or one event, based on the exhibit.
3. **Focus Plaque.** A click or tap on an object opens its plaque. The plaque shows the record fields for that exhibit. It never invents a field the source does not hold.
4. **Story Link.** Where a source holds a story link, the plaque carries one button. The button opens the story in a new tab, outside the exhibit site.
5. **Count Wall.** Each space shows the full scale for the chosen window: total records, and the total for all time. Small windows stay human. The wall keeps the scale honest.

Plus two site-wide parts:

6. **Plain View.** Every exhibit has a 2D list and chart view of the same window. It serves screen readers, low-power phones, and visitors who cannot use a 3D space. Same data file, no extra data work.
7. **Embed Shell.** Every exhibit is an embeddable widget (see section 5).

Police, as built (Slice 7, Dec 25, 2026): the time control on the Police exhibit is the timeline inside its filter-and-sort header (section 3.1), not the shared Time Lens.

## 2. Site map

- **Home / Lobby.** Plain responsive cards, one per exhibit (architecture ruling, section 11: simple site, Three.js inside the exhibit pages only). Each card shows the exhibit name, its live total, and its last update date.
- **Exhibit pages (6).** One page per exhibit. Each page holds: the 3D space, the Time Lens, the Count Wall, a short text intro, the source line, the update date, the Plain View toggle, and the embed code for that exhibit.
- **Data and Sources page.** One entry per exhibit: source name, source link, fields used, update cadence, known limits, and credit line. This page carries the honesty notes from section 6.
- **Embed page.** A live preview and a code generator for all six widgets (section 5).
- **About page.** The current site mission text, kept. The method note: exhibits show source data as published; gaps in the source are shown as gaps.
- **Archive.** Past time windows stay reachable by the Time Lens. No window is deleted when a new one is added.

## 3. The six exhibits

Refresh-stream rule (Dec 20, 2026): an exhibit that needs a stream of refreshes uses visitor-set periods and filters, served from its approved data by one query endpoint (ARCHITECTURE.md, Query layer). Police is proven first, in Slice 5.

### 3.1 Police Murders — The Memorial Gallery
Source: Mapping Police Violence. Update: weekly (source updates every weekend; about a 2-week lag).

- Store: the full source, every dated record. The first full pull holds 15,550 records in 712 weeks. (As built in Slice 7; supersedes one week of cases per room as the visitor's view.)
- Arrive: the filter-and-sort header comes first, then the space, then the record view. The bare page builds no room and requests no photo. The header shows the matching count as the filters change, and nothing is shown until the visitor presses **Show N records**. A link that carries filter, sort, batch, or `room` values opens directly; the embed route shows batch 1, newest first, with the header collapsed.
- Filters and sort: a timeline slider with start and end dates, State, race, gender, age range, one Reset, and six sorts (newest, oldest, name A to Z, name Z to A, youngest, oldest age).
- Space: a quiet gallery, 20 records per batch, with Previous and Next. `?room=<week>` links still open one week.
- Object: one framed photo per victim. A record with no photo, or a broken one, gets a default profile image with the name under it.
- Plaque: photo, name, age, date of death (date of incident), city and state, race and gender as recorded, officers involved where the source holds them. A withheld or unknown name or race reads `Withheld/Unknown`; such names sort last in both name sorts.
- Story link: the news article link from the source.
- Limit: the source holds **no date of birth**. The plaque shows age. It does not show a birth date.
- Gate: the owner approves the **whole pull**, records and photos, in one act (owner ruling, Dec 21, 2026; supersedes the per-room weekly gate). A wrong photo can publish unseen; the remedy is to withhold it afterwards, per record or per photo, before or after approval (ARCHITECTURE.md, Pull approval and withholds). A wrong photo is a real harm.
- Access: the Exhibit Traversal and Access Contract (section 13) is built on this exhibit: named filters, visitor sort, batches of 20, Plain View parity, WCAG 2.2 AA.

### 3.2 Gaza — The Timeline Field
Sources: Tech for Palestine. Daily casualties (JSON/CSV, updated daily), killed-in-Gaza named list (72,835 records; fields: name, English name, date of birth, sex, age), infrastructure damaged. Update: daily for counts; the named list updates only when the Ministry of Health releases a new list.

- Space: a dark field of points. One point stands for one day. Point height and light show deaths and injuries that day. The visitor scrubs the Time Lens across days or picks a range, and the field rebuilds.
- Victim layer: a separate wall of name cards from the named list. A card shows name, date of birth, and age. A card can be browsed by age group (child, woman, man, senior).
- Honest limit: the named list holds **no date of death per person**. A name card must never be placed on a single death day. The day view shows counts. The name wall shows people. The two layers stay labelled as two layers.
- Second panel: infrastructure for the chosen range: homes, schools, mosques, and civic buildings destroyed or damaged.
- No photos exist in this source. The design uses names and light, not images.

### 3.3 Media Mentions — The Attention Rooms
Source: the owner's own aggregator, confirmed Dec 18, 2026: Google News searches and Reddit searches. Query design, per the owner Dec 18, 2026: plain topic terms, such as "Gaza", "Palestine", and "Rohingya", one term set per topic room, run against both Google News and Reddit. The window is time-limited: the past 30 days or so. That window is the exhibit's frame, not a gap: this exhibit measures current attention, so no long archive is built. The starting term list is written into the pipeline config at build, starting from the owner's named terms and the dashboard's topic peoples (Palestinian, Darfurian, Kivutian, Rohingya). Provenance is logged for every story from the first run: query term, platform (Google News or Reddit), date pulled, outlet or subreddit, and URL. Update: weekly scrape, each run covering the trailing 30 days.

- Space: one room per topic. Topics are the peoples covered, for example Palestinian, Darfurian, Kivutian, and Rohingya peoples. The visitor moves between topic rooms.
- Object: one card per story. A card holds headline, outlet or subreddit, date, and group.
- Plaque: the full headline record. Story link opens the story or post in a new tab.
- Count Wall per room: story count for the window, and share of attention across all topic rooms for the same window. The gap between rooms is the exhibit's point.
- Time Lens: day, week, or month, inside the trailing 30-day window. A range shows how attention rose or fell per topic.
- Fix carried over: the current Power BI report renders empty with a 1969 date filter. The new pipeline writes a dated file per scrape, so a broken scrape shows the last good week and a stale date, never an empty room.

### 3.4 ICE Detentions and Deportations — The Departure Hall
Sources (checked Dec 18, 2026; layered setup RULED by the owner Dec 18, 2026). There is no first-party API for case-level ICE data. The free routes, ranked:

1. **Canonical: Deportation Data Project (DDP).** Free, CC0. Original ICE files plus processed versions: arrests, detainers, detention stays and stints, removals, encounters, facilities, and 287(g) agreements, as Excel, CSV, Stata, or Parquet downloads, plus an explore tool that filters and downloads subsets. Latest release covers enforcement through August 6, 2026. No API, and the site can bot-challenge scripts, so the pipeline downloads the processed files per release (about monthly, not weekly).
2. **Programmatic route: the Hugging Face mirror of the DDP data (Nason/ice-database).** The same DDP tables as a queryable database: 23.5 million rows, FY2012 to August 6, 2026, CC0, readable by SQL through Datapond/DuckDB or the Hugging Face datasets API, with no multi-gigabyte download. This is the closest thing to an API that exists for this data. It is a third-party mirror, so every release used must be verified against the DDP release notes and totals before publish.
3. **Freshness filler: Vera's GitHub archive of ICE detention statistics (vera-institute/ice-fytd-stats).** ICE publishes a detention management spreadsheet about twice a month and overwrites the old one. Vera archives every report since 2020 and posts cleaned CSV files (current detained, book-ins, alternatives to detention, monthly summary). Scriptable from GitHub. Aggregate counts only. It keeps the detention numbers current between DDP releases.
4. **Official originals: ICE FOIA Library and the ICE detention management page.** Free spreadsheet downloads of ERO arrests, detentions, removals, and encounters as-of files. This is the likely origin of the current Power BI dashboard's row-level table. No API, and files are replaced, not versioned.
5. **DHS Office of Homeland Security Statistics (OHSS).** Monthly immigration enforcement tables as Excel downloads, ICE coverage 2014 onward, with a report catalog and data dictionaries. Aggregate monthly counts only. No API.
6. **TRAC: cross-check only.** Its immigration tools and reports are free on the web, but deeper and bulk access sits in its subscription service, and it offers no open API or bulk download for this use. It does not serve as a pipeline source.

Update: DDP release cycle (about monthly) for case-level data; Vera GitHub files about twice a month for detention counts.

- Space: a hall of case points, in the same pattern as Gaza. One point stands for a group of cases for a day or week: count set by the Time Lens so the space stays readable.
- Filters beside the Time Lens: country of citizenship, age group, gender, criminal-history category as recorded, detention or removal.
- Plaque: the aggregate for the focused group: count, age range, share who are children, share with no criminal charge, top countries.
- Honest limit: these records are anonymised. There are no names and no photos. This exhibit shows people as counts and groups only, and says so on the page.
- Story link: none per case. The plaque links to the source release note instead.

### 3.5 Government Killings — The Timeline Hall
RULED Dec 18, 2026: the source is the official TMK dataset from Harvard Dataverse, version 1.2 (files: tmk_events_release_1.2.xls, tmk_annual_release_1.2.xlsx, tmk_codebook_update_1.2.pdf). The owner chose the published TMK figures over his dashboard's compiled figures, to keep provenance and lineage clean. The UCDP fallback and the hand-built table both stand down as sources. The Dataverse file name matches the "TMK Events Release" label in the dashboard. Scope change, stated plainly: the exhibit runs 1946 to 2022 on TMK episodes; the old dashboard's figures (its 85.7 million total and the three China rows in the screenshot) do NOT carry over, and the exhibit page must say the figures changed because the source changed. Citation required: Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), Journal of Conflict Resolution 64(7-8).

Source (superseded record): not yet recalled by the owner. Believed shape: one record per domestic event, per country, with a description per event. The current dashboard's table supports this: actor, primary nation, secondary location, government oppression flag, description, civil war flag, international war flag, deaths, start date, end date; 1945 to 2020; total 85,702,687. Update: static. This is a closed historical set.

Owner candidate checked Dec 18, 2026: the Uppsala Conflict Data Program (UCDP), Uppsala University. Verdict: almost certainly NOT the original source. Three mismatches. (1) Coverage: UCDP event data (GED and One-sided Violence) starts in 1989; only the UCDP/PRIO Armed Conflict Dataset starts near WWII, in 1946, and it codes armed conflicts, not government killings of civilians. (2) Scale: the dashboard totals 85.7 million deaths and holds single events above 20 million; UCDP GED best estimates total about 4.26 million deaths for all violence types, 1989 to 2025, and one-sided violence about 1.27 million. Events such as the Cultural Revolution sit outside UCDP time coverage and outside its counting rules. (3) Fields: UCDP holds no narrative description per event and no civil war / international war / government oppression flag set. Its One-sided Violence unit is the actor-year, with a 25-death-per-year threshold, not the domestic event.

Designated fallback (owner, Dec 18, 2026): if the original source is not found, this exhibit rebuilds on UCDP anyway, with a changed and honest scope. Primary file: UCDP Georeferenced Event Dataset (GED), filtered to type of violence 3 (one-sided violence) where side A is a government. GED is event-level: date, place with coordinates, country and region, conflict and dyad names, deaths as low / best / high estimates, deaths of civilians, source article and source headline, and a place description. Secondary file: the UCDP One-sided Violence Dataset for actor-year totals per government and country. All UCDP datasets are free under CC BY 4.0 with citation, and a JSON API exists. Under the fallback the hall's timeline runs 1989 to the present, not 1945 to 2020; the exhibit name and text must say so. The plaque's description slot shows the GED place description and source headline, labelled as such, never as a written event history. The low / high range shows on the plaque: this exhibit gains an uncertainty display the original dashboard lacked.

Lead found Dec 18, 2026 (owner, from the dashboard itself): the web report carries the label "TMK Events Release". TMK is the Targeted Mass Killing dataset (Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski, Journal of Conflict Resolution, 2020; Australian National University). Free on Harvard Dataverse: version 1.0 (201 episodes, 1946 to 2017), version 1.1, and version 1.2 (2024, updated to 2022). Fit against the dashboard: STRONG on structure. TMK holds perpetrator and target groups, country and location, precise start and end dates, deaths per year, the type of conflict (civil war or international war), intent indicators, and descriptions of triggering events and episode endings. That maps onto the dashboard's Actor, Primary Nation, Secondary Location, Civil War, International War, Start Date, End Date, and Description columns, and its 1946 start sits close to the dashboard title's 1945. OPEN on scale: TMK counts targeted civilian deaths per episode, and its China records are narrow episodes (for example the 1975 Shadian massacre, about 1,600 deaths). TMK alone does not produce the dashboard's headline figures or its 85.7 million total.

Screenshot evidence, Dec 18, 2026 (owner, China filter on the dashboard). Three rows, all Actor "Government of China", Government Oppression True, war flags NA: Cultural Revolution, 16,500,000 deaths, Aug 1, 1966 to Sep 9, 1976; Tibetan Uprising, 50,000 deaths, Mar 20, 1959 to Mar 22, 1959; Great Leap Forward, 10,000,000 deaths, Jan 1, 1958 to Jan 31, 1962. Filtered total: 26,550,000. CORRECTION: the 26.55 million figure recorded earlier in this brief's drafting was this China subtotal, not a Cultural Revolution figure. Verdict change: these rows do NOT match the TMK dataset. TMK has no Great Leap Forward episode (its rule is direct targeted killing; famine deaths sit outside it). TMK's Tibetan Uprising deaths run 2,000 to 10,000, not 50,000, and TMK is coded by episode-year, not by a three-day window. The dashboard's dates carry a compiler's hand: the Cultural Revolution ends on Sep 9, 1976, the day Mao died. The death figures are round reference-style estimates (16.5 million is the "official" Cultural Revolution abnormal-deaths figure that circulates in secondary sources). LIKELY origin, current best read: the table is a hand-built compilation from general reference sources, built by the owner or taken from a shared sample file, and "TMK Events" is the table's name, taken from the targeted-mass-killing concept, not from the TMK dataset. The Dataverse diff stays as the cheap decisive test, but the expectation is now that it fails. If the table is the owner's own compilation, its source file is his Power BI model: the exhibit's data step becomes an export of that table, and the honesty note must state that the figures are as compiled, with no per-event source recorded.

- Space: a long hall. The floor is a timeline from 1946 to 2022 (TMK v1.2 coverage). One panel stands at its start year for each TMK episode.
- Object: one episode panel. Panel size grows with deaths, on a stated scale. The scale note sits in the room, because death counts span hundreds to millions.
- Plaque: perpetrator, target group, country, start and end dates, deaths (TMK annualized figures, with the TMK ordinal severity score), conflict type (civil war or international war), intent indicators, and the triggering-event and episode-ending descriptions from the TMK record.
- Time Lens: a range slider over the hall. A chosen range dims events outside it and re-counts the wall.
- Blocker: none. Source ruled Dec 18, 2026 (TMK Dataverse v1.2, above). The pipeline pulls the two TMK data files once and re-pulls only on a new TMK version.

### 3.6 BJS and Vera — The Incarceration Landscape
Status: Ruled in by the owner, Dec 18, 2026. One exhibit, two modes (Vera map, BJS flow), as written below.

Sources: Vera Institute Incarceration Trends dataset (county-level jail data 1970 onward, county-level prison data 1983 onward, state-level files, CSV on Vera's GitHub, with a codebook and a download licence the user must agree to). Vera built this dataset mainly from Bureau of Justice Statistics (BJS) series: Census of Jails, Annual Survey of Jails, National Corrections Reporting Program, and National Prisoner Statistics. BJS direct series for the flow view: Corrections Statistical Analysis Tool data (prisoners, probation, parole), plus the NCVS API (victimisation, Socrata REST, CSV/JSON) as context only.

Why one exhibit, not two: Vera's dataset is curated BJS data. A BJS exhibit and a Vera exhibit would show the same numbers twice. One exhibit with two modes uses each source for what it does best: Vera for place, BJS for system flow.

Why this exhibit differs from the other five: its data is aggregate counts by place and year. It holds no persons, no photos, no stories, and no per-event records. Its unit is a county in a year. The shape must not fake a person layer.

- Space, Map Mode (Vera): a Three.js terrain of the United States. One pillar per county. Pillar height is the incarceration rate for the chosen year and layer. Layers: jail rate, prison rate, pretrial share, and racial disparity (Black rate divided by white rate) where the data holds it. Colour shows change since the prior chosen year: rising, flat, or falling.
- Time Lens: a year slider from 1970 to the latest year, with a play button. The terrain animates year by year. This is the one exhibit where the Time Lens is a single year, not a range, because each county file row is one county in one year.
- Focus Plaque (county): county and state, year, jail population and rate, prison population and rate, pretrial share, Black and white rates and the gap, and the county rank in its state. Story Link goes to the Vera county trend page or the BJS source table for that series, in a new tab.
- Space, Flow Mode (BJS): a flow hall. Five stations in a line: Victimisation (NCVS context), Jail, Prison, Probation, Parole. One block per station, sized by the BJS count for the chosen year and state or nation. The visitor walks the line and sees where people sit in the system at that year. Plaques show the BJS series name, the count, and the rate per 100,000.
- Count Wall: national total in jail and in prison for the chosen year, the peak year, and the change since 1970. Texas and Harris County get a home view: the exhibit opens on the visitor's own state if the host page sets it, else on the nation.
- Honesty notes: county prison data ends earlier than jail data (county prison to 2019, state prison to 2022, jail later); gaps are estimation in the source for small counties in non-census years; Vera's licence terms govern reuse, while BJS data itself is federal public data. All three notes stand on the page.
- Update: on Vera dataset releases (about yearly, versioned), plus a yearly BJS refresh. No weekly work.
- Place in the site: Exhibit 6, paired in the lobby with Police Murders. The pair tells one US story: police killings at the front door of the system, incarceration as the system itself. It also serves as the site's Recidiviz-style impact analytics piece: place, disparity, and trend, stated plainly.
- Embed: same widget shell. Map Mode is the embed default, because a single animated map reads well on an outside page.

## 4. Data pipeline (shared)

- One script per exhibit. Each script pulls its source, keeps only the fields its exhibit uses, and writes small dated data files: one file per time window (week for Police, day-range chunks for Gaza and ICE, week for Media, one full file for Government Killings, one file per year and layer for the Incarceration Landscape).
- The exhibit pages read only these files. No visitor browser ever calls a source API or a scrape target directly.
- Each publish writes the update date into the file. Every page and every embed shows it.
- A failed pull keeps the last good file and flags the exhibit as stale on the Data and Sources page. It never publishes an empty exhibit.
- Cadence summary: Police weekly (Monday, after the weekend source update; the pull waits for the owner to approve it whole). Gaza daily (automatic), named list on release. Media weekly (with the Police run, same review pass). ICE on source release. Government Killings once, from TMK Dataverse v1.2; refresh only on a new TMK version. Incarceration Landscape on Vera releases (about yearly) plus a yearly BJS refresh.

## 5. Embed system (shared)

- All exhibits live on the one Hostinger account under justicedataviz.com. The embed route is the exhibit page route with an embed flag (section 11). A separate exhibits subdomain is optional, not required.
- An outside site pastes one small code block per widget. The block loads the exhibit from the host address in a frame. The outside site needs no data, no code, and no Three.js.
- Widget options, set in the code block: exhibit, starting time window, theme (dark or light), and height.
- Every widget carries a fixed footer: exhibit name, source credit, update date, and a link back to the full exhibit on justicedataviz.com. The credit travels with the widget.
- A weekly update reaches every embedded copy at once, because all copies load from the one host.
- The Embed page gives a live preview per exhibit and builds the code block from the chosen options.

## 6. Honesty notes (must stand on the Data and Sources page)

- Police: no birth dates in the source; some photo links are wrong or dead; counts carry about a 2-week lag.
- Gaza: daily counts and the named list are two different datasets and can differ; the named list is an undercount by its own source note; no per-person death date and no photos.
- Media: the aggregator reflects its query list only (plain topic terms on Google News and Reddit, trailing 30 days). It is a sample of attention, not all coverage.
- ICE: records are anonymised case records; release files have had known errors in the past (the Deportation Data Project flags these), so totals carry the release date.
- Government Killings: source is the TMK dataset (Harvard Dataverse v1.2; Butcher et al. 2020), cited on the page. The page must state that the figures are TMK's as published, that they replace the old dashboard's compiled figures, and that the totals differ from the old dashboard by design, not by error. TMK counts targeted mass killing episodes, 1946 to 2022; famine deaths and war deaths as such sit outside its rule.
- Incarceration Landscape: county prison data ends earlier than jail data (county prison to 2019, state prison to 2022); small-county figures in non-census years are source estimates; Vera licence terms govern reuse of its dataset, BJS data is federal public data.

## 7. Three.js build rules (shared)

- One engine, written once: room shell, camera move (drag look, click-to-move, and buttons), focus and plaque, Time Lens hook, Plain View switch. Exhibits differ by data file, object builder, and room dressing only.
- Performance caps: a space loads only the chosen window; object counts per room stay in the low hundreds at most; photo textures load only for frames in view; repeated objects use instancing.
- Mobile: the space works by touch; the Plain View is the default on small or weak devices when the 3D load fails.
- No exhibit requires a login, a download, or sound.

## 8. Build order (superseded by section 13, Dec 18, 2026)

The slice plan in section 13 is the build order of record. This section stands as its first draft.

0. Fit test (gates the architecture ruling, section 11): one real exhibit page on a Hostinger test path, one real data file, phone and desktop loads, 3D run, embed footer, one cron refresh.
1. Engine slice: lobby shell, one room shell, Time Lens, Focus Plaque, Count Wall, Plain View, embed shell. Proven with Police data as the test file, but delivered as the shared engine, not as a Police-only site.
2. Data slice: all six pipeline scripts and the Data and Sources page, including the Government Killings placeholder entry marked source-pending.
3. Exhibit slices, in this order: Police, Gaza, Media, ICE, Incarceration Landscape, Government Killings (last; source ruled, TMK Dataverse v1.2).
4. Embed slice: widget options, Embed page, footer credit.
5. Cutover slice: the new site replaces the old on justicedataviz.com only after all six exhibit pages pass their checks. The old Power BI pages stay live until cutover day.

## 9. Open items for the owner

1. Government Killings: RESOLVED Dec 18, 2026. Source is the official TMK dataset, Harvard Dataverse version 1.2 (tmk_events_release_1.2.xls, tmk_annual_release_1.2.xlsx, 1.2 codebook). The old dashboard figures do not carry over.
2. Media Mentions: RESOLVED Dec 18, 2026. Queries are plain topic terms (owner's examples: "Gaza", "Palestine", "Rohingya") run on Google News and Reddit, over a trailing 30-day window. The term list goes into the pipeline config at build.
3. ICE: RESOLVED Dec 18, 2026. The owner locked the layered setup in section 3.4 (DDP canonical, Hugging Face mirror for queries, Vera GitHub for detention freshness, TRAC as cross-check only).
4. Gaza: RESOLVED Dec 18, 2026. The owner confirmed the two-layer rule: counts by day on the timeline, names on a separate wall, never merged.

Ruled and closed: BJS and Vera is Exhibit 6 (Dec 18, 2026), one exhibit with two modes (Vera map, BJS flow).

## 10. Pass test for this shape

- A visitor can state, after one exhibit, how to use all six.
- Every exhibit answers three things in under a minute: what happened in this window, how big is it in full, and where can I read the story.
- Every fact on a plaque is a field in its source. No invented fields.
- Every embed on a test external page loads, shows its credit footer, and reflects the latest weekly update with no change to the external page.

## 11. Architecture (RULED by the owner, Dec 18, 2026, subject to the fit test below)

Owner direction: this site fits Hostinger and MySQL better than Replit. Outside the data refreshes, the site is a set of exhibits. Each exhibit can stand as one row in one table. The site itself can stay simple and not flashy, as long as every exhibit works on any screen size and device.

Proposed stack, one host only:

- **Host:** Hostinger Cloud Startup (the plan already paid through Dec 21, 2027). Domain, files, database, and cron all on this one account. No second serving path. This follows the split-platform lesson from AugmentrART: one host, tested early.
- **Stack:** PHP and MySQL (MariaDB), the native fit for this host. No framework, no build step, no Node. Three.js for the exhibit spaces, self-hosted or CDN.
- **One table: `exhibits`.** One row per exhibit. Fields: slug, title, description, html, css, js, source name, source URL, credit line, data file path, updated date, published flag, sort order, embed settings. A page request reads one row by slug and prints it into one shared page shell: CSS in the head, HTML in the body, JS at the end, metadata escaped, exhibit code fields printed as stored (owner-authored only).
- **Data stays out of the table.** The refresh pipeline still writes small dated JSON files per exhibit and window (section 4). The exhibit row points at its data file. Reasons: Gaza holds 72,835 name records; ICE source files hold millions of rows before aggregation; Vera holds one row per county per year. Those records would bloat the table and slow every page. JSON files serve fast, cache well, and keep the table small enough to back up in one export.
- **Embeds from the same domain.** The same page route with an embed flag strips the site chrome and adds the credit footer (section 5). A separate exhibits subdomain is optional, not required. One host serves the site and every widget.
- **Refresh split by weight, serving never split.** Light pulls run as Hostinger cron PHP scripts (Tech for Palestine daily JSON, Mapping Police Violence weekly file, Media weekly scrape). Heavy transforms run off the host and upload only the finished small JSON (ICE/DuckDB aggregation over DDP data, TMK spreadsheet conversion, Vera/BJS yearly files). Data prep may happen elsewhere; the visitor only ever touches Hostinger.
- **Trust rule for stored code.** HTML, CSS, and JS in the table are code. Only the owner writes rows, through phpMyAdmin or a small password-held admin page. No public input reaches the table. All queries use prepared statements.
- **Responsive rule.** One shared CSS shell, built mobile-first. The 3D canvas resizes to its container. The Plain View is the fallback on small or weak devices. If this architecture is ruled, the lobby also simplifies: plain responsive exhibit cards on the home page, with Three.js kept inside the exhibit pages only. That cuts home-page weight and fits the owner's "simple, not flashy" direction.
- **Known host limit, on record:** the Cloud Startup plan drew a resource-limit warning in April 2026 on other sites. This site is light (one small query plus static files per visit), but the fit test below still stands.
- **Fit test (before ruling is final):** stand up one exhibit page on a test path on Hostinger with one real data file. Pass lines: page loads on a phone and a desktop, the 3D space runs, the embed route shows the footer, one cron refresh writes a new data file and a new update date. If the fit test fails, this section reopens.

## 12. Build challenge: extra-tools-first routing (RULED by the owner, Dec 18, 2026)

Ruling: build this site with OpenCode Go, Mistral Vibe, and Antigravity as the working lanes. Codex is limited to merging. Claude Code is limited to planning. Reason: Claude Code and Codex already carry AugmentrART and the other projects. This site is the safest proving ground the owner has: greenfield, small, reversible, public data only, no user accounts, no payments, no private records.

Why this project can carry the test:

- The stack is small: PHP, MySQL, one exhibits table, JSON data files, one shared Three.js engine.
- Every step is reversible until cutover. The old Power BI site stays live until the last slice passes.
- A failure costs time, not data, money, or users.

Lane map (tool, model, mode named per the standing model-and-mode rule; models from the Dec 5, 2026 routing check, to be re-checked at each starter):

- **Planning: Claude Code, Claude Sonnet, Plan Mode.** Architecture, slice plans, issue text, acceptance criteria. No implementation.
- **Whole-app prototype: Antigravity, Gemini (best available on his AI Pro plan), Orchestrator mode, branch only.** The fit test (build order step 0) and the site shell. This matches the owner's standing rule that Antigravity's unit is a whole web application. This project also gives Antigravity the whole-application trial home that has stood unpicked since Nov 18, 2026.
- **Main implementation: OpenCode Go.** Large builds (PHP shell, exhibits table schema, pipeline scripts, exhibit pages): GLM (strongest general build model on the plan). Hardest single short run (the Three.js engine, the ICE aggregation): Kimi (strongest single-run model). Fast small edits: DeepSeek Flash class. This is a promotion test for OpenCode Go beyond its Slop Cryptid small-edits scope.
- **Tests and data checks: Mistral Vibe, Mistral Medium, local mode, tight permissions.** Test suites, data validation scripts, pipeline first drafts, document first drafts. This gives Mistral the trial home it has lacked since Nov 18, 2026. Tight permissions stand because of the Sep 2026 Vibe shell-permission advisory on record: no broad shell access, no secrets in its workspace.
- **Review: OpenCode Go, Haiku-class model.** One second-opinion pass per slice before merge.
- **Merging and cutover only: Codex, GPT Luna class, Medium.** Merges branches, verifies tips, runs the cutover. Codex writes no feature code on this project unless the exit rule fires.

Guardrails:

- No tool touches Hostinger production credentials. The database password never appears in a prompt. Connection values go in by the owner's hand or the merge lane's protected step, as on other projects.
- Extra tools work on branches. Nothing reaches the live domain before cutover.
- Muse verifies every deliverable against the slice acceptance criteria before it goes to the merge lane. Verification is diff-scoped, per the verification-burden rule.

Exit rule (the challenge is an experiment, not a trap): if one lane fails the same gate twice, that work class moves to Codex, and the failure is recorded in the scorecard. The project does not stall to protect the experiment.

Scorecard: one line per slice in this section's build record: tool, model, mode, result (passed, passed with rework, failed), and rework size. The scorecard is the evidence for promoting or demoting each tool on later projects.

Practice note, Dec 25, 2026 (the ruling above stands): slice diff reviews have run in Claude Code, and Codex has carried builds under per-issue lane rulings when the OpenCode Go pool was spent, last from issue #80 in Slice 7. The routed build lane is still OpenCode Go. The record is in MODEL-ROUTING.md.

## 13. Slice plan (owner direction, Dec 18, 2026; light end of the hybrid model)

Yes to slices, with lighter control than AugmentrART. This project is small and reversible, so slices carry pass lines and a scorecard line, not phase gates. One hard gate only: cutover.

**Management shape.** One GitHub repo for the site (owner creates the repo; that step is his and is pending). The planning set works as issue creation before implementation, as on AugmentrART: the planning lane (Claude Code) writes each slice's plan and creates its GitHub issues before any implementation starts on that slice. One milestone per slice on the repo, created with the first planning set; every issue joins its slice milestone at creation. One slice, one milestone, no exceptions. This brief is the plan of record. No separate ISSUES.md for this project: the brief plus the GitHub issues carry the record, and one source per fact set stays the rule. Each slice closes only when its pass lines pass, its GitHub issues are closed, and its scorecard line (section 12) is written. A slice is not done when its work is done; it is done when its issues are closed.

**Release word, defined.** "Released" in this plan means live and verified on the Hostinger test path, on phone and desktop. Public release happens once, at cutover. This keeps the owner's standing ruling: the new site replaces the old site only when all six exhibits pass. The old Power BI site stays live until that day.

- **Slice 0 — Fit test.** Lane: Antigravity. As written in sections 8 and 11. Pass: one real exhibit page on the test path, one real data file, 3D runs, embed footer shows, one cron refresh lands.
- **Slice 1 — Skeleton site.** Lanes: Antigravity (shell) and OpenCode Go (table and route). Repo created. The exhibits table stands with six seed rows, one per exhibit: slug, title, description, source, credit, and a "data pending" page body. The page shell serves all six routes. Home page shows six cards. Data and Sources page stands with all six entries. Responsive CSS shell and Plain View shell stand. Pass: all six skeleton pages load on phone and desktop; no page errors; the site reads as one site, not six stubs.
- **Slice 2 — Shared engine.** Lane: OpenCode Go, strongest single-run model. Three.js room shell, camera moves, Time Lens hook, Focus Plaque, Count Wall, embed route with credit footer. Proven on Police data as the test file. Pass: the engine drives the skeleton Police page end to end; embed footer shows name, source, update date, and link back.
- **Slice 3 — Pipeline skeleton.** Lanes: OpenCode Go (scripts), Mistral Vibe (validation checks). One script per exhibit, each writing dated JSON in the section 4 shape. Stale rule proven: a forced failed pull keeps the last good file and flags the exhibit stale. Static files land here: TMK (Government Killings) and Vera/BJS (Incarceration). Pass: every script runs once and writes a valid file; the stale test passes; Mistral's checks catch one planted bad file.
- **Slice 4 — Police Murders exhibit.** Lanes: OpenCode Go (build), Mistral Vibe (tests). Weekly file, gallery rooms, owner approval gate before publish. Released to the test path. Pass: one full week room renders; broken photo falls back to the text frame; the approval gate blocks an unapproved room. (Slice 7 superseded the weekly room gate with whole-pull approval.)
**Supersession note, Dec 21, 2026.** The owner ruled a new slice order on Dec 21, 2026 (option A). It supersedes the Dec 20, 2026 order, which had itself superseded the earlier orders. The one order in force is: 5 Dynamic data and filters (complete), 6 Admin core (complete), 7 Police remediation and design system (complete), 8 Admin design and AI Studio, 9 Government Killings, 10 Gaza, 11 Media Mentions, 12 ICE, 13 Incarceration Landscape, 14 Embeds, 15 Cutover. Slices 0 to 4 are unchanged.

**Milestone-number map.** As on GitHub: milestones 1 to 5 hold Slices 0 to 4. Milestone 13 holds Slice 5. Milestone 14 holds Slice 6. Milestone 16 holds Slice 7. Milestone 15 holds Slice 8. Milestones 6 to 12 hold Slices 9 to 15.

- **Slice 5 — Dynamic data and filters.** Lanes: OpenCode Go (query endpoint, engine, filter panel, Plain View, review), Codex (query core and fixes, merge), Mistral Vibe (checks, host validation), Antigravity (test-host deploy, browser pass). Visitor-set periods and filters on the Police exhibit, served from the approved week files by one read-only query endpoint. Test host only. Pass: the query core and endpoint return the ruled shape against the approved store only; counts match a hand count; the fit check lines F1 to F5 pass on the test host; the room, Plain View, and the endpoint agree; the Slice 4 gate and its checks do not regress. Planning set: issues #41 to #51, milestone 13.
- **Slice 6 — Admin core.** Fourteen issues, #55 to #68, milestone 14. Lanes: OpenCode Go (6A probe, 6D to 6J builds, 6L diff review), Antigravity (6B route proof, 6M test-host deploy and slice proof), Mistral Vibe (6K cross-cutting checks, 6N independent validation), Claude Code (6C docs amendment), Codex (merges). Test host only. Scope: one owner login at `/owner-admin/`, admin storage tables, exhibit cards with pipeline status, approve and withhold through the Slice 4 gate, Refresh now, and a revision engine with draft, publish, and revert screens. Pass: the owner signs in, approves the next Police week through the unchanged Slice 4 gate, refreshes an exhibit without hPanel, and publishes and reverts an exhibit body; signed out, every admin path except the login form is the site's plain 404; the Slice 4 gate and the Slice 5 query checks do not regress. Rulings R1 to R8 (owner confirmations of Dec 20, 2026 recorded as ruled) are in ARCHITECTURE.md, section "Admin". Summary: R1 login and session; R2 storage in the existing database; R3 Refresh now on Route R1, a detached PHP CLI worker, proven by #56 (returned_ms 2, child survived, all directories writable, no standing cron added), with fallback R3 named in #62; R4 the admin reuses `police_approve()` unchanged; R5 bulk back-week approval deferred to the Slice 15 planning set; R6 `embed_theme_default` only, default time period deferred; R7 revisions are canonical, the `exhibits` row is a projection; R8 the fourteen issues are the lanes. (Slice 7 superseded R4 and R5 with whole-pull approval.)
- **Slice 7 — Police remediation and design system. Complete.** Issues #70 to #96, milestone 16: planned issues #70 to #88 and fix and finding issues #89 to #96. #88 and milestone 16 close when the merge of this amendment is verified; every other issue is closed. Test host only.
  - Lanes as run: OpenCode Go (7A to 7D, 7F, 7H to 7J: GLM-5.3; 7G: Kimi K3.1 Pro), Codex (7K, 7P, fixes #89 to #96, merges), Claude Code (7M review, 7S docs), Mistral Vibe (7L checks, 7R validation), Antigravity (7E fit proof, 7N deploys, 7O audit, 7Q walk).
  - Built: the full-source store and whole-pull approval; `jdv-query/2`; the `Withheld/Unknown` labels and their sort place; the filter-and-sort-first surface with the count before Show records; the Traversal and Access Contract on Police; the design system at `public/assets/design/`; the withhold contracts (ARCHITECTURE.md).
  - Admin split: Slice 7 touched only the Police pending and approve pages. The full admin design pass is Slice 8. Its recorded owner inputs (#83): publish without saving a draft first, without dropping unsaved text; a more readable Pending screen; a confirmation step on Withhold.
  - Accessibility: the audit failed 17 criteria. The host re-check passed 16 of those 17. The one left (non-text contrast) was closed by #94, and the message that never dismissed, found on the re-check, was closed by #95. Criteria 1.1.1, 1.3.2, and 4.1.3 need a screen reader and stand **from the record only**.
  - Owner walk (#86): all eight groups passed, the real phone included. One display finding was fixed by #93.
  - Validation (#87, `tests/slice-7-validation-record.md`): one real defect, a photo withhold removing a file shared with another record; fixed under #96 and deployed to the test host.
  - Planning set: issues #70 to #88.
- **Slice 8 — Admin design and AI Studio.** The former Slice 7 scope (AI studio and control parity), whole, plus the full admin design pass. Named scope only; no plan yet. Its planning set is written before any Slice 8 implementation starts.
- **Slice 9 — Government Killings exhibit.** Lanes: OpenCode Go, Mistral Vibe. TMK v1.2 file, Timeline Hall, plaque fields as ruled in 3.5. Released to the test path. Pass: episode count in the hall matches the TMK events file count; the source-change note stands on the page.
- **Slice 10 — Gaza exhibit.** Lanes: OpenCode Go, Mistral Vibe. Daily counts file, separate name wall, infrastructure panel. Released to the test path. Pass: the two-layer rule holds under test (no name card on a death day); one daily cron refresh lands.
- **Slice 11 — Media Mentions exhibit.** Lanes: OpenCode Go, Mistral Vibe. Query config with the owner's terms, Google News and Reddit pull, trailing 30-day window, provenance log. Released to the test path. Pass: every story in the file carries query, platform, date, outlet or subreddit, and URL; an empty pull shows the last good week, never an empty room.
- **Slice 12 — ICE exhibit.** Lanes: OpenCode Go, strongest single-run model (aggregation), Mistral Vibe (checks). DDP canonical pull, mirror query, aggregation to day and week groups, Vera detention freshness file. Released to the test path. Pass: exhibit totals match the DDP release totals for the same window; the release date stands on the page.
- **Slice 13 — Incarceration Landscape exhibit.** Lanes: OpenCode Go, Mistral Vibe. Vera county terrain, year slider, BJS flow mode. Released to the test path. Pass: county count matches the Vera file for the chosen year; the three honesty notes stand on the page; the terrain stays usable on a phone, with Plain View as fallback.
- **Slice 14 — Embed system.** Lane: OpenCode Go. Embed page with live previews and the code builder, widget options (exhibit, window, theme, height). Pass: one widget embedded on a test external page loads, shows the footer, and reflects a data update with no change to the external page.
- **Slice 15 — Cutover.** Lane: Codex (merge and deploy lane, per section 12). All six exhibits pass their slice lines. The new site takes the domain. The old Power BI pages come down. A dated archive copy of the old site record stays in the repo. Pass: every exhibit answers the section 10 test on the live domain.

**Exhibit Traversal and Access Contract (owner, Dec 20, 2026; standing rule).** The Exhibit Traversal and Access Contract applies to every future exhibit slice (Slice 9 onward), in its planning and in its pass lines: named filter fields from the exhibit's real data; visitor-chosen sort from a named sort list; traversal in batches of 20 or a named page size with a reason; Plain View parity for the same sort and filter set; WCAG 2.2 AA criteria named and checked for that exhibit. Police carries it as built in Slice 7.

Framing: the project is data science and analytics work and art and public awareness work in equal weight; the goal is to humanize the data. In Slice 6 the contract adds no scope. It stands as a pointer and a guard only: no admin default set in Slice 6 may hide a filter, a sort, or Plain View on a live exhibit.

**Order logic.** Skeleton before exhibits, so the whole shape stands early (owner ruling, Dec 18, 2026). Exhibits then go in risk order: the weekly-gated flagship first (Slice 4). Since Dec 20, 2026 the query layer and the admin core (Slices 5 and 6) come before the remaining exhibits. Since Dec 21, 2026 the Police remediation and the admin design pass (Slices 7 and 8) come before them too. The exhibits follow in the order above.
