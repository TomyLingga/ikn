<?php

use Database\Seeders\CmsPageSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Section customer_logos mendapat field show_logos (bawaan true) dan tombol opsional cta_label/cta_url (2026-11-30).
// Pola A-59: DB yang sudah terisi mendapat isi seeder. Semua section customer_logos diberi show_logos = true bila
// belum ada; section "pelanggan" di Keberlanjutan diberi tombol ke Kemitraan bila tombolnya masih kosong.
// Section yang sama di Kemitraan tidak diberi tombol karena akan menunjuk halaman itu sendiri.
class AddPartnershipButtonToCustomerLogos extends Migration
{
    public function up(): void
    {
        $cta = CmsPageSeeder::customerLogosCta();
        $sustainability = DB::table('pages')->where('slug', 'keberlanjutan')->value('id');

        foreach (DB::table('page_sections')->where('type', 'customer_logos')->get(['id', 'page_id', 'key', 'content']) as $row) {
            $content = json_decode($row->content, true) ?: [];
            $content['show_logos'] = $content['show_logos'] ?? true;
            $label = $content['cta_label'] ?? null;
            $empty = ! is_array($label) || trim((string) ($label['id'] ?? '')) === '';
            if ($sustainability && (int) $row->page_id === (int) $sustainability && $row->key === 'pelanggan' && $empty && empty($content['cta_url'])) {
                $content['cta_label'] = $cta['label'];
                $content['cta_url'] = $cta['url'];
            }
            $this->save($row->id, $content);
        }
    }

    public function down(): void
    {
        $cta = CmsPageSeeder::customerLogosCta();
        foreach (DB::table('page_sections')->where('type', 'customer_logos')->get(['id', 'content']) as $row) {
            $content = json_decode($row->content, true) ?: [];
            // Tombol hanya dicabut bila masih sama dengan isian migrasi ini; suntingan admin dibiarkan.
            if (($content['cta_url'] ?? null) === $cta['url'] && ($content['cta_label']['id'] ?? null) === $cta['label']['id']) {
                unset($content['cta_label'], $content['cta_url']);
            }
            // up() hanya menambah show_logos = true (bawaan field). Nilai false = pilihan admin setelah migrasi, jadi
            // dibiarkan; true dicabut karena kunci yang hilang tetap dibaca true (SectionRegistry, schema.ts, FE publik).
            if (($content['show_logos'] ?? null) === true) {
                unset($content['show_logos']);
            }
            $this->save($row->id, $content);
        }
    }

    private function save(int $id, array $content): void
    {
        DB::table('page_sections')->where('id', $id)->update([
            'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }
}
