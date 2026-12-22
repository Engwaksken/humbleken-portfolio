<?php

namespace App\Http\Resources;

use App\Models\SupportTicket;
use App\Models\TicketReply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ticket as staff see it: with the customer, real author names and internal notes.
 *
 * @mixin SupportTicket
 */
class StaffTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'customer' => ['name' => $this->user?->name, 'email' => $this->user?->email],
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'is_closed' => $this->isClosed(),
            'created_at' => $this->created_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'replies' => $this->whenLoaded('replies', fn () => $this->replies->map(fn (TicketReply $reply): array => [
                'id' => $reply->id,
                'body' => $reply->body,
                // Anyone but the customer who owns the ticket, whatever their role is now.
                'from_staff' => $reply->user_id !== $this->user_id,
                'is_internal' => $reply->is_internal,
                'author_name' => $reply->user?->name ?? 'Deleted user',
                'created_at' => $reply->created_at?->toIso8601String(),
                // Names only: files are opened in the admin panel.
                'attachments' => collect($reply->attachments ?? [])->map(fn (array $file, int $index): array => [
                    'index' => $index,
                    'name' => $file['name'] ?? basename($file['path'] ?? 'attachment'),
                ])->values(),
            ])->values()),
        ];
    }
}
