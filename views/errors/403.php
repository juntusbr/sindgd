<div class="page-body">
    <div class="container-tight py-5">
        <div class="empty">
            <div class="empty-header">403</div>
            <p class="empty-title">Acesso negado</p>
            <p class="empty-subtitle text-muted"><?= htmlspecialchars($message ?? 'Você não tem permissão para acessar este recurso.') ?></p>
            <div class="empty-action">
                <a href="/app/dashboard/" class="btn btn-primary">Voltar ao painel</a>
            </div>
        </div>
    </div>
</div>
