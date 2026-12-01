<?php

namespace Database\Factories;

use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InvestigationUpdate>
 */
class InvestigationUpdateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'incident_id' => Incident::factory(),
            'ranger_id' => User::factory()->ranger(),
            'note' => fake()->paragraph(),
            'handling_status_id' => CaseStatus::query()->where('name', 'Investigation/Response')->value('id') ?? 5,
        ];
    }
}
