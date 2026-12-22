import { createPanel, createToast } from '../design/overlay.js?v=1.4.0';
import { iconMarkup } from '../design/icons.js?v=1.4.0';

let controlSequence = 0;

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
  let downloads = (Array.isArray(config.downloads) ? config.downloads : []).flatMap((item) => {
    const label = text(item?.label);
    const url = sameOriginUrl(item?.url);
    const filename = text(item?.filename);
    return label && url && filename ? [{ label, url, filename }] : [];
  });

  const toast = createToast(shell);

  const screenshotButton = buttons.screenshot ?? null;
  const downloadButton = buttons.download ?? null;
  const expandButton = buttons.expand ?? null;

  let menu = null;
  let list = null;
  if (downloadButton && groups?.left) {
    controlSequence += 1;
    const menuId = `jdv-downloads-${controlSequence}`;
    menu = createPanel({ id: menuId, label: 'Data downloads', menu: true, owner });
    list = document.createElement('ul');
    list.className = 'jdv-menu-list';
    const credit = document.createElement('p');
    credit.className = 'jdv-menu-source';
    credit.textContent = sourceCredit;
    menu.element.append(list, credit);
    groups.left.appendChild(menu.element);
    owner.bindTrigger(downloadButton, menu.registration);
  }

  function renderDownloads() {
    if (!list) return;
    list.replaceChildren();
    for (const item of downloads) {
      const entryItem = document.createElement('li');
      const link = document.createElement('a');
      link.className = 'jdv-menu-link';
      link.setAttribute('href', item.url);
      link.setAttribute('download', item.filename);
      link.textContent = item.label;
      link.addEventListener('click', (event) => {
        owner.closeIf(menu.registration, { returnFocus: false });
        if (event.defaultPrevented) {
          announce(`Download blocked: ${item.label}. Allow downloads for this site and try again.`);
        } else {
          announce(`Download requested: ${item.label}. If the browser blocked it, allow downloads and try again.`);
        }
      });
      entryItem.appendChild(link);
      list.appendChild(entryItem);
    }
  }
  renderDownloads();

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
    if (downloadButton) downloadButton.hidden = downloads.length === 0;
    if (expandButton) expandButton.hidden = !fullscreenConfigured || !roomAvailable;
    if (groups?.left) {
      const leftHidden = (!screenshotButton || screenshotButton.hidden)
        && (!downloadButton || downloadButton.hidden);
      groups.left.hidden = leftHidden;
      if (leftHidden && menu) owner.closeIf(menu.registration, { returnFocus: false });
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
      const url = sameOriginUrl(data.downloadUrl);
      const period = state?.from && state?.to ? `${state.from}-to-${state.to}`
        : currentWindow.id || currentWindow.label;
      downloads = url ? [{
        label: 'Batch data (JSON)',
        url,
        filename: `${filenamePart(screenshot?.slug)}-${filenamePart(period)}-batch-${filenamePart(data.batch?.number)}.json`,
      }] : [];
      renderDownloads();
      if (menu) owner.closeIf(menu.registration, { returnFocus: false });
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
    },
  };
}
