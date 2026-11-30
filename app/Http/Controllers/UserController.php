<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Membership;
use App\Models\Registration;
use App\Models\RegistrationSetting;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class UserController extends Controller
{

    public function profile(Request $request)
{
    try {
        // Get the currently authenticated user (based on the bearer token)
        $user = Auth::guard('sanctum')->user();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated'
            ], 401);
        }

        // Get membership if it exists
        $membership = $user->memberships()->latest()->first();

        $rank = User::where('stars', '>', $user->stars)
    ->count() + 1;

return response()->json([
    'success' => true,
    'user' => [
        'id' => $user->id,
        'name' => $user->name,
'username' => $user->username,
'valid_id' => $user->valid_id,
'bio' => $user->bio,
'level' => $user->level,
'stars' => $user->stars,
'points' => $user->points,
'cash' => $user->cash,
                'is_premium' => $user->is_premium,
                'profile_image' => $user->profile_image,
                'gender' => $user->gender,
                'birthday' => $user->birthday,
                'address' => $user->address,
                'privacy_settings' => $user->privacy_settings,
                'role' => $user->role,
'rank' => $rank,
'has_shop' => $user->hasShop(),
'created_at' => $user->created_at,
'member_since' => $user->created_at
            ],
            'membership' => $membership
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch profile',
            'error' => $e->getMessage()
        ], 500);
    }
}
    
    /**
     * Get current authenticated user data - NEW METHOD FOR LEADERBOARD
     */
    public function getCurrentUser(Request $request)
    {
        try {
            if (!Auth::check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Not authenticated',
                    'user' => null
                ], 401);
            }

            $user = Auth::user();

            return response()->json([
                'success' => true,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'bio' => $user->bio, // ADDED: Include bio
                    'email' => $user->email ?? null,
                    'role' => $user->role ?? 'user',
                    'level' => $user->level ?? 1,
                    'stars' => $user->stars ?? $user->points ?? 100,
                    'points' => $user->points ?? $user->stars ?? 100,
                    'is_premium' => $user->is_premium ?? false,
                    'profile_image' => $user->profile_image,
                    'gender' => $user->gender,
                    'birthday' => $user->birthday,
                    'address' => $user->address,
                    'created_at' => $user->created_at,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to fetch current user: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user data'
            ], 500);
        }
    }

public function signUp(Request $request)
{
    $request->validate([
        'name' => ['required', 'string', 'min:4', 'max:255', 'regex:/^[A-Za-z0-9]+$/', 'unique:users,name'],
        'password' => 'required|string|min:8|confirmed',
        'full_name' => 'required|string|max:255',
        'valid_id' => 'required|file|mimes:jpg,jpeg,png|max:5120', // photos only (no PDF)
    ], [
        'name.unique' => 'This username is already taken.',
        'name.min' => 'Username must be at least 4 characters.',
        'name.regex' => 'Username can only contain letters and numbers (no spaces or symbols).',
        'name.required' => 'Username is required.',
        'password.required' => 'Password is required.',
        'password.min' => 'Password must be at least 8 characters.',
        'password.confirmed' => 'Password confirmation does not match.',
        'full_name.required' => 'Full name is required.',
        'valid_id.required' => 'Please upload a school ID, selfie, or valid ID.',
        'valid_id.mimes' => 'Your ID or selfie must be a JPG or PNG photo.',
        'valid_id.max' => 'Your ID or selfie must be under 5MB.',
    ]);

    $validIdPath = null;
    try {
        // PRIVATE disk: no public URL (see App\Services\ValidIdFiles)
        $validIdPath = $request->file('valid_id')->store(
            \App\Services\ValidIdFiles::DIR,
            \App\Services\ValidIdFiles::DISK,
        );

$newUser = new User();
$newUser->name = $request->name;
        $newUser->username = $request->name;
        $newUser->full_name = $request->full_name;
        $newUser->password = Hash::make($request->password);
        $newUser->valid_id = $validIdPath;
        $newUser->password = Hash::make($request->password);
        $newUser->level = 1;
        $newUser->stars = 100; // FIXED: Use stars instead of points
        $newUser->points = 100; // Keep both for compatibility
        $newUser->is_premium = false;
        $newUser->role = 'user'; // Set default role
        $newUser->is_approved = false; // NEW: Set to false - needs admin approval

        // Fee ON: the account and its frozen fee/bonus are saved together, or not at all
        $registration = DB::transaction(function () use ($newUser) {
            $newUser->save();

            $settings = RegistrationSetting::current();

            return $settings->fee_enabled ? Registration::freezeFor($newUser, $settings) : null;
        });

        // Notify the main admin (user id 1) of the new registration
        try {
            $admin = User::find(1);
            if ($admin && $admin->push_token) {
                PushNotificationService::send(
                    $admin->push_token,
                    'New User Registration',
                    "{$newUser->name} just registered and is awaiting approval.",
                    ['type' => 'new_user', 'user_id' => $newUser->id]
                );
            }
        } catch (\Exception $e) {
            \Log::error('New-user push failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => $this->signupMessage($registration),
            'type' => 'signup_success',
            'approval_required' => true,
            // null when registration is free
            'registration' => $registration ? [
                'fee_amount'    => (float) $registration->fee_amount,
                'bonus_coins'   => $registration->bonus_coins,
                'bonus_minutes' => $registration->bonus_minutes,
            ] : null,
            'user' => [
                'id' => $newUser->id,
                'name' => $newUser->name,
                'level' => $newUser->level,
                'stars' => $newUser->stars,
                'points' => $newUser->points,
                'is_premium' => $newUser->is_premium,
                'role' => $newUser->role,
                'is_approved' => $newUser->is_approved,
            ]
        ], 201);
            
    } catch (\Exception $e) {
        \Log::error('User signup error: ' . $e->getMessage());

        // The account wasn't created: don't leave their ID file behind
        if ($validIdPath && !User::where('valid_id', $validIdPath)->exists()) {
            \App\Services\ValidIdFiles::delete($validIdPath);
        }
        
        return response()->json([
            'message' => 'Failed to create user',
            'error' => 'Something went wrong. Please try again.'
        ], 500);
    }
}

    private function signupMessage(?Registration $registration): string
    {
        if (!$registration) {
            return 'Account created successfully! Your registration is pending approval. You will be able to log in once an administrator has reviewed and approved your account.';
        }

        $bonus = $registration->bonusText();

        return "Account created successfully! Please pay the {$registration->feeText()} registration fee at the Level Lounge counter. "
            . 'You will be able to log in once your payment and ID have been approved.'
            . ($bonus ? " You'll receive {$bonus} after approval." : '');
    }

    public function validatePassword(Request $request)
    {
        // Get the user ID from the reservation
        $reservation = Reservation::find($request->ID);
        if (!$reservation) {
            return response()->json(['valid' => false, 'message' => 'Reservation not found!'], 404);
        }
    
        // Fetch the user based on the reservation's user_id
        $user = User::find($reservation->user_id);
        if (!$user) {
            return response()->json(['valid' => false, 'message' => 'User not found!'], 404);
        }
    
        // Check if the provided password matches the stored password
        if (Hash::check($request->password, $user->password)) {
            return response()->json(['valid' => true]);
        }
    
        return response()->json(['valid' => false]);
    }
    
    /**
     * Get user profile with membership data - UPDATED
     */
public function getProfile()
{
    try {
        $user = Auth::user();
        
        // Mark any approved memberships that have already ended as expired
        Membership::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('end_date', '<=', Carbon::now())
            ->update(['status' => 'expired']);

        // Get the current active membership (approved and not yet ended)
        $membership = Membership::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('end_date', '>', Carbon::now())
            ->orderBy('created_at', 'desc')
            ->first();

        $rank = User::where('stars', '>', $user->stars)->count() + 1;
        $isPremium = (bool) $membership;

        // Update user's is_premium status
        if ($user->is_premium !== $isPremium) {
            $user->update(['is_premium' => $isPremium]);
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
'name' => $user->name,
'username' => $user->username,
'valid_id' => $user->valid_id,
'bio' => $user->bio,
'level' => $user->level,
'stars' => $user->stars ?? $user->points ?? 100,
                'points' => $user->points ?? $user->stars ?? 100,
                'cash' => $user->cash ?? 0.00,
                'consumable_minutes' => $user->consumable_minutes ?? 0,
                'is_premium' => $isPremium,
                'profile_image' => $user->profile_image,
                'gender' => $user->gender,
                'birthday' => $user->birthday,
                'address' => $user->address,
                'privacy_settings' => $user->privacy_settings,
                'role' => $user->role ?? 'user',
'rank' => $rank,
'has_shop' => $user->hasShop(),
'created_at' => $user->created_at,
'member_since' => $user->created_at
            ],
            'membership' => $membership ? [
                'id' => $membership->id,
                'type' => $membership->type,
                'status' => $membership->status,
                'start_date' => $membership->start_date,
                'end_date' => $membership->end_date,
                'created_at' => $membership->created_at,
            ] : null
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch profile data',
            'error' => $e->getMessage()
        ], 500);
    }
}

    /**
     * Upload profile image - FIXED VERSION
     */
    public function uploadProfileImage(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'profile_image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            
            // Delete old profile image if exists
            if ($user->profile_image) {
                Storage::disk('public')->delete('profiles/' . $user->profile_image);
            }

            // Store new image with proper extension handling
            $file = $request->file('profile_image');
            $extension = $file->getClientOriginalExtension();
            $filename = time() . '_' . $user->id . '.' . $extension;
            
            // Store the file
            $file->storeAs('profiles', $filename, 'public');

            // Update user record with the complete filename (including extension)
            $user->update(['profile_image' => $filename]);

            return response()->json([
                'success' => true,
                'message' => 'Profile image updated successfully',
                'filename' => $filename,
                'debug_info' => [
                    'original_name' => $file->getClientOriginalName(),
                    'extension' => $extension,
                    'stored_as' => $filename,
                    'storage_path' => 'profiles/' . $filename
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload profile image',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update user profile - UPDATED WITH PRIVACY SETTINGS AND BETTER VALIDATION
     */
    public function updateProfile(Request $request)
    {
        try {
            $user = Auth::user();
            
            // Build validation rules
            $rules = [
                'bio' => 'sometimes|nullable|string|max:500', // ADDED: Bio validation
                'level' => 'sometimes|integer|min:1',
                'stars' => 'sometimes|integer|min:0',
                'points' => 'sometimes|integer|min:0',
                'gender' => 'sometimes|nullable|in:male,female,other,prefer_not_to_say',
                'birthday' => 'sometimes|nullable|date|before:today',
                'address' => 'sometimes|nullable|string|max:1000',
                'privacy_settings' => 'sometimes|array',
                'privacy_settings.bio' => 'sometimes|in:public,private', // ADDED: Bio privacy
                'privacy_settings.gender' => 'sometimes|in:public,private',
                'privacy_settings.birthday' => 'sometimes|in:public,private', 
                'privacy_settings.address' => 'sometimes|in:public,private',
            ];

            // Add name validation with unique check (excluding current user)
if ($request->has('username')) {
    $rules['username'] = 'sometimes|nullable|string|max:255|unique:users,username,' . $user->id;
}

            $validator = Validator::make($request->all(), $rules, [
                'name.unique' => 'This username is already taken by another user. Please choose a different one.',
                'name.required' => 'Username is required.',
                'name.max' => 'Username cannot be longer than 255 characters.',
                'bio.max' => 'Bio cannot be longer than 500 characters.', // ADDED: Bio error message
                'birthday.before' => 'Birthday must be in the past.',
                'gender.in' => 'Please select a valid gender option.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Log the data being updated (for debugging)
            \Log::info('Updating user profile', [
                'user_id' => $user->id,
                'data' => $request->only(['name', 'bio', 'level', 'stars', 'points', 'gender', 'birthday', 'address', 'privacy_settings'])
            ]);

            // Update the user - ADDED bio to the fillable fields
           $user->update($request->only(['username', 'bio', 'level', 'stars', 'points', 'gender', 'birthday', 'address', 'privacy_settings']));
            // Refresh the user from database to get updated values
            $user->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully',
                'user' => [
                    'id' => $user->id,
'name' => $user->name,
'username' => $user->username,
'bio' => $user->bio,
                    'level' => $user->level,
                    'stars' => $user->stars,
                    'points' => $user->points,
                    'is_premium' => $user->is_premium,
                    'profile_image' => $user->profile_image,
                    'gender' => $user->gender,
                    'birthday' => $user->birthday,
                    'address' => $user->address,
                    'privacy_settings' => $user->privacy_settings,
                    'role' => $user->role,
                    'created_at' => $user->created_at,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Profile update failed', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update profile',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get membership history
     */
    public function getMembershipHistory()
    {
        try {
            $user = Auth::user();
            
            $memberships = Membership::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'memberships' => $memberships
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch membership history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create new membership application
     */
    public function createMembership(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
'type' => 'required|in:level_2,level_3',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            
            // Check if user already has a pending or approved membership
            $existingMembership = Membership::where('user_id', $user->id)
                ->whereIn('status', ['pending', 'approved'])
                ->where('end_date', '>', Carbon::now())
                ->first();

            if ($existingMembership) {
                return response()->json([
                    'success' => false,
                    'message' => 'You already have an active or pending membership application'
                ], 400);
            }

            // Calculate end date based on type
$startDate = Carbon::now();
$endDate = $startDate->copy()->addMonth();

            $membership = Membership::create([
                'user_id' => $user->id,
                'type' => $request->type,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => 'pending'
            ]);

            // Notify the main admin of the new application
            try {
                $admin = User::find(1);
                if ($admin && $admin->push_token) {
                    PushNotificationService::send(
                        $admin->push_token,
                        'New Premium Application',
                        "{$user->name} applied for {$request->type} membership.",
                        ['type' => 'membership_application', 'membership_id' => $membership->id]
                    );
                }
            } catch (\Exception $e) {
                \Log::error('Membership application push failed: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Membership application submitted successfully',
                'membership' => $membership
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create membership application',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get leaderboard - UPDATED for consistency
     */
     public function getLeaderboard()
    {
        try {
            // Get all users ordered by stars (descending), then by level (descending)
            $users = User::notKiosk()->orderBy('stars', 'desc')
                        ->orderBy('level', 'desc')
                        ->orderBy('created_at', 'asc') // Earlier users win ties
                       ->select(['id', 'name', 'username', 'bio', 'level', 'stars', 'is_premium', 'profile_image', 'gender', 'birthday'])
                        ->get();

            return response()->json([
                'success' => true,
                'users' => $users,
                'total_users' => $users->count()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch leaderboard data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Search users by name - UPDATED
     */
     public function searchUsers(Request $request)
    {
        try {
            $query = $request->get('q', '');
            
            if (strlen($query) < 2) {
                return response()->json([
                    'success' => true,
                    'users' => []
                ]);
            }

            $users = User::notKiosk()->where('name', 'LIKE', '%' . $query . '%')
                        ->select(['id', 'name', 'bio', 'level', 'stars', 'is_premium', 'profile_image', 'gender', 'birthday', 'consumable_minutes']) // ADDED bio
                        ->limit(10)
                        ->get();

            return response()->json([
                'success' => true,
                'users' => $users
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to search users',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate user age from birthday - Helper method
     */
    public function calculateAge($birthday)
    {
        if (!$birthday) return null;
        
        $birthDate = Carbon::parse($birthday);
        return $birthDate->age;
    }

    /**
     * Get user statistics with age calculation - NEW METHOD
     */
      public function getUserStats(Request $request)
    {
        try {
            $user = Auth::user();
            
            $stats = [
                'id' => $user->id,
                'name' => $user->name,
                'bio' => $user->bio, // ADDED: Include bio
                'level' => $user->level,
                'stars' => $user->stars,
                'points' => $user->points,
                'is_premium' => $user->is_premium,
                'profile_image' => $user->profile_image,
                'gender' => $user->gender,
                'birthday' => $user->birthday,
                'age' => $this->calculateAge($user->birthday),
                'address' => $user->address,
                'role' => $user->role,
                'account_age_days' => Carbon::parse($user->created_at)->diffInDays(Carbon::now()),
                'created_at' => $user->created_at,
            ];

            return response()->json([
                'success' => true,
                'stats' => $stats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Get public profile of any user by ID - UPDATED WITH PRIVACY SETTINGS
     */
     public function getPublicProfile($userId)
    {
        try {
            $user = User::find($userId);
            $currentUser = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found'
                ], 404);
            }

            // Get the most recent active membership (for premium status)
            $membership = Membership::where('user_id', $user->id)
                ->where('status', 'approved')
                ->where('end_date', '>', Carbon::now())
                ->orderBy('created_at', 'desc')
                ->first();

            // Get privacy settings with defaults
            $privacySettings = $user->privacy_settings ?? [
                'bio' => 'public',
                'gender' => 'public',
                'birthday' => 'public', 
                'address' => 'private'
            ];

            // Build public profile respecting privacy settings
            $publicProfile = [
                'id' => $user->id,
                'name' => $user->name,
                'level' => $user->level,
                'stars' => $user->stars,
                'consumable_minutes' => $user->consumable_minutes ?? 0,
                'is_premium' => $membership ? true : false,
                'profile_image' => $user->profile_image,
                'role' => $user->role,
                'member_since' => $user->created_at,
            ];

            // Add bio if public or if viewing own profile
            if (($privacySettings['bio'] ?? 'public') === 'public' || ($currentUser && $currentUser->id === $user->id)) {
                $publicProfile['bio'] = $user->bio;
            }

            // Add gender if public or if viewing own profile
            if (($privacySettings['gender'] ?? 'public') === 'public' || ($currentUser && $currentUser->id === $user->id)) {
                $publicProfile['gender'] = $user->gender;
            }

            // Add birthday/age if public or if viewing own profile
            if (($privacySettings['birthday'] ?? 'public') === 'public' || ($currentUser && $currentUser->id === $user->id)) {
                $publicProfile['birthday'] = $user->birthday;
                if ($user->birthday) {
                    $publicProfile['age'] = $this->calculateAge($user->birthday);
                }
            }

            // Add address if public or if viewing own profile
            if (($privacySettings['address'] ?? 'private') === 'public' || ($currentUser && $currentUser->id === $user->id)) {
                $publicProfile['address'] = $user->address;
            }

            return response()->json([
                'success' => true,
                'user' => $publicProfile,
                'membership' => $membership ? [
                    'type' => $membership->type,
                    'status' => $membership->status,
                    'start_date' => $membership->start_date,
                    'end_date' => $membership->end_date,
                ] : null
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user profile',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    public function getNotifications(Request $request)
{
    $user = $request->user();

    // Trades
    $trades = \App\Models\Trade::where('sender_id', $user->id)
        ->orWhere('receiver_id', $user->id)
        ->where('status', 'pending')
        ->get();

    $tradeRequestsCount = $trades->where('receiver_id', $user->id)->count();
    $tradeSentCount = $trades->where('sender_id', $user->id)->count();

    // Bets
    $incomingBets = \App\Models\Bet::where('opponent_id', $user->id)
        ->where('status', 'pending')
        ->get();

    $myBets = \App\Models\Bet::where('creator_id', $user->id)
        ->where('status', 'pending')
        ->get();

    $refereeBets = \App\Models\Bet::where('referee_id', $user->id)
        ->where('status', 'ongoing')
        ->get();

    return response()->json([
        'success' => true,
        'trade_requests_count' => $tradeRequestsCount,
        'trade_sent_count' => $tradeSentCount,
        'bet_requests_count' => $incomingBets->count(),
        'bets_sent_count' => $myBets->count(),
        'referee_requests_count' => $refereeBets->count(),
    ]);
}
}