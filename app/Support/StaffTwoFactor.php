<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\TwoFactorEmailCode;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * The second sign-in step for staff using the mobile app. It accepts the same
 * authenticator app and recovery codes as the admin panel, plus a code by email.
 *
 * Emailed codes are kept here rather than by Filament, which ties its codes to a
 * browser session that API requests do not have.
 */
class StaffTwoFactor
{
    private const CODE_MINUTES = 10;

    private const MAX_WRONG_CODES = 5;

    private const LOCKOUT_SECONDS = 15 * 60;

    /**
     * What this user has set up: "app", "email", both or neither.
     *
     * @return list<string>
     */
    public static function methods(User $user): array
    {
        return array_values(array_filter([
            filled($user->getAppAuthenticationSecret()) ? 'app' : null,
            $user->hasEmailAuthentication() ? 'email' : null,
        ]));
    }

    /**
     * Email a new code, replacing any earlier one. False when too many were requested.
     */
    public static function sendEmailCode(User $user): bool
    {
        $limiter = "staff-api-code-emails:{$user->getKey()}";
        if (RateLimiter::tooManyAttempts($limiter, 3)) {
            return false;
        }
        RateLimiter::hit($limiter, self::CODE_MINUTES * 60);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::cacheKey($user), Hash::make($code), now()->addMinutes(self::CODE_MINUTES));
        $user->notify(new TwoFactorEmailCode($code, self::CODE_MINUTES));

        return true;
    }

    /**
     * Check a code of any kind. Wrong codes are counted per account, so the limit
     * holds however many addresses the attempts come from.
     *
     * @throws ValidationException
     */
    public static function verify(User $user, #[SensitiveParameter] string $code): void
    {
        $limiter = "staff-api-code-attempts:{$user->getKey()}";
        if (RateLimiter::tooManyAttempts($limiter, self::MAX_WRONG_CODES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiter) / 60);

            throw ValidationException::withMessages([
                'code' => "Too many incorrect codes. Try again in {$minutes} ".($minutes === 1 ? 'minute.' : 'minutes.'),
            ]);
        }
        // Counted before checking, so parallel requests cannot get extra guesses.
        RateLimiter::hit($limiter, self::LOCKOUT_SECONDS);

        if (! self::matches($user, trim($code))) {
            throw ValidationException::withMessages(['code' => 'That code is incorrect or has expired.']);
        }

        RateLimiter::clear($limiter);
    }

    private static function matches(User $user, #[SensitiveParameter] string $code): bool
    {
        $methods = self::methods($user);
        $digits = str_replace(' ', '', $code);

        if (preg_match('/^\d{6}$/', $digits) === 1) {
            return (in_array('app', $methods, true) && self::authenticator()->verifyCode($digits, $user->getAppAuthenticationSecret(), shouldPreventCodeReuse: true))
                || (in_array('email', $methods, true) && self::matchesEmailCode($user, $digits));
        }

        return in_array('app', $methods, true) && self::authenticator()->verifyRecoveryCode($code, $user);
    }

    private static function matchesEmailCode(User $user, #[SensitiveParameter] string $code): bool
    {
        $hash = Cache::get(self::cacheKey($user));
        if (! is_string($hash) || ! Hash::check($code, $hash)) {
            return false;
        }

        // Each code works once.
        Cache::forget(self::cacheKey($user));

        return true;
    }

    private static function authenticator(): AppAuthentication
    {
        /** @var AppAuthentication */
        return Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'];
    }

    private static function cacheKey(User $user): string
    {
        return "staff-api-code:{$user->getKey()}";
    }
}
