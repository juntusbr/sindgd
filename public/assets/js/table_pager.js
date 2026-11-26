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
            .sindg-table-pager-top{border-top:none;border-bottom:1px solid var(--tblr-border-color,#dadfe5)}
            .sindg-table-pager .form-select{width:auto;min-width:5rem}
            .sindg-table-pager select.sindg-table-pager-size{display:inline-block;width:4.25rem!important;min-width:4.25rem!important;max-width:4.25rem!important;flex:0 0 4.25rem;padding-right:1.65rem}
            .sindg-table-pager-compact{padding:.5rem .75rem;gap:.5rem}
            .sindg-table-pager-compact select.sindg-table-pager-size{padding-top:.125rem;padding-bottom:.125rem;font-size:.8125rem}
            .sindg-table-pager-compact .sindg-table-pager-info{font-size:.8125rem}
            .sindg-table-pager-compact .pagination{--tblr-pagination-padding-x:.45rem;--tblr-pagination-padding-y:.2rem}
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

    function isGroupRow(row) {
        return row?.dataset?.groupRow === '1';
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
        const {table} = state;
        const pageSize = Number(state.pageSize);
        let total;
        let totalPages;

        if (state.serverSide) {
            total = Number(state.serverTotal) || 0;
            totalPages = Math.max(1, Number(state.serverTotalPages) || 1);
            state.page = clamp(Number(state.page) || 1, 1, totalPages);
        } else {
            const rows = tableRows(table);
            const dataRows = rows.filter((row) => !isPlaceholderRow(row) && !isGroupRow(row));
            total = dataRows.length;
            totalPages = Math.max(1, Math.ceil(total / pageSize));
            state.page = clamp(Number(state.page) || 1, 1, totalPages);

            rows.forEach((row) => {
                if (isPlaceholderRow(row)) {
                    row.classList.toggle('d-none', total > 0);
                }
            });

            let dataIndex = 0;
            let currentGroupRow = null;

            rows.forEach((row) => {
                if (isPlaceholderRow(row)) {
                    return;
                }

                if (isGroupRow(row)) {
                    currentGroupRow = row;
                    row.classList.add('d-none');
                    return;
                }

                const show = dataIndex >= (state.page - 1) * pageSize && dataIndex < state.page * pageSize;
                row.classList.toggle('d-none', !show);
                if (show && currentGroupRow) {
                    currentGroupRow.classList.remove('d-none');
                }
                dataIndex += 1;
            });
        }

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

        const infoText = `Mostrando ${start} a ${end} de ${total} registros`;
        const pagesHtml = [
            pageButton('‹', state.page - 1, state.page, state.page <= 1, 'Página anterior'),
            ...pageItems,
            pageButton('›', state.page + 1, state.page, state.page >= totalPages, 'Próxima página'),
        ].join('');

        state.containers.forEach((container) => {
            container.querySelector('[data-pager-info]').textContent = infoText;
            container.querySelector('[data-pager-pages]').innerHTML = pagesHtml;
            container.hidden = total === 0;
        });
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

        const rows = Array.from(tbody.rows).filter((row) => !isPlaceholderRow(row) && !isGroupRow(row));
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
                state.table.dataset.sortCol = String(index);
                state.table.dataset.sortDir = next;
                state.table.dataset.sortColName = (th.textContent || '').trim();

                Array.from(headerRow.cells).forEach((t) => { delete t.dataset.sortDir; });
                th.dataset.sortDir = next;

                state.page = 1;

                if (state.serverSide) {
                    state.onSortChange?.(state, th);
                } else {
                    applySorting(state);
                    renderControls(state);
                }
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

        const compact = Boolean(config?.compact || table.dataset.pagerCompact === 'true');

        function buildContainer(extraClass) {
            const el = document.createElement('div');
            el.className = `sindg-table-pager${compact ? ' sindg-table-pager-compact' : ''}${extraClass ? ' ' + extraClass : ''}`;
            el.innerHTML = `
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted small">Mostrar</span>
                    <select class="form-select form-select-sm sindg-table-pager-size" data-native-select="1" data-searchable="0" data-pager-size>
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
            return el;
        }

        const topContainer = buildContainer('sindg-table-pager-top');
        const bottomContainer = buildContainer();
        anchor.insertAdjacentElement('beforebegin', topContainer);
        anchor.insertAdjacentElement('afterend', bottomContainer);

        const state = {
            table,
            containers: [topContainer, bottomContainer],
            page: 1,
            pageSize: Number(table.dataset.pageSize || config?.pageSize || 10),
            refreshTimer: null,
            sortCol: null,
            sortDir: 'asc',
            serverSide: !!(config && config.serverSide),
            onPageChange: config?.onPageChange || null,
            onSortChange: config?.onSortChange || null,
            serverTotal: 0,
            serverTotalPages: 1,
        };
        states.set(table, state);
        initSorting(state);

        const sizeSelects = state.containers.map((container) => container.querySelector('[data-pager-size]'));

        function syncSizeSelects(value) {
            sizeSelects.forEach((select) => { select.value = String(value); });
        }

        sizeSelects.forEach((sizeSelect) => {
            if (![...sizeSelect.options].some((option) => Number(option.value) === state.pageSize)) {
                sizeSelect.insertAdjacentHTML('afterbegin', `<option value="${state.pageSize}">${state.pageSize}</option>`);
            }
        });
        syncSizeSelects(state.pageSize);

        sizeSelects.forEach((sizeSelect) => {
            sizeSelect.addEventListener('change', () => {
                state.pageSize = Number(sizeSelect.value) || 10;
                state.page = 1;
                syncSizeSelects(state.pageSize);
                if (state.serverSide) {
                    state.onPageChange?.(state);
                } else {
                    renderControls(state);
                }
            });
        });

        state.containers.forEach((container) => {
            container.addEventListener('click', (event) => {
                const button = event.target.closest('[data-page]');
                if (!button || button.disabled) {
                    return;
                }

                state.page = Number(button.dataset.page) || 1;
                if (state.serverSide) {
                    state.onPageChange?.(state);
                } else {
                    renderControls(state);
                }
            });
        });

        if (!state.serverSide && table.tBodies[0]) {
            const observer = new MutationObserver(() => {
                const totalRows = tableRows(table).filter((row) => !isPlaceholderRow(row) && !isGroupRow(row)).length;
                const totalPages = Math.max(1, Math.ceil(totalRows / state.pageSize));
                state.page = clamp(state.page, 1, totalPages);
                scheduleRefresh(state);
            });
            observer.observe(table.tBodies[0], {childList: true});
            state.observer = observer;
        }

        renderControls(state);
        const api = {
            refresh: () => {
                if (state.serverSide) {
                    renderControls(state);
                    return;
                }
                if (state.sortCol !== null) {
                    applySorting(state);
                }
                renderControls(state);
            },
            setPage: (page) => {
                state.page = Number(page) || 1;
                if (state.serverSide) {
                    state.onPageChange?.(state);
                } else {
                    renderControls(state);
                }
            },
            // Modo servidor: a página chama isto após receber a resposta da API,
            // com a página/tbody já atualizados — só recalcula os botões/contagem.
            setServerData: (meta) => {
                state.page = Number(meta?.page) || state.page;
                state.pageSize = Number(meta?.per_page) || state.pageSize;
                state.serverTotal = Number(meta?.total) || 0;
                state.serverTotalPages = Number(meta?.total_pages) || Math.max(1, Math.ceil(state.serverTotal / state.pageSize));
                syncSizeSelects(state.pageSize);
                renderControls(state);
            },
            reinitSort: () => {
                state.sortCol = null;
                state.sortDir = 'asc';
                delete state.table.dataset.sortCol;
                delete state.table.dataset.sortDir;
                delete state.table.dataset.sortColName;
                initSorting(state);
            },
            getSortState: () => {
                if (state.sortCol === null) {
                    return null;
                }

                const header = state.table.tHead?.rows[0]?.cells[state.sortCol] || null;
                return {
                    colIndex: state.sortCol,
                    direction: state.sortDir,
                    header: header ? (header.textContent || '').trim() : '',
                };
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
