<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\Participant;
use App\Models\User;
use App\Services\LoanLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessController extends Controller
{
    public function inspect(Request $request): array
    {
        $code = $request->validate(['code' => 'required|string|min:48|max:50'])['code'];
        $digest = hash('sha256', $code);
        $expired = 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.';
        if (str_starts_with($code, 'P-')) {
            $user = User::where('partner_invite', $digest)->where('partner_expiry', '>', now())->first();
            abort_unless($user, 422, $expired);

            return ['partner' => true, 'name' => $user->name, 'email' => $user->email, 'demo' => $user->demo];
        }
        $person = Participant::where('invitation', $digest)->where('expires_at', '>', now())->first();
        abort_unless($person, 422, $expired);
        $loan = Loan::findOrFail($person->loan_id);
        $owner = User::findOrFail($loan->owner_id);

        return ['partner' => false, 'name' => $owner->name, 'loan' => $loan->name, 'role' => $person->role, 'demo' => $owner->demo];
    }

    public function manage(Request $request, int $loan, LoanLedger $ledger): array
    {
        $data = $request->validate(['participant' => 'required|integer', 'action' => 'required|in:invite,revoke']);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($request, $data) {
            abort_unless($loan->owner_id === $request->user()->id, 403);
            $person = $loan->participants->find($data['participant']);
            abort_unless($person && $person->user_id !== $loan->owner_id, 404);
            abort_unless($loan->participants->firstWhere('role', $person->role)->id === $person->id, 403);
            abort_if($person->role === 'lender' && $loan->kind === 'bank', 403);
            if ($data['action'] === 'revoke') {
                $person->update(['invitation' => null, 'expires_at' => null, 'user_id' => null]);

                return [];
            }
            abort_if((bool) $person->user_id, 409);
            $token = Str::random(48);
            $person->update(['invitation' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);

            return ['code' => $token];
        });
    }

    public function join(Request $request): array
    {
        $request->validate(['code' => 'required|string|size:48'], ['code.size' => 'Vul de volledige uitnodigingscode in.']);
        $user = $request->user();

        return DB::transaction(function () use ($request, $user) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $person = Participant::where('invitation', hash('sha256', $request->code))->whereNull('user_id')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($person, 422, 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.');
            $loan = Loan::findOrFail($person->loan_id);
            abort_if($person->role === 'lender' && $loan->kind === 'bank', 403);
            abort_unless($user->demo === User::findOrFail($loan->owner_id)->demo, 422, 'Gebruik een eigen account en een uitnodiging van een eigen account.');
            abort_if($loan->participants()->whereIn('user_id', $user->household())->exists(), 422, 'Jij of je partner heeft al toegang tot deze hypotheek.');
            $person->update(['user_id' => $user->id, 'invitation' => null, 'expires_at' => null]);

            return ['id' => $loan->id, 'role' => $person->role];
        });
    }
}
