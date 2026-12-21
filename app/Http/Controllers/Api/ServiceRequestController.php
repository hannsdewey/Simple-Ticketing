<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiceRequestController extends Controller
{
    public function index(): JsonResponse
    {
        $requests = ServiceRequest::query()
            ->latest()
            ->get();

        return response()->json($requests);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'branch' => ['required', 'string', 'max:120'],
            'priority' => ['required', 'in:low,medium,high'],
            'notes' => ['nullable', 'string'],
        ]);

        $created = DB::transaction(function () use ($validated) {
            $nextNumber = (ServiceRequest::max('id') ?? 0) + 1;

            return ServiceRequest::create([
                'ticket_code' => sprintf('REQ-%04d', $nextNumber),
                'title' => $validated['title'],
                'branch' => $validated['branch'],
                'priority' => $validated['priority'],
                'status' => 'open',
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        return response()->json($created, 201);
    }

    public function update(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
        ]);

        $serviceRequest->update([
            'status' => $validated['status'],
        ]);

        return response()->json($serviceRequest);
    }

     public function destroy(ServiceRequest $serviceRequest): JsonResponse
    {
        $serviceRequest->delete();

        return response()->json([
            'deleted' => true,
            'id' => $serviceRequest->id,
        ]);
    }
}
   