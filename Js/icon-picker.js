(() => {
  const picker = document.querySelector('[data-icon-picker]');
  if (!picker) return;

  const input = picker.querySelector('#category-icon');
  const toggle = picker.querySelector('#category-icon-toggle');
  const preview = picker.querySelector('#category-icon-preview');
  const name = picker.querySelector('#category-icon-name');
  const panel = picker.querySelector('#category-icon-panel');
  const search = picker.querySelector('#category-icon-search');
  const choices = Array.from(picker.querySelectorAll('[data-icon]'));
  const searchable = choices.filter(choice => choice.hasAttribute('data-search'));
  const empty = picker.querySelector('[data-icon-empty]');
  const normalize = value => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');

  function filter() {
    const terms = normalize(search.value.trim()).split(/\s+/);
    searchable.forEach(choice => {
      const keywords = normalize(choice.dataset.search);
      choice.hidden = !terms.every(term => keywords.includes(term));
    });
    empty.hidden = searchable.some(choice => !choice.hidden);
  }

  function setOpen(open) {
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    if (open) {
      search.value = '';
      filter();
      search.focus();
    } else {
      toggle.focus();
    }
  }

  function select(choice) {
    const { icon, name: label } = choice.dataset;
    input.value = icon;
    preview.className = choice.dataset.preview || icon;
    name.textContent = label;
    choices.forEach(option => option.setAttribute('aria-pressed', String(option === choice)));
    setOpen(false);
  }

  toggle.addEventListener('click', () => setOpen(panel.hidden));
  search.addEventListener('input', filter);
  search.addEventListener('keydown', event => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const first = searchable.find(choice => !choice.hidden);
    if (first) select(first);
  });
  choices.forEach(choice => choice.addEventListener('click', () => select(choice)));
  picker.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || panel.hidden) return;
    event.preventDefault();
    setOpen(false);
  });
})();
