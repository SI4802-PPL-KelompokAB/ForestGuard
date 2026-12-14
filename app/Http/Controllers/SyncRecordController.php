<?php

namespace App\Http\Controllers;

use App\Actions\Evidence\EvidenceUploadData;
use App\Actions\Evidence\StoreEvidence;
use App\Enums\SyncRecordStatus;
use App\Jobs\ProcessSyncRecord;
use App\Models\Incident;
use App\Models\Observation;
use App\Models\SyncRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SyncRecordController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $records = $request->user()->syncRecords()->latest('created_at')->paginate(15);
        $stats = $request->user()->syncRecords()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $records->items(),
                'meta' => [
                    'current_page' => $records->currentPage(),
                    'last_page' => $records->lastPage(),
                ],
                'stats' => $stats,
            ]);
        }

        return view('sync.index', compact('records', 'stats'));
    }

    public function show(Request $request, SyncRecord $syncRecord): View|JsonResponse
    {
        $record = $request->user()->syncRecords()->findOrFail($syncRecord->id);

        if ($request->expectsJson()) {
            return response()->json($record);
        }

        return view('sync.show', compact('record'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'entity_type' => ['required', 'string', 'in:incident,observation,patrol,patrol_start,patrol_finish,patrol_checkpoint,patrol_track,evidence'],
            'payload' => ['required', 'array'],
        ]);

        $existing = SyncRecord::query()->where('client_uuid', $validated['client_uuid'])->first();

        if ($existing !== null) {
            abort_unless($existing->user_id === $request->user()->id, 403);

            return response()->json(['record' => $existing, 'duplicate' => true]);
        }

        $record = $request->user()->syncRecords()->create([
            ...$validated,
            'status' => SyncRecordStatus::Pending,
            'attempts' => 0,
        ]);

        ProcessSyncRecord::dispatch($record->id);

        return response()->json([
            'record' => $record->fresh(),
            'message' => 'Data masuk ke antrean sinkronisasi.',
        ], 202);
    }

    public function uploadEvidence(Request $request, StoreEvidence $storeEvidence): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'parent_type' => ['required', 'string', 'in:incident,observation'],
            'parent_id' => ['required', 'integer'],
            'client_uuid' => ['required', 'uuid'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $parent = match ($validated['parent_type']) {
            'incident' => Incident::query()
                ->whereKey($validated['parent_id'])
                ->where('reporter_id', $request->user()->id)
                ->firstOrFail(),
            'observation' => Observation::query()
                ->whereKey($validated['parent_id'])
                ->whereHas('patrol', fn ($query) => $query->where('ranger_id', $request->user()->id))
                ->firstOrFail(),
        };

        $evidence = $storeEvidence->handle(new EvidenceUploadData([
            'parent' => $parent,
            'file' => $request->file('photo'),
            'uploader' => $request->user(),
            'client_uuid' => $validated['client_uuid'],
            'browser_latitude' => isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            'browser_longitude' => isset($validated['longitude']) ? (float) $validated['longitude'] : null,
        ]));

        return response()->json(['evidence' => $evidence], 201);
    }

    public function process(Request $request): RedirectResponse|JsonResponse
    {
        $records = $request->user()->syncRecords()
            ->whereIn('status', [SyncRecordStatus::Pending->value, SyncRecordStatus::Failed->value])
            ->get();

        foreach ($records as $record) {
            ProcessSyncRecord::dispatch($record->id);
        }

        if ($request->expectsJson()) {
            return response()->json(['queued' => $records->count()]);
        }

        return back()->with('status', $records->count().' data dimasukkan kembali ke antrean.');
    }

    public function retry(Request $request, SyncRecord $syncRecord): RedirectResponse|JsonResponse
    {
        $record = $request->user()->syncRecords()->findOrFail($syncRecord->id);
        abort_unless($record->status === SyncRecordStatus::Failed, 422, 'Hanya data gagal yang dapat di-retry.');

        $record->forceFill([
            'status' => SyncRecordStatus::Pending,
            'error_message' => null,
        ])->save();
        ProcessSyncRecord::dispatch($record->id);

        if ($request->expectsJson()) {
            return response()->json(['record' => $record->fresh()], 202);
        }

        return back()->with('status', 'Retry sinkronisasi dimasukkan ke antrean.');
    }
}
