<?php

namespace App\Mail\Wbs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Kabar laporan WBS baru ke penerima jenis `wbs` (ASUMSI A-115). Sengaja TIDAK memuat isi laporan: hanya kode,
 * waktu masuk, dan tautan ke halaman WBS di panel admin (keputusan pemilik 2026-12-02). Karena itu mailable hanya
 * menerima kode dan waktu, bukan model laporan, sehingga isi laporan juga tidak ikut ke antrean.
 */
class WbsReportAdmin extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $code;

    /** Waktu masuk siap tampil, mis. "02 Des 2026 10:15 WIB". */
    public string $receivedAt;

    /** Akun admin penerima; null = alamat polos dari pengaturan penerima (sapaan netral, bahasa id). */
    public ?User $admin;

    public function __construct(string $code, string $receivedAt, ?User $admin = null)
    {
        $this->code = $code;
        $this->receivedAt = $receivedAt;
        $this->admin = $admin;
        $this->locale = 'id';
    }

    public function build(): self
    {
        return $this->subject(__('wbs.mail.new.subject', ['code' => $this->code], $this->locale))
            ->view('mail.wbs.report-admin', [
                'code' => $this->code,
                'receivedAt' => $this->receivedAt,
                'admin' => $this->admin,
                'adminUrl' => rtrim((string) config('ikn.frontend_url'), '/').'/admin/whistleblowing',
                'locale' => $this->locale,
            ]);
    }
}
