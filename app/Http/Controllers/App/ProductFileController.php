<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductFile;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Files of a digital product. They go from the browser straight to the private R2 bucket. */
class ProductFileController extends Controller
{
    public function index(Product $product)
    {
        $this->authorize('update', $product);
        abort_unless($product->type === 'digital', 404);

        return view('app.products.files', ['product' => $product, 'files' => ProductFile::where('product_id', $product->id)->whereNotNull('verified_at')->latest()->get(), 'ready' => $this->ready(app(R2Storage::class))]);
    }

    public function presign(Request $request, Product $product, R2Storage $r2)
    {
        $this->authorize('update', $product);
        abort_unless($product->type === 'digital', 404);
        abort_unless($this->ready($r2), 503, 'Private file storage is not set up yet.');
        $data = $request->validate(['name' => ['required', 'string', 'max:190'], 'type' => ['required', 'string', 'max:100'], 'size' => ['required', 'integer', 'min:1', 'max:'.(config('shopbridge.digital.max_mb') * 1048576)]]);
        $ext = $this->extension($data['type']);
        abort_unless($ext, 422, 'Use a PDF, ZIP, EPUB, MP3, MP4, JPG or PNG file.');

        app(\App\Services\PlanLimits::class)->ensureStorage($product->business_id, (int) $data['size']);

        $key = 'businesses/'.$product->business_id.'/files/'.Str::uuid7().'.'.$ext;
        $file = ProductFile::create(['product_id' => $product->id, 'r2_key' => $key, 'name' => $this->clean($data['name']), 'size' => $data['size']]);
        $storage = $r2->private();

        if ($data['size'] <= config('shopbridge.uploads.multipart_over_mb') * 1048576) {
            return response()->json(['id' => $file->id, 'url' => $storage->presignPut($key, $data['type'])]);
        }
        $upload = $storage->createMultipart($key, $data['type']);
        cache()->put('file-upload:'.$file->id, $upload, now()->addDay());
        $part = config('shopbridge.uploads.part_mb') * 1048576;

        return response()->json(['id' => $file->id, 'part_size' => $part, 'parts' => array_map(fn ($n) => $storage->presignPart($key, $upload, $n), range(1, (int) ceil($data['size'] / $part)))]);
    }

    public function complete(Request $request, Product $product, R2Storage $r2)
    {
        $this->authorize('update', $product);
        $id = $request->validate(['id' => ['required', 'uuid']])['id'];
        $file = ProductFile::where('product_id', $product->id)->whereNull('verified_at')->findOrFail($id);
        $storage = $r2->private();
        if ($upload = cache()->pull('file-upload:'.$file->id)) {
            $storage->completeMultipart($file->r2_key, $upload);
        }
        $head = $storage->head($file->r2_key);
        $real = $head && $head['size'] <= config('shopbridge.digital.max_mb') * 1048576 ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($storage->firstBytes($file->r2_key)) : null;
        if (! $real || $this->extension($real) !== pathinfo($file->r2_key, PATHINFO_EXTENSION)) {
            if ($head) {
                $storage->delete($file->r2_key);
            }
            $file->forceDelete();
            abort(422, 'That file is not what its name says, or it did not arrive. Try again.');
        }
        $file->update(['verified_at' => now(), 'size' => $head['size']]);
        AuditLogger::log('product.file_added', $product);

        return response()->json(['ok' => true]);
    }

    public function destroy(Product $product, ProductFile $file, R2Storage $r2)
    {
        $this->authorize('update', $product);
        abort_unless($file->product_id === $product->id, 404);
        if ($this->ready($r2)) {
            $r2->private()->delete($file->r2_key);
        }
        $file->delete();
        AuditLogger::log('product.file_removed', $product);

        return back()->with('status', 'File removed.');
    }

    private function ready(R2Storage $r2): bool
    {
        return $r2->configured() && config('r2.private_bucket') && config('r2.private_bucket') !== config('r2.bucket');
    }

    private function extension(string $type): ?string
    {
        // Windows browsers report ZIP files under this older name.
        return config('shopbridge.digital.types')[$type === 'application/x-zip-compressed' ? 'application/zip' : $type] ?? null;
    }

    private function clean(string $name): string
    {
        return trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', $name)) ?: 'file';
    }
}
