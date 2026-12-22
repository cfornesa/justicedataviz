import { createCameraRig } from './camera.js?v=1.4.0';
import { createTextureManager } from './textures.js';

const objectTypes = new Map();
const TEXTURE_DISTANCE = 30;

export function registerObjectType(name, factory) {
  if (typeof name !== 'string' || !name || typeof factory !== 'function') {
    throw new TypeError('An object type needs a name and a factory function.');
  }
  objectTypes.set(name, factory);
}

function layoutFrames(count) {
  const columns = Math.min(8, Math.max(1, Math.ceil(count / 2)));
  const radius = Math.max(7, columns * 1.1);
  const positions = [];
  for (let index = 0; index < count; index += 1) {
    const row = Math.floor(index / columns);
    const column = index % columns;
    const inRow = Math.min(columns, count - row * columns);
    const angle = (column - (inRow - 1) / 2) * 0.34;
    positions.push({
      x: Math.sin(angle) * radius,
      y: 1.45 + row * 2.25,
      z: -Math.cos(angle) * radius,
    });
  }
  return positions;
}

function framedCardFactory(THREE, records, builder) {
  const group = new THREE.Group();
  const positions = layoutFrames(records.length);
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

  records.forEach((record, index) => {
    const position = positions[index];
    const anchor = new THREE.Object3D();
    anchor.position.set(position.x, position.y, position.z);
    anchor.lookAt(0, position.y, 0);
    anchor.userData.recordIndex = index;
    anchor.userData.recordId = builder.id ? builder.id(record, index) : index;

    const material = new THREE.MeshBasicMaterial({ color: 0x111923 });
    const face = new THREE.Mesh(faceGeometry, material);
    face.position.z = 0.061;
    face.userData.recordIndex = index;
    anchor.add(face);
    group.add(anchor);

    dummy.position.copy(anchor.position);
    dummy.quaternion.copy(anchor.quaternion);
    dummy.updateMatrix();
    border.setMatrixAt(index, dummy.matrix);

    frames.push({ anchor, face, record });
    faces.push(face);
    faceMaterials.push(material);
  });

  border.instanceMatrix.needsUpdate = true;
  border.userData.isFrameBorder = true;
  group.add(border);

  return {
    group,
    frames,
    faces,
    border,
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
  scene.background = new THREE.Color(0x0c1017);
  scene.fog = new THREE.Fog(0x0c1017, 18, 46);

  const camera = new THREE.PerspectiveCamera(52, 1, 0.1, 80);
  const floorGeometry = new THREE.PlaneGeometry(24, 24);
  const floorMaterial = new THREE.MeshStandardMaterial({ color: 0x111821, roughness: 1 });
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
    const height = Math.max(stage.clientHeight, 320);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(width, height, false);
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
