<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Payments\Models\PaymentReceipt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sends a receipt image or PDF to someone already allowed to see it.
 * Receipts are never public: no cache, no sniffing, no scripts.
 */
final class ReceiptFile
{
    public static function download(PaymentReceipt $receipt): StreamedResponse
    {
        /** @var StoredFile $stored */
        $stored = StoredFile::query()->whereKey($receipt->file_id)->first() ?? abort(404);
        $disk = Storage::disk($stored->disk);
        abort_unless($disk->exists($stored->storage_key), 404);

        $inline = str_starts_with($stored->mime, 'image/') || $stored->mime === 'application/pdf';
        $name = 'receipt-'.substr($receipt->id, 0, 8).'.'.pathinfo($stored->storage_key, PATHINFO_EXTENSION);

        return $disk->download($stored->storage_key, $name, [
            'Content-Type' => $stored->mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }
}
