<?php

namespace App\Providers;

use App\Support\MailText;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Custom-CSS pagination links instead of the Tailwind default.
        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // Password policy for registration, reset and profile updates.
        // (No uncompromised() check: it needs an internet connection,
        // which would break registration during offline demos.)
        Password::defaults(function () {
            return Password::min(8)
                ->letters()
                ->numbers();
        });

        // The two account emails greet people by name. The verify email is also sent
        // after someone changes their email address, so it doesn't say "create an account".
        VerifyEmail::toMailUsing(fn (object $user, string $url) => (new MailMessage)
            ->subject('Verify your email address')
            ->greeting(MailText::line('Dear :name,', ['name' => $user->name]))
            ->line('Please confirm that this is your email address for '.config('app.name').'.')
            ->action('Verify email address', $url)
            ->line('The link works for '.config('auth.verification.expire', 60).' minutes. If you did not request this, no further action is required.'));

        ResetPassword::toMailUsing(fn (object $user, string $token) => (new MailMessage)
            ->subject('Reset your password')
            ->greeting(MailText::line('Dear :name,', ['name' => $user->name]))
            ->line('We received a request to reset the password of your '.config('app.name').' account.')
            ->action('Reset password', url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)))
            ->line('The link works for '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes. If you did not request this, no further action is required and your password will remain unchanged.'));
    }
}
