<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Media;
use App\Support\PrivateFileResponse;
use Illuminate\Http\Request;

// Berkas privat hanya lewat sini, dengan MediaPolicy (KEPUTUSAN: tidak pernah di public/storage).
class FileController extends ApiController
{
    public function show(Request $request, Media $media)
    {
        $this->authorize('view', $media);

        return PrivateFileResponse::inline($media);
    }
}
