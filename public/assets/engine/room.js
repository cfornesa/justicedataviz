import { createCameraRig } from './camera.js?v=1.4.0';
import { createTextureManager } from './textures.js?v=1.5.0';

const objectTypes = new Map();
const TEXTURE_DISTANCE = 30;

export function registerObjectType(name, factory) {
  if (typeof name !== 'string' || !name || typeof factory !== 'function') {
    throw new TypeError('An object type needs a name and a factory function.');
  }
  objectTypes.set(name, factory);
}

// Reset-view geometry, mirroring the camera rig's home pose (yaw 0): the
// visitor stands HOME.standback units back at eye height and looks slightly
// up. Every frame plan is sized so all frames sit fully inside this one view
// at the stage's own aspect ratio; nothing here sniffs a device.
const HOME = { eye: 1.65, standback: 5.25, pitch: 0.12 };
const VIEW_FOV = 52;
const DEG = Math.PI / 180;
const FRAME_SPHERE = 1.45;
const FRAME_CHORD = 1.98;
const ROW_PITCH = 2.25;
const ROW_BASE_Y = 1.45;
const ARC_LIMIT = 0.96;
const RADIUS_FLOOR = 2.2;
const RADIUS_CEILING = 26;
const COLUMN_CAP = 10;

function arcPositions(count, columns, radius) {
  const step = 2 * Math.asin(Math.min(1, FRAME_CHORD / (2 * radius)));
  const positions = [];
  for (let index = 0; index < count; index += 1) {
    const row = Math.floor(index / columns);
    const inRow = Math.min(columns, count - row * columns);
    const column = index - row * columns;
    const angle = (column - (inRow - 1) / 2) * step;
    positions.push({
      x: Math.sin(angle) * radius,
      y: ROW_BASE_Y + row * ROW_PITCH,
      z: -Math.cos(angle) * radius,
    });
  }
  return positions;
}

function inResetView(position, tanHalfWidth, tanHalfHeight) {
  const pitchSin = Math.sin(HOME.pitch);
  const pitchCos = Math.cos(HOME.pitch);
  const dx = position.x;
  const dy = position.y - HOME.eye;
  const dz = position.z - HOME.standback;
  const depth = pitchSin * dy - pitchCos * dz;
  if (depth <= FRAME_SPHERE) return false;
  const rise = pitchCos * dy + pitchSin * dz;
  const side = Math.sqrt(1 + tanHalfWidth * tanHalfWidth);
  const lift = Math.sqrt(1 + tanHalfHeight * tanHalfHeight);
  if ((depth * tanHalfWidth - Math.abs(dx)) / side < FRAME_SPHERE) return false;
  if ((depth * tanHalfHeight - Math.abs(rise)) / lift < FRAME_SPHERE) return false;
  return true;
}

function framesOutside(count, columns, radius, tanHalfWidth, tanHalfHeight) {
  const positions = arcPositions(count, columns, radius);
  let outside = 0;
  for (const position of positions) {
    if (!inResetView(position, tanHalfWidth, tanHalfHeight)) outside += 1;
  }
  return outside;
}

function solvingRadius(count, columns, tanHalfWidth, tanHalfHeight) {
  let low = RADIUS_FLOOR;
  if (columns > 1) {
    const span = (2 * ARC_LIMIT) / (columns - 1);
    if (span < Math.PI / 2) low = Math.max(low, FRAME_CHORD / (2 * Math.sin(span)));
  }
  if (low >= RADIUS_CEILING) return null;
  if (framesOutside(count, columns, RADIUS_CEILING, tanHalfWidth, tanHalfHeight) > 0) return null;
  if (framesOutside(count, columns, low, tanHalfWidth, tanHalfHeight) === 0) return low;
  let high = RADIUS_CEILING;
  while (high - low > 0.05) {
    const mid = (low + high) / 2;
    if (framesOutside(count, columns, mid, tanHalfWidth, tanHalfHeight) === 0) high = mid;
    else low = mid;
  }
  return high;
}

function framePlan(count, aspect) {
  const tanHalfHeight = Math.tan((VIEW_FOV / 2) * DEG);
  const tanHalfWidth = tanHalfHeight * aspect;
  let best = null;
  const cap = Math.min(COLUMN_CAP, Math.max(1, count));
  for (let columns = 1; columns <= cap; columns += 1) {
    const radius = solvingRadius(count, columns, tanHalfWidth, tanHalfHeight);
    if (radius === null) continue;
    if (best === null
      || radius < best.radius - 0.05
      || (Math.abs(radius - best.radius) <= 0.05 && columns > best.columns)) {
      best = { columns, radius };
    }
  }
  if (best !== null) return { ...best, positions: arcPositions(count, best.columns, best.radius) };
  const columns = Math.min(8, Math.max(1, Math.ceil(count / 2)));
  const radius = Math.max(7, columns * 1.1);
  return { columns, radius, positions: arcPositions(count, columns, radius) };
}

function framedCardFactory(THREE, records, builder) {
  const group = new THREE.Group();
  const borderGeometry = new THREE.BoxGeometry(1.68, 2.06, 0.1);
  const borderMaterial = new THREE.MeshStandardMaterial({
    color: 0x344155,
    roughness: 0.72,
    metalness: 0.12,
  });
  const border = new THREE.InstancedMesh(borderGeometry, borderMaterial, records.length);
  const faceGeometry = new THREE.PlaneGeometry(1.5, 1.88);
  const frames = [];
  const faces = [];
  const faceMaterials = [];
  const dummy = new THREE.Object3D();
  let plan = framePlan(records.length, 1);

  records.forEach((record, index) => {
    const anchor = new THREE.Object3D();
    anchor.userData.recordIndex = index;
    anchor.userData.recordId = builder.id ? builder.id(record, index) : index;

    const material = new THREE.MeshBasicMaterial({ color: 0x111923 });
    const face = new THREE.Mesh(faceGeometry, material);
    face.position.z = 0.061;
    face.userData.recordIndex = index;
    anchor.add(face);
    group.add(anchor);

    frames.push({ anchor, face, record });
    faces.push(face);
    faceMaterials.push(material);
  });

  function applyPlan() {
    frames.forEach((frame, index) => {
      const position = plan.positions[index];
      frame.anchor.position.set(position.x, position.y, position.z);
      frame.anchor.lookAt(0, position.y, 0);
      dummy.position.copy(frame.anchor.position);
      dummy.quaternion.copy(frame.anchor.quaternion);
      dummy.updateMatrix();
      border.setMatrixAt(index, dummy.matrix);
    });
    border.instanceMatrix.needsUpdate = true;
  }

  applyPlan();
  border.userData.isFrameBorder = true;
  group.add(border);

  return {
    group,
    frames,
    faces,
    border,
    relayout(aspect) {
      if (!Number.isFinite(aspect) || aspect <= 0) return;
      const next = framePlan(records.length, aspect);
      if (next.columns === plan.columns && Math.abs(next.radius - plan.radius) <= 0.05) return;
      plan = next;
      applyPlan();
    },
    dispose() {
      border.dispose();
      borderGeometry.dispose();
      borderMaterial.dispose();
      faceGeometry.dispose();
      for (const material of faceMaterials) material.dispose();
    },
  };
}

registerObjectType('framedCard', framedCardFactory);

export function createRoom(THREE, stage, controls, callbacks) {
  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.domElement.className = 'jdv-canvas';
  renderer.domElement.tabIndex = 0;
  renderer.domElement.setAttribute(
    'aria-label',
    'Interactive exhibit room. Drag to look, tap to move, use Up and Down to move and Left and Right to turn, bracket keys to select a frame, and Enter to open its plaque.',
  );
  stage.appendChild(renderer.domElement);

  const scene = new THREE.Scene();
  const lightTheme = document.documentElement.dataset.theme === 'light';
  const background = lightTheme ? 0xe8edf4 : 0x0c1017;
  const floorColor = lightTheme ? 0xdce3ec : 0x111821;
  scene.background = new THREE.Color(background);
  scene.fog = new THREE.Fog(background, 18, 46);

  const camera = new THREE.PerspectiveCamera(52, 1, 0.1, 80);
  const floorGeometry = new THREE.PlaneGeometry(24, 24);
  const floorMaterial = new THREE.MeshStandardMaterial({ color: floorColor, roughness: 1 });
  const floor = new THREE.Mesh(floorGeometry, floorMaterial);
  floor.rotation.x = -Math.PI / 2;
  floor.position.y = 0;
  scene.add(floor);

  const grid = new THREE.GridHelper(24, 24, 0x354156, 0x202a38);
  grid.position.y = 0.006;
  scene.add(grid);
  scene.add(new THREE.AmbientLight(0xffffff, 1.15));
  const keyLight = new THREE.DirectionalLight(0xf6efe6, 1.4);
  keyLight.position.set(4, 10, 7);
  scene.add(keyLight);

  let current = null;
  let textures = null;
  let active = true;
  let animationFrame = 0;
  const raycaster = new THREE.Raycaster();
  const pointer = new THREE.Vector2();
  const frustum = new THREE.Frustum();
  const projection = new THREE.Matrix4();
  const sphere = new THREE.Sphere(new THREE.Vector3(), 1.35);

  function updateLazyTextures() {
    if (!current || !textures) return;
    camera.updateMatrixWorld();
    let maxFrameDistance = 0;
    for (const frame of current.frames) {
      frame.anchor.getWorldPosition(sphere.center);
      maxFrameDistance = Math.max(maxFrameDistance, sphere.center.distanceTo(camera.position));
    }
    camera.far = Math.max(80, Math.ceil(maxFrameDistance + sphere.radius));
    camera.updateProjectionMatrix();
    projection.multiplyMatrices(camera.projectionMatrix, camera.matrixWorldInverse);
    frustum.setFromProjectionMatrix(projection);
    current.frames.forEach((frame, index) => {
      frame.anchor.getWorldPosition(sphere.center);
      if (sphere.center.distanceTo(camera.position) <= TEXTURE_DISTANCE && frustum.intersectsSphere(sphere)) {
        textures.ensure(index);
      }
    });
  }

  const rig = createCameraRig(THREE, renderer.domElement, camera, controls, {
    onChange: updateLazyTextures,
    onTap(clientX, clientY) {
      if (!current || !active) {
        callbacks.onEmpty();
        return;
      }
      const rect = renderer.domElement.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      pointer.set(
        ((clientX - rect.left) / rect.width) * 2 - 1,
        -((clientY - rect.top) / rect.height) * 2 + 1,
      );
      raycaster.setFromCamera(pointer, camera);
      const objects = [...current.faces, current.border, floor];
      const hit = raycaster.intersectObjects(objects, false)[0];
      if (!hit) {
        callbacks.onEmpty();
        return;
      }
      if (hit.object === floor) {
        callbacks.onFloor(hit.point);
        rig.moveToFloor(hit.point);
        return;
      }
      const index = hit.object === current.border
        ? hit.instanceId
        : hit.object.userData.recordIndex;
      if (Number.isInteger(index) && current.frames[index]) {
        rig.moveToFrame(current.frames[index].anchor);
        callbacks.onFrame(index);
      } else {
        callbacks.onEmpty();
      }
    },
  });

  function resize() {
    const width = Math.max(stage.clientWidth, 1);
    const height = Math.max(stage.clientHeight, 1);
    const aspect = width / height;
    camera.aspect = aspect;
    camera.updateProjectionMatrix();
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(width, height, false);
    current?.relayout(aspect);
    updateLazyTextures();
  }

  const resizeObserver = typeof ResizeObserver === 'function' ? new ResizeObserver(resize) : null;
  if (resizeObserver) resizeObserver.observe(stage);
  window.addEventListener('resize', resize);
  renderer.domElement.addEventListener('webglcontextlost', (event) => {
    event.preventDefault();
    active = false;
    cancelAnimationFrame(animationFrame);
    callbacks.onContextLost();
  });

  function clearWindow() {
    if (textures) textures.dispose();
    textures = null;
    if (current) {
      scene.remove(current.group);
      current.dispose();
      current = null;
    }
  }

  function animate(now) {
    if (!active) return;
    rig.update(now);
    renderer.render(scene, camera);
    animationFrame = requestAnimationFrame(animate);
  }

  resize();
  animationFrame = requestAnimationFrame(animate);

  return {
    canvas: renderer.domElement,
    build(records, objectType, builder) {
      clearWindow();
      const factory = objectTypes.get(objectType);
      if (!factory) throw new Error(`Unknown object type: ${objectType}`);
      current = factory(THREE, records, builder);
      scene.add(current.group);
      current.relayout(camera.aspect);
      textures = createTextureManager(THREE, current.frames, builder);
      rig.reset();
      updateLazyTextures();
    },
    clearWindow,
    loadPhoto(index) {
      return textures ? textures.loadPlaqueImage(index) : Promise.resolve(null);
    },
    getFrameCount() {
      return current ? current.frames.length : 0;
    },
    moveToFrame(index) {
      if (!active || !current?.frames[index]) return false;
      rig.moveToFrame(current.frames[index].anchor);
      return true;
    },
    capture() {
      return new Promise((resolve, reject) => {
        if (!active || !current) {
          reject(new Error('The 3D room is not available to capture.'));
          return;
        }
        try {
          renderer.render(scene, camera);
          renderer.domElement.toBlob((blob) => {
            if (blob) resolve(blob);
            else reject(new Error('The browser could not read the 3D canvas.'));
          }, 'image/png');
        } catch (error) {
          reject(error);
        }
      });
    },
    getObjectScreenPoint(index) {
      if (!current || !current.frames[index] || !active) return null;
      const point = current.frames[index].anchor.getWorldPosition(new THREE.Vector3());
      point.project(camera);
      if (point.z < -1 || point.z > 1 || point.x < -1 || point.x > 1 || point.y < -1 || point.y > 1) {
        return null;
      }
      const rect = renderer.domElement.getBoundingClientRect();
      return {
        x: rect.left + ((point.x + 1) / 2) * rect.width,
        y: rect.top + ((1 - point.y) / 2) * rect.height,
      };
    },
    getImageStats() {
      return textures ? textures.getStats() : { imagesRequested: 0, imagesLoaded: 0, imagesFailed: 0 };
    },
    getDrawCalls() {
      return renderer.info.render.calls;
    },
    getCameraState() {
      return rig.getState();
    },
    setZoom(value) {
      rig.setZoom(value);
    },
    resetCamera: rig.reset,
    focusCanvas: rig.focusCanvas,
    resize,
    dispose() {
      active = false;
      cancelAnimationFrame(animationFrame);
      clearWindow();
      rig.dispose();
      resizeObserver?.disconnect();
      window.removeEventListener('resize', resize);
      floorGeometry.dispose();
      floorMaterial.dispose();
      grid.geometry.dispose();
      grid.material.dispose();
      renderer.dispose();
      renderer.domElement.remove();
    },
  };
}
