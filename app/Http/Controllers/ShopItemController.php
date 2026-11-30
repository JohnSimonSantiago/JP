<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\ShopItem;
use App\Models\Purchase;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ShopItemController extends Controller
{
    public function purchase(Request $request, ShopItem $item)
    {
        $request->validate([
            'quantity' => 'integer|min:1|max:10'
        ]);

        $user = Auth::user();
        $quantity = $request->get('quantity', 1);

        $blockReason = $item->getPurchaseBlockReason($user, $quantity);
        if ($blockReason) {
            return response()->json([
                'success' => false,
                'message' => $blockReason
            ], 400);
        }

        // Default: no discount (point shop items, or shops with no discount set)
        $discount = [
            'list_price'            => 0,
            'admin_discount_amount' => 0,
            'store_discount_amount' => 0,
            'customer_pays'         => 0,
            'shop_claim_amount'     => 0,
        ];

        if ($item->isPointShopItem()) {
            $totalCost = $item->price * $quantity;
            $pricePerItem = $item->price;
            $currencyType = 'points';
            $balanceField = 'points';
        } else {
            // Shop item, paid with Level Lounge cash balance -> discount applies
            $item->loadMissing('shop');
            $discount = $item->shop
                ? $item->shop->calculateDiscount($item->cash_price)
                : $discount;

            $pricePerItem = $discount['customer_pays'] > 0 || $item->shop
                ? $discount['customer_pays']
                : $item->cash_price;

            $totalCost = $pricePerItem * $quantity;
            $currencyType = 'cash';
            $balanceField = 'cash';
        }

        try {
            DB::transaction(function () use ($user, $item, $quantity, $totalCost, $pricePerItem, $currencyType, $balanceField, $discount) {
                $user->decrement($balanceField, $totalCost);

                Purchase::create([
                    'user_id' => $user->id,
                    'shop_item_id' => $item->id,
                    'shop_id' => $item->shop_id,
                    'price_paid' => $pricePerItem,
                    'currency_type' => $currencyType,
                    'quantity' => $quantity,
                    'status' => 'pending',
                    // Frozen "receipt" numbers (per unit) — only meaningful for cash shop items
                    'list_price'            => $discount['list_price'],
                    'admin_discount_amount' => $discount['admin_discount_amount'],
                    'store_discount_amount' => $discount['store_discount_amount'],
                    'shop_claim_amount'     => $discount['shop_claim_amount'],
                    'payout_status'         => 'unremitted',
                ]);
            });

            // Notify shop owner
            $item->load('shop.owner');
            $shopOwner = $item->shop->owner ?? null;
            $this->notifyQuietly(
                $shopOwner,
                'New Order Received',
                $user->name . ' placed an order for ' . $item->name . '.'
            );

            $user->refresh();
            $newBalance = $user->{$balanceField};

            return response()->json([
                'success' => true,
                'message' => $item->isPointShopItem()
                    ? 'Purchase submitted! Your order is pending approval.'
                    : 'Purchase submitted! Your order is pending approval from the shop owner.',
                'new_balance' => $newBalance,
                'currency_type' => $currencyType
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase failed. Please try again.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getPurchases(Request $request)
    {
        try {
            $perPage = min($request->get('per_page', 20), 100);
            $shopId = $request->get('shop_id');
            $status = $request->get('status');

            $query = Purchase::forUser(Auth::id())
                ->with(['shopItem:id,name,description,image', 'shop:id,name'])
                ->orderBy('created_at', 'desc');

            if ($shopId) {
                $query->where('shop_id', $shopId);
            }

            if ($status) {
                $query->where('status', $status);
            }

            $purchases = $query->paginate($perPage);

            $purchases->getCollection()->transform(function ($purchase) {
                if ($purchase->shopItem && $purchase->shopItem->image) {
                    $purchase->shopItem->image_url = Storage::url($purchase->shopItem->image);
                }
                return $purchase;
            });

            return response()->json([
                'success' => true,
                'purchases' => $purchases
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load purchase history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $shopId = $request->route('shop');
            if (is_object($shopId)) {
                $shopId = $shopId->id;
            }

            $shop = Shop::findOrFail($shopId);
            $user = Auth::user();

            if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            $rules = [
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
                'stock' => 'nullable|integer|min:0',
                'unlimited_stock' => 'boolean',
                'cost_price' => 'nullable|numeric|min:0',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            ];

            if ($user->isAdmin()) {
                $rules['price'] = 'nullable|integer|min:0';
                $rules['cash_price'] = 'nullable|numeric|min:0';
            } else {
                $rules['cash_price'] = 'required|numeric|min:0.01';
            }

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->except(['image', 'unlimited_stock']);
            $data['shop_id'] = $shop->id;
            $data['is_active'] = $request->get('is_active', true);

            if ($user->isAdmin()) {
                $data['price'] = $request->get('price', 0);
                $data['cash_price'] = $request->get('cash_price', 0);

                if (($data['price'] <= 0) && ($data['cash_price'] <= 0)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'At least one price (points or ₱) must be greater than 0'
                    ], 422);
                }
            } else {
                $data['price'] = 0;
                $data['cash_price'] = $request->get('cash_price');
            }

            $unlimitedStock = filter_var($request->get('unlimited_stock', false), FILTER_VALIDATE_BOOLEAN);
            $data['stock'] = $unlimitedStock ? null : (int) $request->get('stock', 0);

            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store('shop-items', 'public');
                $data['image'] = $imagePath;
            }

            $item = ShopItem::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Item created successfully',
                'item' => $item->fresh()
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request)
    {
        try {
            $shopId = $request->route('shop');
            $itemId = $request->route('shopItem');

            if (is_object($shopId)) {
                $shopId = $shopId->id;
            }
            if (is_object($itemId)) {
                $itemId = $itemId->id;
            }

            $shop = Shop::findOrFail($shopId);
            $item = $shop->items()->findOrFail($itemId);
            $user = Auth::user();

            if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            $rules = [
                'name' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
                'stock' => 'nullable|integer|min:0',
                'unlimited_stock' => 'boolean',
                'cost_price' => 'nullable|numeric|min:0',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            ];

            if ($user->isAdmin()) {
                $rules['price'] = 'nullable|integer|min:0';
                $rules['cash_price'] = 'nullable|numeric|min:0';
            } else {
                $rules['cash_price'] = 'sometimes|required|numeric|min:0.01';
            }

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->except(['image', 'unlimited_stock']);

            if ($user->isAdmin()) {
                if ($request->has('price')) {
                    $data['price'] = $request->get('price', 0);
                }
                if ($request->has('cash_price')) {
                    $data['cash_price'] = $request->get('cash_price', 0);
                }

                $newPrice = $request->has('price') ? $data['price'] : $item->price;
                $newCashPrice = $request->has('cash_price') ? $data['cash_price'] : $item->cash_price;

                if ($newPrice <= 0 && $newCashPrice <= 0) {
                    return response()->json([
                        'success' => false,
                        'message' => 'At least one price (points or ₱) must be greater than 0'
                    ], 422);
                }
            } else {
                if ($request->has('cash_price')) {
                    $data['cash_price'] = $request->get('cash_price');
                }
                unset($data['price']);
            }

            if ($request->has('unlimited_stock')) {
                $unlimitedStock = filter_var($request->get('unlimited_stock'), FILTER_VALIDATE_BOOLEAN);
                $data['stock'] = $unlimitedStock ? null : (int) $request->get('stock', $item->stock ?? 0);
            }

            if ($request->hasFile('image')) {
                if ($item->image) {
                    Storage::disk('public')->delete($item->image);
                }
                $imagePath = $request->file('image')->store('shop-items', 'public');
                $data['image'] = $imagePath;
            }

            $item->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Item updated successfully',
                'item' => $item->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request)
    {
        try {
            $shopId = $request->route('shop');
            $itemId = $request->route('shopItem');

            if (is_object($shopId)) {
                $shopId = $shopId->id;
            }
            if (is_object($itemId)) {
                $itemId = $itemId->id;
            }

            $shop = Shop::findOrFail($shopId);
            $item = $shop->items()->findOrFail($itemId);

            if (!$shop->canBeEditedBy(Auth::user())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            if ($item->image) {
                Storage::disk('public')->delete($item->image);
            }

            $item->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete item',
                'error' => $e->getMessage(),
                'debug' => [
                    'shop_route' => $request->route('shop'),
                    'item_route' => $request->route('shopItem'),
                    'error_line' => $e->getLine()
                ]
            ], 500);
        }
    }

    public function shopItems(Request $request)
    {
        try {
            $shopId = $request->route('shop');

            if (is_object($shopId)) {
                $shopId = $shopId->id;
            }

            $shop = Shop::findOrFail($shopId);

            if (!$shop->canBeEditedBy(Auth::user())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            $items = $shop->items()
                ->withCount(['purchases' => function ($query) {
                    $query->where('status', 'completed');
                }])
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($item) {
                    $item->stock_status = $this->getItemStockStatus($item);
                    $item->is_unlimited_stock = $item->stock === null;
                    return $item;
                });

            return response()->json([
                'success' => true,
                'items' => $items
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load items',
                'error' => $e->getMessage(),
                'debug' => [
                    'shop_route' => $request->route('shop'),
                    'error_line' => $e->getLine()
                ]
            ], 500);
        }
    }

    public function adjustStock(Request $request, Shop $shop, ShopItem $shopItem)
    {
        $user = Auth::user();

        if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'quantity' => 'required|integer|not_in:0', // + to add, - to dispose
            'reason'   => 'required|in:restock,dispose',
        ]);

        // Can't adjust an unlimited-stock item
        if ($shopItem->stock === null) {
            return response()->json([
                'success' => false,
                'message' => 'This item has unlimited stock and cannot be adjusted.'
            ], 400);
        }

        $newStock = $shopItem->stock + $request->quantity;

        if ($newStock < 0) {
            return response()->json([
                'success' => false,
                'message' => "Cannot reduce below zero. Current stock: {$shopItem->stock}."
            ], 400);
        }

        try {
            DB::transaction(function () use ($request, $shop, $shopItem, $user, $newStock) {
                $shopItem->update(['stock' => $newStock]);

                \App\Models\StockAdjustment::create([
                    'shop_id'      => $shop->id,
                    'shop_item_id' => $shopItem->id,
                    'user_id'      => $user->id,
                    'quantity'     => $request->quantity,
                    'reason'       => $request->reason,
                    'stock_after'  => $newStock,
                ]);
            });

            return response()->json([
                'success'   => true,
                'message'   => 'Stock updated',
                'new_stock' => $newStock,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to adjust stock: ' . $e->getMessage()
            ], 500);
        }
    }

    public function stockHistory(Request $request, Shop $shop)
    {
        $user = Auth::user();

        if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $perPage = min($request->get('per_page', 20), 100);
        $from = $request->get('from'); // "YYYY-MM-DD" or null (all time)
        $to   = $request->get('to');

        $query = \App\Models\StockAdjustment::where('shop_id', $shop->id)
            ->with(['shopItem:id,name,image', 'user:id,name'])
            ->orderBy('created_at', 'desc');

        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        $adjustments = $query->paginate($perPage);

        $adjustments->getCollection()->transform(function ($adj) {
            if ($adj->shopItem && $adj->shopItem->image) {
                $adj->shopItem->image_url = \Storage::url($adj->shopItem->image);
            }
            return $adj;
        });

        return response()->json([
            'success'     => true,
            'adjustments' => $adjustments,
        ]);
    }

    private function getItemStockStatus($item)
    {
        if ($item->stock === null) {
            return 'unlimited';
        } elseif ($item->stock === 0) {
            return 'out_of_stock';
        } elseif ($item->stock <= 5) {
            return 'low_stock';
        } else {
            return 'in_stock';
        }
    }

    // Full order history for a shop (owner or admin), newest first, 20 per page.
    //   ?status=all (default) | pending | completed (approved) | rejected | cancelled  &page=
    // Also returns how many orders each status has, for the filter chips.
    public function orderHistory(Request $request, Shop $shop)
    {
        if (!$shop->canBeEditedBy(Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate(['status' => 'nullable|in:all,pending,completed,rejected,cancelled']);
        $status = $request->query('status', 'all');

        $query = $shop->purchases()
            ->with(['user:id,name,profile_image', 'shopItem:id,name,image'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        $page = $query->paginate(20);

        $counts = $shop->purchases()
            ->selectRaw('status, COUNT(*) AS n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return response()->json([
            'success'    => true,
            'orders'     => $page->items(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
            'counts'     => [
                'all'       => (int) $counts->sum(),
                'pending'   => (int) ($counts['pending'] ?? 0),
                'completed' => (int) ($counts['completed'] ?? 0),
                'rejected'  => (int) ($counts['rejected'] ?? 0),
                'cancelled' => (int) ($counts['cancelled'] ?? 0),
            ],
        ]);
    }

    public function getPendingPurchases(Shop $shop)
    {
        if (!$shop->canBeEditedBy(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        try {
            $pendingPurchases = $shop->purchases()
                ->pending()
                ->with(['user:id,name,profile_image', 'shopItem:id,name,stock'])
                ->orderBy('created_at', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'purchases' => $pendingPurchases
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load pending purchases',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function approvePurchase($shopId, $purchaseId)
    {
        try {
            $shop = Shop::findOrFail($shopId);
            $purchase = $shop->purchases()->with('user')->findOrFail($purchaseId);

            $user = Auth::user();

            if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            // Lock the order and re-check: the buyer may be cancelling at the same moment
            $blocked = DB::transaction(function () use (&$purchase) {
                $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
                if ($purchase->status !== 'pending') {
                    return $this->alreadyProcessedMessage($purchase);
                }

                $shopItem = $purchase->shopItem;

                if ($shopItem->stock !== null) {
                    if ($shopItem->stock < $purchase->quantity) {
                        throw new \Exception('Insufficient stock available. Current stock: ' . $shopItem->stock . ', requested: ' . $purchase->quantity);
                    }
                    $shopItem->decrement('stock', $purchase->quantity);
                }

                $purchase->update(['status' => 'completed']);

                \App\Http\Controllers\LoyaltyCardController::updateLoyaltyOnPurchaseApproval($purchase);

                return null;
            });

            if ($blocked) {
                return response()->json(['success' => false, 'message' => $blocked], 400);
            }

            $this->notifyQuietly(
                $purchase->user,
                'Order Approved ✅',
                'Your order has been approved! Head to the shop to claim it.'
            );

            return response()->json([
                'success' => true,
                'message' => 'Purchase approved successfully and stock updated'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve purchase: ' . $e->getMessage()
            ], 500);
        }
    }

    public function rejectPurchase($shopId, $purchaseId, Request $request)
    {
        try {
            $shop = Shop::findOrFail($shopId);
            $purchase = $shop->purchases()->with(['shopItem', 'user'])->findOrFail($purchaseId);

            $user = Auth::user();

            if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            // Lock the order and re-check, so it can't be refunded twice
            $blocked = DB::transaction(function () use (&$purchase, $request) {
                $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
                if ($purchase->status !== 'pending') {
                    return $this->alreadyProcessedMessage($purchase);
                }

                $customer = $purchase->user;
                $refundAmount = $purchase->price_paid * $purchase->quantity;

                if ($purchase->currency_type === 'cash') {
                    $customer->increment('cash', $refundAmount);
                } else {
                    $customer->increment('points', $refundAmount);
                }

                $updateData = ['status' => 'rejected'];
                if ($request->has('reason')) {
                    $updateData['rejection_reason'] = $request->input('reason');
                }

                $purchase->update($updateData);

                return null;
            });

            if ($blocked) {
                return response()->json(['success' => false, 'message' => $blocked], 400);
            }

            // Wallet ("Coins") refunds say how many Coins came back; points refunds keep the old text
            $refundText = 'Your order was rejected and your payment has been refunded.';
            if ($purchase->currency_type === 'cash') {
                $refundedText = $this->coinsText($purchase->price_paid * $purchase->quantity);
                $refundText = "Your order was rejected and your {$refundedText} Coins have been refunded.";
            }

            $this->notifyQuietly(
                $purchase->user,
                'Order Rejected',
                $refundText
            );

            return response()->json([
                'success' => true,
                'message' => 'Purchase rejected and amount refunded successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject purchase: ' . $e->getMessage()
            ], 500);
        }
    }

    // The buyer cancels their own Coins order while it's still pending.
    // Stock is untouched on purpose: it only drops when the shop approves.
    public function cancelPurchase($purchaseId)
    {
        $user = Auth::user();

        try {
            $result = DB::transaction(function () use ($purchaseId, $user) {
                $purchase = Purchase::forUser($user->id)->lockForUpdate()->find($purchaseId);

                if (!$purchase) {
                    return ['error' => 'Order not found.', 'code' => 404];
                }
                if (!$purchase->isCoinsShopOrder()) {
                    return ['error' => "This order can't be cancelled here.", 'code' => 400];
                }
                if (!$purchase->canBeCancelled()) {
                    return ['error' => [
                        'cancelled' => 'This order is already cancelled.',
                        'rejected'  => 'This order was already rejected and refunded.',
                    ][$purchase->status] ?? "This order is already being prepared and can't be cancelled.", 'code' => 400];
                }

                // Exactly what purchase() deducted: frozen per-unit price (after discounts) x quantity
                $refund = round($purchase->price_paid * $purchase->quantity, 2);
                \App\Models\User::whereKey($user->id)->increment('cash', $refund);

                $purchase->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                return ['purchase' => $purchase, 'refund' => $refund];
            });
        } catch (\Exception $e) {
            \Log::error('Cancel order failed', ['purchase_id' => $purchaseId, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => "Couldn't cancel the order. Please try again."], 500);
        }

        if (isset($result['error'])) {
            return response()->json(['success' => false, 'message' => $result['error']], $result['code']);
        }

        $purchase = $result['purchase']->load(['shopItem:id,name', 'shop.owner']);
        $this->notifyQuietly(
            $purchase->shop?->owner,
            'Order Cancelled',
            $user->name . ' cancelled their order for ' . ($purchase->shopItem?->name ?? 'an item') . '.'
        );

        return response()->json([
            'success'        => true,
            'message'        => 'Order cancelled. Your ' . $this->coinsText($result['refund']) . ' Coins have been refunded.',
            'refunded'       => $result['refund'],
            'new_balance'    => $user->fresh()->cash,
            'status'         => 'cancelled',
            'cancelled_at'   => $purchase->cancelled_at,
        ]);
    }

    private function alreadyProcessedMessage(Purchase $purchase): string
    {
        return $purchase->status === 'cancelled'
            ? 'The customer already cancelled this order.'
            : 'This purchase has already been processed';
    }

    // "1,250" or "78.30"
    private function coinsText($amount): string
    {
        return fmod((float) $amount, 1.0) == 0.0 ? number_format($amount) : number_format($amount, 2);
    }

    // The order is already saved by now: a failed push must not look like a failed order
    private function notifyQuietly($user, string $title, string $body): void
    {
        if (!$user?->push_token) {
            return;
        }

        try {
            PushNotificationService::send($user->push_token, $title, $body);
        } catch (\Throwable $e) {
            \Log::warning('Push notification failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    public function walkInOrder(Request $request, Shop $shop)
    {
        $user = Auth::user();

        if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'items'                => 'required|array|min:1',
            'items.*.shop_item_id' => 'required|exists:shop_items,id',
            'items.*.quantity'     => 'required|integer|min:1',
            'customer_type'        => 'required|in:user,walk_in',
            'walk_in_name'         => 'nullable|string|max:100',
            'user_id'              => 'nullable|required_if:payment_method,balance|exists:users,id', // Coins need a member
            'payment_method'       => 'required|in:balance,cash',
        ]);

        try {
            DB::transaction(function () use ($request, $shop) {
                foreach ($request->items as $orderItem) {
                    $item = ShopItem::findOrFail($orderItem['shop_item_id']);
                    $quantity = $orderItem['quantity'];

                    if ($item->stock !== null && $item->stock < $quantity) {
                        throw new \Exception("Insufficient stock for item: {$item->name}");
                    }

                    if ($item->stock !== null) {
                        $item->decrement('stock', $quantity);
                    }

                    // Paid with a member's Coins: same discounts and shop claim as an online
                    // Coins order (Shop::calculateDiscount), so the owner gets paid out.
                    // Paid in cash: no discounts, no claim; the cash stays with the shop.
                    $coins = $request->payment_method === 'balance';
                    $discount = $coins ? $shop->calculateDiscount($item->cash_price) : null;
                    $pricePerItem = $coins ? $discount['customer_pays'] : $item->cash_price;

                    if ($coins) {
                        $customer = \App\Models\User::lockForUpdate()->findOrFail($request->user_id);
                        $cost = $pricePerItem * $quantity;
                        if ($customer->cash < $cost) {
                            throw new \Exception("Not enough Coins for this member.");
                        }
                        $customer->decrement('cash', $cost);
                    }

                    Purchase::create([
                        'shop_id'        => $shop->id,
                        'shop_item_id'   => $item->id,
                        'user_id'        => $request->user_id ?? null,
                        'customer_type'  => $request->customer_type,
                        'walk_in_name'   => $request->walk_in_name ?? null,
                        'payment_method' => $request->payment_method,
                        'price_paid'     => $pricePerItem,
                        'quantity'       => $quantity,
                        'currency_type'  => 'cash',
                        'status'         => 'completed',
                    ] + ($coins ? [
                        // frozen "receipt" numbers (per unit), like online Coins orders
                        'list_price'            => $discount['list_price'],
                        'admin_discount_amount' => $discount['admin_discount_amount'],
                        'store_discount_amount' => $discount['store_discount_amount'],
                        'shop_claim_amount'     => $discount['shop_claim_amount'],
                        'payout_status'         => 'unremitted',
                    ] : []));
                }
            });

            return response()->json(['success' => true, 'message' => 'Order recorded successfully']);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function salesReport(Request $request, Shop $shop)
    {
        $user = Auth::user();

        if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $month = $request->get('month', now()->month);
        $year  = $request->get('year', now()->year);

        $purchases = Purchase::where('shop_id', $shop->id)
            ->where('status', 'completed')
            ->whereMonth('created_at', $month)
            ->whereYear('created_at', $year)
            ->with(['shopItem:id,name,cost_price', 'user:id,name'])
            ->orderBy('created_at')
            ->get();

        $totalOrders  = $purchases->count();
        $totalRevenue = $purchases->sum(fn($p) => ($p->shop_claim_amount > 0 ? $p->shop_claim_amount : $p->price_paid) * $p->quantity);
        $totalCost    = $purchases->sum(fn($p) => ($p->shopItem->cost_price ?? 0) * $p->quantity);
        $totalProfit  = $totalRevenue - $totalCost;
        $totalMargin  = $totalRevenue > 0 ? round(($totalProfit / $totalRevenue) * 100, 1) : 0;
        $totalItems   = $purchases->sum('quantity');
        $walkInCount  = $purchases->where('customer_type', 'walk_in')->count();
        $memberCount  = $purchases->where('customer_type', 'user')->count();

        $topItems = $purchases
            ->groupBy(fn($p) => $p->shopItem->name ?? 'Unknown')
            ->map(fn($group) => $group->sum('quantity'))
            ->sortDesc()
            ->take(3);

        $monthLabel = \Carbon\Carbon::createFromDate($year, $month, 1)->format('F Y');

        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ["SALES SUMMARY — {$shop->name} — {$monthLabel}"]);
        fputcsv($handle, []);
        fputcsv($handle, ['Total Orders',    $totalOrders]);
        fputcsv($handle, ['Total Revenue',   '₱' . number_format($totalRevenue, 2)]);
        fputcsv($handle, ['Total Cost',      '₱' . number_format($totalCost, 2)]);
        fputcsv($handle, ['Total Profit',    '₱' . number_format($totalProfit, 2)]);
        fputcsv($handle, ['Profit Margin',   $totalMargin . '%']);
        fputcsv($handle, ['Total Items Sold', $totalItems]);
        fputcsv($handle, ['Walk-in Orders',  $walkInCount]);
        fputcsv($handle, ['Member Orders',   $memberCount]);
        fputcsv($handle, []);
        fputcsv($handle, ['Note: items without a cost price set are counted as \u{20B1}0 cost.']);
        fputcsv($handle, []);
        fputcsv($handle, ['TOP 3 ITEMS']);
        foreach ($topItems as $name => $qty) {
            fputcsv($handle, [$name, "{$qty} sold"]);
        }
        fputcsv($handle, []);
        fputcsv($handle, ['--- ORDER DETAILS ---']);
        fputcsv($handle, ['Date', 'Item', 'Quantity', 'Unit Price', 'Unit Cost', 'Total', 'Profit', 'Customer']);
        foreach ($purchases as $p) {
            $unitCost   = $p->shopItem->cost_price ?? 0;
            $rowRevenue = ($p->shop_claim_amount > 0 ? $p->shop_claim_amount : $p->price_paid) * $p->quantity;
            $rowProfit  = $rowRevenue - ($unitCost * $p->quantity);
            fputcsv($handle, [
                $p->created_at->format('Y-m-d H:i'),
                $p->shopItem->name ?? 'N/A',    
                $p->quantity,
                number_format($p->price_paid, 2),
                number_format($unitCost, 2),
                number_format($rowRevenue, 2),
                number_format($rowProfit, 2),
                $p->customer_type === 'walk_in'
                    ? ($p->walk_in_name ?? 'Walk-in')
                    : ($p->user->name ?? 'Member'),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        $filename = "sales-{$shop->name}-{$year}-{$month}.csv";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ]);
    }

        public function salesStats(Request $request, Shop $shop)
    {
        $user = Auth::user();

        if (!$user->isAdmin() && !$shop->canBeEditedBy($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $from = $request->get('from'); // "YYYY-MM-DD" or null (all time)
        $to   = $request->get('to');

        $query = Purchase::where('shop_id', $shop->id)
            ->where('status', 'completed');

        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        $purchases = $query->with(['shopItem:id,name,cost_price'])->get();

        // Summary totals — shop earns shop_claim_amount on discounted app orders,
        // falls back to price_paid for walk-ins (no discount system)
        $revenue = (float) $purchases->sum(fn($p) => ($p->shop_claim_amount > 0 ? $p->shop_claim_amount : $p->price_paid) * $p->quantity);
        // Cost of goods sold — cost_price is the owner's per-unit estimate; 0 if unset
        $cost = (float) $purchases->sum(fn($p) => ($p->shopItem->cost_price ?? 0) * $p->quantity);
        $profit = $revenue - $cost;

        // Waste — disposed stock in the same window (dispose rows have negative quantity)
        $wasteQuery = \App\Models\StockAdjustment::where('shop_id', $shop->id)
            ->where('reason', 'dispose')
            ->with(['shopItem:id,cost_price']);

        if ($from) {
            $wasteQuery->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $wasteQuery->whereDate('created_at', '<=', $to);
        }

        $disposals = $wasteQuery->get();
        // abs() because dispose quantities are stored negative
        $wasteUnits = (int) $disposals->sum(fn($d) => abs($d->quantity));
        $wasteCost  = (float) $disposals->sum(fn($d) => abs($d->quantity) * ($d->shopItem->cost_price ?? 0));
        $netAfterWaste = $profit - $wasteCost;

        $summary = [
            'revenue'         => $revenue,
            'cost'            => $cost,
            'profit'          => $profit,
            // Margin % of revenue; guard against divide-by-zero when no sales
            'margin'          => $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0,
            'waste_cost'      => $wasteCost,
            'waste_units'     => $wasteUnits,
            'net_after_waste' => $netAfterWaste,
            'orders'          => $purchases->count(),
            'items_sold'      => (int) $purchases->sum('quantity'),
        ];

        // Grouped by day for the line/bar charts
        $byDay = $purchases
            ->groupBy(fn($p) => $p->created_at->format('Y-m-d'))
            ->map(function ($group, $date) {
                return [
                    'date'    => $date,
                    'revenue' => (float) $group->sum(fn($p) => ($p->shop_claim_amount > 0 ? $p->shop_claim_amount : $p->price_paid) * $p->quantity),
                    'orders'  => $group->count(),
                ];
            })
            ->sortBy('date')
            ->values();

        // Top items by quantity sold
        $topItems = $purchases
            ->groupBy(fn($p) => $p->shopItem->name ?? 'Unknown')
            ->map(fn($group, $name) => [
                'name' => $name,
                'qty'  => (int) $group->sum('quantity'),
            ])
            ->sortByDesc('qty')
            ->take(5)
            ->values();

        return response()->json([
            'success'    => true,
            'summary'    => $summary,
            'by_day'     => $byDay,
            'top_items'  => $topItems,
        ]);
    }

    public function getAllPendingPurchases()
    {
        if (!Auth::user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        try {
            $pendingPurchases = Purchase::pending()
                ->with(['user:id,name,profile_image', 'shopItem:id,name,stock', 'shop:id,name'])
                ->orderBy('created_at', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'purchases' => $pendingPurchases
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load pending purchases',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}