<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class AuthController extends Controller
{
    public function showLoginForm(Request $request)
    {
        if (Auth::check()) {
            return $this->redirectToDashboard($request, Auth::user());
        }

        [$a, $b] = $this->issueLoginCaptcha($request);
        $lockout = $this->resolveLoginLockout($request);

        return response()
            ->view('login', [
                'a' => $a,
                'b' => $b,
                'lockoutUntil' => $lockout['until'],
                'lockoutAdmin' => $lockout['admin'],
                'lockoutMessage' => $lockout['message'],
                'lockoutEmail' => $lockout['email'],
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function login(Request $request)
    {
        // Lockout is tracked per client (IP address), not per account, so a
        // wrong username, password, or verification answer always counts.
        $clientState = $this->loginLockoutState($request);

        if ($clientState['locked_until'] && $clientState['locked_until'] > now()->getTimestamp()) {
            $lockedUntil = Carbon::createFromTimestamp($clientState['locked_until']);
            $user = User::where('email', (string) $request->input('email'))->first();
            $message = $this->lockoutMessage($lockedUntil);
            $this->logFailedLogin($request, $user, $message);

            return $this->lockoutRedirect($request, $user, $message);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required'],
            'captcha' => ['required'],
        ]);

        if ($validator->fails()) {
            // Malformed entries (e.g. a username that is not an email) count
            // toward the lockout too, so they cannot be used to keep probing.
            $this->recordFailedLoginAttempt($request, null);

            return back()->withErrors($validator)->onlyInput('email');
        }

        $credentials = $validator->validated();
        $remember = $request->boolean('remember');
        $user = User::where('email', $credentials['email'])->first();

        if ($user && $user->must_reset_password) {
            $this->logFailedLogin($request, $user, 'Account locked; password reset required.');

            return $this->lockoutRedirect(
                $request,
                $user,
                'This account is locked. Please contact the system administrator to reset your password.'
            );
        }

        $expected = $request->session()->pull('login.captcha');
        $given = trim((string) $credentials['captcha']);
        $captchaValid = $expected !== null
            && preg_match('/^\d+$/', $given)
            && (int) $given === (int) $expected;

        // A wrong CAPTCHA must not bypass the failed-attempt lockout. Only run
        // the credential check once the CAPTCHA passes, so a bad answer cannot
        // be used to probe passwords.
        if (! $captchaValid || ! $user || ! Auth::validate([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ])) {
            $message = $captchaValid
                ? 'The provided credentials do not match our records.'
                : 'The verification answer is incorrect.';
            $errorField = $captchaValid ? 'email' : 'captcha';

            $result = $this->recordFailedLoginAttempt($request, $user);

            if ($result['temporary_issued']) {
                $message = 'Too many failed attempts. Your old password is no longer accepted. Sign in with the temporary password from the administrator.';
                $this->logFailedLogin($request, $user, 'Account locked after 10 failed attempts; temporary password issued.');

                return $this->lockoutRedirect($request, $user, $message);
            }

            if ($result['locked_until']) {
                $lockMessage = $this->lockoutMessage($result['locked_until']);
                $this->logFailedLogin($request, $user, $lockMessage);

                return $this->lockoutRedirect($request, $user, $lockMessage);
            }

            $this->logFailedLogin($request, $user, $message);

            return back()->withErrors([
                $errorField => $message,
            ])->onlyInput('email');
        }

        $mustChangeTemporaryPassword = filled($user->temporary_password);

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        Cache::forget($this->loginThrottleKey($request));
        $request->session()->forget('login.lockout_email');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        if ($mustChangeTemporaryPassword) {
            return redirect()
                ->route('password.force-change')
                ->with('success', 'Temporary password accepted. Please set a new permanent password to continue.');
        }

        return $this->redirectToDashboard($request, $user);
    }

    public function showTwoFactorChallenge(Request $request)
    {
        $user = $this->pendingTwoFactorUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        return response()
            ->view('two-factor.challenge', ['email' => $user->email])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function verifyTwoFactorChallenge(Request $request)
    {
        $request->validate([
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ]);

        $user = $this->pendingTwoFactorUser($request);

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'code' => 'Your verification session has expired. Please sign in again.',
            ]);
        }

        $valid = false;

        if ($request->filled('recovery_code')) {
            $recoveryCode = trim((string) $request->input('recovery_code'));
            $matched = collect($user->recoveryCodes())->first(
                fn (string $code) => hash_equals($code, $recoveryCode)
            );

            if ($matched) {
                $user->replaceRecoveryCode($matched);
                $valid = true;
            }
        } elseif ($request->filled('code')) {
            $secret = decrypt($user->two_factor_secret);
            $code = preg_replace('/\s+/', '', (string) $request->input('code')) ?? '';
            $valid = app(TwoFactorAuthenticationProvider::class)->verify($secret, $code);
        }

        if (! $valid) {
            return back()->withErrors([
                'code' => 'The provided two-factor code is invalid. Please try again.',
            ]);
        }

        $remember = (bool) $request->session()->pull('login.remember', false);
        $request->session()->forget('login.id');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return $this->redirectToDashboard($request, $user);
    }

    public function cancelTwoFactorChallenge(Request $request)
    {
        $request->session()->forget(['login.id', 'login.remember']);

        return redirect()->route('login');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public function showRegisterForm()
    {
        return view('register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'unique:accounts,username'],
            'email' => ['required', 'email', 'unique:accounts,email'],
            'password' => ['required', 'string', Password::default()],
        ]);

        User::create([
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => $validated['password'], // Automatically hashed by User model casting
            'role' => 'registrar',
        ]);

        return redirect('/login')->with('success', 'Account created successfully. Please log in.');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function issueLoginCaptcha(Request $request): array
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $request->session()->put('login.captcha', $a + $b);

        return [$a, $b];
    }

    private function logFailedLogin(Request $request, ?User $user, string $reason): void
    {
        ActivityLog::record(
            $user->username ?? (string) $request->input('email', 'Unknown'),
            $user->role ?? 'Unknown',
            ActivityLog::ACTION_FAILED_LOGIN,
            $reason.' IP: '.$request->ip().'.'
        );
    }

    private function loginThrottleKey(Request $request): string
    {
        return 'login-lockout:'.sha1((string) $request->ip());
    }

    /**
     * @return array{attempts: int, locked_until: int|null}
     */
    private function loginLockoutState(Request $request): array
    {
        $state = Cache::get($this->loginThrottleKey($request));

        return [
            'attempts' => is_array($state) ? (int) ($state['attempts'] ?? 0) : 0,
            'locked_until' => is_array($state) && ! empty($state['locked_until'])
                ? (int) $state['locked_until']
                : null,
        ];
    }

    /**
     * Records one failed sign-in for this client. Wrong username/email,
     * password, and verification answer all count the same, whether or not
     * the email belongs to an existing account.
     *
     * @return array{temporary_issued: bool, locked_until: CarbonInterface|null}
     */
    private function recordFailedLoginAttempt(Request $request, ?User $user): array
    {
        $key = $this->loginThrottleKey($request);
        $state = $this->loginLockoutState($request);
        $attempts = $state['attempts'] + 1;
        $lockedUntil = null;
        $temporaryIssued = false;

        if ($attempts === 3) {
            $lockedUntil = now()->addSeconds(30);
        } elseif ($attempts === 8) {
            $lockedUntil = now()->addMinute();
        } elseif ($attempts >= 10) {
            if ($user && blank($user->temporary_password)) {
                // Only the 10th failed attempt locks the old password out. A
                // temporary password is issued instead; the user signs in with
                // it and is then forced to choose a new password. The client
                // counter resets so the temporary password can be used.
                $temporaryPassword = Str::password(16);

                $user->forceFill([
                    'password' => Hash::make($temporaryPassword),
                    'temporary_password' => $temporaryPassword,
                    'must_reset_password' => false,
                    'locked_until' => null,
                    'failed_login_attempts' => 0,
                ])->save();

                $temporaryIssued = true;
                $attempts = 0;
            } else {
                // Unknown account or a temporary password is already pending:
                // keep throttling further wrong guesses.
                $lockedUntil = now()->addHour();
            }
        }

        Cache::forever($key, [
            'attempts' => $attempts,
            'locked_until' => $lockedUntil?->getTimestamp(),
        ]);

        return [
            'temporary_issued' => $temporaryIssued,
            'locked_until' => $lockedUntil,
        ];
    }

    private function lockoutMessage(CarbonInterface $lockedUntil): string
    {
        $seconds = max(1, $lockedUntil->getTimestamp() - now()->getTimestamp());

        if ($seconds >= 3600) {
            $hours = (int) ceil($seconds / 3600);

            return "Too many failed attempts. Try again in {$hours} hour".($hours === 1 ? '' : 's').'.';
        }

        if ($seconds >= 60) {
            $minutes = (int) ceil($seconds / 60);

            return "Too many failed attempts. Try again in {$minutes} minute".($minutes === 1 ? '' : 's').'.';
        }

        return "Too many failed attempts. Try again in {$seconds} second".($seconds === 1 ? '' : 's').'.';
    }

    /**
     * @return array{until: int|null, admin: bool, message: string|null, email: string|null}
     */
    private function resolveLoginLockout(Request $request): array
    {
        $state = $this->loginLockoutState($request);

        // The timed lockout belongs to this client (IP), so it shows no matter
        // which email or username was typed.
        if ($state['locked_until'] && $state['locked_until'] > now()->getTimestamp()) {
            $lockedUntil = Carbon::createFromTimestamp($state['locked_until']);

            $email = old('email');
            if (! is_string($email) || $email === '') {
                $email = $request->session()->get('login.lockout_email');
            }

            return [
                'until' => $lockedUntil->getTimestamp(),
                'admin' => false,
                'message' => $this->lockoutMessage($lockedUntil),
                'email' => is_string($email) && $email !== '' ? $email : null,
            ];
        }

        $email = old('email');

        if (! is_string($email) || $email === '') {
            return ['until' => null, 'admin' => false, 'message' => null, 'email' => null];
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            $request->session()->forget('login.lockout_email');

            return ['until' => null, 'admin' => false, 'message' => null, 'email' => null];
        }

        if ($user->must_reset_password) {
            return [
                'until' => null,
                'admin' => true,
                'message' => 'This account is locked. Please contact the system administrator to reset your password.',
                'email' => $user->email,
            ];
        }

        $request->session()->forget('login.lockout_email');

        return ['until' => null, 'admin' => false, 'message' => null, 'email' => null];
    }

    private function lockoutRedirect(Request $request, ?User $user, string $message)
    {
        $email = $user?->email ?? $request->input('email', '');

        if (! is_string($email)) {
            $email = '';
        }

        if ($email !== '') {
            $request->session()->put('login.lockout_email', $email);
        }

        return back()->withErrors([
            'email' => $message,
        ])->onlyInput('email');
    }

    private function pendingTwoFactorUser(Request $request): ?User
    {
        if (! $request->session()->has('login.id')) {
            return null;
        }

        return User::find($request->session()->get('login.id'));
    }

    private function redirectToDashboard(Request $request, User $user)
    {
        if (filled($user->temporary_password)) {
            return redirect()->route('password.force-change');
        }

        $role = strtolower(trim($user->role));

        // 0. Super Admin redirect
        if ($role === 'superadmin') {
            return redirect()->intended('/superadmin');
        }

        // 1. Admin redirect
        if ($role === 'admin') {
            return redirect()->intended('/adashboard');
        }

        // 2. Guard redirect (Explicitly clear old timestamp and set fresh login time to reset live entry feed)
        if ($role === 'security') {
            $request->session()->forget('guard_logged_in_at');
            $request->session()->put('guard_logged_in_at', Carbon::now());

            return redirect()->intended('/Security/dashboard');
        }

        // 3. Registrar (default fallback)
        return redirect()->intended('/rdashboard');
    }
}
