<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\MailTestRequest;
use App\Http\Requests\Admin\MapsTestRequest;
use App\Mail\TestMail;
use App\Services\Cms\SettingsService;
use App\Services\Geo\MapConfigService;
use App\Services\Mail\MailConfigurator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SettingController extends ApiController
{
    public function index(SettingsService $settings)
    {
        return $this->data($settings->all());
    }

    public function update(Request $request, SettingsService $settings)
    {
        // Grup mail (SMTP, pengirim, pengalihan uji) hanya boleh diubah super admin; lihat SettingsService::update.
        $all = $settings->update($request->all(), (bool) $request->user()?->isSuperAdmin());

        return $this->data($all, 200, ['message' => __('api.settings_saved')]);
    }

    /**
     * Kirim email uji (sinkron) memakai pengaturan di form (`mail`, belum disimpan) atau yang tersimpan.
     * Gagal transport → 422 MAIL_TEST_FAILED dengan alasan dari server SMTP; mode off → 422 MAIL_DISABLED.
     * Pengalihan uji aktif (mail.redirect_to, ASUMSI A-116): email mendarat di alamat pengalihan; respons menyebut
     * `to` = alamat yang benar-benar dikirimi, `requestedTo` = isian form, `redirected` = true.
     */
    public function testMail(MailTestRequest $request, MailConfigurator $configurator)
    {
        $to = strtolower($request->validated()['to']);
        $override = $request->validated()['mail'] ?? null;

        $mode = $configurator->refresh($override);
        if ($mode === MailConfigurator::MODE_OFF) {
            $configurator->refresh();
            throw new ApiException(422, 'MAIL_DISABLED', __('api.mail_disabled'));
        }

        $info = $configurator->describe($mode);
        $via = $mode === MailConfigurator::MODE_SMTP ? 'SMTP '.$info['host'] : __('api.mail_via_server');

        try {
            Mail::to($to)->send(new TestMail($request->user(), $via));
        } catch (Throwable $e) {
            throw new ApiException(422, 'MAIL_TEST_FAILED', __('api.mail_test_failed', ['reason' => $e->getMessage()]));
        } finally {
            $configurator->refresh(); // kembali ke pengaturan tersimpan
        }

        $redirect = $info['redirectTo'] ?? null;
        $actual = $redirect ?: $to;

        return $this->data($info + ['to' => $actual, 'requestedTo' => $to, 'redirected' => (bool) $redirect], 200, [
            'message' => $redirect ? __('api.mail_test_redirected', ['to' => $actual, 'requested' => $to]) : __('api.mail_test_sent', ['to' => $to]),
        ]);
    }

    /**
     * Uji penyedia tile peta (ASUMSI A-98) memakai isian form (`maps`, belum disimpan) atau yang tersimpan.
     * Google: buat token sesi + ambil satu tile per lapisan; custom: ambil satu tile zoom rendah per URL.
     * Selalu 200: `data.ok` + `data.results[{layer, ok, message}]` menjelaskan tiap lapisan, `data.config`
     * berisi lapisan untuk pratinjau (bawaan bila gagal). Tidak menyimpan apa pun.
     */
    public function testMaps(MapsTestRequest $request, MapConfigService $maps)
    {
        $result = $maps->test($request->validated()['maps'] ?? null);

        return $this->data($result, 200, ['message' => __($result['ok'] ? 'maps.test_ok' : 'maps.test_failed')]);
    }
}
