<?php

namespace App\Providers;

use App\Notifications\NoteSharedNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole() && PHP_OS_FAMILY === 'Windows') {
            foreach (['SystemRoot', 'Path', 'TEMP', 'TMP', 'Temp', 'Tmp'] as $envKey) {
                if (! in_array($envKey, ServeCommand::$passthroughVariables, true)) {
                    ServeCommand::$passthroughVariables[] = $envKey;
                }
            }
        }

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();

        Password::defaults(fn () => Password::min(4)
            ->mixedCase()
            ->numbers()
            ->symbols());

        View::composer(['layouts.notes', 'home'], function ($view): void {
            $user = Auth::user();

            if (! $user) {
                return;
            }

            $view->with([
                'prefs' => $user->preferenceValues(),
                'labels' => $user->labels()->withCount('notes')->orderBy('name')->get(),
                'sidebar' => [
                    'notes_count' => $user->notes()->count(),
                    'shared_count' => $user->receivedShares()->count(),
                    'unread_shares' => $user->unreadNotifications()
                        ->where('type', NoteSharedNotification::class)
                        ->count(),
                ],
            ]);
        });
    }

    private function configureRateLimiting(): void
    {
        $tooMany = function (string $field, string $what) {
            return function (Request $request, array $headers) use ($field, $what) {
                $wait = (int) ($headers['Retry-After'] ?? 60);
                $message = "Too many {$what} attempts. Please try again in {$wait} seconds.";

                return back()->withErrors([$field => $message])->onlyInput('email');
            };
        };

        RateLimiter::for('login', function (Request $request) use ($tooMany) {
            $email = mb_strtolower((string) $request->input('email'));
            $respond = $tooMany('password', 'login');

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip())->response($respond),
                Limit::perMinute(20)->by($request->ip())->response($respond),
            ];
        });

        RateLimiter::for('register', function (Request $request) use ($tooMany) {
            $respond = $tooMany('email', 'registration');

            return [
                Limit::perMinute(5)->by($request->ip())->response($respond),
                Limit::perHour(20)->by($request->ip())->response($respond),
            ];
        });

        RateLimiter::for('password-email', function (Request $request) use ($tooMany) {
            $email = mb_strtolower((string) $request->input('email'));
            $respond = $tooMany('email', 'password reset');

            return [
                Limit::perMinute(3)->by($email.'|'.$request->ip())->response($respond),
                Limit::perHour(10)->by($request->ip())->response($respond),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request) use ($tooMany) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->response($tooMany('email', 'password reset'));
        });
    }
}
