<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public function setup(Request $request): JsonResponse
    {
        $this->requirePassword($request);
        $user = $request->user();
        abort_if($user->two_factor_secret, 422, 'Tweestapsverificatie is al ingeschakeld.');
        $setup = $this->twoFactor->setup($user);
        $request->session()->put('two_factor.setup', [
            'secret' => Crypt::encryptString($setup['secret']),
            'fingerprint' => $this->twoFactor->fingerprint($user),
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return response()->json($setup)->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request): JsonResponse
    {
        abort_if($request->user()->demo, 403);
        $code = $request->validate(['code' => 'required|string|digits:6'], [
            'code.digits' => 'Vul de zescijferige code uit je app in.',
        ])['code'];
        $setup = $request->session()->get('two_factor.setup');

        $codes = DB::transaction(function () use ($request, $setup, $code): array {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($setup && $setup['expires'] > now()->timestamp && ! $user->two_factor_secret
                && $setup['fingerprint'] === $this->twoFactor->fingerprint($user), 422, 'De koppeling is verlopen. Start opnieuw.');
            $user->two_factor_secret = Crypt::decryptString($setup['secret']);
            $this->twoFactor->verify($user, $code);
            $codes = $this->twoFactor->replaceRecoveryCodes($user);
            $user->save();

            return $codes;
        }, 3);
        $request->session()->forget('two_factor');
        $request->session()->regenerate(true);

        return response()->json(['codes' => $codes, 'csrf' => csrf_token()])->header('Cache-Control', 'private, no-store');
    }

    public function challenge(Request $request): array
    {
        abort_if($request->user() && ! $request->user()->demo, 403);
        $code = $request->validate(['code' => 'required|string|max:32'])['code'];
        $login = $request->session()->get('two_factor.login');
        $expired = 'De inlogpoging is verlopen. Log opnieuw in met je wachtwoord.';
        abort_unless($login && $login['expires'] > now()->timestamp, 422, $expired);

        [$user, $recovered] = DB::transaction(function () use ($login, $code, $expired): array {
            $user = User::lockForUpdate()->find($login['id']);
            abort_unless($user && ! $user->demo && $user->two_factor_secret
                && $login['fingerprint'] === $this->twoFactor->fingerprint($user), 422, $expired);
            $recovered = $this->twoFactor->verify($user, $code);
            $user->save();

            return [$user, $recovered];
        }, 3);

        $request->session()->forget(['demo_accounts', 'two_factor']);
        Auth::login($user);
        $request->session()->regenerate();
        if ($recovered) {
            $this->twoFactor->rememberRecovery($user);
        }

        return ['csrf' => csrf_token(), 'recovered' => $recovered];
    }

    public function manage(Request $request): JsonResponse
    {
        $this->requirePassword($request);
        $data = $request->validate(['action' => 'required|in:disable,replace', 'code' => 'nullable|string|max:32']);
        $codes = DB::transaction(function () use ($request, $data): array {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->two_factor_secret, 422, 'Tweestapsverificatie is niet ingeschakeld.');
            if (! $this->twoFactor->recentlyRecovered($user)) {
                $this->twoFactor->verify($user, $data['code'] ?? '');
            }
            $codes = [];
            if ($data['action'] === 'disable') {
                $user->two_factor_secret = null;
                $user->two_factor_last_step = null;
                $user->two_factor_recovery_codes = null;
            } else {
                $codes = $this->twoFactor->replaceRecoveryCodes($user);
            }
            $user->save();

            return $codes;
        }, 3);
        $request->session()->forget('two_factor');
        $request->session()->regenerate(true);

        return response()->json(['codes' => $codes, 'csrf' => csrf_token()])->header('Cache-Control', 'private, no-store');
    }

    private function requirePassword(Request $request): void
    {
        abort_if($request->user()->demo, 403);
        $request->validate(['current_password' => 'required|string|current_password'], [
            'current_password.current_password' => 'Je huidige wachtwoord is onjuist.',
        ]);
    }
}
