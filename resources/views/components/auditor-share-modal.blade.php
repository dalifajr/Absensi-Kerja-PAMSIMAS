{{-- Popup Modal Bagikan Dokumentasi Pekerjaan ke Auditor (Admin & Petugas) --}}
<div id="auditorShareModal" style="display:none; position:fixed; inset:0; z-index:96; background:rgba(15,23,42,0.70); padding:16px; align-items:center; justify-content:center; overflow-y:auto;" role="dialog" aria-modal="true" aria-labelledby="auditorShareTitle">
    <div class="card" style="max-width:520px; width:100%; max-height:90dvh; overflow-y:auto; padding:18px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
            <div>
                <h2 id="auditorShareTitle" class="section-title" style="margin:0;">Bagikan Laporan ke Auditor</h2>
                <p class="muted" style="margin:2px 0 0; font-size:12px;">Hanya membagikan dokumentasi pekerjaan &amp; foto (tanpa rekap absen, petugas hadir, maupun upah HOK).</p>
            </div>
            <button type="button" id="closeAuditorShareBtn" class="btn btn-outlined btn-sm" style="min-height:38px; padding:0 12px;">Tutup</button>
        </div>

        <div id="auditorShareFeedback" class="alert" style="display:none; font-size:13px; margin-bottom:10px;"></div>

        {{-- Info Status Kelebihan Target Pipa --}}
        <div id="auditorPipeInfoBox" class="alert alert-info" style="font-size:12px; margin-bottom:12px; padding:9px 11px;">
            Memuat informasi sesi pekerjaan pipa...
        </div>

        {{-- Form Buat Link Auditor --}}
        <form id="auditorShareForm" class="stack" style="gap:10px; margin-bottom:14px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="auditorLabelInput">Label Tautan (Opsional)</label>
                <input id="auditorLabelInput" type="text" class="form-control" maxlength="120" placeholder="Contoh: Audit Tahap 1 - Pendamping PAMSIMAS">
            </div>

            <label class="check-card" style="padding:10px 12px;">
                <input type="checkbox" id="auditorIncludeExcessCb">
                <div style="min-width:0;">
                    <div style="font-weight:700; font-size:13px;">Ikut sertakan sesi Jalur Pipa yang melebihi target</div>
                    <div class="muted" style="font-size:12px;">Secara default tidak dicentang agar hanya sesi pipa sesuai target proyek yang dibagikan ke auditor.</div>
                </div>
            </label>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="auditorExpiresSelect">Masa Berlaku Tautan</label>
                <select id="auditorExpiresSelect" class="form-select">
                    <option value="0">Tanpa batas waktu (bisa dinonaktifkan manual)</option>
                    <option value="7">7 Hari</option>
                    <option value="14">14 Hari</option>
                    <option value="30">30 Hari</option>
                </select>
            </div>

            <button type="submit" id="auditorCreateLinkBtn" class="btn btn-primary btn-full">Buat Link Khusus Auditor</button>
        </form>

        {{-- Hasil Popup Link Baru --}}
        <div id="auditorCreatedBox" class="card-tonal" style="display:none; border:1px solid #93c5fd; margin-bottom:14px;">
            <div style="font-size:12px; font-weight:800; color:var(--primary); margin-bottom:6px;">LINK LAPORAN AUDITOR SIAP DIBAGIKAN</div>
            <input type="text" id="auditorCreatedUrlInput" class="form-control" readonly style="background:#ffffff; font-size:13px; margin-bottom:8px;">
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button type="button" id="auditorCopyCreatedBtn" class="btn btn-primary btn-sm" style="flex:1;">Salin Link</button>
                <a id="auditorWaCreatedBtn" href="#" target="_blank" rel="noopener" class="btn btn-success btn-sm" style="flex:1;">Kirim WA</a>
                <a id="auditorPreviewCreatedBtn" href="#" target="_blank" rel="noopener" class="btn btn-outlined btn-sm" style="flex:1;">Pratinjau</a>
            </div>
        </div>

        {{-- Daftar Tautan Aktif --}}
        <div>
            <div style="font-size:13px; font-weight:800; margin-bottom:8px;">Tautan Auditor Aktif</div>
            <div id="auditorLinksList" class="stack" style="gap:8px;">
                <div class="muted" style="font-size:12px;">Memuat daftar tautan...</div>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    const modal = document.getElementById('auditorShareModal');
    if (!modal) return;

    const INDEX_URL = @json(route('petugas.auditor-share.index'));
    const STORE_URL = @json(route('petugas.auditor-share.store'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const closeBtn = document.getElementById('closeAuditorShareBtn');
    const feedbackEl = document.getElementById('auditorShareFeedback');
    const pipeInfoEl = document.getElementById('auditorPipeInfoBox');
    const form = document.getElementById('auditorShareForm');
    const createBtn = document.getElementById('auditorCreateLinkBtn');
    const createdBox = document.getElementById('auditorCreatedBox');
    const createdInput = document.getElementById('auditorCreatedUrlInput');
    const copyCreatedBtn = document.getElementById('auditorCopyCreatedBtn');
    const waCreatedBtn = document.getElementById('auditorWaCreatedBtn');
    const previewCreatedBtn = document.getElementById('auditorPreviewCreatedBtn');
    const listEl = document.getElementById('auditorLinksList');

    function esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showFeedback(type, msg) {
        if (!msg) {
            feedbackEl.style.display = 'none';
            return;
        }
        feedbackEl.className = 'alert ' + (type === 'error' ? 'alert-error' : 'alert-success');
        feedbackEl.textContent = msg;
        feedbackEl.style.display = 'block';
    }

    async function copyText(text, btn) {
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
            if (btn) {
                const orig = btn.textContent;
                btn.textContent = 'Tersalin!';
                setTimeout(() => { btn.textContent = orig; }, 1600);
            }
        } catch (_) {
            showFeedback('error', 'Gagal menyalin otomatis. Silakan tekan & salin link dari kotak teks.');
        }
    }

    function renderPipeInfo(info) {
        if (!info) return;
        if (!info.target_pipa_meter) {
            pipeInfoEl.innerHTML = 'Target panjang pipa belum diatur pada Pengaturan Proyek, sehingga seluruh <strong>' + Number(info.total_pipa_sessions || 0) + ' sesi pipa</strong> termasuk dalam laporan.';
            return;
        }
        if (info.excess_count > 0 || info.excess_meter > 0) {
            pipeInfoEl.innerHTML = 'Target Jalur Pipa: <strong>' + Number(info.target_pipa_meter).toLocaleString('id-ID') + ' m</strong>. ' +
                'Saat ini ada <strong>' + Number(info.excess_count) + ' sesi tambahan (' + Number(info.excess_meter).toLocaleString('id-ID') + ' m)</strong> yang melebihi target. ' +
                'Biarkan kotak di bawah tidak dicentang agar kelebihan tersebut tidak ikut dibagikan.';
        } else {
            pipeInfoEl.innerHTML = 'Target Jalur Pipa: <strong>' + Number(info.target_pipa_meter).toLocaleString('id-ID') + ' m</strong> (terpasang ' + Number(info.total_pipa_meter_raw || 0).toLocaleString('id-ID') + ' m). Belum ada sesi pipa yang melebihi target.';
        }
    }

    function renderLinks(links) {
        const activeLinks = Array.isArray(links) ? links.filter((l) => l && l.is_usable) : [];
        if (activeLinks.length === 0) {
            listEl.innerHTML = '<div class="muted" style="font-size:12px;">Belum ada tautan auditor yang aktif.</div>';
            return;
        }
        listEl.innerHTML = '';
        activeLinks.forEach((item) => {
            const card = document.createElement('div');
            card.className = 'card-tonal';
            card.style.padding = '10px 12px';
            const pipaBadge = item.include_excess_pipa
                ? '<span class="badge badge-progres">Termasuk Pipa &gt; Target</span>'
                : '<span class="badge badge-primary">Sesuai Target Pipa</span>';

            card.innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:6px; flex-wrap:wrap;">
                    <strong style="font-size:13px;">${esc(item.label)}</strong>
                    <div style="display:flex; gap:4px; flex-wrap:wrap;"><span class="badge badge-selesai">Aktif</span>${pipaBadge}</div>
                </div>
                <div class="muted" style="font-size:11px; margin-top:4px;">
                    Dibuat: ${esc(item.created_at_label)} oleh ${esc(item.created_by)} &middot; Dibuka: <strong>${item.access_count}x</strong>
                    ${item.expires_at_label ? ' &middot; Berlaku s/d ' + esc(item.expires_at_label) : ''}
                </div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:8px;">
                    <button type="button" class="btn btn-tonal btn-sm js-copy-link" data-url="${esc(item.url)}" style="min-height:34px; font-size:12px;">Salin Link</button>
                    <a href="${esc(item.url)}" target="_blank" rel="noopener" class="btn btn-outlined btn-sm" style="min-height:34px; font-size:12px;">Buka</a>
                    <button type="button" class="btn btn-danger btn-sm js-revoke-link" data-revoke="${esc(item.revoke_url)}" data-url="${esc(item.url)}" style="min-height:34px; font-size:12px;">Nonaktifkan</button>
                </div>
            `;
            listEl.appendChild(card);
        });

        listEl.querySelectorAll('.js-copy-link').forEach((btn) => {
            btn.addEventListener('click', () => copyText(btn.dataset.url, btn));
        });
        listEl.querySelectorAll('.js-revoke-link').forEach((btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Nonaktifkan tautan auditor ini? Tautan akan dihapus dari daftar dan tidak bisa dibuka lagi.')) return;
                btn.disabled = true;
                try {
                    const r = await fetch(btn.dataset.revoke, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    });
                    if (r.ok) {
                        if (createdInput && createdInput.value === btn.dataset.url) {
                            createdBox.style.display = 'none';
                            createdInput.value = '';
                        }
                        showFeedback('success', 'Tautan auditor berhasil dinonaktifkan dan dihapus dari daftar.');
                        loadShareData();
                    }
                } catch (_) {
                    showFeedback('error', 'Gagal menonaktifkan tautan.');
                } finally {
                    btn.disabled = false;
                }
            });
        });
    }

    async function loadShareData() {
        try {
            const resp = await fetch(INDEX_URL, { headers: { 'Accept': 'application/json' } });
            const data = await resp.json();
            if (resp.ok && data.ok) {
                renderPipeInfo(data.pipe_info);
                renderLinks(data.links);
            }
        } catch (_) {
            pipeInfoEl.textContent = 'Gagal memuat status tautan auditor.';
        }
    }

    function openModal() {
        showFeedback('', '');
        modal.style.display = 'flex';
        loadShareData();
    }

    function closeModal() {
        modal.style.display = 'none';
    }

    document.querySelectorAll('[data-open-auditor-share]').forEach((btn) => {
        btn.addEventListener('click', openModal);
    });
    closeBtn?.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal.style.display === 'flex') closeModal(); });

    createdInput?.addEventListener('click', () => createdInput.select());
    copyCreatedBtn?.addEventListener('click', () => copyText(createdInput.value, copyCreatedBtn));

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        showFeedback('', '');
        createBtn.disabled = true;
        createBtn.textContent = 'Membuat Link...';
        try {
            const payload = {
                label: document.getElementById('auditorLabelInput')?.value || '',
                include_excess_pipa: Boolean(document.getElementById('auditorIncludeExcessCb')?.checked),
                expires_days: Number(document.getElementById('auditorExpiresSelect')?.value || 0),
            };
            const resp = await fetch(STORE_URL, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json().catch(() => ({}));
            if (!resp.ok || !data.ok || !data.link) {
                throw new Error(data.message || 'Gagal membuat link auditor.');
            }

            createdInput.value = data.link.url;
            const waMsg = `Laporan Dokumentasi Pekerjaan HAMP PAMSIMAS 2026 (${data.link.label}): ${data.link.url}`;
            waCreatedBtn.href = 'https://wa.me/?text=' + encodeURIComponent(waMsg);
            previewCreatedBtn.href = data.link.url;
            createdBox.style.display = 'block';
            document.getElementById('auditorLabelInput').value = '';
            showFeedback('success', 'Link khusus auditor berhasil dibuat! Silakan salin atau bagikan lewat WhatsApp.');
            loadShareData();
        } catch (err) {
            showFeedback('error', err?.message || 'Gagal membuat tautan auditor.');
        } finally {
            createBtn.disabled = false;
            createBtn.textContent = 'Buat Link Khusus Auditor';
        }
    });
})();
</script>
@endpush
@endonce
