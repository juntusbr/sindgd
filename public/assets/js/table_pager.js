(function () {
    const states = new WeakMap();

    function ensureStyles() {
        if (document.getElementById('sindgTablePagerStyles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'sindgTablePagerStyles';
        style.textContent = `
            .sindg-table-pager{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;padding:.75rem 1rem;border-top:1px solid var(--tblr-border-color,#dadfe5);background:var(--tblr-bg-surface,#fff)}
            .sindg-table-pager .form-select{width:auto;min-width:5rem}
            .sindg-table-pager-info{color:var(--tblr-secondary,#667085);font-size:.875rem}
            .sindg-table-pager-controls{display:flex;align-items:center;gap:.5rem}
            .sindg-table-pager-controls .pagination{margin:0}
            @media (max-width: 576px){.sindg-table-pager{align-items:flex-start}.sindg-table-pager-controls{width:100%;justify-content:space-between}}
            th.sindg-sortable{cursor:pointer;user-select:none;white-space:nowrap}
            th.sindg-sortable::after{content:' ⇅';opacity:.3;font-size:.75em;font-style:normal}
            th.sindg-sortable[data-sort-dir="asc"]::after{content:' ↑';opacity:1}
            th.sindg-sortable[data-sort-dir="desc"]::after{content:' ↓';opacity:1}
        `;
        document.head.appendChild(style);
    }

    function tableRows(table) {
        return Array.from(table.tBodies[0]?.rows || []);
    }

    function isPlaceholderRow(row) {
        const cells = Array.from(row.cells || []);
        if (cells.length !== 1) {
            return false;
        }

        const text = cells[0].textContent.trim().toLowerCase();
        return cells[0].colSpan > 1 && (
            text.includes('nenhum')
            || text.includes('carregando')
            || text.includes('selecione')
        );
    }

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, value));
    }

    function pageButton(label, page, current, disabled, ariaLabel) {
        return `
            <li class="page-item${disabled ? ' disabled' : ''}${page === current && !disabled ? ' active' : ''}">
                <button class="page-link" type="button" data-page="${page}"${disabled ? ' tabindex="-1" disabled' : ''} aria-label="${ariaLabel || label}">${label}</button>
            </li>
        `;
    }

    function visiblePages(current, totalPages) {
        if (totalPages <= 5) {
            return Array.from({length: totalPages}, (_, index) => index + 1);
        }

        const pages = new Set([1, totalPages, current - 1, current, current + 1]);
        return Array.from(pages)
            .filter((page) => page >= 1 && page <= totalPages)
            .sort((a, b) => a - b);
    }

    function renderControls(state) {
        const {table, container} = state;
        const rows = tableRows(table);
        const dataRows = rows.filter((row) => !isPlaceholderRow(row));
        const total = dataRows.length;
        const pageSize = Number(state.pageSize);
        const totalPages = Math.max(1, Math.ceil(total / pageSize));
        state.page = clamp(Number(state.page) || 1, 1, totalPages);

        rows.forEach((row) => {
            if (isPlaceholderRow(row)) {
                row.classList.toggle('d-none', total > 0);
            }
        });

        dataRows.forEach((row, index) => {
            const show = index >= (state.page - 1) * pageSize && index < state.page * pageSize;
            row.classList.toggle('d-none', !show);
        });

        const start = total === 0 ? 0 : ((state.page - 1) * pageSize) + 1;
        const end = Math.min(state.page * pageSize, total);
        const pages = visiblePages(state.page, totalPages);
        const pageItems = [];
        let previousPage = 0;

        pages.forEach((page) => {
            if (previousPage && page - previousPage > 1) {
                pageItems.push('<li class="page-item disabled"><span class="page-link">...</span></li>');
            }
            pageItems.push(pageButton(String(page), page, state.page, false, `Página ${page}`));
            previousPage = page;
        });

        container.querySelector('[data-pager-info]').textContent = `Mostrando ${start} a ${end} de ${total} registros`;
        container.querySelector('[data-pager-pages]').innerHTML = [
            pageButton('‹', state.page - 1, state.page, state.page <= 1, 'Página anterior'),
            ...pageItems,
            pageButton('›', state.page + 1, state.page, state.page >= totalPages, 'Próxima página'),
        ].join('');
        container.hidden = total === 0;
    }

    function sortKey(text) {
        const clean = text.trim();
        if (clean === '') return null;
        const digits = clean.replace(/[^\d,.-]/g, '').replace(',', '.');
        if (digits === '' || digits === '-' || digits === '.') return null;
        const num = Number(digits);
        return isNaN(num) ? null : num;
    }

    function cellText(cell) {
        if (!cell) return '';
        return ('sortValue' in (cell.dataset || {})) ? cell.dataset.sortValue : (cell.textContent || '');
    }

    function applySorting(state) {
        const {table} = state;
        const tbody = table.tBodies[0];
        if (!tbody) return;

        const rows = Array.from(tbody.rows).filter((row) => !isPlaceholderRow(row));
        const {sortCol, sortDir} = state;

        rows.sort((a, b) => {
            const aText = cellText(a.cells[sortCol]).trim().toLowerCase();
            const bText = cellText(b.cells[sortCol]).trim().toLowerCase();
            const aNum = sortKey(aText);
            const bNum = sortKey(bText);
            const cmp = aNum !== null && bNum !== null
                ? aNum - bNum
                : aText.localeCompare(bText, 'pt-BR', {sensitivity: 'base'});
            return sortDir === 'asc' ? cmp : -cmp;
        });

        state.observer?.disconnect();
        rows.forEach((row) => tbody.appendChild(row));
        state.observer?.observe(tbody, {childList: true});
    }

    function initSorting(state) {
        if (state.table.dataset.sindgSort === 'false') return;
        const headerRow = state.table.tHead?.rows[0];
        if (!headerRow) return;

        Array.from(headerRow.cells).forEach((th, index) => {
            if (th.classList.contains('w-1') || th.dataset.sort === 'false' || !th.textContent.trim()) return;

            th.classList.add('sindg-sortable');

            th.addEventListener('click', () => {
                const next = state.sortCol === index && state.sortDir === 'asc' ? 'desc' : 'asc';
                state.sortCol = index;
                state.sortDir = next;

                Array.from(headerRow.cells).forEach((t) => { delete t.dataset.sortDir; });
                th.dataset.sortDir = next;

                applySorting(state);
                state.page = 1;
                renderControls(state);
            });
        });
    }

    function scheduleRefresh(state) {
        window.clearTimeout(state.refreshTimer);
        state.refreshTimer = window.setTimeout(() => renderControls(state), 0);
    }

    const apis = new WeakMap();

    function init(tableOrSelector, config) {
        ensureStyles();

        const table = typeof tableOrSelector === 'string'
            ? document.querySelector(tableOrSelector)
            : tableOrSelector;

        if (!table || states.has(table)) {
            return apis.get(table) || null;
        }

        const responsive = table.closest('.table-responsive');
        const anchor = responsive || table;
        const container = document.createElement('div');
        container.className = 'sindg-table-pager';
        container.innerHTML = `
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small">Mostrar</span>
                <select class="form-select form-select-sm" data-pager-size>
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <span class="text-muted small">registros</span>
            </div>
            <div class="sindg-table-pager-controls">
                <div class="sindg-table-pager-info" data-pager-info></div>
                <ul class="pagination pagination-sm" data-pager-pages></ul>
            </div>
        `;
        anchor.insertAdjacentElement('afterend', container);

        const state = {
            table,
            container,
            page: 1,
            pageSize: Number(table.dataset.pageSize || config?.pageSize || 10),
            refreshTimer: null,
            sortCol: null,
            sortDir: 'asc',
        };
        states.set(table, state);
        initSorting(state);

        const sizeSelect = container.querySelector('[data-pager-size]');
        if (![...sizeSelect.options].some((option) => Number(option.value) === state.pageSize)) {
            sizeSelect.insertAdjacentHTML('afterbegin', `<option value="${state.pageSize}">${state.pageSize}</option>`);
        }
        sizeSelect.value = String(state.pageSize);

        sizeSelect.addEventListener('change', () => {
            state.pageSize = Number(sizeSelect.value) || 10;
            state.page = 1;
            renderControls(state);
        });

        container.addEventListener('click', (event) => {
            const button = event.target.closest('[data-page]');
            if (!button || button.disabled) {
                return;
            }

            state.page = Number(button.dataset.page) || 1;
            renderControls(state);
        });

        const observer = new MutationObserver(() => {
            const totalPages = Math.max(1, Math.ceil(tableRows(table).length / state.pageSize));
            state.page = clamp(state.page, 1, totalPages);
            scheduleRefresh(state);
        });
        if (table.tBodies[0]) {
            observer.observe(table.tBodies[0], {childList: true});
        }
        state.observer = observer;

        renderControls(state);
        const api = {
            refresh: () => {
                if (state.sortCol !== null) {
                    applySorting(state);
                }
                renderControls(state);
            },
            setPage: (page) => {
                state.page = Number(page) || 1;
                renderControls(state);
            },
            reinitSort: () => {
                state.sortCol = null;
                state.sortDir = 'asc';
                initSorting(state);
            },
        };
        apis.set(table, api);
        return api;
    }

    function initAll(root) {
        (root || document).querySelectorAll('table[data-sindg-paginated]').forEach((table) => init(table));
    }

    document.addEventListener('DOMContentLoaded', () => initAll(document));

    window.SindGTablePager = {init, initAll};
}());
