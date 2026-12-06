<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Repositories\PromotionRepository;
use App\Support\SocialLink;
use App\Support\Validator;
use Psr\Http\Message\UploadedFileInterface;

/** Gestión de anuncios y promociones del estudio (imagen, video o link de YouTube/redes). */
final class PromotionService
{
    public function __construct(
        private readonly PromotionRepository $promotions,
        private readonly TenantMediaService $media,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function publicList(int $tenantId): array
    {
        return array_map(static fn (array $p): array => [
            'id'          => $p['id'],
            'title'       => $p['title'],
            'description' => $p['description'],
            'media_type'  => $p['media_type'],
            'media_url'   => $p['media_url'],
            'link_url'    => $p['link_url'],
        ], $this->promotions->all($tenantId, onlyActive: true));
    }

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId): array
    {
        return $this->promotions->all($tenantId);
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id): array
    {
        return $this->promotions->find($tenantId, $id) ?? throw new NotFoundException('La promoción no existe.');
    }

    /**
     * Crea una promoción desde un link externo (YouTube, TikTok, Instagram, Facebook, etc.).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createFromLink(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $title = $v->string('title', max: 140);
        $description = $v->string('description', max: 500);
        $mediaUrl = SocialLink::normalize($v, $input, 'media_url');
        if ($mediaUrl === null && !$v->hasErrors()) {
            $v->addError('media_url', 'Pega el link de YouTube o de tu red social.');
        }
        $linkUrl = SocialLink::normalize($v, $input, 'link_url');
        $isActive = $v->bool('is_active', default: true);
        $v->validate();

        $resolvedUrl = $this->resolveTikTokShortUrl((string) $mediaUrl);

        $id = $this->promotions->create($tenantId, [
            'title'       => $title,
            'description' => $description,
            'media_type'  => 'link',
            'media_url'   => $resolvedUrl,
            'link_url'    => $linkUrl ?? $resolvedUrl,
            'is_active'   => $isActive,
            'sort_order'  => $this->promotions->nextOrder($tenantId),
        ]);

        return $this->get($tenantId, $id);
    }

    /**
     * Crea una promoción subiendo una foto o video (detecta el tipo automáticamente).
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function createFromUpload(int $tenantId, ?UploadedFileInterface $file, array $fields): array
    {
        $v = new Validator($fields);
        $title = $v->string('title', max: 140);
        $description = $v->string('description', max: 500);
        $linkUrl = SocialLink::normalize($v, $fields, 'link_url');
        $v->validate();

        $stored = $this->media->storePromoMedia($tenantId, $file);

        $id = $this->promotions->create($tenantId, [
            'title'       => $title,
            'description' => $description,
            'media_type'  => $stored['media_type'],
            'media_url'   => $stored['url'],
            'link_url'    => $linkUrl,
            'is_active'   => true,
            'sort_order'  => $this->promotions->nextOrder($tenantId),
        ]);

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->get($tenantId, $id);
        $merged = array_merge($current, $input);

        $v = new Validator($merged);
        $data = [
            'title'       => $v->string('title', max: 140),
            'description' => $v->string('description', max: 500),
            'link_url'    => SocialLink::normalize($v, $merged, 'link_url'),
            'is_active'   => $v->bool('is_active', default: true),
            'sort_order'  => $v->int('sort_order', min: 0, max: 65000) ?? $current['sort_order'],
        ];
        if ($current['media_type'] === 'link' && array_key_exists('media_url', $input)) {
            $data['media_url'] = SocialLink::normalize($v, $merged, 'media_url');
            if ($data['media_url'] === null && !$v->hasErrors()) {
                $v->addError('media_url', 'El link es obligatorio.');
            }
        }
        $v->validate();

        $this->promotions->update($tenantId, $id, $data);

        return $this->get($tenantId, $id);
    }

    public function delete(int $tenantId, int $id): void
    {
        $current = $this->get($tenantId, $id);
        $this->promotions->delete($tenantId, $id);
        if ($current['media_type'] !== 'link') {
            $this->media->deleteFile($tenantId, $current['media_url']);
        }
    }

    /**
     * Resuelve enlaces cortos de TikTok móvil (vm.tiktok.com, vt.tiktok.com, tiktok.com/t/...)
     * a su URL canónica con ID de video para poder reproducirlos embebidos.
     */
    private function resolveTikTokShortUrl(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $isShort = in_array($host, ['vm.tiktok.com', 'vt.tiktok.com'], true)
            || (in_array($host, ['tiktok.com', 'www.tiktok.com'], true) && str_starts_with($path, '/t/'));

        if (!$isShort) {
            return $url;
        }

        $ctx = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'timeout'         => 4,
                'follow_location' => 0,
                'ignore_errors'   => true,
                'header'          => "User-Agent: Mozilla/5.0\r\n",
            ],
        ]);
        @file_get_contents($url, false, $ctx);
        foreach ($http_response_header ?? [] as $header) {
            if (stripos($header, 'Location:') === 0) {
                $target = trim(substr($header, 9));
                $targetHost = strtolower((string) parse_url($target, PHP_URL_HOST));
                if ($target !== '' && str_ends_with($targetHost, 'tiktok.com') && preg_match('#/(?:video|v)/(\d{10,25})#', $target)) {
                    return mb_substr($target, 0, 500);
                }
            }
        }

        return $url;
    }
}
