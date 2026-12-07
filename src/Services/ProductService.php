<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Repositories\ProductRepository;
use App\Support\SocialLink;
use App\Support\Validator;
use Psr\Http\Message\UploadedFileInterface;

/** Gestión de productos en venta por negocio. */
final class ProductService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly TenantMediaService $media,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function publicList(int $tenantId): array
    {
        return array_map(static fn (array $p): array => [
            'id'             => $p['id'],
            'name'           => $p['name'],
            'description'    => $p['description'],
            'price'          => $p['price'],
            'stock_quantity' => $p['stock_quantity'],
            'image_url'      => $p['image_url'],
        ], $this->products->all($tenantId, onlyActive: true));
    }

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId): array
    {
        return $this->products->all($tenantId);
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id): array
    {
        return $this->products->find($tenantId, $id) ?? throw new NotFoundException('El producto no existe.');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $tenantId, array $input): array
    {
        $id = $this->products->create($tenantId, $this->validate($input));

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->get($tenantId, $id);
        $this->products->update($tenantId, $id, $this->validate(array_merge($current, $input)));

        return $this->get($tenantId, $id);
    }

    public function delete(int $tenantId, int $id): void
    {
        $current = $this->get($tenantId, $id);
        $this->products->delete($tenantId, $id);
        $this->media->deleteFile($tenantId, $current['image_url']);
    }

    /** @return array<string, mixed> */
    public function uploadImage(int $tenantId, int $id, ?UploadedFileInterface $file): array
    {
        $current = $this->get($tenantId, $id);
        $url = $this->media->storeImageFile($tenantId, "prod-{$id}", $file);
        $this->products->update($tenantId, $id, ['image_url' => $url]);
        $this->media->deleteFile($tenantId, $current['image_url']);

        return $this->get($tenantId, $id);
    }

    /** @return array<string, mixed> */
    public function deleteImage(int $tenantId, int $id): array
    {
        $current = $this->get($tenantId, $id);
        $this->products->update($tenantId, $id, ['image_url' => null]);
        $this->media->deleteFile($tenantId, $current['image_url']);

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $v = new Validator($input);
        $rawImage = $input['image_url'] ?? null;
        $imageUrl = SocialLink::isLocalUpload($rawImage)
            ? $rawImage
            : $v->url('image_url', max: 500);

        $data = [
            'name'           => $v->string('name', required: true, max: 120, min: 2),
            'description'    => $v->string('description', max: 2000),
            'price'          => $v->decimal('price', required: true, min: 0, max: 999999.99),
            'stock_quantity' => $v->int('stock_quantity', min: 0, max: 999999) ?? 0,
            'image_url'      => $imageUrl,
            'is_active'      => $v->bool('is_active', default: true),
            'sort_order'     => $v->int('sort_order', min: 0, max: 65000) ?? 0,
        ];
        $v->validate();

        return $data;
    }
}
