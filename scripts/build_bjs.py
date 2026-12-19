#!/usr/bin/env python3
"""Build a national prison population candidate from BJS correctional tables ZIP."""
import argparse
import csv
from datetime import datetime, timezone
import io
import json
from pathlib import Path
import zipfile


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', required=True, help='BJS cpus23st.zip')
    parser.add_argument('--output', required=True)
    args = parser.parse_args()
    with zipfile.ZipFile(args.source) as archive:
        with archive.open('cpus23stt01.csv') as stream:
            rows = list(csv.reader(io.TextIOWrapper(stream, encoding='cp1252')))
    header = next(row for row in rows if row[0] == 'Year')
    column = header.index('Prison/f')
    row = next(row for row in rows if row[0].rstrip('*') == '2023')
    population = int(row[column].replace(',', ''))
    now = datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    data = {
        'schema': 'jdv-data/1', 'exhibit': 'incarceration-landscape', 'layer': 'bjs_prisoners',
        'year': 2023, 'updated': now[:10], 'updated_at': now,
        'source': {'name': 'Bureau of Justice Statistics, Correctional Populations 2023, Table 1',
                   'url': 'https://bjs.ojp.gov/document/cpus23st.zip', 'release': '2025-09-30',
                   'note': 'Persons held in state or federal prisons at yearend. Counts are rounded to the nearest 100.'},
        'credit': 'Bureau of Justice Statistics, Correctional Populations in the United States, 2023',
        'coverage': {'start': '2023', 'end': '2023'},
        'totals': {'population': population},
        'records': [{'year': 2023, 'population': population}],
    }
    Path(args.output).write_text(json.dumps(data, ensure_ascii=False, allow_nan=False,
                                           separators=(',', ':')) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
