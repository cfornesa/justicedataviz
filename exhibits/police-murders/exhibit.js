import * as THREE from 'https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js';

const root = document.getElementById('exhibit-root');
const stage = document.getElementById('pm-stage');
const countEl = document.getElementById('pm-count');
const windowEl = document.getElementById('pm-window');
const fallbackEl = document.getElementById('pm-fallback');
const fallbackListEl = document.getElementById('pm-fallback-list');
const plaqueEl = document.getElementById('pm-plaque');
const plaqueNameEl = document.getElementById('pm-plaque-name');
const plaqueFieldsEl = document.getElementById('pm-plaque-fields');
const plaqueLinkWrapEl = document.getElementById('pm-plaque-link-wrap');
const plaqueLinkEl = document.getElementById('pm-plaque-link');
const plaqueCloseEl = document.getElementById('pm-plaque-close');

function safeHttpUrl(raw) {
  if (typeof raw !== 'string') return '';
  const trimmed = raw.trim();
  if (!trimmed) return '';
  try {
    const parsed = new URL(trimmed);
    return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : '';
  } catch {
    return '';
  }
}

function renderFallbackList(records, message) {
  if (stage) stage.hidden = true;
  if (fallbackEl) fallbackEl.hidden = false;
  if (message) {
    const note = fallbackEl.querySelector('.pm-fallback-note');
    if (note) note.textContent = message;
  }
  fallbackListEl.textContent = '';
  for (const rec of records) {
    const li = document.createElement('li');
    li.className = 'pm-fallback-item';
    const title = document.createElement('strong');
    title.textContent = rec.name || 'Name withheld';
    li.appendChild(title);
    const meta = document.createElement('div');
    const parts = [rec.date, [rec.city, rec.state].filter(Boolean).join(', ')].filter(Boolean);
    meta.textContent = parts.join(' · ');
    li.appendChild(meta);
    fallbackListEl.appendChild(li);
  }
}

function openPlaque(rec) {
  plaqueNameEl.textContent = rec.name || 'Name withheld';
  plaqueFieldsEl.textContent = '';

  const rows = [
    ['Date of incident', rec.date],
    ['Location', [rec.city, rec.state].filter(Boolean).join(', ')],
    ['Age', rec.age],
    ['Race', rec.race],
    ['Gender', rec.gender],
    ['Officers involved', rec.officers],
  ];

  for (const [label, value] of rows) {
    if (!value || String(value).trim() === '') continue;
    const dt = document.createElement('dt');
    dt.textContent = label;
    const dd = document.createElement('dd');
    dd.textContent = String(value);
    plaqueFieldsEl.append(dt, dd);
  }

  const articleHref = safeHttpUrl(rec.article_url);
  if (articleHref) {
    plaqueLinkEl.href = articleHref;
    plaqueLinkWrapEl.hidden = false;
  } else {
    plaqueLinkWrapEl.hidden = true;
  }

  plaqueEl.hidden = false;
}

if (plaqueCloseEl) {
  plaqueCloseEl.addEventListener('click', () => {
    plaqueEl.hidden = true;
  });
}

function wrapTextLines(ctx, text, maxWidth, maxLines) {
  const words = String(text || '').split(/\s+/).filter(Boolean);
  const lines = [];
  let current = '';
  for (const word of words) {
    const test = current ? `${current} ${word}` : word;
    if (ctx.measureText(test).width > maxWidth && current) {
      lines.push(current);
      current = word;
      if (lines.length === maxLines - 1) break;
    } else {
      current = test;
    }
  }
  if (current) lines.push(current);
  return lines.slice(0, maxLines);
}

function makeFrameTexture(rec, index) {
  const canvas = document.createElement('canvas');
  canvas.width = 512;
  canvas.height = 640;
  const ctx = canvas.getContext('2d');

  // Quiet memorial slate card
  const grad = ctx.createLinearGradient(0, 0, 0, canvas.height);
  grad.addColorStop(0, '#1c2433');
  grad.addColorStop(1, '#10151f');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  // Subtle inner border
  ctx.strokeStyle = 'rgba(238, 241, 245, 0.28)';
  ctx.lineWidth = 6;
  ctx.strokeRect(20, 20, canvas.width - 40, canvas.height - 40);

  // Accent bar
  ctx.fillStyle = '#e05a47';
  ctx.fillRect(52, 64, 72, 6);

  // Record index
  ctx.fillStyle = '#9aa5b5';
  ctx.font = '600 22px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  ctx.fillText(`#${String(index + 1).padStart(2, '0')}`, 52, 114);

  // Victim name
  ctx.fillStyle = '#eef1f5';
  ctx.font = '700 40px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  const nameLines = wrapTextLines(ctx, rec.name || 'Name withheld', canvas.width - 104, 4);
  let y = 210;
  for (const line of nameLines) {
    ctx.fillText(line, 52, y);
    y += 50;
  }

  // Location and date
  const loc = [rec.city, rec.state].filter(Boolean).join(', ');
  ctx.fillStyle = '#cfd6e2';
  ctx.font = '500 26px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
  if (loc) ctx.fillText(loc, 52, canvas.height - 132);

  ctx.fillStyle = '#9aa5b5';
  ctx.font = '500 24px ui-monospace, SFMono-Regular, Menlo, monospace';
  if (rec.date) ctx.fillText(rec.date, 52, canvas.height - 86);

  const texture = new THREE.CanvasTexture(canvas);
  texture.colorSpace = THREE.SRGBColorSpace;
  texture.needsUpdate = true;
  return texture;
}

async function init() {
  const dataPath = root?.dataset.dataPath || '/data/police-latest-week.json';
  let records;
  try {
    const res = await fetch(dataPath, { cache: 'no-cache' });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    records = await res.json();
    if (!Array.isArray(records)) {
      throw new Error('Data file is not a JSON array');
    }
  } catch (err) {
    countEl.textContent = 'Data unavailable';
    renderFallbackList([], `Unable to load data file (${err.message}).`);
    window.__JDV_FIT_TEST__ = { recordCount: 0, meshCount: 0, rendered: false, error: err.message };
    return;
  }

  countEl.textContent = `${records.length} ${records.length === 1 ? 'record' : 'records'}`;

  const dates = records.map((r) => r.date).filter(Boolean).sort();
  if (dates.length > 0) {
    windowEl.textContent = `Week: ${dates[0]} to ${dates[dates.length - 1]}`;
  }

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'default' });
  } catch {
    renderFallbackList(records, 'WebGL is unavailable on this device. Showing plain record list:');
    window.__JDV_FIT_TEST__ = { recordCount: records.length, meshCount: 0, rendered: false, fallback: true };
    return;
  }

  const width = stage.clientWidth || window.innerWidth;
  const height = stage.clientHeight || Math.max(360, window.innerHeight * 0.6);
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setSize(width, height);
  stage.appendChild(renderer.domElement);

  const scene = new THREE.Scene();
  scene.background = new THREE.Color('#0c1017');
  scene.fog = new THREE.Fog('#0c1017', 16, 40);

  const camera = new THREE.PerspectiveCamera(50, width / Math.max(height, 1), 0.1, 100);

  // Subtle floor grid for spatial grounding
  const grid = new THREE.GridHelper(32, 32, 0x2c3647, 0x18202c);
  grid.position.y = -1.6;
  scene.add(grid);

  const ambient = new THREE.AmbientLight(0xffffff, 0.9);
  scene.add(ambient);
  const keyLight = new THREE.DirectionalLight(0xf6efe6, 1.0);
  keyLight.position.set(4, 10, 8);
  scene.add(keyLight);

  // Arrange one framed card per record in a two-tier gentle semicircular gallery
  const frames = [];
  const total = records.length;
  const frameGeo = new THREE.BoxGeometry(1.5, 1.88, 0.08);
  const borderMat = new THREE.MeshStandardMaterial({ color: 0x2e3748, roughness: 0.7, metalness: 0.15 });
  const radius = Math.max(6.2, Math.min(11, total * 0.34));
  const arcSpan = Math.min(Math.PI * 1.15, Math.max(Math.PI * 0.6, total * 0.13));

  records.forEach((rec, i) => {
    const t = total === 1 ? 0.5 : i / (total - 1);
    const angle = -arcSpan / 2 + t * arcSpan;
    const x = Math.sin(angle) * radius;
    const z = -Math.cos(angle) * radius + radius * 0.25;
    const rowOffset = total > 10 ? (i % 2 === 0 ? 1.05 : -0.75) : 0.15;

    const tex = makeFrameTexture(rec, i);
    const faceMat = new THREE.MeshBasicMaterial({ map: tex });
    const materials = [borderMat, borderMat, borderMat, borderMat, faceMat, borderMat];

    const mesh = new THREE.Mesh(frameGeo, materials);
    mesh.position.set(x, rowOffset, z);
    mesh.lookAt(0, rowOffset * 0.4, radius * 0.35);
    mesh.userData = { record: rec, index: i };
    scene.add(mesh);
    frames.push(mesh);
  });

  // Orbit camera controls (pointer/touch drag + scroll zoom)
  const target = new THREE.Vector3(0, 0.15, -radius * 0.45);
  let yaw = 0;
  let pitch = 0.08;
  let distance = width < 600 ? radius * 1.95 : radius * 1.38;

  function updateCamera() {
    distance = Math.max(3.5, Math.min(28, distance));
    pitch = Math.max(-0.55, Math.min(0.65, pitch));
    const cx = target.x + Math.sin(yaw) * Math.cos(pitch) * distance;
    const cy = target.y + Math.sin(pitch) * distance;
    const cz = target.z + Math.cos(yaw) * Math.cos(pitch) * distance;
    camera.position.set(cx, cy, cz);
    camera.lookAt(target);
  }
  updateCamera();

  const raycaster = new THREE.Raycaster();
  const pointer = new THREE.Vector2();
  let isDragging = false;
  let moved = false;
  let startX = 0;
  let startY = 0;
  let lastX = 0;
  let lastY = 0;
  let selectedMesh = null;

  function pickAtClientPos(clientX, clientY) {
    const rect = renderer.domElement.getBoundingClientRect();
    pointer.x = ((clientX - rect.left) / rect.width) * 2 - 1;
    pointer.y = -((clientY - rect.top) / rect.height) * 2 + 1;
    raycaster.setFromCamera(pointer, camera);
    const hits = raycaster.intersectObjects(frames, false);
    if (hits.length > 0) {
      const hitMesh = hits[0].object;
      if (selectedMesh && selectedMesh !== hitMesh) {
        selectedMesh.scale.setScalar(1);
      }
      selectedMesh = hitMesh;
      selectedMesh.scale.setScalar(1.08);
      openPlaque(hitMesh.userData.record);
    }
  }

  renderer.domElement.addEventListener('pointerdown', (e) => {
    isDragging = true;
    moved = false;
    startX = lastX = e.clientX;
    startY = lastY = e.clientY;
    renderer.domElement.setPointerCapture(e.pointerId);
  });

  renderer.domElement.addEventListener('pointermove', (e) => {
    if (!isDragging) return;
    const dx = e.clientX - lastX;
    const dy = e.clientY - lastY;
    lastX = e.clientX;
    lastY = e.clientY;
    if (Math.hypot(e.clientX - startX, e.clientY - startY) > 6) {
      moved = true;
    }
    yaw -= dx * 0.0055;
    pitch += dy * 0.0045;
    updateCamera();
  });

  renderer.domElement.addEventListener('pointerup', (e) => {
    if (!isDragging) return;
    isDragging = false;
    if (!moved) {
      pickAtClientPos(e.clientX, e.clientY);
    }
  });

  renderer.domElement.addEventListener('pointercancel', () => {
    isDragging = false;
  });

  renderer.domElement.addEventListener(
    'wheel',
    (e) => {
      e.preventDefault();
      distance += e.deltaY * 0.01;
      updateCamera();
    },
    { passive: false }
  );

  // Resize handling
  function handleResize() {
    const w = stage.clientWidth || window.innerWidth;
    const h = stage.clientHeight || Math.max(320, window.innerHeight * 0.55);
    camera.aspect = w / Math.max(h, 1);
    camera.updateProjectionMatrix();
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(w, h);
  }

  if (typeof ResizeObserver !== 'undefined') {
    const ro = new ResizeObserver(handleResize);
    ro.observe(stage);
  }
  window.addEventListener('resize', handleResize);

  // Animation loop
  let active = true;
  function animate() {
    if (!active) return;
    requestAnimationFrame(animate);
    renderer.render(scene, camera);
  }
  renderer.render(scene, camera);
  animate();

  // Record readiness for automated verification
  window.__JDV_FIT_TEST__ = {
    recordCount: records.length,
    meshCount: frames.length,
    rendered: true,
    canvasWidth: renderer.domElement.width,
    canvasHeight: renderer.domElement.height,
  };

  window.addEventListener('beforeunload', () => {
    active = false;
  });
}

init();
