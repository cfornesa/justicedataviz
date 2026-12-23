import { createPill, createPillRow } from '../design/overlay.js?v=1.4.0';
import { PROFILE_IMAGES } from './textures.js?v=1.5.0';

const DEFAULT_IMAGE_NOTE = 'Default image. No photo is shown for this person.';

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

function profileUrl(variant) {
  if (variant === 'male' || variant === 'female') return PROFILE_IMAGES[variant];
  return PROFILE_IMAGES.unidentified;
}

export function createRecordView(root, owner, { onNavigate } = {}) {
  const layer = document.createElement('div');
  layer.className = 'jdv-dialog';
  layer.setAttribute('role', 'dialog');
  layer.setAttribute('aria-modal', 'true');
  layer.setAttribute('aria-label', 'Record details');

  const card = document.createElement('div');
  card.className = 'jdv-dialog-card jdv-record-card';

  const header = document.createElement('div');
  header.className = 'jdv-dialog-header';
  const pills = createPillRow();
  const position = createPill({ label: '', staticText: true });
  const previous = createPill({ label: 'Previous', icon: 'chevron-left' });
  const next = createPill({ label: 'Next', icon: 'chevron-right', iconAfter: true });
  const closeButton = createPill({ label: '', icon: 'x' });
  closeButton.setAttribute('aria-label', 'Close record view');
  pills.append(position, previous, next, closeButton);
  header.appendChild(pills);

  const body = document.createElement('div');
  body.className = 'jdv-dialog-body';

  const photoSlot = document.createElement('div');
  photoSlot.className = 'jdv-record-photo';

  const imageNote = document.createElement('p');
  imageNote.className = 'jdv-record-imagenote';
  imageNote.hidden = true;

  const name = document.createElement('h2');
  name.className = 'jdv-record-name';

  const fields = document.createElement('dl');
  fields.className = 'jdv-record-fields';

  const storyWrap = document.createElement('p');
  storyWrap.className = 'jdv-record-story';
  const story = document.createElement('a');
  story.target = '_blank';
  story.rel = 'noopener noreferrer';
  story.textContent = 'Read news story';
  storyWrap.appendChild(story);

  const note = document.createElement('p');
  note.className = 'jdv-record-note';
  body.append(photoSlot, imageNote, name, fields, storyWrap, note);
  card.append(header, body);
  layer.appendChild(card);
  root.appendChild(layer);

  const registration = owner.register({
    element: layer,
    modal: true,
    focusTarget: closeButton,
  });

  let recordIndex = null;

  closeButton.addEventListener('click', () => owner.close({ returnFocus: true }));
  previous.addEventListener('click', () => {
    if (recordIndex !== null && typeof onNavigate === 'function') onNavigate(recordIndex - 1);
  });
  next.addEventListener('click', () => {
    if (recordIndex !== null && typeof onNavigate === 'function') onNavigate(recordIndex + 1);
  });

  function focusables() {
    return Array.from(layer.querySelectorAll('button:not([disabled]), a[href]'));
  }

  // While the record view is open, Tab stays inside the dialog, and Arrow Left and
  // Right step through the records without moving the camera.
  layer.addEventListener('keydown', (event) => {
    if (!owner.isOpen(registration)) return;
    if (event.key === 'ArrowLeft') {
      event.preventDefault();
      if (!previous.disabled) previous.click();
    } else if (event.key === 'ArrowRight') {
      event.preventDefault();
      if (!next.disabled) next.click();
    } else if (event.key === 'Tab') {
      const items = focusables();
      if (items.length === 0) {
        event.preventDefault();
        return;
      }
      const first = items[0];
      const last = items[items.length - 1];
      const active = document.activeElement;
      if (!layer.contains(active)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus({ preventScroll: true });
      } else if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus({ preventScroll: true });
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus({ preventScroll: true });
      }
    }
  });

  function fill(record, index, display, builder) {
    recordIndex = index;
    name.textContent = text(builder.name(record));
    photoSlot.replaceChildren();
    imageNote.hidden = true;
    fields.replaceChildren();

    for (const row of builder.plaqueFields(record) || []) {
      if (!Array.isArray(row) || row.length < 2) continue;
      const label = text(row[0]);
      const value = text(row[1]);
      if (!label || !value) continue;
      const dt = document.createElement('dt');
      const dd = document.createElement('dd');
      dt.textContent = label;
      dd.textContent = value;
      fields.append(dt, dd);
    }

    const storyUrl = safeHttpUrl(builder.storyUrl(record));
    storyWrap.hidden = storyUrl === '';
    if (storyUrl) story.href = storyUrl;
    else story.removeAttribute('href');

    const plaqueNote = text(builder.plaqueNote);
    note.hidden = plaqueNote === '';
    note.textContent = plaqueNote;

    position.textContent = display.total > 0 ? `Record ${display.position} of ${display.total}` : '';
    previous.disabled = display.position <= 1;
    next.disabled = display.position >= display.total;

    // Filling a record can hide the focused element (the story link) or disable the
    // focused step button; keep focus inside the dialog when that happens.
    if (owner.isOpen(registration) && !layer.contains(document.activeElement)) {
      closeButton.focus({ preventScroll: true });
    }
  }

  return {
    registration,
    open(record, index, display, builder, { trigger } = {}) {
      fill(record, index, display, builder);
      owner.open(registration, { trigger });
    },
    show(record, index, display, builder) {
      fill(record, index, display, builder);
    },
    setPhoto(image, altText) {
      imageNote.hidden = true;
      photoSlot.replaceChildren();
      if (!image || recordIndex === null) return;
      image.className = 'jdv-record-image';
      image.alt = text(altText);
      image.referrerPolicy = 'no-referrer';
      photoSlot.appendChild(image);
    },
    setDefaultImage(variant) {
      imageNote.hidden = false;
      imageNote.textContent = DEFAULT_IMAGE_NOTE;
      photoSlot.replaceChildren();
      if (recordIndex === null) return;
      const image = document.createElement('img');
      image.className = 'jdv-record-image';
      image.alt = DEFAULT_IMAGE_NOTE;
      image.src = profileUrl(variant);
      photoSlot.appendChild(image);
    },
    close() {
      owner.closeIf(registration, { returnFocus: true });
    },
    getState() {
      return { open: owner.isOpen(registration), recordIndex };
    },
  };
}
