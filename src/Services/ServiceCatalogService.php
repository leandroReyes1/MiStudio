<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Repositories\ServiceRepository;
use App\Support\Validator;

/** Catálogo de servicios del negocio. */
final class ServiceCatalogService
{
    public function __construct(private readonly ServiceRepository $services)
    {
    }

    /**
     * Servicios activos agrupados por categoría (portal público).
     *
     * @return list<array{category: string, services: list<array<string, mixed>>}>
     */
    public function publicCatalog(int $tenantId): array
    {
        $groups = [];
        foreach ($this->services->all($tenantId, onlyActive: true) as $s) {
            $groups[$s['category']][] = [
                'id'               => $s['id'],
                'name'             => $s['name'],
                'description'      => $s['description'],
                'price'            => $s['price'],
                'retouch_price'    => $s['retouch_price'] ?? null,
                'duration_minutes' => $s['duration_minutes'],
            ];
        }

        return array_map(
            static fn (string $category, array $services): array => ['category' => $category, 'services' => $services],
            array_keys($groups),
            array_values($groups),
        );
    }

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId): array
    {
        return $this->services->all($tenantId);
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id): array
    {
        return $this->services->find($tenantId, $id) ?? throw new NotFoundException('El servicio no existe.');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $tenantId, array $input): array
    {
        $data = $this->validate($input);
        $this->services->ensureCategory($tenantId, (string) $data['category']);
        $id = $this->services->create($tenantId, $data);

        return $this->get($tenantId, $id);
    }

    /**
     * Actualización parcial (los campos omitidos conservan su valor).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->get($tenantId, $id);
        $data = $this->validate(array_merge($current, $input));
        $this->services->ensureCategory($tenantId, (string) $data['category']);
        $this->services->update($tenantId, $id, $data);

        return $this->get($tenantId, $id);
    }

    /** @return list<array{id: int, name: string, services_count: int}> */
    public function listCategories(int $tenantId): array
    {
        return $this->services->categories($tenantId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id: int, name: string, services_count: int}
     */
    public function createCategory(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $name = $v->string('name', required: true, min: 2, max: 80);
        $v->validate();

        if ($this->services->findCategoryByName($tenantId, (string) $name) !== null) {
            throw new ConflictException('Ya existe una categoría con ese nombre.', 'CATEGORY_EXISTS');
        }

        $id = $this->services->createCategory($tenantId, (string) $name);

        return ['id' => $id, 'name' => (string) $name, 'services_count' => 0];
    }

    /** @return array{deleted: bool} */
    public function deleteCategory(int $tenantId, int $id): array
    {
        $cat = $this->services->findCategoryById($tenantId, $id)
            ?? throw new NotFoundException('La categoría no existe.');

        if ($this->services->countServicesInCategory($tenantId, $cat['name']) > 0) {
            throw new ConflictException(
                'Esta categoría tiene servicios asignados. Cámbialos de categoría antes de eliminarla.',
                'CATEGORY_IN_USE',
            );
        }

        return ['deleted' => $this->services->deleteCategory($tenantId, $id)];
    }

    /**
     * Si el servicio tiene historial de citas no se borra: se desactiva.
     *
     * @return array{deleted: bool, deactivated: bool}
     */
    public function delete(int $tenantId, int $id): array
    {
        $this->get($tenantId, $id);

        if ($this->services->hasAppointments($tenantId, $id)) {
            $this->services->update($tenantId, $id, ['is_active' => false]);

            return ['deleted' => false, 'deactivated' => true];
        }

        return ['deleted' => $this->services->delete($tenantId, $id), 'deactivated' => false];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $v = new Validator($input);
        $data = [
            'category'         => $v->string('category', max: 80) ?? 'General',
            'name'             => $v->string('name', required: true, max: 120, min: 2),
            'description'      => $v->string('description', max: 2000),
            'price'            => $v->decimal('price', required: true, min: 0, max: 99999999.99),
            'retouch_price'    => ($input['retouch_price'] ?? null) === '' || ($input['retouch_price'] ?? null) === null
                ? null
                : $v->decimal('retouch_price', required: false, min: 0, max: 99999999.99),
            'duration_minutes' => $v->int('duration_minutes', required: true, min: 5, max: 720),
            'buffer_minutes'   => $v->int('buffer_minutes', min: 0, max: 240) ?? 0,
            'is_active'        => $v->bool('is_active', default: true),
        ];
        $v->validate();

        return $data;
    }
}
