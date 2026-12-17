<?php

declare(strict_types=1);

final class PaymentValidator
{
    public const DEPOSIT_PERCENT = 20.00;
    public const MODALITIES = ['online', 'in_person'];
    public const BALANCE_METHODS = ['pix', 'credit_card', 'debit_card', 'cash'];
    public const DEPOSIT_METHODS = ['pix'];
    public const STATUSES = ['pending', 'paid', 'expired', 'cancelled', 'refunded'];

    /**
     * Calcula sinal obrigatório (20%) e saldo restante (80%) usando precisão em centavos.
     *
     * @return array{total_price:float, deposit_percent:float, deposit_amount:float, remaining_amount:float}
     */
    public static function calculateDepositBreakdown(float $totalPrice): array
    {
        $totalCents = max(0, (int) round($totalPrice * 100));
        $depositCents = (int) round($totalCents * (self::DEPOSIT_PERCENT / 100.0));
        $remainingCents = $totalCents - $depositCents;

        return [
            'total_price' => round($totalCents / 100, 2),
            'deposit_percent' => self::DEPOSIT_PERCENT,
            'deposit_amount' => round($depositCents / 100, 2),
            'remaining_amount' => round($remainingCents / 100, 2),
        ];
    }

    /**
     * Valida forma de pagamento do saldo restante (80%) durante o atendimento.
     *
     * @return array{ok:bool, method?:string, error?:string}
     */
    public static function validateBalanceMethod(mixed $rawMethod): array
    {
        $method = is_string($rawMethod) ? strtolower(trim($rawMethod)) : '';
        if (!in_array($method, self::BALANCE_METHODS, true)) {
            return [
                'ok' => false,
                'error' => 'Selecione uma forma de pagamento válida para o saldo (Pix, Cartão de crédito, Cartão de débito ou Dinheiro).',
            ];
        }

        return ['ok' => true, 'method' => $method];
    }

    public static function getMethodLabel(string $method, string $role = 'deposit'): string
    {
        return match ($method) {
            'pix' => $role === 'deposit' ? 'Pix (Sinal 20% Efí)' : 'Pix Presencial',
            'credit_card' => 'Cartão de Crédito',
            'debit_card' => 'Cartão de Débito',
            'cash' => 'Dinheiro',
            default => $method !== '' ? $method : 'Não informado',
        };
    }

    public static function getBookingStatusCode(string $status): string
    {
        return match ($status) {
            'awaiting_payment' => 'AGUARDANDO_SINAL',
            'confirmed' => 'CONFIRMADO',
            'completed' => 'CONCLUIDO',
            'cancelled' => 'CANCELADO',
            default => strtoupper($status),
        };
    }

    public static function getBookingStatusLabel(string $status): string
    {
        return match ($status) {
            'awaiting_payment' => 'Aguardando Sinal (20%)',
            'confirmed' => 'Confirmado',
            'completed' => 'Concluído',
            'cancelled' => 'Cancelado',
            default => $status,
        };
    }

    public static function getDepositStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendente',
            'paid' => 'Pago',
            'expired' => 'Expirado',
            'cancelled' => 'Cancelado',
            'refunded' => 'Estornado',
            default => 'Pendente',
        };
    }

    public static function getBalanceStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendente',
            'partial' => 'Parcial',
            'paid' => 'Pago',
            'cancelled' => 'Cancelado',
            default => 'Pendente',
        };
    }

    /**
     * Padrão BACEN/Efí para txid: alfanumérico entre 26 e 35 caracteres.
     */
    public static function generateTxid(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function isValidTxid(string $txid): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9]{26,35}$/', $txid);
    }

    public static function generateRefundId(): string
    {
        return 'rf' . bin2hex(random_bytes(15));
    }

    public static function amountsMatch(float $expected, float $received): bool
    {
        return abs(round($expected, 2) - round($received, 2)) < 0.005;
    }

    public static function sanitizeLogMessage(string $raw): string
    {
        $clean = preg_replace(
            [
                '/Bearer\s+[A-Za-z0-9\-._~+\/=]+/i',
                '/Basic\s+[A-Za-z0-9+\/=]+/i',
                '/hmac=[^&\s]+/i',
                '/"(access_token|client_secret|refresh_token)"\s*:\s*"[^"]*"/i',
            ],
            [
                'Bearer [redacted]',
                'Basic [redacted]',
                'hmac=[redacted]',
                '"$1":"[redacted]"',
            ],
            $raw
        ) ?? $raw;

        return mb_substr(trim($clean), 0, 500);
    }
}
