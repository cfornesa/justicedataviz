#!/usr/bin/env python3
"""Build a TMK candidate off-host. Requires openpyxl and LibreOffice for .xls."""
import argparse
from datetime import date, datetime, timezone
import json
from pathlib import Path
import subprocess
import tempfile

from openpyxl import load_workbook

CREDIT = ('Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), '
          '"Introducing the Targeted Mass Killing Dataset for the Study and Forecasting of Mass Atrocities," '
          'Journal of Conflict Resolution 64(7-8).')
EVENT_COLUMNS = {
    'episode_id': 'tmk_id', 'perpetrator': 'actor.name', 'country': 'country',
    'start_date': 'tmk.st', 'end_date': 'tmk.end', 'deaths': 'total.deaths',
    'severity_ordinal': 'tmk.ordinal', 'civil_war': 'part.civ.war',
    'international_war': 'part.int.war', 'ending_description': 'tmk.end.type',
}
GROUP_COLUMNS = [f'group{i}.name' for i in range(1, 6)]
INTENT_COLUMNS = ['intent.4.a.actor.org.pln', 'intent.4.b.actor.stat.int']
TRIGGER_COLUMNS = ['trig.strat.env.nm', 'trig.to.host.pop.nm', 'trig.crac.prot.nm',
                   'trig.sym.sig.vio.nm', 'trig.other.nm']
ANNUAL_COLUMNS = {'year': 'year', 'country': 'primary.location'}


def value(cell):
    if cell is None or cell == 'NA':
        return None
    if isinstance(cell, datetime):
        return cell.date().isoformat()
    if isinstance(cell, date):
        return cell.isoformat()
    return cell


def read_rows(path, soffice):
    with tempfile.TemporaryDirectory(prefix='tmk-') as tmp:
        path = Path(path).resolve()
        if path.suffix.lower() == '.xls':
            profile = (Path(tmp) / 'profile').as_uri()
            subprocess.run([soffice, '-env:UserInstallation=' + profile, '--headless',
                            '--convert-to', 'xlsx', '--outdir', tmp, str(path)],
                           check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            path = Path(tmp) / (path.stem + '.xlsx')
        book = load_workbook(path, read_only=True, data_only=True)
        try:
            rows = book.active.iter_rows(values_only=True)
            headers = next(rows)
            if len([h for h in headers if h]) != len(set(h for h in headers if h)):
                raise ValueError('Duplicate column names')
            return [{h: value(v) for h, v in zip(headers, row) if h is not None}
                    for row in rows if any(v is not None for v in row)]
        finally:
            book.close()


def mapped(row, columns):
    return {field: row.get(column) for field, column in columns.items()}


def event_record(row):
    record = mapped(row, EVENT_COLUMNS)
    record['target_group'] = [row[c] for c in GROUP_COLUMNS if row.get(c) is not None] or None
    record['intent'] = {c: row.get(c) for c in INTENT_COLUMNS} if any(c in row for c in INTENT_COLUMNS) else None
    record['trigger_description'] = {c: row[c] for c in TRIGGER_COLUMNS if row.get(c) is not None} or None
    return record


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--events', required=True)
    parser.add_argument('--annual', required=True)
    parser.add_argument('--output', required=True)
    parser.add_argument('--soffice', default='soffice')
    args = parser.parse_args()
    events = read_rows(args.events, args.soffice)
    annual = read_rows(args.annual, args.soffice)
    if not events or not annual:
        raise ValueError('Empty source')
    now = datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    candidate = {
        'schema': 'jdv-data/1', 'exhibit': 'government-killings', 'layer': 'tmk_episodes',
        'updated': now[:10], 'updated_at': now,
        'source': {'name': 'Targeted Mass Killing (TMK) dataset, Harvard Dataverse',
                   'url': 'https://doi.org/10.7910/DVN/79DSXR', 'release': '1.2'},
        'credit': CREDIT, 'coverage': {'start': '1946', 'end': '2022'},
        'totals': {'episodes': len(events), 'annual_rows': len(annual)},
        'records': [event_record(row) for row in events],
        'annual': [mapped(row, ANNUAL_COLUMNS) for row in annual],
    }
    Path(args.output).write_text(json.dumps(candidate, ensure_ascii=False, allow_nan=False,
                                           separators=(',', ':')) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
