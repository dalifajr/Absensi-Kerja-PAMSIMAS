<?php

namespace App\Http\Controllers;

use App\Models\AbsensiKegiatan;
use App\Models\AuditorShareLink;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use App\Services\AuditorShareService;
use App\Services\RekapPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditorReportController extends Controller
{
    public function show(string $token, Request $request, AuditorShareService $shareService): View|Response
    {
        $link = $this->resolveUsableLink($token);
        if (! $link) {
            return response()->view('auditor.unavailable', [
                'setting' => ProjectSetting::current(),
            ], 404);
        }

        // Hitung kunjungan awal hanya saat membuka tautan utama (bukan saat berpindah menu/tab/halaman/filter)
        if (! $request->hasAny(['view', 'tab', 'penerima_page', 'pekerjaan_page', 'q', 'status', 'jenis', 'tanggal'])) {
            $link->increment('access_count');
            $link->forceFill(['last_accessed_at' => now()])->saveQuietly();
        }

        $report = $shareService->buildReportData($link, $request);

        return view('auditor.report', array_merge($report, [
            'shareLink' => $link,
        ]));
    }

    public function showPenerima(string $token, PenerimaBantuan $penerima): View|Response
    {
        $link = $this->resolveUsableLink($token);
        if (! $link) {
            return response()->view('auditor.unavailable', [
                'setting' => ProjectSetting::current(),
            ], 404);
        }

        // Muat riwayat kegiatan & foto SR TANPA relasi petugas!
        $penerima->load([
            'absensiKegiatan' => fn ($q) => $q->orderByDesc('tanggal')->orderByDesc('id'),
            'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan,file_path,created_at',
        ]);

        return view('auditor.show-penerima', [
            'setting' => ProjectSetting::current(),
            'shareLink' => $link,
            'penerima' => $penerima,
            'activeAuditorView' => 'pekerjaan',
        ]);
    }

    public function showFoto(string $token, FotoKegiatan $foto, AuditorShareService $shareService): StreamedResponse|Response
    {
        $link = $this->resolveUsableLink($token);
        abort_unless($link !== null, 404);
        abort_unless($shareService->isPhotoAllowed($link, $foto), 404);

        $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], (string) $foto->file_path), '/');
        abort_unless(str_starts_with($cleanPath, 'kegiatan/'), 404);

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($cleanPath)) {
                return Storage::disk($disk)->response($cleanPath, null, [
                    'Cache-Control' => 'private, max-age=1800',
                    'X-Robots-Tag' => 'noindex, nofollow',
                ]);
            }
        }

        abort(404);
    }

    public function exportSrPdf(
        string $token,
        Request $request,
        RekapPdfService $pdfService,
        AuditorShareService $shareService
    ): Response {
        $link = $this->resolveUsableLink($token);
        abort_unless($link !== null, 404);

        $setting = ProjectSetting::current();
        $penerimaList = PenerimaBantuan::query()
            ->withCount('absensiKegiatan')
            ->with([
                'absensiKegiatan' => fn ($q) => $q->orderBy('tanggal')->orderBy('id'),
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan,file_path',
            ])
            ->orderByRaw('CASE WHEN no_urut_pdf IS NULL THEN 1 ELSE 0 END')
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->get();

        // Sertakan pekerjaan Jalur Pipa sesuai pengaturan tautan auditor (include_excess_pipa) & bebas data petugas
        $pipeClass = $shareService->classifyPipeSessions($setting);
        $excludedIds = $shareService->excludedActivityIds($link, $pipeClass);
        $pipaSessions = AbsensiKegiatan::query()
            ->with(['fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan,file_path'])
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->when(count($excludedIds) > 0, fn ($q) => $q->whereNotIn('id', $excludedIds))
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $summary = $pdfService->buildProgresPenerimaSummary($penerimaList);
        $pipaSummary = $pdfService->buildPipaSummary(
            $pipaSessions,
            $setting,
            $link->include_excess_pipa ? null : $pipeClass['session_capped_meters']
        );
        $withPhotos = $request->query('with_photos', '1') !== '0';

        $pdfBinary = $pdfService->renderProgresPenerimaPdf(
            $setting,
            $penerimaList,
            $summary,
            'Laporan Auditor',
            $pipaSessions,
            $pipaSummary,
            $withPhotos
        );
        $filename = 'laporan-progres-pekerjaan-' . now()->format('Y-m-d') . '.pdf';
        $disposition = $request->query('mode') === 'preview' ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Content-Length' => (string) strlen($pdfBinary),
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function resolveUsableLink(string $token): ?AuditorShareLink
    {
        $token = trim($token);
        if ($token === '' || strlen($token) < 16) {
            return null;
        }

        $link = AuditorShareLink::query()->where('token', $token)->first();
        if (! $link || ! $link->isUsable()) {
            return null;
        }

        return $link;
    }
}
