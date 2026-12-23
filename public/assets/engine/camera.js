const TAP_THRESHOLD = 6;
const CAMERA_HEIGHT = 1.65;
const MIN_HEIGHT = 0.75;
const MAX_HEIGHT = 4.5;
const MIN_ZOOM = 0.5;
const MAX_ZOOM = 1.5;
const POSITION_LIMIT = 10.5;
const PITCH_LIMIT = 0.85;
const MOVE_STEP = 1.25;
const STRAFE_STEP = 1;
const FLOAT_STEP = 0.35;
const TURN_STEP = Math.PI / 8;
const ZOOM_STEP = 5;
const MOVE_RATE = 2.5;
const STRAFE_RATE = 2;
const FLOAT_RATE = 1;
const TURN_RATE = Math.PI / 2;

function clamp(value, min, max) {
  return Math.max(min, Math.min(max, value));
}

export function createCameraRig(THREE, canvas, camera, controls, { onTap, onChange }) {
  const home = { x: 0, z: 5.25, yaw: 0, pitch: 0.12, height: CAMERA_HEIGHT, zoom: 1 };
  let yaw = home.yaw;
  let pitch = home.pitch;
  let height = home.height;
  let zoom = home.zoom;
  let tween = null;
  let pointer = null;
  let disposed = false;
  let lastNow = null;
  const activeInputs = new Map();
  const listeners = [];
  const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

  camera.position.set(home.x, home.height, home.z);

  function listen(target, type, handler, options) {
    target.addEventListener(type, handler, options);
    listeners.push(() => target.removeEventListener(type, handler, options));
  }

  function sliderToZoom(value) {
    const numeric = Number(value);
    const percent = Number.isFinite(numeric) ? clamp(numeric, 0, 100) : 50;
    return MIN_ZOOM + (percent / 100) * (MAX_ZOOM - MIN_ZOOM);
  }

  function zoomToSlider(value) {
    return Math.round(((value - MIN_ZOOM) / (MAX_ZOOM - MIN_ZOOM)) * 100);
  }

  function syncZoomControl() {
    controls.zoom?.setValue(zoomToSlider(zoom));
  }

  function apply() {
    pitch = clamp(pitch, -PITCH_LIMIT, PITCH_LIMIT);
    height = clamp(height, MIN_HEIGHT, MAX_HEIGHT);
    zoom = clamp(zoom, MIN_ZOOM, MAX_ZOOM);
    camera.position.x = clamp(camera.position.x, -POSITION_LIMIT, POSITION_LIMIT);
    camera.position.z = clamp(camera.position.z, -POSITION_LIMIT, POSITION_LIMIT);
    camera.position.y = height;
    camera.zoom = zoom;
    camera.updateProjectionMatrix();
    const direction = new THREE.Vector3(
      Math.sin(yaw) * Math.cos(pitch),
      Math.sin(pitch),
      -Math.cos(yaw) * Math.cos(pitch),
    );
    camera.lookAt(camera.position.clone().add(direction));
    camera.updateMatrixWorld();
    syncZoomControl();
    onChange();
  }

  function syncHeldButtons() {
    for (const [name, button] of Object.entries(controls)) {
      if (name === 'zoom' || !button?.dataset) continue;
      const held = [...activeInputs.values()].some((input) => input.button === button);
      if (held) button.dataset.jdvHeld = 'true';
      else delete button.dataset.jdvHeld;
    }
  }

  function stopInput(id) {
    activeInputs.delete(id);
    if (activeInputs.size === 0) lastNow = null;
    syncHeldButtons();
  }

  function stopAll() {
    activeInputs.clear();
    lastNow = null;
    syncHeldButtons();
  }

  function finishTween() {
    if (!tween) return;
    const destination = tween.to;
    tween = null;
    camera.position.x = destination.x;
    camera.position.z = destination.z;
    yaw = destination.yaw;
    pitch = destination.pitch;
    height = destination.height;
    zoom = destination.zoom;
    apply();
  }

  function glideTo(
    position,
    nextYaw = yaw,
    nextPitch = pitch,
    nextHeight = height,
    nextZoom = zoom,
  ) {
    stopAll();
    const destination = {
      x: clamp(position.x, -POSITION_LIMIT, POSITION_LIMIT),
      z: clamp(position.z, -POSITION_LIMIT, POSITION_LIMIT),
      yaw: nextYaw,
      pitch: clamp(nextPitch, -PITCH_LIMIT, PITCH_LIMIT),
      height: clamp(nextHeight, MIN_HEIGHT, MAX_HEIGHT),
      zoom: clamp(nextZoom, MIN_ZOOM, MAX_ZOOM),
    };
    if (motionQuery.matches) {
      tween = null;
      camera.position.set(destination.x, destination.height, destination.z);
      yaw = destination.yaw;
      pitch = destination.pitch;
      height = destination.height;
      zoom = destination.zoom;
      apply();
      return;
    }
    tween = {
      started: performance.now(),
      from: { x: camera.position.x, z: camera.position.z, yaw, pitch, height, zoom },
      to: destination,
    };
  }

  function move(amount) {
    tween = null;
    camera.position.x += Math.sin(yaw) * amount;
    camera.position.z -= Math.cos(yaw) * amount;
    apply();
  }

  function strafe(amount) {
    tween = null;
    camera.position.x += Math.cos(yaw) * amount;
    camera.position.z += Math.sin(yaw) * amount;
    apply();
  }

  function float(amount) {
    tween = null;
    height += amount;
    apply();
  }

  function turn(amount) {
    tween = null;
    yaw -= amount;
    apply();
  }

  const actions = {
    forward: { step: () => move(MOVE_STEP), hold: (seconds) => move(MOVE_RATE * seconds) },
    back: { step: () => move(-MOVE_STEP), hold: (seconds) => move(-MOVE_RATE * seconds) },
    left: { step: () => strafe(-STRAFE_STEP), hold: (seconds) => strafe(-STRAFE_RATE * seconds) },
    right: { step: () => strafe(STRAFE_STEP), hold: (seconds) => strafe(STRAFE_RATE * seconds) },
    floatUp: { step: () => float(FLOAT_STEP), hold: (seconds) => float(FLOAT_RATE * seconds) },
    floatDown: { step: () => float(-FLOAT_STEP), hold: (seconds) => float(-FLOAT_RATE * seconds) },
    turnLeft: { step: () => turn(TURN_STEP), hold: (seconds) => turn(TURN_RATE * seconds) },
    turnRight: { step: () => turn(-TURN_STEP), hold: (seconds) => turn(-TURN_RATE * seconds) },
  };

  function startInput(id, name, button = null) {
    if (disposed || activeInputs.has(id) || !actions[name]) return;
    activeInputs.set(id, { name, button });
    lastNow = null;
    syncHeldButtons();
    actions[name].step();
  }

  function setZoomValue(value) {
    tween = null;
    zoom = sliderToZoom(value);
    apply();
  }

  function reset() {
    glideTo(
      new THREE.Vector3(home.x, home.height, home.z),
      home.yaw,
      home.pitch,
      home.height,
      home.zoom,
    );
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
    stopAll();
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

  const keyActions = {
    ArrowUp: 'forward',
    ArrowDown: 'back',
    ArrowLeft: 'turnLeft',
    ArrowRight: 'turnRight',
  };
  listen(canvas, 'keydown', (event) => {
    const action = keyActions[event.key];
    if (!action) return;
    event.preventDefault();
    startInput(`canvas:${event.key}`, action);
  });
  listen(canvas, 'keyup', (event) => {
    if (!keyActions[event.key]) return;
    event.preventDefault();
    stopInput(`canvas:${event.key}`);
  });
  listen(canvas, 'blur', stopAll);
  listen(canvas, 'wheel', (event) => {
    if (event.deltaY === 0) return;
    event.preventDefault();
    setZoomValue(zoomToSlider(zoom) + (event.deltaY < 0 ? ZOOM_STEP : -ZOOM_STEP));
  }, { passive: false });

  function bindHold(button, name) {
    if (!button || !actions[name]) return;
    let pointerId = null;
    let handledClick = false;
    let clickTimer = 0;
    let holdTimer = 0;
    let holding = false;
    let initial = null;

    function markHandled() {
      handledClick = true;
      window.clearTimeout(clickTimer);
    }

    function releaseClick() {
      window.clearTimeout(clickTimer);
      clickTimer = window.setTimeout(() => {
        handledClick = false;
      }, 0);
    }

    listen(button, 'pointerdown', (event) => {
      if (event.button !== 0 || pointerId !== null) return;
      event.preventDefault();
      button.focus({ preventScroll: true });
      pointerId = event.pointerId;
      button.setPointerCapture(event.pointerId);
      markHandled();
      holding = false;
      initial = { x: camera.position.x, z: camera.position.z, yaw, pitch, height, zoom };
      holdTimer = window.setTimeout(() => {
        holding = true;
        startInput(`button:${name}`, name, button);
      }, 300);
    });

    function finishButtonPointer(event) {
      if (pointerId === null || event.pointerId !== pointerId) return;
      const rect = button.getBoundingClientRect();
      const inside = event.type === 'pointerup' && event.clientX >= rect.left && event.clientX <= rect.right
        && event.clientY >= rect.top && event.clientY <= rect.bottom;
      window.clearTimeout(holdTimer);
      if (inside && !holding) actions[name].step();
      if (!inside && holding && initial) {
        tween = null;
        camera.position.x = initial.x;
        camera.position.z = initial.z;
        ({ yaw, pitch, height, zoom } = initial);
        apply();
      }
      initial = null;
      pointerId = null;
      stopInput(`button:${name}`);
      releaseClick();
      if (button.hasPointerCapture(event.pointerId)) button.releasePointerCapture(event.pointerId);
    }

    listen(button, 'pointermove', (event) => {
      if (event.pointerId !== pointerId) return;
      const rect = button.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
        finishButtonPointer(event);
      }
    });
    listen(button, 'pointerup', finishButtonPointer);
    listen(button, 'pointercancel', finishButtonPointer);
    listen(button, 'lostpointercapture', finishButtonPointer);
    listen(button, 'keydown', (event) => {
      if (event.key !== ' ' && event.key !== 'Enter') return;
      event.preventDefault();
      markHandled();
      startInput(`button-key:${name}`, name, button);
    });
    listen(button, 'keyup', (event) => {
      if (event.key !== ' ' && event.key !== 'Enter') return;
      event.preventDefault();
      stopInput(`button-key:${name}`);
      releaseClick();
    });
    listen(button, 'blur', () => {
      window.clearTimeout(holdTimer);
      stopInput(`button-key:${name}`);
      stopInput(`button:${name}`);
    });
    listen(button, 'click', (event) => {
      if (handledClick) {
        event.preventDefault();
        return;
      }
      if (event.detail === 0) actions[name].step();
    });
  }

  for (const name of Object.keys(actions)) bindHold(controls[name], name);
  if (controls.reset) listen(controls.reset, 'click', reset);

  const holdButtons = Object.entries(controls)
    .filter(([name]) => name !== 'zoom')
    .map(([, button]) => button)
    .filter(Boolean);
  listen(document, 'focusin', (event) => {
    if (event.target !== canvas && !holdButtons.includes(event.target)) stopAll();
  });
  listen(window, 'blur', stopAll);
  listen(document, 'visibilitychange', () => {
    if (document.hidden) stopAll();
  });
  if (typeof motionQuery.addEventListener === 'function') {
    listen(motionQuery, 'change', () => {
      if (motionQuery.matches) finishTween();
    });
  }

  apply();

  return {
    update(now) {
      if (disposed) return;
      const seconds = lastNow === null ? 0 : clamp((now - lastNow) / 1000, 0, 0.05);
      lastNow = now;
      if (activeInputs.size > 0 && seconds > 0) {
        const held = new Set([...activeInputs.values()].map((input) => input.name));
        for (const name of held) actions[name].hold(seconds);
      }
      if (!tween) return;
      if (motionQuery.matches) {
        finishTween();
        return;
      }
      const progress = clamp((now - tween.started) / 360, 0, 1);
      const eased = progress * progress * (3 - 2 * progress);
      camera.position.x = tween.from.x + (tween.to.x - tween.from.x) * eased;
      camera.position.z = tween.from.z + (tween.to.z - tween.from.z) * eased;
      yaw = tween.from.yaw + (tween.to.yaw - tween.from.yaw) * eased;
      pitch = tween.from.pitch + (tween.to.pitch - tween.from.pitch) * eased;
      height = tween.from.height + (tween.to.height - tween.from.height) * eased;
      zoom = tween.from.zoom + (tween.to.zoom - tween.from.zoom) * eased;
      apply();
      if (progress === 1) tween = null;
    },
    setZoom: setZoomValue,
    moveToFloor(point) {
      glideTo(new THREE.Vector3(point.x, height, point.z));
    },
    moveToFrame(anchor) {
      const position = anchor.getWorldPosition(new THREE.Vector3());
      const normal = new THREE.Vector3(0, 0, 1).applyQuaternion(
        anchor.getWorldQuaternion(new THREE.Quaternion()),
      );
      normal.y = 0;
      normal.normalize();
      const viewingSpot = position.clone().addScaledVector(normal, 4.4);
      viewingSpot.y = height;
      const look = lookAtFrom(viewingSpot, position);
      glideTo(viewingSpot, look.yaw, look.pitch);
    },
    reset,
    focusCanvas() {
      canvas.focus({ preventScroll: true });
    },
    getState() {
      return {
        x: camera.position.x,
        y: camera.position.y,
        z: camera.position.z,
        yaw,
        pitch,
        height,
        zoom,
      };
    },
    dispose() {
      disposed = true;
      tween = null;
      stopAll();
      for (const remove of listeners) remove();
    },
  };
}
