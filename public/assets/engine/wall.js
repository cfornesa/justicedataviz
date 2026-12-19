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
