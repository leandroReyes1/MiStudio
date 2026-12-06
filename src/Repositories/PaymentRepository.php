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
}
