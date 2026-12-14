<?php

namespace App\Actions\Evidence;

use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\Observation;
use App\Models\User;
use Illuminate\Http\UploadedFile;

final readonly class EvidenceUploadData
{
    /**
     * @param  array{parent: Incident|Observation|InvestigationUpdate, file: UploadedFile, uploader: User, client_uuid?: string|null, browser_latitude?: float|null, browser_longitude?: float|null, file_field?: string}  $attributes
     */
    public function __construct(array $attributes)
    {
        $this->parent = $attributes['parent'];
        $this->file = $attributes['file'];
        $this->uploader = $attributes['uploader'];
        $this->clientUuid = $attributes['client_uuid'] ?? null;
        $this->browserLatitude = $attributes['browser_latitude'] ?? null;
        $this->browserLongitude = $attributes['browser_longitude'] ?? null;
        $this->fileField = $attributes['file_field'] ?? 'photo';
    }

    public Incident|Observation|InvestigationUpdate $parent;

    public UploadedFile $file;

    public User $uploader;

    public ?string $clientUuid;

    public ?float $browserLatitude;

    public ?float $browserLongitude;

    public string $fileField;
}
