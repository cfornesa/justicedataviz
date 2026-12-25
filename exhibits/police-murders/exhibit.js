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

// The default profile image is chosen only by the source gender value, compared
// case-insensitively on the whole value. Male in any case chooses the male variant,
// Female in any case the female variant, and anything else — including Non-Binary
// in any case, Unknown, any other value, or empty — the unidentified variant. It is
// never guessed from the person's name.
function profileVariant(record) {
  const value = text(record.gender).toLowerCase();
  if (value === 'male') return 'male';
  if (value === 'female') return 'female';
  return 'unidentified';
}

const builder = {
  name: (record) => text(record.name_label) || text(record.name),
  photoUrl: (record) => typeof record.image_cached === 'string' && /^\/data\/img\/police\/[a-f0-9]+\.(?:jpe?g|png|webp)$/i.test(record.image_cached) ? new URL(record.image_cached, window.location.origin).href : '',
  storyUrl: (record) => safeHttpUrl(record.article_url),
  defaultProfile: profileVariant,
  plaqueFields(record) {
    const location = [text(record.city), text(record.state)].filter(Boolean).join(', ');
    return [
      ['Age', text(record.age)],
      ['Date of incident', text(record.date)],
      ['Location', location],
      ['Race', text(record.race_label) || text(record.race)],
      ['Gender as recorded', text(record.gender)],
      ['Officers involved', text(record.officers)],
    ].filter((row) => row[1] !== '');
  },
  plaqueNote: 'Source holds no date of birth; age is shown where recorded.',
};

// The batch CSV mirrors the publish step's all-records CSV: the same columns,
// the same display labels the page shows, and the same formula guard — a cell
// beginning =, +, -, or @ is prefixed so no downloader's sheet executes it.
const CSV_HEADINGS = ['Name', 'Age', 'Date of incident', 'City', 'State', 'Race', 'Gender as recorded', 'Officers involved', 'Story link'];

function csvCell(value) {
  let cell = value === null || value === undefined ? '' : String(value);
  if (cell.startsWith('=') || cell.startsWith('+') || cell.startsWith('-') || cell.startsWith('@')) cell = "'" + cell;
  return '"' + cell.replaceAll('"', '""') + '"';
}

function batchCsv(records, state) {
  const lines = [CSV_HEADINGS.map(csvCell).join(',')];
  for (const record of records) {
    lines.push([
      text(record.name_label) || text(record.name),
      text(record.age),
      text(record.date),
      text(record.city),
      text(record.state),
      text(record.race_label) || text(record.race),
      text(record.gender),
      text(record.officers),
      text(record.article_url),
    ].map(csvCell).join(','));
  }
  const csvText = lines.join('\r\n') + '\r\n';
  const period = state?.from && state?.to ? state.from + '-to-' + state.to : 'window';
  return {
    text: csvText,
    bytes: new Blob([csvText]).size,
    filename: 'police-murders-' + period + '-batch-' + (state?.batch || 1) + '.csv',
  };
}

const root = document.getElementById('exhibit-root');
if (root) {
  const byName = (name) => root.querySelector('[data-pm-' + name + ']');
  const els = {
    section: root.querySelector('.pm-header'),
    toggle: byName('toggle'),
    match: byName('match'),
    range: byName('range'),
    body: byName('body'),
    batchnav: byName('batchnav'),
    prev: byName('prev'),
    next: byName('next'),
    batch: byName('batch'),
    show: byName('show'),
    slider: byName('slider'),
    from: byName('from'),
    to: byName('to'),
    stateToggle: byName('state-toggle'),
    stateList: byName('state-list'),
    race: byName('race'),
    gender: byName('gender'),
    raceScope: byName('race-scope'),
    genderScope: byName('gender-scope'),
    stateScope: byName('state-scope'),
    ageMin: byName('age-min'),
    ageMax: byName('age-max'),
    sort: byName('sort'),
    reset: byName('reset'),
    notice: byName('notice'),
  };
  const endpoint = '/api/query.php';
  const embed = root.dataset.embed === '1';
  const FIELDS = ['race', 'gender', 'state'];
  const SORT_LABELS = {
    date_desc: 'Newest', date_asc: 'Oldest', name_asc: 'Name A to Z',
    name_desc: 'Name Z to A', age_asc: 'Youngest', age_desc: 'Oldest age',
  };
  let meta;
  let api;
  let shown = false;
  let lastBatch = null;
  let pendingQuery = null;
  let previewTimer;
  let previewRequest;
  let sliderStart;
  let sliderEnd;
  let sliderFill;
  let dayCount = 0;
  let baseMs = 0;

  const isoDay = 86400000;
  function validDate(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(value + 'T00:00:00Z');
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
  }
  function weekEnd(start) {
    const date = new Date(start + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + 6);
    return date.toISOString().slice(0, 10);
  }
  function offsetDate(offset) {
    return new Date(baseMs + offset * isoDay).toISOString().slice(0, 10);
  }
  function dayOffset(date) {
    return Math.max(0, Math.min(dayCount, Math.round((new Date(date + 'T00:00:00Z').getTime() - baseMs) / isoDay)));
  }
  function normAge(value) {
    if (value === '' || value === null || value === undefined) return '';
    const number = parseInt(value, 10);
    if (!Number.isFinite(number)) return '';
    return String(Math.max(0, Math.min(120, number)));
  }
  function normalize(state) {
    const bounds = meta?.coverage || {};
    let from = validDate(state.from) ? state.from : '';
    let to = validDate(state.to) ? state.to : '';
    if (bounds.start && bounds.end) {
      if (!from || from < bounds.start) from = bounds.start;
      if (!to || to > bounds.end) to = bounds.end;
      if (from > to) {
        const swap = from;
        from = to;
        to = swap;
      }
    }
    let ageMin = normAge(state.age_min);
    let ageMax = normAge(state.age_max);
    if (ageMin !== '' && ageMax !== '' && Number(ageMin) > Number(ageMax)) {
      const swap = ageMin;
      ageMin = ageMax;
      ageMax = swap;
    }
    const out = {
      from,
      to,
      sort: SORT_LABELS[state.sort] ? state.sort : 'date_desc',
      batch: Math.max(1, parseInt(state.batch, 10) || 1),
      age_min: ageMin,
      age_max: ageMax,
    };
    const limits = { race: 10, gender: 10, state: 60 };
    for (const key of FIELDS) {
      const values = Array.isArray(state[key]) ? state[key] : [];
      out[key] = values.filter((value) => typeof value === 'string' && value !== '').slice(0, limits[key]);
    }
    return out;
  }
  function defaultState() {
    const bounds = meta?.coverage || {};
    return normalize({
      from: bounds.start || '',
      to: bounds.end || '',
      sort: 'date_desc',
      batch: 1,
      race: [], gender: [], state: [], age_min: '', age_max: '',
    });
  }
  function readState() {
    const params = new URLSearchParams(window.location.search);
    const room = params.get('room');
    if (room !== null && meta.approved_weeks.includes(room)) {
      return normalize({ from: room, to: weekEnd(room), sort: 'date_desc', batch: 1, race: [], gender: [], state: [], age_min: '', age_max: '' });
    }
    const state = {
      from: params.get('from') || '',
      to: params.get('to') || '',
      sort: params.get('sort') || 'date_desc',
      batch: params.get('batch') || 1,
      age_min: params.get('age_min') || '',
      age_max: params.get('age_max') || '',
    };
    for (const key of FIELDS) state[key] = params.getAll(key + '[]');
    return normalize(state);
  }
  function hasParams() {
    const params = new URLSearchParams(window.location.search);
    if (['from', 'to', 'sort', 'batch', 'age_min', 'age_max'].some((key) => params.has(key))) return true;
    return FIELDS.some((key) => params.has(key + '[]'));
  }
  function approvedCount() {
    return (meta.facets?.race || []).reduce((sum, facet) => sum + (Number.isInteger(facet.count) ? facet.count : 0), 0);
  }
  // The info card mirrors the page it stands on: the intro's own title,
  // description, credit, and update time; the source link the page prints;
  // the dates from the meta the page already shows; and the engine's
  // interaction line, read from the canvas it describes.
  function infoCard() {
    const sourceLink = Array.from(document.querySelectorAll('.exhibit-actions a'))
      .find((a) => a.textContent.trim().startsWith('Source:'));
    const dates = [];
    const updated = text(document.querySelector('#exhibit-updated-at')?.textContent);
    if (updated) dates.push({ label: 'Updated', value: updated });
    if (meta?.coverage?.start && meta?.coverage?.end) {
      dates.push({ label: 'Data window', value: meta.coverage.start + ' to ' + meta.coverage.end });
    }
    if (meta?.pulled_at) dates.push({ label: 'Pull date', value: String(meta.pulled_at).slice(0, 10) });
    return {
      title: text(document.querySelector('.exhibit-title')?.textContent),
      description: text(document.querySelector('.exhibit-description')?.textContent),
      interaction: text(root.querySelector('.jdv-canvas')?.getAttribute('aria-label')),
      source: sourceLink
        ? { name: sourceLink.textContent.trim().replace(/^Source:\s*/, ''), url: sourceLink.href }
        : null,
      credit: text(document.querySelector('.exhibit-meta span')?.textContent),
      dates,
    };
  }
  function embedCode() {
    const title = text(document.querySelector('.exhibit-title')?.textContent) || 'Police Murders';
    const url = new URL('/police-murders/embed', window.location.origin).href;
    return '<iframe src="' + url + '" title="' + title.replaceAll('"', '&quot;') + ' — Justice Data Viz"'
      + ' width="840" height="630" loading="lazy" allowfullscreen></iframe>';
  }
  function caption(state) {
    const parts = [state.from + ' to ' + state.to];
    for (const key of FIELDS) if (state[key]?.length) parts.push(key + ': ' + state[key].join(', '));
    if (state.age_min !== '' || state.age_max !== '') parts.push('age: ' + (state.age_min || '0') + ' to ' + (state.age_max || '120'));
    if (state.sort !== 'date_desc') parts.push('sort: ' + (SORT_LABELS[state.sort] || state.sort));
    return parts.join(' · ');
  }
  function urlParams(state) {
    const params = new URLSearchParams();
    const bounds = meta?.coverage || {};
    if (state.from && state.from !== bounds.start) params.set('from', state.from);
    if (state.to && state.to !== bounds.end) params.set('to', state.to);
    for (const key of FIELDS) for (const value of state[key]) params.append(key + '[]', value);
    if (state.age_min !== '') params.set('age_min', state.age_min);
    if (state.age_max !== '') params.set('age_max', state.age_max);
    if (state.sort !== 'date_desc') params.set('sort', state.sort);
    if (state.batch > 1) params.set('batch', String(state.batch));
    return params;
  }
  function queryParams(state) {
    const params = new URLSearchParams();
    if (state.from) params.set('from', state.from);
    if (state.to) params.set('to', state.to);
    for (const key of FIELDS) for (const value of state[key]) params.append(key + '[]', value);
    if (state.age_min !== '') params.set('age_min', state.age_min);
    if (state.age_max !== '') params.set('age_max', state.age_max);
    params.set('sort', state.sort);
    params.set('batch', String(state.batch));
    return params;
  }
  function syncPlain(state) {
    const plain = new URL('/police-murders', window.location.origin);
    plain.search = urlParams(state).toString();
    plain.searchParams.set('view', 'plain');
    const link = root.querySelector('[data-jdv-plain-link]');
    if (link) link.href = plain.href;
  }
  function writeUrl(state) {
    const search = urlParams(state).toString();
    if (!embed) {
      const page = new URL(window.location.href);
      page.search = search;
      window.history.pushState(null, '', page.href);
    }
    syncPlain(state);
  }
  async function readMeta() {
    const response = await fetch(endpoint + '?exhibit=police-murders&meta=1', { cache: 'no-cache' });
    if (!response.ok) throw new Error('meta unavailable');
    const meta = await response.json();
    try {
      const statusResponse = await fetch('/data/status/police-murders.json', { cache: 'no-cache' });
      const status = statusResponse.ok ? await statusResponse.json() : null;
      if (status?.schema === 'jdv-status/1' && /^\d{4}-\d{2}-\d{2}$/.test(status.source_newest || ''))
        meta.pulled_source_date = status.source_newest;
    } catch {
      // A missing status cannot establish that a pull is waiting.
    }
    return meta;
  }
  async function fetchJson(url, signal) {
    const response = await fetch(url, { signal, cache: 'no-cache' });
    if (!response.ok) throw new Error('query unavailable');
    return response.json();
  }
  function makeSwitch(facet) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'pm-switch';
    button.setAttribute('role', 'switch');
    button.setAttribute('aria-checked', 'false');
    button.dataset.value = facet.value;
    const mark = document.createElement('span');
    mark.className = 'pm-switch-mark';
    mark.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span');
    label.textContent = facet.label || facet.value;
    const count = document.createElement('span');
    count.className = 'pm-switch-count';
    count.textContent = '(' + facet.count + ')';
    button.append(mark, label, count);
    return button;
  }
  function buildSwitches(container, facets) {
    container.replaceChildren();
    for (const facet of facets || []) container.appendChild(makeSwitch(facet));
  }
  function buildRangeLine() {
    const parts = [];
    const count = approvedCount();
    const bounds = meta.coverage || {};
    if (count > 0) parts.push(count + ' approved records');
    if (bounds.start && bounds.end) parts.push(bounds.start + ' to ' + bounds.end);
    if (meta.source_max_date) parts.push("Source file's newest date: " + meta.source_max_date);
    if (meta.pulled_at) parts.push('Pull date: ' + String(meta.pulled_at).slice(0, 10));
    if (meta.pulled_source_date && meta.source_max_date && meta.pulled_source_date > meta.source_max_date) parts.push('A newer pull awaits review');
    els.range.textContent = parts.join(' · ');
  }
  function paintSlider() {
    const start = Number(sliderStart.value);
    const end = Number(sliderEnd.value);
    const percentA = dayCount ? (start / dayCount) * 100 : 0;
    const percentB = dayCount ? (end / dayCount) * 100 : 100;
    els.slider.style.setProperty('--pm-a', percentA + '%');
    els.slider.style.setProperty('--pm-b', (100 - percentB) + '%');
    sliderStart.setAttribute('aria-valuetext', offsetDate(start));
    sliderEnd.setAttribute('aria-valuetext', offsetDate(end));
  }
  function setDates(from, to) {
    els.from.value = from;
    els.to.value = to;
    sliderStart.value = String(dayOffset(from));
    sliderEnd.value = String(dayOffset(to));
    paintSlider();
  }
  function syncSlider(which) {
    if (Number(sliderStart.value) > Number(sliderEnd.value)) {
      if (which === sliderStart) sliderStart.value = sliderEnd.value;
      else sliderEnd.value = sliderStart.value;
    }
    els.from.value = offsetDate(Number(sliderStart.value));
    els.to.value = offsetDate(Number(sliderEnd.value));
    paintSlider();
  }
  function buildHeader() {
    const bounds = meta.coverage;
    baseMs = new Date(bounds.start + 'T00:00:00Z').getTime();
    dayCount = Math.round((new Date(bounds.end + 'T00:00:00Z').getTime() - baseMs) / isoDay);
    sliderStart = document.createElement('input');
    sliderStart.type = 'range';
    sliderStart.min = '0';
    sliderStart.max = String(dayCount);
    sliderStart.step = '1';
    sliderStart.value = '0';
    sliderStart.setAttribute('aria-label', 'Start date');
    sliderEnd = document.createElement('input');
    sliderEnd.type = 'range';
    sliderEnd.min = '0';
    sliderEnd.max = String(dayCount);
    sliderEnd.step = '1';
    sliderEnd.value = String(dayCount);
    sliderEnd.setAttribute('aria-label', 'End date');
    const track = document.createElement('div');
    track.className = 'pm-slider-track';
    sliderFill = document.createElement('div');
    sliderFill.className = 'pm-slider-fill';
    els.slider.replaceChildren(track, sliderFill, sliderStart, sliderEnd);
    sliderStart.addEventListener('input', () => syncSlider(sliderStart));
    sliderEnd.addEventListener('input', () => syncSlider(sliderEnd));
    sliderStart.addEventListener('change', () => commit(readControls()));
    sliderEnd.addEventListener('change', () => commit(readControls()));
    for (const [key, scope] of [['race', els.raceScope], ['gender', els.genderScope], ['state', els.stateScope]]) {
      if (scope) scope.textContent = meta.facets_basis ? '(' + meta.facets_basis + ')' : '';
    }
    buildSwitches(els.race, meta.facets?.race);
    buildSwitches(els.gender, meta.facets?.gender);
    buildSwitches(els.stateList, meta.facets?.state);
    buildRangeLine();
  }
  function updateStateButton(count) {
    els.stateToggle.textContent = count > 0 ? 'State (' + count + ')' : 'State';
  }
  function fill(state) {
    setDates(state.from, state.to);
    for (const key of FIELDS) {
      const container = key === 'state' ? els.stateList : els[key];
      for (const button of container.querySelectorAll('.pm-switch')) {
        button.setAttribute('aria-checked', state[key].includes(button.dataset.value) ? 'true' : 'false');
      }
    }
    updateStateButton(state.state.length);
    els.ageMin.value = state.age_min;
    els.ageMax.value = state.age_max;
    els.sort.value = state.sort;
  }
  function checkedValues(key) {
    const container = key === 'state' ? els.stateList : els[key];
    return Array.from(container.querySelectorAll('.pm-switch[aria-checked="true"]'), (button) => button.dataset.value);
  }
  function readControls() {
    const state = { from: els.from.value, to: els.to.value, batch: 1, sort: els.sort.value };
    for (const key of FIELDS) state[key] = checkedValues(key);
    state.age_min = els.ageMin.value;
    state.age_max = els.ageMax.value;
    return normalize(state);
  }
  function normalizeDateFields() {
    const bounds = meta.coverage;
    let from = validDate(els.from.value) ? els.from.value : '';
    let to = validDate(els.to.value) ? els.to.value : '';
    if (!from || from < bounds.start) from = bounds.start;
    if (!to || to > bounds.end) to = bounds.end;
    if (from > to) {
      const swap = from;
      from = to;
      to = swap;
    }
    setDates(from, to);
  }
  function setGateUi() {
    els.show.hidden = shown;
    els.batchnav.hidden = !shown;
  }
  function requestQuery(state) {
    if (api) api.setQuery(state);
    else pendingQuery = state;
  }
  function cancelPreview() {
    clearTimeout(previewTimer);
    previewRequest?.abort();
  }
  function displayCounts(data) {
    const approved = data.totals?.approved_records;
    if (!Number.isInteger(data.match_count) || !Number.isInteger(approved)) return;
    els.match.textContent = data.match_count + ' matches of ' + approved + ' approved records';
    els.show.textContent = 'Show ' + data.match_count + ' records';
  }
  function displayResult(data) {
    // The Count Wall describes the filtered selection on this exhibit.
    return { ...data, period_count: data.match_count };
  }
  function previewCounts(state) {
    cancelPreview();
    const controller = new AbortController();
    previewRequest = controller;
    previewTimer = setTimeout(async () => {
      const params = queryParams(state);
      params.set('exhibit', 'police-murders');
      params.set('v', meta.store_version);
      try {
        const data = await fetchJson(endpoint + '?' + params, controller.signal);
        if (controller.signal.aborted || shown) return;
        displayCounts(data);
        api?.previewCounts(displayResult(data), state);
      } catch {
        if (!controller.signal.aborted) els.notice.textContent = 'The query endpoint could not be reached. Try Plain view.';
      }
    }, 150);
  }
  function commit(next) {
    const state = normalize(next);
    fill(state);
    writeUrl(state);
    if (shown) requestQuery(state);
    else previewCounts(state);
  }
  function applyResponse(data) {
    displayCounts(data);
    const batch = data.batch;
    lastBatch = batch && batch.total > 0 ? batch : null;
    if (lastBatch) {
      els.batch.textContent = 'Batch ' + batch.number + ' of ' + batch.total;
      els.prev.disabled = batch.number <= 1;
      els.next.disabled = batch.number >= batch.total;
    } else {
      els.batch.textContent = '';
      els.prev.disabled = true;
      els.next.disabled = true;
    }
    const messages = [];
    if (Array.isArray(data.records) && !data.records.length) {
      messages.push('No approved records match these filters. Try fewer filters or a wider period.');
    }
    const period = data.period;
    if (period && !period.complete) {
      messages.push('Includes ' + period.approved_weeks + ' of ' + period.weeks_in_period
        + ' weeks in this period; weeks not yet approved are not shown');
    }
    if (period?.excluded_weeks?.length) {
      messages.push(period.excluded_weeks.length + ' weeks are temporarily unavailable.');
    }
    if (data.stale) messages.push('Source data is stale. Last good: ' + (data.stale.last_good_at || 'not stated'));
    if (data.message) messages.push(data.message);
    els.notice.textContent = messages.join(' ');
  }
  const source = {
    initialState: null,
    pagination: 'header',
    async load(state, { signal } = {}) {
      syncPlain(state);
      const params = queryParams(state);
      params.set('exhibit', 'police-murders');
      params.set('v', meta.store_version);
      try {
        let data = await fetchJson(endpoint + '?' + params, signal);
        if (data.store_version !== meta.store_version) {
          meta = await readMeta();
          buildHeader();
          fill(state);
          syncPlain(state);
          params.set('v', meta.store_version);
          data = await fetchJson(endpoint + '?' + params, signal);
        }
        if (signal?.aborted) throw new Error('aborted');
        applyResponse(data);
        return {
          ...displayResult(data),
          id: state.from + '/' + state.to,
          label: caption(state),
          notice: els.notice.textContent,
          captionText: caption(state),
          downloadUrl: endpoint + '?' + params,
          csv: batchCsv(data.records, state),
        };
      } catch (error) {
        if (!signal?.aborted) els.notice.textContent = 'The query endpoint could not be reached. Try Plain view.';
        throw error;
      }
    },
  };
  function setStateList(open) {
    els.stateList.hidden = !open;
    els.stateToggle.setAttribute('aria-expanded', String(open));
    if (open) els.stateList.querySelector('.pm-switch')?.focus();
  }
  function wire() {
    els.toggle.addEventListener('click', () => {
      const open = els.toggle.getAttribute('aria-expanded') === 'true';
      els.toggle.setAttribute('aria-expanded', String(!open));
      if (open) els.section.setAttribute('data-collapsed', '');
      else els.section.removeAttribute('data-collapsed');
    });
    els.from.addEventListener('change', () => {
      normalizeDateFields();
      commit(readControls());
    });
    els.to.addEventListener('change', () => {
      normalizeDateFields();
      commit(readControls());
    });
    els.ageMin.addEventListener('change', () => commit(readControls()));
    els.ageMax.addEventListener('change', () => commit(readControls()));
    els.sort.addEventListener('change', () => commit(readControls()));
    for (const key of FIELDS) {
      const container = key === 'state' ? els.stateList : els[key];
      container.addEventListener('click', (event) => {
        const button = event.target.closest('.pm-switch');
        if (!button || !container.contains(button)) return;
        button.setAttribute('aria-checked', button.getAttribute('aria-checked') === 'true' ? 'false' : 'true');
        commit(readControls());
      });
    }
    els.stateToggle.addEventListener('click', () => setStateList(els.stateList.hidden));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !els.stateList.hidden) {
        setStateList(false);
        els.stateToggle.focus();
      }
    });
    document.addEventListener('pointerdown', (event) => {
      if (els.stateList.hidden) return;
      if (!els.stateList.contains(event.target) && !els.stateToggle.contains(event.target)) setStateList(false);
    });
    els.prev.addEventListener('click', () => {
      if (lastBatch && lastBatch.number > 1) commit({ ...readControls(), batch: lastBatch.number - 1 });
    });
    els.next.addEventListener('click', () => {
      if (lastBatch && lastBatch.number < lastBatch.total) commit({ ...readControls(), batch: lastBatch.number + 1 });
    });
    els.reset.addEventListener('click', () => {
      const state = defaultState();
      fill(state);
      writeUrl(state);
      if (shown) requestQuery(state);
      else previewCounts(state);
    });
    els.show.addEventListener('click', () => {
      cancelPreview();
      shown = true;
      setGateUi();
      requestQuery(readControls());
    });
    window.addEventListener('popstate', () => {
      if (!meta) return;
      const room = new URLSearchParams(window.location.search).get('room');
      if (room !== null && !meta.approved_weeks.includes(room)) {
        els.notice.textContent = 'This room is not approved or does not exist';
      }
      const state = readState();
      fill(state);
      syncPlain(state);
      if (shown) requestQuery(state);
      else previewCounts(state);
    });
  }
  async function startApp() {
    buildHeader();
    wire();
    const params = new URLSearchParams(window.location.search);
    const room = params.get('room');
    const roomValid = room !== null && meta.approved_weeks.includes(room);
    if (room !== null && !roomValid) {
      els.notice.textContent = 'This room is not approved or does not exist';
    }
    const state = readState();
    fill(state);
    syncPlain(state);
    const direct = embed || roomValid || hasParams();
    if (direct) {
      shown = true;
      source.initialState = state;
    }
    setGateUi();
    if (embed) {
      els.toggle.setAttribute('aria-expanded', 'false');
      els.section.setAttribute('data-collapsed', '');
    }
    const { mountExhibit } = await import('/assets/engine/engine.js?v=1.6.0');
    api = await mountExhibit(root, {
      exhibit: { slug: root.dataset.slug, embed },
      source,
      controls: {
        screenshot: {
          slug: 'police-murders',
          title: 'Police Murders — The Memorial Gallery',
          sourceCredit: 'Data: Mapping Police Violence',
          siteUrl: 'https://justicedataviz.com',
        },
        fullscreen: true,
        downloads: {
          credit: 'Data: Mapping Police Violence',
          citation: () => ({
            text: '"Mapping Police Violence," Campaign Zero, accessed ' + new Date().toISOString().slice(0, 10) + '.',
            url: 'https://mappingpoliceviolence.org/',
          }),
          allRecords: {
            jsonUrl: '/data/police-all-records.json',
            csvUrl: '/data/police-all-records.csv',
            count: () => approvedCount() || null,
          },
        },
        below: embed ? null : {
          embedCode: () => embedCode(),
          pageLink: () => window.location.href,
          info: () => infoCard(),
        },
      },
      fields: { date: 'date', id: (record) => record.ref },
      objectType: 'framedCard',
      builder,
    });
    syncPlain(state);
    if (!shown) previewCounts(readControls());
    if (pendingQuery) {
      const pending = pendingQuery;
      pendingQuery = null;
      api.setQuery(pending);
    }
  }
  try {
    meta = await readMeta();
    if (!meta.approved_weeks?.length) {
      els.notice.textContent = 'No approved room yet';
    } else {
      await startApp();
    }
  } catch {
    els.notice.textContent = 'The query endpoint could not be reached. Try Plain view.';
  }
}
