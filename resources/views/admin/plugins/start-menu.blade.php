<?php /* SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */ ?>
<section class="admin-card" id="plugin-start" aria-labelledby="plugin-start-title">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 id="plugin-start-title" class="text-lg font-semibold">{{ __('Plugin Start') }}</h2>
            <p class="text-sm text-gray-600">{{ __('Open tools provided by enabled plugins without leaving this page.') }}</p>
        </div>
        <button type="button" id="plugin-start-open" class="admin-button admin-button-primary">{{ __('Start') }}</button>
    </div>
    <div id="plugin-start-panel" class="mt-4 grid gap-4 md:grid-cols-[minmax(14rem,0.8fr)_minmax(0,2fr)]" hidden>
        <nav id="plugin-start-menu" aria-label="{{ __('Plugin applications') }}" class="rounded border p-3"></nav>
        <section aria-live="polite" aria-label="{{ __('Plugin application content') }}" class="min-h-48 rounded border p-4">
            <div id="plugin-start-content" class="text-sm text-gray-600">{{ __('Choose an application from Start.') }}</div>
        </section>
    </div>
    <p id="plugin-start-error" class="mt-2 text-sm text-red-700" role="alert"></p>
</section>
<script>
(() => {
    const root = document.getElementById('plugin-start');
    if (!root) return;
    const open = root.querySelector('#plugin-start-open');
    const panel = root.querySelector('#plugin-start-panel');
    const menu = root.querySelector('#plugin-start-menu');
    const content = root.querySelector('#plugin-start-content');
    const error = root.querySelector('#plugin-start-error');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let loaded = false;
    const button = (label, fn) => {
        const el = document.createElement('button');
        el.type = 'button'; el.className = 'block w-full rounded px-3 py-2 text-left hover:bg-gray-100';
        el.textContent = label; el.addEventListener('click', fn); return el;
    };
    const renderNodes = (nodes, parent, plugin) => {
        for (const node of nodes) {
            if (Array.isArray(node.children) && node.children.length) {
                const group = document.createElement('details');
                group.className = 'my-1';
                const summary = document.createElement('summary');
                summary.className = 'cursor-pointer rounded px-3 py-2 font-medium';
                summary.textContent = node.label;
                group.append(summary);
                const children = document.createElement('div');
                children.className = 'ml-3 border-l pl-2';
                renderNodes(node.children, children, plugin);
                group.append(children); parent.append(group);
            } else {
                parent.append(button(node.label, () => runAction(plugin, node.action)));
            }
        }
    };
    async function loadMenu() {
        error.textContent = ''; menu.replaceChildren();
        const response = await fetch('{{ url('/dashboard/plugin-start/menu') }}', {headers:{Accept:'application/json'}, credentials:'same-origin'});
        if (!response.ok) throw new Error('Unable to load plugin menu.');
        const data = await response.json();
        for (const plugin of (data.plugins || [])) {
            const group = document.createElement('section'); group.className = 'mb-4';
            const heading = document.createElement('h3'); heading.className = 'mb-2 font-semibold'; heading.textContent = plugin.label;
            group.append(heading); renderNodes(plugin.menu || [], group, plugin.plugin); menu.append(group);
        }
        if (!menu.childElementCount) menu.textContent = 'No enabled plugins currently provide a Start menu.';
        loaded = true;
    }
    async function runAction(plugin, action) {
        error.textContent = ''; content.textContent = 'Loading…';
        try {
            const response = await fetch('{{ url('/dashboard/plugin-start') }}/' + encodeURIComponent(plugin) + '/' + encodeURIComponent(action), {
                method:'POST', credentials:'same-origin',
                headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
                body:JSON.stringify({arguments:{}})
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Plugin action failed.');
            content.innerHTML = data.html || '';
        } catch (e) { content.textContent = ''; error.textContent = e.message || 'Plugin action failed.'; }
    }
    open.addEventListener('click', async () => {
        panel.hidden = !panel.hidden;
        if (!panel.hidden && !loaded) {
            open.disabled = true;
            try { await loadMenu(); } catch (e) { error.textContent = e.message || 'Unable to load plugin menu.'; }
            finally { open.disabled = false; }
        }
    });
})();
</script>
