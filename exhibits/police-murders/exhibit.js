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

const root = document.getElementById('exhibit-root');
if (root) {
  const el = id => document.getElementById('pm-' + id);
  const endpoint = '/api/query.php';
  const notice = el('notice');
  const roomState = el('room-state');
  const fields = ['race', 'gender', 'state'];
  const initial = new URLSearchParams(window.location.search);
  let meta;
  let api;
  const weekEnd = start => {
    const date = new Date(start + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + 6);
    return date.toISOString().slice(0, 10);
  };
  const monthEnd = month => {
    const [year, number] = month.split('-').map(Number);
    return new Date(Date.UTC(year, number, 0)).toISOString().slice(0, 10);
  };
  function paramsFor(state) {
    const params = new URLSearchParams();
    for (const key of ['from', 'to', 'race', 'gender', 'state', 'age_min', 'age_max', 'batch']) {
      const value = state[key];
      if (Array.isArray(value)) value.forEach(v => params.append(key + '[]', v));
      else if (value !== null && value !== undefined && value !== '') params.set(key, String(value));
    }
    return params;
  }
  function urlState() {
    const state = {from:initial.get('from'), to:initial.get('to'), batch:initial.get('batch') || 1};
    for (const key of fields) state[key] = initial.getAll(key + '[]');
    for (const key of ['age_min','age_max']) state[key] = initial.get(key);
    return state;
  }
  function links(state, updatePage = true) {
    const params = paramsFor(state);
    const page = new URL(window.location.href);
    page.search = params.toString();
    if (updatePage && root.dataset.embed !== '1') window.history.replaceState(null, '', page.href);
    const plain = new URL('/police-murders', window.location.origin);
    plain.search = params.toString();
    plain.searchParams.set('view', 'plain');
    root.querySelector('[data-jdv-plain-link]').href = plain.href;
  }
  async function readMeta() {
    const response = await fetch(endpoint + '?exhibit=police-murders&meta=1', {cache:'no-cache'});
    if (!response.ok) throw new Error('meta unavailable');
    return response.json();
  }
  function option(select, value, label) {
    const item = document.createElement('option');
    item.value = value;
    item.textContent = label;
    select.appendChild(item);
  }
  function panel() {
    const period = el('period');
    period.replaceChildren();
    const weeks = [...meta.approved_weeks].sort().reverse();
    weeks.forEach(w => option(period, w + '/' + weekEnd(w), w + ' to ' + weekEnd(w)));
    [...meta.approved_months].sort().reverse().forEach(m => option(period, m + '-01/' + monthEnd(m), m));
    if (weeks.length) option(period, weeks[weeks.length - 1] + '/' + weekEnd(weeks[0]), 'All approved weeks');
    option(period, 'custom', 'Custom dates');
    period.onchange = () => { el('custom').hidden = period.value !== 'custom'; };
    for (const key of fields) {
      const group = el(key);
      group.replaceChildren();
      for (const facet of meta.facets[key] || []) {
        const label = document.createElement('label');
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.value = facet.value;
        label.append(input, document.createTextNode(' ' + facet.value + ' (' + facet.count + ')'));
        group.appendChild(label);
      }
    }
    const list = el('room-list');
    list.replaceChildren();
    for (const w of weeks) {
      const link = document.createElement('a');
      link.href = '?room=' + encodeURIComponent(w);
      link.textContent = w + ' to ' + weekEnd(w);
      list.appendChild(link);
    }
  }
  function fill(state) {
    const period = el('period');
    const range = state.from && state.to ? state.from + '/' + state.to : '';
    const exists = Array.from(period.options).some(o => o.value === range);
    if (range) period.value = exists ? range : 'custom';
    el('custom').hidden = period.value !== 'custom';
    el('from').value = state.from || '';
    el('to').value = state.to || '';
    for (const key of fields) {
      for (const input of el(key).querySelectorAll('input')) input.checked = (state[key] || []).includes(input.value);
    }
    el('age-min').value = state.age_min ?? '';
    el('age-max').value = state.age_max ?? '';
  }
  function readPanel() {
    const period = el('period').value;
    const [from, to] = period === 'custom' ? [el('from').value, el('to').value] : period.split('/');
    const state = {from, to, batch:1};
    for (const key of fields) state[key] = Array.from(el(key).querySelectorAll('input:checked'), i => i.value);
    state.age_min = el('age-min').value;
    state.age_max = el('age-max').value;
    return state;
  }
  function defaultState() {
    const week = [...meta.approved_weeks].sort().at(-1);
    return week ? {from:week, to:weekEnd(week), batch:1} : {batch:1};
  }
  function caption(state) {
    const parts = [state.from && state.to ? state.from + ' to ' + state.to : 'Latest approved week'];
    for (const key of fields) if (state[key]?.length) parts.push(key + ': ' + state[key].join(', '));
    if (state.age_min !== '' && state.age_min != null || state.age_max !== '' && state.age_max != null)
      parts.push('age: ' + (state.age_min || '0') + ' to ' + (state.age_max || '120'));
    return parts.join(' · ');
  }
  const source = {
    initialState: null,
    async load(state, {signal} = {}) {
      links(state);
      const params = paramsFor(state);
      params.set('exhibit', 'police-murders');
      params.set('v', meta.store_version);
      const url = endpoint + '?' + params;
      let response;
      try {
        response = await fetch(url, {signal, cache:'no-cache'});
        if (!response.ok) throw new Error('query unavailable');
        let data = await response.json();
        if (data.store_version !== meta.store_version) {
          meta = await readMeta();
          panel();
          fill(state);
          params.set('v', meta.store_version);
          response = await fetch(endpoint + '?' + params, {signal, cache:'no-cache'});
          if (!response.ok) throw new Error('query unavailable');
          data = await response.json();
        }
        if (signal?.aborted) throw new Error('aborted');
        const p = data.period;
        const messages = [];
        if (!data.records.length) messages.push('No approved records match these filters. Try fewer filters or a wider period.');
        if (p && !p.complete) messages.push('Includes ' + p.approved_weeks.length + ' of ' + p.weeks_in_period.length + ' weeks in this period; weeks not yet approved are not shown');
        if (p?.excluded_weeks?.length) messages.push(p.excluded_weeks.length + ' weeks are temporarily unavailable.');
        if (data.stale) messages.push('Source data is stale. Last good: ' + (data.stale.last_good_at || 'not stated'));
        notice.textContent = messages.join(' ');
        return {...data, id:state.from + '/' + state.to, label:caption(state), notice:messages.join(' '), captionText:caption(state),
          downloadUrl:endpoint + '?' + params};
      } catch (error) {
        if (!signal?.aborted) notice.textContent = 'The query endpoint could not be reached. Try Plain view.';
        throw error;
      }
    }
  };
  links(urlState(), false);
  try {
    meta = await readMeta();
    panel();
    let state = defaultState();
    const room = initial.get('room');
    if (room !== null) {
      if (!meta.approved_weeks.includes(room)) {
        roomState.textContent = 'This room is not approved or does not exist';
      } else state = {from:room, to:weekEnd(room), batch:1};
    } else if (initial.has('from') || initial.has('to')) {
      state = urlState();
    }
    if (!roomState.textContent) {
      fill(state);
      source.initialState = state;
      el('filters').onsubmit = event => {
        event.preventDefault();
        const next = readPanel();
        if (!next.from || !next.to || next.from > next.to) {
          notice.textContent = 'Choose both dates, with From on or before To.';
          return;
        }
        api?.setQuery(next);
      };
      el('clear').onclick = () => {
        const next = defaultState();
        fill(next);
        api?.setQuery(next);
      };
      const { mountExhibit } = await import('/assets/engine/engine.js?v=1.2.0');
      api = await mountExhibit(root, {
        exhibit:{slug:root.dataset.slug, embed:root.dataset.embed === '1'},
        source,
        controls:{screenshot:{slug:'police-murders', title:'Police Murders — The Memorial Gallery',
          sourceCredit:'Data: Mapping Police Violence', siteUrl:'https://justicedataviz.com'}, fullscreen:true},
        fields:{date:'date', id:record => record.ref},
        objectType:'framedCard', builder
      });
    }
  } catch {
    notice.textContent = 'The query endpoint could not be reached. Try Plain view.';
    links(urlState(), false);
  }
}
