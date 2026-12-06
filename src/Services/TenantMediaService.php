<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\GalleryRepository;
use App\Repositories\StaffRepository;
use App\Repositories\TenantRepository;
use finfo;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Logo, fotos del equipo y galería de fotos del negocio subidos desde el panel.
 *
 * Se guardan en public/uploads/tenants/{tenant_id}/ con nombre aleatorio
 * (nunca el nombre original) y la extensión se deduce del CONTENIDO real
 * del archivo, no de lo que diga el navegador.
 */
final class TenantMediaService
{
    /** tipo => columna en tenants */
    public const KINDS = ['logo' => 'logo_url'];

    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_VIDEO_BYTES = 25 * 1024 * 1024;

    private const VIDEO_EXTENSIONS = [
        'video/mp4'        => 'mp4',
        'video/webm'       => 'webm',
        'video/quicktime'  => 'mov',
        'video/ogg'        => 'ogv',
    ];

    private const MIME_EXTENSIONS = [
        'image/jpeg'               => 'jpg',
        'image/pjpeg'              => 'jpg',
        'image/png'                => 'png',
        'image/gif'                => 'gif',
        'image/webp'               => 'webp',
        'image/avif'               => 'avif',
        'image/bmp'                => 'bmp',
        'image/x-ms-bmp'           => 'bmp',
        'image/svg+xml'            => 'svg',
        'image/x-icon'             => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    public function __construct(
        private readonly TenantRepository $tenants,
        private readonly TenantSettingsService $settings,
        private readonly GalleryRepository $gallery,
        private readonly StaffRepository $staff,
        private readonly string $publicPath,
        private readonly string $basePath,
    ) {
    }

    /** @return array<string, mixed> configuración actualizada del negocio */
    public function store(int $tenantId, string $kind, ?UploadedFileInterface $file): array
    {
        $column = self::KINDS[$kind] ?? throw new NotFoundException('Tipo de imagen no válido.');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => 'Selecciona una imagen.']);
        }
        $this->assertUploaded($file);

        $contents = (string) $file->getStream();
        $extension = $this->detectExtension($contents);

        $directory = $this->directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("No se pudo crear el directorio {$directory}");
        }

        $filename = sprintf('%s-%s.%s', $kind, bin2hex(random_bytes(8)), $extension);
        if (file_put_contents("{$directory}/{$filename}", $contents, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }

        $previous = $this->settings->get($tenantId)[$column] ?? null;
        $this->tenants->updateBranding($tenantId, [$column => $this->publicUrl($tenantId, $filename)]);
        $this->deleteLocalFile($tenantId, $previous);

        return $this->settings->get($tenantId);
    }

    /** @return array<string, mixed> */
    public function remove(int $tenantId, string $kind): array
    {
        $column = self::KINDS[$kind] ?? throw new NotFoundException('Tipo de imagen no válido.');

        $previous = $this->settings->get($tenantId)[$column] ?? null;
        $this->tenants->updateBranding($tenantId, [$column => null]);
        $this->deleteLocalFile($tenantId, $previous);

        return $this->settings->get($tenantId);
    }

    /**
     * Sube una foto a la galería de trabajos del negocio.
     *
     * @return array<string, mixed>
     */
    public function storeGalleryImage(int $tenantId, ?UploadedFileInterface $file, ?string $title = null): array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => 'Selecciona una imagen.']);
        }
        $this->assertUploaded($file);

        $contents = (string) $file->getStream();
        $extension = $this->detectExtension($contents);

        $directory = $this->directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("No se pudo crear el directorio {$directory}");
        }

        $filename = sprintf('trabajo-%s.%s', bin2hex(random_bytes(8)), $extension);
        if (file_put_contents("{$directory}/{$filename}", $contents, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }

        $imageUrl = $this->publicUrl($tenantId, $filename);
        $nextOrder = $this->gallery->nextOrder($tenantId);

        return $this->gallery->create($tenantId, $imageUrl, $title, $nextOrder);
    }

    /**
     * Elimina una foto de la galería y borra el archivo local si existe.
     */
    public function removeGalleryImage(int $tenantId, int $id): void
    {
        $item = $this->gallery->find($tenantId, $id) ?? throw new NotFoundException('Foto no encontrada en la galería.');
        $this->gallery->delete($tenantId, $id);
        $this->deleteLocalFile($tenantId, $item['image_url']);
    }

    /**
     * Sube o reemplaza la foto de perfil de un miembro del equipo.
     *
     * @return array<string, mixed>
     */
    public function storeStaffAvatar(int $tenantId, int $staffId, ?UploadedFileInterface $file): array
    {
        $member = $this->staff->find($tenantId, $staffId) ?? throw new NotFoundException('El especialista no existe.');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => 'Selecciona una imagen.']);
        }
        $this->assertUploaded($file);

        $contents = (string) $file->getStream();
        $extension = $this->detectExtension($contents);

        $directory = $this->directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("No se pudo crear el directorio {$directory}");
        }

        $filename = sprintf('staff-%d-%s.%s', $staffId, bin2hex(random_bytes(8)), $extension);
        if (file_put_contents("{$directory}/{$filename}", $contents, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }

        $previous = $member['avatar_url'] ?? null;
        $this->staff->update($tenantId, $staffId, ['avatar_url' => $this->publicUrl($tenantId, $filename)]);
        $this->deleteLocalFile($tenantId, $previous);

        return $this->staff->find($tenantId, $staffId) ?? $member;
    }

    /**
     * Quita la foto de perfil de un miembro del equipo y borra el archivo local si existe.
     *
     * @return array<string, mixed>
     */
    public function removeStaffAvatar(int $tenantId, int $staffId): array
    {
        $member = $this->staff->find($tenantId, $staffId) ?? throw new NotFoundException('El especialista no existe.');

        $previous = $member['avatar_url'] ?? null;
        $this->staff->update($tenantId, $staffId, ['avatar_url' => null]);
        $this->deleteLocalFile($tenantId, $previous);

        return $this->staff->find($tenantId, $staffId) ?? $member;
    }

    /**
     * Guarda una imagen genérica (producto, promoción, etc.) y devuelve su URL pública.
     */
    public function storeImageFile(int $tenantId, string $prefix, ?UploadedFileInterface $file): string
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => 'Selecciona una imagen.']);
        }
        $this->assertUploaded($file);

        $contents = (string) $file->getStream();
        $extension = $this->detectExtension($contents);

        return $this->writeFile($tenantId, $prefix, $extension, $contents);
    }

    /**
     * Guarda una imagen O un video para promociones y devuelve ['media_type' => 'image'|'video', 'url' => string].
     *
     * @return array{media_type: 'image'|'video', url: string}
     */
    public function storePromoMedia(int $tenantId, ?UploadedFileInterface $file): array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['file' => 'Selecciona una imagen o video.']);
        }

        $error = $file->getError();
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new ValidationException(['file' => 'El archivo supera el tamaño permitido por el servidor (' . ini_get('upload_max_filesize') . ').']);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => "No se pudo subir el archivo (código {$error}). Intenta de nuevo."]);
        }

        $contents = (string) $file->getStream();
        if ($contents === '') {
            throw new ValidationException(['file' => 'El archivo está vacío.']);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: '';
        if (isset(self::VIDEO_EXTENSIONS[$mime])) {
            if (strlen($contents) > self::MAX_VIDEO_BYTES) {
                throw new ValidationException(['file' => 'El video no puede pesar más de 25 MB.']);
            }

            return [
                'media_type' => 'video',
                'url'        => $this->writeFile($tenantId, 'promo', self::VIDEO_EXTENSIONS[$mime], $contents),
            ];
        }

        if (strlen($contents) > self::MAX_BYTES) {
            throw new ValidationException(['file' => 'La imagen no puede pesar más de 5 MB.']);
        }

        $extension = $this->detectExtension($contents);

        return [
            'media_type' => 'image',
            'url'        => $this->writeFile($tenantId, 'promo', $extension, $contents),
        ];
    }

    /** Elimina un archivo local del tenant (productos, promociones, etc.). */
    public function deleteFile(int $tenantId, ?string $url): void
    {
        $this->deleteLocalFile($tenantId, $url);
    }

    private function writeFile(int $tenantId, string $prefix, string $extension, string $contents): string
    {
        $directory = $this->directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("No se pudo crear el directorio {$directory}");
        }

        $filename = sprintf('%s-%s.%s', $prefix, bin2hex(random_bytes(8)), $extension);
        if (file_put_contents("{$directory}/{$filename}", $contents, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo guardar el archivo.');
        }

        return $this->publicUrl($tenantId, $filename);
    }

    private function assertUploaded(UploadedFileInterface $file): void
    {
        $error = $file->getError();

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new ValidationException(['file' => 'La imagen supera el tamaño permitido por el servidor (' . ini_get('upload_max_filesize') . ').']);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => "No se pudo subir la imagen (código {$error}). Intenta de nuevo."]);
        }
        if (($file->getSize() ?? 0) > self::MAX_BYTES) {
            throw new ValidationException(['file' => 'La imagen no puede pesar más de 5 MB.']);
        }
    }

    private function detectExtension(string $contents): string
    {
        if ($contents === '') {
            throw new ValidationException(['file' => 'El archivo está vacío.']);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: '';

        // SVG: finfo puede reportarlo como XML/texto. Se acepta solo si no trae código ejecutable.
        if ($mime === 'image/svg+xml' || (in_array($mime, ['text/xml', 'application/xml', 'text/plain', 'text/html'], true) && preg_match('/<svg[\s>]/i', $contents))) {
            if (preg_match('/<script|javascript:|\son[a-z]+\s*=|<foreignObject|<iframe|<embed|<object/i', $contents)) {
                throw new ValidationException(['file' => 'El SVG contiene código no permitido. Usa otro archivo.']);
            }

            return 'svg';
        }

        if (in_array($mime, ['image/heic', 'image/heif', 'image/heic-sequence'], true)) {
            throw new ValidationException(['file' => 'Las fotos HEIC de iPhone no se ven en todos los navegadores. Expórtala como JPG o PNG.']);
        }

        $extension = self::MIME_EXTENSIONS[$mime] ?? null;
        if ($extension === null) {
            throw new ValidationException(['file' => 'El archivo no es una imagen válida (JPG, PNG, WEBP, GIF, AVIF, BMP, SVG o ICO).']);
        }

        // Verificación extra para formatos rasterizados: que realmente se pueda leer como imagen.
        if (!in_array($extension, ['ico', 'avif'], true) && @getimagesizefromstring($contents) === false) {
            throw new ValidationException(['file' => 'La imagen está dañada o no se puede leer.']);
        }

        return $extension;
    }

    private function directory(int $tenantId): string
    {
        return "{$this->publicPath}/uploads/tenants/{$tenantId}";
    }

    private function publicUrl(int $tenantId, string $filename): string
    {
        return "{$this->basePath}/uploads/tenants/{$tenantId}/{$filename}";
    }

    /** Borra el archivo anterior SOLO si pertenece a la carpeta de este tenant. */
    private function deleteLocalFile(int $tenantId, ?string $url): void
    {
        $prefix = "{$this->basePath}/uploads/tenants/{$tenantId}/";
        if ($url === null || !str_starts_with($url, $prefix)) {
            return;
        }

        $path = $this->directory($tenantId) . '/' . basename(substr($url, strlen($prefix)));
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
