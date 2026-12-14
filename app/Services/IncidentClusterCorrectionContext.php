<?php

namespace App\Services;

use App\Models\IncidentCluster;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class IncidentClusterCorrectionContext
{
    /**
     * @param  array{actor: User, revision: int, operation: string, source: IncidentCluster, target: IncidentCluster|null, selected: list<int>, affected: list<int>, snapshot: array<string, mixed>, assignments: Collection<int, mixed>, leadCluster: IncidentCluster|null, data: array<string, mixed>}  $attributes
     */
    public function __construct(array $attributes)
    {
        $this->actor = $attributes['actor'];
        $this->revision = $attributes['revision'];
        $this->operation = $attributes['operation'];
        $this->source = $attributes['source'];
        $this->target = $attributes['target'];
        $this->selected = $attributes['selected'];
        $this->affected = $attributes['affected'];
        $this->snapshot = $attributes['snapshot'];
        $this->assignments = $attributes['assignments'];
        $this->leadCluster = $attributes['leadCluster'];
        $this->data = $attributes['data'];
    }

    public User $actor;

    public int $revision;

    public string $operation;

    public IncidentCluster $source;

    public ?IncidentCluster $target;

    /** @var list<int> */
    public array $selected;

    /** @var list<int> */
    public array $affected;

    /** @var array<string, mixed> */
    public array $snapshot;

    /** @var Collection<int, mixed> */
    public Collection $assignments;

    public ?IncidentCluster $leadCluster;

    /** @var array<string, mixed> */
    public array $data;
}
