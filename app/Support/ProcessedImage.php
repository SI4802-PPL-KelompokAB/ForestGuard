<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class ProcessedImage
{
    /**
     * @param  array{temp_path: string, mime_type: string, file_size: int, latitude?: float|null, longitude?: float|null, captured_at?: CarbonImmutable|null, width?: int|null, height?: int|null}  $attributes
     */
    public function __construct(array $attributes)
    {
        $this->tempPath = $attributes['temp_path'];
        $this->mimeType = $attributes['mime_type'];
        $this->fileSize = $attributes['file_size'];
        $this->latitude = $attributes['latitude'] ?? null;
        $this->longitude = $attributes['longitude'] ?? null;
        $this->capturedAt = $attributes['captured_at'] ?? null;
        $this->width = $attributes['width'] ?? null;
        $this->height = $attributes['height'] ?? null;
    }

    public readonly string $tempPath;

    public readonly string $mimeType;

    public readonly int $fileSize;

    public readonly ?float $latitude;

    public readonly ?float $longitude;

    public readonly ?CarbonImmutable $capturedAt;

    public readonly ?int $width;

    public readonly ?int $height;

    /**
     * Ekstensi berkas yang sesuai dengan MIME yang benar-benar disimpan.
     */
    public function extension(): string
    {
        return match ($this->mimeType) {
            'image/png' => 'png',
            default => 'jpg',
        };
    }

    /**
     * Hapus berkas sementara dari disk setelah selesai disimpan ke storage.
     * Aman dipanggil berulang kali dan tidak melempar error jika berkas sudah tidak ada.
     */
    public function cleanup(): void
    {
        if (file_exists($this->tempPath)) {
            @unlink($this->tempPath);
            clearstatcache(true, $this->tempPath);
        }
    }
}
