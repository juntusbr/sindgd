<div class="page-body">
    <div class="container-tight py-5">
        <div class="empty">
            <div class="empty-header">404</div>
            <p class="empty-title">Página não encontrada</p>
            <p class="empty-subtitle text-muted">
                <?= htmlspecialchars($message ?? 'O endereço informado não existe ou foi movido no SindG.') ?>
            </p>
            <div class="empty-action d-flex flex-column flex-sm-row gap-2 justify-content-center">
                <a href="<?= htmlspecialchars($primaryUrl ?? '/app/dashboard/') ?>" class="btn btn-primary">
                    <?= htmlspecialchars($primaryLabel ?? 'Voltar ao painel') ?>
                </a>
                <button type="button" class="btn" onclick="history.back()">Voltar à página anterior</button>
            </div>
        </div>
    </div>
</div>
