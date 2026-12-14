<?php

namespace App\Http\Controllers\Ranger;

use App\Actions\Sync\SyncRecordService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SyncController extends Controller
{
    public function store(Request $request, SyncRecordService $syncService): JsonResponse
    {
        $rawPayload = $request->input('payload', []);
        if (is_string($rawPayload)) {
            $decoded = json_decode($rawPayload, true);
            if (! is_array($decoded)) {
                return response()->json([
                    'status' => 'failed',
                    'client_uuid' => (string) $request->input('client_uuid', ''),
                    'entity_type' => (string) $request->input('entity_type', ''),
                    'message' => 'Format JSON payload tidak valid.',
                    'retryable' => false,
                ], 422)->header('Cache-Control', 'no-store, private');
            }
            $rawPayload = $decoded;
        }

        $validator = Validator::make([
            'entity_type' => $request->input('entity_type'),
            'client_uuid' => $request->input('client_uuid'),
            'payload' => $rawPayload,
        ], [
            'entity_type' => ['required', 'string', 'max:64'],
            'client_uuid' => ['required', 'uuid'],
            'payload' => ['required', 'array'],
        ], [
            'entity_type.required' => 'Tipe entitas wajib disertakan.',
            'client_uuid.required' => 'Client UUID wajib disertakan.',
            'client_uuid.uuid' => 'Format Client UUID tidak valid.',
            'payload.required' => 'Payload data wajib disertakan.',
            'payload.array' => 'Payload data harus berupa objek JSON.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'failed',
                'client_uuid' => (string) $request->input('client_uuid', ''),
                'entity_type' => (string) $request->input('entity_type', ''),
                'message' => $validator->errors()->first(),
                'retryable' => false,
                'meta' => ['errors' => $validator->errors()->toArray()],
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $validated = $validator->validated();
        $photo = $request->file('photo') ?? $request->file('evidence') ?? $request->file('file');

        $result = $syncService->sync(
            $request->user(),
            $validated['entity_type'],
            $validated['client_uuid'],
            $validated['payload'],
            $photo,
        );

        return response()
            ->json($result->toArray($validated['client_uuid'], $validated['entity_type']), $result->httpStatus)
            ->header('Cache-Control', 'no-store, private');
    }
}
