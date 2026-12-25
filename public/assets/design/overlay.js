import { iconMarkup } from './icons.js?v=1.4.0';

export function createDialogOwner(root) {
  let current = null;
  let disposed = false;

  const backdrop = document.createElement('div');
  backdrop.className = 'jdv-backdrop';
  backdrop.hidden = true;
  root.appendChild(backdrop);

  function setExpanded(registration, value) {
    if (registration.triggerButton instanceof HTMLElement) {
      registration.triggerButton.setAttribute('aria-expanded', value ? 'true' : 'false');
    }
  }

  function close({ returnFocus = true } = {}) {
    if (!current) return;
    const { registration, trigger } = current;
    current = null;
    registration.element.hidden = true;
    setExpanded(registration, false);
    if (registration.modal) backdrop.hidden = true;
    if (returnFocus && trigger instanceof HTMLElement && trigger.isConnected) {
      trigger.focus({ preventScroll: true });
    }
    if (typeof registration.onClose === 'function') registration.onClose();
  }

  function open(registration, { trigger } = {}) {
    if (current?.registration === registration) return;
    if (current) close({ returnFocus: false });
    if (registration.modal) root.dispatchEvent(new Event('jdv-dialog-open'));
    current = { registration, trigger: trigger ?? registration.triggerButton ?? null };
    registration.element.hidden = false;
    setExpanded(registration, true);
    if (registration.modal) backdrop.hidden = false;
    const target = registration.focusTarget instanceof HTMLElement
      ? registration.focusTarget
      : registration.element;
    if (typeof target.focus === 'function') target.focus({ preventScroll: true });
  }

  function bindTrigger(button, registration, { popup = 'true' } = {}) {
    registration.triggerButton = button;
    button.setAttribute('aria-haspopup', popup);
    button.setAttribute('aria-expanded', 'false');
    if (registration.element.id) button.setAttribute('aria-controls', registration.element.id);
    button.addEventListener('click', () => {
      if (current?.registration === registration) close({ returnFocus: true });
      else open(registration, { trigger: button });
    });
  }

  function register({ element, modal = false, focusTarget = null, onClose = null }) {
    const registration = { element, modal, focusTarget, onClose, triggerButton: null };
    element.hidden = true;
    return registration;
  }

  function onKeydown(event) {
    if (event.key === 'Tab' && current?.registration.modal) {
      const layer = current.registration.element;
      const items = [...layer.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), [tabindex="0"]')]
        .filter((item) => item.getClientRects().length);
      if (!items.length) {
        event.preventDefault();
        return;
      }
      if (!layer.contains(document.activeElement) || (event.shiftKey && document.activeElement === items[0])) {
        event.preventDefault();
        items[items.length - 1].focus();
        if (!event.shiftKey) items[0].focus();
      } else if (!event.shiftKey && document.activeElement === items[items.length - 1]) {
        event.preventDefault();
        items[0].focus();
      }
      return;
    }
    if (event.key !== 'Escape' || !current || disposed) return;
    event.preventDefault();
    event.stopPropagation();
    close({ returnFocus: true });
  }

  function onPointerDown(event) {
    if (!current || current.registration.modal || disposed) return;
    const { element, triggerButton } = current.registration;
    if (element.contains(event.target)) return;
    if (triggerButton instanceof HTMLElement && triggerButton.contains(event.target)) return;
    close({ returnFocus: false });
  }

  function onBackdropClick() {
    close({ returnFocus: true });
  }

  function onLayerClick(event) {
    if (!current || !current.registration.modal || disposed) return;
    if (event.target !== current.registration.element) return;
    close({ returnFocus: true });
  }

  document.addEventListener('keydown', onKeydown);
  document.addEventListener('pointerdown', onPointerDown, true);
  document.addEventListener('click', onLayerClick);
  backdrop.addEventListener('click', onBackdropClick);

  return {
    register,
    bindTrigger,
    open,
    close,
    isOpen(registration) {
      return current?.registration === registration;
    },
    closeIf(registration, { returnFocus = true } = {}) {
      if (current?.registration === registration) close({ returnFocus });
    },
    dispose() {
      disposed = true;
      if (current) close({ returnFocus: false });
      document.removeEventListener('keydown', onKeydown);
      document.removeEventListener('pointerdown', onPointerDown, true);
      document.removeEventListener('click', onLayerClick);
      backdrop.removeEventListener('click', onBackdropClick);
      backdrop.remove();
    },
  };
}

export function createOverlayButton({ icon, label, onClick = null, cell = null }) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'jdv-overlay-button';
  button.setAttribute('aria-label', label);
  // A floating label can escape the room's clipping boundary.
  const tip = document.createElement('span');
  tip.className = 'jdv-tip';
  tip.textContent = label;
  tip.setAttribute('aria-hidden', 'true');
  let timer = 0;
  function hideTip() {
    window.clearTimeout(timer);
    tip.remove();
    document.removeEventListener('keydown', dismissTip, true);
  }
  function dismissTip(event) {
    if (event.key === 'Escape') hideTip();
  }
  function showTip() {
    window.clearTimeout(timer);
    if (!button.isConnected) return;
    document.body.appendChild(tip);
    const rect = button.getBoundingClientRect();
    const bounds = tip.getBoundingClientRect();
    tip.style.left = Math.max(4, Math.min(rect.left + (rect.width - bounds.width) / 2, innerWidth - bounds.width - 4)) + 'px';
    tip.style.top = (rect.bottom + bounds.height + 8 < innerHeight ? rect.bottom + 4 : Math.max(4, rect.top - bounds.height - 4)) + 'px';
    document.addEventListener('keydown', dismissTip, true);
  }
  function delayHide() { timer = window.setTimeout(hideTip, 180); }
  button.addEventListener('mouseenter', showTip);
  button.addEventListener('mouseleave', delayHide);
  button.addEventListener('focus', showTip);
  button.addEventListener('blur', hideTip);
  button.addEventListener('click', hideTip);
  tip.addEventListener('mouseenter', () => window.clearTimeout(timer));
  tip.addEventListener('mouseleave', hideTip);
  if (cell) button.dataset.jdvCell = cell;
  button.innerHTML = iconMarkup(icon);
  if (typeof onClick === 'function') {
    button.addEventListener('click', () => onClick(button));
  }
  return button;
}

export function createPill({ label, icon = null, iconAfter = false, onClick = null, staticText = false }) {
  if (staticText) {
    const span = document.createElement('span');
    span.className = 'jdv-pill-static';
    span.textContent = label;
    return span;
  }
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'jdv-pill';
  const markup = icon ? iconMarkup(icon) : '';
  button.innerHTML = iconAfter ? `${label}${markup}` : `${markup}${label}`;
  if (!label) button.setAttribute('aria-label', icon || '');
  if (typeof onClick === 'function') {
    button.addEventListener('click', () => onClick(button));
  }
  return button;
}

export function createPillRow() {
  const row = document.createElement('div');
  row.className = 'jdv-pill-row';
  return row;
}

export function createToast(root) {
  const toast = document.createElement('p');
  toast.className = 'jdv-toast';
  toast.setAttribute('role', 'status');
  toast.setAttribute('aria-live', 'polite');
  toast.setAttribute('aria-atomic', 'true');
  root.appendChild(toast);
  let timer = 0;
  function dismiss() {
    window.clearTimeout(timer);
    toast.textContent = '';
  }
  root.addEventListener('jdv-dialog-open', dismiss);
  return {
    element: toast,
    show(message) {
      window.clearTimeout(timer);
      toast.textContent = String(message ?? '').trim();
      timer = window.setTimeout(dismiss, 3500);
    },
  };
}

export function createPanel({ id = '', label, menu = false, withClose = false, owner = null }) {
  const panel = document.createElement('div');
  panel.className = `jdv-panel${menu ? ' jdv-panel--menu' : ''}`;
  if (id) panel.id = id;
  panel.setAttribute('role', 'region');
  panel.setAttribute('aria-label', label);
  const registration = owner
    ? owner.register({ element: panel, modal: false })
    : null;
  if (withClose && owner) {
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'jdv-panel-close';
    close.setAttribute('aria-label', `Close ${label.toLowerCase()}`);
    close.innerHTML = `${iconMarkup('x')}<span>Close</span>`;
    close.addEventListener('click', () => owner.close({ returnFocus: true }));
    panel.appendChild(close);
  }
  return { element: panel, registration };
}

export function createSwitchRow({ label, checked = false, onToggle = null }) {
  const row = document.createElement('div');
  row.className = 'jdv-panel-row';
  const text = document.createElement('span');
  text.textContent = label;
  const control = document.createElement('button');
  control.type = 'button';
  control.className = 'jdv-switch';
  control.setAttribute('role', 'switch');
  control.setAttribute('aria-checked', checked ? 'true' : 'false');
  control.textContent = checked ? 'On' : 'Off';
  control.addEventListener('click', () => {
    const next = control.getAttribute('aria-checked') !== 'true';
    control.setAttribute('aria-checked', next ? 'true' : 'false');
    control.textContent = next ? 'On' : 'Off';
    if (typeof onToggle === 'function') onToggle(next);
  });
  row.append(text, control);
  return { element: row, setChecked(value) {
    control.setAttribute('aria-checked', value ? 'true' : 'false');
    control.textContent = value ? 'On' : 'Off';
  } };
}

export function createZoomControl({ value = 50, step = 5, onInput = null }) {
  const wrap = document.createElement('div');
  wrap.className = 'jdv-overlay-zoom';
  const icon = document.createElement('span');
  icon.className = 'jdv-zoom-icon';
  icon.setAttribute('aria-hidden', 'true');
  icon.innerHTML = iconMarkup('zoom-in');
  const slot = document.createElement('div');
  slot.className = 'jdv-zoom-slider-slot';
  const slider = document.createElement('input');
  slider.type = 'range';
  slider.className = 'jdv-zoom-slider';
  slider.min = '0';
  slider.max = '100';
  slider.step = String(step);
  slider.value = String(value);
  slider.setAttribute('aria-label', 'Zoom');
  slider.addEventListener('input', () => {
    if (typeof onInput === 'function') onInput(Number(slider.value));
  });
  slot.appendChild(slider);
  wrap.append(icon, slot);
  return {
    element: wrap,
    input: slider,
    setValue(next) {
      slider.value = String(next);
    },
  };
}

export function createGuideDialog(root, owner, { title, steps }) {
  const layer = document.createElement('div');
  layer.className = 'jdv-dialog';
  layer.setAttribute('role', 'dialog');
  layer.setAttribute('aria-modal', 'true');
  layer.setAttribute('aria-label', title);

  const card = document.createElement('div');
  card.className = 'jdv-dialog-card';
  const header = document.createElement('div');
  header.className = 'jdv-dialog-header';
  const heading = document.createElement('h2');
  heading.className = 'jdv-dialog-title';
  heading.textContent = title;
  const closeButton = createPill({ label: '', icon: 'x' });
  closeButton.setAttribute('aria-label', `Close ${title.toLowerCase()}`);
  closeButton.className = 'jdv-pill';
  header.append(heading, closeButton);

  const viewport = document.createElement('div');
  viewport.className = 'jdv-guide-viewport';
  const slides = [];
  const dots = [];
  for (const step of steps) {
    const slide = document.createElement('section');
    slide.className = 'jdv-guide-slide';
    const visual = document.createElement('div');
    visual.className = 'jdv-guide-visual';
    visual.setAttribute('aria-hidden', 'true');
    visual.innerHTML = (step.icons || []).map((name) => iconMarkup(name)).join('');
    const name = document.createElement('h3');
    name.textContent = step.title;
    const text = document.createElement('p');
    text.textContent = step.text;
    slide.append(visual, name, text);
    viewport.appendChild(slide);
    slides.push(slide);
  }

  const footer = document.createElement('div');
  footer.className = 'jdv-guide-footer';
  const previous = createPill({ label: 'Previous', icon: 'chevron-left' });
  const progress = document.createElement('div');
  progress.className = 'jdv-guide-progress';
  progress.setAttribute('aria-hidden', 'true');
  for (let index = 0; index < steps.length; index += 1) {
    const dot = document.createElement('span');
    dot.className = 'jdv-guide-dot';
    progress.appendChild(dot);
    dots.push(dot);
  }
  const next = createPill({ label: 'Next', icon: 'chevron-right', iconAfter: true });
  footer.append(previous, progress, next);

  card.append(header, viewport, footer);
  layer.appendChild(card);
  root.appendChild(layer);

  let step = 0;
  function show(index) {
    step = Math.max(0, Math.min(index, slides.length - 1));
    slides.forEach((slide, position) => {
      slide.hidden = position !== step;
    });
    dots.forEach((dot, position) => {
      dot.classList.toggle('is-active', position === step);
    });
    previous.disabled = step === 0;
    next.disabled = step === slides.length - 1;
  }

  const registration = owner.register({
    element: layer,
    modal: true,
    focusTarget: closeButton,
    onClose() {
      show(0);
    },
  });

  closeButton.addEventListener('click', () => owner.close({ returnFocus: true }));
  previous.addEventListener('click', () => show(step - 1));
  next.addEventListener('click', () => show(step + 1));

  show(0);

  return {
    registration,
    open({ trigger } = {}) {
      show(0);
      owner.open(registration, { trigger });
    },
  };
}

export function createCardDialog(root, owner, { title }) {
  const layer = document.createElement('div');
  layer.className = 'jdv-dialog';
  layer.setAttribute('role', 'dialog');
  layer.setAttribute('aria-modal', 'true');
  layer.setAttribute('aria-label', title);

  const card = document.createElement('div');
  card.className = 'jdv-dialog-card jdv-card-dialog';
  const header = document.createElement('div');
  header.className = 'jdv-dialog-header';
  const heading = document.createElement('h2');
  heading.className = 'jdv-dialog-title';
  heading.textContent = title;
  const closeButton = createPill({ label: '', icon: 'x' });
  closeButton.setAttribute('aria-label', `Close ${title.toLowerCase()}`);

  const body = document.createElement('div');
  body.className = 'jdv-dialog-body jdv-card-dialog-body';

  header.append(heading, closeButton);
  card.append(header, body);
  layer.appendChild(card);
  root.appendChild(layer);

  const registration = owner.register({
    element: layer,
    modal: true,
    focusTarget: closeButton,
  });
  closeButton.addEventListener('click', () => owner.close({ returnFocus: true }));

  return {
    registration,
    body,
    open({ trigger } = {}) {
      owner.open(registration, { trigger });
    },
  };
}

export function createCodeBox({ value, label = 'Embed code' }) {
  const input = document.createElement('input');
  input.type = 'text';
  input.className = 'jdv-code-box';
  input.readOnly = true;
  input.spellcheck = false;
  input.setAttribute('aria-label', label);
  input.value = value;
  input.addEventListener('focus', () => input.select());
  return {
    element: input,
    set value(next) { input.value = next; },
    get value() { return input.value; },
  };
}

export function mountOverlay(root, entry, handlers = {}) {
  const overlay = document.createElement('div');
  overlay.className = 'jdv-overlay';
  const groups = {
    left: document.createElement('div'),
    right: document.createElement('div'),
  };
  groups.left.className = 'jdv-overlay-group jdv-overlay-group--left';
  groups.right.className = 'jdv-overlay-group jdv-overlay-group--right';
  overlay.append(groups.left, groups.right);
  root.appendChild(overlay);

  const buttons = {};
  const buttonHandlers = handlers.buttons || {};
  for (const [name, config] of Object.entries(entry?.buttons || {})) {
    if (!config || typeof config !== 'object') continue;
    if (!(name in buttonHandlers)) continue;
    const group = config.group === 'right' ? groups.right : groups.left;
    const button = createOverlayButton({
      icon: config.icon,
      label: config.label,
      onClick: typeof buttonHandlers[name] === 'function' ? buttonHandlers[name] : null,
    });
    buttons[name] = button;
    group.appendChild(button);
  }

  const cluster = document.createElement('div');
  cluster.className = 'jdv-overlay-cluster';
  root.appendChild(cluster);
  const clusterButtons = {};
  const moveHandlers = handlers.cluster?.move || {};
  const moveEntry = entry?.cluster?.move || {};
  const movePad = document.createElement('div');
  movePad.className = 'jdv-move-pad';
  for (const name of ['forward', 'left', 'right', 'back']) {
    const config = moveEntry[name];
    if (!config || typeof config !== 'object') continue;
    if (!(name in moveHandlers)) continue;
    const button = createOverlayButton({
      icon: config.icon,
      label: config.label,
      cell: name,
    });
    clusterButtons[name] = button;
    movePad.appendChild(button);
  }
  const floatPad = document.createElement('div');
  floatPad.className = 'jdv-float-pad';
  const floatOrder = ['floatUp', 'floatDown'];
  for (const name of floatOrder) {
    const config = moveEntry[name];
    if (!config || typeof config !== 'object') continue;
    if (!(name in moveHandlers)) continue;
    const button = createOverlayButton({ icon: config.icon, label: config.label });
    clusterButtons[name] = button;
    floatPad.appendChild(button);
  }
  const turnPad = document.createElement('div');
  turnPad.className = 'jdv-turn-pad';
  const turnOrder = ['turnLeft', 'turnRight', 'reset'];
  for (const name of turnOrder) {
    const config = moveEntry[name];
    if (!config || typeof config !== 'object') continue;
    if (!(name in moveHandlers)) continue;
    const button = createOverlayButton({ icon: config.icon, label: config.label });
    clusterButtons[name] = button;
    turnPad.appendChild(button);
  }
  cluster.append(movePad, floatPad, turnPad);
  if (movePad.childElementCount === 0) movePad.remove();
  if (floatPad.childElementCount === 0) floatPad.remove();
  if (turnPad.childElementCount === 0) turnPad.remove();
  if (cluster.childElementCount === 0) cluster.remove();

  let zoom = null;
  if (entry?.cluster?.zoom && typeof handlers.cluster?.zoom === 'function') {
    zoom = createZoomControl({ onInput: handlers.cluster.zoom });
    root.appendChild(zoom.element);
  }

  const hasButtons = groups.left.childElementCount + groups.right.childElementCount > 0;
  if (!hasButtons) overlay.remove();

  return { overlay, groups, buttons, cluster, clusterButtons, zoom };
}
