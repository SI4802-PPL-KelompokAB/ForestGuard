<?php

namespace Database\Seeders;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\User;
use Illuminate\Database\Seeder;

class TestIncidentSeeder extends Seeder
{
    /**
     * Seed test incidents for automated Dusk tests.
     * These incidents have predictable IDs and states for reusable testing.
     */
    public function run(): void
    {
        // Get required reference data
        $statuses = CaseStatus::pluck('id', 'name');
        $citizen = User::where('email', 'citizen1@forestguard.test')->first();
        $incidentType = IncidentType::first();
        $forestArea = ForestArea::first();

        if (! $citizen || ! $incidentType || ! $forestArea) {
            $this->command->warn('Skipping TestIncidentSeeder: required reference data not found');

            return;
        }

        // Test data for PBI-14: Incident Assignment
        // These will be reset after each test run
        $this->createTestIncident(100, $statuses['Verified'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-14 Test: Verified incident for single ranger assignment');
        $this->createTestIncident(101, $statuses['Verified'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-14 Test: Verified incident for multiple ranger assignment');
        $this->createTestIncident(102, $statuses['Verified'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-14 Test: Verified incident for validation testing');
        $this->createTestIncident(103, $statuses['Reported'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-14 Test: Reported incident (no assignment form)');
        $this->createTestIncident(104, $statuses['Assigned'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-14 Test: Assigned incident for task list testing');

        // Test data for PBI-16: Case Resolution
        $this->createTestIncident(110, $statuses['Investigation/Response'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-16 Test: Investigation case for monitoring transition');
        $this->createTestIncident(111, $statuses['Monitoring'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-16 Test: Monitoring case for resolution');
        $this->createTestIncident(112, $statuses['Monitoring'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-16 Test: Monitoring case for validation testing');
        $this->createTestIncident(113, $statuses['Assigned'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-16 Test: Assigned case for investigation transition');

        // Test data for PBI-29: Dashboard (if needed)
        $this->createTestIncident(120, $statuses['Reported'], $citizen->id, $incidentType->id, $forestArea->id, 'PBI-29 Test: Dashboard metrics testing');

        $this->command->info('Created '.Incident::whereBetween('id', [100, 130])->count().' test incidents (ID 100-130)');
    }

    private function createTestIncident(int $id, int $statusId, int $reporterId, int $typeId, int $areaId, string $description): void
    {
        // Skip if already exists (idempotent seeding)
        if (Incident::where('id', $id)->exists()) {
            return;
        }

        Incident::factory()->create([
            'id' => $id,
            'case_status_id' => $statusId,
            'reporter_id' => $reporterId,
            'incident_type_id' => $typeId,
            'forest_area_id' => $areaId,
            'description' => $description,
        ]);
    }
}
