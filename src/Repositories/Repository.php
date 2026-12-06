<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

/**
 * Base de todos los repositorios.
 *
 * Reglas:
 *  - TODA lectura/escritura sobre tablas hijas filtra por `tenant_id = :tenant_id`.
 *  - Los nombres de tabla/columna provienen de constantes internas, nunca del usuario.
 *  - Con ATTR_EMULATE_PREPARES = false cada placeholder debe ser único por consulta.
 */
abstract class Repository
{
    public function __construct(protected readonly PDO $db)
    {
    }

    /** @param array<string, mixed> $params */
    protected function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);

        foreach ($params as $key => $value) {
            [$value, $type] = match (true) {
                is_bool($value) => [(int) $value, PDO::PARAM_INT],
                is_int($value)  => [$value, PDO::PARAM_INT],
                $value === null => [null, PDO::PARAM_NULL],
                default         => [(string) $value, PDO::PARAM_STR],
            };
            $stmt->bindValue(':' . ltrim((string) $key, ':'), $value, $type);
        }

        $stmt->execute();

        return $stmt;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<string, mixed> $data */
    protected function insertRow(string $table, int $tenantId, array $data): int
    {
        unset($data['id'], $data['tenant_id']);
        $data = ['tenant_id' => $tenantId] + $data;

        $columns = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $columns)),
        );

        $this->run($sql, $data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    protected function updateRow(string $table, int $tenantId, int $id, array $data): int
    {
        unset($data['id'], $data['tenant_id']);
        if ($data === []) {
            return 0;
        }

        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));
        $sql = "UPDATE {$table} SET {$sets} WHERE tenant_id = :tenant_id AND id = :id";

        return $this->run($sql, $data + ['tenant_id' => $tenantId, 'id' => $id])->rowCount();
    }

    protected function deleteRow(string $table, int $tenantId, int $id): int
    {
        return $this->run(
            "DELETE FROM {$table} WHERE tenant_id = :tenant_id AND id = :id",
            ['tenant_id' => $tenantId, 'id' => $id],
        )->rowCount();
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $allowed
     * @return array<string, mixed>
     */
    protected static function only(array $data, array $allowed): array
    {
        return array_intersect_key($data, array_flip($allowed));
    }
}
