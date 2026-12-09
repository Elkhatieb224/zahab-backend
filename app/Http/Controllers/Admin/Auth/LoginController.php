<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AdminAuthException;
use App\Services\Auth\AdminAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AdminAuthenticator $authenticator,
    ) {}

    public function show(): View
    {
        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'admin-login:'.strtolower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'محاولات كثيرة. حاول بعد قليل.',
            ]);
        }

        try {
            $user = $this->authenticator->verify($credentials['email'], $credentials['password']);
        } catch (AdminAuthException $exception) {
            RateLimiter::hit($key, 900);

            throw ValidationException::withMessages([
                'email' => $this->webMessage($exception),
            ]);
        }

        RateLimiter::clear($key);
        Auth::guard('admin')->login($user);
        $request->session()->regenerate();
        $request->session()->put(AdminAuthenticator::SESSION_TOKEN_VERSION, (int) $user->token_version);
        $request->session()->put(AdminAuthenticator::SESSION_LAST_ACTIVITY, now()->timestamp);

        $this->audit->log(
            action: 'admin.login',
            entityType: 'admin_user',
            entityId: (string) $user->id,
            actorAdminId: $user->id,
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if ($admin) {
            $this->authenticator->recordLogout($admin);
            $this->audit->log(
                action: 'admin.logout',
                entityType: 'admin_user',
                entityId: (string) $admin->id,
                actorAdminId: $admin->id,
            );
        }

        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function webMessage(AdminAuthException $exception): string
    {
        return match ($exception->errorCode) {
            'account_locked' => 'الحساب مقفل مؤقتًا بسبب محاولات فاشلة.',
            'account_inactive' => 'الحساب غير نشط.',
            default => 'بيانات الدخول غير صحيحة.',
        };
    }
}
