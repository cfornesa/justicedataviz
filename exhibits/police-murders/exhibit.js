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
  photoUrl: (record) => typeof record.image_cached === 'string' && /^\/data\/img\/police\/[a-f0-9]+\.(?:jpe?g|png|webp)$/i.test(record.image_cached) ? new URL(record.image_cached, window.location.origin).href : '',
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

function approvedEntries(payload) {
  const records = Array.isArray(payload) ? payload : payload?.records;
  if (!Array.isArray(records)) return [];
  return records.filter((entry) => entry && validDate(entry.week_start) && validDate(entry.week_end)
    && entry.file === `police-week-${entry.week_start}.json`)
    .sort((a, b) => b.week_start.localeCompare(a.week_start));
}

async function verifyRoom(path, entry) {
  if (typeof entry.sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(entry.sha256)) return false;
  try {
    const response = await fetch(path, { cache: 'no-cache' });
    if (!response.ok) return false;
    const bytes = await response.arrayBuffer();
    if (!globalThis.crypto?.subtle) return true;
    const digest = await globalThis.crypto.subtle.digest('SHA-256', bytes);
    const hex = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
    return hex === entry.sha256;
  } catch {
    return false;
  }
}

function renderRoomList(entries) {
  const list = document.getElementById('pm-room-list');
  if (!list) return;
  list.replaceChildren();
  for (const entry of entries) {
    const month = entry.week_start.slice(0, 7);
    let group = list.lastElementChild;
    if (!group || group.dataset.month !== month) {
      group = document.createElement('section');
      group.dataset.month = month;
      const heading = document.createElement('h3');
      heading.textContent = month;
      group.appendChild(heading);
      list.appendChild(group);
    }
    const link = document.createElement('a');
    link.href = `?room=${encodeURIComponent(entry.week_start)}`;
    link.textContent = `${entry.week_start} to ${entry.week_end} · ${entry.count} records`;
    group.appendChild(link);
  }
}

const root = document.getElementById('exhibit-root');
if (root) {
  const dressing = root.querySelector('.pm-room-dressing');
  const state = document.getElementById('pm-room-state');
  let entries = [];
  try {
    const response = await fetch('/data/police-rooms.json', { cache: 'no-cache' });
    if (response.ok) entries = approvedEntries(await response.json());
  } catch {
    // An unavailable index has no approved rooms to display.
  }
  renderRoomList(entries);
  const params = new URLSearchParams(window.location.search);
  const requested = params.get('room');
  const selected = requested === null ? entries[0]
    : validDate(requested) ? entries.find((entry) => entry.week_start === requested) : null;
  if (!entries.length || !selected) {
    if (state) state.textContent = !entries.length ? 'No approved room yet' : 'This room is not approved or does not exist';
  } else {
    const dataPath = requested === null ? '/data/police-latest-week.json' : '/data/' + selected.file;
    if (!await verifyRoom(dataPath, selected)) {
      if (state) state.textContent = 'This room is not approved or does not exist';
    } else {
      root.dataset.dataPath = dataPath;
      if (dressing) dressing.textContent = `${selected.week_start} to ${selected.week_end} · Approved ${text(selected.approved_at)}`;
      const plain = root.querySelector('[data-jdv-plain-link]');
      if (plain && requested !== null) plain.href = `/police-murders?view=plain&room=${encodeURIComponent(selected.week_start)}`;
      try {
        const { mountExhibit } = await import('/assets/engine/engine.js?v=1.1.0');
        await mountExhibit(root, {
          exhibit: { slug: root.dataset.slug, dataPath, embed: root.dataset.embed === '1' },
          controls: {
            screenshot: {
              slug: 'police-murders',
              title: 'Police Murders — The Memorial Gallery',
              sourceCredit: 'Data: Mapping Police Violence',
              siteUrl: 'https://justicedataviz.com',
            },
            fullscreen: true,
            downloads: [{ label: 'Window data (JSON)', url: dataPath, filename: selected.file }],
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
  }
}
