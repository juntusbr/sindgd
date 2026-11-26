(function () {
    const controls = new WeakMap();
    const activeControls = new Set();
    let closeListenerAttached = false;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function normalize(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function ensureStyles() {
        if (document.getElementById('sindgSearchableSelectStyles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'sindgSearchableSelectStyles';
        style.textContent = `
            .sindg-searchable-field{position:relative}
            .sindg-searchable-field .sindg-searchable-input{padding-right:2.25rem;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right .75rem center;background-size:14px 14px}
            .sindg-searchable-options{position:absolute;z-index:1060;top:calc(100% + .25rem);left:0;right:0;max-height:14rem;overflow-y:auto;background:var(--tblr-bg-surface,#fff);border:1px solid var(--tblr-border-color,#dadfe5);border-radius:.375rem;box-shadow:0 .5rem 1rem rgba(0,0,0,.08)}
            .sindg-searchable-option{width:100%;padding:.5rem .75rem;border:0;background:transparent;text-align:left}
            .sindg-searchable-option:hover,.sindg-searchable-option:focus{background:rgba(249,115,22,.08);outline:0}
            .sindg-searchable-option.active{color:#F97316;font-weight:600}
            .sindg-searchable-chips{display:flex;flex-wrap:wrap;gap:.375rem;margin-top:.5rem}
            .sindg-searchable-chip{display:inline-flex;align-items:center;gap:.35rem;max-width:100%;padding:.25rem .5rem;border-radius:999px;background:rgba(249,115,22,.1);color:#9A3412;font-size:.8125rem}
            .sindg-searchable-chip button{border:0;background:transparent;color:inherit;line-height:1;padding:0}
        `;
        document.head.appendChild(style);
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => String(option.value)).filter((value) => value !== '');
    }

    function selectedOptions(select) {
        return Array.from(select.selectedOptions).filter((option) => option.value !== '');
    }

    function ensureCloseListener() {
        if (closeListenerAttached) {
            return;
        }

        closeListenerAttached = true;
        document.addEventListener('click', (event) => {
            const clickedInside = event.target.closest('.sindg-searchable-field');
            document.querySelectorAll('.sindg-searchable-field').forEach((field) => {
                if (!field.contains(event.target)) {
                    const options = field.querySelector('.sindg-searchable-options');
                    if (options) {
                        options.hidden = true;
                    }
                }
            });

            if (!clickedInside) {
                activeControls.forEach((control) => control.refresh());
            }
        });
    }

    function enhance(selectOrSelector, config) {
        ensureStyles();
        ensureCloseListener();

        const select = typeof selectOrSelector === 'string'
            ? document.querySelector(selectOrSelector)
            : selectOrSelector;

        if (!select) {
            return null;
        }

        const previous = controls.get(select);
        if (previous && previous.container) {
            previous.container.remove();
            activeControls.delete(previous);
        }

        const options = Object.assign({
            placeholder: 'Buscar...',
            emptyText: 'Nenhum resultado encontrado.',
            allowClear: false,
            multiple: select.multiple,
            maxResults: 50,
            showAllOnFocus: true,
            enableSearch: true,
        }, config || {});

        select.classList.add('d-none');
        const container = document.createElement('div');
        container.className = 'sindg-searchable-field';
        container.innerHTML = `
            <input class="form-control sindg-searchable-input" type="search" autocomplete="off" placeholder="${escapeHtml(options.placeholder)}">
            <div class="sindg-searchable-options" hidden></div>
            ${options.multiple ? '<div class="sindg-searchable-chips"></div>' : ''}
        `;
        select.insertAdjacentElement('afterend', container);

        const input = container.querySelector('.sindg-searchable-input');
        const menu = container.querySelector('.sindg-searchable-options');
        const chips = container.querySelector('.sindg-searchable-chips');

        if (!options.enableSearch) {
            input.readOnly = true;
        }

        function optionLabel(option) {
            return option.textContent.trim();
        }

        function optionSearchText(option) {
            return `${optionLabel(option)} ${option.dataset.search || ''}`;
        }

        function selectedLabel() {
            const current = selectedOptions(select)[0];
            return current ? optionLabel(current) : '';
        }

        function syncInput() {
            if (options.multiple) {
                input.value = '';
                return;
            }

            input.value = selectedLabel();
        }

        function syncSelect(values) {
            const selected = values.map(String);
            Array.from(select.options).forEach((option) => {
                option.selected = selected.includes(String(option.value));
            });
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function renderChips() {
            if (!chips) {
                return;
            }

            chips.innerHTML = selectedOptions(select).map((option) => `
                <span class="sindg-searchable-chip">
                    <span>${escapeHtml(optionLabel(option))}</span>
                    <button type="button" aria-label="Remover ${escapeHtml(optionLabel(option))}" data-remove-value="${escapeHtml(option.value)}">&times;</button>
                </span>
            `).join('');
        }

        function renderMenu(showAll = false) {
            const term = (!options.enableSearch || showAll) ? '' : normalize(input.value);
            const rows = Array.from(select.options)
                .filter((option) => option.value !== '')
                .filter((option) => !term || normalize(optionSearchText(option)).includes(term))
                .slice(0, options.maxResults);
            const selected = selectedValues(select);
            const clearButton = options.allowClear && selected.length > 0
                ? '<button class="sindg-searchable-option text-muted" type="button" data-clear-selection="1">Limpar seleção</button>'
                : '';

            if (rows.length === 0) {
                menu.innerHTML = clearButton + `<div class="p-2 text-muted small">${escapeHtml(options.emptyText)}</div>`;
            } else {
                menu.innerHTML = clearButton + rows.map((option) => `
                    <button class="sindg-searchable-option${selected.includes(String(option.value)) ? ' active' : ''}" type="button" data-select-value="${escapeHtml(option.value)}">
                        ${escapeHtml(optionLabel(option))}
                    </button>
                `).join('');
            }

            menu.hidden = false;
        }

        input.addEventListener('focus', () => {
            const shouldShowAll = !options.enableSearch
                || (options.showAllOnFocus && !options.multiple && input.value === selectedLabel());
            renderMenu(shouldShowAll);

            if (shouldShowAll && options.enableSearch) {
                input.select();
            }
        });
        input.addEventListener('click', () => {
            if (!options.enableSearch || (options.showAllOnFocus && !options.multiple && input.value === selectedLabel())) {
                renderMenu(true);
            }
        });
        input.addEventListener('input', () => renderMenu(!options.enableSearch));
        menu.addEventListener('click', (event) => {
            if (event.target.closest('[data-clear-selection]')) {
                syncSelect([]);
                syncInput();
                renderChips();
                menu.hidden = true;
                return;
            }

            const button = event.target.closest('[data-select-value]');
            if (!button) {
                return;
            }

            const value = String(button.dataset.selectValue);
            if (options.multiple) {
                syncSelect(Array.from(new Set([...selectedValues(select), value])));
                input.value = '';
                renderChips();
                renderMenu();
                return;
            }

            syncSelect([value]);
            syncInput();
            menu.hidden = true;
        });

        if (chips) {
            chips.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-value]');
                if (!button) {
                    return;
                }

                syncSelect(selectedValues(select).filter((value) => value !== String(button.dataset.removeValue)));
                renderChips();
                renderMenu();
            });
        }

        const api = {
            container,
            refresh: () => {
                syncInput();
                renderChips();
            },
            setDisabled: (disabled) => {
                input.disabled = Boolean(disabled);
                input.classList.toggle('bg-muted-lt', Boolean(disabled));
            },
        };

        controls.set(select, api);
        activeControls.add(api);
        syncInput();
        renderChips();
        return api;
    }

    function refreshAll() {
        activeControls.forEach((control) => control.refresh());
    }

    function autoEnhanceAll(selector = 'select.form-select') {
        document.querySelectorAll(selector).forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) {
                return;
            }

            if (
                select.dataset.nativeSelect === '1'
                || select.dataset.searchable === '0'
                || select.dataset.searchableEnhanced === '1'
            ) {
                return;
            }

            if (select.classList.contains('d-none') || select.hidden || select.multiple || Number(select.size || 0) > 1) {
                return;
            }

            if (select.closest('.searchable-field') || select.closest('.sindg-searchable-field')) {
                return;
            }

            const optionCount = Array.from(select.options).filter((option) => option.value !== '').length;
            const forceSearchable = select.dataset.searchable === '1' || select.dataset.searchableSelect === '1';
            const enableSearch = forceSearchable || optionCount > 8;
            const placeholder = enableSearch ? 'Buscar ou selecionar...' : 'Selecionar...';
            enhance(select, {
                placeholder,
                allowClear: !select.required,
                enableSearch,
            });
            select.dataset.searchableEnhanced = '1';
        });
    }

    window.SindGSearchableSelect = {enhance, refreshAll, autoEnhanceAll};

    document.addEventListener('DOMContentLoaded', () => {
        autoEnhanceAll();
    });
}());
