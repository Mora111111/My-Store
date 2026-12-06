(() => {
    function bindAutocomplete(container, index) {
        const input = container.querySelector('input[name="search"]');
        const list = document.createElement('div');
        list.id = 'catalog-suggestions-' + index;
        list.className = 'catalog-suggestions';
        list.hidden = true;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', input.getAttribute('aria-label') || input.placeholder);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        container.append(list);

        let timer;
        let pending;
        let options = [];
        let selected = -1;

        function close() {
            clearTimeout(timer);
            pending?.abort();
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            list.replaceChildren();
            options = [];
            selected = -1;
        }

        function choose(index) {
            selected = (index + options.length) % options.length;
            options.forEach((option, position) => option.setAttribute('aria-selected', String(position === selected)));
            const active = options[selected];
            input.setAttribute('aria-activedescendant', active.id);
            active.scrollIntoView({block: 'nearest'});
        }

        function render(items) {
            for (const item of items) {
                if (!Number.isSafeInteger(item.id) || item.id <= 0) continue;
                const option = document.createElement('a');
                option.id = list.id + '-' + item.id;
                option.href = '/product?id=' + item.id;
                option.tabIndex = -1;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                const image = document.createElement('img');
                image.src = item.image;
                image.alt = '';
                const info = document.createElement('span');
                const title = document.createElement('strong');
                title.dir = 'auto';
                title.textContent = item.title;
                const price = document.createElement('small');
                price.textContent = [item.brand, window.formatMoneyNumber(item.price) + ' ' + item.currency].filter(Boolean).join(' · ');
                info.append(title, price);
                option.append(image, info);
                list.append(option);
                options.push(option);
            }
            if (options.length) {
                list.hidden = false;
                input.setAttribute('aria-expanded', 'true');
            }
        }

        input.addEventListener('input', () => {
            close();
            const query = input.value.trim();
            if ([...query].length < 2 || [...query].length > 100) return;
            timer = setTimeout(async () => {
                const request = new AbortController();
                pending = request;
                try {
                    const response = await fetch('/api/products/suggest?' + new URLSearchParams({q: query}), {signal: request.signal});
                    if (!response.ok) return;
                    const result = await response.json();
                    if (!request.signal.aborted && pending === request && document.activeElement === input && Array.isArray(result.items)) {
                        render(result.items);
                    }
                } catch {}
            }, 220);
        });

        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                if (!list.hidden) event.preventDefault();
                close();
            } else if (!list.hidden && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                event.preventDefault();
                choose(selected === -1 ? (event.key === 'ArrowDown' ? 0 : options.length - 1) : selected + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter' && selected >= 0 && !list.hidden) {
                event.preventDefault();
                window.location.assign(options[selected].href);
            }
        });
        container.addEventListener('focusout', event => {
            if (!container.contains(event.relatedTarget)) close();
        });
        list.addEventListener('pointerdown', event => event.preventDefault());
        document.addEventListener('pointerdown', event => {
            if (!container.contains(event.target)) close();
        });
    }

    document.querySelectorAll('[data-catalog-autocomplete]').forEach(bindAutocomplete);

    const form = document.getElementById('catalog-filters');
    if (!form) return;
    document.getElementById('catalog-sort').addEventListener('change', () => form.requestSubmit());
    form.querySelectorAll('[data-price-min]').forEach(button => {
        button.addEventListener('click', () => {
            form.elements.min_price.value = button.dataset.priceMin;
            form.elements.max_price.value = button.dataset.priceMax;
            form.requestSubmit();
        });
    });

    const sidebar = document.getElementById('catalog-sidebar');
    const toggle = document.querySelector('.catalog-drawer-toggle');
    const closeButton = sidebar.querySelector('.catalog-drawer-close');
    const backdrop = document.querySelector('.catalog-backdrop');
    const mobile = window.matchMedia('(max-width: 900px)');
    const page = sidebar.closest('.catalog-page');
    page.classList.add('catalog-drawer-ready');

    function setDrawer(open, restoreFocus = false) {
        const visible = mobile.matches && open;
        sidebar.inert = mobile.matches && !visible;
        sidebar.classList.toggle('catalog-drawer-open', visible);
        backdrop.hidden = !visible;
        toggle.setAttribute('aria-expanded', String(visible));
        if (visible) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            closeButton.focus();
        } else {
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
            if (restoreFocus) toggle.focus();
        }
    }
    toggle.addEventListener('click', () => setDrawer(true));
    closeButton.addEventListener('click', () => setDrawer(false, true));
    backdrop.addEventListener('click', () => setDrawer(false, true));
    mobile.addEventListener('change', () => setDrawer(false));
    sidebar.addEventListener('keydown', event => {
        if (!sidebar.classList.contains('catalog-drawer-open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setDrawer(false, true);
        } else if (event.key === 'Tab') {
            const fields = [...sidebar.querySelectorAll('button, input:not([type="hidden"]), select')];
            const first = fields[0];
            const last = fields[fields.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    setDrawer(false);
})();
