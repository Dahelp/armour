/* Native GET filtering remains available without JavaScript. */
(() => {
    const root = document.querySelector('[data-equipment-catalog]');
    if (!root) return;
    const form = root.querySelector('form');
    const toggle = root.querySelector('.equipment-catalog__mobile-toggle');
    const mobile = window.matchMedia('(max-width: 700px)');
    const sync = () => {
        toggle.hidden = !mobile.matches;
        form.hidden = mobile.matches;
        toggle.setAttribute('aria-expanded', String(!form.hidden));
    };
    sync();
    mobile.addEventListener('change', sync);
    toggle.addEventListener('click', () => {
        form.hidden = !form.hidden;
        toggle.setAttribute('aria-expanded', String(!form.hidden));
    });
    const facets = [...root.querySelectorAll('.equipment-catalog__facet')];
    facets.forEach(facet => {
        facet.addEventListener('toggle', () => {
            if (facet.open) facets.forEach(other => { if (other !== facet) other.open = false; });
        });
        facet.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                facet.open = false;
                facet.querySelector('summary').focus();
            }
        });
        const options = facet.querySelector('.equipment-catalog__options');
        if (options.querySelectorAll('input').length > 8) {
            const search = document.createElement('input');
            search.type = 'search';
            search.placeholder = 'Найти значение';
            search.setAttribute('aria-label', 'Поиск: ' + facet.querySelector('legend').textContent);
            const empty = document.createElement('p');
            empty.textContent = 'Значений не найдено';
            empty.hidden = true;
            options.prepend(search);
            options.append(empty);
            search.addEventListener('input', () => {
                let count = 0;
                options.querySelectorAll('label').forEach(label => {
                    label.hidden = !label.textContent.toLocaleLowerCase('ru').includes(search.value.trim().toLocaleLowerCase('ru'));
                    if (!label.hidden) count++;
                });
                empty.hidden = count > 0;
            });
        }
    });
    document.addEventListener('click', event => {
        facets.forEach(facet => { if (!facet.contains(event.target)) facet.open = false; });
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        const data = new FormData(form);
        const url = new URL(form.action, window.location.href);
        const selected = data.getAll('filter[]');
        if (selected.length) url.searchParams.set('filter', selected.join(','));
        if (data.get('stock')) url.searchParams.set('stock', '1');
        if (data.get('sort')) url.searchParams.set('sort', data.get('sort'));
        window.location.assign(url.pathname + url.search + url.hash);
    });
})();
