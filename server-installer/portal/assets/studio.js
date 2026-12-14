/* Sidebar and keyboard navigation. The existing section controller owns tab state. */
(() => {
    const one = selector => document.querySelector(selector);
    const all = selector => Array.from(document.querySelectorAll(selector));
    if (!one('.workspace')) return;

    const drawer = one('.nav-trigger');
    const menu = one('#navigation');
    const dialog = one('.jump-dialog');
    const search = one('#jump-query');
    const options = all('.jump-dialog [data-jump]');
    const heading = one('[data-heading]');
    const names = {
        overview:'Store overview', catalog:'Product catalog', promos:'Store promotions',
        media:'Display media', design:'Display design', scanners:'Connected scanners',
        source:'Data source',devices:'App update',activity:'Activity reports',settings:'Store settings'
    };
    const mobile = matchMedia('(max-width: 900px)');
    function showMenu(on) {
        document.body.classList.toggle('menu-open',on);
        drawer.setAttribute('aria-expanded',String(on));
        drawer.setAttribute('aria-label',on?'Close navigation':'Open navigation');
        if (on) one('.tab-btn.active')?.focus();
    }
    drawer.addEventListener('click',()=>showMenu(!document.body.classList.contains('menu-open')));
    one('.nav-shade').addEventListener('click',()=>showMenu(false));
    mobile.addEventListener('change',()=>showMenu(false));

    function title(name) {
        heading.textContent = names[name] || names.overview;
        const tab = menu.querySelector('.tab-btn.active');
        // Keep the selected section visible after a reload or a keyboard jump.
        if (!mobile.matches) tab?.scrollIntoView({block:'nearest', inline:'nearest'});
        let group = tab;
        while (group && !group.classList.contains('section-label')) group = group.previousElementSibling;
        one('[data-section]').textContent = group ? group.textContent : 'Workspace';
        document.title = heading.textContent + ' – Price Verifier';
        if (name === 'overview') refreshCounts();
    }
    document.addEventListener('pv:section',e=>{
        title(e.detail);
        window.scrollTo(0,0);
        if (mobile.matches && document.body.classList.contains('menu-open')) {
            showMenu(false);
            drawer.focus();
        }
    });
    all('[data-jump]').forEach(button=>button.addEventListener('click',()=>{
        if (dialog.open) dialog.close();
        const link = menu.querySelector('[data-tab="'+button.dataset.jump+'"]');
        if (link) link.click();
    }));
    function filter() {
        const text = search.value.toLowerCase().trim();
        options.forEach(el=>{ el.hidden = !el.textContent.toLowerCase().includes(text); });
        dialog.querySelector('p').hidden = options.some(el=>!el.hidden);
    }
    function jump() {
        if (!dialog.open) dialog.showModal();
        search.value = '';
        filter();
        search.focus();
    }
    one('[data-command]').addEventListener('click',jump);
    search.addEventListener('input',filter);
    search.addEventListener('keydown',e=>{
        if (e.key==='Enter') options.find(el=>!el.hidden)?.click();
    });
    document.addEventListener('keydown',e=>{
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase()==='k') { e.preventDefault(); jump(); }
        if (e.key==='Escape') showMenu(false);
    });
    if (document.body.dataset.role==='viewer') {
        all('main form[method="post"] button[type="submit"]').forEach(button=>{
            button.disabled=true;
            button.title='Read-only account';
        });
    }
    let pending = false;
    async function refreshCounts() {
        if (document.hidden || pending) return;
        pending=true;
        try {
            const response = await fetch(window.PV_CONFIG.endpoint+'?overview_status=1',{cache:'no-store'});
            if (!response.ok) throw new Error();
            const state = await response.json();
            one('[data-live-count]').textContent = state.online+' online';
            one('[data-count-scanners]').textContent = state.online+' / '+state.total;
        } catch (_) {one('[data-live-count]').textContent='Status unavailable';}
        finally {pending=false;}
    }
    setInterval(refreshCounts,6000);
    title(one('.tab-btn.active')?.dataset.tab);
})();
/* Preview a small text sample using the same PHP mapping as the real upload. */
(() => {
    const form = document.querySelector('form[data-catalog-upload]');
    if (!form || document.body.dataset.role === 'viewer') return;
    const file = form.querySelector('input[type=file]');
    const format = form.elements.catalog_format;
    const places = form.elements.price_places;
    const mapping = form.querySelector('[data-positions]');
    const columns = Array.from(mapping.querySelectorAll('input'));
    const preview = form.querySelector('[data-import-preview]');
    const submit = form.querySelector('button[type=submit]');
    const key = 'catalog-columns:' + location.pathname;
    try {
        const saved = JSON.parse(localStorage.getItem(key) || '{}');
        columns.forEach(input => { if (saved[input.name] !== undefined) input.value = saved[input.name]; });
    } catch (_) {}
    let generation = 0, timer;
    function displayFields(fields) {
        if (!fields?.length || format.value === 'headers') return;
        const list = document.createElement('div');
        list.className = 'raw-fields';
        fields.forEach((text, index) => {
            const chip = document.createElement('span');
            const number = document.createElement('b');
            number.textContent = index + 1;
            chip.append(number, text || '(empty)');
            list.append(chip);
        });
        preview.append('First record', list);
    }
    async function sample(selected, id) {
        const body = new FormData(form);
        body.delete(file.name);
        body.set('action','catalog_preview');
        body.set('sample',selected.slice(0,65536),'sample.txt');
        try {
            const response = await fetch(window.PV_CONFIG.endpoint, {method:'POST',body});
            const data = await response.json();
            if (id !== generation) return;
            preview.replaceChildren();
            displayFields(data.fields || data.rows?.[0]?.fields);
            if (data.error) {
                preview.append(data.error);
                return;
            }
            for (const row of data.rows) {
                const item = document.createElement('div');
                item.className = 'sample-item';
                const price = document.createElement('strong');
                price.textContent = row.valid ? row.raw + ' → ₱' + row.item.price : 'Check this row';
                item.append(row.item ? row.item.barcode + ' / ' + row.item.name : 'Missing barcode or name', price);
                preview.append(item);
            }
            submit.disabled = !data.rows.some(row => row.valid);
        } catch (_) {
            if (id === generation) preview.textContent = 'Preview unavailable. Reselect the file to try again.';
        }
    }
    function update(event) {
        const positional = format.value !== 'headers';
        mapping.hidden = !positional;
        columns.forEach((input, i) => {
            input.disabled = !positional;
            input.required = positional && i < 3;
        });
        if (event?.target === format) places.value = positional ? '' : '0';
        const selected = file.files[0];
        const id = ++generation;
        clearTimeout(timer);
        preview.replaceChildren();
        const custom = positional || places.value !== '0';
        submit.disabled = custom;
        if (!selected) return;
        if (/\.xlsx?$/i.test(selected.name)) {
            if (custom) preview.textContent = 'For Excel, choose column names and prices as written.';
            return;
        }
        preview.textContent = 'Reading sample…';
        timer = setTimeout(() => sample(selected, id), 220);
    }
    form.addEventListener('input',update);
    form.addEventListener('submit',event => {
        if (event.defaultPrevented || mapping.hidden) return;
        try {
            const saved = {};
            columns.forEach(input => { saved[input.name] = input.value; });
            localStorage.setItem(key,JSON.stringify(saved));
        } catch (_) {}
    });
    update();
})();

/* Watched folders: show only the fields for the chosen mode. */
(() => {
    const form = document.querySelector('form[data-watch-form]');
    if (!form) return;
    const catalog = form.querySelector('[data-watch-catalog]');
    const options = form.querySelector('[data-watch-catalog-options]');
    function update() {
        const mode = (form.querySelector('input[name=watch_mode]:checked') || {}).value || 'off';
        form.querySelectorAll('[data-watch-show]').forEach(el => {
            el.hidden = !el.dataset.watchShow.split(' ').includes(mode);
        });
        options.hidden = !catalog.checked;
    }
    form.addEventListener('change', update);
    update();
})();