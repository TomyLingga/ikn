<?php

namespace App\Services\Wbs;

use App\Mail\Wbs\WbsReportAdmin;
use App\Models\User;
use App\Models\WbsReport;
use App\Services\Notification\AdminMailRecipients;
use App\Services\Notification\InAppNotifier;
use Illuminate\Support\Carbon;

/**
 * Kabar laporan WBS baru untuk admin (ASUMSI A-115): lonceng ke admin bermodul wbs + email ke penerima jenis `wbs`
 * (bawaan tim audit internal; kosong = admin bermodul wbs). Keduanya hanya memuat kode laporan, waktu masuk, dan
 * tautan ke halaman WBS panel admin, tidak pernah subjek, isi, atau identitas pelapor (keputusan pemilik 2026-12-02).
 */
class WbsNotifier
{
    public const MODULE = 'wbs';

    public const ADMIN_PATH = '/admin/whistleblowing';

    public function __construct(private InAppNotifier $inApp, private AdminMailRecipients $adminMail)
    {
    }

    public function reportReceived(WbsReport $report): void
    {
        $code = (string) $report->code;
        $time = self::dateTime($report->created_at);

        $this->inApp->admins(self::MODULE, 'admin.wbs_report_new', ['code' => $code, 'time' => $time], self::ADMIN_PATH, ['wbsCode' => $code]);

        $this->adminMail->deliver(
            $this->adminMail->forType(AdminMailRecipients::TYPE_WBS),
            fn (?User $admin) => new WbsReportAdmin($code, $time, $admin),
            'wbs'
        );
    }

    /** "02 Dec 2026 10:15 WIB" (zona aplikasi). */
    public static function dateTime(?Carbon $date): string
    {
        return $date ? $date->copy()->setTimezone(config('app.timezone'))->format('d M Y H:i').' WIB' : '-';
    }
}
