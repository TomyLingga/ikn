<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\ProductRequest;
use App\Http\Requests\Admin\PublishProductRequest;
use App\Http\Resources\AdminProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\MediaFrame;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Produk (kontrak 11.3): CRUD + publish + media (images[] mediaId foto/video berurutan + thumbnailMediaId).
// Stok hanya lewat StockController/StockLedger.
class ProductController extends ApiController
{
    public function index(Request $request)
    {
        $query = Product::with(['category', 'images.media'])
            ->search($request->query('q'))
            ->when($request->query('category'), function ($q, $category) {
                $q->whereHas('category', fn ($c) => $c->where('slug', $category)->orWhere('id', is_numeric($category) ? (int) $category : 0));
            })
            ->when($request->query('published') !== null && $request->query('published') !== '', function ($q) use ($request) {
                $q->where('is_published', $request->boolean('published'));
            })
            ->when($request->boolean('trashed'), fn ($q) => $q->withTrashed())
            ->orderBy('id');

        return $this->paginated($query->paginate($this->perPage(20)), AdminProductResource::class);
    }

    public function store(ProductRequest $request)
    {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($this->attributes($data, null));
            $this->syncImages($product, $data['images'] ?? [], $data['thumbnailMediaId'] ?? null, array_key_exists('thumbnailMediaId', $data), $data['imageFrames'] ?? null);

            return $product;
        });

        return $this->created(new AdminProductResource($product->fresh(['category', 'images.media'])));
    }

    public function show(Product $product)
    {
        return $this->data(new AdminProductResource($product->load(['category', 'images.media'])));
    }

    public function update(ProductRequest $request, Product $product)
    {
        $data = $request->validated();

        DB::transaction(function () use ($product, $data) {
            $product->update($this->attributes($data, $product));
            if (array_key_exists('images', $data)) {
                $this->syncImages($product, $data['images'] ?? [], $data['thumbnailMediaId'] ?? null, array_key_exists('thumbnailMediaId', $data), $data['imageFrames'] ?? null);
            }
        });

        return $this->data(new AdminProductResource($product->fresh(['category', 'images.media'])));
    }

    public function destroy(Product $product)
    {
        $product->delete(); // soft delete: ledger dan order_items tetap merujuk produk

        return $this->deleted();
    }

    public function publish(PublishProductRequest $request, Product $product)
    {
        $product->update(['is_published' => $request->boolean('isPublished')]);

        return $this->data(new AdminProductResource($product->fresh(['category', 'images.media'])));
    }

    private function attributes(array $data, ?Product $existing): array
    {
        $priceMode = $data['priceMode'];
        $isFixed = $priceMode === Product::PRICE_MODE_FIXED;

        $attributes = [
            'slug' => $this->slug($data['slug'] ?? null, $data['name']['id'] ?? '', $existing),
            'code' => trim($data['code']),
            // HS code (ASUMSI A-113): kunci tidak dikirim = nilai lama; kosong = dihapus.
            'hs_code' => array_key_exists('hsCode', $data)
                ? (trim((string) $data['hsCode']) !== '' ? trim((string) $data['hsCode']) : null)
                : ($existing->hs_code ?? null),
            'category_id' => (int) $data['categoryId'],
            // Pabrik asal (ASUMSI A-90): kunci tidak dikirim = nilai lama; null = pabrik bawaan.
            'factory_location_id' => array_key_exists('factoryLocationId', $data)
                ? ($data['factoryLocationId'] === null ? null : (int) $data['factoryLocationId'])
                : ($existing->factory_location_id ?? null),
            'name' => $data['name'],
            'kind' => isset($data['kind']) ? trim($data['kind']) ?: null : null,
            'summary' => $data['summary'] ?? null,
            'highlights' => $data['highlights'] ?? [],
            'specs' => $this->pairs($data['specs'] ?? []),
            'applications' => $data['applications'] ?? [],
            'solubility' => $this->pairs($data['solubility'] ?? []),
            'aliases' => array_values(array_filter(array_map(fn ($a) => trim((string) $a), $data['aliases'] ?? []), fn ($a) => $a !== '')),
            'price_mode' => $priceMode,
            'price' => $isFixed ? (int) ($data['price'] ?? 0) : null,
            'promo_price' => $isFixed && isset($data['promoPrice']) ? (int) $data['promoPrice'] : null,
            // Harga USD (ASUMSI A-86) diterima dalam sen dan disimpan decimal "12.50"; tidak dikirim = nilai lama, null = dikosongkan.
            'price_usd' => $isFixed ? $this->priceUsd($data, $existing) : null,
            'promo_starts_at' => $isFixed ? ($data['promoStartsAt'] ?? null) : null,
            'promo_ends_at' => $isFixed ? ($data['promoEndsAt'] ?? null) : null,
            'unit' => isset($data['unit']) && trim($data['unit']) !== '' ? trim($data['unit']) : ($existing->unit ?? 'pcs'),
            'moq' => (int) ($data['moq'] ?? ($existing->moq ?? 1)),
            'weight_gram' => (int) ($data['weightGram'] ?? ($existing->weight_gram ?? 1000)),
            'length_cm' => $this->dimension($data, 'lengthCm', $existing->length_cm ?? null),
            'width_cm' => $this->dimension($data, 'widthCm', $existing->width_cm ?? null),
            'height_cm' => $this->dimension($data, 'heightCm', $existing->height_cm ?? null),
            'is_taxable' => array_key_exists('isTaxable', $data) ? (bool) $data['isTaxable'] : ($existing->is_taxable ?? true),
            'is_published' => array_key_exists('isPublished', $data) ? (bool) $data['isPublished'] : ($existing->is_published ?? false),
        ];

        // Status stok: made_to_order diatur manual; nilai lain diturunkan otomatis dari available (Product::saving).
        if (array_key_exists('stockStatus', $data) && $data['stockStatus'] !== null) {
            $attributes['stock_status'] = $data['stockStatus'];
        } elseif (! $existing) {
            $attributes['stock_status'] = Product::STOCK_OUT_OF_STOCK;
        }

        return $attributes;
    }

    /** Harga USD: kunci tidak dikirim = nilai lama dipertahankan; null = dikosongkan; integer sen → decimal satuan mayor. */
    private function priceUsd(array $data, ?Product $existing): ?string
    {
        if (! array_key_exists('priceUsd', $data)) {
            return $existing && $existing->price_usd !== null ? (string) $existing->price_usd : null;
        }

        return $data['priceUsd'] === null ? null : Money::fromMinor((int) $data['priceUsd'], Money::CURRENCY_USD);
    }

    /** Dimensi kemasan (cm, 1 desimal): kunci tidak dikirim = nilai lama dipertahankan; null/kosong = dikosongkan. */
    private function dimension(array $data, string $key, $current): ?float
    {
        if (! array_key_exists($key, $data)) {
            return $current === null ? null : (float) $current;
        }

        return $data[$key] === null ? null : round((float) $data[$key], 1);
    }

    private function pairs(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $k = trim((string) ($row[0] ?? ''));
            $v = trim((string) ($row[1] ?? ''));
            if ($k !== '' || $v !== '') {
                $out[] = [$k, $v];
            }
        }

        return $out;
    }

    /**
     * Sinkronkan media produk (foto/video): urutan = sort_order; media yang tidak ada di daftar dilepas
     * (berkasnya tidak dihapus). Thumbnail: bila `thumbnailMediaId` dikirim, tanda dipindah ke media itu
     * (null = kembali ke foto pertama); bila tidak dikirim, tanda yang ada dipertahankan.
     */
    private function syncImages(Product $product, array $mediaIds, ?int $thumbnailId, bool $thumbnailGiven, ?array $frames = null): void
    {
        $mediaIds = array_values(array_unique(array_map('intval', $mediaIds)));

        ProductImage::where('product_id', $product->id)->whereNotIn('media_id', $mediaIds ?: [0])->delete();

        foreach ($mediaIds as $sort => $mediaId) {
            $values = ['sort_order' => $sort];
            if ($thumbnailGiven) {
                $values['is_thumbnail'] = $thumbnailId !== null && $mediaId === (int) $thumbnailId;
            }
            // imageFrames dikirim = bingkai semua gambar diganti (id tanpa bingkai = bawaan); tidak dikirim = dipertahankan.
            if ($frames !== null) {
                $values['frame'] = MediaFrame::normalize($frames[$mediaId] ?? $frames[(string) $mediaId] ?? null);
            }
            ProductImage::updateOrCreate(['product_id' => $product->id, 'media_id' => $mediaId], $values);
        }
    }

    private function slug(?string $slug, string $name, ?Product $existing): string
    {
        $base = Str::slug($slug ?: $name) ?: 'produk';
        $candidate = $base;
        $i = 2;
        while (Product::withTrashed()->where('slug', $candidate)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            $candidate = $base.'-'.$i++;
        }

        return $candidate;
    }
}
