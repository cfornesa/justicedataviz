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

export function createPlaque(container, { onClose }) {
  const aside = document.createElement('aside');
  aside.className = 'jdv-plaque';
  aside.setAttribute('role', 'dialog');
  aside.setAttribute('aria-modal', 'false');
  aside.setAttribute('aria-label', 'Record details');
  aside.hidden = true;

  const closeButton = document.createElement('button');
  closeButton.type = 'button';
  closeButton.className = 'jdv-plaque-close';
  closeButton.setAttribute('aria-label', 'Close record plaque');
  closeButton.textContent = '×';

  const photoSlot = document.createElement('div');
  photoSlot.className = 'jdv-plaque-photo';

  const name = document.createElement('h2');
  name.className = 'jdv-plaque-name';

  const fields = document.createElement('dl');
  fields.className = 'jdv-plaque-fields';

  const storyWrap = document.createElement('p');
  storyWrap.className = 'jdv-plaque-story';
  const story = document.createElement('a');
  story.target = '_blank';
  story.rel = 'noopener noreferrer';
  story.textContent = 'Read news story';
  storyWrap.appendChild(story);

  const note = document.createElement('p');
  note.className = 'jdv-plaque-note';
  aside.append(closeButton, photoSlot, name, fields, storyWrap, note);
  container.appendChild(aside);

  let recordIndex = null;

  function close() {
    if (recordIndex === null) return;
    recordIndex = null;
    aside.hidden = true;
    photoSlot.replaceChildren();
    onClose();
  }

  closeButton.addEventListener('click', close);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && recordIndex !== null) {
      event.preventDefault();
      close();
    }
  });

  return {
    open(record, index, builder) {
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
      aside.hidden = false;
      closeButton.focus({ preventScroll: true });
    },
    setPhoto(image, altText) {
      photoSlot.replaceChildren();
      if (!image || recordIndex === null) return;
      image.className = 'jdv-plaque-image';
      image.alt = text(altText);
      image.referrerPolicy = 'no-referrer';
      photoSlot.appendChild(image);
    },
    close,
    getState() {
      return { open: recordIndex !== null, recordIndex };
    },
  };
}
