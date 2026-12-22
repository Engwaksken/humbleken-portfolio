<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\AccountDeletion;
use App\Support\NotificationPreferences;
use App\Support\StaffTwoFactor;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Token authentication for the mobile app. Customers sign in with a password;
 * staff also need a two-factor code, as in the admin panel.
 */
class AuthController extends Controller
{
    public function register(Request $request, CreateNewUser $creator): JsonResponse
    {
        $request->validate(['device_name' => ['required', 'string', 'max:100']]);

        $user = $creator->create($request->only(['name', 'email', 'password', 'password_confirmation']));
        event(new Registered($user));

        return response()->json([
            'token' => $this->issueToken($user, (string) $request->input('device_name')),
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'device_name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $this->userFromCredentials($request);

        // A password-only staff token would bypass the two-factor protection of the admin panel.
        if ($user->isStaff()) {
            $methods = $this->twoFactorMethods($user);

            if (blank($request->input('code'))) {
                return response()->json(['two_factor' => ['methods' => $methods]]);
            }

            StaffTwoFactor::verify($user, (string) $request->input('code'));
        }

        return response()->json([
            'token' => $this->issueToken($user, (string) $request->input('device_name')),
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Email a sign-in code to a staff member who has email codes turned on.
     */
    public function emailTwoFactorCode(Request $request): JsonResponse
    {
        $user = $this->userFromCredentials($request);

        if (! $user->isStaff() || ! in_array('email', $this->twoFactorMethods($user), true)) {
            throw ValidationException::withMessages(['code' => 'Codes by email are not turned on for this account.']);
        }

        if (! StaffTwoFactor::sendEmailCode($user)) {
            throw ValidationException::withMessages(['code' => 'Too many codes requested. Use the last one sent, or try again in 10 minutes.']);
        }

        return response()->json(['message' => 'A sign-in code has been sent to your email address.'], 202);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        // The same reply whether or not the address has an account, so accounts cannot be discovered.
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => 'If an account exists for that email address, a password reset link has been sent.'], 202);
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Permanently delete the signed-in customer's account and linked data.
     */
    public function deleteAccount(Request $request): Response
    {
        $request->validate(['password' => ['required', 'string']]);

        $user = $request->user();

        abort_if($user->isStaff(), 403, 'Staff accounts can only be removed in the admin panel.');

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
        }

        AccountDeletion::delete($user);

        return response()->noContent();
    }

    /**
     * Update the user's email and phone notification choices. Only the events and
     * channels sent are changed, and only those that apply to the user's role.
     */
    public function updateNotificationPreferences(Request $request): UserResource
    {
        $request->validate([
            'notification_preferences' => ['required', 'array'],
            'notification_preferences.*' => ['array'],
            'notification_preferences.*.*' => ['boolean'],
        ]);

        $user = $request->user();
        $sent = collect($request->input('notification_preferences'))
            ->only(array_keys(NotificationPreferences::appEvents($user)))
            ->map(fn (array $channels): array => collect($channels)
                ->only(array_keys(NotificationPreferences::APP_CHANNELS))
                ->map(fn (mixed $value): bool => (bool) $value)
                ->all())
            ->all();

        $user->notification_preferences = array_replace_recursive($user->notification_preferences ?? [], $sent);
        $user->save();

        return new UserResource($user);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'A new verification link has been sent to your email address.'], 202);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * @throws ValidationException
     */
    private function userFromCredentials(Request $request): User
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $user;
    }

    /**
     * @return non-empty-list<string>
     *
     * @throws ValidationException
     */
    private function twoFactorMethods(User $user): array
    {
        return StaffTwoFactor::methods($user) ?: throw ValidationException::withMessages([
            'email' => 'Sign in to the admin panel on the website first and set up two-factor authentication. You can then use this app.',
        ]);
    }

    private function issueToken(User $user, string $deviceName): string
    {
        $minutes = $user->isStaff() ? config('sanctum.staff_expiration') : config('sanctum.expiration');

        return $user->createToken(
            $deviceName,
            [$user->isStaff() ? 'staff' : 'customer'],
            $minutes ? now()->addMinutes((int) $minutes) : null,
        )->plainTextToken;
    }
}
