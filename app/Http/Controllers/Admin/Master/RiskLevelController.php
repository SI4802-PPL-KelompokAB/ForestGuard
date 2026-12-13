<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Controllers\Admin\Master;

use App\Actions\Admin\Master\CreateRiskLevel;
use App\Actions\Admin\Master\ToggleRiskLevel;
use App\Actions\Admin\Master\UpdateRiskLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Master\StoreRiskLevelRequest;
use App\Http\Requests\Admin\Master\UpdateRiskLevelRequest;
use App\Models\RiskLevel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RiskLevelController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $q = $request->string('q')->trim()->toString();

        $riskLevels = $this->buildRiskLevelQuery($status, $q)
            ->withCount('incidents')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.master.risk-levels.index', [
            'riskLevels' => $riskLevels,
            'status' => $status,
            'q' => $q,
        ]);
    }

    private function buildRiskLevelQuery(string $status, string $q): \Illuminate\Database\Eloquent\Builder
    {
        $query = RiskLevel::query();

        $this->applyStatusFilter($query, $status);
        $this->applySearchFilter($query, $q);

        return $query;
    }

    private function applyStatusFilter(\Illuminate\Database\Eloquent\Builder $query, string $status): void
    {
        match ($status) {
            'aktif' => $query->where('is_active', true),
            'nonaktif' => $query->where('is_active', false),
            default => null,
        };
    }

    private function applySearchFilter(\Illuminate\Database\Eloquent\Builder $query, string $q): void
    {
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where('name', 'like', $like);
        }
    }

    public function create(): View
    {
        return view('admin.master.risk-levels.create');
    }

    public function store(StoreRiskLevelRequest $request, CreateRiskLevel $createRiskLevel): RedirectResponse
    {
        $createRiskLevel->handle($request);

        return redirect()
            ->route('admin.master.risk-levels.index')
            ->with('status', 'Tingkat risiko berhasil ditambahkan.');
    }

    public function edit(RiskLevel $riskLevel): View
    {
        return view('admin.master.risk-levels.edit', [
            'riskLevel' => $riskLevel,
        ]);
    }

    public function update(UpdateRiskLevelRequest $request, RiskLevel $riskLevel, UpdateRiskLevel $updateRiskLevel): RedirectResponse
    {
        $updateRiskLevel->handle($request, $riskLevel);

        return redirect()
            ->route('admin.master.risk-levels.index')
            ->with('status', 'Tingkat risiko berhasil diperbarui.');
    }

    public function toggle(RiskLevel $riskLevel, ToggleRiskLevel $toggleRiskLevel): RedirectResponse
    {
        $toggleRiskLevel->handle($riskLevel);

        $statusLabel = $riskLevel->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.risk-levels.index')
            ->with('status', "Tingkat risiko berhasil {$statusLabel}.");
    }
}
