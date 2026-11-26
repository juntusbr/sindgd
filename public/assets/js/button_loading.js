(function () {
    // Padrão já usado em várias telas (companies.php, escritorios.php, master_data.php, etc.):
    // classList.add/remove('btn-loading') + disabled, confiando no CSS do Tabler pro spinner.
    // Aqui só centraliza isso pra reaproveitar em botões que disparam consultas/ações longas.

    function start(button) {
        if (!button) {
            return;
        }

        button.disabled = true;
        button.classList.add('btn-loading');
    }

    function stop(button) {
        if (!button) {
            return;
        }

        button.disabled = false;
        button.classList.remove('btn-loading');
    }

    // Liga o loading antes de `action()` rodar e desliga assim que a promise resolver/rejeitar,
    // sem precisar de try/finally manual em cada handler.
    function wrap(button, action) {
        start(button);
        return Promise.resolve(typeof action === 'function' ? action() : action)
            .finally(() => stop(button));
    }

    window.SindGButtonLoading = {start, stop, wrap};
}());
