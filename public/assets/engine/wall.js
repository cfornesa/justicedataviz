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
      const period = data.period_count;
      windowLine.hidden = !Number.isInteger(period);
      windowLine.textContent = windowLine.hidden ? '' : `This period: ${period}`;
      const query = data.query || state || {};
      const filtered = ['race', 'gender', 'state'].some((key) => Array.isArray(query[key]) && query[key].length > 0)
        || (query.age_min !== null && query.age_min !== undefined && query.age_min !== '')
        || (query.age_max !== null && query.age_max !== undefined && query.age_max !== '');
      const lines = [];
      if (!filtered) {
        if (Number.isInteger(totals.approved_records)) lines.push(`All approved: ${totals.approved_records}`);
        if (Number.isInteger(totals.all_time)) {
          const details = [totals.all_time_basis, totals.all_time_through].filter(Boolean).join(', ');
          lines.push(`Source all time: ${totals.all_time}${details ? ` (${details})` : ''}`);
        }
      } else if (Number.isInteger(data.match_count) && Number.isInteger(totals.approved_records)) {
        lines.push(`${data.match_count} matches of ${totals.approved_records} approved records`);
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
