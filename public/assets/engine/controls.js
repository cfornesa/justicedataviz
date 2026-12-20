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

function makeButton(label) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'jdv-control-button jdv-action-button';
  button.textContent = label;
  button.setAttribute('aria-label', label);
  return button;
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

export function createControls(hud, fullscreenTarget, input, hooks) {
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
  const fullscreenSupported = config.fullscreen === true
    && document.fullscreenEnabled === true
    && typeof fullscreenTarget.requestFullscreen === 'function'
    && typeof document.exitFullscreen === 'function';
  let downloads = (Array.isArray(config.downloads) ? config.downloads : []).flatMap((item) => {
    const label = text(item?.label);
    const url = sameOriginUrl(item?.url);
    const filename = text(item?.filename);
    return label && url && filename ? [{ label, url, filename }] : [];
  });

  const toolbar = document.createElement('div');
  toolbar.className = 'jdv-action-bar';
  toolbar.setAttribute('role', 'toolbar');
  toolbar.setAttribute('aria-label', 'Exhibit actions');

  const status = document.createElement('p');
  status.className = 'jdv-action-status';
  status.setAttribute('role', 'status');
  status.setAttribute('aria-live', 'polite');
  status.setAttribute('aria-atomic', 'true');
  hud.prepend(toolbar, status);

  const screenshotButton = makeButton('Screenshot');
  toolbar.appendChild(screenshotButton);

  const downloadWrap = document.createElement('div');
  downloadWrap.className = 'jdv-download';
  const downloadButton = makeButton('Download');
  downloadButton.setAttribute('aria-haspopup', 'true');
  downloadButton.setAttribute('aria-expanded', 'false');
  controlSequence += 1;
  const menuId = `jdv-downloads-${controlSequence}`;
  downloadButton.setAttribute('aria-controls', menuId);
  const menu = document.createElement('div');
  menu.id = menuId;
  menu.className = 'jdv-download-menu';
  menu.setAttribute('role', 'region');
  menu.setAttribute('aria-label', 'Data downloads');
  menu.hidden = true;
  const list = document.createElement('ul');
  list.className = 'jdv-download-list';
  function renderDownloads() {
    list.replaceChildren();
    for (const item of downloads) {
      const entry = document.createElement('li');
      const link = document.createElement('a');
      link.className = 'jdv-download-link';
      link.setAttribute('href', item.url);
      link.setAttribute('download', item.filename);
      link.textContent = item.label;
      link.addEventListener('click', (event) => {
        closeMenu(false);
        if (event.defaultPrevented) {
          announce(`Download blocked: ${item.label}. Allow downloads for this site and try again.`);
        } else {
          announce(`Download requested: ${item.label}. If the browser blocked it, allow downloads and try again.`);
        }
      });
      entry.appendChild(link);
      list.appendChild(entry);
    }
  }
  renderDownloads();
  const credit = document.createElement('p');
  credit.className = 'jdv-download-source';
  credit.textContent = sourceCredit;
  menu.append(list, credit);
  downloadWrap.append(downloadButton, menu);
  toolbar.appendChild(downloadWrap);

  const fullscreenButton = makeButton('Fullscreen');
  fullscreenButton.setAttribute('aria-expanded', 'false');
  toolbar.appendChild(fullscreenButton);

  let queryCaption = '';
  let fallback = false;
  let capturing = false;
  let disposed = false;
  const listeners = [];
  function listen(target, type, handler, options) {
    target.addEventListener(type, handler, options);
    listeners.push(() => target.removeEventListener(type, handler, options));
  }
  function announce(message) {
    status.textContent = text(message);
  }
  function closeMenu(returnFocus) {
    if (menu.hidden) return;
    menu.hidden = true;
    downloadButton.setAttribute('aria-expanded', 'false');
    if (returnFocus) downloadButton.focus({ preventScroll: true });
  }
  function updateVisibility() {
    const roomAvailable = !fallback && hooks.hasRoom();
    screenshotButton.hidden = !screenshotConfigured || !captureSupported || !roomAvailable;
    downloadWrap.hidden = downloads.length === 0;
    fullscreenButton.hidden = !fullscreenSupported || !roomAvailable;
    toolbar.hidden = screenshotButton.hidden && downloadWrap.hidden && fullscreenButton.hidden;
    if (toolbar.hidden) closeMenu(false);
  }

  listen(downloadButton, 'click', () => {
    if (!menu.hidden) {
      closeMenu(false);
      return;
    }
    menu.hidden = false;
    downloadButton.setAttribute('aria-expanded', 'true');
  });
  listen(document, 'keydown', (event) => {
    if (event.key === 'Escape' && !menu.hidden) {
      event.preventDefault();
      closeMenu(true);
    }
  });
  listen(document, 'pointerdown', (event) => {
    if (!menu.hidden && !downloadWrap.contains(event.target)) closeMenu(false);
  });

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

  listen(screenshotButton, 'click', async () => {
    if (capturing) return;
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
      // capture() already reported its own failure in the shared status line.
    } finally {
      capturing = false;
      screenshotButton.disabled = false;
      screenshotButton.removeAttribute('aria-busy');
    }
  });

  listen(fullscreenButton, 'click', async () => {
    try {
      if (document.fullscreenElement === fullscreenTarget) {
        await document.exitFullscreen();
      } else {
        await fullscreenTarget.requestFullscreen();
      }
    } catch (error) {
      announce(`Fullscreen failed: ${error.message}`);
    }
  });
  listen(document, 'fullscreenchange', () => {
    const active = document.fullscreenElement === fullscreenTarget;
    fullscreenButton.setAttribute('aria-expanded', String(active));
    hooks.onFullscreenChange();
    announce(active ? 'Fullscreen entered.' : 'Fullscreen exited.');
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

  updateVisibility();
  return {
    announce,
    capture,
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
      closeMenu(false);
      updateVisibility();
    },
    setFallback(value) {
      fallback = Boolean(value);
      updateVisibility();
    },
    getState() {
      updateVisibility();
      return {
        screenshot: !screenshotButton.hidden,
        download: !downloadWrap.hidden,
        fullscreen: !fullscreenButton.hidden,
      };
    },
    dispose() {
      if (disposed) return;
      disposed = true;
      for (const remove of listeners) remove();
    },
  };
}
