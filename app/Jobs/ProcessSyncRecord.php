<?php

namespace App\Jobs;

use App\Models\SyncRecord;
use App\Services\SyncRecordProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSyncRecord implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $syncRecordId) {}

    public function handle(SyncRecordProcessor $processor): void
    {
        $record = SyncRecord::query()->find($this->syncRecordId);

        if ($record !== null) {
            $processor->process($record);
        }
    }
}
