const IMAGE_TIMEOUT_MS = 8000;

// Default profile images: one flat, neutral silhouette per recorded variant, chosen
// only by the adapter's defaultProfile hook (never from the name). The three source
// images are cached once per page, not one per record; each frame that needs one
// composes the cached silhouette and the name on a single canvas.
const PROFILE_IMAGES = {
  male: '/assets/img/profile/male.svg',
  female: '/assets/img/profile/female.svg',
  unidentified: '/assets/img/profile/unidentified.svg',
};

const profileAssetCache = new Map();

function safeHttpUrl(raw) {
  if (typeof raw !== 'string' || raw.trim() === '') return '';
  try {
    const url = new URL(raw.trim());
    return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
  } catch {
    return '';
  }
}

function text(value) {
  if (value === null || value === undefined) return '';
  return String(value).trim();
}

function profileVariant(builder, record) {
  if (typeof builder.defaultProfile !== 'function') return '';
  const value = text(builder.defaultProfile(record)).toLowerCase();
  return value === 'male' || value === 'female' ? value : 'unidentified';
}

// Loads one of the three profile SVGs once; every later frame reuses the cached image.
function profileAsset(variant) {
  if (!profileAssetCache.has(variant)) {
    profileAssetCache.set(variant, new Promise((resolve) => {
      const image = new Image();
      let settled = false;
      let timer = 0;
      function finish(loaded) {
        if (settled) return;
        settled = true;
        window.clearTimeout(timer);
        image.onload = null;
        image.onerror = null;
        resolve(loaded ? image : null);
      }
      image.onload = () => finish(true);
      image.onerror = () => finish(false);
      timer = window.setTimeout(() => finish(false), IMAGE_TIMEOUT_MS);
      image.decoding = 'async';
      image.src = PROFILE_IMAGES[variant];
    }));
  }
  return profileAssetCache.get(variant);
}

function wrapLines(context, value, maxWidth, maxLines = 5) {
  const words = String(value).split(/\s+/).filter(Boolean);
  const lines = [];
  let line = '';
  for (const word of words) {
    const candidate = line ? `${line} ${word}` : word;
    if (line && context.measureText(candidate).width > maxWidth) {
      lines.push(line);
      line = word;
      if (lines.length >= maxLines - 1) break;
    } else {
      line = candidate;
    }
  }
  if (line && lines.length < maxLines) lines.push(line);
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

// Frame texture for a record with no published photo: the cached silhouette and
// the name, composed on one canvas, with the name under the image.
function makeProfileTexture(THREE, image, name) {
  if (!image) return makeNameTexture(THREE, name);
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
  const scale = Math.min(330 / image.naturalWidth, 330 / image.naturalHeight);
  if (Number.isFinite(scale) && scale > 0) {
    const width = image.naturalWidth * scale;
    const height = image.naturalHeight * scale;
    context.drawImage(image, (canvas.width - width) / 2, 60 + (330 - height) / 2, width, height);
  }
  context.fillStyle = '#eef1f5';
  context.font = '700 34px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  const lines = wrapLines(context, name, canvas.width - 104, 3);
  let y = 452;
  for (const line of lines) {
    context.fillText(line, 52, y);
    y += 44;
  }
  const texture = new THREE.CanvasTexture(canvas);
  texture.colorSpace = THREE.SRGBColorSpace;
  return texture;
}

export { PROFILE_IMAGES };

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

  // No published photo: the default image for this record's recorded variant,
  // with the name under it. The silhouette itself is one of three cached images.
  async function useDefault(entry) {
    if (entry.texture || disposed) return;
    const variant = profileVariant(builder, entry.record);
    if (!variant) {
      if (!entry.texture && !disposed) assignTexture(entry, makeNameTexture(THREE, text(builder.name(entry.record))));
      return;
    }
    const image = await profileAsset(variant);
    if (disposed || entry.texture) return;
    assignTexture(entry, image
      ? makeProfileTexture(THREE, image, text(builder.name(entry.record)))
      : makeNameTexture(THREE, text(builder.name(entry.record))));
  }

  function ensure(index) {
    const entry = entries[index];
    if (!entry || disposed) return Promise.resolve(null);
    if (entry.promise) return entry.promise;

    const url = safeHttpUrl(builder.photoUrl(entry.record));
    if (!url) {
      entry.promise = useDefault(entry);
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
          else useDefault(entry);
          resolve(image);
        } else {
          stats.imagesFailed += 1;
          useDefault(entry);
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
