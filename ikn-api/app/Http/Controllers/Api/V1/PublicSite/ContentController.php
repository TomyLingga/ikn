<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\BrochureResource;
use App\Http\Resources\CertificateResource;
use App\Http\Resources\CustomerLogoResource;
use App\Http\Resources\GalleryItemResource;
use App\Http\Resources\PostCategoryResource;
use App\Http\Resources\PostResource;
use App\Http\Resources\PostSummaryResource;
use App\Http\Resources\PublicContactCategoryResource;
use App\Models\Brochure;
use App\Models\Certificate;
use App\Models\ContactCategory;
use App\Models\CustomerLogo;
use App\Models\GalleryItem;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Http\Request;

// Daftar konten publik (kontrak 7): hanya yang terbit/aktif.
class ContentController extends ApiController
{
    public function news(Request $request)
    {
        $posts = Post::published()->with(['cover', 'category'])
            ->when($request->query('category'), fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit(min(100, (int) $request->query('limit', 50) ?: 50))
            ->get();

        return $this->data(PostSummaryResource::collection($posts));
    }

    /** Kategori berita beserta jumlah berita terbit (untuk filter di halaman Berita). */
    public function newsCategories()
    {
        $categories = PostCategory::withCount(['posts' => fn ($q) => $q->published()])->ordered()->get();

        return $this->data(PostCategoryResource::collection($categories));
    }

    public function newsDetail(string $slug)
    {
        $post = Post::published()->with(['cover', 'category'])->where('slug', $slug)->firstOrFail();
        // Berita terkait: kategori sama lebih dulu, lalu yang terbaru; maksimal 3.
        $related = Post::published()->with(['cover', 'category'])->where('id', '!=', $post->id)
            ->when($post->category_id, fn ($q, $id) => $q->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [$id]))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();

        return $this->data((new PostResource($post))->resolve() + ['related' => PostSummaryResource::collection($related)->resolve()]);
    }

    /** Kategori pesan kontak aktif untuk dropdown formulir Kontak (ASUMSI A-114); tanpa email penerima dan akun admin. */
    public function contactCategories()
    {
        return $this->data(PublicContactCategoryResource::collection(ContactCategory::active()->ordered()->get()));
    }

    public function gallery()
    {
        return $this->data(GalleryItemResource::collection(
            GalleryItem::published()->with('media')->orderBy('sort_order')->orderByDesc('id')->get()
        ));
    }

    public function certificates()
    {
        return $this->data(CertificateResource::collection(
            Certificate::published()->with('media', 'logo')->orderBy('sort_order')->orderBy('id')->get()
        ));
    }

    public function brochures()
    {
        return $this->data(BrochureResource::collection(
            Brochure::published()->with('media')->orderBy('sort_order')->orderBy('id')->get()
        ));
    }

    public function customerLogos()
    {
        return $this->data(CustomerLogoResource::collection(
            CustomerLogo::active()->with('media')->orderBy('sort_order')->orderBy('id')->get()
        ));
    }
}
