<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\EnquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffEnquiryResource;
use App\Models\Enquiry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(EnquiryStatus::class)]]);

        return StaffEnquiryResource::collection(
            Enquiry::query()
                ->with('service')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->latest()->latest('id')
                ->paginate(20)
                ->withQueryString()
        );
    }

    public function show(Enquiry $enquiry): StaffEnquiryResource
    {
        return new StaffEnquiryResource($enquiry->load('service'));
    }

    public function update(Request $request, Enquiry $enquiry): StaffEnquiryResource
    {
        $data = $request->validate(['status' => ['required', Rule::enum(EnquiryStatus::class)]]);

        $enquiry->status = $data['status'];
        $enquiry->save();

        return $this->show($enquiry);
    }
}
