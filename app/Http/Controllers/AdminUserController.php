<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ValidIdFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    /**
     * Get all users for admin management
     */
    public function index()
    {
        try {
            $users = User::notKiosk()->select([
                'id', 'name', 'full_name', 'email', 'role', 'is_approved', 
                'created_at', 'profile_image', 'level', 'points', 'stars', 'valid_id'
            ])
            ->orderBy('created_at', 'desc')
            ->get();

            return response()->json([
                'success' => true,
                'users' => $users,
                'stats' => [
                    'total' => $users->count(),
                    'pending' => $users->where('is_approved', false)->count(),
                    'approved' => $users->where('is_approved', true)->count(),
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching users for admin: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users'
            ], 500);
        }
    }

    // Menu badge: polled every 30 seconds, so it only counts
    public function pendingCount()
    {
        return response()->json([
            'success' => true,
            'count'   => User::notKiosk()->where('is_approved', false)->count(),
        ]);
    }

    /**
     * Update user role (admin only)
     */
    public function updateRole(Request $request, User $user)
    {
        try {
            // Validate the role
            $request->validate([
                'role' => ['required', Rule::in(['user', 'shop_owner', 'admin'])]
            ]);

            $currentUser = Auth::guard('sanctum')->user();
            
            // Prevent users from changing their own role
            if ($currentUser->id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot change your own role'
                ], 403);
            }

            // Log the role change attempt
            Log::info('Admin attempting to change user role', [
                'admin_id' => $currentUser->id,
                'admin_name' => $currentUser->name,
                'target_user_id' => $user->id,
                'target_user_name' => $user->name,
                'current_role' => $user->role,
                'new_role' => $request->role
            ]);

            $oldRole = $user->role;
            $newRole = $request->role;

            // Update the user's role
$user->update(['role' => $newRole, 'stars' => 0]);

if ($newRole === 'shop_owner' && $oldRole !== 'shop_owner') {
    \App\Models\Shop::firstOrCreate(
        ['owner_id' => $user->id],
        [
            'name' => $user->name . "'s Shop",
            'description' => '',
            'is_active' => true,
            'is_verified' => false,
        ]
    );
}

            Log::info("User role updated", [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'old_role' => $oldRole,
                'new_role' => $newRole,
                'admin_id' => $currentUser->id,
                'admin_name' => $currentUser->name
            ]);

            return response()->json([
                'success' => true,
                'message' => "User role updated from {$oldRole} to {$newRole}",
                'user' => $user->fresh()
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating user role: ' . $e->getMessage(), [
                'user_id' => $user->id ?? 'unknown',
                'requested_role' => $request->role ?? 'unknown',
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update user role'
            ], 500);
        }
    }

    /**
     * Approve a user
     */
    public function approve(User $user)
    {
        try {
            Log::info('Starting user approval process', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'current_approval_status' => $user->is_approved,
                'admin_user_id' => Auth::guard('sanctum')->id(),
                'admin_user_name' => Auth::guard('sanctum')->user()?->name
            ]);

            if ($user->is_approved) {
                Log::warning('User already approved', ['user_id' => $user->id]);
                return response()->json([
                    'success' => false,
                    'message' => 'User is already approved'
                ], 400);
            }

            // Update user approval status
            $updateResult = $user->update(['is_approved' => true]);
            Log::info('User update result', [
                'user_id' => $user->id,
                'update_successful' => $updateResult,
                'new_approval_status' => $user->fresh()->is_approved
            ]);

            // Get admin info safely
            $adminUser = Auth::guard('sanctum')->user();
            $adminName = $adminUser ? $adminUser->name : 'Unknown Admin';
            
            Log::info("User {$user->name} (ID: {$user->id}) approved by admin {$adminName}");

            // Get fresh user data
            $freshUser = User::where('id', $user->id)
                ->select(['id', 'name', 'email', 'role', 'is_approved', 'created_at', 'profile_image', 'level', 'points'])
                ->first();
            
            Log::info('Returning success response', [
                'user_id' => $user->id,
                'fresh_user_approved' => $freshUser->is_approved
            ]);

            return response()->json([
                'success' => true,
                'message' => "User {$user->name} has been approved",
                'user' => $freshUser
            ]);

        } catch (\Exception $e) {
            Log::error('Error approving user: ' . $e->getMessage(), [
                'user_id' => $user->id ?? 'unknown',
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve user',
                'debug' => app()->environment('local') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * Revoke user approval
     */
public function changePassword(Request $request, User $user)
    {
        try {
            $request->validate([
                'password' => 'required|string|min:8|confirmed',
            ]);

            $currentAdmin = Auth::guard('sanctum')->user();

            if ($user->role === 'admin' && $currentAdmin->id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot change password of another admin',
                ], 403);
            }

            $user->update(['password' => bcrypt($request->password)]);

            Log::info("Password changed for user {$user->name} (ID: {$user->id}) by admin {$currentAdmin->name}");

            return response()->json([
                'success' => true,
                'message' => "Password updated for {$user->name}",
            ]);
        } catch (\Exception $e) {
            Log::error('Error changing user password: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to change password',
            ], 500);
        }
    }

    public function revoke(User $user)
    {
        try {
            Log::info('Starting user revoke process', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'current_approval_status' => $user->is_approved
            ]);

            if (!$user->is_approved) {
                return response()->json([
                    'success' => false,
                    'message' => 'User is not currently approved'
                ], 400);
            }

            // Prevent revoking admin users
            if ($user->role === 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot revoke approval for admin users'
                ], 403);
            }

            $user->update(['is_approved' => false]);

            // Revoke all tokens for the user so they're immediately logged out
            $user->tokens()->delete();

            $adminUser = Auth::guard('sanctum')->user();
            $adminName = $adminUser ? $adminUser->name : 'Unknown Admin';

            Log::info("Approval revoked for user {$user->name} (ID: {$user->id}) by admin {$adminName}");

            return response()->json([
                'success' => true,
                'message' => "Approval revoked for {$user->name}",
                'user' => $user->fresh()
            ]);
        } catch (\Exception $e) {
            Log::error('Error revoking user approval: ' . $e->getMessage(), [
                'user_id' => $user->id ?? 'unknown',
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to revoke approval'
            ], 500);
        }
    }

    /**
     * Bulk approve users
     */
    public function bulkApprove(Request $request)
    {
        try {
            $request->validate([
                'user_ids' => 'required|array',
                'user_ids.*' => 'integer|exists:users,id'
            ]);

            $userIds = $request->user_ids;
            $users = User::whereIn('id', $userIds)->where('is_approved', false)->get();
            
            if ($users->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No pending users found to approve'
                ], 400);
            }

            $updatedCount = User::whereIn('id', $userIds)
                ->where('is_approved', false)
                ->update(['is_approved' => true]);

            $userNames = $users->pluck('name')->join(', ');

            $adminUser = Auth::guard('sanctum')->user();
            $adminName = $adminUser ? $adminUser->name : 'Unknown Admin';

            Log::info("Bulk approval of {$updatedCount} users by admin {$adminName}: {$userNames}");

            return response()->json([
                'success' => true,
                'message' => "Approved {$updatedCount} users",
                'updated_count' => $updatedCount
            ]);
        } catch (\Exception $e) {
            Log::error('Error in bulk approval: ' . $e->getMessage(), [
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to bulk approve users'
            ], 500);
        }
    }

    /**
     * Get user details for admin review
     */
    public function show(User $user)
    {
        try {
            $user->load(['trades', 'bets', 'purchases']);

            return response()->json([
                'success' => true,
                'user' => $user,
                'stats' => [
                    'trades_count' => $user->trades->count(),
                    'bets_count' => $user->bets->count(),
                    'purchases_count' => $user->purchases->where('status', '!=', 'cancelled')->count(),
                    'account_age_days' => $user->created_at->diffInDays(now()),
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching user details: ' . $e->getMessage(), [
                'user_id' => $user->id ?? 'unknown',
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user details'
            ], 500);
        }
    }

    /**
     * Permanently delete a user
     */
    public function destroy(User $user)
    {
        try {
            $currentAdmin = Auth::guard('sanctum')->user();

            // Prevent deleting your own account
            if ($currentAdmin && $currentAdmin->id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot delete your own account'
                ], 403);
            }

            // Prevent deleting admin accounts
            if ($user->role === 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete admin users'
                ], 403);
            }

            // Only allow deleting users who are not yet approved
            if ($user->is_approved) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete an approved user. Revoke approval first.'
                ], 403);
            }

            $userName = $user->name;
            $userId = $user->id;
            $validIdPath = $user->valid_id;

            // Log out the user everywhere before removing
            $user->tokens()->delete();
            $user->delete();

            // Their valid ID goes with the account
            ValidIdFiles::delete($validIdPath);

            $adminName = $currentAdmin ? $currentAdmin->name : 'Unknown Admin';
            Log::info("User {$userName} (ID: {$userId}) deleted by admin {$adminName}");

            return response()->json([
                'success' => true,
                'message' => "{$userName} has been deleted"
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting user: ' . $e->getMessage(), [
                'user_id' => $user->id ?? 'unknown',
                'exception_class' => get_class($e),
                'stack_trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete user'
            ], 500);
        }
    }
}