const TAP_THRESHOLD = 6;
const CAMERA_HEIGHT = 1.65;
const POSITION_LIMIT = 10.5;
const YAW_LIMIT = Math.PI;
const PITCH_LIMIT = 0.85;

function clamp(value, min, max) {
  return Math.max(min, Math.min(max, value));
}

export function createCameraRig(THREE, canvas, camera, controls, { onTap, onChange }) {
  const home = { x: 0, z: 5.25, yaw: 0, pitch: 0.12 };
  let yaw = home.yaw;
  let pitch = home.pitch;
  let tween = null;
  let pointer = null;
  let disposed = false;
  const listeners = [];
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  camera.position.set(home.x, CAMERA_HEIGHT, home.z);

  function listen(target, type, handler, options) {
    target.addEventListener(type, handler, options);
    listeners.push(() => target.removeEventListener(type, handler, options));
  }

  function apply() {
    yaw = clamp(yaw, -YAW_LIMIT, YAW_LIMIT);
    pitch = clamp(pitch, -PITCH_LIMIT, PITCH_LIMIT);
    camera.position.x = clamp(camera.position.x, -POSITION_LIMIT, POSITION_LIMIT);
    camera.position.z = clamp(camera.position.z, -POSITION_LIMIT, POSITION_LIMIT);
    camera.position.y = CAMERA_HEIGHT;
    const direction = new THREE.Vector3(
      Math.sin(yaw) * Math.cos(pitch),
      Math.sin(pitch),
      -Math.cos(yaw) * Math.cos(pitch),
    );
    camera.lookAt(camera.position.clone().add(direction));
    camera.updateMatrixWorld();
    onChange();
  }

  function glideTo(position, nextYaw = yaw, nextPitch = pitch) {
    const destination = {
      x: clamp(position.x, -POSITION_LIMIT, POSITION_LIMIT),
      z: clamp(position.z, -POSITION_LIMIT, POSITION_LIMIT),
      yaw: clamp(nextYaw, -YAW_LIMIT, YAW_LIMIT),
      pitch: clamp(nextPitch, -PITCH_LIMIT, PITCH_LIMIT),
    };
    if (reducedMotion) {
      tween = null;
      camera.position.set(destination.x, CAMERA_HEIGHT, destination.z);
      yaw = destination.yaw;
      pitch = destination.pitch;
      apply();
      return;
    }
    tween = {
      started: performance.now(),
      from: { x: camera.position.x, z: camera.position.z, yaw, pitch },
      to: destination,
    };
  }

  function move(amount) {
    tween = null;
    const next = camera.position.clone();
    next.x += Math.sin(yaw) * amount;
    next.z -= Math.cos(yaw) * amount;
    glideTo(next);
  }

  function turn(amount) {
    tween = null;
    glideTo(camera.position, yaw + amount, pitch);
  }

  function reset() {
    glideTo(new THREE.Vector3(home.x, CAMERA_HEIGHT, home.z), home.yaw, home.pitch);
  }

  function lookAtFrom(position, target) {
    const delta = target.clone().sub(position);
    const distance = Math.max(delta.length(), 0.001);
    return {
      yaw: Math.atan2(delta.x, -delta.z),
      pitch: Math.asin(clamp(delta.y / distance, -1, 1)),
    };
  }

  listen(canvas, 'pointerdown', (event) => {
    if (event.button !== 0 || pointer) return;
    event.preventDefault();
    canvas.focus({ preventScroll: true });
    canvas.setPointerCapture(event.pointerId);
    pointer = {
      id: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      lastX: event.clientX,
      lastY: event.clientY,
      moved: false,
    };
    tween = null;
  });

  listen(canvas, 'pointermove', (event) => {
    if (!pointer || event.pointerId !== pointer.id) return;
    event.preventDefault();
    const dx = event.clientX - pointer.lastX;
    const dy = event.clientY - pointer.lastY;
    pointer.lastX = event.clientX;
    pointer.lastY = event.clientY;
    if (Math.hypot(event.clientX - pointer.startX, event.clientY - pointer.startY) <= TAP_THRESHOLD) {
      return;
    }
    pointer.moved = true;
    yaw -= dx * 0.005;
    pitch += dy * 0.004;
    apply();
  }, { passive: false });

  function finishPointer(event, allowTap) {
    if (!pointer || event.pointerId !== pointer.id) return;
    const finished = pointer;
    pointer = null;
    if (canvas.hasPointerCapture(event.pointerId)) canvas.releasePointerCapture(event.pointerId);
    if (allowTap && !finished.moved) onTap(event.clientX, event.clientY);
  }

  listen(canvas, 'pointerup', (event) => finishPointer(event, true));
  listen(canvas, 'pointercancel', (event) => finishPointer(event, false));

  listen(canvas, 'keydown', (event) => {
    const actions = {
      ArrowUp: () => move(1.25),
      ArrowDown: () => move(-1.25),
      ArrowLeft: () => turn(Math.PI / 8),
      ArrowRight: () => turn(-Math.PI / 8),
    };
    if (!actions[event.key]) return;
    event.preventDefault();
    actions[event.key]();
  });

  const buttonActions = {
    forward: () => move(1.25),
    back: () => move(-1.25),
    left: () => turn(Math.PI / 8),
    right: () => turn(-Math.PI / 8),
    reset,
  };
  for (const [name, action] of Object.entries(buttonActions)) {
    if (controls[name]) listen(controls[name], 'click', action);
  }

  apply();

  return {
    update(now) {
      if (!tween || disposed) return;
      const progress = clamp((now - tween.started) / 360, 0, 1);
      const eased = progress * progress * (3 - 2 * progress);
      camera.position.x = tween.from.x + (tween.to.x - tween.from.x) * eased;
      camera.position.z = tween.from.z + (tween.to.z - tween.from.z) * eased;
      yaw = tween.from.yaw + (tween.to.yaw - tween.from.yaw) * eased;
      pitch = tween.from.pitch + (tween.to.pitch - tween.from.pitch) * eased;
      apply();
      if (progress === 1) tween = null;
    },
    moveToFloor(point) {
      glideTo(new THREE.Vector3(point.x, CAMERA_HEIGHT, point.z));
    },
    moveToFrame(anchor) {
      const position = anchor.getWorldPosition(new THREE.Vector3());
      const normal = new THREE.Vector3(0, 0, 1).applyQuaternion(
        anchor.getWorldQuaternion(new THREE.Quaternion()),
      );
      normal.y = 0;
      normal.normalize();
      const viewingSpot = position.clone().addScaledVector(normal, 4.4);
      viewingSpot.y = CAMERA_HEIGHT;
      const look = lookAtFrom(viewingSpot, position);
      glideTo(viewingSpot, look.yaw, look.pitch);
    },
    reset,
    focusCanvas() {
      canvas.focus({ preventScroll: true });
    },
    getState() {
      return { x: camera.position.x, y: camera.position.y, z: camera.position.z, yaw, pitch };
    },
    dispose() {
      disposed = true;
      tween = null;
      for (const remove of listeners) remove();
    },
  };
}
