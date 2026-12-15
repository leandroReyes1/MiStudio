<?php

declare(strict_types=1);

namespace App\Repositories;

/** Catálogo dinámico de planes y modalidades de suscripción (MiStudio Plus). */
final class SubscriptionPlanRepository extends Repository
{
    public const DEFAULT_PLAN_SLUG = 'mistudio-plus-1m';

    /** @return list<array<string, mixed>> */
    public function allActive(): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC',
        );

        return array_map([$this, 'hydrate'], $rows);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $row = $this->fetchOne(
            'SELECT * FROM subscription_plans WHERE slug = :slug AND is_active = 1 LIMIT 1',
            ['slug' => strtolower(trim($slug))],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findDefault(): ?array
    {
        return $this->findBySlug(self::DEFAULT_PLAN_SLUG) ?? ($this->allActive()[0] ?? null);
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT * FROM subscription_plans WHERE id = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    public function updateAmount(int $id, float $amount): void
    {
        $this->run(
            'UPDATE subscription_plans SET transaction_amount = :amount WHERE id = :id',
            ['amount' => round($amount, 2), 'id' => $id],
        );
    }

    public function updatePlanConfig(
        int $id,
        float $amount,
        int $frequency,
        string $frequencyType,
        string $billingLabel,
        string $name,
    ): void {
        $this->run(
            'UPDATE subscription_plans
             SET transaction_amount = :amount,
                 frequency = :frequency,
                 frequency_type = :frequency_type,
                 billing_label = :billing_label,
                 name = :name
             WHERE id = :id',
            [
                'amount'         => round($amount, 2),
                'frequency'      => $frequency,
                'frequency_type' => $frequencyType,
                'billing_label'  => $billingLabel,
                'name'           => $name,
                'id'             => $id,
            ],
        );
    }

    public function clearMercadoPagoPlan(int $id): void
    {
        $this->run(
            'UPDATE subscription_plans SET mercado_pago_plan_id = NULL, init_point = NULL WHERE id = :id',
            ['id' => $id],
        );
    }

    public function updateTrialDaysForAll(int $trialDays): void
    {
        $days = max(0, min(90, $trialDays));
        try {
            $this->run(
                'UPDATE subscription_plans SET trial_days = :days WHERE is_active = 1',
                ['days' => $days],
            );
        } catch (\Throwable) {
            // Si aún no se ejecuta la migración 2026_12_plan_trial_days.sql
        }
    }

    public function getTrialDays(): int
    {
        $plan = $this->findDefault();

        return max(0, (int) ($plan['trial_days'] ?? 0));
    }

    public function saveMercadoPagoPlan(int $id, string $mpPlanId, ?string $initPoint): void
    {
        $this->run(
            'UPDATE subscription_plans
             SET mercado_pago_plan_id = :mp_plan_id,
                 init_point = :init_point
             WHERE id = :id',
            [
                'mp_plan_id' => $mpPlanId,
                'init_point' => $initPoint !== '' ? $initPoint : null,
                'id'         => $id,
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
        $row['frequency'] = (int) $row['frequency'];
        $row['transaction_amount'] = round((float) $row['transaction_amount'], 2);
        $row['trial_days'] = max(0, (int) ($row['trial_days'] ?? 0));
        $row['is_active'] = (bool) $row['is_active'];
        $row['sort_order'] = (int) $row['sort_order'];

        return $row;
    }
}
