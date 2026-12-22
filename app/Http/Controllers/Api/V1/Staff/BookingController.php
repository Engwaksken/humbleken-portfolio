<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffBookingResource;
use App\Models\BookingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(BookingStatus::class)]]);

        return StaffBookingResource::collection(
            BookingRequest::query()
                ->with('service')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->latest()->latest('id')
                ->paginate(20)
                ->withQueryString()
        );
    }

    public function show(BookingRequest $booking): StaffBookingResource
    {
        return new StaffBookingResource($booking->load('service'));
    }

    /**
     * A changed status notifies the customer (see BookingRequest::booted()).
     */
    public function update(Request $request, BookingRequest $booking): StaffBookingResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(BookingStatus::class)],
            'customer_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $booking->status = $data['status'];
        if (array_key_exists('customer_note', $data)) {
            $booking->customer_note = $data['customer_note'];
        }
        $booking->save();

        return $this->show($booking);
    }
}
