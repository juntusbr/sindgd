<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Logger;
use App\Security\Permissions;
use App\Services\ProspeccaoRfService;
use RuntimeException;
use Throwable;

/**
 * Prospecção RF — busca de empresas na base territorial e conferência dos
 * contribuintes com a base da Receita Federal. Fase 1: somente consulta.
 */
final class ProspeccaoRfController extends Controller
{
    public function __construct(
        private ?ProspeccaoRfService $service = null
    ) {
    }

    public function index(): void
    {
        $user = $this->requireView();

        if ($user === null) {
            return;
        }

        $this->render('pages/prospeccao_rf.php', [
            'title' => 'Prospecção RF',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
            'can_manage' => $this->hasPermission(Permissions::TENANT_CONTRIBUINTES_MANAGE, $user),
        ]);
    }

    public function settings(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            $tenantId = $this->tenantId($user);
            $this->respond(true, [
                'settings' => $this->service()->settings($tenantId),
                'activities' => $this->service()->tenantActivities($tenantId),
            ], 'Configurações carregadas.');
        });
    }

    public function settingsSave(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            $tenantId = $this->tenantId($user);
            $old = $this->service()->settings($tenantId);
            $settings = $this->service()->saveSettings($tenantId, $this->jsonBody(), (string) ($user['name'] ?? ''));
            $this->auditLog('update', 'prospeccao_rf_settings', null, $old, $settings, $tenantId);
            $this->respond(true, ['settings' => $settings], 'Configurações salvas.');
        });
    }

    public function suggestCities(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            $this->respond(true, $this->service()->suggestCities($this->tenantId($user)), 'Cidades sugeridas.');
        });
    }

    public function municipios(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->guard(function (): void {
            $this->respond(true, $this->service()->searchMunicipios((string) ($_GET['q'] ?? '')), 'Municípios carregados.');
        });
    }

    public function conferencia(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            if (isset($_GET['saved'])) {
                $this->respond(true, ['saved' => $this->service()->savedConferencia($this->tenantId($user))], 'Última conferência carregada.');
                return;
            }
            $this->respond(true, $this->service()->conferenciaChunk($this->tenantId($user), max(0, (int) ($_GET['offset'] ?? 0)), (string) ($user['name'] ?? '')), 'Bloco conferido.');
        });
    }

    public function search(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            set_time_limit(300);
            ini_set('memory_limit', '512M'); // busca completa: até 50 mil empresas em memória
            $filters = $_GET;
            $filters['cities'] = $this->listParam('cities');
            $filters['activity_ids'] = $this->listParam('activity_ids');
            $this->respond(true, $this->service()->search($this->tenantId($user), $filters, isset($_GET['export'])), 'Busca concluída.');
        });
    }

    public function empresa(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $this->guard(function (): void {
            $this->respond(true, $this->service()->empresa((string) ($_GET['cnpj'] ?? '')), 'Empresa carregada.');
        });
    }

    public function statusSave(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->guard(function () use ($user): void {
            $tenantId = $this->tenantId($user);
            $body = $this->jsonBody();
            $saved = $this->service()->saveStatus($tenantId, (string) ($body['cnpj'] ?? ''), (string) ($body['status'] ?? ''), (string) ($user['name'] ?? ''));
            $this->auditLog('update', 'prospeccao_rf_status', null, ['cnpj' => $saved['cnpj'], 'status' => $saved['old']], ['cnpj' => $saved['cnpj'], 'status' => $saved['new']], $tenantId);
            $this->respond(true, ['prospeccao' => $saved['new']], 'Status atualizado.');
        });
    }

    public function competencia(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $this->guard(function (): void {
            $this->respond(true, $this->service()->competenciaInfo(), 'Competência carregada.');
        });
    }

    private function guard(callable $action): void
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            $this->respond(false, [], $exception->getMessage(), 422);
        } catch (Throwable $exception) {
            Logger::write('Prospecção RF falhou', 'ERROR', ['error' => $exception->getMessage()]);
            $this->respond(false, [], 'Erro inesperado ao consultar a base da Receita Federal.', 500);
        }
    }

    /**
     * @return list<string>
     */
    private function listParam(string $name): array
    {
        $raw = $_GET[$name] ?? '';
        $values = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map('trim', array_map('strval', $values)), static fn (string $v): bool => $v !== ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonBody(): array
    {
        $data = json_decode((string) file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('empresas', $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_FEATURE_EMPRESAS, $json);
    }

    private function requireManage(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_CONTRIBUINTES_MANAGE, $json);
    }

    private function service(): ProspeccaoRfService
    {
        if ($this->service === null) {
            $this->service = new ProspeccaoRfService();
        }

        return $this->service;
    }
}
