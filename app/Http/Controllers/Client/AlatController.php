<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlatResource;
use App\Models\Alat;
use Illuminate\Http\JsonResponse;

class AlatController extends Controller
{
    public function index(): JsonResponse
    {
        $alat = Alat::query()
            ->orderBy('nama_alat')
            ->orderBy('inventaris')
            ->get()
            ->groupBy('nama_alat')
            ->values()
            ->map(function ($group) {
                $jumlahUnit = $group->count();
                $jumlahTersedia = $group->where('ketersediaan', 'tersedia')->count();

                return [
                    'nama_alat' => $group->first()->nama_alat,
                    'jumlah_unit' => $jumlahUnit,
                    'jumlah_tersedia' => $jumlahTersedia,
                    'persentase_tersedia' => $jumlahUnit > 0
                        ? round($jumlahTersedia / $jumlahUnit * 100, 2)
                        : 0.0,
                    'items' => AlatResource::collection($group->values()),
                ];
            });

        return response()->json(['data' => $alat]);
    }
}
