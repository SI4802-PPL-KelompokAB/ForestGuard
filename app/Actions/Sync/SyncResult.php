<?php

namespace App\Actions\Sync;

readonly class SyncResult
{
    public string $status;

    public ?int $entityId;

    public string $message;

    public bool $retryable;

    public int $httpStatus;

    /** @var array<string, mixed> */
    public array $meta;

    /**
     * @param  array{status: string, entityId: ?int, message: string, retryable: bool, httpStatus: int, meta?: array<string, mixed>}  $attributes
     */
    private function __construct(array $attributes)
    {
        $this->status = $attributes['status'];
        $this->entityId = $attributes['entityId'];
        $this->message = $attributes['message'];
        $this->retryable = $attributes['retryable'];
        $this->httpStatus = $attributes['httpStatus'];
        $this->meta = $attributes['meta'] ?? [];
    }

    /** @param array<string, mixed> $meta */
    public static function synced(?int $entityId, string $message = 'Data berhasil disinkronkan.', array $meta = []): self
    {
        return new self(compact('entityId', 'message', 'meta') + [
            'status' => 'synced',
            'retryable' => false,
            'httpStatus' => 200,
        ]);
    }

    /** @param array<string, mixed> $meta */
    public static function duplicate(?int $entityId, string $message = 'Data sudah pernah disinkronkan (idempoten).', array $meta = []): self
    {
        return new self(compact('entityId', 'message', 'meta') + [
            'status' => 'duplicate',
            'retryable' => false,
            'httpStatus' => 200,
        ]);
    }

    /** @param array<string, mixed> $meta */
    public static function parentMissing(string $message = 'Data induk belum tersedia di server.', array $meta = []): self
    {
        return new self(compact('message', 'meta') + [
            'status' => 'parent_missing',
            'entityId' => null,
            'retryable' => true,
            'httpStatus' => 409,
        ]);
    }

    /** @param array{httpStatus?: int, retryable?: bool, meta?: array<string, mixed>} $options */
    public static function failed(string $message, array $options = []): self
    {
        return new self([
            'status' => 'failed',
            'entityId' => null,
            'message' => $message,
            'retryable' => $options['retryable'] ?? false,
            'httpStatus' => $options['httpStatus'] ?? 422,
            'meta' => $options['meta'] ?? [],
        ]);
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
