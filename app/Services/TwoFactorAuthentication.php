<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthentication
{
    public function __construct(private Google2FA $authenticator, private Session $session) {}

    /** @return array{secret: string, qr: string} */
    public function setup(User $user): array
    {
        $secret = $this->authenticator->generateSecretKey();
        $uri = $this->authenticator->getQRCodeUrl('Familiehypotheek', $user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(256), new SvgImageBackEnd));

        return ['secret' => $secret, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($uri))];
    }

    /** Bind temporary session state to this account and its current credentials. */
    public function fingerprint(User $user): string
    {
        return hash('sha256', $user->id.'|'.$user->password.'|'.$user->getRawOriginal('two_factor_secret'));
    }

    /** A user who just consumed their last recovery code can still replace the set. */
    public function rememberRecovery(User $user): void
    {
        $this->session->put('two_factor.recovery', [
            'fingerprint' => $this->fingerprint($user),
            'expires' => now()->addMinutes(5)->timestamp,
        ]);
    }

    public function recentlyRecovered(User $user): bool
    {
        $recovery = $this->session->get('two_factor.recovery');

        return $recovery && $recovery['expires'] > now()->timestamp
            && $recovery['fingerprint'] === $this->fingerprint($user);
    }

    /** Verify under a user row lock. Return whether a recovery code was consumed. */
    public function verify(User $user, #[\SensitiveParameter] string $code): bool
    {
        $code = strtoupper(str_replace([' ', '-'], '', $code));
        if (preg_match('/^[0-9]{6}$/D', $code)) {
            $step = $this->authenticator->verifyKeyNewer(
                $user->two_factor_secret, $code, $user->two_factor_last_step ?? 0, 1,
                intdiv(now()->timestamp, $this->authenticator->getKeyRegeneration())
            );
            if ($step !== false) {
                $user->two_factor_last_step = $step;

                return false;
            }
        } else {
            $codes = $user->two_factor_recovery_codes ?? [];
            $digest = hash('sha256', $code);
            foreach ($codes as $index => $stored) {
                if (hash_equals($stored, $digest)) {
                    unset($codes[$index]);
                    $user->two_factor_recovery_codes = array_values($codes);

                    return true;
                }
            }
        }

        throw ValidationException::withMessages(['code' => 'De code klopt niet of is al gebruikt. Probeer de volgende appcode of een herstelcode.']);
    }

    /** @return list<string> */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = [];
        $digests = [];
        for ($i = 0; $i < 8; $i++) {
            $code = strtoupper(bin2hex(random_bytes(10)));
            $codes[] = implode('-', str_split($code, 5));
            $digests[] = hash('sha256', $code);
        }
        $user->two_factor_recovery_codes = $digests;

        return $codes;
    }
}
