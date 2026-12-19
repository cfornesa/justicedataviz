const IMAGE_TIMEOUT_MS = 8000;

function safeHttpUrl(raw) {
  if (typeof raw !== 'string' || raw.trim() === '') return '';
  try {
    const url = new URL(raw.trim());
    return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
  } catch {
    return '';
  }
}

function wrapLines(context, value, maxWidth) {
  const words = String(value).split(/\s+/).filter(Boolean);
  const lines = [];
  let line = '';
  for (const word of words) {
    const candidate = line ? `${line} ${word}` : word;
    if (line && context.measureText(candidate).width > maxWidth) {
      lines.push(line);
      line = word;
      if (lines.length === 4) break;
    } else {
      line = candidate;
    }
  }
  if (line && lines.length < 5) lines.push(line);
  return lines;
}

function makePhotoTexture(THREE, image) {
  try {
    const scale = Math.min(1, 512 / image.naturalWidth, 640 / image.naturalHeight);
    if (!Number.isFinite(scale) || scale <= 0) return null;
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    const context = canvas.getContext('2d');
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    context.getImageData(0, 0, 1, 1);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
  } catch {
    return null;
  }
}

function makeNameTexture(THREE, name) {
  const canvas = document.createElement('canvas');
  canvas.width = 512;
  canvas.height = 640;
  const context = canvas.getContext('2d');
  context.fillStyle = '#111923';
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.strokeStyle = '#64748b';
  context.lineWidth = 5;
  context.strokeRect(24, 24, canvas.width - 48, canvas.height - 48);
  context.fillStyle = '#e05a47';
  context.fillRect(52, 72, 72, 6);
  context.fillStyle = '#eef1f5';
  context.font = '700 40px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  const lines = wrapLines(context, name, canvas.width - 104);
  let y = 220;
  for (const line of lines) {
    context.fillText(line, 52, y);
    y += 52;
  }
  const texture = new THREE.CanvasTexture(canvas);
  texture.colorSpace = THREE.SRGBColorSpace;
  return texture;
}

export function createTextureManager(THREE, frames, builder) {
  let disposed = false;
  const stats = { imagesRequested: 0, imagesLoaded: 0, imagesFailed: 0 };
  const entries = frames.map((frame) => ({
    frame,
    material: frame.face.material,
    record: frame.record,
    texture: null,
    image: null,
    promise: null,
    timer: null,
    settle: null,
  }));

  function assignTexture(entry, texture) {
    entry.texture = texture;
    entry.material.map = texture;
    entry.material.color.set(0xffffff);
    entry.material.needsUpdate = true;
  }

  function useName(entry) {
    if (!entry.texture && !disposed) {
      const name = String(builder.name(entry.record) || 'Name withheld').trim();
      assignTexture(entry, makeNameTexture(THREE, name || 'Name withheld'));
    }
  }

  function ensure(index) {
    const entry = entries[index];
    if (!entry || disposed) return Promise.resolve(null);
    if (entry.promise) return entry.promise;

    const url = safeHttpUrl(builder.photoUrl(entry.record));
    if (!url) {
      useName(entry);
      entry.promise = Promise.resolve(null);
      return entry.promise;
    }

    stats.imagesRequested += 1;
    entry.promise = new Promise((resolve) => {
      const image = new Image();
      let settled = false;
      entry.settle = resolve;
      entry.image = image;
      image.crossOrigin = 'anonymous';
      image.referrerPolicy = 'no-referrer';
      image.decoding = 'async';

      function finish(loaded) {
        if (settled || disposed) return;
        settled = true;
        window.clearTimeout(entry.timer);
        entry.timer = null;
        image.onload = null;
        image.onerror = null;
        entry.settle = null;
        if (loaded) {
          stats.imagesLoaded += 1;
          const texture = makePhotoTexture(THREE, image);
          if (texture) assignTexture(entry, texture);
          else useName(entry);
          resolve(image);
        } else {
          stats.imagesFailed += 1;
          useName(entry);
          resolve(null);
        }
      }

      image.onload = () => finish(true);
      image.onerror = () => finish(false);
      entry.timer = window.setTimeout(() => finish(false), IMAGE_TIMEOUT_MS);
      image.src = url;
    });
    return entry.promise;
  }

  // Plaque photo: a plain image with no crossOrigin, so it shows whatever the host's CORS
  // headers. It is separate from the frame texture and is not counted in the frame stats.
  function loadPlaqueImage(index) {
    const entry = entries[index];
    if (!entry || disposed) return Promise.resolve(null);
    const url = safeHttpUrl(builder.photoUrl(entry.record));
    if (!url) return Promise.resolve(null);
    return new Promise((resolve) => {
      const image = new Image();
      const timer = window.setTimeout(() => finish(false), IMAGE_TIMEOUT_MS);
      function finish(loaded) {
        window.clearTimeout(timer);
        image.onload = null;
        image.onerror = null;
        resolve(loaded ? image : null);
      }
      image.onload = () => finish(true);
      image.onerror = () => finish(false);
      image.referrerPolicy = 'no-referrer';
      image.decoding = 'async';
      image.src = url;
    });
  }

  return {
    ensure,
    loadPlaqueImage,
    getStats() {
      return { ...stats };
    },
    dispose() {
      if (disposed) return;
      disposed = true;
      for (const entry of entries) {
        window.clearTimeout(entry.timer);
        const image = entry.image;
        if (image) {
          image.onload = null;
          image.onerror = null;
        }
        if (entry.settle) entry.settle(null);
        entry.settle = null;
        if (entry.texture) entry.texture.dispose();
      }
    },
  };
}
