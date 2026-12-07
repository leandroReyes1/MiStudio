<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Repositories\ClientAddressRepository;
use App\Support\Validator;

/**
 * Gestión de "Mis direcciones" guardadas en la cuenta del cliente.
 */
final class ClientAddressService
{
    public function __construct(private readonly ClientAddressRepository $addresses)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $tenantId, int $clientId, ?int $globalUserId): array
    {
        return array_map($this->format(...), $this->addresses->listForOwner($tenantId, $clientId, $globalUserId));
    }

    /**
     * Valida y guarda una nueva dirección para el cliente.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $tenantId, int $clientId, ?int $globalUserId, array $input): array
    {
        $data = self::validateAddress($input);
        $existing = $this->addresses->listForOwner($tenantId, $clientId, $globalUserId);
        $data['is_default'] = $existing === [] || !empty($input['is_default']);

        $dup = $this->addresses->findDuplicate($tenantId, $clientId, $globalUserId, $data);
        if ($dup !== null) {
            if ($data['is_default'] && !$dup['is_default']) {
                $this->addresses->setDefault($tenantId, $clientId, $globalUserId, (int) $dup['id']);
                $dup['is_default'] = true;
            }

            return $this->format($dup);
        }

        $id = $this->addresses->create($tenantId, $clientId, $globalUserId, $data);
        $row = $this->addresses->findOwned($tenantId, $clientId, $globalUserId, $id);

        return $this->format($row ?? $data + ['id' => $id]);
    }

    /**
     * Guarda automáticamente una dirección usada al hacer un pedido si todavía no existe en "Mis direcciones".
     *
     * @param array<string, mixed> $validatedAddress
     * @return array<string, mixed>
     */
    public function saveIfNew(int $tenantId, int $clientId, ?int $globalUserId, array $validatedAddress): array
    {
        $dup = $this->addresses->findDuplicate($tenantId, $clientId, $globalUserId, $validatedAddress);
        if ($dup !== null) {
            return $this->format($dup);
        }

        $existing = $this->addresses->listForOwner($tenantId, $clientId, $globalUserId);
        $id = $this->addresses->create($tenantId, $clientId, $globalUserId, [
            'label'         => $validatedAddress['label'] ?? null,
            'property_type' => $validatedAddress['property_type'],
            'street'        => $validatedAddress['street'],
            'ext_number'    => $validatedAddress['ext_number'],
            'int_number'    => $validatedAddress['int_number'] ?? null,
            'neighborhood'  => $validatedAddress['neighborhood'],
            'cross_streets' => $validatedAddress['cross_streets'] ?? null,
            'city'          => $validatedAddress['city'],
            'state'         => $validatedAddress['state'],
            'postal_code'   => $validatedAddress['postal_code'],
            'is_default'    => $existing === [],
        ]);
        $row = $this->addresses->findOwned($tenantId, $clientId, $globalUserId, $id);

        return $this->format($row ?? $validatedAddress + ['id' => $id]);
    }

    /** @return array<string, mixed> */
    public function findOwnedOrFail(int $tenantId, int $clientId, ?int $globalUserId, int $id): array
    {
        $row = $this->addresses->findOwned($tenantId, $clientId, $globalUserId, $id);
        if ($row === null) {
            throw new NotFoundException('La dirección seleccionada no existe.');
        }

        return $this->format($row);
    }

    /** @return list<array<string, mixed>> */
    public function setDefault(int $tenantId, int $clientId, ?int $globalUserId, int $id): array
    {
        $row = $this->addresses->findOwned($tenantId, $clientId, $globalUserId, $id);
        if ($row === null) {
            throw new NotFoundException('La dirección seleccionada no existe.');
        }

        $this->addresses->setDefault($tenantId, $clientId, $globalUserId, $id);

        return $this->list($tenantId, $clientId, $globalUserId);
    }

    /** @return list<array<string, mixed>> */
    public function delete(int $tenantId, int $clientId, ?int $globalUserId, int $id): array
    {
        if (!$this->addresses->delete($tenantId, $clientId, $globalUserId, $id)) {
            throw new NotFoundException('La dirección seleccionada no existe.');
        }

        return $this->list($tenantId, $clientId, $globalUserId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateAddress(array $input): array
    {
        $v = new Validator($input);
        $label = $v->string('label', max: 60);
        $propertyType = $v->in('property_type', OrderService::PROPERTY_TYPES, required: true);
        $street = $v->string('street', required: true, min: 2, max: 160);
        $extNumber = $v->string('ext_number', required: true, min: 1, max: 30);
        $intNumber = $v->string('int_number', max: 30);
        $neighborhood = $v->string('neighborhood', required: true, min: 2, max: 120);
        $crossStreets = $v->string('cross_streets', max: 200);
        $city = $v->string('city', required: true, min: 2, max: 120);
        $state = $v->string('state', required: true, min: 2, max: 120);
        $postalCode = $v->string('postal_code', required: true, min: 4, max: 10);
        $v->validate();

        return [
            'label'         => $label,
            'property_type' => (string) $propertyType,
            'street'        => (string) $street,
            'ext_number'    => (string) $extNumber,
            'int_number'    => $intNumber,
            'neighborhood'  => (string) $neighborhood,
            'cross_streets' => $crossStreets,
            'city'          => (string) $city,
            'state'         => (string) $state,
            'postal_code'   => (string) $postalCode,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        $type = (string) ($row['property_type'] ?? 'casa');
        $typeLabel = OrderService::PROPERTY_LABELS[$type] ?? ucfirst($type);
        $line1 = trim((string) ($row['street'] ?? '') . ' #' . (string) ($row['ext_number'] ?? ''));
        if (!empty($row['int_number'])) {
            $line1 .= ' Int. ' . trim((string) $row['int_number']);
        }
        $parts = array_filter([
            $line1,
            !empty($row['neighborhood']) ? 'Col. ' . trim((string) $row['neighborhood']) : null,
            !empty($row['cross_streets']) ? 'Ref: ' . trim((string) $row['cross_streets']) : null,
            trim(implode(', ', array_filter([
                trim((string) ($row['city'] ?? '')),
                trim((string) ($row['state'] ?? '')),
                !empty($row['postal_code']) ? 'C.P. ' . trim((string) $row['postal_code']) : null,
            ]))),
        ]);

        $row['property_label'] = $typeLabel;
        $row['summary_text'] = implode(' · ', $parts);

        return $row;
    }
}
