<?php

namespace App\Actions\Sync\Contracts;

use App\Actions\Sync\SyncResult;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface SyncEntityHandler
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(
        User $ranger,
        string $entityType,
        string $clientUuid,
        array $payload,
        ?UploadedFile $photo = null,
    ): SyncResult;
}
