import { createCardDialog, createCodeBox, createPill, createToast } from '../design/overlay.js?v=1.6.0';
import { iconMarkup } from '../design/icons.js?v=1.4.0';

function text(value) {
  if (value === null || value === undefined) return '';
  return String(value).trim();
}

function sameOriginUrl(value) {
  const raw = text(value);
  if (!raw) return '';
  try {
    const url = new URL(raw, window.location.href);
    if (!['http:', 'https:'].includes(url.protocol) || url.origin !== window.location.origin) return '';
    if (url.username || url.password) return '';
    return raw;
  } catch {
    return '';
  }
}

function httpUrl(value) {
  const raw = text(value);
  if (!raw) return '';
  try {
    const url = new URL(raw, window.location.href);
    return ['http:', 'https:'].includes(url.protocol) ? raw : '';
  } catch {
    return '';
  }
}

function blobToImage(blob) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(blob);
    const image = new Image();
    image.onload = () => {
      URL.revokeObjectURL(url);
      resolve(image);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('The captured image could not be decoded.'));
    };
    image.src = url;
  });
}

function canvasToBlob(canvas) {
  return new Promise((resolve, reject) => {
    try {
      canvas.toBlob((blob) => {
        if (!blob || blob.size === 0 || blob.type !== 'image/png') {
          reject(new Error('The browser could not create a PNG.'));
        } else {
          resolve(blob);
        }
      }, 'image/png');
    } catch (error) {
      reject(error);
    }
  });
}

function filenamePart(value) {
  return text(value).replace(/[^a-zA-Z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'exhibit';
}

function timeParts(date) {
  const pad = (value) => String(value).padStart(2, '0');
  return {
    date: `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`,
    timestamp: `${date.getFullYear()}${pad(date.getMonth() + 1)}${pad(date.getDate())}-${pad(date.getHours())}${pad(date.getMinutes())}${pad(date.getSeconds())}`,
  };
}

function fittedText(context, value, maxWidth) {
  const original = text(value);
  if (context.measureText(original).width <= maxWidth) return original;
  let result = original;
  while (result && context.measureText(`${result}…`).width > maxWidth) {
    result = result.slice(0, -1);
  }
  return result ? `${result}…` : '';
}

function imageVariance(context, width, height) {
  const pixels = context.getImageData(0, 0, width, height).data;
  let count = 0;
  let sum = 0;
  let sumSquares = 0;
  for (let index = 0; index < pixels.length; index += 40) {
    const value = (pixels[index] + pixels[index + 1] + pixels[index + 2]) / 3;
    count += 1;
    sum += value;
    sumSquares += value * value;
  }
  if (!count) return 0;
  const mean = sum / count;
  return sumSquares / count - mean * mean;
}

async function copyText(value) {
  const valueText = text(value);
  if (!valueText) return false;
  try {
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      await navigator.clipboard.writeText(valueText);
      return true;
    }
  } catch { /* fall through to the legacy path */ }
  try {
    const area = document.createElement('textarea');
    area.value = valueText;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.top = '-1000px';
    document.body.appendChild(area);
    area.select();
    const copied = document.execCommand('copy');
    area.remove();
    return copied;
  } catch {
    return false;
  }
}

function aboutSize(bytes) {
  if (!Number.isFinite(bytes) || bytes <= 0) return 'size unavailable';
  if (bytes < 1024) return `about ${Math.round(bytes)} B`;
  if (bytes < 1024 * 1024) return `about ${Math.round(bytes / 1024)} KB`;
  return `about ${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function createControls({ shell, owner, groups, buttons, entry, fullscreenTarget, input, hooks }) {
  const config = input && typeof input === 'object' ? input : {};
  const screenshot = config.screenshot && typeof config.screenshot === 'object' ? config.screenshot : null;
  const screenshotConfigured = Boolean(screenshot)
    && ['slug', 'title', 'sourceCredit'].every((key) => text(screenshot[key]))
    && Boolean(httpUrl(screenshot.siteUrl));
  const sourceCredit = text(screenshot?.sourceCredit);
  const siteUrl = httpUrl(screenshot?.siteUrl);
  const captureSupported = typeof HTMLCanvasElement.prototype.toBlob === 'function'
    && 'download' in HTMLAnchorElement.prototype
    && typeof URL.createObjectURL === 'function';
  const fullscreenConfigured = config.fullscreen === true;
  const fullscreenApiAvailable = document.fullscreenEnabled === true
    && typeof fullscreenTarget.requestFullscreen === 'function'
    && typeof document.exitFullscreen === 'function';
  const expandConfig = entry?.buttons?.expand && typeof entry.buttons.expand === 'object'
    ? entry.buttons.expand
    : null;
  const downloadsConfig = config.downloads && typeof config.downloads === 'object' ? config.downloads : null;
  const belowConfig = config.below && typeof config.below === 'object' ? config.below : null;

  const toast = createToast(shell);

  const screenshotButton = buttons.screenshot ?? null;
  const downloadButton = buttons.download ?? null;
  const expandButton = buttons.expand ?? null;

  let downloadDialog = null;
  let batchDownload = null;
  let allRecords = { probed: false, json: null, csv: null };
  let allRecordsProbe = null;

  async function probeUrl(url) {
    try {
      const response = await fetch(url, { method: 'HEAD', cache: 'no-cache' });
      if (!response.ok) return null;
      const length = Number(response.headers.get('Content-Length'));
      return { url, bytes: Number.isFinite(length) && length > 0 ? length : null };
    } catch {
      return null;
    }
  }

  function probeAllRecords() {
    if (allRecordsProbe || !downloadsConfig?.allRecords) return allRecordsProbe;
    const { jsonUrl, csvUrl } = downloadsConfig.allRecords;
    allRecordsProbe = Promise.all([
      typeof jsonUrl === 'string' ? probeUrl(jsonUrl) : Promise.resolve(null),
      typeof csvUrl === 'string' ? probeUrl(csvUrl) : Promise.resolve(null),
    ]).then(([json, csv]) => {
      allRecords = { probed: true, json, csv };
      renderDownloadDialog();
      updateVisibility();
    });
    return allRecordsProbe;
  }

  function downloadItem({ name, meta, href, filename, build }) {
    const item = document.createElement('a');
    item.className = 'jdv-download-item';
    item.href = href || '#';
    if (filename) item.setAttribute('download', filename);
    const nameElement = document.createElement('span');
    nameElement.className = 'jdv-download-name';
    nameElement.textContent = name;
    const metaElement = document.createElement('span');
    metaElement.className = 'jdv-download-meta';
    metaElement.textContent = meta;
    item.append(nameElement, metaElement);
    item.addEventListener('click', (event) => {
      if (build) {
        event.preventDefault();
        const blob = build();
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename || 'exhibit-data.csv';
        link.hidden = true;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      }
      announce(`Download requested: ${filename || name}. If the browser blocked it, allow downloads and try again.`);
      owner.closeIf(downloadDialog.registration, { returnFocus: true });
    });
    return item;
  }

  function renderDownloadDialog() {
    if (!downloadDialog) return;
    const body = downloadDialog.body;
    body.replaceChildren();
    const countMeta = (count) => (Number.isInteger(count) ? ` · ${count} records` : '');
    const sections = [];
    if (batchDownload) {
      const list = document.createElement('div');
      list.className = 'jdv-download-list';
      list.appendChild(downloadItem({
        name: 'This batch — JSON',
        meta: `JSON · ${aboutSize(batchDownload.jsonBytes)}${countMeta(batchDownload.count)}`,
        href: batchDownload.href,
        filename: batchDownload.filename,
      }));
      if (batchDownload.csv) {
        list.appendChild(downloadItem({
          name: 'This batch — CSV',
          meta: `CSV · ${aboutSize(batchDownload.csv.bytes)}${countMeta(batchDownload.count)}`,
          build: () => new Blob([batchDownload.csv.text], { type: 'text/csv' }),
          filename: batchDownload.csv.filename,
        }));
      }
      sections.push(['This batch', list]);
    }
    const allConfig = downloadsConfig?.allRecords;
    if (allRecords.json || allRecords.csv) {
      const list = document.createElement('div');
      list.className = 'jdv-download-list';
      const allCount = typeof allConfig?.count === 'function' ? allConfig.count() : null;
      if (allRecords.json) {
        list.appendChild(downloadItem({
          name: 'All approved records — JSON',
          meta: `JSON · ${aboutSize(allRecords.json.bytes)}${countMeta(allCount)}`,
          href: allConfig.jsonUrl,
          filename: 'police-all-records.json',
        }));
      }
      if (allRecords.csv) {
        list.appendChild(downloadItem({
          name: 'All approved records — CSV',
          meta: `CSV · ${aboutSize(allRecords.csv.bytes)}${countMeta(allCount)}`,
          href: allConfig.csvUrl,
          filename: 'police-all-records.csv',
        }));
      }
      sections.push(['All approved records', list]);
      const citation = typeof downloadsConfig.citation === 'function' ? downloadsConfig.citation() : null;
      if (citation && text(citation.text) && httpUrl(citation.url)) {
        const line = document.createElement('p');
        line.className = 'jdv-download-citation';
        line.textContent = `Cite as: ${text(citation.text)} Source: `;
        const sourceLink = document.createElement('a');
        sourceLink.href = httpUrl(citation.url);
        sourceLink.target = '_blank';
        sourceLink.rel = 'noopener noreferrer';
        sourceLink.textContent = text(citation.url).replace(/^https?:\/\//, '');
        line.appendChild(sourceLink);
        sections[sections.length - 1].push(line);
      }
    }
    for (const [heading, ...parts] of sections) {
      const headingElement = document.createElement('h3');
      headingElement.className = 'jdv-card-heading';
      headingElement.textContent = heading;
      body.appendChild(headingElement);
      for (const part of parts) body.appendChild(part);
    }
    if (text(downloadsConfig?.credit)) {
      const credit = document.createElement('p');
      credit.className = 'jdv-download-credit';
      credit.textContent = text(downloadsConfig.credit);
      body.appendChild(credit);
    }
    if (!body.childElementCount) {
      const empty = document.createElement('p');
      empty.className = 'jdv-download-credit';
      empty.textContent = 'No downloads are available right now.';
      body.appendChild(empty);
    }
  }

  if (downloadButton && downloadsConfig) {
    downloadDialog = createCardDialog(shell, owner, { title: 'Download data' });
    owner.bindTrigger(downloadButton, downloadDialog.registration, { popup: 'dialog' });
    renderDownloadDialog();
    probeAllRecords();
  }

  let queryCaption = '';
  let fallback = false;
  let capturing = false;
  let disposed = false;
  let fullscreenFallback = false;
  let bodyOverflow = '';
  const listeners = [];
  function listen(target, type, handler, options) {
    if (!target) return;
    target.addEventListener(type, handler, options);
    listeners.push(() => target.removeEventListener(type, handler, options));
  }
  function announce(message) {
    toast.show(message);
  }

  function setExpandedIcon(active) {
    if (!expandButton || !expandConfig) return;
    const icon = active ? expandConfig.activeIcon : expandConfig.icon;
    const label = active ? expandConfig.activeLabel : expandConfig.label;
    expandButton.innerHTML = iconMarkup(icon);
    expandButton.setAttribute('aria-label', label);
    expandButton.dataset.jdvTip = label;
  }

  function updateVisibility() {
    const roomAvailable = !fallback && hooks.hasRoom();
    if (screenshotButton) {
      screenshotButton.hidden = !screenshotConfigured || !captureSupported || !roomAvailable;
    }
    if (downloadButton) downloadButton.hidden = !(batchDownload || allRecords.json || allRecords.csv);
    if (expandButton) expandButton.hidden = !fullscreenConfigured || !roomAvailable;
    if (groups?.left) {
      const leftHidden = (!screenshotButton || screenshotButton.hidden)
        && (!downloadButton || downloadButton.hidden);
      groups.left.hidden = leftHidden;
      if (leftHidden && downloadDialog) owner.closeIf(downloadDialog.registration, { returnFocus: false });
    }
  }

  let belowRow = null;
  let infoDialog = null;

  function fillInfoDialog() {
    if (!infoDialog || typeof belowConfig.info !== 'function') return;
    const info = belowConfig.info() || {};
    const body = infoDialog.body;
    body.replaceChildren();
    if (text(info.title)) {
      const title = document.createElement('h3');
      title.className = 'jdv-info-title';
      title.textContent = text(info.title);
      body.appendChild(title);
    }
    if (text(info.description)) {
      const description = document.createElement('p');
      description.className = 'jdv-info-description';
      description.textContent = text(info.description);
      body.appendChild(description);
    }
    if (text(info.interaction)) {
      const interaction = document.createElement('p');
      interaction.className = 'jdv-info-interaction';
      interaction.textContent = text(info.interaction);
      body.appendChild(interaction);
    }
    if (info.source && text(info.source.name) && httpUrl(info.source.url)) {
      const source = document.createElement('p');
      source.className = 'jdv-info-source';
      source.textContent = 'Source: ';
      const link = document.createElement('a');
      link.href = httpUrl(info.source.url);
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      link.textContent = text(info.source.name);
      source.appendChild(link);
      body.appendChild(source);
    }
    if (text(info.credit)) {
      const credit = document.createElement('p');
      credit.className = 'jdv-info-credit';
      credit.textContent = text(info.credit);
      body.appendChild(credit);
    }
    if (Array.isArray(info.dates) && info.dates.length) {
      const dates = document.createElement('dl');
      dates.className = 'jdv-info-dates';
      for (const entry of info.dates) {
        if (!text(entry?.label) || !text(entry?.value)) continue;
        const term = document.createElement('dt');
        term.textContent = text(entry.label);
        const value = document.createElement('dd');
        value.textContent = text(entry.value);
        dates.append(term, value);
      }
      if (dates.childElementCount) body.appendChild(dates);
    }
  }

  if (belowConfig && entry?.below && shell.parentElement) {
    belowRow = document.createElement('div');
    belowRow.className = 'jdv-below-row';
    const embedButton = createPill({ label: 'EMBED', icon: 'code' });
    embedButton.setAttribute('aria-label', 'Copy embed code');
    const linkButton = createPill({ label: 'Copy page link', icon: 'link' });
    const codeBox = createCodeBox({ value: belowConfig.embedCode ? belowConfig.embedCode() : '' });
    const infoButton = createPill({ label: 'Info card', icon: 'external-link' });
    belowRow.append(embedButton, linkButton, codeBox.element, infoButton);
    shell.parentElement.appendChild(belowRow);

    embedButton.addEventListener('click', async () => {
      const code = belowConfig.embedCode ? text(belowConfig.embedCode()) : '';
      if (!code) return;
      codeBox.value = code;
      const copied = await copyText(code);
      announce(copied
        ? 'Embed code copied. Paste it into your page.'
        : 'Copy failed. Select the code in the box and copy it manually.');
    });
    linkButton.addEventListener('click', async () => {
      const url = belowConfig.pageLink ? text(belowConfig.pageLink()) : '';
      if (!url) return;
      const copied = await copyText(url);
      announce(copied
        ? 'Page link copied, with the current filters and sort.'
        : 'Copy failed. Copy the address from the address bar.');
    });
    if (typeof belowConfig.info === 'function') {
      infoDialog = createCardDialog(shell, owner, { title: 'About this exhibit' });
      owner.bindTrigger(infoButton, infoDialog.registration, { popup: 'dialog' });
      fillInfoDialog();
    }
  }

  async function capture() {
    if (!screenshotConfigured || !captureSupported || fallback || !hooks.hasRoom()) {
      throw new Error('Screenshot capture is not available in this view.');
    }
    const currentWindow = hooks.getWindow();
    if (!currentWindow) throw new Error('Screenshot capture needs a loaded time window.');
    announce('Capturing screenshot…');
    try {
      const rawBlob = await hooks.capture();
      const image = await blobToImage(rawBlob);
      const scale = Math.min(1, 2400 / image.naturalWidth);
      const width = Math.max(1, Math.round(image.naturalWidth * scale));
      const imageHeight = Math.max(1, Math.round(image.naturalHeight * scale));
      const output = document.createElement('canvas');
      const fontSize = Math.max(12, Math.min(20, Math.round(width / 60)));
      const lineHeight = Math.round(fontSize * 1.4);
      const padding = Math.round(fontSize * 0.8);
      output.width = width;
      output.height = imageHeight + lineHeight * 5 + padding * 2;
      const context = output.getContext('2d');
      if (!context) throw new Error('The screenshot canvas is unavailable.');
      context.drawImage(image, 0, 0, width, imageHeight);
      if (imageVariance(context, width, imageHeight) <= 1) {
        throw new Error('The captured room was blank.');
      }

      const now = new Date();
      const parts = timeParts(now);
      context.fillStyle = '#0c0f14';
      context.fillRect(0, imageHeight, width, output.height - imageHeight);
      context.fillStyle = '#eef1f5';
      context.font = `${fontSize}px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
      context.textBaseline = 'alphabetic';
      const lines = [
        text(screenshot.title),
        queryCaption || text(currentWindow.label),
        sourceCredit,
        siteUrl,
        `Captured ${parts.date}`,
      ];
      let y = imageHeight + padding + fontSize;
      for (const line of lines) {
        context.fillText(fittedText(context, line, width - padding * 2), padding, y);
        y += lineHeight;
      }
      const blob = await canvasToBlob(output);
      blob.jdvFilename = `${filenamePart(screenshot.slug)}-${filenamePart(currentWindow.id)}-${parts.timestamp}.png`;
      announce('Screenshot ready.');
      return blob;
    } catch (error) {
      announce(`Screenshot failed: ${error.message} No file was saved.`);
      throw error;
    }
  }

  async function requestScreenshot() {
    if (capturing || !screenshotButton) return;
    capturing = true;
    screenshotButton.disabled = true;
    screenshotButton.setAttribute('aria-busy', 'true');
    let captured = false;
    try {
      const blob = await capture();
      captured = true;
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = blob.jdvFilename;
      link.hidden = true;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      announce(`Screenshot download requested: ${blob.jdvFilename}. If the browser blocked it, allow downloads and try again.`);
    } catch (error) {
      if (captured) announce(`Screenshot download failed: ${error.message} No file was saved.`);
      // capture() already reported its own failure in the shared status toast.
    } finally {
      capturing = false;
      screenshotButton.disabled = false;
      screenshotButton.removeAttribute('aria-busy');
    }
  }

  function syncFullscreenState() {
    const active = fullscreenFallback || document.fullscreenElement === fullscreenTarget;
    fullscreenTarget.classList.toggle('jdv-fullscreen-active', active);
    if (expandButton) {
      expandButton.setAttribute('aria-expanded', String(active));
      setExpandedIcon(active);
    }
    hooks.onFullscreenChange();
  }

  function enterFullscreenFallback() {
    if (fullscreenFallback) return;
    fullscreenFallback = true;
    bodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    fullscreenTarget.classList.add('jdv-fullscreen-fallback');
    syncFullscreenState();
    announce('Expanded view entered.');
  }

  function exitFullscreenFallback() {
    if (!fullscreenFallback) return;
    fullscreenFallback = false;
    fullscreenTarget.classList.remove('jdv-fullscreen-fallback');
    document.body.style.overflow = bodyOverflow;
    syncFullscreenState();
    announce('Expanded view exited.');
  }

  async function toggleFullscreen() {
    if (fullscreenFallback) {
      exitFullscreenFallback();
      return;
    }
    try {
      if (document.fullscreenElement === fullscreenTarget) {
        await document.exitFullscreen();
        syncFullscreenState();
      } else if (fullscreenApiAvailable) {
        try {
          await fullscreenTarget.requestFullscreen();
          syncFullscreenState();
        } catch {
          enterFullscreenFallback();
        }
      } else {
        enterFullscreenFallback();
      }
    } catch (error) {
      announce(`Fullscreen failed: ${error.message}`);
    }
  }

  listen(document, 'fullscreenchange', () => {
    if (fullscreenFallback) return;
    const active = document.fullscreenElement === fullscreenTarget;
    syncFullscreenState();
    announce(active ? 'Fullscreen entered.' : 'Fullscreen exited.');
  });
  listen(document, 'keydown', (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented) return;
    if (fullscreenFallback) {
      event.preventDefault();
      exitFullscreenFallback();
    } else if (document.fullscreenElement === fullscreenTarget) {
      event.preventDefault();
      document.exitFullscreen()
        .then(syncFullscreenState)
        .catch((error) => announce(`Fullscreen failed: ${error.message}`));
    }
  });

  if (hooks.canvas) {
    listen(hooks.canvas, 'keydown', (event) => {
      if (event.key === ']' || event.key === 'PageDown') {
        event.preventDefault();
        const name = hooks.onCycleFrame(1);
        if (name) announce(`Selected frame: ${name}`);
      } else if (event.key === '[' || event.key === 'PageUp') {
        event.preventDefault();
        const name = hooks.onCycleFrame(-1);
        if (name) announce(`Selected frame: ${name}`);
      } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        hooks.onOpenFrame();
      }
    });
  }

  syncFullscreenState();
  updateVisibility();
  return {
    announce,
    capture,
    requestScreenshot,
    toggleFullscreen,
    setQuery(data, currentWindow, state) {
      queryCaption = text(data.captionText);
      batchDownload = null;
      const href = sameOriginUrl(data.downloadUrl);
      const csv = data.csv && typeof data.csv === 'object' && typeof data.csv.text === 'string'
        && typeof data.csv.filename === 'string'
        ? {
          text: data.csv.text,
          filename: data.csv.filename,
          bytes: Number.isFinite(data.csv.bytes) && data.csv.bytes > 0 ? data.csv.bytes : data.csv.text.length,
        }
        : null;
      if (href && Array.isArray(data.records)) {
        const period = state?.from && state?.to ? `${state.from}-to-${state.to}`
          : currentWindow.id || currentWindow.label;
        let jsonBytes = 0;
        try {
          jsonBytes = JSON.stringify(data).length;
        } catch {
          jsonBytes = 0;
        }
        batchDownload = {
          href,
          filename: `${filenamePart(screenshot?.slug)}-${filenamePart(period)}-batch-${filenamePart(data.batch?.number)}.json`,
          jsonBytes,
          count: data.records.length,
          csv,
        };
      }
      renderDownloadDialog();
      updateVisibility();
    },
    setFallback(value) {
      fallback = Boolean(value);
      updateVisibility();
    },
    getState() {
      updateVisibility();
      return {
        screenshot: Boolean(screenshotButton && !screenshotButton.hidden),
        download: Boolean(downloadButton && !downloadButton.hidden),
        fullscreen: Boolean(expandButton && !expandButton.hidden),
      };
    },
    dispose() {
      if (disposed) return;
      disposed = true;
      for (const remove of listeners) remove();
      if (fullscreenFallback) document.body.style.overflow = bodyOverflow;
      fullscreenTarget.classList.remove('jdv-fullscreen-fallback', 'jdv-fullscreen-active');
      belowRow?.remove();
    },
  };
}
