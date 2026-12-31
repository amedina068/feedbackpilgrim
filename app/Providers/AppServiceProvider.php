<?php

namespace App\Providers;

use App\Contracts\Entitlements;
use App\Models\User;
use App\Support\DashboardBanners;
use App\Support\DashboardNavigation;
use App\Support\KnownDevice;
use App\Support\UnlimitedEntitlements;
use Aws\SesV2\SesV2Client;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerExtensionPoints();

        $this->app->bind(SesV2Client::class, function (): SesV2Client {
            $config = config('services.ses');

            return new SesV2Client(array_filter([
                'version' => 'latest',
                'region' => $config['region'],
                'http' => ['connect_timeout' => 5, 'timeout' => 15],
                'credentials' => $config['key'] && $config['secret']
                    ? ['key' => $config['key'], 'secret' => $config['secret']]
                    : null,
            ]));
        });
    }

    /**
     * Bind the extension points that a hosted edition or a plugin can use.
     *
     * Laravel registers the providers of discovered packages before this
     * provider. The "If" methods keep a binding that a package made first.
     * A provider that registers later replaces these bindings.
     */
    private function registerExtensionPoints(): void
    {
        $this->app->singletonIf(Entitlements::class, UnlimitedEntitlements::class);
        $this->app->singletonIf(DashboardNavigation::class);
        $this->app->singletonIf(DashboardBanners::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Mail templates print post titles, comments and contact names that
        // contacts of the public site write. Secured encoding escapes the
        // Markdown link and HTML characters in each {{ }} value, so that this
        // text cannot add a link to an email.
        Markdown::withSecuredEncoding();

        // A reset recovers a stolen account, and the thief can hold an API
        // token. The reset form and fp:user:password send this event.
        Event::listen(fn (PasswordReset $event) => $event->user instanceof User ? $event->user->tokens()->delete() : null);

        // The limit of the login by account does not apply to these devices.
        Event::listen(function (Login|PasswordReset $event): void {
            if ($event->user instanceof User) {
                KnownDevice::remember($event->user);
            }
        });

        // The email of the framework, plus one line about the API tokens.
        ResetPassword::toMailUsing(fn (object $notifiable, #[\SensitiveParameter] string $token): MailMessage => (new MailMessage)
            ->subject('Reset Password Notification')
            ->line('You are receiving this email because we received a password reset request for your account.')
            ->action('Reset Password', route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]))
            ->line('This password reset link will expire in '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes.')
            ->line('The new password ends your other sessions and revokes all your API tokens. After the reset, create a new token for each integration that uses one.')
            ->line('If you did not request a password reset, no further action is required.'));

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('public-content', function (Request $request) {
            return [
                Limit::perMinute(10)->by('contact:'.Auth::guard('contact')->id()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('public-votes', function (Request $request) {
            return [
                Limit::perMinute(30)->by('contact:'.Auth::guard('contact')->id()),
                Limit::perMinute(60)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-forms', function (Request $request) {
            return Limit::perMinute(10)->by('auth-forms:'.$request->ip());
        });

        // The profile form checks the password only for a new email. A stolen
        // session must not guess the password there.
        RateLimiter::for('email-change', fn (Request $request) => $request->user()->isNewEmail($request->input('email'))
            ? Limit::perMinute(6)->by('email-change:'.$request->user()->id)
            : Limit::none());

        RateLimiter::for('mcp', function (Request $request) {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(60)->by($token?->id ? 'token:'.$token->id : $request->ip());
        });

        RateLimiter::for('sending-domains', function (Request $request) {
            return Limit::perMinute(5)
                ->by('sending-domains:'.$request->user()->id)
                ->response(fn () => back()->withErrors(['domain' => 'Too many attempts. Wait a minute and try again.']));
        });
    }
}
