<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\KnownDevice;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const ACCOUNT_TRIES_PER_HOUR = 20;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // The callback runs only after the password matches. A wrong password
        // gets the usual message, so the form does not tell a stranger which
        // accounts are deactivated.
        $deactivated = false;

        $attempted = Auth::attemptWhen(
            $this->only('email', 'password'),
            function ($user) use (&$deactivated): bool {
                // MySQL ignores some characters when it compares an email, and the
                // login limit does not. So another spelling of the email could
                // give a stranger more tries.
                if (! $user instanceof User || Str::lower((string) $this->input('email')) !== Str::lower($user->email)) {
                    return false;
                }

                $deactivated = $user->isDeactivated();

                return ! $deactivated;
            },
            $this->boolean('remember'),
        );

        if (! $attempted) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->accountKey(), 3600);

            throw ValidationException::withMessages([
                'email' => $deactivated ? User::DEACTIVATED_MESSAGE : trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        // Many addresses cannot try passwords for one account.
        if (RateLimiter::tooManyAttempts($this->accountKey(), self::ACCOUNT_TRIES_PER_HOUR)) {
            event(new Lockout($this));

            throw ValidationException::withMessages(['email' => 'Too many login attempts for this account. Try again later, use a device where you logged in before, or reset your password.']);
        }

        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')).'|'.$this->ip());
    }

    /**
     * The key for the wrong passwords from all addresses. A known device has
     * its own key, so a stranger cannot lock the owner out.
     */
    private function accountKey(): string
    {
        $email = (string) $this->input('email');
        $device = KnownDevice::idFor($this, $email);

        return $device === null
            ? 'login-account:'.Str::transliterate(Str::lower($email))
            : 'login-device:'.$device;
    }
}
