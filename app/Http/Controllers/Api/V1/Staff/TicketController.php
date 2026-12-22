<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffTicketResource;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Every customer's tickets, including internal notes.
 */
class TicketController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(TicketStatus::class)]]);

        return StaffTicketResource::collection(
            SupportTicket::query()
                ->with('user')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->latest('last_activity_at')->latest('id')
                ->paginate(20)
                ->withQueryString()
        );
    }

    public function show(SupportTicket $ticket): StaffTicketResource
    {
        return new StaffTicketResource($ticket->load(['user', 'replies.user']));
    }

    public function update(Request $request, SupportTicket $ticket): StaffTicketResource
    {
        $data = $request->validate(['status' => ['required', Rule::enum(TicketStatus::class)]]);

        $ticket->status = $data['status'];
        $ticket->save();

        return $this->show($ticket);
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        $ticket->replyAsStaff($request->user(), $data['body'], internal: (bool) ($data['is_internal'] ?? false));

        return $this->show($ticket->fresh())->response()->setStatusCode(201);
    }
}
