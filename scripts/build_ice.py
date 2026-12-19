#!/usr/bin/env python3
"""Build off-host ICE candidates. Requires DuckDB; never writes published files."""
import argparse
import csv
from datetime import datetime, date, timedelta, timezone
import json
from pathlib import Path

HF = 'https://huggingface.co/datasets/Nason/ice-database/resolve/main/ice.duckdb'
DDP = 'https://deportationdata.org/data/processed/ice.html'
VERA = 'https://github.com/vera-institute/ice-fytd-stats/blob/main/processed_data/current_detained.csv'
COLUMNS = ('fiscal_year', 'total', 'arresting_agency_ice', 'arresting_agency_cbp',
           'crim_conviction', 'crim_pending_charge', 'crim_other',
           'processing_disposition_expedited', 'processing_disposition_nta',
           'processing_disposition_reinstatement', 'processing_disposition_other',
           'facility_type_frc', 'facility_type_adult')


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source', help='Canonical processed arrests parquet or CSV; omit for HF')
    p.add_argument('--start', required=True)
    p.add_argument('--end', required=True, help='Inclusive')
    p.add_argument('--ddp-release', required=True)
    p.add_argument('--ddp-total', type=int)
    p.add_argument('--ddp-total-source', required=True)
    p.add_argument('--vera', required=True, help='Downloaded current_detained.csv')
    p.add_argument('--vera-commit', required=True)
    p.add_argument('--output-dir', required=True)
    a = p.parse_args()
    start, end = date.fromisoformat(a.start), date.fromisoformat(a.end)
    if end < start:
        raise ValueError('Invalid window')
    out = Path(a.output_dir)
    out.mkdir(parents=True, exist_ok=True)
    now = datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')

    def envelope(layer, source, credit, coverage, totals, records):
        if not records:
            raise ValueError('Empty source')
        return dict(schema='jdv-data/1', exhibit='ice', layer=layer, updated=now[:10],
                    updated_at=now, source=source, credit=credit, coverage=coverage,
                    totals=totals, records=records)

    def write(name, data):
        (out / name).write_text(json.dumps(data, separators=(',', ':'), allow_nan=False) + '\n',
                                encoding='utf-8')

    with open(a.vera, newline='', encoding='utf-8-sig') as f:
        reader = csv.DictReader(f)
        if not {'table_date', 'file_date', *COLUMNS}.issubset(reader.fieldnames or []):
            raise ValueError('Missing Vera columns')
        records = []
        for row in reader:
            day = date.fromisoformat(row['table_date']).isoformat()
            records.append(dict(date=day, **{k: int(row[k]) if row[k].strip() else None for k in COLUMNS}))
    records.sort(key=lambda r: r['date'])
    write('ice-detention-freshness.json', envelope(
        'ice_detention_freshness', dict(name='Vera Institute of Justice', url=VERA,
        release=a.vera_commit, ddp_release=a.ddp_release), 'Vera Institute of Justice, ICE FYTD Stats',
        dict(start=records[0]['date'], end=records[-1]['date']), dict(rows=len(records)), records))

    import duckdb
    con = duckdb.connect()
    try:
        if a.source:
            table = 'read_parquet(?)' if a.source.endswith('.parquet') else 'read_csv_auto(?)'
            con.execute('CREATE TEMP TABLE selected AS SELECT CAST(apprehension_date AS DATE) AS d FROM ' +
                        table, [a.source])
        else:
            con.execute("ATTACH '" + HF + "' AS ice (READ_ONLY)")
            con.execute('CREATE TEMP TABLE selected AS SELECT CAST(apprehension_date AS DATE) AS d FROM ice.arrests')
        missing = con.execute('SELECT count(*) FROM selected WHERE d IS NULL').fetchone()[0]
        days = con.execute('SELECT d,count(*) FROM selected WHERE d BETWEEN ? AND ? GROUP BY d ORDER BY d',
                           [start, end]).fetchall()
    finally:
        con.close()
    weeks = {}
    rows = []
    for day, n in days:
        rows.append(dict(group='day', start=day.isoformat(), end=day.isoformat(), count=n))
        monday = day - timedelta(days=day.weekday())
        weeks[monday] = weeks.get(monday, 0) + n
    cases = sum(n for _, n in days)
    print(f'DuckDB {duckdb.__version__}; missing event dates {missing}; cases {cases}; '
          f'DDP {a.ddp_total}; difference {None if a.ddp_total is None else cases-a.ddp_total}')
    assert sum(weeks.values()) == cases
    print(f'Day groups {len(days)} sum {cases}; week groups {len(weeks)} sum {sum(weeks.values())}')
    if a.ddp_total is None or cases != a.ddp_total:
        raise ValueError('DDP total not verified; cases candidate withheld')
    for monday, n in sorted(weeks.items()):
        rows.append(dict(group='week', start=max(start, monday).isoformat(),
                         end=min(end, monday + timedelta(days=6)).isoformat(), count=n))
    write(f'ice-cases-arrests-{start:%Y-%m}.json', envelope(
        'ice_cases', dict(name='Deportation Data Project', url=HF if not a.source else DDP,
        release=a.ddp_release, route='ddp_download' if a.source else 'hf_duckdb',
        vera_commit=a.vera_commit), 'Government data provided by ICE, processed by the Deportation Data Project',
        dict(start=str(start), end=str(end)),
        dict(cases=cases, groups_day=len(days), groups_week=len(weeks),
             ddp_release_total=a.ddp_total, ddp_total_source=a.ddp_total_source), rows))


if __name__ == '__main__':
    main()
