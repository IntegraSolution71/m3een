<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Files\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an academy's public brand files (logo, favicon) from its own
 * host. The file is looked up in the academy in scope, so another
 * academy's file id is simply not found.
 */
class AssetController extends Controller
{
    public function __invoke(string $file): StreamedResponse
    {
        $stored = StoredFile::query()
            ->whereKey($file)
            ->whereIn('purpose', [StoredFile::PURPOSE_LOGO, StoredFile::PURPOSE_FAVICON, StoredFile::PURPOSE_PAGE_IMAGE])
            ->firstOrFail();

        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);

        return $disk->response($stored->storage_key, null, [
            'Content-Type' => $stored->mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
