<?php

declare(strict_types=1);

$slug = (string) ($slug ?? '');
?>
<main class="container py-5">
    <div class="sindg-public-shell">
        <div class="card sindg-public-card">
            <div class="card-body p-5 text-center">
                <div class="empty">
                    <div class="empty-header">404</div>
                    <p class="empty-title">Aviso de privacidade não encontrado</p>
                    <p class="empty-subtitle text-muted">
                        Não encontramos um sindicato ativo para <?= $slug !== '' ? 'o endereço informado.' : 'este endereço.' ?>
                    </p>
                    <div class="empty-action">
                        <a href="/login/" class="btn btn-primary">Ir para o login</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
