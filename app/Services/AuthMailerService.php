<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ShzSmtpRepository;
use RuntimeException;

final class AuthMailerService
{
    private ShzSmtpRepository $repo;

    public function __construct(?ShzSmtpRepository $repo = null)
    {
        $this->repo = $repo ?? new ShzSmtpRepository();
    }

    public function sendPasswordReset(string $toEmail, string $toName, string $resetLink): void
    {
        $subject = 'Recuperação de senha — SindG';
        $html    = $this->buildPasswordResetHtml($toName, $resetLink);

        $this->send($toEmail, $toName, $subject, $html);
    }

    public function sendUserInvitation(string $toEmail, string $toName, string $activationLink, int $ttlMinutes): void
    {
        $subject = 'Ative sua conta — SindG';
        $html = $this->buildUserInvitationHtml($toName, $activationLink, $ttlMinutes);

        $this->send($toEmail, $toName, $subject, $html);
    }

    public function sendAdministrativeResetInvitation(string $toEmail, string $toName, string $resetLink, int $ttlMinutes): void
    {
        $subject = 'Defina uma nova senha — SindG';
        $html = $this->buildAdministrativeResetHtml($toName, $resetLink, $ttlMinutes);

        $this->send($toEmail, $toName, $subject, $html);
    }

    public function sendPasswordChangedNotification(string $toEmail, string $toName): void
    {
        $subject = 'Sua senha foi alterada — SindG';
        $html = $this->buildPasswordChangedHtml($toName);

        $this->send($toEmail, $toName, $subject, $html);
    }

    public function send2faCode(string $toEmail, string $toName, string $code): string
    {
        $subject = 'Seu código de acesso — SindG';
        $html    = $this->build2faHtml($toName, $code);

        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function send(string $toEmail, string $toName, string $subject, string $html): string
    {
        $settings = $this->repo->settings();

        if (empty($settings) || trim((string) ($settings['smtp_host'] ?? '')) === '') {
            throw new RuntimeException('SMTP global SHZ não configurado. Acesse Admin SHZ → Plataforma → E-mail (SMTP).');
        }

        $smtpSettings = [
            'smtp_host'        => $settings['smtp_host'],
            'smtp_port'        => (int) ($settings['smtp_port'] ?? 587),
            'encryption'       => $settings['smtp_encryption'] ?? 'tls',
            'smtp_username'    => $settings['smtp_user'],
            'smtp_password_enc' => $settings['smtp_password_enc'] ?? '',
            'from_email'       => $settings['smtp_from_email'],
            'from_name'        => $settings['smtp_from_name'] ?? 'SindG',
            'auth_required'    => 1,
            'enabled'          => 1,
        ];

        return (new SmtpMailerService($smtpSettings))->send($toEmail, $toName, $subject, $html);
    }

    private function buildPasswordResetHtml(string $name, string $resetLink): string
    {
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $escapedLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');

        $body = '
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">Olá, <strong>' . $escapedName . '</strong>.</p>
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">
                Recebemos uma solicitação de recuperação de senha para sua conta SindG.
                Clique no botão abaixo para definir uma nova senha.
            </p>
            <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">
                O link expira em <strong>30 minutos</strong> e é de uso único.
            </p>
            <div style="text-align:center;margin:28px 0;">
                <a href="' . $escapedLink . '"
                   style="background:#F97316;color:#fff;border-radius:6px;padding:12px 28px;
                          text-decoration:none;display:inline-block;font-weight:600;font-size:15px;">
                    Definir nova senha
                </a>
            </div>
            <p style="margin:0;color:#9ca3af;font-size:12px;">
                Se você não solicitou a recuperação de senha, ignore este e-mail. Sua senha permanece a mesma.
            </p>';

        return $this->buildEmailHtml('Recuperação de senha', $body);
    }

    private function buildUserInvitationHtml(string $name, string $activationLink, int $ttlMinutes): string
    {
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $escapedLink = htmlspecialchars($activationLink, ENT_QUOTES, 'UTF-8');
        $formattedTtl = self::formatTtl($ttlMinutes);

        $body = '
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">Olá, <strong>' . $escapedName . '</strong>.</p>
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">
                Uma conta SindG foi criada para você. Use o botão abaixo para definir sua própria senha e ativar o acesso.
            </p>
            <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">
                O convite expira em <strong>' . $formattedTtl . '</strong> e é de uso único.
            </p>
            <div style="text-align:center;margin:28px 0;">
                <a href="' . $escapedLink . '"
                   style="background:#F97316;color:#fff;border-radius:6px;padding:12px 28px;
                          text-decoration:none;display:inline-block;font-weight:600;font-size:15px;">
                    Definir minha senha
                </a>
            </div>
            <p style="margin:0;color:#9ca3af;font-size:12px;">
                Se você não esperava este convite, ignore a mensagem e avise a organização que o enviou.
            </p>';

        return $this->buildEmailHtml('Convite de acesso', $body);
    }

    private function buildAdministrativeResetHtml(string $name, string $resetLink, int $ttlMinutes): string
    {
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $escapedLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
        $formattedTtl = self::formatTtl($ttlMinutes);

        $body = '
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">Olá, <strong>' . $escapedName . '</strong>.</p>
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">
                O suporte administrativo iniciou uma redefinição segura da sua credencial SindG.
                Suas sessões e códigos anteriores foram revogados. Defina uma nova senha pelo botão abaixo.
            </p>
            <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">
                O link expira em <strong>' . $formattedTtl . '</strong> e é de uso único.
            </p>
            <div style="text-align:center;margin:28px 0;">
                <a href="' . $escapedLink . '"
                   style="background:#F97316;color:#fff;border-radius:6px;padding:12px 28px;
                          text-decoration:none;display:inline-block;font-weight:600;font-size:15px;">
                    Definir nova senha
                </a>
            </div>
            <p style="margin:0;color:#9ca3af;font-size:12px;">
                Se você não reconhece esta ação, contate imediatamente a organização responsável pela sua conta.
            </p>';

        return $this->buildEmailHtml('Redefinição administrativa', $body);
    }

    private function buildPasswordChangedHtml(string $name): string
    {
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        $body = '
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">Olá, <strong>' . $escapedName . '</strong>.</p>
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">
                A senha da sua conta SindG foi alterada com sucesso. As sessões e códigos de acesso anteriores foram revogados.
            </p>
            <p style="margin:0;color:#9ca3af;font-size:12px;">
                Se você não realizou esta alteração, contate imediatamente a organização responsável pela sua conta.
            </p>';

        return $this->buildEmailHtml('Senha alterada', $body);
    }

    private function build2faHtml(string $name, string $code): string
    {
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $escapedCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $body = '
            <p style="margin:0 0 16px;color:#374151;font-size:15px;">Olá, <strong>' . $escapedName . '</strong>.</p>
            <p style="margin:0 0 20px;color:#374151;font-size:15px;">Use o código abaixo para concluir o login:</p>
            <div style="text-align:center;margin:20px 0 24px;">
                <span style="font-family:monospace,Courier New;font-size:38px;font-weight:700;
                             letter-spacing:10px;color:#F97316;background:#fff7ed;
                             padding:14px 24px;border-radius:8px;border:2px solid #fed7aa;
                             display:inline-block;">' . $escapedCode . '</span>
            </div>
            <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">
                Este código expira em <strong>10 minutos</strong> e é de uso único.
            </p>
            <p style="margin:0;color:#9ca3af;font-size:12px;">
                Se você não está tentando fazer login, ignore este e-mail e considere trocar sua senha.
            </p>';

        return $this->buildEmailHtml('Código de acesso', $body);
    }

    private static function formatTtl(int $minutes): string
    {
        if ($minutes < 1440) {
            return $minutes . ' minutos';
        }

        return (int) round($minutes / 1440) . ' dias';
    }

    private function buildEmailHtml(string $title, string $bodyHtml): string
    {
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $year         = date('Y');

        return '<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>' . $escapedTitle . '</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"
       style="background:#f3f4f6;padding:32px 16px;">
    <tr>
        <td align="center">
            <!-- cabeçalho -->
            <table width="100%" cellpadding="0" cellspacing="0" role="presentation"
                   style="max-width:560px;background:#F97316;border-radius:8px 8px 0 0;">
                <tr>
                    <td style="padding:20px 28px;">
                        <span style="color:#fff;font-size:20px;font-weight:700;letter-spacing:0.5px;">SindG</span>
                    </td>
                </tr>
            </table>
            <!-- card de conteúdo -->
            <table width="100%" cellpadding="0" cellspacing="0" role="presentation"
                   style="max-width:560px;background:#fff;border-radius:0 0 8px 8px;
                          box-shadow:0 1px 3px rgba(0,0,0,.08);">
                <tr>
                    <td style="padding:32px 28px;">
                        <h2 style="margin:0 0 20px;font-size:20px;font-weight:700;color:#111827;">'
                            . $escapedTitle . '</h2>
                        ' . $bodyHtml . '
                    </td>
                </tr>
            </table>
            <!-- rodapé -->
            <table width="100%" cellpadding="0" cellspacing="0" role="presentation"
                   style="max-width:560px;">
                <tr>
                    <td style="padding:16px 28px;text-align:center;color:#9ca3af;font-size:12px;">
                        &copy; ' . $year . ' SindG &mdash; e-mail automático, não responda a esta mensagem.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>';
    }
}
