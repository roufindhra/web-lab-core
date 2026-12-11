<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\DosenResource;
use App\Models\Dosen;
use App\Services\CrudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DosenController extends Controller
{
    private const SORTABLE = ['nama', 'nip', 'surel', 'is_active'];

    public function __construct(private readonly CrudService $crud) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive,all'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            ...$this->sortRules(self::SORTABLE),
        ]);

        $status = $validated['status'] ?? 'all';

        $dosen = $this->applySort(
            Dosen::query()
                ->whereNotIn('nip', $this->hiddenNips())
                ->when($validated['search'] ?? null, function ($query, string $search) {
                    $operator = $this->likeOperator();

                    $query->where(function ($query) use ($operator, $search) {
                        $query->where('nama', $operator, "%{$search}%")
                            ->orWhere('nip', $operator, "%{$search}%")
                            ->orWhere('surel', $operator, "%{$search}%");
                    });
                })
                ->when($status === 'active', fn ($query) => $query->where('is_active', true))
                ->when($status === 'inactive', fn ($query) => $query->where('is_active', false)),
            $validated,
            self::SORTABLE,
            'nama',
            'asc',
            ['id'],
        )->paginate(perPage: $validated['per_page'] ?? 50, page: $validated['page'] ?? null);

        return $this->crud->paginated($dosen, DosenResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateDosen($request);
        $data['password'] = $data['nip'];

        $dosen = Dosen::create($data);

        return response()->json(new DosenResource($dosen), 201);
    }

    public function update(Request $request, Dosen $dosen): JsonResponse
    {
        $this->ensureManageable($dosen);

        $data = $this->validateDosen($request, $dosen);

        if ($dosen->is($request->user()) && $data['is_active'] === false) {
            return response()->json([
                'message' => 'Tidak dapat menonaktifkan akun sendiri.',
            ], 422);
        }

        $dosen->update($data);

        if (! $data['is_active']) {
            $dosen->tokens()->delete();
        }

        return response()->json(new DosenResource($dosen->fresh()));
    }

    public function destroy(Request $request, Dosen $dosen): JsonResponse
    {
        $this->ensureManageable($dosen);

        if ($dosen->is($request->user())) {
            return response()->json([
                'message' => 'Tidak dapat menghapus akun sendiri.',
            ], 422);
        }

        $dosen->tokens()->delete();
        $dosen->delete();

        return response()->json(null, 204);
    }

    public function resetPassword(Request $request, Dosen $dosen): JsonResponse
    {
        $this->ensureManageable($dosen);

        if ($dosen->is($request->user())) {
            return response()->json([
                'message' => 'Tidak dapat mereset password akun sendiri di sini. Gunakan menu Pengaturan Akun.',
            ], 422);
        }

        $dosen->update(['password' => $dosen->nip]);
        $dosen->tokens()->delete();

        return response()->json([
            'message' => 'Password berhasil direset ke NIP.',
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function hiddenNips(): array
    {
        return config('admin.hidden_dosen_nips', ['0']);
    }

    private function ensureManageable(Dosen $dosen): void
    {
        if (in_array($dosen->nip, $this->hiddenNips(), true)) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDosen(Request $request, ?Dosen $dosen = null): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'nip' => [
                'required', 'string', 'max:50', 'regex:/^[0-9]+$/',
                Rule::unique('user_dosen', 'nip')->ignore($dosen?->id),
            ],
            'surel' => [
                'nullable', 'email', 'max:255',
                Rule::unique('user_dosen', 'surel')->ignore($dosen?->id),
            ],
            'kepakaran' => ['present', 'array'],
            'kepakaran.*' => ['string', 'max:150'],
            'pengampu' => ['present', 'array'],
            'pengampu.*' => [
                'string', 'max:255', 'distinct',
                Rule::exists('praktikum_nama', 'praktikum_label'),
            ],
            'is_active' => ['required', 'boolean'],
        ]);

        $data['nama'] = trim($data['nama']);
        $data['nip'] = trim($data['nip']);
        $data['kepakaran'] = array_values(array_filter(
            array_map(fn (string $item): string => trim($item), $data['kepakaran']),
            fn (string $item): bool => $item !== '',
        ));
        $data['pengampu'] = array_values(array_filter(
            array_map(fn (string $item): string => trim($item), $data['pengampu']),
            fn (string $item): bool => $item !== '',
        ));

        return $data;
    }
}
