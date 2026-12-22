<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\NotificationPreferences;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'role' => $this->role->value,
            'role_label' => $this->role->getLabel(),
            'can_manage_requests' => $this->canManageRequests(),
            'can_manage_content' => $this->canManageContent(),
            // Cast so that editors, who have no alerts, get {} rather than [].
            'notification_preferences' => (object) NotificationPreferences::state(
                $this->resource,
                NotificationPreferences::appEvents($this->resource),
                NotificationPreferences::APP_CHANNELS,
            ),
        ];
    }
}
