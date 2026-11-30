<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\Customer\RequestController as CustomerRequestController;
use App\Http\Controllers\Api\V1\Customer\RfqOfferController as CustomerRfqOfferController;
use App\Http\Controllers\Api\V1\PublicSite\RequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Permintaan penawaran (RFQ), permintaan sampel, pelacakan, tindak lanjut pesan kontak (ASUMSI A-100, A-101)
|--------------------------------------------------------------------------
| Dimuat otomatis oleh RouteServiceProvider dengan prefix api/v1 + middleware api.
| OpenAPI: docs/openapi/requests.yaml.
*/

// ---- Publik: tamu atau customer login (sesi Sanctum dibaca bila ada) ----
Route::get('requests/config', [RequestController::class, 'config']);
Route::post('quote-requests', [RequestController::class, 'storeQuote'])->middleware('throttle:10,60');
Route::post('sample-requests', [RequestController::class, 'storeSample'])->middleware('throttle:10,60');
Route::post('requests/track', [RequestController::class, 'track'])->middleware('throttle:20,1');
Route::get('requests/track/{token}', [RequestController::class, 'trackToken'])->where('token', '[A-Za-z0-9]{16,64}')->middleware('throttle:60,1');
Route::get('requests/track/{token}/attachment', [RequestController::class, 'attachment'])->where('token', '[A-Za-z0-9]{16,64}')->middleware('throttle:60,1');
// Lampiran perubahan status (Delivery Order dsb., ASUMSI A-112) untuk pemohon pemegang token.
Route::get('requests/track/{token}/files/{media}', [RequestController::class, 'statusFile'])->where(['token' => '[A-Za-z0-9]{16,64}', 'media' => '[0-9]+'])->middleware('throttle:60,1');

// ---- Portal customer: "Permintaan saya" (pending boleh, sama seperti alamat/profil) ----
Route::prefix('customer')->middleware(['auth:sanctum', 'role:customer'])->group(function () {
    Route::get('requests/prefill', [CustomerRequestController::class, 'prefill']);
    Route::get('requests', [CustomerRequestController::class, 'index']);
    Route::get('requests/{number}', [CustomerRequestController::class, 'show'])->where('number', '[A-Za-z]{3}-[0-9]{6}-[0-9]{4,}');

    // Penawaran harga RFQ (ASUMSI A-106): hanya customer aktif dengan email PIC yang sama.
    Route::middleware('customer.active')->group(function () {
        Route::post('requests/{number}/offers/{offer}/accept', [CustomerRfqOfferController::class, 'accept'])->where(['number' => '[A-Za-z]{3}-[0-9]{6}-[0-9]{4,}', 'offer' => '[0-9]+']);
        Route::post('requests/{number}/offers/{offer}/reject', [CustomerRfqOfferController::class, 'reject'])->where(['number' => '[A-Za-z]{3}-[0-9]{6}-[0-9]{4,}', 'offer' => '[0-9]+']);
        Route::post('requests/{number}/offers/{offer}/counter', [CustomerRfqOfferController::class, 'counter'])->where(['number' => '[A-Za-z]{3}-[0-9]{6}-[0-9]{4,}', 'offer' => '[0-9]+']);
    });
});

// ---- Admin ----
Route::prefix('admin')->middleware(['auth:sanctum', 'role:admin,super_admin', 'audit'])->group(function () {
    // RFQ dan sampel memakai modul orders (tim penjualan yang menangani pesanan).
    Route::middleware('module:orders')->group(function () {
        Route::get('quote-requests', [Admin\QuoteRequestController::class, 'index']);
        Route::get('quote-requests/{quoteRequest}', [Admin\QuoteRequestController::class, 'show']);
        // PUT = JSON; POST = multipart (payload JSON + attachments[]) karena PHP tidak membaca berkas pada PUT (ASUMSI A-112).
        Route::match(['put', 'post'], 'quote-requests/{quoteRequest}/status', [Admin\QuoteRequestController::class, 'updateStatus']);
        // Penawaran harga dari RFQ (ASUMSI A-106).
        Route::post('quote-requests/{quoteRequest}/offers', [Admin\RfqOfferController::class, 'store']);
        Route::put('quote-requests/{quoteRequest}/offers/{offer}/extend', [Admin\RfqOfferController::class, 'extend'])->where('offer', '[0-9]+');
        Route::post('quote-requests/{quoteRequest}/offers/{offer}/accept', [Admin\RfqOfferController::class, 'accept'])->where('offer', '[0-9]+');

        Route::get('sample-requests', [Admin\SampleRequestController::class, 'index']);
        Route::get('sample-requests/{sampleRequest}', [Admin\SampleRequestController::class, 'show']);
        Route::match(['put', 'post'], 'sample-requests/{sampleRequest}/status', [Admin\SampleRequestController::class, 'updateStatus']);
    });

    // Pesan kontak: detail (tautan ?open= dari lonceng/email) dan status tindak lanjut. Daftar + tandai dibaca di routes/api.php.
    Route::middleware('module:messages')->group(function () {
        Route::get('contact-messages/{contactMessage}', [Admin\ContactMessageController::class, 'show'])->where('contactMessage', '[0-9]+');
        Route::put('contact-messages/{contactMessage}/status', [Admin\ContactMessageController::class, 'updateStatus'])->where('contactMessage', '[0-9]+');
    });
});
