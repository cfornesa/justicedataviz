import { createRoom, registerObjectType } from './room.js?v=1.6.0';
import { createLens } from './lens.js?v=1.2.0';
import { createRecordView } from './plaque.js?v=1.6.0';
import { createCountWall } from './wall.js?v=1.5.0';
import { createControls } from './controls.js?v=1.6.0';
import { createDialogOwner, createGuideDialog, createPill, mountOverlay } from '../design/overlay.js?v=1.6.0';
import { getCapability } from '../design/capabilities.js?v=1.3.0';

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
 * The control surface mounts from the design system in /assets/design/:
 * the capability entry for the exhibit's slug rules which controls render,
 * overlay.js owns every dialog open and close, and the help guide replaces
 * the old HUD hint line. Exhibits without an entry mount no overlay buttons.
 *
 * Test hooks: window.JDV_ENGINE exposes getState(), setWindow(window, { records, totals }),
 * getObjectScreenPoint(index), and capture() -> Promise<PNG Blob>. getState() includes
 * selectedFrame and controls ({ screenshot, download, fullscreen, viewRecord } visibility).
 * The optional records array and totals object are an in-memory test bypass; otherwise
 * setWindow filters the fetched file without refetching. The root carries
 * data-object-count and data-window-id.
 *
 * Performance caps: 300 objects per room; renderer pixel ratio 2; only the chosen
 * window is built; borders are instanced; photo/name textures load once, only for
 * frames in or near view (or a focused plaque), with an 8 second image timeout;
 * window geometry, materials, and textures are disposed on rebuild.
 */

const ENGINE_VERSION = '1.6.0';
const OBJECT_CAP = 300;

const GUIDE_STEPS = [
  {
    icons: ['undo-2', 'redo-2'],
    title: 'Look around',
    text: 'Drag the view to look around. Hold the Turn buttons, or press the Left and Right arrow keys, to turn all the way around.',
  },
  {
    icons: ['arrow-up'],
    title: 'Move through the room',
    text: 'Tap the floor to walk there. Hold the movement buttons or the Up and Down arrow keys to keep moving; Float changes height.',
  },
  {
    icons: ['chevron-left', 'chevron-right'],
    title: 'Select a frame',
    text: 'Press [ and ] to move through the frames one at a time.',
  },
  {
    icons: ['maximize-2'],
    title: 'Open a record',
    text: 'Press Enter, tap a frame, or use the View record button to open the selected record full size.',
  },
  {
    icons: ['camera'],
    title: 'Keep what you see',
    text: 'Screenshot saves the room as a picture. Download saves the record data.',
  },
];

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
  const styles = [
    ['data-jdv-engine-styles', `/assets/engine/engine.css?v=${ENGINE_VERSION}`],
    ['data-jdv-design-tokens', `/assets/design/tokens.css?v=${ENGINE_VERSION}`],
    ['data-jdv-design-overlay', `/assets/design/overlay.css?v=${ENGINE_VERSION}`],
  ];
  for (const [marker, href] of styles) {
    if (document.querySelector(`link[${marker}]`)) continue;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute(marker, '');
    document.head.appendChild(link);
  }
}

function createShell(root, { lens = true } = {}) {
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
  hud.append(...(lens ? [lensMount] : []), wallMount);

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

  shell.append(stage, hud, loading, fallback);
  root.appendChild(shell);
  return { shell, stage, hud, lensMount, wallMount, loading, fallback, reason, list };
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
  const source = options.source;
  const headerPagination = source?.pagination === 'header';
  injectStyles();
  const ui = createShell(rootEl, { lens: !source });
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
  let queryState = null;
  let result = null;
  let request = null;
  let requestId = 0;

  const owner = createDialogOwner(ui.shell);
  const guide = createGuideDialog(ui.shell, owner, {
    title: 'How to use this room',
    steps: GUIDE_STEPS,
  });
  const recordView = createRecordView(ui.shell, owner, {
    onNavigate(target) {
      stepToRecord(target);
    },
  });

  let surface = null;

  let previous = null;
  let next = null;
  let position = null;
  if (!headerPagination) {
    const batchNav = document.createElement('nav');
    batchNav.className = 'jdv-batch-nav';
    batchNav.setAttribute('aria-label', 'Record batches');
    previous = createPill({ label: 'Previous 20 records' });
    next = createPill({ label: 'Next 20 records' });
    position = createPill({ label: '', staticText: true });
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
  }
  let dataFailure = '';

  const wall = createCountWall(ui.wallMount);
  const lens = source ? null : createLens(ui.lensMount, {
    onChange(id) {
      if (currentWindow?.id === id) api.setWindow(currentWindow);
    },
  });

  // "Record x of y" counts the visitor's whole match set, not one batch; without a
  // query source it falls back to the loaded window's record count.
  function recordDisplay(index) {
    const batch = result?.batch;
    if (Number.isInteger(result?.match_count) && Number.isInteger(batch?.first) && batch.first > 0) {
      return { position: batch.first + index, total: result.match_count };
    }
    return { position: index + 1, total: currentWindowRecords.length };
  }

  function profileVariant(record) {
    if (typeof options.builder.defaultProfile !== 'function') return '';
    const value = text(options.builder.defaultProfile(record));
    return value === 'male' || value === 'female' ? value : 'unidentified';
  }

  function openFrame(index, { trigger } = {}) {
    const record = currentWindowRecords[index];
    if (!record) return;
    selectedFrame = index;
    const builder = options.builder;
    const display = recordDisplay(index);
    if (recordView.getState().open) {
      recordView.show(record, index, display, builder);
    } else {
      recordView.open(record, index, display, builder, {
        trigger: trigger ?? room?.canvas ?? null,
      });
    }
    room.loadPhoto(index).then((image) => {
      const state = recordView.getState();
      if (!state.open || state.recordIndex !== index || currentWindowRecords[state.recordIndex] !== record) return;
      if (image) {
        recordView.setPhoto(image, builder.name(record));
        return;
      }
      const variant = profileVariant(record);
      if (variant) recordView.setDefaultImage(variant);
    });
  }

  // Steps through the current batch in the visitor's filter and sort order. The
  // dialog passes the target index; at a batch edge it loads the next or previous
  // batch and opens the record just past the edge. It never wraps past the first
  // or last match.
  function stepToRecord(target) {
    const index = recordView.getState().recordIndex;
    if (index === null) return;
    if (target >= 0 && target < currentWindowRecords.length) {
      openFrame(target);
      return;
    }
    const direction = target > index ? 1 : -1;
    const batch = result?.batch;
    if (!source || !batch || !batch.total) return;
    const number = batch.number + direction;
    if (number < 1 || number > batch.total) return;
    api.setQuery({ ...queryState, batch: number }, { step: direction > 0 ? 'first' : 'last' });
  }

  function cycleFrame(direction) {
    if (!room || fallback) return '';
    const count = room.getFrameCount();
    if (!count) return '';
    const current = selectedFrame === null ? (direction > 0 ? -1 : 0) : selectedFrame;
    selectedFrame = (current + direction + count) % count;
    room.moveToFrame(selectedFrame);
    return text(options.builder.name(currentWindowRecords[selectedFrame]));
  }

  function openSelectedFrame(trigger) {
    if (!room || fallback || selectedFrame === null) return;
    room.moveToFrame(selectedFrame);
    openFrame(selectedFrame, { trigger });
  }

  function renderRecordList() {
    ui.list.replaceChildren();
    activeRecords.forEach((record, index) => {
      const item = document.createElement('li');
      item.className = 'jdv-fallback-item';
      const name = document.createElement('strong');
      name.textContent = text(options.builder.name(record));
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
    recordView.close();
    ui.loading.hidden = true;
    ui.stage.hidden = true;
    if (surface?.cluster) surface.cluster.hidden = true;
    if (surface?.buttons.viewRecord) surface.buttons.viewRecord.hidden = true;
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
    if (surface?.cluster) surface.cluster.hidden = false;
    if (surface?.buttons.viewRecord) surface.buttons.viewRecord.hidden = false;
    actionControls?.setFallback(false);
    room?.resize();
  }

  const api = {
    previewCounts(data, state) {
      wall.updateSource(data, state);
    },
    getState() {
      return {
        windowId: currentWindow?.id ?? null,
        windowLabel: currentWindow?.label ?? null,
        objectCount,
        selectedFrame,
        controls: actionControls
          ? {
            ...actionControls.getState(),
            viewRecord: Boolean(surface?.buttons.viewRecord && !surface.buttons.viewRecord.hidden),
          }
          : {
            screenshot: false,
            download: false,
            fullscreen: false,
            viewRecord: false,
          },
        windowTotal: currentWindowRecords.length,
        allTimeTotal,
        noDateCount,
        camera: room ? room.getCameraState() : { x: 0, y: 0, z: 0, yaw: 0, pitch: 0, height: 0, zoom: 1 },
        plaque: recordView.getState(),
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
      recordView.close();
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
    async setQuery(state, { step = null } = {}) {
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
        if (!step) recordView.close();
        room?.clearWindow();
        selectedFrame = currentWindowRecords.length ? 0 : null;
        noDateCount = 0;
        allTimeTotal = Number.isInteger(loaded.totals?.all_time) ? loaded.totals.all_time : null;
        lens?.setWindow(currentWindow);
        wall.updateSource(loaded, state);
        actionControls?.setQuery(loaded, currentWindow, state);
        const batch = loaded.batch;
        if (previous) previous.disabled = !batch || batch.number <= 1;
        if (next) next.disabled = !batch || batch.number >= batch.total;
        if (position) {
          position.textContent = batch && batch.total > 0 ? `Batch ${batch.number} of ${batch.total}` : '';
        }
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
        if (step && recordView.getState().open && currentWindowRecords.length > 0) {
          openFrame(step === 'first' ? 0 : currentWindowRecords.length - 1);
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

  surface = mountOverlay(ui.shell, getCapability(exhibit.slug), {
    buttons: {
      viewRecord: (button) => openSelectedFrame(button),
      screenshot: () => actionControls?.requestScreenshot(),
      download: null,
      expand: () => actionControls?.toggleFullscreen(),
      help: null,
    },
    cluster: {
      move: {
        forward: true,
        left: true,
        right: true,
        back: true,
        floatUp: true,
        floatDown: true,
        turnLeft: true,
        turnRight: true,
        reset: true,
      },
      zoom: (value) => room?.setZoom(value),
    },
  });
  if (surface.buttons.help) owner.bindTrigger(surface.buttons.help, guide.registration, { popup: 'dialog' });

  if (!dataFailure) {
    try {
      const THREE = await import('../vendor/three/three.module.min.js');
      room = createRoom(THREE, ui.stage, {
        forward: surface.clusterButtons.forward ?? null,
        back: surface.clusterButtons.back ?? null,
        left: surface.clusterButtons.left ?? null,
        right: surface.clusterButtons.right ?? null,
        floatUp: surface.clusterButtons.floatUp ?? null,
        floatDown: surface.clusterButtons.floatDown ?? null,
        turnLeft: surface.clusterButtons.turnLeft ?? null,
        turnRight: surface.clusterButtons.turnRight ?? null,
        reset: surface.clusterButtons.reset ?? null,
        zoom: surface.zoom ?? null,
      }, {
        onFrame: (index) => openFrame(index, { trigger: room?.canvas ?? null }),
        onFloor() {
          recordView.close();
        },
        onEmpty() {
          recordView.close();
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

  actionControls = createControls({
    shell: ui.shell,
    owner,
    groups: surface?.groups ?? null,
    buttons: surface?.buttons ?? {},
    entry: getCapability(exhibit.slug),
    fullscreenTarget: rootEl,
    input: options.controls,
    hooks: {
      canvas: room?.canvas ?? null,
      hasRoom: () => Boolean(room) && currentWindowRecords.length > 0,
      getWindow: () => currentWindow,
      capture: () => room
        ? room.capture()
        : Promise.reject(new Error('The 3D room is not available to capture.')),
      onFullscreenChange: () => room?.resize(),
      onCycleFrame: cycleFrame,
      onOpenFrame: () => openSelectedFrame(room?.canvas ?? null),
    },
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
    if (source.initialState != null) {
      await api.setQuery(source.initialState);
    } else {
      ui.loading.hidden = true;
      rootEl.dataset.windowId = '';
      rootEl.dataset.objectCount = '0';
    }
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
    owner.dispose();
    room?.dispose();
  }, { once: true });
  return api;
}
