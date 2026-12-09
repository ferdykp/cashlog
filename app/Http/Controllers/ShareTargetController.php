<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ShareTargetController extends Controller
{
    public function store(Request $request): Response
    {
        $file = $request->file('files');
        if (is_array($file)) {
            $file = $file[0] ?? null;
        }
        if (! $file) {
            foreach ($request->allFiles() as $candidate) {
                $candidate = is_array($candidate) ? ($candidate[0] ?? null) : $candidate;
                if ($candidate?->isValid()) {
                    $file = $candidate;
                    break;
                }
            }
        }

        if (! $file) {
            return redirect('/scan?source=share&shareStatus=no-file', 303);
        }

        if (! $file->isValid() || $file->getSize() === 0) {
            return redirect('/scan?source=share&shareStatus=empty-file', 303);
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            return redirect('/scan?source=share&shareStatus=too-large', 303);
        }
        // Hanya gambar struk yang diterima; file lain bisa disajikan ulang sebagai HTML/SVG aktif.
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], true)) {
            return redirect('/scan?source=share&shareStatus=parse-error', 303);
        }

        $id = (string) Str::uuid();
        $path = $file->storeAs('share-target', $id, 'private');
        $request->session()->put("share_target.$id", [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'mime' => $mime,
        ]);

        return redirect('/scan?'.http_build_query([
            'source' => 'share',
            'shareId' => $id,
            'shareStatus' => 'server-received',
        ]), 303);
    }

    public function show(Request $request, string $id): Response
    {
        $entry = $request->session()->get("share_target.$id");
        abort_unless(is_array($entry) && isset($entry['path']), 404);

        $disk = Storage::disk('private');
        abort_unless($disk->exists($entry['path']), 404);

        $contents = $disk->get($entry['path']);

        return response($contents, 200, [
            'Content-Type' => $entry['mime'],
            'X-Ledger-Name' => rawurlencode($entry['name'] ?: 'shared-proof.jpg'),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $entry = $request->session()->pull("share_target.$id");
        abort_unless(is_array($entry) && isset($entry['path']), 404);

        Storage::disk('private')->delete($entry['path']);

        return response()->noContent();
    }
}
