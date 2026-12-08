<?php

namespace App\Http\Controllers;

use App\Enums\SyncRecordStatus;
use App\Jobs\ProcessSyncRecord;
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
            'entity_type' => ['required', 'string', 'in:incident,observation,patrol,patrol_checkpoint,evidence'],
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
