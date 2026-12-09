<?php

declare(strict_types=1);

namespace App\Repositories;

final class OnboardingRepository extends Repository
{
    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $allowed = [
            'business_name', 'slug', 'plan_slug', 'owner_name', 'owner_email', 'owner_recovery_email', 'owner_phone', 'accepted_terms_at', 'password_hash',
            'external_user_id', 'otp_code_hash', 'otp_channel', 'otp_expires_at', 'amount', 'status',
        ];
        $filtered = self::only($data, $allowed);
        $cols = array_keys($filtered);
        $sql = sprintf(
            'INSERT INTO onboarding_registrations (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $cols)),
        );
        $this->run($sql, $filtered);

        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->fetchOne('SELECT * FROM onboarding_registrations WHERE id = :id LIMIT 1', ['id' => $id]);

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findByMpPaymentId(string $mpPaymentId): ?array
    {
        $row = $this->fetchOne(
            'SELECT * FROM onboarding_registrations WHERE mp_payment_id = :mp_id LIMIT 1',
            ['mp_id' => $mpPaymentId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findByMpPreapprovalId(string $mpPreapprovalId): ?array
    {
        $row = $this->fetchOne(
            'SELECT * FROM onboarding_registrations WHERE mp_preapproval_id = :mp_id LIMIT 1',
            ['mp_id' => $mpPreapprovalId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    public function updateOtp(int $id, string $otpHash, string $expiresAt): void
    {
        $this->run(
            'UPDATE onboarding_registrations SET otp_code_hash = :hash, otp_expires_at = :exp WHERE id = :id',
            ['hash' => $otpHash, 'exp' => $expiresAt, 'id' => $id],
        );
    }

    public function updatePlan(int $id, string $planSlug, float $amount): void
    {
        $this->run(
            'UPDATE onboarding_registrations
             SET plan_slug = :plan_slug,
                 amount = :amount,
                 spei_clabe = NULL,
                 spei_bank = NULL,
                 spei_reference = NULL,
                 spei_ticket_url = NULL
             WHERE id = :id',
            [
                'plan_slug' => $planSlug,
                'amount'    => $amount,
                'id'        => $id,
            ],
        );
    }

    public function markOtpVerified(int $id): void
    {
        $this->run(
            "UPDATE onboarding_registrations
             SET status = IF(status = 'otp_pending', 'otp_verified', status),
                 otp_verified_at = NOW(),
                 otp_code_hash = NULL
             WHERE id = :id",
            ['id' => $id],
        );
    }

    /** Verifica si ya se otorgó una prueba gratuita o activación previa para ese correo o teléfono. */
    public function hasPriorTrialByEmailOrPhone(string $email, string $phone): bool
    {
        $emailNorm = strtolower(trim($email));
        $phoneNorm = preg_replace('/\D+/', '', $phone) ?? '';

        $sql = "SELECT id FROM onboarding_registrations
                WHERE (payment_method = 'free_trial' OR status = 'paid')
                  AND (LOWER(owner_email) = :email";
        $params = ['email' => $emailNorm];
        if ($phoneNorm !== '') {
            $sql .= " OR REPLACE(REPLACE(REPLACE(owner_phone, ' ', ''), '-', ''), '+', '') = :phone";
            $params['phone'] = $phoneNorm;
        }
        $sql .= ') LIMIT 1';

        return $this->fetchOne($sql, $params) !== null;
    }

    /** @param array<string, mixed> $data */
    public function setPaymentPending(int $id, array $data): void
    {
        $this->run(
            "UPDATE onboarding_registrations
             SET status = 'payment_pending',
                 payment_method = :payment_method,
                 mp_preapproval_id = :mp_preapproval_id,
                 mp_payment_id = :mp_payment_id,
                 spei_clabe = :spei_clabe,
                 spei_bank = :spei_bank,
                 spei_reference = :spei_reference,
                 spei_ticket_url = :spei_ticket_url
             WHERE id = :id",
            [
                'payment_method'    => $data['payment_method'] ?? null,
                'mp_preapproval_id' => $data['mp_preapproval_id'] ?? null,
                'mp_payment_id'     => $data['mp_payment_id'] ?? null,
                'spei_clabe'        => $data['spei_clabe'] ?? null,
                'spei_bank'         => $data['spei_bank'] ?? null,
                'spei_reference'    => $data['spei_reference'] ?? null,
                'spei_ticket_url'   => $data['spei_ticket_url'] ?? null,
                'id'                => $id,
            ],
        );
    }

    public function markPaid(int $id, int $tenantId, ?string $mpPaymentId = null, ?string $mpPreapprovalId = null): void
    {
        $this->run(
            "UPDATE onboarding_registrations
             SET status = 'paid',
                 tenant_id = :tenant_id,
                 mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id),
                 mp_preapproval_id = COALESCE(:mp_preapproval_id, mp_preapproval_id),
                 welcome_email_sent_at = COALESCE(welcome_email_sent_at, NOW())
             WHERE id = :id",
            [
                'tenant_id'         => $tenantId,
                'mp_payment_id'     => $mpPaymentId,
                'mp_preapproval_id' => $mpPreapprovalId,
                'id'                => $id,
            ],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['tenant_id'] = $row['tenant_id'] !== null ? (int) $row['tenant_id'] : null;
        $row['amount'] = (float) $row['amount'];

        return $row;
    }
}
