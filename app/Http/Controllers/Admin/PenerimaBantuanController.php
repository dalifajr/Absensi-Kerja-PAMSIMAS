<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use App\Services\PdfPenerimaParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenerimaBantuanController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $query = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->withCount('absensiKegiatan')
            ->search($search);

        if (in_array($status, [PenerimaBantuan::STATUS_BELUM, PenerimaBantuan::STATUS_PROGRES, PenerimaBantuan::STATUS_SELESAI], true)) {
            $query->where('status', $status);
        }

        $penerimaList = $query
            ->orderByRaw('CASE WHEN no_urut_pdf IS NULL THEN 1 ELSE 0 END')
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->paginate(30)
            ->withQueryString();

        // Deteksi nama duplikat aktif agar Admin tahu (mis. Supari No. 70 & 95)
        $duplicateNames = PenerimaBantuan::query()
            ->selectRaw('LOWER(TRIM(nama)) as norm_name, COUNT(*) as total')
            ->groupByRaw('LOWER(TRIM(nama))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('norm_name')
            ->all();

        $counts = [
            'semua' => PenerimaBantuan::query()->count(),
            'belum' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_BELUM)->count(),
            'progres' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_PROGRES)->count(),
            'selesai' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_SELESAI)->count(),
        ];

        return view('admin.penerima.index', [
            'setting' => ProjectSetting::current(),
            'penerimaList' => $penerimaList,
            'duplicateNames' => $duplicateNames,
            'counts' => $counts,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $setting = ProjectSetting::current();

        $validated = $request->validate([
            'no_urut_pdf' => ['nullable', 'integer', 'min:1'],
            'id_cpm' => ['nullable', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:180'],
            'desa' => ['nullable', 'string', 'max:120'],
            'kecamatan' => ['nullable', 'string', 'max:120'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'nama.required' => 'Nama penerima manfaat wajib diisi.',
        ]);

        PenerimaBantuan::query()->create([
            'no_urut_pdf' => $validated['no_urut_pdf'] ?? null,
            'id_cpm' => ! empty($validated['id_cpm']) ? ltrim(trim($validated['id_cpm']), "'` ") : null,
            'nama' => trim($validated['nama']),
            'desa' => ! empty($validated['desa']) ? trim($validated['desa']) : $setting->desa_default,
            'kecamatan' => ! empty($validated['kecamatan']) ? trim($validated['kecamatan']) : $setting->kecamatan_default,
            'lokasi_titik' => ! empty($validated['lokasi_titik']) ? trim($validated['lokasi_titik']) : null,
            'status' => PenerimaBantuan::STATUS_BELUM,
            'catatan' => ! empty($validated['catatan']) ? trim($validated['catatan']) : null,
        ]);

        return redirect()
            ->route('admin.penerima.index')
            ->with('success', 'Penerima manfaat berhasil ditambahkan.');
    }

    public function update(Request $request, PenerimaBantuan $penerima): RedirectResponse
    {
        $validated = $request->validate([
            'no_urut_pdf' => ['nullable', 'integer', 'min:1'],
            'id_cpm' => ['nullable', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:180'],
            'desa' => ['required', 'string', 'max:120'],
            'kecamatan' => ['required', 'string', 'max:120'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:belum,progres,selesai'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $tanggalSelesai = $penerima->tanggal_selesai;
        if ($validated['status'] === PenerimaBantuan::STATUS_SELESAI && ! $tanggalSelesai) {
            $tanggalSelesai = now()->toDateString();
        } elseif ($validated['status'] !== PenerimaBantuan::STATUS_SELESAI) {
            $tanggalSelesai = null;
        }

        $penerima->update([
            'no_urut_pdf' => $validated['no_urut_pdf'] ?? null,
            'id_cpm' => ! empty($validated['id_cpm']) ? ltrim(trim($validated['id_cpm']), "'` ") : null,
            'nama' => trim($validated['nama']),
            'desa' => trim($validated['desa']),
            'kecamatan' => trim($validated['kecamatan']),
            'lokasi_titik' => ! empty($validated['lokasi_titik']) ? trim($validated['lokasi_titik']) : null,
            'status' => $validated['status'],
            'tanggal_selesai' => $tanggalSelesai,
            'catatan' => ! empty($validated['catatan']) ? trim($validated['catatan']) : null,
        ]);

        return redirect()
            ->route('admin.penerima.index')
            ->with('success', "Data penerima {$penerima->nama} berhasil diperbarui.");
    }

    public function destroy(PenerimaBantuan $penerima): RedirectResponse
    {
        $nama = $penerima->nama;
        $penerima->delete();

        return redirect()
            ->route('admin.penerima.index')
            ->with('success', "Data penerima {$nama} berhasil dihapus.");
    }

    public function showImport(Request $request): View
    {
        return view('admin.penerima.import', [
            'preview' => $request->session()->get('pdf_import_preview'),
        ]);
    }

    public function previewImport(Request $request, PdfPenerimaParser $parser): RedirectResponse
    {
        $request->validate([
            'pdf_file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ], [
            'pdf_file.required' => 'Pilih file PDF hasil verifikasi terlebih dahulu.',
            'pdf_file.mimes' => 'Format file harus berupa PDF (.pdf).',
        ]);

        $uploaded = $request->file('pdf_file');
        $result = $parser->parseFile($uploaded->getRealPath());

        if ($result['total_parsed'] === 0) {
            return back()->withErrors([
                'pdf_file' => 'Tidak ada baris data CPM yang berhasil dikenali dari file PDF tersebut.',
            ]);
        }

        $request->session()->put('pdf_import_preview', [
            'filename' => $uploaded->getClientOriginalName(),
            'eligible' => $result['eligible'],
            'skipped' => $result['skipped'],
            'total_parsed' => $result['total_parsed'],
            'duplicate_names' => $result['duplicate_names'],
        ]);

        return redirect()
            ->route('admin.penerima.import')
            ->with('success', "Berhasil membaca {$result['total_parsed']} baris: " . count($result['eligible']) . ' Diusulkan, ' . count($result['skipped']) . ' Non-MBR dilewati.');
    }

    public function commitImport(Request $request): RedirectResponse
    {
        $preview = $request->session()->get('pdf_import_preview');

        if (! is_array($preview) || empty($preview['eligible'])) {
            return redirect()
                ->route('admin.penerima.import')
                ->withErrors(['pdf_file' => 'Sesi preview import kosong atau sudah kedaluwarsa. Unggah ulang PDF.']);
        }

        $selectedIndices = $request->input('selected', []);
        if (! is_array($selectedIndices) || count($selectedIndices) === 0) {
            return back()->withErrors(['selected' => 'Pilih minimal 1 baris penerima untuk diimpor.']);
        }

        $inserted = 0;
        $skippedExisting = 0;
        $skipExisting = $request->boolean('skip_existing', true);

        foreach ($selectedIndices as $idx) {
            $idx = (int) $idx;
            if (! isset($preview['eligible'][$idx])) {
                continue;
            }
            $row = $preview['eligible'][$idx];

            if ($skipExisting && ! empty($row['id_cpm'])) {
                $exists = PenerimaBantuan::query()
                    ->where('id_cpm', $row['id_cpm'])
                    ->exists();

                if ($exists) {
                    $skippedExisting++;
                    continue;
                }
            }

            PenerimaBantuan::query()->create([
                'no_urut_pdf' => $row['no_urut_pdf'],
                'id_cpm' => $row['id_cpm'],
                'nama' => $row['nama'],
                'desa' => $row['desa'],
                'kecamatan' => $row['kecamatan'],
                'status' => PenerimaBantuan::STATUS_BELUM,
            ]);
            $inserted++;
        }

        $request->session()->forget('pdf_import_preview');

        $msg = "Import selesai: {$inserted} penerima manfaat ditambahkan.";
        if ($skippedExisting > 0) {
            $msg .= " {$skippedExisting} data dilewati karena ID CPM sudah ada.";
        }

        return redirect()
            ->route('admin.penerima.index')
            ->with('success', $msg);
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = PenerimaBantuan::query()
            ->withCount('absensiKegiatan')
            ->with([
                'absensiKegiatan' => fn ($q) => $q->withCount('fotoKegiatan')->with('fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan'),
            ])
            ->orderByRaw('CASE WHEN no_urut_pdf IS NULL THEN 1 ELSE 0 END')
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->get();

        $filename = 'progres-penerima-sr-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'No',
                'No Urut PDF',
                'ID CPM',
                'Nama Penerima Manfaat',
                'Lokasi Titik',
                'Desa',
                'Kecamatan',
                'Status SR',
                'Progress SR (%)',
                'Tahap Selesai',
                'Tanggal Selesai',
                'Jumlah Laporan',
                'Jumlah Foto',
            ]);

            foreach ($rows as $i => $item) {
                $totalFoto = $item->absensiKegiatan->sum('foto_kegiatan_count');
                $prog = $item->srProgress();
                fputcsv($out, [
                    $i + 1,
                    $item->no_urut_pdf ?? '-',
                    $item->id_cpm ? "'" . $item->id_cpm : '-',
                    $item->nama,
                    $item->lokasi_titik ?? '-',
                    $item->desa,
                    $item->kecamatan,
                    $item->statusLabel(),
                    $prog['percent'] . '%',
                    $prog['completed_count'] . '/' . $prog['total'] . (count($prog['completed']) ? ' (' . implode(', ', $prog['completed']) . ')' : ''),
                    $item->tanggal_selesai?->toDateString() ?? '-',
                    $item->absensi_kegiatan_count,
                    $totalFoto,
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
