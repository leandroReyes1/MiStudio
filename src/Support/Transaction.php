<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use Throwable;

/**
 * Unidad de trabajo. Si ya hay una transacción abierta, se reutiliza
 * (PDO no soporta transacciones anidadas).
 */
final class Transaction
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        if ($this->db->inTransaction()) {
            return $callback();
        }

        $this->db->beginTransaction();

        try {
            $result = $callback();
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
}
