<?php

namespace App\Services\Cms;

use App\Models\Page;
use App\Models\PageSection;
use App\Support\I18n;

// Menyusun payload halaman untuk API: section terurut, media terhidrasi, SEO dengan fallback.
class PageRenderer
{
    public function __construct(private SectionRegistry $registry)
    {
    }

    public function render(Page $page, bool $publicOnly = true): array
    {
        $sections = $page->sections()->get();

        if ($publicOnly) {
            $sections = $sections->filter(fn (PageSection $s) => $s->is_visible && $this->registry->has($s->type));
        }

        return [
            'id' => $page->id,
            'slug' => $page->slug,
            'title' => $page->title,
            'status' => $page->status,
            'template' => $page->template,
            'seo' => $this->seo($page),
            'sections' => $sections->values()->map(fn (PageSection $s) => $this->section($s, $publicOnly))->all(),
            'updatedAt' => optional($page->updated_at)->toApiString(),
        ];
    }

    /** $public = payload situs publik: isi yang tidak boleh terbit disaring (admin tetap menerima semuanya). */
    public function section(PageSection $section, bool $public = false): array
    {
        $content = $this->registry->has($section->type)
            ? $this->registry->hydrate($section->type, $this->registry->normalize($section->type, $section->content ?? []))
            : ($section->content ?? []);
        if ($public) {
            $content = $this->publicContent($section->type, $content);
        }

        return [
            'id' => $section->id,
            'key' => $section->key,
            'type' => $section->type,
            'sortOrder' => $section->sort_order,
            'isVisible' => $section->is_visible,
            'content' => $content,
            'updatedAt' => optional($section->updated_at)->toApiString(),
        ];
    }

    /**
     * customer_map dengan show_customers mati: nama, logo, dan titik pelanggan tidak dikirim ke browser (permintaan klien
     * 2026-11-30). Negara tanpa titik sendiri memakai titik pelanggan pertama yang bertitik, dibulatkan 1 desimal (~10 km),
     * supaya negaranya tetap muncul di peta sebagai satu pin.
     */
    private function publicContent(string $type, array $content): array
    {
        if ($type !== 'customer_map' || ! empty($content['show_customers'])) {
            return $content;
        }
        $content['items'] = array_map(function ($item) {
            if (! is_array($item)) {
                return $item;
            }
            $geo = $item['geo'] ?? null;
            if (! is_array($geo) || ! is_numeric($geo['lat'] ?? null) || ! is_numeric($geo['lng'] ?? null)) {
                foreach ((array) ($item['customers'] ?? []) as $customer) {
                    $own = is_array($customer) ? ($customer['geo'] ?? null) : null;
                    if (is_array($own) && is_numeric($own['lat'] ?? null) && is_numeric($own['lng'] ?? null)) {
                        $item['geo'] = ['lat' => round((float) $own['lat'], 1), 'lng' => round((float) $own['lng'], 1)];
                        break;
                    }
                }
            }
            $item['customers'] = [];

            return $item;
        }, (array) ($content['items'] ?? []));

        return $content;
    }

    private function seo(Page $page): array
    {
        $seo = $page->seo ?? [];

        return [
            'title' => I18n::normalize($seo['title'] ?? $page->title),
            'description' => I18n::normalize($seo['description'] ?? ''),
        ];
    }
}
