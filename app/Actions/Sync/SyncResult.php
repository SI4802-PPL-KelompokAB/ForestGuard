<?php

namespace App\Actions\Sync;

readonly class SyncResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $status,
        public ?int $entityId,
        public string $message,
        public bool $retryable,
        public int $httpStatus,
        public array $meta = [],
    ) {}

    /** @param array<string, mixed> $meta */
    public static function synced(?int $entityId, string $message = 'Data berhasil disinkronkan.', array $meta = []): self
    {
        return new self('synced', $entityId, $message, false, 200, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function duplicate(?int $entityId, string $message = 'Data sudah pernah disinkronkan (idempoten).', array $meta = []): self
    {
        return new self('duplicate', $entityId, $message, false, 200, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function parentMissing(string $message = 'Data induk belum tersedia di server.', array $meta = []): self
    {
        return new self('parent_missing', null, $message, true, 409, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function failed(string $message, int $httpStatus = 422, bool $retryable = false, array $meta = []): self
    {
        return new self('failed', null, $message, $retryable, $httpStatus, $meta);
    }

    /** @return array<string, mixed> */
    public function toArray(string $clientUuid, string $entityType): array
    {
        return array_filter([
            'status' => $this->status,
            'client_uuid' => $clientUuid,
            'entity_type' => $entityType,
            'server_id' => $this->entityId,
            'message' => $this->message,
            'retryable' => $this->retryable,
            'meta' => $this->meta !== [] ? $this->meta : null,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
