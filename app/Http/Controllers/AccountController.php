<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\User;
use App\Services\DemoAccount;
use App\Services\LoanLedger;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function state(Request $request, LoanLedger $ledger, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $user = $request->user()?->fresh();
        $loans = $user ? Loan::visibleTo($user)->orderBy('id')->pluck('id')
            ->map(fn (int $id) => $ledger->withLoan($user, $id, fn (Loan $loan) => $ledger->snapshot($loan, $user))) : [];

        return response()->json(['user' => $user ? [
            ...$user->only(['name', 'email', 'role', 'demo']),
            'two_factor' => (bool) $user->two_factor_secret,
            'recovery_remaining' => count($user->two_factor_recovery_codes ?? []),
            'recent_recovery' => $twoFactor->recentlyRecovered($user),
            'partner' => $user->partner?->name,
            'invited' => $user->partner_expiry?->isFuture() ?? false,
        ] : null,
            'loans' => $loans, 'today' => today()->toDateString(), 'csrf' => csrf_token(),
            'preview' => config('app.preview')])
            ->header('Cache-Control', 'private, no-store');
    }

    public function demo(Request $request, DemoAccount $demo): array
    {
        abort_unless(config('app.preview') && (! $request->user() || $request->user()->demo), 403);
        $request->validate(['role' => 'required|in:borrower,lender']);
        $ids = $request->session()->get('demo_accounts') ?? $demo->create();
        $request->session()->forget('two_factor');
        $request->session()->put('demo_accounts', $ids);
        Auth::login(User::where('demo', true)->findOrFail($ids[$request->role]));
        $request->session()->regenerate();

        return ['csrf' => csrf_token()];
    }

    public function register(Request $request): array
    {
        abort_if($request->user() && ! $request->user()->demo, 403);
        $request->merge(['email' => strtolower($request->string('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'role' => 'required|in:borrower,lender',
            'email' => 'required|email|max:254|unique:users',
            'password' => 'required|string|min:10|max:72',
        ], ['email.unique' => 'Er bestaat al een account met dit e-mailadres.', 'password.min' => 'Kies een wachtwoord van minimaal 10 tekens.']);
        Auth::login(User::create($data));
        $request->session()->forget(['demo_accounts', 'two_factor']);
        $request->session()->regenerate();

        return ['csrf' => csrf_token()];
    }

    public function login(Request $request, TwoFactorAuthentication $twoFactor): array
    {
        abort_if($request->user() && ! $request->user()->demo, 403);
        $request->session()->forget('two_factor');
        $request->validate(['email' => 'required|email', 'password' => 'required|string|max:72']);
        $credentials = ['email' => strtolower($request->email), 'password' => $request->password, 'demo' => false];
        if (! Auth::validate($credentials)) {
            throw ValidationException::withMessages(['email' => 'E-mailadres of wachtwoord klopt niet.']);
        }
        $user = Auth::getLastAttempted();
        Auth::getProvider()->rehashPasswordIfRequired($user, $credentials);
        if ($user->two_factor_secret) {
            $request->session()->regenerate(true);
            $request->session()->put('two_factor.login', [
                'id' => $user->id, 'fingerprint' => $twoFactor->fingerprint($user),
                'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return ['two_factor_required' => true, 'csrf' => csrf_token()];
        }
        Auth::login($user);
        $request->session()->forget('demo_accounts');
        $request->session()->regenerate();

        return ['csrf' => csrf_token()];
    }

    public function profile(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'role' => 'required|in:borrower,lender',
            'current_password' => 'required_with:password|nullable|current_password', 'password' => 'nullable|string|min:10|max:72'],
            ['current_password.current_password' => 'Je huidige wachtwoord is onjuist.']);
        $request->user()->update(array_filter(collect($data)->except('current_password')->all()));

        return [];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['csrf' => csrf_token()];
    }
}
