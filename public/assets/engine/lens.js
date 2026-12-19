export function createLens(container, { onChange }) {
  const label = document.createElement('label');
  label.className = 'jdv-lens-label';
  label.textContent = 'Time Lens';

  const select = document.createElement('select');
  select.className = 'jdv-lens-select';
  select.setAttribute('aria-label', 'Time Lens window');
  label.appendChild(select);
  container.appendChild(label);

  let selectedId = null;
  select.addEventListener('change', () => {
    if (select.selectedIndex >= 0 && select.value !== selectedId) {
      selectedId = select.value;
      onChange(select.value);
    }
  });

  return {
    setWindow(window) {
      const option = document.createElement('option');
      option.value = window.id;
      option.textContent = window.label;
      select.replaceChildren(option);
      select.value = window.id;
      selectedId = window.id;
    },
    clear() {
      select.replaceChildren();
      selectedId = null;
    },
  };
}
