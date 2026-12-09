<?php

namespace App\Modules\Files\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores and removes academy files. The academy always comes from the
 * request's scope, never from input, and every key starts with
 * tenants/<tenant_id>/ so storage-level policies can isolate by prefix.
 */
class TenantFileStore
{
    public function __construct(private readonly TenantContext $context) {}

    public function store(UploadedFile $upload, string $purpose, ?string $uploadedBy = null): StoredFile
    {
        $tenant = $this->context->require();
        app(Entitlements::class)->ensureRoom('storage_gb', (int) ($upload->getSize() ?: 0));
        $disk = (string) config('m3een.files_disk');
        $extension = strtolower($upload->guessExtension() ?: $upload->getClientOriginalExtension() ?: 'bin');
        $key = sprintf('tenants/%s/%s/%s.%s', $tenant->id, $purpose, Str::uuid7(), $extension);

        Storage::disk($disk)->putFileAs(dirname($key), $upload, basename($key));

        return StoredFile::query()->create([
            'disk' => $disk,
            'storage_key' => $key,
            'purpose' => $purpose,
            'original_name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'mime' => $upload->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $upload->getSize() ?: 0,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function delete(?StoredFile $file): void
    {
        if ($file === null) {
            return;
        }

        Storage::disk($file->disk)->delete($file->storage_key);
        $file->delete();
    }
}
