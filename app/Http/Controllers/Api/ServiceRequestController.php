<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ServiceRequest::query()
            ->with(['logs', 'comments'])
            ->latest('id');

        if ($request->filled('q')) {$q = trim((string) $request->input('q'));$query->where(function ($builder) use ($q) {
                $builder->where('ticket_code', 'like', "\%{$q}%")
                    ->orWhere('title', 'like', "%{$q}%")
                    ->orWhere('notes', 'like', "%{$q}%")
                    ->orWhere('assigned_to', 'like', "%{$q}%");
            });
        }

        if ($request->filled('branch')) {
            $branch = trim((string)$request->input('branch'));
            $query->where('branch', 'like', "\%{$branch}%");
        }

        if ($request->filled('assigned_to')) {
            $assignee = trim((string)$request->input('assigned_to'));
            if ($assignee === '__unassigned__') {$query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', 'like', "\%{$assignee}%");
            }
        }

        $statsQuery = clone$query;
        $statusCounts =$statsQuery
            ->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = [
            'total'       => (int) $statusCounts->sum(),
            'open'        => (int) ($statusCounts['open'] ?? 0), 'in_progress' => (int) ($statusCounts['in_progress'] ?? 0),
            'resolved'    => (int) ($statusCounts['resolved'] ?? 0), 'closed'      => (int) ($statusCounts['closed'] ?? 0),
        ];

        if ($request->filled('status')) {
            $query->where('status', (string)$request->input('status'));
        }

        $perPage = (int)$request->integer('per_page', 10);
        $perPage = max(1, min(50,$perPage));

        $paginator = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'from'         => $paginator->firstItem(),
                'to'           => $paginator->lastItem(),
            ],
            'counts' => $counts,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated =$request->validate([
            'title'       => ['required', 'string', 'max:255'],
            'branch'      => ['required', 'string', 'max:255'],
            'priority'    => ['required', 'in:low,medium,high'],
            'assigned_to' => ['nullable', 'string', 'max:120'],
            'notes'       => ['nullable', 'string'],
        ]);

        $assignee = isset($validated['assigned_to']) && trim($validated['assigned_to']) !== ''
            ? trim($validated['assigned_to'])
            : null;

        $serviceRequest = ServiceRequest::create([
            'ticket_code' => $this->nextTicketCode(),
            'title'       => trim($validated['title']),
            'branch'      => trim($validated['branch']),
            'priority'    => $validated['priority'],
            'assigned_to' => $assignee,
            'notes'       => $validated['notes'] ?? null,
            'status'      => 'open',
        ]);

        $serviceRequest->logs()->create([
            'action'  => 'created',
            'message' => 'Ticket created with status open.',
        ]);

        if ($assignee !== null) {$serviceRequest->logs()->create([
                'action'  => 'assigned',
                'message' => "Assigned to {$assignee}.",
            ]);
        }

        return response()->json($serviceRequest->load(['logs', 'comments']), 201);
    }

    public function update(Request $request, ServiceRequest$serviceRequest): JsonResponse
    {
        $validated =$request->validate([
            'title'       => ['sometimes', 'required', 'string', 'max:255'],
            'branch'      => ['sometimes', 'required', 'string', 'max:255'],
            'priority'    => ['sometimes', 'required', 'in:low,medium,high'],
            'assigned_to' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes'       => ['sometimes', 'nullable', 'string'],
            'status'      => ['sometimes', 'required', 'in:open,in_progress,resolved,closed'],
        ]);

        $oldStatus =$serviceRequest->status;
        $oldAssignee =$serviceRequest->assigned_to;
        $trackedFields = ['title', 'branch', 'priority', 'notes'];$before = $serviceRequest->only($trackedFields);

        if (array_key_exists('assigned_to', $validated)) {$validated['assigned_to'] = is_string($validated['assigned_to']) && trim($validated['assigned_to']) !== ''
                ? trim($validated['assigned_to'])
                : null;
        }

        $serviceRequest->update($validated);

        if (array_key_exists('status', $validated) &&$oldStatus !== $validated['status']) {$serviceRequest->logs()->create([
                'action'      => 'status_changed',
                'from_status' => $oldStatus,
                'to_status'   => $validated['status'],
                'message'     => "Status changed from {$oldStatus} to {$validated['status']}.",
            ]);
        }

        if (array_key_exists('assigned_to', $validated) && $oldAssignee !==$serviceRequest->assigned_to) {
            if ($oldAssignee === null &&$serviceRequest->assigned_to !== null) {
                $action = 'assigned';$message = "Assigned to {$serviceRequest->assigned_to}.";
            } elseif ($oldAssignee !== null &&$serviceRequest->assigned_to === null) {
                $action = 'unassigned';$message = "Unassigned from {$oldAssignee}.";
            } else {
                $action = 'reassigned';$message = "Reassigned from {$oldAssignee} to {$serviceRequest->assigned_to}.";
            }

            $serviceRequest->logs()->create([
                'action'  => $action,
                'message' => $message,
            ]);
        }

        $changedFields = [];
        foreach ($trackedFields as$field) {
            if (array_key_exists($field,$validated) && $before[$field] !== $serviceRequest->{$field}) {
                $changedFields[] =$field;
            }
        }

        if (!empty($changedFields)) {$serviceRequest->logs()->create([
                'action'  => 'updated',
                'message' => 'Updated fields: ' . implode(', ', $changedFields) . '.',
            ]);
        }

        return response()->json($serviceRequest->load(['logs', 'comments']));
    }

    public function storeComment(Request $request, ServiceRequest$serviceRequest): JsonResponse
    {
        $validated =$request->validate([
            'author' => ['nullable', 'string', 'max:120'],
            'body'   => ['required', 'string', 'max:2000'],
        ]);

        $author = isset($validated['author']) && trim($validated['author']) !== ''
            ? trim($validated['author'])
            : ($serviceRequest->assigned_to ?? 'IT Support');

        $serviceRequest->comments()->create([
            'author' => $author,
            'body'   => trim($validated['body']),
        ]);

        $serviceRequest->logs()->create([
            'action'  => 'commented',
            'message' => "Comment added by {$author}.",
        ]);

        return response()->json($serviceRequest->load(['logs', 'comments']), 201);
    }

    public function destroy(ServiceRequest $serviceRequest): JsonResponse
    {
        $serviceRequest->delete();
        return response()->json(['deleted' => true]);
    }

    private function nextTicketCode(): string
    {
        $latestId = (int) (ServiceRequest::max('id') ?? 0);
        return 'REQ-' . str_pad((string) ($latestId + 1), 4, '0', STR_PAD_LEFT);
    }
}