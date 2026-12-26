<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RequestLog;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ServiceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:open,in_progress,resolved,closed'],
            'q'      => ['nullable', 'string', 'max:150'],
        ]);

        $query = ServiceRequest::query()
            ->with('logs')
            ->when($validated['branch'] ?? null, function ($q, $branch) {
                $q->where('branch', 'like', '%' . trim($branch) . '%');
            })
            ->when($validated['status'] ?? null, function ($q, $status) {
                $q->where('status', $status);
            })
            ->when($validated['q'] ?? null, function ($q, $search) {
                $term = '%' . trim($search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('ticket_code', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhere('notes', 'like', $term);
                });
            })
            ->latest();

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'    => ['required', 'string', 'max:150'],
            'branch'   => ['required', 'string', 'max:100'],
            'priority' => ['required', 'in:low,medium,high'],
            'notes'    => ['nullable', 'string', 'max:1000'],
        ]);

        $nextNumber = (ServiceRequest::max('id') ?? 0) + 1;
        $ticketCode = 'REQ-' . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT) . '-' . Str::upper(Str::random(2));

        $serviceRequest = ServiceRequest::create([
            'ticket_code' => $ticketCode,
            'title'       => trim($validated['title']),
            'branch'      => trim($validated['branch']),
            'priority'    => $validated['priority'],
            'status'      => 'open',
            'notes'       => isset($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        $serviceRequest->logs()->create([
            'action'    => 'created',
            'to_status' => $serviceRequest->status,
            'message'   => "Ticket {$serviceRequest->ticket_code} created for {$serviceRequest->branch}.",
        ]);

        return response()->json($serviceRequest->load('logs'), 201);
    }

    public function update(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
        ]);

        $oldStatus = $serviceRequest->status;
        $newStatus = $validated['status'];

        $serviceRequest->update(['status' => $newStatus]);

        if ($oldStatus !== $newStatus) {
            $serviceRequest->logs()->create([
                'action'      => 'status_changed',
                'from_status' => $oldStatus,
                'to_status'   => $newStatus,
                'message'     => "Status changed from {$oldStatus} to {$newStatus}.",
            ]);
        }

        return response()->json($serviceRequest->load('logs'));
    }

    public function destroy(ServiceRequest $serviceRequest): JsonResponse
    {
        $serviceRequest->delete();

        return response()->json(['deleted' => true]);
    }
}
