<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff API: needs a token issued after two-factor sign-in, and a role that
 * currently allows the area ("requests" or "content"; none means any staff).
 */
class EnsureStaffToken
{
    public function handle(Request $request, Closure $next, ?string $area = null): Response
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        $allowed = $token instanceof PersonalAccessToken
            && in_array('staff', $token->abilities ?? [], true)
            && match ($area) {
                'requests' => $user->canManageRequests(),
                'content' => $user->canManageContent(),
                default => $user->isStaff(),
            };

        abort_unless($allowed, 403, 'You do not have permission to do that.');

        return $next($request);
    }
}
