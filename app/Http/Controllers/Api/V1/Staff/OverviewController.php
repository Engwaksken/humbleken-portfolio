<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\PublicationStatus;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffBookingResource;
use App\Models\Article;
use App\Models\BookingRequest;
use App\Models\Enquiry;
use App\Models\Project;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Figures for the app's staff dashboard. Areas the role cannot use are null.
 */
class OverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'requests' => $user->canManageRequests() ? $this->requests($request) : null,
            'content' => $user->canManageContent() ? [
                'draft_articles' => Article::query()->where('status', PublicationStatus::Draft)->count(),
                'published_articles' => Article::query()->published()->count(),
                'draft_projects' => Project::query()->where('status', PublicationStatus::Draft)->count(),
                'published_projects' => Project::query()->published()->count(),
            ] : null,
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requests(Request $request): array
    {
        $upcoming = BookingRequest::query()
            ->with('service')
            ->where('status', BookingStatus::Confirmed)
            ->where('preferred_at', '>=', now())
            ->orderBy('preferred_at')
            ->limit(5)
            ->get();

        return [
            'new_enquiries' => Enquiry::query()->where('status', EnquiryStatus::New)->count(),
            'new_bookings' => BookingRequest::query()->where('status', BookingStatus::New)->count(),
            'open_tickets' => SupportTicket::query()->where('status', TicketStatus::Open)->count(),
            'upcoming_bookings' => StaffBookingResource::collection($upcoming)->resolve($request),
        ];
    }
}
