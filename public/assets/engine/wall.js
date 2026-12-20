export function createCountWall(container) {
  const section = document.createElement('section');
  section.className = 'jdv-count-wall';
  section.setAttribute('aria-label', 'Count Wall');
  section.setAttribute('aria-live', 'polite');

  const windowLine = document.createElement('strong');
  const allTimeLine = document.createElement('span');
  const noDateLine = document.createElement('span');
  noDateLine.className = 'jdv-no-date';
  noDateLine.hidden = true;
  section.append(windowLine, allTimeLine, noDateLine);
  container.appendChild(section);

  return {
    updateSource(data, state) {
      const totals = data.totals || {};
      windowLine.hidden = !Number.isInteger(data.period_count ?? totals.period_count);
      const period = data.period_count ?? totals.period_count;
      windowLine.textContent = windowLine.hidden ? '' : `This period: ${period}`;
      const filtered = Boolean(data.filtered ?? ((data.query || state) && Object.entries(data.query || state).some(([key, value]) =>
        ['race', 'gender', 'state', 'age_min', 'age_max'].includes(key)
        && (Array.isArray(value) ? value.length > 0 : value !== null && value !== undefined && value !== ''))));
      const lines = [];
      if (!filtered) {
        if (Number.isInteger(totals.approved_records)) lines.push(`All approved: ${totals.approved_records}`);
        if (Number.isInteger(totals.all_time)) {
          const details = [totals.all_time_basis, totals.all_time_through].filter(Boolean).join(', ');
          lines.push(`Source all time: ${totals.all_time}${details ? ` (${details})` : ''}`);
        }
      } else if (Number.isInteger(data.matchCount ?? data.match_count)) {
        let line = `Matches: ${data.matchCount ?? data.match_count}`;
        const b = data.batch;
        if (b && [b.number, b.total, b.first, b.last].every(Number.isInteger)) {
          line += ` · batch ${b.number} of ${b.total} (records ${b.first} to ${b.last})`;
        }
        lines.push(line);
      }
      allTimeLine.textContent = lines.join(' · ');
      allTimeLine.hidden = !lines.length;
      noDateLine.hidden = true;
    },
    update({ windowTotal, allTimeTotal, noDateCount }) {
      windowLine.textContent = `This window: ${windowTotal}`;
      allTimeLine.textContent = Number.isInteger(allTimeTotal)
        ? `All time: ${allTimeTotal}`
        : 'All time: not stated in this data file.';
      noDateLine.hidden = noDateCount === 0;
      noDateLine.textContent = noDateCount === 0
        ? ''
        : `${noDateCount} records in the file have no valid date and are not placed`;
    },
  };
}
