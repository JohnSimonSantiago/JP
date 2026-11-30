<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\RegistrationSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Registration fee: settings, approving paid signups, and payment records (admin only).
class RegistrationController extends Controller
{
    // Public: what the signup page shows. Amounts only while the fee is ON.
    public function info()
    {
        $s = RegistrationSetting::current();

        if (!$s->fee_enabled) {
            return response()->json(['success' => true, 'fee_enabled' => false]);
        }

        return response()->json([
            'success'       => true,
            'fee_enabled'   => true,
            'fee_amount'    => (float) $s->fee_amount,
            'bonus_coins'   => $s->bonus_coins,
            'bonus_minutes' => $s->bonus_minutes,
        ]);
    }

    public function settings()
    {
        return response()->json(['success' => true, 'settings' => $this->settingsData(RegistrationSetting::current())]);
    }

    // Only affects signups from now on: each registration keeps its own frozen amounts
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'fee_enabled' => 'required|boolean',
            'fee_amount'  => 'required|numeric|decimal:0,2|min:0|max:100000',
            'bonus_coins' => 'required|integer|min:0|max:100000',
            'bonus_hours' => 'required|numeric|multiple_of:0.5|min:0|max:1000', // entered in hours, stored as minutes
        ], [
            'bonus_hours.multiple_of' => 'Bonus hours must be in half hours (for example 3 or 2.5).',
        ]);

        if ($request->boolean('fee_enabled') && $data['fee_amount'] <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Set a fee above ₱0, or turn the registration fee off.',
            ], 422);
        }

        $s = RegistrationSetting::current();
        $s->update([
            'fee_enabled'   => $request->boolean('fee_enabled'),
            'fee_amount'    => $data['fee_amount'],
            'bonus_coins'   => (int) $data['bonus_coins'],
            'bonus_minutes' => (int) round($data['bonus_hours'] * 60),
        ]);

        return response()->json([
            'success'  => true,
            'message'  => $s->fee_enabled ? 'Saved. The registration fee is ON.' : 'Saved. The registration fee is OFF.',
            'settings' => $this->settingsData($s->fresh()),
        ]);
    }

    // Payment records (approved ones): ?search= &from= &to= (Manila days, approval date) &page=
    // Pending signups are in User Management.
    public function index(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'from'   => 'nullable|date_format:Y-m-d',
            'to'     => 'nullable|date_format:Y-m-d',
        ]);

        $query = Registration::where('status', 'approved');

        if ($request->from) {
            $query->where('approved_at', '>=', Carbon::parse($request->from, 'Asia/Manila')->startOfDay()->utc());
        }
        if ($request->to) {
            $query->where('approved_at', '<=', Carbon::parse($request->to, 'Asia/Manila')->endOfDay()->utc());
        }

        $search = trim((string) $request->search);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('username', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('full_name', 'like', $like));
            });
        }

        $page = $query
            ->with(['user:id,name,full_name', 'approvedBy:id,name'])
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->paginate(20);

        $rows = collect($page->items())->map(function ($reg) {
            $row = $reg->toArray();
            $row['username'] = $reg->user->name ?? $reg->username;
            $row['full_name'] = $reg->user?->full_name;
            unset($row['user']);

            return $row;
        });

        return response()->json([
            'success'       => true,
            'registrations' => $rows,
            'pagination'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    // General report: ?from= &to= (Manila days, approval date). Waived ones are listed
    // but bring no revenue and no bonus. pending = waiting right now, whatever the dates.
    public function report(Request $request)
    {
        $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to'   => 'nullable|date_format:Y-m-d',
        ]);

        $query = Registration::where('status', 'approved')->orderBy('approved_at');
        if ($request->from) {
            $query->where('approved_at', '>=', Carbon::parse($request->from, 'Asia/Manila')->startOfDay()->utc());
        }
        if ($request->to) {
            $query->where('approved_at', '<=', Carbon::parse($request->to, 'Asia/Manila')->endOfDay()->utc());
        }
        $approved = $query->get(['id', 'fee_amount', 'bonus_coins', 'bonus_minutes', 'fee_waived', 'approved_at']);
        $paid = $approved->where('fee_waived', false);

        return response()->json([
            'success'       => true,
            'approved'      => $approved->count(),
            'waived'        => $approved->count() - $paid->count(),
            'pending'       => Registration::pending()->count(),
            'revenue'       => round((float) $paid->sum('fee_amount'), 2),
            'bonus_coins'   => (int) $paid->sum('bonus_coins'),
            'bonus_minutes' => (int) $paid->sum('bonus_minutes'),
            'paid'          => $paid->map(fn ($r) => [
                'approved_at' => $r->approved_at,
                'fee_amount'  => (float) $r->fee_amount,
            ])->values(),
        ]);
    }

    // Payment received and ID checked: let them in and give the frozen bonus, exactly once.
    // The bonus is NOT a Buy Time sale: no consumable_purchases row and no wheel spins.
    public function approve(Request $request, $id)
    {
        $request->validate([
            'waive_fee' => 'required|boolean', // false = the fee was received
            'notes'     => 'nullable|string|max:500',
        ]);

        $waive = $request->boolean('waive_fee');
        $notes = trim((string) $request->notes);

        if ($waive && $notes === '') {
            return $this->fail('Add a note saying why the fee is waived.', 422);
        }

        return DB::transaction(function () use ($id, $waive, $notes) {
            // Lock first, then check: a second tap waits here and sees "approved"
            $reg = Registration::lockForUpdate()->find($id);

            if (!$reg) {
                return $this->fail('This signup was deleted.', 404);
            }
            if ($reg->status === 'approved') {
                return $this->fail('This registration is already approved.', 409);
            }

            $user = $reg->user_id ? User::lockForUpdate()->find($reg->user_id) : null;
            if (!$user) {
                return $this->fail('This account was deleted.', 409);
            }

            if (!$waive) {
                $user->increment('cash', $reg->bonus_coins);
                $user->increment('consumable_minutes', $reg->bonus_minutes);
            }
            $user->update(['is_approved' => true]);

            $reg->update([
                'status'      => 'approved',
                'fee_waived'  => $waive,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'notes'       => $notes !== '' ? $notes : null,
            ]);

            $bonus = $reg->bonusText();

            return response()->json([
                'success'      => true,
                'message'      => $waive
                    ? "{$user->name} approved. Fee waived, no bonus."
                    : "{$user->name} approved." . ($bonus ? " {$bonus} added." : ''),
            ]);
        });
    }

    private function fail(string $message, int $status)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    private function settingsData(RegistrationSetting $s): array
    {
        return [
            'fee_enabled'   => $s->fee_enabled,
            'fee_amount'    => (float) $s->fee_amount,
            'bonus_coins'   => $s->bonus_coins,
            'bonus_minutes' => $s->bonus_minutes,
            'bonus_hours'   => $s->bonus_minutes / 60,
        ];
    }
}
