import { createPill, createPillRow } from '../design/overlay.js?v=1.3.0';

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
  body.append(photoSlot, name, fields, storyWrap, note);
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

  function fill(record, index, total, builder) {
    recordIndex = index;
    name.textContent = text(builder.name(record)) || 'Name withheld';
    photoSlot.replaceChildren();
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

    position.textContent = total > 0 ? `Record ${index + 1} of ${total}` : '';
    previous.disabled = index <= 0;
    next.disabled = index >= total - 1;
  }

  return {
    registration,
    open(record, index, total, builder, { trigger } = {}) {
      fill(record, index, total, builder);
      owner.open(registration, { trigger });
    },
    show(record, index, total, builder) {
      fill(record, index, total, builder);
    },
    setPhoto(image, altText) {
      photoSlot.replaceChildren();
      if (!image || recordIndex === null) return;
      image.className = 'jdv-record-image';
      image.alt = text(altText);
      image.referrerPolicy = 'no-referrer';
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
