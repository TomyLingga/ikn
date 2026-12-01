<?php

namespace App\Support;

/**
 * Rincian palet & batch order (ASUMSI A-113), opsional, disimpan di orders.shipment_details bersama data kapal (A-88):
 * pallets[] {palletNo, batchNo, bags, netWeightKg}, marks (teks MARKS & NOS invoice ekspor), containerNo, sealNo.
 * Diisi admin saat menandai dikirim atau kemudian di detail order (shipped/delivered/completed). Dicetak di invoice
 * Resiprene; bila kosong, dokumen menampilkan baris barang biasa.
 */
class PackingDetails
{
    public const KEYS = ['pallets', 'marks', 'containerNo', 'sealNo'];

    public const MAX_ROWS = 200;

    /** Aturan validasi body (camelCase). */
    public static function rules(): array
    {
        return [
            'pallets' => ['nullable', 'array', 'max:'.self::MAX_ROWS],
            'pallets.*' => ['array'],
            'pallets.*.palletNo' => ['nullable', 'string', 'max:30', 'required_without:pallets.*.batchNo'],
            'pallets.*.batchNo' => ['nullable', 'string', 'max:60', 'required_without:pallets.*.palletNo'],
            'pallets.*.bags' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'pallets.*.netWeightKg' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'marks' => ['nullable', 'string', 'max:500'],
            'containerNo' => ['nullable', 'string', 'max:60'],
            'sealNo' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** True bila body memuat salah satu kunci rincian palet (sehingga perlu disimpan). */
    public static function present(array $data): bool
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $data)) {
                return true;
            }
        }

        return false;
    }

    /** Bentuk tersimpan dari body tervalidasi: teks dirapikan, kosong = null, berat dibulatkan 3 desimal. */
    public static function normalize(array $data): array
    {
        $text = function ($value, int $max) {
            $value = is_string($value) ? trim(preg_replace("/[ \t]+/u", ' ', str_replace("\r\n", "\n", $value))) : '';

            return $value === '' ? null : mb_substr($value, 0, $max);
        };
        $pallets = [];
        foreach ((array) ($data['pallets'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $palletNo = $text($row['palletNo'] ?? null, 30);
            $batchNo = $text($row['batchNo'] ?? null, 60);
            if ($palletNo === null && $batchNo === null) {
                continue;
            }
            $bags = $row['bags'] ?? null;
            $weight = $row['netWeightKg'] ?? null;
            $pallets[] = [
                'palletNo' => $palletNo,
                'batchNo' => $batchNo,
                'bags' => $bags === null || $bags === '' ? null : (int) $bags,
                'netWeightKg' => $weight === null || $weight === '' ? null : round((float) $weight, 3),
            ];
        }

        return [
            'pallets' => $pallets,
            'marks' => $text($data['marks'] ?? null, 500),
            'containerNo' => $text($data['containerNo'] ?? null, 60),
            'sealNo' => $text($data['sealNo'] ?? null, 60),
        ];
    }

    /** Gabungkan rincian palet ke shipment_details yang ada (data kapal/B/L tidak tersentuh). */
    public static function merge($details, array $packing): array
    {
        $details = is_array($details) ? $details : [];
        foreach (self::KEYS as $key) {
            $details[$key] = $packing[$key] ?? ($key === 'pallets' ? [] : null);
        }

        return $details;
    }
}
