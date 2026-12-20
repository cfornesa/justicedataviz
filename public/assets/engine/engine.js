import { createRoom, registerObjectType } from './room.js?v=1.2.0';
import { createLens } from './lens.js?v=1.2.0';
import { createPlaque } from './plaque.js?v=1.2.0';
import { createCountWall } from './wall.js?v=1.2.0';
import { createControls } from './controls.js?v=1.2.0';

/**
 * Shared Justice Data Viz exhibit engine.
 *
 * Input:
 * mountExhibit(rootEl, {
 *   exhibit: { slug, dataPath, embed },
 *   resolveWindows(records) -> [{ id, label, start, end }],
 *   fields: { date: 'date', id: (record, index) => ... },
 *   objectType: 'framedCard',
 *   controls: {
 *     screenshot: { slug, title, sourceCredit, siteUrl },
 *     fullscreen: true,
 *     downloads: [{ label, url, filename }]
 *   },
 *   builder: {
 *     name(record), photoUrl(record), storyUrl(record),
 *     plaqueFields(record) -> [[label, value], ...],
 *     plaqueNote: optional standing note supplied by the exhibit adapter
 *   }
 * })
 * Data is a bare record array or { records: [...], totals: { all_time: integer } }.
 * Exhibits differ by data file, object builder, and room dressing only.
 *
 * Test hooks: window.JDV_ENGINE exposes getState(), setWindow(window, { records, totals }),
 * getObjectScreenPoint(index), and capture() -> Promise<PNG Blob>. getState() includes
 * selectedFrame and controls ({ screenshot, download, fullscreen } visibility). The optional
 * records array and totals object are an in-memory test bypass; otherwise setWindow filters
 * the fetched file without refetching. The root carries data-object-count and data-window-id.
 *
 * Performance caps: 300 objects per room; renderer pixel ratio 2; only the chosen
 * window is built; borders are instanced; photo/name textures load once, only for
 * frames in or near view (or a focused plaque), with an 8 second image timeout;
 * window geometry, materials, and textures are disposed on rebuild.
 */

const ENGINE_VERSION = '1.2.0';
const OBJECT_CAP = 300;

export { registerObjectType };

function validDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [year, month, day] = value.split('-').map(Number);
  if (month < 1 || month > 12 || day < 1) return false;
  const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
  const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
  return day <= days[month - 1];
}

function text(value) {
  if (value === null || value === undefined) return '';
  return String(value).trim();
}

function injectStyles() {
  if (document.querySelector('link[data-jdv-engine-styles]')) return;
  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = `/assets/engine/engine.css?v=${ENGINE_VERSION}`;
  link.dataset.jdvEngineStyles = '';
  document.head.appendChild(link);
}

function makeButton(label, key) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'jdv-control-button';
  button.setAttribute('aria-label', label);
  button.textContent = label;
  button.dataset.control = key;
  return button;
}

function createShell(root) {
  const shell = document.createElement('div');
  shell.className = 'jdv-engine';

  const stage = document.createElement('div');
  stage.className = 'jdv-stage';

  const hud = document.createElement('div');
  hud.className = 'jdv-hud';
  const lensMount = document.createElement('div');
  lensMount.className = 'jdv-lens';
  const wallMount = document.createElement('div');
  wallMount.className = 'jdv-wall-mount';
  const hint = document.createElement('span');
  hint.className = 'jdv-hint';
  hint.textContent = 'Drag to look · Tap a frame or the floor · Arrows navigate · [ ] select · Enter opens';
  hud.append(lensMount, wallMount, hint);

  const controlsElement = document.createElement('nav');
  controlsElement.className = 'jdv-controls';
  controlsElement.setAttribute('aria-label', 'Room controls');
  const controls = {
    forward: makeButton('Forward', 'forward'),
    back: makeButton('Back', 'back'),
    left: makeButton('Turn left', 'left'),
    right: makeButton('Turn right', 'right'),
    reset: makeButton('Reset view', 'reset'),
  };
  controlsElement.append(
    controls.forward,
    controls.back,
    controls.left,
    controls.right,
    controls.reset,
  );

  const loading = document.createElement('p');
  loading.className = 'jdv-loading';
  loading.setAttribute('role', 'status');
  loading.textContent = 'Loading exhibit…';

  const fallback = document.createElement('section');
  fallback.className = 'jdv-fallback';
  fallback.hidden = true;
  fallback.setAttribute('aria-label', 'Plain record list');
  const reason = document.createElement('p');
  reason.className = 'jdv-fallback-reason';
  const plainLink = document.createElement('a');
  plainLink.className = 'jdv-fallback-plain';
  plainLink.dataset.jdvPlainLink = '';
  plainLink.textContent = 'Plain view';
  const list = document.createElement('ul');
  list.className = 'jdv-fallback-list';
  fallback.append(reason, plainLink, list);

  shell.append(stage, hud, controlsElement, loading, fallback);
  root.appendChild(shell);
  return { shell, stage, hud, lensMount, wallMount, controlsElement, controls, loading, fallback, reason, list };
}

function configurePlainLinks(root, exhibit) {
  const slug = encodeURIComponent(exhibit.slug);
  const href = `/${slug}?view=plain`;
  for (const link of root.querySelectorAll('[data-jdv-plain-link]')) {
    link.setAttribute('href', exhibit.embed ? href : '?view=plain');
    if (exhibit.embed) {
      link.setAttribute('target', '_blank');
      link.setAttribute('rel', 'noopener noreferrer');
    } else {
      link.removeAttribute('target');
      link.removeAttribute('rel');
    }
  }
}

function normalizeFile(payload) {
  if (Array.isArray(payload)) return { records: payload, allTimeTotal: null };
  if (payload && !Array.isArray(payload) && Array.isArray(payload.records)) {
    return {
      records: payload.records,
      allTimeTotal: Number.isInteger(payload.totals?.all_time) ? payload.totals.all_time : null,
    };
  }
  throw new Error('The data file is not a record array or a records object.');
}

function validWindow(input) {
  return input
    && typeof input.id === 'string'
    && input.id !== ''
    && typeof input.label === 'string'
    && validDate(input.start)
    && validDate(input.end)
    && input.start <= input.end;
}

export async function mountExhibit(rootEl, options) {
  if (!rootEl || !options?.exhibit || !options?.builder || !options?.fields) {
    throw new TypeError('mountExhibit needs a root, exhibit, fields, and builder.');
  }

  const exhibit = {
    slug: text(options.exhibit.slug),
    dataPath: text(options.exhibit.dataPath),
    embed: Boolean(options.exhibit.embed),
  };
  injectStyles();
  const ui = createShell(rootEl);
  configurePlainLinks(rootEl, exhibit);

  let activeRecords = [];
  let allTimeTotal = null;
  let currentWindow = null;
  let currentWindowRecords = [];
  let noDateCount = 0;
  let objectCount = 0;
  let fallback = 'Loading exhibit…';
  let room = null;
  let actionControls = null;
  let selectedFrame = null;
  let roomFailure = '';
  const source = options.source;
  let queryState = null;
  let result = null;
  let request = null;
  let requestId = 0;

  const batchNav = document.createElement('nav');
  batchNav.className = 'jdv-batch-nav';
  batchNav.setAttribute('aria-label', 'Record batches');
  batchNav.hidden = !source;
  const previous = makeButton('Previous 20 records', 'previous-batch');
  const next = makeButton('Next 20 records', 'next-batch');
  const position = document.createElement('span');
  position.setAttribute('aria-live', 'polite');
  position.setAttribute('aria-atomic', 'true');
  batchNav.append(previous, position, next);
  ui.hud.appendChild(batchNav);
  previous.disabled = next.disabled = true;
  function moveBatch(direction) {
    if (!result?.batch) return;
    const number = result.batch.number + direction;
    if (number >= 1 && number <= result.batch.total) {
      api.setQuery({ ...queryState, batch: number });
    }
  }
  previous.addEventListener('click', () => moveBatch(-1));
  next.addEventListener('click', () => moveBatch(1));
  let dataFailure = '';

  const plaque = createPlaque(ui.shell, {
    onClose() {
      room?.focusCanvas();
    },
  });
  const wall = createCountWall(ui.wallMount);
  const lens = createLens(ui.lensMount, {
    onChange(id) {
      if (currentWindow?.id === id) api.setWindow(currentWindow);
    },
  });

  function renderRecordList() {
    ui.list.replaceChildren();
    activeRecords.forEach((record, index) => {
      const item = document.createElement('li');
      item.className = 'jdv-fallback-item';
      const name = document.createElement('strong');
      name.textContent = text(options.builder.name(record)) || 'Name withheld';
      item.appendChild(name);
      const details = document.createElement('span');
      const values = (options.builder.plaqueFields(record) || [])
        .filter((row) => Array.isArray(row) && text(row[1]))
        .map((row) => `${text(row[0])}: ${text(row[1])}`);
      details.textContent = values.join(' · ');
      item.appendChild(details);
      item.dataset.recordIndex = String(index);
      ui.list.appendChild(item);
    });
  }

  function showFallback(reason) {
    fallback = reason;
    objectCount = 0;
    rootEl.dataset.objectCount = '0';
    plaque.close();
    ui.loading.hidden = true;
    ui.stage.hidden = true;
    ui.controlsElement.hidden = true;
    actionControls?.setFallback(true);
    ui.fallback.hidden = false;
    ui.reason.textContent = reason;
    renderRecordList();
  }

  function hideFallback() {
    fallback = false;
    ui.loading.hidden = true;
    ui.fallback.hidden = true;
    ui.stage.hidden = false;
    ui.controlsElement.hidden = false;
    actionControls?.setFallback(false);
    room?.resize();
  }

  const api = {
    getState() {
      return {
        windowId: currentWindow?.id ?? null,
        windowLabel: currentWindow?.label ?? null,
        objectCount,
        selectedFrame,
        controls: actionControls
          ? actionControls.getState()
          : { screenshot: false, download: false, fullscreen: false },
        windowTotal: currentWindowRecords.length,
        allTimeTotal,
        noDateCount,
        camera: room ? room.getCameraState() : { x: 0, y: 0, z: 0, yaw: 0, pitch: 0 },
        plaque: plaque.getState(),
        ...(room ? room.getImageStats() : { imagesRequested: 0, imagesLoaded: 0, imagesFailed: 0 }),
        drawCalls: room ? room.getDrawCalls() : 0,
        fallback,
      };
    },
    setWindow(window, { records, totals } = {}) {
      if (source) return api.getState();
      if (Array.isArray(records)) activeRecords = records;
      if (totals !== undefined) {
        allTimeTotal = Number.isInteger(totals?.all_time) ? totals.all_time : null;
      }
      plaque.close();
      room?.clearWindow();
      objectCount = 0;
      currentWindowRecords = [];
      selectedFrame = null;
      noDateCount = activeRecords.filter((record) => !validDate(record?.[options.fields.date])).length;
      rootEl.dataset.objectCount = '0';

      if (!validWindow(window)) {
        currentWindow = null;
        lens.clear();
        rootEl.dataset.windowId = '';
        wall.update({ windowTotal: 0, allTimeTotal, noDateCount });
        showFallback('The selected time window is invalid. Showing the record list.');
        return api.getState();
      }

      currentWindow = { id: window.id, label: window.label, start: window.start, end: window.end };
      lens.setWindow(currentWindow);
      rootEl.dataset.windowId = currentWindow.id;
      currentWindowRecords = activeRecords.filter((record) => {
        const date = record?.[options.fields.date];
        return validDate(date) && date >= currentWindow.start && date <= currentWindow.end;
      });
      selectedFrame = currentWindowRecords.length > 0 ? 0 : null;
      wall.update({ windowTotal: currentWindowRecords.length, allTimeTotal, noDateCount });

      if (dataFailure) {
        showFallback(dataFailure);
      } else if (roomFailure) {
        showFallback(roomFailure);
      } else if (currentWindowRecords.length > OBJECT_CAP) {
        showFallback(`This window has ${currentWindowRecords.length} records, above the ${OBJECT_CAP}-object room cap. Nothing was truncated; the full record list is shown.`);
      } else if (currentWindowRecords.length === 0) {
        showFallback('This window contains no dated records. Showing the record list.');
      } else {
        try {
          const roomBuilder = { ...options.builder, id: options.fields.id };
          room.build(currentWindowRecords, options.objectType, roomBuilder);
          objectCount = currentWindowRecords.length;
          rootEl.dataset.objectCount = String(objectCount);
          hideFallback();
        } catch {
          showFallback('The 3D room could not be built on this device. Showing the record list.');
        }
      }
      return api.getState();
    },
    async setQuery(state) {
      if (!source) throw new Error('This exhibit has no query source.');
      const id = ++requestId;
      request?.abort();
      request = new AbortController();
      try {
        const loaded = await source.load(state, { signal: request.signal });
        if (id !== requestId) return false;
        if (!Array.isArray(loaded?.records)) throw new Error('Invalid source records.');
        queryState = { ...state };
        result = loaded;
        activeRecords = loaded.records;
        currentWindowRecords = loaded.records;
        currentWindow = { id: text(loaded.id ?? loaded.windowId ?? loaded.window_id ?? loaded.batch?.id ?? loaded.label), label: text(loaded.label) };
        rootEl.dataset.windowId = currentWindow.id;
        rootEl.dataset.objectCount = '0';
        plaque.close();
        room?.clearWindow();
        selectedFrame = currentWindowRecords.length ? 0 : null;
        noDateCount = 0;
        allTimeTotal = Number.isInteger(loaded.totals?.all_time) ? loaded.totals.all_time : null;
        lens.setWindow(currentWindow);
        wall.updateSource(loaded, state);
        actionControls?.setQuery(loaded, currentWindow, state);
        const batch = loaded.batch;
        previous.disabled = !batch || batch.number <= 1;
        next.disabled = !batch || batch.number >= batch.total;
        position.textContent = batch && batch.total > 0 ? `Batch ${batch.number} of ${batch.total}` : '';
        if (roomFailure) showFallback(roomFailure);
        else if (!currentWindowRecords.length) showFallback(text(loaded.notice) || 'No matching records.');
        else if (!room) showFallback('The 3D room is unavailable. Showing the record list.');
        else {
          try {
            room.build(currentWindowRecords, options.objectType, { ...options.builder, id: options.fields.id });
            objectCount = currentWindowRecords.length;
            rootEl.dataset.objectCount = String(objectCount);
            hideFallback();
          } catch {
            showFallback('The 3D room could not be built on this device. Showing the record list.');
          }
        }
        return true;
      } catch (error) {
        if (id !== requestId) return false;
        const message = `The query could not be loaded (${error.message}).`;
        if (result) actionControls?.announce(message);
        else showFallback(message);
        return false;
      }
    },
    capture() {
      return actionControls
        ? actionControls.capture()
        : Promise.reject(new Error('Screenshot capture is not available.'));
    },
    getObjectScreenPoint(index) {
      return room && !fallback ? room.getObjectScreenPoint(index) : null;
    },
  };

  function openFrame(index) {
    const record = currentWindowRecords[index];
    if (!record) return;
    selectedFrame = index;
    plaque.open(record, index, options.builder);
    room.loadPhoto(index).then((image) => {
      const state = plaque.getState();
      if (state.open && state.recordIndex === index) {
        plaque.setPhoto(image, options.builder.name(record));
      }
    });
  }

  function cycleFrame(direction) {
    if (!room || fallback) return '';
    const count = room.getFrameCount();
    if (!count) return '';
    const current = selectedFrame === null ? (direction > 0 ? -1 : 0) : selectedFrame;
    selectedFrame = (current + direction + count) % count;
    room.moveToFrame(selectedFrame);
    return text(options.builder.name(currentWindowRecords[selectedFrame])) || 'Name withheld';
  }

  function openSelectedFrame() {
    if (!room || fallback || selectedFrame === null) return;
    room.moveToFrame(selectedFrame);
    openFrame(selectedFrame);
  }

  if (!source) {
    try {
      if (!exhibit.dataPath) throw new Error('The exhibit has no data file path.');
      const response = await fetch(exhibit.dataPath, { cache: 'no-cache' });
      if (!response.ok) throw new Error(`The data file returned HTTP ${response.status}.`);
      const file = normalizeFile(await response.json());
      activeRecords = file.records;
      allTimeTotal = file.allTimeTotal;
    } catch (error) {
      dataFailure = `The data file could not be loaded (${error.message}). No records are available in this view.`;
    }
  }

  if (!dataFailure) {
    try {
      const THREE = await import('../vendor/three/three.module.min.js');
      room = createRoom(THREE, ui.stage, ui.controls, {
        onFrame: openFrame,
        onFloor() {
          plaque.close();
        },
        onEmpty() {
          plaque.close();
        },
        onContextLost() {
          roomFailure = 'The 3D graphics context was lost. Showing the record list.';
          showFallback(roomFailure);
        },
      });
    } catch {
      roomFailure = 'The 3D exhibit engine or WebGL could not start on this device. Showing the record list.';
    }
  }

  actionControls = createControls(ui.hud, rootEl, options.controls, {
    canvas: room?.canvas ?? null,
    hasRoom: () => Boolean(room),
    getWindow: () => currentWindow,
    capture: () => room
      ? room.capture()
      : Promise.reject(new Error('The 3D room is not available to capture.')),
    onFullscreenChange: () => room?.resize(),
    onCycleFrame: cycleFrame,
    onOpenFrame: openSelectedFrame,
  });

  let windows = [];
  if (!dataFailure && !source) {
    try {
      windows = options.resolveWindows(activeRecords) || [];
    } catch {
      dataFailure = 'The data file dates could not be resolved into a time window. Showing the record list.';
    }
  }

  if (source) {
    await api.setQuery(source.initialState);
  } else if (windows.length > 0) {
    api.setWindow(windows[0]);
  } else {
    currentWindow = null;
    currentWindowRecords = [];
    noDateCount = activeRecords.filter((record) => !validDate(record?.[options.fields.date])).length;
    lens.clear();
    rootEl.dataset.windowId = '';
    rootEl.dataset.objectCount = '0';
    wall.update({
      windowTotal: dataFailure ? 'not stated because the data file could not be loaded.' : 0,
      allTimeTotal,
      noDateCount,
    });
    showFallback(dataFailure || 'No records in the file have a valid date for a time window. Showing the record list.');
  }

  window.JDV_ENGINE = api;
  window.addEventListener('beforeunload', () => {
    request?.abort();
    actionControls?.dispose();
    room?.dispose();
  }, { once: true });
  return api;
}
