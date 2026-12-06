<?php

namespace App\Http\Controllers;

use App\Models\ConsumablePurchase;
use App\Models\LoungeSession;
use App\Models\Registration;
use App\Models\User;
use App\Services\ValidIdFiles;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Staff (and admin) at the counter: approve new signups, and see the money they
// handled today. Staff never get revoke, delete, roles, passwords or waiving a fee.
class StaffApprovalController extends Controller
{
    // GET /lounge/approvals: people waiting, oldest first. Only what the counter needs.
    public function index()
    {
        $users = $this->waiting()
            ->with('registration:id,user_id,status,fee_amount')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'name', 'full_name', 'email', 'profile_image', 'created_at', 'valid_id']);

        $rows = $users->map(function (User $u) {
            $unpaid = $u->registration && $u->registration->status === 'pending';

            return [
                'id'             => $u->id,
                'name'           => $u->name,
                'full_name'      => $u->full_name,
                'email'          => $u->email,
                'profile_image'  => $u->profile_image,
                'created_at'     => $u->created_at,
                'has_valid_id'   => (bool) $u->valid_id, // never the file path
                'fee_to_collect' => $unpaid ? (float) $u->registration->fee_amount : null,
                'fee_text'       => $unpaid ? $u->registration->feeText() : null,
            ];
        });

        return response()->json(['success' => true, 'users' => $rows]);
    }

    // GET /lounge/approvals/count: menu badge
    public function count()
    {
        return response()->json(['success' => true, 'count' => $this->waiting()->count()]);
    }

    // GET /lounge/approvals/{user}/valid-id: only while they're still waiting, so staff
    // can't browse approved members' IDs
    public function validId(User $user)
    {
        if ($user->is_approved || $user->role === 'kiosk') {
            return response()->json(['success' => false, 'message' => 'This person is already approved.'], 403);
        }

        return ValidIdFiles::response($user->valid_id)
            ?? response()->json(['success' => false, 'message' => 'No valid ID on file for this user.'], 404);
    }

    // POST /lounge/approvals/{user}/approve
    public function approve(User $user)
    {
        if ($user->role === 'kiosk') {
            return response()->json(['success' => false, 'message' => 'This account can’t be approved here.'], 403);
        }
        if ($user->is_approved) {
            return response()->json(['success' => false, 'message' => "{$user->name} is already approved."], 409);
        }

        // Fee signup: the same locked approval as User Management, so the bonus and
        // approved_by are recorded exactly once. Staff can never waive the fee.
        $registration = $user->registration;
        if ($registration && $registration->status === 'pending') {
            return app(RegistrationController::class)
                ->approve(new Request(['waive_fee' => false]), $registration->id);
        }

        return app(AdminUserController::class)->approve($user);
    }

    // GET /lounge/my-cash-today: real money the logged-in person took today (Manila day).
    // Coins are not money, so Coins payments are left out.
    public function myCashToday()
    {
        $me = Auth::guard('sanctum')->id();
        $from = Carbon::now('Asia/Manila')->startOfDay()->utc();
        $to = Carbon::now('Asia/Manila')->endOfDay()->utc();

        $bills = LoungeSession::where('status', 'completed')
            ->where('checked_out_by', $me)
            ->where('total_bill', '>', 0)
            ->whereBetween('checked_out_at', [$from, $to]);

        $buyTime = ConsumablePurchase::where('purchased_by', $me)
            ->where('payment_method', 'cash')
            ->whereBetween('created_at', [$from, $to]);

        $fees = Registration::paid()
            ->where('approved_by', $me)
            ->whereBetween('approved_at', [$from, $to]);

        $part = fn ($query, string $column) => [
            'total' => round((float) (clone $query)->sum($column), 2),
            'count' => (clone $query)->count(),
        ];

        $result = [
            'lounge_bills'      => $part($bills, 'total_bill'),
            'buy_time'          => $part($buyTime, 'amount'),
            'registration_fees' => $part($fees, 'fee_amount'),
        ];
        $result['total'] = round(array_sum(array_column($result, 'total')), 2);

        return response()->json(['success' => true, 'date' => Carbon::now('Asia/Manila')->toDateString()] + $result);
    }

    // Not approved yet, never the kiosk account
    private function waiting()
    {
        return User::notKiosk()->where('is_approved', false);
    }
}
