<?php

namespace App\Http\Controllers;

use App\Http\Requests\LaporanRequest;
use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\Lokasi;
use App\Support\SaranPencarian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LaporanController extends Controller
{
    // UC-04 Melihat Riwayat Laporan Barang Hilang + UC-05 Filter Riwayat Laporan
    public function index(Request $request): View
    {
        $input = $request->only(['q', 'kategori', 'periode', 'dari', 'sampai', 'urut']);
        // Isian tanggal tanpa preset dianggap "rentang khusus".
        if (empty($input['periode']) && (! empty($input['dari']) || ! empty($input['sampai']))) {
            $input['periode'] = 'rentang';
        }

        $setahunLalu = today()->subYear()->toDateString();
        $validator = Validator::make($input, [
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'array'],
            'kategori.*' => ['integer', 'exists:kategori,id_kategori'],
            'periode' => ['nullable', Rule::in(array_keys(Laporan::PERIODE))],
            'dari' => ['nullable', 'date', 'after_or_equal:' . $setahunLalu, 'before_or_equal:today'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari', 'before_or_equal:today'],
            'urut' => ['nullable', Rule::in(array_keys(Laporan::URUTAN))],
        ], [
            'q.max' => 'Kata kunci maksimal 100 karakter.',
            'kategori.*.exists' => 'Kategori tidak dikenal.',
            'periode.in' => 'Pilihan tanggal tidak dikenal.',
            'dari.date' => 'Tanggal awal tidak valid.',
            'dari.after_or_equal' => 'Tanggal awal maksimal 1 tahun ke belakang.',
            'dari.before_or_equal' => 'Tanggal setelah hari ini tidak bisa dipilih.',
            'sampai.date' => 'Tanggal akhir tidak valid.',
            'sampai.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            'sampai.before_or_equal' => 'Tanggal setelah hari ini tidak bisa dipilih.',
            'urut.in' => 'Pilihan urutan tidak dikenal.',
        ]);

        // Memvalidasi kata kunci dan filter; bagian yang tidak valid diabaikan dan pesannya ditampilkan.
        $filter = $validator->valid();
        foreach (array_keys($validator->errors()->messages()) as $kunci) {
            unset($filter[explode('.', $kunci)[0]]);
        }
        if ($validator->errors()->hasAny(['dari', 'sampai'])) {
            unset($filter['dari'], $filter['sampai'], $filter['periode']);
        }

        $laporan = Laporan::query()
            ->with(['kategori', 'lokasi', 'foto'])
            ->aktif()
            ->filter($filter)
            ->paginate(12)
            ->withQueryString();

        $adaFilter = collect($filter)->except(['urut', 'periode'])->filter()->isNotEmpty()
            || in_array($filter['periode'] ?? null, ['hari_ini', '7_hari', '30_hari'], true);

        // Alternatif 5a: tidak ada hasil -> tawarkan ejaan terdekat (Levenshtein).
        $saran = $laporan->isEmpty() && ! empty($filter['q']) ? SaranPencarian::untuk($filter['q']) : null;

        return view('laporan.index', [
            'laporan' => $laporan,
            'kategori' => Kategori::orderBy('id_kategori')->get(),
            'filter' => $filter,
            'adaFilter' => $adaFilter,
            'filterErrors' => $validator->errors(),
            'saran' => $saran,
        ]);
    }

    // UC-06 Melihat Detail Laporan Barang Hilang
    public function show(Laporan $laporan): View
    {
        // Laporan yang dihapus admin tidak tersedia (layar D-14), kecuali untuk admin.
        abort_if($laporan->status === 'dihapus' && ! auth()->user()->isAdmin(), 404);

        $laporan->load(['kategori', 'lokasi', 'foto', 'pelapor', 'logModerasi.admin']);

        return view('laporan.show', ['laporan' => $laporan]);
    }

    // UC-03 Membuat Laporan Barang Hilang
    public function create(): View
    {
        return view('laporan.create', [
            'kategori' => Kategori::orderBy('id_kategori')->get(),
            'lokasi' => Lokasi::orderBy('id_lokasi')->get(),
        ]);
    }

    public function store(LaporanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $ids = $data['cloud_foto'] ?? [];
        $paths = FotoCloudController::verifiedPaths($request, $ids);

        $laporan = DB::transaction(function () use ($request, $data, $paths) {
            $laporan = Laporan::create([
                'id_user' => $request->user()->id_user,
                'id_kategori' => $data['id_kategori'],
                'id_lokasi' => $data['id_lokasi'],
                'jenis' => 'hilang',
                'nama_barang' => $data['nama_barang'],
                'deskripsi' => $data['deskripsi'],
                'detail_lokasi' => $data['detail_lokasi'] ?? null,
                'waktu_kejadian' => Carbon::parse($data['tanggal'] . ' ' . ($data['jam'] ?? '00:00')),
                'status' => 'aktif',
            ]);

            foreach ($paths as $i => $path) {
                $laporan->foto()->create(['path_file' => $path, 'urutan' => $i + 1]);
            }

            foreach (array_values($request->file('foto', [])) as $i => $file) {
                $laporan->foto()->create([
                    'path_file' => $file->store('laporan', 'public'),
                    'urutan' => $i + 1,
                ]);
            }

            return $laporan;
        });

        foreach ($ids as $id) {
            $request->session()->forget('uploads.'.$id);
        }

        return redirect()->route('laporan.terbit', $laporan)->with('sukses', 'Laporan berhasil dibuat.');
    }

    // Layar D-07 Laporan Terbit
    public function terbit(Request $request, Laporan $laporan): View
    {
        abort_unless($laporan->id_user === $request->user()->id_user, 403);
        $laporan->load(['kategori', 'lokasi', 'foto']);

        return view('laporan.terbit', ['laporan' => $laporan]);
    }

    // Riwayat laporan milik pengguna (layar D-08 Riwayat Saya)
    public function riwayatSaya(Request $request): View
    {
        $status = $request->query('status');
        $semua = $request->user()->laporan();

        $ringkasan = (clone $semua)->selectRaw(
            "COUNT(*) AS total,
             COUNT(CASE WHEN status = 'aktif' THEN 1 END) AS aktif,
             COUNT(CASE WHEN status = 'selesai' THEN 1 END) AS selesai,
             COUNT(CASE WHEN status = 'dihapus' THEN 1 END) AS dihapus"
        )->toBase()->first();
        $ringkasan = (array) $ringkasan;

        $laporan = $semua->with(['kategori', 'lokasi', 'foto', 'logModerasi'])
            ->when(in_array($status, ['aktif', 'selesai', 'dihapus'], true), fn ($q) => $q->where('status', $status))
            ->latest('created_at')->latest('id_laporan')
            ->paginate(10)->withQueryString();

        return view('laporan.riwayat', compact('laporan', 'ringkasan', 'status'));
    }
}
