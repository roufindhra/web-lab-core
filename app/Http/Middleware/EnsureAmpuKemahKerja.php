<?php

namespace App\Http\Middleware;

use App\Models\KemahKerja;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAmpuKemahKerja
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Anda tidak memiliki akses ke kegiatan Kemah Kerja ini.');
        }

        if ($user->role === 'dosen') {
            return $next($request);
        }

        $kegiatan = $request->route('kegiatan');
        $slug = $kegiatan instanceof KemahKerja
            ? $kegiatan->slug
            : (string) $kegiatan;

        if (! in_array($slug, $user->pengampu_kemah_kerja ?? [], true)) {
            abort(403, 'Anda bukan pengampu kegiatan Kemah Kerja ini.');
        }

        return $next($request);
    }
}
