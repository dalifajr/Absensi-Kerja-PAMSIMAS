<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AuditorShareLink;
use App\Services\AuditorShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditorShareController extends Controller
{
    public function index(AuditorShareService $shareService): JsonResponse
    {
        $pipeClass = $shareService->classifyPipeSessions();
        $links = AuditorShareLink::query()
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (AuditorShareLink $link) => $this->serializeLink($link))
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'pipe_info' => [
                'target_pipa_meter' => $pipeClass['target_pipa_meter'],
                'total_pipa_sessions' => $pipeClass['total_pipa_sessions'],
                'total_pipa_meter_raw' => $pipeClass['total_pipa_meter_raw'],
                'excess_count' => $pipeClass['excess_count'],
                'excess_meter' => $pipeClass['excess_meter'],
                'in_target_meter_capped' => $pipeClass['in_target_meter_capped'],
            ],
            'links' => $links,
        ]);
    }

    public function store(Request $request, AuditorShareService $shareService): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'include_excess_pipa' => ['nullable', 'boolean'],
            'expires_days' => ['nullable', 'integer', 'in:0,7,14,30,90'],
        ]);

        $expiresDays = (int) ($validated['expires_days'] ?? 0);
        $expiresAt = $expiresDays > 0 ? now()->addDays($expiresDays) : null;
        $label = trim((string) ($validated['label'] ?? ''));
        if ($label === '') {
            $label = 'Laporan Auditor ' . now()->translatedFormat('d M Y');
        }

        $createdBy = Auth::check()
            ? ('Admin: ' . (Auth::user()?->name ?? 'Admin'))
            : 'Portal Petugas (PIN)';

        $link = AuditorShareLink::query()->create([
            'token' => bin2hex(random_bytes(24)),
            'label' => $label,
            'include_excess_pipa' => (bool) ($validated['include_excess_pipa'] ?? false),
            'created_by' => $createdBy,
            'is_active' => true,
            'expires_at' => $expiresAt,
        ]);

        $pipeClass = $shareService->classifyPipeSessions();

        return response()->json([
            'ok' => true,
            'message' => 'Tautan khusus Auditor berhasil dibuat.',
            'link' => $this->serializeLink($link),
            'pipe_info' => [
                'target_pipa_meter' => $pipeClass['target_pipa_meter'],
                'excess_count' => $pipeClass['excess_count'],
                'excess_meter' => $pipeClass['excess_meter'],
            ],
        ], 201);
    }

    public function revoke(AuditorShareLink $shareLink): JsonResponse
    {
        $shareLink->update(['is_active' => false]);

        return response()->json([
            'ok' => true,
            'message' => 'Tautan auditor berhasil dinonaktifkan.',
            'link' => $this->serializeLink($shareLink->fresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeLink(AuditorShareLink $link): array
    {
        return [
            'id' => $link->id,
            'token' => $link->token,
            'label' => $link->label ?: 'Laporan Dokumentasi Pekerjaan',
            'url' => $link->shareUrl(),
            'include_excess_pipa' => (bool) $link->include_excess_pipa,
            'created_by' => $link->created_by,
            'is_active' => (bool) $link->is_active,
            'is_usable' => $link->isUsable(),
            'expires_at_label' => $link->expires_at?->translatedFormat('d M Y H:i') . ($link->expires_at ? ' WIB' : ''),
            'access_count' => (int) $link->access_count,
            'last_accessed_label' => $link->last_accessed_at
                ? $link->last_accessed_at->translatedFormat('d M Y H:i') . ' WIB'
                : 'Belum dibuka',
            'created_at_label' => $link->created_at?->translatedFormat('d M Y H:i') . ' WIB',
            'revoke_url' => route('petugas.auditor-share.revoke', $link),
        ];
    }
}
