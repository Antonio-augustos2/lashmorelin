<?php

declare(strict_types=1);

final class PaymentRepository
{
    public function findBookingById(PDO $pdo, int $bookingId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = :id LIMIT 1{$lock}");
        $stmt->execute([':id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findBookingByCode(PDO $pdo, string $bookingCode, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare("SELECT * FROM bookings WHERE booking_code = :code LIMIT 1{$lock}");
        $stmt->execute([':code' => $bookingCode]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findLatestPaymentByBookingId(PDO $pdo, int $bookingId, bool $forUpdate = false, ?string $role = null): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $roleSql = $role !== null ? ' AND payment_role = :role' : '';
        $stmt = $pdo->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id{$roleSql}
             ORDER BY id DESC
             LIMIT 1{$lock}"
        );
        $params = [':booking_id' => $bookingId];
        if ($role !== null) {
            $params[':role'] = $role;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findLatestDepositsForBookingIds(PDO $pdo, array $bookingIds): array
    {
        if (count($bookingIds) === 0) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT p.*
             FROM payments p
             INNER JOIN (
               SELECT booking_id, MAX(id) AS max_id
               FROM payments
               WHERE payment_role = 'deposit' AND booking_id IN ({$placeholders})
               GROUP BY booking_id
             ) latest ON latest.max_id = p.id"
        );
        $stmt->execute(array_values($bookingIds));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['booking_id']] = $row;
        }
        return $map;
    }

    public function findBalancePaymentsForBookingIds(PDO $pdo, array $bookingIds): array
    {
        if (count($bookingIds) === 0) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT * FROM payments
             WHERE payment_role = 'balance' AND booking_id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $stmt->execute(array_values($bookingIds));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['booking_id']][] = $row;
        }
        return $map;
    }

    public function findPaymentByTxid(PDO $pdo, string $txid, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare("SELECT * FROM payments WHERE txid = :txid LIMIT 1{$lock}");
        $stmt->execute([':txid' => $txid]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createPayment(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO payments (
                booking_id, payment_role, modality, payment_method, provider,
                txid, loc_id, end_to_end_id, transaction_ref, amount, amount_paid,
                status, qr_code_text, qr_code_image, provider_status,
                expires_at, paid_at, confirmed_by_admin_id, confirmed_by_username,
                confirmation_source, notes
             ) VALUES (
                :booking_id, :payment_role, :modality, :payment_method, :provider,
                :txid, :loc_id, :end_to_end_id, :transaction_ref, :amount, :amount_paid,
                :status, :qr_code_text, :qr_code_image, :provider_status,
                :expires_at, :paid_at, :confirmed_by_admin_id, :confirmed_by_username,
                :confirmation_source, :notes
             )'
        );

        $stmt->execute([
            ':booking_id' => (int) $data['booking_id'],
            ':payment_role' => ($data['payment_role'] ?? 'deposit') === 'balance' ? 'balance' : 'deposit',
            ':modality' => (string) ($data['modality'] ?? 'online'),
            ':payment_method' => (string) $data['payment_method'],
            ':provider' => (string) ($data['provider'] ?? 'efi'),
            ':txid' => $data['txid'] ?? null,
            ':loc_id' => isset($data['loc_id']) ? (int) $data['loc_id'] : null,
            ':end_to_end_id' => $data['end_to_end_id'] ?? null,
            ':transaction_ref' => !empty($data['transaction_ref']) ? mb_substr((string) $data['transaction_ref'], 0, 120) : null,
            ':amount' => number_format((float) $data['amount'], 2, '.', ''),
            ':amount_paid' => isset($data['amount_paid']) && $data['amount_paid'] !== null
                ? number_format((float) $data['amount_paid'], 2, '.', '')
                : null,
            ':status' => (string) ($data['status'] ?? 'pending'),
            ':qr_code_text' => $data['qr_code_text'] ?? null,
            ':qr_code_image' => $data['qr_code_image'] ?? null,
            ':provider_status' => $data['provider_status'] ?? null,
            ':expires_at' => $data['expires_at'] ?? null,
            ':paid_at' => $data['paid_at'] ?? null,
            ':confirmed_by_admin_id' => isset($data['confirmed_by_admin_id']) ? (int) $data['confirmed_by_admin_id'] : null,
            ':confirmed_by_username' => $data['confirmed_by_username'] ?? null,
            ':confirmation_source' => $data['confirmation_source'] ?? null,
            ':notes' => $data['notes'] ?? null,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function listPaymentsForAdmin(PDO $pdo, array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['role']) && in_array($filters['role'], ['deposit', 'balance'], true)) {
            $where[] = 'p.payment_role = :role';
            $params[':role'] = $filters['role'];
        }

        if (!empty($filters['modality']) && in_array($filters['modality'], ['in_person', 'online'], true)) {
            $where[] = 'p.modality = :modality';
            $params[':modality'] = $filters['modality'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'paid', 'expired', 'cancelled', 'refunded'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $filters['month'])) {
            $firstDay = $filters['month'] . '-01';
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $firstDay);
            if ($dt !== false) {
                $where[] = 'b.booking_date BETWEEN :start_date AND :end_date';
                $params[':start_date'] = $firstDay;
                $params[':end_date'] = $dt->format('Y-m-t');
            }
        }

        $limit = max(10, min(200, (int) ($filters['limit'] ?? 100)));
        $whereSql = implode(' AND ', $where);

        $sql = "SELECT p.*, b.booking_code, b.booking_date, b.start_time, b.end_time,
                       b.client_name, b.status AS booking_status, b.total_price AS booking_total_price,
                       b.deposit_amount, b.remaining_amount, b.deposit_status, b.balance_status, b.balance_paid_amount
                FROM payments p
                INNER JOIN bookings b ON b.id = p.booking_id
                WHERE {$whereSql}
                ORDER BY p.id DESC
                LIMIT {$limit}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listEventsForAdmin(PDO $pdo, ?int $bookingId = null, int $limit = 80): array
    {
        $limit = max(10, min(200, $limit));
        $sql = 'SELECT e.*, b.booking_code, b.client_name
                FROM payment_events e
                LEFT JOIN bookings b ON b.id = e.booking_id';
        $params = [];

        if ($bookingId !== null && $bookingId > 0) {
            $sql .= ' WHERE e.booking_id = :booking_id';
            $params[':booking_id'] = $bookingId;
        }

        $sql .= " ORDER BY e.id DESC LIMIT {$limit}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
