(function () {
    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function cleanDocument(value) {
        return String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    }

    function copyToClipboard(value) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(value);
        }

        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();

        try {
            document.execCommand('copy');
            return Promise.resolve();
        } catch (error) {
            return Promise.reject(error);
        } finally {
            textarea.remove();
        }
    }

    function labelFor(value, fallback) {
        const cleaned = cleanDocument(value);

        if (fallback) {
            return fallback;
        }

        if (cleaned.length === 11) {
            return 'CPF';
        }

        if (cleaned.length === 14) {
            return 'CNPJ';
        }

        return 'documento';
    }

    function button(value, label = '') {
        const cleaned = cleanDocument(value);

        if (!cleaned) {
            return '';
        }

        const resolvedLabel = labelFor(value, label);

        return `<button class="btn btn-sm btn-icon btn-ghost-secondary sindg-copy-document" type="button" data-copy-document="${escapeHtml(cleaned)}" data-copy-label="${escapeHtml(resolvedLabel)}" title="Copiar ${escapeHtml(resolvedLabel)}" data-bs-toggle="tooltip" aria-label="Copiar ${escapeHtml(resolvedLabel)}">⧉</button>`;
    }

    function inlineDocument(value, label = '') {
        if (!value) {
            return '<span class="text-muted">-</span>';
        }

        return `<span class="d-inline-flex align-items-center gap-1 sindg-document-inline"><span>${escapeHtml(value)}</span>${button(value, label)}</span>`;
    }

    function refresh(root = document) {
        if (typeof bootstrap === 'undefined') {
            return;
        }

        root.querySelectorAll('[data-copy-document][data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
    }

    function bind() {
        if (document.body.dataset.sindgCopyBound === '1') {
            return;
        }

        document.body.dataset.sindgCopyBound = '1';
        document.addEventListener('click', (event) => {
            const trigger = event.target.closest('[data-copy-document]');

            if (!trigger) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            const value = cleanDocument(trigger.dataset.copyDocument || '');
            const label = trigger.dataset.copyLabel || 'documento';

            if (!value) {
                return;
            }

            copyToClipboard(value)
                .then(() => {
                    if (typeof window.showToast === 'function') {
                        window.showToast(`${label} copiado.`);
                    }
                })
                .catch(() => {
                    if (typeof window.showToast === 'function') {
                        window.showToast(`Não foi possível copiar o ${label}.`);
                    }
                });
        });
    }

    window.SindGCopy = {
        cleanDocument,
        button,
        inlineDocument,
        refresh,
        bind,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            bind();
            refresh();
        });
    } else {
        bind();
        refresh();
    }
})();
