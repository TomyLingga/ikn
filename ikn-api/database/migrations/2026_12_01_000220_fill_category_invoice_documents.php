<?php

use App\Models\Media;
use App\Services\Commerce\DocumentNumberTemplate;
use App\Services\Media\MediaService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\MediaSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Isi pola nomor dan data dokumen invoice untuk kategori yang sudah ada (ASUMSI A-113). Hanya kategori yang ketiga
// polanya masih kosong yang disentuh, jadi migrasi aman dijalankan ulang dan isian admin tidak ditimpa.
// - Barang karet dan Resiprene dengan prefix lama yang belum diubah admin (PMS/X/INV/RA, RES, atau kosong): pola,
//   format, penanda tangan, dan kop/kaki dari contoh invoice klien (CatalogSeeder::INVOICE_DOCUMENTS / INVOICE_IMAGES).
//   Kop Resiprene diimpor dari aset seeder bila belum ada di media library.
// - Kategori lain (atau prefix yang sudah diubah admin): pola diturunkan dari prefix P = P/{urut}/{romawi}/{tahun},
//   P/E/{urut}/{romawi}/{tahun}, P/PI/E/{urut}/{romawi}/{tahun}; prefix kosong = setting commerce invoice_prefix.
// down(): mengosongkan nilai yang sama persis dengan yang diisi up() (kolomnya sendiri dibuang migrasi 000210).
class FillCategoryInvoiceDocuments extends Migration
{
    public function up(): void
    {
        $global = $this->globalPrefix();
        foreach (DB::table('categories')->orderBy('id')->get() as $row) {
            if ($row->invoice_number_local !== null || $row->invoice_number_export !== null || $row->proforma_number_export !== null) {
                continue;
            }
            $prefix = trim((string) $row->invoice_prefix, '/ ');
            $known = CatalogSeeder::INVOICE_DOCUMENTS[$row->slug] ?? null;
            $legacy = CatalogSeeder::LEGACY_INVOICE_PREFIXES[$row->slug] ?? null;

            if ($known && ($prefix === '' || $prefix === $legacy)) {
                $updates = $known;
                foreach (CatalogSeeder::INVOICE_IMAGES[$row->slug] ?? [] as $column => $file) {
                    if ($row->{$column} === null && ($id = $this->mediaId($file))) {
                        $updates[$column] = $id;
                    }
                }
            } else {
                $templates = DocumentNumberTemplate::fromPrefix($prefix !== '' ? $prefix : $global);
                $updates = [
                    'invoice_number_local' => $templates['local'],
                    'invoice_number_export' => $templates['export'],
                    'proforma_number_export' => $templates['proforma'],
                ];
            }

            DB::table('categories')->where('id', $row->id)->update($updates + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $global = $this->globalPrefix();
        foreach (DB::table('categories')->orderBy('id')->get() as $row) {
            $known = CatalogSeeder::INVOICE_DOCUMENTS[$row->slug] ?? null;
            $prefix = trim((string) $row->invoice_prefix, '/ ');
            $derived = DocumentNumberTemplate::fromPrefix($prefix !== '' ? $prefix : $global);
            $updates = [];
            foreach (['invoice_number_local' => 'local', 'invoice_number_export' => 'export', 'proforma_number_export' => 'proforma'] as $column => $kind) {
                if ($row->{$column} === $derived[$kind] || ($known && $row->{$column} === $known[$column])) {
                    $updates[$column] = null;
                }
            }
            if ($known) {
                foreach (['invoice_signer_name', 'invoice_signer_title'] as $column) {
                    if ($row->{$column} === $known[$column]) {
                        $updates[$column] = null;
                    }
                }
                $updates['invoice_style'] = 'sp';
                $updates['invoice_show_footer'] = true;
                foreach (CatalogSeeder::INVOICE_IMAGES[$row->slug] ?? [] as $column => $file) {
                    if ($row->{$column} !== null && (int) $row->{$column} === (int) MediaSeeder::id($file)) {
                        $updates[$column] = null;
                    }
                }
            }
            if ($updates) {
                DB::table('categories')->where('id', $row->id)->update($updates + ['updated_at' => now()]);
            }
        }
    }

    /** Id media aset seeder; kop Resiprene diimpor bila basis data dibuat sebelum aset itu ada. */
    private function mediaId(string $file): ?int
    {
        if ($id = MediaSeeder::id($file)) {
            return $id;
        }
        $path = database_path('seeders/assets/'.$file);
        if (! is_file($path) || ! array_key_exists($file, MediaSeeder::IMAGES)) {
            return null;
        }

        return app(MediaService::class)->importFromPath($path, MediaSeeder::IMAGES[$file], Media::DISK_PUBLIC, $file)->id;
    }

    private function globalPrefix(): string
    {
        $raw = DB::table('settings')->where('key', 'commerce.invoice_prefix')->value('value');
        $value = $raw === null ? null : json_decode($raw, true);
        if (! is_string($value) || trim($value, '/ ') === '') {
            $value = (string) config('ikn.commerce.defaults.invoice_prefix', CatalogSeeder::RUBBER_ARTICLES_INVOICE_PREFIX);
        }

        return trim($value, '/ ');
    }
}
