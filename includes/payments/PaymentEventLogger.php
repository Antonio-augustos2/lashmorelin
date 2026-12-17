<?php

declare(strict_types=1);

require_once __DIR__ . '/PaymentValidator.php';

final class PaymentEventLogger
{
    public function hasExternalEvent(PDO $pdo, string $externalEventId): bool
    {
        if ($externalEventId === '') {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM payment_events WHERE external_event_id = :ext LIMIT 1');
        $stmt->execute([':ext' => mb_substr($externalEventId, 0, 120)]);
        return $stmt->fetchColumn() !== false;
    }

    public function log(PDO $pdo, array $event): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO payment_events (
                payment_id, booking_id, event_type, previous_status, new_status,
                source, actor_username, external_event_id, txid_ref, e2eid_ref,
                amount_ref, details
             ) VALUES (
                :payment_id, :booking_id, :event_type, :previous_status, :new_status,
                :source, :actor_username, :external_event_id, :txid_ref, :e2eid_ref,
                :amount_ref, :details
             )'
        );

        $amountRef = isset($event['amount_ref']) && $event['amount_ref'] !== null
            ? number_format((float) $event['amount_ref'], 2, '.', '')
            : null;

        $extId = isset($event['external_event_id']) && $event['external_event_id'] !== ''
            ? mb_substr((string) $event['external_event_id'], 0, 120)
            : null;

        $details = isset($event['details']) && $event['details'] !== ''
            ? PaymentValidator::sanitizeLogMessage((string) $event['details'])
            : null;

        $stmt->execute([
            ':payment_id' => isset($event['payment_id']) ? (int) $event['payment_id'] : null,
            ':booking_id' => isset($event['booking_id']) ? (int) $event['booking_id'] : null,
            ':event_type' => mb_substr((string) ($event['event_type'] ?? 'event'), 0, 60),
            ':previous_status' => isset($event['previous_status']) && $event['previous_status'] !== ''
                ? mb_substr((string) $event['previous_status'], 0, 30)
                : null,
            ':new_status' => isset($event['new_status']) && $event['new_status'] !== ''
                ? mb_substr((string) $event['new_status'], 0, 30)
                : null,
            ':source' => in_array(($event['source'] ?? 'system'), ['webhook', 'admin', 'system'], true)
                ? (string) $event['source']
                : 'system',
            ':actor_username' => isset($event['actor_username']) && $event['actor_username'] !== ''
                ? mb_substr((string) $event['actor_username'], 0, 80)
                : null,
            ':external_event_id' => $extId,
            ':txid_ref' => isset($event['txid_ref']) && $event['txid_ref'] !== ''
                ? mb_substr((string) $event['txid_ref'], 0, 64)
                : null,
            ':e2eid_ref' => isset($event['e2eid_ref']) && $event['e2eid_ref'] !== ''
                ? mb_substr((string) $event['e2eid_ref'], 0, 64)
                : null,
            ':amount_ref' => $amountRef,
            ':details' => $details,
        ]);
    }
}
