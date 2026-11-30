<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Models\Media;
use App\Services\Requests\RequestStatusAttachments;
use App\Support\PrivateFileResponse;
use Illuminate\Http\Request;

// Berkas privat hanya lewat sini, dengan MediaPolicy (KEPUTUSAN: tidak pernah di public/storage).
class FileController extends ApiController
{
    public function show(Request $request, Media $media, RequestStatusAttachments $requestFiles)
    {
        // Lampiran status permintaan (ASUMSI A-112): akun yang tidak berhak mendapat 404, bukan 403, agar keberadaan
        // berkas tidak terbaca. Berkas lain tetap 403 seperti sebelumnya.
        $user = $request->user();
        if ($user && $requestFiles->userCanView($user, $media) === false) {
            throw ApiException::notFound();
        }

        $this->authorize('view', $media);

        return PrivateFileResponse::inline($media);
    }
}
