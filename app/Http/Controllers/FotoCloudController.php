<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FotoCloudController extends Controller
{
    public function sign(Request $request): JsonResponse
    {
        $cfg = config('services.cloudinary');
        abort_unless($cfg['enabled'], 404);
        abort_unless($cfg['key'] && $cfg['secret'] && $cfg['preset']
            && preg_match('/^[a-z0-9_-]+$/iD', (string) $cfg['cloud']), 503);

        $id = 'temudinus/'.Str::uuid();
        $params = [
            'allowed_formats' => 'jpg,jpeg,png',
            'asset_folder' => 'temudinus',
            'overwrite' => 'false',
            'public_id' => $id,
            'timestamp' => (string) time(),
            'upload_preset' => $cfg['preset'],
        ];
        ksort($params);
        $pairs = [];
        foreach ($params as $name => $value) {
            $pairs[] = $name.'='.$value;
        }

        // Bind the random ID to the current session. Never sign caller-supplied options.
        $pending = array_filter($request->session()->get('uploads', []), fn ($expiry) => $expiry > time());
        $pending[$id] = time() + 900;
        $request->session()->put('uploads', array_slice($pending, -12, null, true));

        return response()->json([
            'url' => 'https://api.cloudinary.com/v1_1/'.$cfg['cloud'].'/image/upload',
            'params' => $params + [
                'api_key' => $cfg['key'],
                'signature' => hash('sha256', implode('&', $pairs).$cfg['secret']),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public static function verifiedPaths(Request $request, array $ids): array
    {
        $cfg = config('services.cloudinary');
        $pending = $request->session()->get('uploads', []);
        $paths = [];
        foreach ($ids as $id) {
            if (($pending[$id] ?? 0) <= time()) {
                throw ValidationException::withMessages(['foto' => 'Unggahan kedaluwarsa. Pilih ulang foto.']);
            }
            // Verify authoritative size and format before opening a database transaction.
            try {
                $res = Http::withBasicAuth($cfg['key'], $cfg['secret'])->withoutRedirecting()
                    ->connectTimeout(3)->timeout(7)
                    ->get('https://api.cloudinary.com/v1_1/'.$cfg['cloud'].'/resources/image/upload/'.$id);
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['foto' => 'Layanan foto belum tersedia. Coba lagi.']);
            }
            if (!$res->ok() || $res->json('public_id') !== $id
                || !in_array($res->json('format'), ['jpg', 'jpeg', 'png'], true)
                || !is_int($res->json('bytes')) || $res->json('bytes') < 1 || $res->json('bytes') > 5242880
                || !is_int($res->json('version'))) {
                throw ValidationException::withMessages(['foto' => 'Foto gagal diverifikasi. Gunakan JPG/PNG maksimal 5 MB.']);
            }
            $paths[] = 'cloudinary:v'.$res->json('version').'/'.$id.'.'.$res->json('format');
        }

        return $paths;
    }
}
