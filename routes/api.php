<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\BetController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopItemController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\AdminPricingController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\PointShopController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\StaffApprovalController;
use App\Http\Controllers\LoyaltyCardController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\LoungeController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\CoinController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ValidIdController;
use App\Http\Controllers\NetProfitController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes (no authentication needed)
Route::post('/logout', [LoginController::class, 'logout']);
Route::post('/login', [LoginController::class, 'login']);
Route::post('/signup', [UserController::class, 'signUp']);

// Public shop routes
Route::prefix('shops')->group(function () {
  Route::prefix('{shop}')->group(function () {

        // Loyalty Card CRUD
        Route::get('/loyalty-card', [LoyaltyCardController::class, 'show']); 
        Route::post('/loyalty-card', [LoyaltyCardController::class, 'store']); 
        Route::put('/loyalty-card', [LoyaltyCardController::class, 'update']); 
        Route::post('/loyalty-card/toggle', [LoyaltyCardController::class, 'toggle']); 
        Route::post('/loyalty-rewards/{reward}/mark-claimed', [LoyaltyCardController::class, 'markAsClaimed']);
        
        // Loyalty Progress Management
        Route::get('/loyalty-progress', [LoyaltyCardController::class, 'getProgress']); 
        Route::post('/loyalty-progress/{userId}/adjust', [LoyaltyCardController::class, 'adjustProgress']); 
        
        // Loyalty Rewards Management
        Route::post('/loyalty-rewards/{reward}/approve', [LoyaltyCardController::class, 'approveReward']);
        Route::post('/loyalty-rewards/{reward}/reject', [LoyaltyCardController::class, 'rejectReward']);
        
        // Customer Loyalty Routes (for customers viewing shops)
        Route::get('/loyalty-status', [LoyaltyCardController::class, 'getCustomerProgress']); 
        Route::post('/loyalty-claim', [LoyaltyCardController::class, 'claimReward']); 
    });

    
    Route::get('/', [ShopController::class, 'index']); // List all shops
    Route::get('/{shop}', [ShopController::class, 'show']); // View specific shop with items
    Route::get('/{shop}/reviews', [ShopController::class, 'getReviews']); // View reviews
    
});

// Public: registration fee and bonus shown on the signup page
Route::get('/registration-info', [RegistrationController::class, 'info']);

// Public gallery routes
Route::get('/gallery', [GalleryController::class, 'index']); // Public access
Route::get('/gallery/{id}', [GalleryController::class, 'show']); // Get specific image

// AUTHENTICATED ROUTES
Route::middleware('auth:sanctum')->group(function () {

    Route::get('/user/loyalty-progress', [LoyaltyCardController::class, 'getUserLoyaltyProgress']);

    
    // Current user route (for getting basic user info)
    Route::get('/user', [UserController::class, 'getCurrentUser']);

    // Coins wheel — members spin with their own spin credits
    Route::get('/coins/my-wheel', [CoinController::class, 'myWheel']);
    Route::post('/coins/spin', [CoinController::class, 'memberSpin'])->middleware('throttle:30,1');
    
    // User profile routes
    Route::prefix('user')->group(function () {
        Route::get('/profile', [UserController::class, 'getProfile']); // Get full profile with membership
        Route::put('/profile', [UserController::class, 'updateProfile']); // Update profile (including new fields)
        Route::post('/upload-profile-image', [UserController::class, 'uploadProfileImage']);
        Route::get('/stats', [UserController::class, 'getUserStats']); // Get user statistics with age
        Route::get('/memberships', [UserController::class, 'getMembershipHistory']);
        Route::post('/memberships', [UserController::class, 'createMembership']);
        Route::get('/valid-id', [ValidIdController::class, 'mine']); // the logged-in user's OWN valid ID (private)
    });

    // Users routes (for searching/listing)
    Route::prefix('users')->group(function () {
        Route::get('/search', [UserController::class, 'searchUsers']);
        Route::get('/', [UserController::class, 'getLeaderboard']); // Use controller method instead of closure
        Route::get('/{userId}/profile', [UserController::class, 'getPublicProfile']); // NEW: View other users' profiles
    });

    // Leaderboard routes
    Route::prefix('leaderboard')->group(function () {
        Route::get('/', [LeaderboardController::class, 'index']);
        Route::post('/new-season', [LeaderboardController::class, 'newSeason']);
        Route::get('/current-season', [LeaderboardController::class, 'getCurrentSeason']);
    });

    // Trade routes
    Route::prefix('trades')->group(function () {
        Route::get('/', [TradeController::class, 'index']);
        Route::post('/', [TradeController::class, 'store']);
        Route::patch('/{id}', [TradeController::class, 'update']);
        Route::delete('/{id}', [TradeController::class, 'destroy']);
        Route::get('/stats', [TradeController::class, 'getStats']);
    });

    // Bet routes
    Route::prefix('bets')->group(function () {
        Route::get('/', [BetController::class, 'index']);
        Route::post('/', [BetController::class, 'store']);
        Route::post('/{bet}/accept', [BetController::class, 'accept']);
        Route::post('/{bet}/reject', [BetController::class, 'reject']);
        Route::post('/{bet}/cancel', [BetController::class, 'cancel']);
        Route::post('/{bet}/declare-winner', [BetController::class, 'declareWinner']);
    });

    // Shop interactions (authenticated users)
    Route::prefix('shops/{shop}')->group(function () {
        Route::post('/follow', [ShopController::class, 'toggleFollow']);
        Route::post('/reviews', [ShopController::class, 'addReview']);
    });
    
    // Shop Owner Routes (Authorization handled in controllers)
    Route::prefix('shops')->group(function () {
        Route::post('/', [ShopController::class, 'create']); // Create new shop
        Route::post('/{shop}', [ShopController::class, 'update']); // Update shop (POST for file uploads)
        Route::put('/{shop}', [ShopController::class, 'update']); // Update shop (PUT for form data)
        Route::get('/dashboard/my-shop', [ShopController::class, 'dashboard']); // Shop owner dashboard
        
        // Shop Items Management (Shop Owner)
        Route::prefix('{shop}/items')->group(function () {
            Route::get('/', [ShopItemController::class, 'shopItems']); // Get all items for shop
            Route::post('/', [ShopItemController::class, 'store']); // Create new item

            // Order Management (must come BEFORE the /{shopItem} wildcards)
            Route::get('/purchases', [ShopItemController::class, 'orderHistory']); // full history: ?status=&page=
            Route::get('/purchases/pending', [ShopItemController::class, 'getPendingPurchases']);
            Route::post('/purchases/{purchase}/approve', [ShopItemController::class, 'approvePurchase']);
            Route::post('/purchases/{purchase}/reject', [ShopItemController::class, 'rejectPurchase']);
            Route::post('/walk-in-order', [ShopItemController::class, 'walkInOrder']);
            Route::get('/sales-report', [ShopItemController::class, 'salesReport']);
            Route::get('/sales-stats', [ShopItemController::class, 'salesStats']);
            Route::get('/stock-history', [ShopItemController::class, 'stockHistory']);
            Route::get('/payouts', [PayoutController::class, 'show']); // Balance + history (owner or admin)

            // Stock adjustment (restock / dispose) — two-segment path, safe before bare wildcards
            Route::post('/{shopItem}/adjust-stock', [ShopItemController::class, 'adjustStock']);

            // Wildcard item routes LAST so literal paths above win
            Route::post('/{shopItem}', [ShopItemController::class, 'update']); // Update item (POST for file uploads)
            Route::put('/{shopItem}', [ShopItemController::class, 'update']); // Update item (PUT for form data)
            Route::delete('/{shopItem}', [ShopItemController::class, 'destroy']); // Delete item
        });
    });
    
    // Shop Item Routes (for purchasing)
    Route::prefix('shop-items')->group(function () {
        Route::post('/{item}/purchase', [ShopItemController::class, 'purchase']);
    });
    
    // User Purchase History
    Route::get('/my-purchases', [ShopItemController::class, 'getPurchases']);
    Route::post('/my-purchases/{purchase}/cancel', [ShopItemController::class, 'cancelPurchase'])->whereNumber('purchase'); // own pending Coins order
    
    // Admin-only gallery routes
    Route::prefix('gallery')->group(function () {
        Route::post('/', [GalleryController::class, 'store']);
        Route::put('/{id}', [GalleryController::class, 'update']);
        Route::patch('/{id}', [GalleryController::class, 'update']);
        Route::delete('/{id}', [GalleryController::class, 'destroy']);
        Route::post('/upload', [GalleryController::class, 'uploadImage']);
        Route::post('/reorder', [GalleryController::class, 'reorder']);
    });
    
    // Admin Routes
    Route::middleware(['admin'])->prefix('admin')->group(function () {
        
    // User approval management
  Route::get('/users', [AdminUserController::class, 'index']);
    Route::get('/users/pending-count', [AdminUserController::class, 'pendingCount']); // menu badge (before the {user} wildcard)
    Route::get('/users/{user}', [AdminUserController::class, 'show']);
    Route::get('/users/{user}/valid-id', [ValidIdController::class, 'adminShow']); // private file, admin only
    Route::post('/users/{user}/approve', [AdminUserController::class, 'approve']);
    Route::post('/users/{user}/revoke', [AdminUserController::class, 'revoke']);
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);
Route::post('/users/{user}/update-role', [AdminUserController::class, 'updateRole']);
Route::post('/users/{user}/change-password', [AdminUserController::class, 'changePassword']);
    
    // Registration fee (admin only)
    Route::get('/registrations', [RegistrationController::class, 'index']); // payment records: ?search&from&to&page
    Route::get('/registrations/settings', [RegistrationController::class, 'settings']);
    Route::put('/registrations/settings', [RegistrationController::class, 'updateSettings']);
    Route::post('/registrations/{id}/approve', [RegistrationController::class, 'approve'])->whereNumber('id');

        // Shop Management
  Route::get('/shops', [ShopController::class, 'adminIndex']); // All shops (including inactive)
    Route::post('/shops/{shop}/verify', [ShopController::class, 'toggleVerification']);
    Route::post('/shops/{shop}/toggle-active', [ShopController::class, 'toggleActive']);
    Route::post('/shops/{shop}/discounts', [ShopController::class, 'updateDiscounts']); // Admin sets discount %
    Route::post('/shops/{shop}/payout', [PayoutController::class, 'claim']); // Admin marks a payout as paid
    
    // Admin Point Shop Management Routes
    Route::put('/shop-items/{item}/point-shop-status', [AdminPricingController::class, 'updatePointShopStatus']); // Update single item point shop status
    Route::put('/shop-items/bulk-point-shop', [AdminPricingController::class, 'bulkUpdatePointShopStatus']); // Bulk update point shop status
    
    // Global Purchase Management
    Route::get('/purchases/pending', [ShopItemController::class, 'getAllPendingPurchases']);
    Route::post('/purchases/{purchase}/approve', [ShopItemController::class, 'approvePurchase']);
    Route::post('/purchases/{purchase}/reject', [ShopItemController::class, 'rejectPurchase']);
    
    // Admin Point Pricing Management
    Route::get('/shop-items', [AdminPricingController::class, 'getAllShopItems']); // Get all items for pricing
    Route::get('/shops/dropdown', [AdminPricingController::class, 'getAllShops']); // Get all shops for filter dropdown  
    Route::put('/shop-items/{item}/price', [AdminPricingController::class, 'updateItemPrice']); // Update single item price
    Route::put('/shop-items/bulk-price', [AdminPricingController::class, 'bulkUpdatePrices']); // Bulk update prices

    // *** ADD THESE MISSING ROUTES FOR POINT ORDERS ***
    Route::get('/point-orders', [AdminPricingController::class, 'getPointOrders']); // Get all point orders
    Route::post('/point-orders/{id}/approve', [AdminPricingController::class, 'approvePointOrder']); // Approve point order
    Route::post('/point-orders/{id}/reject', [AdminPricingController::class, 'rejectPointOrder']); // Reject point order

    // Point shop statistics
Route::get('/point-shop/statistics', [AdminPricingController::class, 'getPointShopStatistics']);

    // Membership management
    Route::get('/memberships', [MembershipController::class, 'adminIndex']);
    Route::get('/memberships/pending', [MembershipController::class, 'pendingApplications']);
    Route::get('/memberships/active', [MembershipController::class, 'activeMemberships']);
    Route::get('/memberships/history', [MembershipController::class, 'history']);
    Route::post('/memberships/{id}/approve', [MembershipController::class, 'approve']);
    Route::post('/memberships/{id}/reject', [MembershipController::class, 'reject']);
    Route::post('/memberships/{id}/amount', [MembershipController::class, 'updateAmount'])->whereNumber('id'); // correct amount paid
    Route::post('/memberships/gift', [MembershipController::class, 'gift']);

    // Coins wheel — admin settings (members spin for themselves)
    Route::get('/coins/settings', [CoinController::class, 'settings']);
    Route::post('/coins/toggle', [CoinController::class, 'toggle']);
    Route::put('/coins/prizes', [CoinController::class, 'updatePrizes']);
    Route::get('/coins/search', [CoinController::class, 'search']);
    Route::post('/coins/grant', [CoinController::class, 'grant']);
    Route::get('/coins/history', [CoinController::class, 'history']);
    Route::get('/coins/top-holders', [CoinController::class, 'topHolders']); // Top Coin Holders, ?page=N
    Route::get('/coins/member/{user}', [CoinController::class, 'member']); // wildcard last

    // Expenses (admin only). Literal routes first, then {id} routes (numbers only).
    // Net profit report (admin only): ?from&to (Manila days, empty = all time)
    Route::get('/reports/net-profit', [NetProfitController::class, 'show']);
    Route::get('/reports/registrations', [RegistrationController::class, 'report']); // ?from&to

    Route::get('/expenses/categories', [ExpenseController::class, 'categories']);
    Route::post('/expenses/categories', [ExpenseController::class, 'storeCategory']);
    Route::put('/expenses/categories/{id}', [ExpenseController::class, 'updateCategory'])->whereNumber('id');
    Route::post('/expenses/categories/{id}/toggle', [ExpenseController::class, 'toggleCategory'])->whereNumber('id');
    Route::delete('/expenses/categories/{id}', [ExpenseController::class, 'destroyCategory'])->whereNumber('id');
    Route::get('/expenses', [ExpenseController::class, 'index']);   // ?from&to&category_id&search&page
    Route::get('/expenses/summary', [ExpenseController::class, 'summary']); // fixed-period cards
    Route::get('/expenses/due-this-month', [ExpenseController::class, 'dueThisMonth']); // template status
    Route::get('/expenses/templates', [ExpenseController::class, 'templates']);
    Route::post('/expenses/templates', [ExpenseController::class, 'storeTemplate']);
    Route::put('/expenses/templates/{id}', [ExpenseController::class, 'updateTemplate'])->whereNumber('id');
    Route::post('/expenses/templates/{id}/toggle', [ExpenseController::class, 'toggleTemplate'])->whereNumber('id');
    Route::delete('/expenses/templates/{id}', [ExpenseController::class, 'destroyTemplate'])->whereNumber('id');
    Route::post('/expenses', [ExpenseController::class, 'store']);
    Route::get('/expenses/{id}/receipt', [ExpenseController::class, 'receipt'])->whereNumber('id'); // private photo
    Route::post('/expenses/{id}', [ExpenseController::class, 'update'])->whereNumber('id'); // POST: file uploads
    Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])->whereNumber('id');

    // Lounge pricing (admin only)
    Route::get('/lounge/pricing', [LoungeController::class, 'getPricing']);
    Route::put('/lounge/pricing', [LoungeController::class, 'updatePricing']);
    });

    // Lounge routes (admin + staff)
    Route::get('/lounge/my-stats', [LoungeController::class, 'myStats']);
Route::get('/lounge/my-session', [LoungeController::class, 'myActiveSession']);

    Route::middleware(['staff_or_admin'])->prefix('lounge')->group(function () {
        Route::post('/check-in', [LoungeController::class, 'checkIn']);
        Route::post('/reserve-receipt', [LoungeController::class, 'reserveReceiptNumber']);
        Route::get('/active-sessions', [LoungeController::class, 'activeSessions']);
        Route::post('/check-out/{id}', [LoungeController::class, 'checkOut']);
        Route::get('/session-history', [LoungeController::class, 'sessionHistory']);
        Route::post('/assign-group/{id}', [LoungeController::class, 'assignGroup']);
        Route::post('/rfid/lookup', [LoungeController::class, 'rfidLookup']);
        Route::post('/rfid/link', [LoungeController::class, 'rfidLink']);
        Route::post('/scan/lookup', [LoungeController::class, 'scanLookup']); // RFID card or member QR, auto-detected
        Route::get('/consumable/search', [LoungeController::class, 'searchLevel1Users']);
        Route::post('/consumable/buy', [LoungeController::class, 'buyConsumableTime']);
        Route::post('/consumable/overwrite', [LoungeController::class, 'overwriteConsumableBalance'])->middleware('admin'); // staff: no
        Route::get('/consumable/history', [LoungeController::class, 'consumableHistory']);
        Route::get('/consumable/balances', [LoungeController::class, 'consumableBalances']);
        Route::get('/consumable/top-spenders', [LoungeController::class, 'consumableTopSpenders'])->middleware('admin'); // staff: no
        // Counter: approve new signups (no revoke/delete/waive) and today's own money
        Route::get('/approvals', [StaffApprovalController::class, 'index']);
        Route::get('/approvals/count', [StaffApprovalController::class, 'count']);
        Route::get('/approvals/{user}/valid-id', [StaffApprovalController::class, 'validId'])->whereNumber('user');
        Route::post('/approvals/{user}/approve', [StaffApprovalController::class, 'approve'])->whereNumber('user');
        Route::get('/my-cash-today', [StaffApprovalController::class, 'myCashToday']);
        // Kiosk screens (/lounge/display): staff pair a screen; only the admin un-pairs all
        Route::post('/kiosk/pair', [LoungeController::class, 'kioskPair']);
        Route::post('/kiosk/revoke-all', [LoungeController::class, 'kioskRevokeAll'])->middleware('admin');
    });

    // The only lounge route a paired kiosk screen may use (plus staff/admin).
    Route::middleware(['kiosk_or_staff'])->prefix('lounge')->group(function () {
        Route::post('/scan', [LoungeController::class, 'scan']); // THE time in/out decision
    });
});
Route::prefix('point-shop')->group(function () {
    Route::get('/', [PointShopController::class, 'index']); // List all point shop items
});

// Point Shop Purchase Routes (Authenticated users)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/push-token', function (\Illuminate\Http\Request $request) {
        $request->user()->update(['push_token' => $request->token]);
        return response()->json(['success' => true]);
    });
    // Point Shop Purchases
    Route::prefix('point-shop')->group(function () {
        Route::post('/{item}/purchase', [PointShopController::class, 'purchase']); // Purchase point shop item
    });
    Route::get('/notifications', [UserController::class, 'getNotifications']);
    Route::get('/my-shop/notifications', [ShopController::class, 'getShopNotifications']);
    
    // Update existing purchases route to support shop filtering
    Route::get('/my-purchases', [ShopItemController::class, 'getPurchases']); // This route already exists, just needs updating

    // Admin Routes for Point Shop Management
    Route::middleware(['admin'])->prefix('admin/point-shop')->group(function () {
        Route::get('/items', [PointShopController::class, 'adminIndex']); // Admin view all items
        Route::post('/items', [PointShopController::class, 'store']); // Create point shop item
        Route::put('/items/{item}', [PointShopController::class, 'update']); // Update point shop item
        Route::delete('/items/{item}', [PointShopController::class, 'destroy']); // Delete point shop item
        Route::post('/items/{item}/toggle-active', [PointShopController::class, 'toggleActive']); // Toggle point shop availability
        
        // Bulk operations
        Route::put('/items/bulk-toggle', [PointShopController::class, 'bulkTogglePointShop']); // Bulk toggle point shop availability
    });
});


    


