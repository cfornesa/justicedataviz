function text(value) {
  if (value === null || value === undefined) return '';
  return String(value).trim();
}

function safeHttpUrl(value) {
  if (typeof value !== 'string' || value.trim() === '') return '';
  try {
    const url = new URL(value.trim());
    return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
  } catch {
    return '';
  }
}

function validDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [year, month, day] = value.split('-').map(Number);
  if (month < 1 || month > 12 || day < 1) return false;
  const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
  const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
  return day <= days[month - 1];
}

const builder = {
  name: (record) => text(record.name) || 'Name withheld',
  photoUrl: (record) => record.image_cached ? new URL(record.image_cached, window.location.origin).href : safeHttpUrl(record.image_url),
  storyUrl: (record) => safeHttpUrl(record.article_url),
  plaqueFields(record) {
    const location = [text(record.city), text(record.state)].filter(Boolean).join(', ');
    return [
      ['Age', text(record.age)],
      ['Date of incident', text(record.date)],
      ['Location', location],
      ['Race as recorded', text(record.race)],
      ['Gender as recorded', text(record.gender)],
      ['Officers involved', text(record.officers)],
    ].filter((row) => row[1] !== '');
  },
  plaqueNote: 'Source holds no date of birth; age is shown where recorded.',
};

function resolveWindows(records) {
  const dates = records.map((record) => record.date).filter(validDate).sort();
  if (dates.length === 0) return [];
  const start = dates[0];
  const end = dates[dates.length - 1];
  return [{ id: `${start}_${end}`, label: `Records dated ${start} to ${end}`, start, end }];
}

async function showEngineImportFallback(root) {
  root.querySelector('.jdv-engine')?.remove();
  const section = document.createElement('section');
  section.className = 'pm-import-fallback';
  const reason = document.createElement('p');
  reason.textContent = 'The exhibit engine could not be loaded. Showing the record list from the data file.';
  const plain = document.createElement('a');
  plain.textContent = 'Plain view';
  plain.href = root.dataset.embed === '1'
    ? `/${encodeURIComponent(root.dataset.slug)}?view=plain`
    : '?view=plain';
  if (root.dataset.embed === '1') {
    plain.target = '_blank';
    plain.rel = 'noopener noreferrer';
  }
  const list = document.createElement('ul');
  section.append(reason, plain, list);
  root.appendChild(section);

  try {
    const response = await fetch(root.dataset.dataPath, { cache: 'no-cache' });
    if (!response.ok) throw new Error('data unavailable');
    const payload = await response.json();
    const records = Array.isArray(payload) ? payload : payload.records;
    if (!Array.isArray(records)) throw new Error('invalid records');
    for (const record of records) {
      const item = document.createElement('li');
      const name = document.createElement('strong');
      name.textContent = builder.name(record);
      const meta = document.createElement('span');
      meta.textContent = [text(record.date), [text(record.city), text(record.state)].filter(Boolean).join(', ')]
        .filter(Boolean)
        .join(' · ');
      item.append(name, meta);
      list.appendChild(item);
    }
  } catch {
    reason.textContent = 'The exhibit engine and data file could not be loaded. No records are available in this view.';
  }
}

const root = document.getElementById('exhibit-root');
if (root) {
  try {
    const { mountExhibit } = await import('/assets/engine/engine.js?v=1.1.0');
    await mountExhibit(root, {
      exhibit: {
        slug: root.dataset.slug,
        dataPath: root.dataset.dataPath,
        embed: root.dataset.embed === '1',
      },
      controls: {
        screenshot: {
          slug: 'police-murders',
          title: 'Police Murders — The Memorial Gallery',
          sourceCredit: 'Data: Mapping Police Violence',
          siteUrl: 'https://justicedataviz.com',
        },
        fullscreen: true,
        downloads: [
          {
            label: 'Window data (JSON)',
            url: root.dataset.dataPath,
            filename: 'police-latest-week.json',
          },
        ],
      },
      resolveWindows,
      fields: {
        date: 'date',
        id: (record, index) => `${text(record.date)}:${index}`,
      },
      objectType: 'framedCard',
      builder,
    });
  } catch {
    await showEngineImportFallback(root);
  }
}
