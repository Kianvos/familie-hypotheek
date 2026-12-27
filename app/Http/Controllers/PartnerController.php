<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PartnerController extends Controller
{
    public function manage(Request $request): array
    {
        $action = $request->validate(['action' => 'required|in:invite,cancel,unlink'])['action'];

        return DB::transaction(function () use ($request, $action) {
            $me = $request->user()->fresh();
            $users = User::whereIn('id', array_filter([$me->id, $me->partner_id]))->orderBy('id')->lockForUpdate()->get();
            $user = $users->find($me->id);
            if ($action === 'unlink') {
                $partner = $users->find($user->partner_id);
                abort_unless($partner && $partner->partner_id === $user->id, 422, 'Deze koppeling bestaat niet meer.');
                foreach ([$partner, $user] as $account) {
                    $account->partner_id = null;
                    $account->save();
                }

                return [];
            }
            abort_if((bool) $user->partner_id, 422, 'Je hebt al een partner.');
            $token = $action === 'invite' ? 'P-'.Str::random(48) : null;
            $user->partner_invite = $token ? hash('sha256', $token) : null;
            $user->partner_expiry = $token ? now()->addDays(7) : null;
            $user->save();

            return ['code' => $token];
        }, 3);
    }

    public function accept(Request $request): array
    {
        $data = $request->validate(['code' => 'required|string|size:50', 'consent' => 'required|accepted']);

        return DB::transaction(function () use ($request, $data) {
            $digest = hash('sha256', $data['code']);
            $inviterId = User::where('partner_invite', $digest)->value('id');
            abort_unless($inviterId, 422, 'Deze partneruitnodiging is ongeldig of verlopen.');
            $userId = $request->user()->id;
            abort_if($inviterId === $userId, 422, 'Je kunt jezelf niet als partner koppelen.');
            $users = User::whereIn('id', [$userId, $inviterId])->orderBy('id')->lockForUpdate()->get();
            $inviter = $users->find($inviterId);
            $user = $users->find($userId);
            abort_unless($inviter && $inviter->partner_invite === $digest && $inviter->partner_expiry?->isFuture(), 422, 'Deze partneruitnodiging is ongeldig of verlopen.');
            abort_if($user->demo !== $inviter->demo, 422, 'Gebruik twee eigen accounts voor deze koppeling.');
            abort_if($user->partner_id || $inviter->partner_id, 422, 'Een van jullie heeft al een gekoppelde partner.');
            $conflict = Participant::where('user_id', $userId)
                ->whereIn('loan_id', Participant::select('loan_id')->where('user_id', $inviterId))->exists();
            abort_if($conflict, 422, 'Jullie zijn al tegenpartijen bij dezelfde lening. Je kunt beide kanten niet koppelen.');
            foreach ([$inviter, $user] as $account) {
                $account->partner_id = $account->is($user) ? $inviterId : $userId;
                $account->partner_invite = null;
                $account->partner_expiry = null;
                $account->save();
            }

            return [];
        }, 3);
    }
}
