<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\CredentialService;
use RuntimeException;

final class SmtpMailerService
{
    /** @var resource|null */
    private $socket = null;

    private array $settings;
    private CredentialService $credentialService;
    private string $lastCommand = 'conexão inicial';

    public function __construct(array $settings)
    {
        $this->settings = $settings;
        $this->credentialService = new CredentialService();
    }

    public function testConnection(): string
    {
        try {
            $this->connect();
        } finally {
            $this->quit();
        }

        return 'Conexão SMTP realizada com sucesso.';
    }

    /**
     * @param array<int, array{filename:string, content:string, mime?:string}> $attachments
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        ?string $text = null,
        array $attachments = []
    ): string {
        $this->assertEmailAddress($toEmail, 'destinatário');
        $this->assertHeaderValue($toName, 'nome do destinatário');
        $this->assertHeaderValue($subject, 'assunto');

        try {
            $this->connect();
            $fromEmail = $this->required('from_email');
            $fromName = (string) (($this->settings['from_name'] ?? '') ?: $fromEmail);
            $replyTo = (string) (($this->settings['reply_to_email'] ?? '') ?: $fromEmail);
            $this->assertEmailAddress($fromEmail, 'remetente');
            $this->assertEmailAddress($replyTo, 'resposta');
            $this->assertHeaderValue($fromName, 'nome do remetente');
            $bccEmails = $this->bccEmails($toEmail);
            $messageId = sprintf('<%s.%s@%s>', bin2hex(random_bytes(10)), time(), $this->hostName());
            $body = $this->buildMessage($fromEmail, $fromName, $replyTo, $toEmail, $toName, $subject, $html, $text, $messageId, $attachments);

            $this->command('MAIL FROM:<' . $fromEmail . '>', [250]);
            $this->command('RCPT TO:<' . $toEmail . '>', [250, 251]);
            foreach ($bccEmails as $bccEmail) {
                $this->command('RCPT TO:<' . $bccEmail . '>', [250, 251]);
            }
            $this->command('DATA', [354]);
            $this->write($body . "\r\n.");
            $this->expect([250]);

            return $messageId;
        } finally {
            $this->quit();
        }
    }

    public static function friendlyError(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());
        $lower = mb_strtolower($message);

        if ($message === '') {
            return 'O servidor SMTP não retornou detalhes do erro. Verifique host, porta, criptografia e liberação de saída SMTP para o servidor do SindG.';
        }

        if (preg_match('/^Resposta SMTP inesperada:\s*$/i', $message) === 1) {
            return 'O servidor SMTP não retornou detalhes do erro. Verifique host, porta, criptografia e se o provedor libera conexões SMTP a partir do servidor do SindG.';
        }

        if (str_contains($lower, 'tempo esgotado') || str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return 'O servidor SMTP não respondeu dentro do tempo limite. Verifique se o provedor libera conexões a partir do servidor do SindG, porta e criptografia.';
        }

        if (str_contains($lower, 'encerrou a conexão') || str_contains($lower, 'sem enviar resposta')) {
            return 'O servidor SMTP encerrou a conexão sem resposta. Isso costuma indicar bloqueio de saída, porta/criptografia incompatível ou política do provedor para conexões fora do cliente de e-mail.';
        }

        if (str_contains($lower, 'não aceitou starttls') || str_contains($lower, 'starttls')) {
            return 'O servidor SMTP não aceitou STARTTLS. Confira se a porta e o tipo de conexão estão corretos, por exemplo TLS/587 ou SSL/465.';
        }

        if (preg_match('/\b(530|534|535|538)\b/', $message) === 1 || str_contains($lower, 'auth')) {
            return 'O servidor SMTP recusou a autenticação. Confira usuário, senha, tipo de login e se o provedor exige senha de aplicativo.';
        }

        if (
            str_contains($lower, 'quota')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'limite')
            || str_contains($lower, 'too many')
            || str_contains($lower, 'exceeded')
            || preg_match('/\b(421|450|451|452)\b/', $message) === 1
        ) {
            return 'O provedor SMTP recusou ou adiou o envio por limite operacional. Reduza o limite de envio em Configurações > Institucional > E-mail e SMTP, aguarde a janela do provedor e tente novamente.';
        }

        if (preg_match('/\b(550|551|552|553|554)\b/', $message) === 1) {
            return 'O servidor SMTP recusou o remetente, destinatário ou conteúdo da mensagem. Confira o e-mail remetente, o domínio autenticado e as políticas do provedor.';
        }

        if (str_contains($lower, 'falha ao conectar')) {
            return $message . '. Se funciona no Thunderbird, confirme se o provedor permite conexão SMTP a partir do servidor do SindG e se a porta não está bloqueada.';
        }

        if (str_contains($lower, 'resposta smtp inesperada')) {
            return 'O servidor SMTP retornou uma resposta inesperada. Verifique host, porta, criptografia, autenticação e política de envio do provedor.';
        }

        return $message;
    }

    private function connect(): void
    {
        if ((int) ($this->settings['enabled'] ?? 0) !== 1) {
            throw new RuntimeException('SMTP do tenant não está habilitado.');
        }

        $host = $this->required('smtp_host');
        $port = (int) ($this->settings['smtp_port'] ?? 0);
        if ($port <= 0) {
            throw new RuntimeException('Porta SMTP não configurada.');
        }

        $encryption = (string) ($this->settings['encryption'] ?? 'tls');
        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $this->socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 20);
        if (!is_resource($this->socket)) {
            throw new RuntimeException('Falha ao conectar ao servidor SMTP: ' . ($errstr ?: 'erro desconhecido'));
        }

        stream_set_timeout($this->socket, 20);
        $this->expect([220]);
        $this->ehlo();

        if ($encryption === 'tls') {
            $this->command('STARTTLS', [220]);
            $enabled = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($enabled !== true) {
                throw new RuntimeException('Servidor SMTP não aceitou STARTTLS.');
            }
            $this->ehlo();
        }

        if ((int) ($this->settings['auth_required'] ?? 1) === 1) {
            $username = $this->required('smtp_username');
            $passwordEnc = (string) ($this->settings['smtp_password_enc'] ?? '');
            if ($passwordEnc === '') {
                throw new RuntimeException('Senha SMTP não configurada.');
            }
            $password = $this->credentialService->decrypt($passwordEnc);
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($username), [334], false);
            $this->command(base64_encode($password), [235], false);
        }
    }

    private function ehlo(): void
    {
        try {
            $this->command('EHLO ' . $this->hostName(), [250]);
        } catch (RuntimeException) {
            $this->command('HELO ' . $this->hostName(), [250]);
        }
    }

    private function quit(): void
    {
        if (is_resource($this->socket)) {
            try {
                $this->command('QUIT', [221]);
            } catch (RuntimeException) {
                // Connection is already closing.
            }
            fclose($this->socket);
        }
        $this->socket = null;
    }

    private function command(string $command, array $expected, bool $logCommand = true): string
    {
        $this->lastCommand = $logCommand ? $command : 'autenticação SMTP';
        $this->write($command);
        return $this->expect($expected);
    }

    private function write(string $line): void
    {
        if (!is_resource($this->socket)) {
            throw new RuntimeException('Conexão SMTP indisponível.');
        }

        $written = @fwrite($this->socket, $line . "\r\n");
        if ($written === false || $written === 0) {
            throw new RuntimeException('Não foi possível enviar dados ao servidor SMTP. A conexão pode ter sido encerrada pelo provedor.');
        }
    }

    private function expect(array $expected): string
    {
        if (!is_resource($this->socket)) {
            throw new RuntimeException('Conexão SMTP indisponível.');
        }

        $response = '';
        while (($line = fgets($this->socket, 515)) !== false) {
            $response .= $line;
            if (preg_match('/^\d{3}\s/', $line) === 1) {
                break;
            }
        }

        if ($response === '') {
            $meta = stream_get_meta_data($this->socket);
            $stage = $this->lastCommand !== '' ? ' após ' . $this->lastCommand : '';
            if (($meta['timed_out'] ?? false) === true) {
                throw new RuntimeException('Tempo esgotado aguardando resposta do servidor SMTP' . $stage . '.');
            }

            throw new RuntimeException('Servidor SMTP encerrou a conexão sem enviar resposta' . $stage . '.');
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('Resposta SMTP inesperada: ' . trim($response));
        }

        return $response;
    }

    /**
     * @param array<int, array{filename:string, content:string, mime?:string}> $attachments
     */
    private function buildMessage(
        string $fromEmail,
        string $fromName,
        string $replyTo,
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        ?string $text,
        string $messageId,
        array $attachments = []
    ): string {
        $text = $text ?: trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)));
        $altBoundary = 'sindg_alt_' . bin2hex(random_bytes(8));
        $alternativeBody = "--{$altBoundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($text)
            . "\r\n--{$altBoundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($html)
            . "\r\n--{$altBoundary}--\r\n";

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: ' . $messageId,
            'From: ' . $this->mailbox($fromEmail, $fromName),
            'To: ' . $this->mailbox($toEmail, $toName),
            'Reply-To: ' . $this->mailbox($replyTo, $fromName),
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
        ];

        if ($attachments === []) {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"';

            return implode("\r\n", $headers) . "\r\n\r\n" . $alternativeBody;
        }

        $mixedBoundary = 'sindg_mix_' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"';

        $body = implode("\r\n", $headers)
            . "\r\n\r\n--{$mixedBoundary}\r\n"
            . "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n"
            . $alternativeBody;

        foreach ($attachments as $attachment) {
            $filename = $this->sanitizeAttachmentFilename((string) ($attachment['filename'] ?? 'anexo.pdf'));
            $mime = trim((string) ($attachment['mime'] ?? 'application/pdf'));
            if ($mime === '') {
                $mime = 'application/pdf';
            }
            $content = (string) ($attachment['content'] ?? '');
            $body .= "\r\n--{$mixedBoundary}\r\n"
                . 'Content-Type: ' . $mime . '; name="' . $filename . "\"\r\n"
                . 'Content-Transfer-Encoding: base64' . "\r\n"
                . 'Content-Disposition: attachment; filename="' . $filename . "\"\r\n\r\n"
                . chunk_split(base64_encode($content));
        }

        return $body . "\r\n--{$mixedBoundary}--\r\n";
    }

    private function sanitizeAttachmentFilename(string $filename): string
    {
        $filename = trim(str_replace(['"', "\r", "\n", '\\'], '', $filename));
        if ($filename === '') {
            return 'anexo.pdf';
        }

        return mb_substr($filename, 0, 180);
    }

    private function mailbox(string $email, string $name = ''): string
    {
        $name = trim($name);
        return $name !== '' ? $this->encodeHeader($name) . ' <' . $email . '>' : '<' . $email . '>';
    }

    private function assertEmailAddress(string $email, string $label): void
    {
        if (
            $email === ''
            || strlen($email) > 254
            || preg_match('/[\x00-\x1F\x7F]/', $email) === 1
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new RuntimeException('Endereço de e-mail inválido para ' . $label . '.');
        }
    }

    private function assertHeaderValue(string $value, string $label): void
    {
        if (preg_match('/[\r\n\x00]/', $value) === 1) {
            throw new RuntimeException('Valor inválido no cabeçalho SMTP: ' . $label . '.');
        }
    }

    private function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /**
     * @return array<int, string>
     */
    private function bccEmails(string $toEmail): array
    {
        $raw = trim((string) ($this->settings['audit_bcc_email'] ?? ''));
        if ($raw === '') {
            return [];
        }

        $primary = mb_strtolower(trim($toEmail));
        $emails = preg_split('/[;,\\s]+/', $raw) ?: [];
        $bcc = [];

        foreach ($emails as $email) {
            $email = mb_strtolower(trim((string) $email));
            if ($email === '' || $email === $primary || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $bcc[$email] = $email;
        }

        return array_values($bcc);
    }

    private function required(string $key): string
    {
        $value = trim((string) ($this->settings[$key] ?? ''));
        if ($value === '') {
            throw new RuntimeException('Configuração SMTP ausente: ' . $key);
        }

        return $value;
    }

    private function hostName(): string
    {
        $host = parse_url((string) (getenv('APP_BASE_URL') ?: ''), PHP_URL_HOST);
        return $host ?: 'sindg.local';
    }
}
