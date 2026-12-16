<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\OrderExpirationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProductController extends Controller
{
    /**
     * Xác định xem request hiện tại có mang Bearer Token / phiên của Admin hợp lệ hay không
     */
    private function isAdminRequest(Request $request): bool
    {
        $user = $request->user();
        if (!$user && Auth::check()) {
            $user = Auth::user();
        }
        if (!$user) {
            $authHeader = (string) $request->header('Authorization', '');
            if (Str::startsWith($authHeader, 'Bearer ')) {
                $token = trim(Str::substr($authHeader, 7));
                $user = User::resolveByToken($token);
            }
        }

        return $user !== null && $user->role === 'admin';
    }

    /**
     * Gắn subquery đếm tổng số lượng đã bán hợp lệ (sales_count) và đồng bộ số lượt/điểm đánh giá thật từ bảng reviews
     */
    private function applySalesCount($query)
    {
        return $query
            ->select('products.*')
            ->selectSub(function ($sub) {
                $sub->from('order_items')
                    ->join('orders', 'order_items.order_id', '=', 'orders.id')
                    ->whereColumn('order_items.product_id', 'products.id')
                    ->whereNotIn('orders.order_status', ['cancelled', 'returned', 'return', 'returning', 'refund_pending'])
                    ->where(function ($pq) {
                        $pq->whereNull('orders.payment_status')
                           ->orWhereNotIn('orders.payment_status', ['refunded', 'refund_pending']);
                    })
                    ->selectRaw('COALESCE(SUM(order_items.quantity), 0)');
            }, 'sales_count')
            ->withCount(['reviews' => fn ($q) => $q->where('status', 'approved')])
            ->withAvg(['reviews' => fn ($q) => $q->where('status', 'approved')], 'rating');
    }

    public function index(Request $request)
    {
        // Lazy-expire các đơn online quá hạn 15 phút (có cooldown 45s tránh tải DB)
        OrderExpirationService::expireOverdueOrders();

        // Tối ưu hóa: Chỉ load category, brandModel, images cho danh sách. Bỏ specs & features nặng
        $query = $this->applySalesCount(Product::with([
            'category:id,name,slug',
            'brandModel:id,name,slug',
            'images:id,product_id,image_url,is_primary,display_order',
        ]));

        // Chỉ cho phép include_inactive=1 khi request mang token Admin hợp lệ
        $canIncludeInactive = $request->boolean('include_inactive') && $this->isAdminRequest($request);
        if (!$canIncludeInactive) {
            $query->where('status', 'active');
        }

        if ($request->filled('category')) {
            $categorySlug = trim($request->category);
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        if ($request->filled('brand')) {
            $brandTerm = trim($request->brand);
            $query->where(function ($q) use ($brandTerm) {
                $q->where('brand', 'LIKE', '%' . $brandTerm . '%')
                  ->orWhereHas('brandModel', function ($bq) use ($brandTerm) {
                      $bq->where('slug', $brandTerm)
                        ->orWhere('name', 'LIKE', '%' . $brandTerm . '%');
                  });
            });
        }

        if ($request->filled('q')) {
            $searchTerm = trim($request->q);
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('description', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('sku', 'LIKE', "%{$searchTerm}%");
            });
        }

        if ($request->has('sort')) {
            switch ($request->sort) {
                case 'price-asc':
                    $query->orderBy('price', 'asc');
                    break;
                case 'price-desc':
                    $query->orderBy('price', 'desc');
                    break;
                case 'best-seller':
                case 'best_selling':
                    $query->orderByDesc('sales_count')->orderByDesc('rating');
                    break;
                case 'rating':
                    $query->orderBy('rating', 'desc');
                    break;
                case 'newest':
                default:
                    $query->orderBy('created_at', 'desc');
                    break;
            }
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $products = $query->get()->map(function ($product) {
            return $this->formatProduct($product);
        });

        return response()->json($products);
    }

    public function featured(Request $request)
    {
        $type = $request->get('type', 'featured');
        $cacheKey = 'products_featured_' . $type;

        $products = \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($type) {
            $query = $this->applySalesCount(Product::where('status', 'active')
                ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images:id,product_id,image_url,is_primary,display_order']));

            if ($type === 'new') {
                $query->where('is_new', true);
            } else {
                $query->where('is_featured', true);
            }

            return $query->take(8)->get()->map(function ($product) {
                return $this->formatProduct($product);
            })->toArray();
        });

        return response()->json($products);
    }

    public function search(Request $request)
    {
        $q = $request->get('q', '');
        if (empty($q)) {
            return response()->json([]);
        }

        $products = $this->applySalesCount(Product::where('status', 'active')
            ->where(function ($query) use ($q) {
                $query->where('name', 'LIKE', "%{$q}%")
                      ->orWhere('description', 'LIKE', "%{$q}%")
                      ->orWhere('brand', 'LIKE', "%{$q}%");
            })
            ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images:id,product_id,image_url,is_primary,display_order']))
            ->take(15)
            ->get()
            ->map(function ($product) {
                return $this->formatProduct($product);
            });

        return response()->json($products);
    }

    public function bestSellers(Request $request)
    {
        $limit = (int) $request->get('limit', 8);
        $cacheKey = 'products_bestsellers_' . $limit;

        $products = \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($limit) {
            // Lấy danh sách ID các sản phẩm bán chạy nhất từ bảng order_items (loại trừ đơn hủy/hoàn)
            $bestSellerIds = DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->whereNotIn('orders.order_status', ['cancelled', 'returned', 'return', 'returning', 'refund_pending'])
                ->where(function ($pq) {
                    $pq->whereNull('orders.payment_status')
                       ->orWhereNotIn('orders.payment_status', ['refunded', 'refund_pending']);
                })
                ->select('order_items.product_id', DB::raw('SUM(order_items.quantity) as total_sold'))
                ->groupBy('order_items.product_id')
                ->orderByDesc('total_sold')
                ->limit($limit)
                ->pluck('product_id')
                ->toArray();

            $query = $this->applySalesCount(Product::where('status', 'active')
                ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images:id,product_id,image_url,is_primary,display_order']));

            if (!empty($bestSellerIds)) {
                $idsOrder = implode(',', $bestSellerIds);
                $items = $query->whereIn('id', $bestSellerIds)
                    ->orderByRaw("FIELD(id, {$idsOrder})")
                    ->get();
            } else {
                $items = $query->orderBy('review_count', 'desc')->take($limit)->get();
            }

            return $items->map(fn ($p) => $this->formatProduct($p))->toArray();
        });

        return response()->json($products);
    }

    public function related(Request $request, $id)
    {
        $product = Product::where('slug', $id)->orWhere('id', $id)->firstOrFail();
        $limit = (int) $request->get('limit', 4);

        $related = $this->applySalesCount(Product::where('status', 'active')
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('category_id', $product->category_id);
                if ($product->brand) {
                    $q->orWhere('brand', $product->brand);
                }
            })
            ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images', 'specifications', 'features']))
            ->take($limit)
            ->get();

        return response()->json($related->map(fn ($p) => $this->formatProduct($p)));
    }

    public function compare(Request $request)
    {
        $ids = $request->input('ids');
        if (is_string($ids)) {
            $ids = array_filter(explode(',', $ids));
        }

        if (empty($ids) || !is_array($ids)) {
            return response()->json([
                'products' => [],
                'allSpecs' => [],
            ]);
        }

        $products = $this->applySalesCount(Product::where('status', 'active')
            ->where(function ($q) use ($ids) {
                $q->whereIn('id', $ids)->orWhereIn('slug', $ids);
            })
            ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images', 'specifications', 'features']))
            ->get();

        $formatted = $products->map(fn ($p) => $this->formatProduct($p));

        $allSpecs = [];
        foreach ($products as $p) {
            foreach ($p->specifications as $spec) {
                if (!in_array($spec->spec_key, $allSpecs, true)) {
                    $allSpecs[] = $spec->spec_key;
                }
            }
        }

        return response()->json([
            'products' => $formatted,
            'allSpecs' => $allSpecs,
        ]);
    }

    public function show($slug)
    {
        OrderExpirationService::expireOverdueOrders();

        $product = $this->applySalesCount(Product::where('slug', $slug)->orWhere('id', $slug)
            ->with(['category:id,name,slug', 'brandModel:id,name,slug', 'images', 'specifications', 'features', 'reviews']))
            ->firstOrFail();

        return response()->json($this->formatProduct($product));
    }

    private function saveProductImage(?string $imageData, string $subfolder = 'products'): string
    {
        return ImageUploadService::storeImage($imageData, $subfolder);
    }

    // Admin APIs
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required',
            'price' => 'required|numeric|min:0',
            'original_price' => 'nullable|numeric|min:0',
            'brand' => 'nullable|string',
            'stock' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'image_url' => 'nullable|string',
        ]);

        try {
            $imageUrl = $this->saveProductImage($request->image_url, 'products');
            $savedGalleryUrls = [];
            if ($request->has('gallery') && is_array($request->gallery)) {
                foreach ($request->gallery as $gUrl) {
                    if (!empty($gUrl)) {
                        $savedGalleryUrls[] = $this->saveProductImage($gUrl, 'products/gallery');
                    }
                }
            }
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Không thể lưu hình ảnh sản phẩm.'], 500);
        }

        $slug = Str::slug($request->name) . '-' . Str::random(5);

        $brandName = trim($request->input('brand', 'Khác'));
        $brandModel = !empty($brandName) && $brandName !== 'Khác'
            ? \App\Models\Brand::firstOrCreate(
                ['name' => $brandName],
                ['slug' => Str::slug($brandName)]
            )
            : null;

        if ($brandModel) {
            \Illuminate\Support\Facades\Cache::forget('brands_all_cached');
        }

        $product = Product::create([
            'name' => $request->name,
            'slug' => $slug,
            'brand' => $brandName,
            'brand_id' => $brandModel?->id,
            'category_id' => $request->category_id,
            'sku' => 'CAM-' . strtoupper(Str::random(6)),
            'description' => $request->input('description', ''),
            'price' => $request->price,
            'original_price' => $request->original_price,
            'image_url' => $imageUrl,
            'stock' => $request->input('stock', 10),
            'rating' => 5.0,
            'review_count' => 0,
            'is_featured' => $request->input('is_featured', false),
            'is_new' => true,
            'status' => $request->input('status', 'active'),
        ]);

        // Save gallery images (đã lưu sẵn lên Cloudinary/public disk ở trên, không bao giờ lưu base64 vào DB)
        if (!empty($savedGalleryUrls)) {
            foreach (array_values(array_unique($savedGalleryUrls)) as $idx => $savedGalleryUrl) {
                \App\Models\ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $savedGalleryUrl,
                    'is_primary' => $idx === 0,
                    'display_order' => $idx,
                ]);
            }
        } elseif ($imageUrl) {
            \App\Models\ProductImage::create([
                'product_id' => $product->id,
                'image_url' => $imageUrl,
                'is_primary' => true,
                'display_order' => 0,
            ]);
        }

        // Save features
        if ($request->has('features') && is_array($request->features)) {
            foreach ($request->features as $idx => $feat) {
                if (is_array($feat)) {
                    $feat = $feat['feature_text'] ?? ($feat['text'] ?? '');
                }
                $featText = trim((string) $feat);
                if (!empty($featText)) {
                    \App\Models\ProductFeature::create([
                        'product_id' => $product->id,
                        'feature_text' => $featText,
                        'display_order' => $idx,
                    ]);
                }
            }
        }

        // Save specs (supports both key => value and [{key, value}])
        if ($request->has('specs') && is_array($request->specs)) {
            foreach ($request->specs as $key => $val) {
                $specKey = '';
                $specVal = '';
                if (is_array($val)) {
                    $specKey = $val['key'] ?? ($val['spec_key'] ?? '');
                    $specVal = $val['value'] ?? ($val['spec_value'] ?? '');
                } else {
                    $specKey = (string) $key;
                    $specVal = (string) $val;
                }
                $specKey = trim((string) $specKey);
                $specVal = trim((string) $specVal);
                if (!empty($specKey) && !empty($specVal)) {
                    \App\Models\ProductSpecification::create([
                        'product_id' => $product->id,
                        'spec_key' => $specKey,
                        'spec_value' => $specVal,
                    ]);
                }
            }
        }

        return response()->json([
            'message' => 'Sản phẩm đã được thêm thành công!',
            'product' => $this->formatProduct($product->fresh(['images', 'specifications', 'features'])),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'price' => 'sometimes|required|numeric|min:0',
        ]);

        if ($request->has('name') && $request->name !== $product->name) {
            $product->name = $request->name;
            $product->slug = Str::slug($request->name) . '-' . Str::random(5);
        }

        if ($request->has('brand')) {
            $brandName = trim($request->brand);
            if (!empty($brandName) && $brandName !== 'Khác') {
                $brandModel = \App\Models\Brand::firstOrCreate(
                    ['name' => $brandName],
                    ['slug' => Str::slug($brandName)]
                );
                $product->brand_id = $brandModel->id;
                $product->brand = $brandModel->name;
                \Illuminate\Support\Facades\Cache::forget('brands_all_cached');
            } else {
                $product->brand = $brandName;
                $product->brand_id = null;
            }
        }
        if ($request->has('category_id')) $product->category_id = $request->category_id;
        if ($request->has('price')) $product->price = $request->price;
        if ($request->has('original_price')) $product->original_price = $request->original_price;
        if ($request->has('stock')) {
            $newStock = (int) $request->stock;
            if ($newStock !== (int) $product->stock) {
                $qtyBefore = (int) $product->stock;
                $qtyChange = $newStock - $qtyBefore;
                $product->stock = $newStock;

                \App\Models\InventoryMovement::recordMovement(
                    $product->id,
                    'manual_adjust',
                    $qtyBefore,
                    $qtyChange,
                    $newStock,
                    null,
                    auth()->id(),
                    auth()->user()?->name ?? 'Admin',
                    'Quản trị viên điều chỉnh tồn kho thủ công'
                );
            }
        }
        if ($request->has('description')) $product->description = $request->description;
        try {
            if ($request->has('image_url') && !empty($request->image_url)) {
                $product->image_url = $this->saveProductImage($request->image_url, 'products');
            }
            $savedGalleryUrls = null;
            if ($request->has('gallery') && is_array($request->gallery)) {
                $savedGalleryUrls = [];
                foreach ($request->gallery as $gUrl) {
                    if (!empty($gUrl)) {
                        $savedGalleryUrls[] = $this->saveProductImage($gUrl, 'products/gallery');
                    }
                }
            }
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Không thể lưu hình ảnh sản phẩm.'], 500);
        }

        if ($request->has('status')) $product->status = $request->status;

        $product->save();

        // Save gallery images
        if ($savedGalleryUrls !== null) {
            \App\Models\ProductImage::where('product_id', $product->id)->delete();
            foreach (array_values(array_unique($savedGalleryUrls)) as $idx => $savedGalleryUrl) {
                \App\Models\ProductImage::create([
                    'product_id' => $product->id,
                    'image_url' => $savedGalleryUrl,
                    'is_primary' => $idx === 0,
                    'display_order' => $idx,
                ]);
            }
        }

        // Save features
        if ($request->has('features') && is_array($request->features)) {
            \App\Models\ProductFeature::where('product_id', $product->id)->delete();
            foreach ($request->features as $idx => $feat) {
                if (is_array($feat)) {
                    $feat = $feat['feature_text'] ?? ($feat['text'] ?? '');
                }
                $featText = trim((string) $feat);
                if (!empty($featText)) {
                    \App\Models\ProductFeature::create([
                        'product_id' => $product->id,
                        'feature_text' => $featText,
                        'display_order' => $idx,
                    ]);
                }
            }
        }

        // Save specs
        if ($request->has('specs') && is_array($request->specs)) {
            \App\Models\ProductSpecification::where('product_id', $product->id)->delete();
            foreach ($request->specs as $key => $val) {
                $specKey = '';
                $specVal = '';
                if (is_array($val)) {
                    $specKey = $val['key'] ?? ($val['spec_key'] ?? '');
                    $specVal = $val['value'] ?? ($val['spec_value'] ?? '');
                } else {
                    $specKey = (string) $key;
                    $specVal = (string) $val;
                }
                $specKey = trim((string) $specKey);
                $specVal = trim((string) $specVal);
                if (!empty($specKey) && !empty($specVal)) {
                    \App\Models\ProductSpecification::create([
                        'product_id' => $product->id,
                        'spec_key' => $specKey,
                        'spec_value' => $specVal,
                    ]);
                }
            }
        }

        $this->clearCache();

        return response()->json([
            'message' => 'Cập nhật sản phẩm thành công!',
            'product' => $this->formatProduct($product->fresh(['images', 'specifications', 'features'])),
        ]);
    }

    public function destroy($id)
    {
        $product = Product::findOrFail($id);
        $product->delete();

        $this->clearCache();

        return response()->json([
            'message' => 'Đã xóa sản phẩm thành công!',
        ]);
    }

    private function clearCache()
    {
        \Illuminate\Support\Facades\Cache::forget('products_featured_featured');
        \Illuminate\Support\Facades\Cache::forget('products_featured_new');
        \Illuminate\Support\Facades\Cache::forget('products_bestsellers_8');
    }

    private function formatProduct(Product $product)
    {
        $rawGallery = [];
        if ($product->relationLoaded('images')) {
            $rawGallery = $product->images->pluck('image_url')->toArray();
        }
        $primaryImage = $product->image_url ?: ($rawGallery[0] ?? '');
        $gallery = array_values(array_unique(array_filter(array_merge([$primaryImage], $rawGallery))));

        $specs = [];
        if ($product->relationLoaded('specifications')) {
            foreach ($product->specifications as $spec) {
                $specs[$spec->spec_key] = $spec->spec_value;
            }
        }

        $features = [];
        if ($product->relationLoaded('features')) {
            $features = $product->features->pluck('feature_text')->toArray();
        }

        $realReviewCount = isset($product->reviews_count)
            ? (int) $product->reviews_count
            : ($product->relationLoaded('reviews') ? $product->reviews->count() : (int) $product->review_count);

        $realRating = $realReviewCount > 0
            ? round((float) ($product->reviews_avg_rating ?? ($product->relationLoaded('reviews') ? $product->reviews->avg('rating') : $product->rating)), 1)
            : (float) ($product->rating ?: 5.0);

        return [
            'id' => (string) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'brand' => $product->brand ?? ($product->brandModel ? $product->brandModel->name : 'N/A'),
            'description' => $product->description ?? '',
            'price' => (float) $product->price,
            'original_price' => $product->original_price ? (float) $product->original_price : null,
            'category_id' => (string) $product->category_id,
            'category_name' => $product->category ? $product->category->name : 'N/A',
            'image_url' => $primaryImage,
            'gallery' => $gallery,
            'specs' => $specs,
            'features' => $features,
            'rating' => $realRating,
            'review_count' => $realReviewCount,
            'sales_count' => (int) ($product->sales_count ?? 0),
            'stock' => (int) $product->stock,
            'status' => $product->status ?? 'active',
            'is_featured' => (bool) $product->is_featured,
            'is_new' => (bool) $product->is_new,
            'created_at' => $product->created_at ? $product->created_at->toISOString() : now()->toISOString(),
        ];
    }
}
