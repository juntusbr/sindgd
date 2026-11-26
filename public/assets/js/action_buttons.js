(function () {
    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function button(action, id, icon, title, extraClass = '', attributes = '') {
        const classes = ['btn', 'btn-sm', 'btn-icon', 'sindg-action-btn', extraClass].filter(Boolean).join(' ');

        return `<button class="${classes}" type="button" data-action="${escapeHtml(action)}" data-id="${escapeHtml(id)}" ${attributes} title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">${icon}</button>`;
    }

    function link(href, icon, title, extraClass = '', attributes = '') {
        const classes = ['btn', 'btn-sm', 'btn-icon', 'sindg-action-btn', extraClass].filter(Boolean).join(' ');

        return `<a class="${classes}" href="${escapeHtml(href)}" ${attributes} title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">${icon}</a>`;
    }

    function refresh(root = document) {
        if (typeof bootstrap === 'undefined') {
            return;
        }

        root.querySelectorAll('.sindg-action-btn[data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
    }

    window.SindGAction = {
        button,
        link,
        refresh,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => refresh());
    } else {
        refresh();
    }
})();
