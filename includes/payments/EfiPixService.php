<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/env.php';
require_once __DIR__ . '/PaymentValidator.php';

/**
 * Cliente oficial da API Pix da Efí Bank (OAuth2 + mTLS + /v2/cob + /v2/loc + /v2/pix/devolucao + /v2/webhook).
 * Documentação oficial: https://dev.efipay.com.br/
 */
final class EfiPixService
{
    /** @var callable|null */
    private $httpTransport;

    /** @var array{token:string, expires_at:int}|null */
    private static ?array $memoryToken = null;

    public function __construct(?callable $httpTransport = null)
    {
        $this->httpTransport = $httpTransport;
    }

    public function getBaseUrl(): string
    {
        return EFI_ENV === 'production'
            ? 'https://pix.api.efipay.com.br'
            : 'https://pix-h.api.efipay.com.br';
    }

    public function resolvePath(string $configuredPath): string
    {
        $trimmed = trim($configuredPath);
        if ($trimmed === '') {
            return '';
        }

        $isAbsolute = preg_match('/^([A-Za-z]:[\\\\\/]|\/)/', $trimmed) === 1;
        if ($isAbsolute) {
            return $trimmed;
        }

        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($trimmed, '/\\'));
    }

    public function getConfigStatus(): array
    {
        $certPath = $this->resolvePath(EFI_CERT_PATH);
        $keyPath = $this->resolvePath(EFI_KEY_PATH);
        $certReadable = $certPath !== '' && is_file($certPath) && is_readable($certPath);
        $keyReadable = $keyPath === '' || (is_file($keyPath) && is_readable($keyPath));

        $required = [
            'EFI_CLIENT_ID' => EFI_CLIENT_ID !== '',
            'EFI_CLIENT_SECRET' => EFI_CLIENT_SECRET !== '',
            'EFI_PIX_KEY' => EFI_PIX_KEY !== '',
            'EFI_CERT_PATH' => $certReadable,
        ];

        $missing = array_keys(array_filter($required, static fn (bool $ok): bool => !$ok));

        return [
            'configured' => count($missing) === 0 && $keyReadable,
            'env' => EFI_ENV,
            'base_url' => $this->getBaseUrl(),
            'missing_keys' => $missing,
            'has_client_id' => EFI_CLIENT_ID !== '',
            'has_client_secret' => EFI_CLIENT_SECRET !== '',
            'has_pix_key' => EFI_PIX_KEY !== '',
            'cert_exists' => $certPath !== '' && is_file($certPath),
            'cert_readable' => $certReadable,
            'key_readable' => $keyReadable,
            'webhook_skip_mtls' => EFI_WEBHOOK_SKIP_MTLS,
            'has_webhook_hmac' => EFI_WEBHOOK_HMAC_SECRET !== '',
            'expiration_minutes' => EFI_PIX_EXPIRATION_MINUTES,
        ];
    }

    public function isConfigured(): bool
    {
        if ($this->httpTransport !== null) {
            return true;
        }
        return $this->getConfigStatus()['configured'];
    }

    /**
     * Executa requisição HTTP mTLS contra a API Pix Efí.
     *
     * @return array{ok:bool, status:int, data?:array, error?:string}
     */
    private function request(string $method, string $path, ?array $body = null, array $headers = [], bool $useBearer = true): array
    {
        $url = $this->getBaseUrl() . $path;

        if ($useBearer) {
            $tokenRes = $this->getAccessToken();
            if (empty($tokenRes['ok']) || empty($tokenRes['access_token'])) {
                return [
                    'ok' => false,
                    'status' => (int) ($tokenRes['status'] ?? 0),
                    'error' => (string) ($tokenRes['error'] ?? 'Falha ao autenticar com a Efí Bank.'),
                ];
            }
            $headers[] = 'Authorization: Bearer ' . $tokenRes['access_token'];
        }

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($method, $path, $body, $headers);
        }

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'error' => 'Extensão PHP cURL não habilitada no servidor.'];
        }

        $certPath = $this->resolvePath(EFI_CERT_PATH);
        if ($certPath === '' || !is_file($certPath) || !is_readable($certPath)) {
            return ['ok' => false, 'status' => 0, 'error' => 'Certificado digital Efí (EFI_CERT_PATH) não encontrado ou ilegível.'];
        }

        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => EFI_HTTP_TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSLCERT => $certPath,
        ];

        $ext = strtolower(pathinfo($certPath, PATHINFO_EXTENSION));
        if (in_array($ext, ['p12', 'pfx'], true)) {
            $opts[CURLOPT_SSLCERTTYPE] = 'P12';
            if (EFI_CERT_PASSWORD !== '') {
                $opts[CURLOPT_SSLCERTPASSWD] = EFI_CERT_PASSWORD;
            }
        } else {
            $opts[CURLOPT_SSLCERTTYPE] = 'PEM';
            $keyPath = $this->resolvePath(EFI_KEY_PATH);
            if ($keyPath !== '') {
                if (!is_file($keyPath) || !is_readable($keyPath)) {
                    curl_close($ch);
                    return ['ok' => false, 'status' => 0, 'error' => 'Chave privada EFI_KEY_PATH não encontrada.'];
                }
                $opts[CURLOPT_SSLKEY] = $keyPath;
                $opts[CURLOPT_SSLKEYTYPE] = 'PEM';
            }
            if (EFI_CERT_PASSWORD !== '') {
                $opts[CURLOPT_SSLKEYPASSWD] = EFI_CERT_PASSWORD;
            }
        }

        $caBundle = $this->resolvePath(EFI_CA_BUNDLE_PATH);
        if ($caBundle !== '' && is_file($caBundle)) {
            $opts[CURLOPT_CAINFO] = $caBundle;
        }

        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return [
                'ok' => false,
                'status' => $status,
                'error' => PaymentValidator::sanitizeLogMessage('Falha de comunicação com a Efí: ' . $curlErr),
            ];
        }

        $decoded = trim((string) $raw) !== '' ? json_decode((string) $raw, true) : [];
        if ($raw !== '' && !is_array($decoded)) {
            return [
                'ok' => false,
                'status' => $status,
                'error' => "Resposta inválida da API Efí (HTTP {$status}).",
            ];
        }

        if ($status < 200 || $status >= 300) {
            $detail = (string) ($decoded['mensagem'] ?? $decoded['detail'] ?? $decoded['error_description'] ?? $decoded['error'] ?? "Erro HTTP {$status}");
            return [
                'ok' => false,
                'status' => $status,
                'data' => $decoded,
                'error' => PaymentValidator::sanitizeLogMessage($detail),
            ];
        }

        return [
            'ok' => true,
            'status' => $status,
            'data' => $decoded,
        ];
    }

    public function getAccessToken(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && self::$memoryToken !== null && self::$memoryToken['expires_at'] > (time() + 60)) {
            return ['ok' => true, 'access_token' => self::$memoryToken['token']];
        }

        if ($this->httpTransport === null && (EFI_CLIENT_ID === '' || EFI_CLIENT_SECRET === '')) {
            return ['ok' => false, 'status' => 0, 'error' => 'Credenciais EFI_CLIENT_ID / EFI_CLIENT_SECRET não configuradas no .env.'];
        }

        $basic = base64_encode(EFI_CLIENT_ID . ':' . EFI_CLIENT_SECRET);
        $resp = $this->request(
            'POST',
            '/oauth/token',
            ['grant_type' => 'client_credentials'],
            ['Authorization: Basic ' . $basic],
            false
        );

        if (empty($resp['ok']) || empty($resp['data']['access_token'])) {
            return [
                'ok' => false,
                'status' => (int) ($resp['status'] ?? 0),
                'error' => (string) ($resp['error'] ?? 'Falha ao obter access_token da Efí.'),
            ];
        }

        $token = (string) $resp['data']['access_token'];
        $ttl = max(120, (int) ($resp['data']['expires_in'] ?? 3600));
        self::$memoryToken = [
            'token' => $token,
            'expires_at' => time() + $ttl,
        ];

        return ['ok' => true, 'access_token' => $token];
    }

    /**
     * Cria cobrança imediata (PUT /v2/cob/{txid}) e obtém QR Code + Copia e Cola (GET /v2/loc/{id}/qrcode).
     *
     * @return array{ok:bool, txid?:string, loc_id?:int, qr_code_text?:string, qr_code_image?:string, provider_status?:string, error?:string}
     */
    public function createImmediateCharge(
        string $txid,
        float $amount,
        int $expirationSeconds,
        string $bookingCode,
        string $clientName
    ): array {
        if (!PaymentValidator::isValidTxid($txid)) {
            return ['ok' => false, 'error' => 'Identificador txid inválido.'];
        }

        if ($this->httpTransport === null && EFI_PIX_KEY === '') {
            return ['ok' => false, 'error' => 'Chave Pix da Efí (EFI_PIX_KEY) não configurada no .env.'];
        }

        $payload = [
            'calendario' => [
                'expiracao' => max(300, min(86400, $expirationSeconds)),
            ],
            'valor' => [
                'original' => number_format($amount, 2, '.', ''),
            ],
            'chave' => EFI_PIX_KEY,
            'solicitacaoPagador' => mb_substr("Sinal 20% - {$bookingCode} - Helena Morelin", 0, 140),
            'infoAdicionais' => [
                ['nome' => 'Reserva', 'valor' => mb_substr($bookingCode, 0, 50)],
                ['nome' => 'Tipo', 'valor' => 'Sinal obrigatorio 20%'],
                ['nome' => 'Cliente', 'valor' => mb_substr(trim($clientName), 0, 50)],
            ],
        ];

        $cobRes = $this->request('PUT', '/v2/cob/' . rawurlencode($txid), $payload);
        if (empty($cobRes['ok']) || empty($cobRes['data'])) {
            return [
                'ok' => false,
                'error' => (string) ($cobRes['error'] ?? 'Não foi possível criar a cobrança Pix na Efí.'),
            ];
        }

        $cob = $cobRes['data'];
        $locId = isset($cob['loc']['id']) ? (int) $cob['loc']['id'] : 0;
        $qrText = (string) ($cob['pixCopiaECola'] ?? '');
        $qrImage = '';

        if ($locId > 0) {
            $qrRes = $this->request('GET', '/v2/loc/' . $locId . '/qrcode');
            if (!empty($qrRes['ok']) && !empty($qrRes['data'])) {
                if (!empty($qrRes['data']['qrcode'])) {
                    $qrText = (string) $qrRes['data']['qrcode'];
                }
                if (!empty($qrRes['data']['imagemQrcode'])) {
                    $qrImage = (string) $qrRes['data']['imagemQrcode'];
                }
            }
        }

        if ($qrText === '') {
            return [
                'ok' => false,
                'error' => 'A Efí não retornou o código Pix Copia e Cola para a cobrança.',
            ];
        }

        return [
            'ok' => true,
            'txid' => (string) ($cob['txid'] ?? $txid),
            'loc_id' => $locId > 0 ? $locId : null,
            'qr_code_text' => $qrText,
            'qr_code_image' => $qrImage !== '' ? $qrImage : null,
            'provider_status' => (string) ($cob['status'] ?? 'ATIVA'),
        ];
    }

    /**
     * Consulta estado oficial da cobrança (GET /v2/cob/{txid}).
     *
     * @return array{ok:bool, data?:array, error?:string}
     */
    public function getCharge(string $txid): array
    {
        if (!PaymentValidator::isValidTxid($txid)) {
            return ['ok' => false, 'error' => 'txid inválido para consulta.'];
        }

        return $this->request('GET', '/v2/cob/' . rawurlencode($txid));
    }

    /**
     * Solicita devolução total/parcial de Pix recebido (PUT /v2/pix/{e2eId}/devolucao/{id}).
     *
     * @return array{ok:bool, data?:array, error?:string}
     */
    public function refundPix(string $e2eId, string $refundId, float $amount): array
    {
        $cleanE2e = trim($e2eId);
        if ($cleanE2e === '' || strlen($cleanE2e) < 10) {
            return ['ok' => false, 'error' => 'endToEndId inválido para estorno Pix.'];
        }

        return $this->request(
            'PUT',
            '/v2/pix/' . rawurlencode($cleanE2e) . '/devolucao/' . rawurlencode($refundId),
            ['valor' => number_format($amount, 2, '.', '')]
        );
    }

    /**
     * Configura URL do webhook na chave Pix cadastrada (PUT /v2/webhook/{chave}).
     *
     * @return array{ok:bool, data?:array, error?:string}
     */
    public function configureWebhook(string $webhookUrl): array
    {
        if (EFI_PIX_KEY === '') {
            return ['ok' => false, 'error' => 'EFI_PIX_KEY não configurada no .env.'];
        }

        $headers = [
            'x-skip-mtls-checking: ' . (EFI_WEBHOOK_SKIP_MTLS ? 'true' : 'false'),
        ];

        return $this->request(
            'PUT',
            '/v2/webhook/' . rawurlencode(EFI_PIX_KEY),
            ['webhookUrl' => $webhookUrl],
            $headers
        );
    }

    /**
     * Consulta webhook configurado na Efí (GET /v2/webhook/{chave}).
     *
     * @return array{ok:bool, data?:array, error?:string}
     */
    public function getWebhook(): array
    {
        if (EFI_PIX_KEY === '') {
            return ['ok' => false, 'error' => 'EFI_PIX_KEY não configurada no .env.'];
        }

        return $this->request('GET', '/v2/webhook/' . rawurlencode(EFI_PIX_KEY));
    }
}
