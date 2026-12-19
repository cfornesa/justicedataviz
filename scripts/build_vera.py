#!/usr/bin/env python3
"""Build Vera candidates off-host from a checkout of incarceration-trends."""
import argparse
import csv
from datetime import datetime, timezone
from decimal import Decimal
import json
from pathlib import Path
import subprocess

COLUMNS = {
    'jail': ('total_jail_pop', 'total_jail_pop_rate'),
    'prison': ('total_prison_pop', 'total_prison_pop_rate'),
}
NOTE = ('County prison data ends earlier than jail data. Small-county figures in non-census '
        'years are source estimates. Vera licence terms govern reuse.')


def number(text):
    value = Decimal(text)
    if not value.is_finite() or value < 0:
        raise ValueError('Invalid source number')
    return int(value) if value == value.to_integral_value() else float(value)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', required=True, help='Vera county CSV in a Git checkout')
    parser.add_argument('--output-dir', required=True, help='Directory for candidates')
    args = parser.parse_args()
    source = Path(args.source).resolve()
    release = subprocess.check_output(
        ['git', '-C', str(source.parent), 'rev-parse', 'HEAD'], text=True).strip()
    rows = {}
    seen = set()
    with source.open(newline='', encoding='utf-8-sig') as f:
        reader = csv.DictReader(f)
        required = {'year', 'county_fips', 'county_name', 'state_abbr'}
        required.update(c for pair in COLUMNS.values() for c in pair)
        if not required.issubset(reader.fieldnames or []):
            raise ValueError('Missing source columns')
        for row in reader:
            year = int(row['year'])
            key = (year, row['county_fips'])
            if key in seen:
                raise ValueError(f'Duplicate county/year: {key}')
            seen.add(key)
            rows.setdefault(year, []).append(row)
    now = datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    output = Path(args.output_dir)
    output.mkdir(parents=True, exist_ok=True)
    for layer, (pop_col, rate_col) in COLUMNS.items():
        def present(row):
            return bool(row[pop_col].strip() and row[rate_col].strip())

        eligible = [year for year, group in rows.items() if sum(map(present, group)) >= 1000]
        if not eligible or 2010 not in rows:
            raise ValueError(f'Insufficient {layer} coverage')
        for year in sorted({max(eligible), 2010}):
            group = rows[year]
            records = []
            total = Decimal(0)
            for row in group:
                if not present(row):
                    continue
                total += Decimal(row[pop_col])
                records.append({
                    'county_fips': row['county_fips'], 'county_name': row['county_name'],
                    'state_abbr': row['state_abbr'], 'pop': number(row[pop_col]),
                    'rate': number(row[rate_col]),
                })
            candidate = {
                'schema': 'jdv-data/1', 'exhibit': 'incarceration-landscape',
                'layer': 'vera_' + layer, 'year': year, 'updated': now[:10], 'updated_at': now,
                'source': {'name': 'Vera Institute of Justice, Incarceration Trends',
                           'url': 'https://github.com/vera-institute/incarceration-trends',
                           'release': release, 'note': NOTE},
                'credit': 'Vera Institute of Justice, Incarceration Trends',
                'coverage': {'start': str(year), 'end': str(year)},
                'totals': {'counties': len(records), 'counties_without_value': len(group) - len(records),
                           'sum_pop': number(str(total))},
                'records': records,
            }
            path = output / f'vera-{layer}-{year}.json'
            path.write_text(json.dumps(candidate, ensure_ascii=False, allow_nan=False,
                                       separators=(',', ':')) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
