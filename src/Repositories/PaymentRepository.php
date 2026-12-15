<?php

declare(strict_types=1);

namespace App\Repositories;

final class PaymentRepository extends Repository
{
    /** @param array<string, mixed> $data */
    public function record(array $data): int
    {
        $allowed = [
            'tenant_id', 'kind', 'reference_id', 'mp_payment_id', 'mp_preapproval_id',
            'payment_method', 'amount', 'marketplace_fee', 'currency', 'status', 'raw_payload',
        ];
        $filtered = self::only($data, $allowed);
        $cols = array_keys($filtered);
        $sql = sprintf(
            'INSERT INTO payment_transactions (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $cols)),
        );
        $this->run($sql, $filtered);

        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findByMpPaymentId(string $mpPaymentId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM payment_transactions WHERE mp_payment_id = :mp_id ORDER BY id DESC LIMIT 1',
            ['mp_id' => $mpPaymentId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findLatestByKindAndReference(int $tenantId, string $kind, int $referenceId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM payment_transactions
             WHERE tenant_id = :tenant_id AND kind = :kind AND reference_id = :reference_id
             ORDER BY id DESC LIMIT 1',
            ['tenant_id' => $tenantId, 'kind' => $kind, 'reference_id' => $referenceId],
        );
    }

    public function updateStatusByMpPaymentId(string $mpPaymentId, string $status, ?string $rawPayload = null): void
    {
        $this->run(
            'UPDATE payment_transactions
             SET status = :status, raw_payload = COALESCE(:raw_payload, raw_payload)
             WHERE mp_payment_id = :mp_id',
            ['status' => $status, 'raw_payload' => $rawPayload, 'mp_id' => $mpPaymentId],
        );
    }

    public function updateStatusByPreapprovalId(string $mpPreapprovalId, string $status, ?string $rawPayload = null): void
    {
        $this->run(
            'UPDATE payment_transactions
             SET status = :status, raw_payload = COALESCE(:raw_payload, raw_payload)
             WHERE mp_preapproval_id = :mp_id',
            ['status' => $status, 'raw_payload' => $rawPayload, 'mp_id' => $mpPreapprovalId],
        );
    }

    /** Historial de pagos de suscripción de un negocio para MiStudio Control. @return list<array<string, mixed>> */
    public function listSubscriptionPaymentsByTenant(int $tenantId, int $limit = 30): array
    {
        $lim = max(1, min(100, $limit));

        return $this->fetchAll(
            "SELECT id, tenant_id, kind, reference_id, mp_payment_id, mp_preapproval_id,
                    payment_method, amount, currency, status, created_at, updated_at
             FROM payment_transactions
             WHERE kind = 'subscription'
               AND (
                   tenant_id = :tid1
                   OR reference_id IN (SELECT id FROM onboarding_registrations WHERE tenant_id = :tid2)
               )
             ORDER BY id DESC
             LIMIT {$lim}",
            ['tid1' => $tenantId, 'tid2' => $tenantId],
        );
    }

    /** Totales de ingresos por suscripciones aprobadas (global y mes actual). @return array{total: float, month: float} */
    public function sumApprovedSubscriptions(): array
    {
        $row = $this->fetchOne(
            "SELECT
                COALESCE(SUM(amount), 0) AS total_amount,
                COALESCE(SUM(CASE WHEN YEAR(created_at) = YEAR(NOW()) AND MONTH(created_at) = MONTH(NOW()) THEN amount ELSE 0 END), 0) AS month_amount
             FROM payment_transactions
             WHERE kind = 'subscription'
               AND status IN ('approved', 'authorized')",
        );

        return [
            'total' => round((float) ($row['total_amount'] ?? 0), 2),
            'month' => round((float) ($row['month_amount'] ?? 0), 2),
        ];
    }
}
