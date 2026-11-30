<?php

namespace App\Services\Commerce;

use App\Exceptions\ApiException;
use App\Models\Product;

/**
 * Setting commerce `allow_multi_factory_orders` (2026-11-30). Nyala (bawaan) = satu order boleh berisi produk dari
 * beberapa pabrik asal (Franco dihitung per pabrik, Loco satu titik ambil per pabrik, ASUMSI A-90). Mati = item satu
 * order wajib dari satu pabrik asal (factory_location_id produk; null = pabrik bawaan). Dipakai OrderCalculator
 * (quote/checkout, termasuk checkout penawaran) dan RfqOfferService (admin membuat penawaran).
 */
class FactoryOrderRule
{
    public function __construct(private CommerceSettings $settings, private FactoryLocations $factories)
    {
    }

    public function allowsMultipleFactories(): bool
    {
        return (bool) $this->settings->get('allow_multi_factory_orders');
    }

    /**
     * @param  iterable<Product>  $products
     *
     * @throws ApiException 422 MIXED_FACTORIES meta { factories: [{ id, code, name {id,en}, items: [{ productSlug, name {id,en} }] }] }
     */
    public function enforce(iterable $products, string $locale): void
    {
        if ($this->allowsMultipleFactories()) {
            return;
        }

        $groups = [];
        $labels = [];
        foreach ($products as $product) {
            $factory = $this->factories->forProduct($product);
            $id = $factory ? (int) $factory->id : 0;
            $groups[$id] ??= [
                'id' => $factory?->id,
                'code' => $factory?->code,
                'name' => $factory?->name,
                'items' => [],
            ];
            $labels[$id] ??= $factory ? $factory->tr('name', $locale) : '-';
            $groups[$id]['items'][] = ['productSlug' => $product->slug, 'name' => $product->name];
        }

        if (count($groups) > 1) {
            throw new ApiException(422, 'MIXED_FACTORIES', __('catalog.quote.mixed_factories', ['factories' => implode(', ', $labels)]), ['factories' => array_values($groups)]);
        }
    }
}
