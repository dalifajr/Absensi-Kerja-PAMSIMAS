{{-- Popup Progress Bar Global untuk Unduhan Ekspor (PDF, ZIP, CSV) --}}
<div id="downloadProgressModal"
     style="display:none; position:fixed; inset:0; z-index:110; background:rgba(15,23,42,0.72); padding:16px; align-items:center; justify-content:center;"
     role="dialog" aria-modal="true" aria-labelledby="dlProgressTitle">
    <div class="card" style="max-width:410px; width:100%; padding:22px 20px; text-align:center;">
        <div id="dlProgressIcon" style="width:46px; height:46px; border-radius:23px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center; background:var(--primary-container); color:var(--on-primary-container); font-weight:800; font-size:20px;">
            &#8595;
        </div>
        <h3 id="dlProgressTitle" style="margin:0 0 6px; font-size:17px;">Menyiapkan File Ekspor...</h3>
        <p id="dlProgressDesc" class="muted" style="margin:0 0 14px; font-size:13px;">Mohon tunggu, server sedang menyusun dokumen Anda.</p>

        <div class="progress-track" style="height:10px; margin-bottom:8px;">
            <div id="dlProgressBar" class="progress-fill" style="width:8%; transition:width 220ms ease;"></div>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:14px;">
            <span id="dlProgressStage" class="muted">Memproses di server...</span>
            <strong id="dlProgressPct">8%</strong>
        </div>

        <div id="dlProgressActions" style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap;">
            <button type="button" id="dlCancelBtn" class="btn btn-outlined btn-sm">Batalkan</button>
            <button type="button" id="dlRetryBtn" class="btn btn-primary btn-sm" style="display:none;">Coba Lagi</button>
            <button type="button" id="dlAgainBtn" class="btn btn-tonal btn-sm" style="display:none;">Unduh Lagi</button>
            <button type="button" id="dlCloseBtn" class="btn btn-primary btn-sm" style="display:none;">Tutup</button>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    const modal = document.getElementById('downloadProgressModal');
    if (!modal) return;

    const iconEl = document.getElementById('dlProgressIcon');
    const titleEl = document.getElementById('dlProgressTitle');
    const descEl = document.getElementById('dlProgressDesc');
    const barEl = document.getElementById('dlProgressBar');
    const stageEl = document.getElementById('dlProgressStage');
    const pctEl = document.getElementById('dlProgressPct');
    const cancelBtn = document.getElementById('dlCancelBtn');
    const retryBtn = document.getElementById('dlRetryBtn');
    const againBtn = document.getElementById('dlAgainBtn');
    const closeBtn = document.getElementById('dlCloseBtn');

    let activeController = null;
    let fakeTimer = null;
    let autoCloseTimer = null;
    let lastRequest = null;
    let lastBlobUrl = null;
    let lastFilename = 'dokumen-ekspor';

    function fmtBytes(bytes) {
        if (!bytes || bytes <= 0) return '0 KB';
        if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function setProgress(pct, stageText) {
        const clamped = Math.max(0, Math.min(100, Math.round(pct)));
        barEl.style.width = clamped + '%';
        pctEl.textContent = clamped + '%';
        if (stageText !== undefined) stageEl.textContent = stageText;
    }

    function clearTimers() {
        if (fakeTimer) { clearInterval(fakeTimer); fakeTimer = null; }
        if (autoCloseTimer) { clearTimeout(autoCloseTimer); autoCloseTimer = null; }
    }

    function releaseBlob() {
        if (lastBlobUrl) {
            URL.revokeObjectURL(lastBlobUrl);
            lastBlobUrl = null;
        }
    }

    function parseFilename(disposition, fallbackUrl) {
        if (disposition) {
            const utf8Match = disposition.match(/filename\*=UTF-8''([^;\n]+)/i);
            if (utf8Match && utf8Match[1]) {
                try { return decodeURIComponent(utf8Match[1].trim()); } catch (_) {}
            }
            const plainMatch = disposition.match(/filename="?([^";\n]+)"?/i);
            if (plainMatch && plainMatch[1]) return plainMatch[1].trim();
        }
        try {
            const u = new URL(fallbackUrl, window.location.origin);
            const seg = u.pathname.split('/').filter(Boolean).pop();
            if (seg) return seg;
        } catch (_) {}
        return 'dokumen-hamp';
    }

    function triggerBrowserDownload(blobUrl, filename) {
        const a = document.createElement('a');
        a.href = blobUrl;
        a.download = filename;
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    function closeModal() {
        clearTimers();
        if (activeController) {
            try { activeController.abort(); } catch (_) {}
            activeController = null;
        }
        modal.style.display = 'none';
    }

    async function startDownload(opts) {
        clearTimers();
        releaseBlob();
        lastRequest = opts;

        const controller = new AbortController();
        activeController = controller;

        iconEl.style.background = 'var(--primary-container)';
        iconEl.style.color = 'var(--on-primary-container)';
        iconEl.innerHTML = '&#8595;';
        barEl.className = 'progress-fill';
        barEl.style.background = '';

        titleEl.textContent = opts.title || 'Menyiapkan File Ekspor...';
        descEl.textContent = opts.desc || 'Mohon tunggu, server sedang memproses dan mengemas dokumen.';
        cancelBtn.style.display = 'inline-flex';
        retryBtn.style.display = 'none';
        againBtn.style.display = 'none';
        closeBtn.style.display = 'none';

        let currentPct = 8;
        let elapsedSec = 0;
        const startedAt = Date.now();
        setProgress(currentPct, 'Memproses di server (0 dtk)...');
        modal.style.display = 'flex';

        // Fase 1: naik halus asimptotik selama server merender PDF/ZIP
        fakeTimer = setInterval(() => {
            elapsedSec += 1;
            const remaining = 68 - currentPct;
            currentPct += Math.max(0.6, remaining * 0.10);
            if (currentPct > 68) currentPct = 68;
            setProgress(currentPct, `Server sedang menyusun file (${elapsedSec} dtk)...`);
        }, 700);

        try {
            const resp = await fetch(opts.url, {
                method: 'GET',
                credentials: 'same-origin',
                signal: controller.signal,
            });

            clearTimers();

            const contentType = (resp.headers.get('content-type') || '').toLowerCase();
            if (!resp.ok || contentType.includes('text/html')) {
                if (resp.status === 401 || resp.status === 403 || contentType.includes('text/html')) {
                    throw new Error('Sesi akses Anda sudah berakhir atau tautan tidak lagi aktif. Silakan muat ulang halaman lalu coba kembali.');
                }
                throw new Error(`Server gagal menyiapkan file (HTTP ${resp.status}). Silakan coba lagi.`);
            }

            const totalBytes = Number(resp.headers.get('content-length') || 0);
            const filename = parseFilename(resp.headers.get('content-disposition'), opts.url);
            lastFilename = filename;

            let blob;
            if (resp.body && typeof resp.body.getReader === 'function') {
                const reader = resp.body.getReader();
                const chunks = [];
                let received = 0;

                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    if (value) {
                        chunks.push(value);
                        received += value.byteLength;
                        if (totalBytes > 0) {
                            const dlPct = 68 + Math.min(30, (received / totalBytes) * 30);
                            setProgress(dlPct, `Mengunduh ${fmtBytes(received)} / ${fmtBytes(totalBytes)}...`);
                        } else {
                            currentPct = Math.min(95, currentPct + 3);
                            setProgress(currentPct, `Mengunduh ${fmtBytes(received)}...`);
                        }
                    }
                }
                blob = new Blob(chunks, { type: contentType || 'application/octet-stream' });
            } else {
                setProgress(88, 'Mengunduh file...');
                blob = await resp.blob();
            }

            activeController = null;
            lastBlobUrl = URL.createObjectURL(blob);
            triggerBrowserDownload(lastBlobUrl, filename);

            iconEl.style.background = 'var(--tertiary-container)';
            iconEl.style.color = 'var(--on-tertiary-container)';
            iconEl.textContent = '✓';
            barEl.className = 'progress-fill is-success';
            setProgress(100, `Selesai (${fmtBytes(blob.size)})`);
            titleEl.textContent = 'File Berhasil Disiapkan';
            const tookMs = Date.now() - startedAt;
            descEl.textContent = tookMs >= 2500
                ? `File "${filename}" siap diunduh. Jika unduhan belum muncul otomatis, tekan "Unduh Lagi".`
                : `File "${filename}" sudah disiapkan dan diunduh ke perangkat Anda.`;
            cancelBtn.style.display = 'none';
            againBtn.style.display = 'inline-flex';
            closeBtn.style.display = 'inline-flex';

            if (tookMs < 2500) {
                autoCloseTimer = setTimeout(() => {
                    if (modal.style.display === 'flex' && !activeController) {
                        modal.style.display = 'none';
                    }
                }, 2600);
            }
        } catch (err) {
            clearTimers();
            activeController = null;
            if (err && err.name === 'AbortError') {
                modal.style.display = 'none';
                return;
            }
            iconEl.style.background = 'var(--error-container)';
            iconEl.style.color = 'var(--on-error-container)';
            iconEl.textContent = '!';
            barEl.style.background = 'var(--error)';
            setProgress(100, 'Unduhan gagal');
            titleEl.textContent = 'Gagal Mengunduh File';
            descEl.textContent = err?.message || 'Koneksi terputus saat menyiapkan file ekspor.';
            cancelBtn.style.display = 'none';
            retryBtn.style.display = 'inline-flex';
            closeBtn.style.display = 'inline-flex';
        }
    }

    document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-export-download]');
        if (!link) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        const url = link.getAttribute('href') || link.dataset.exportUrl;
        if (!url) return;

        e.preventDefault();
        if (activeController) return;

        startDownload({
            url,
            title: link.dataset.exportTitle || 'Menyiapkan File Ekspor...',
            desc: link.dataset.exportDesc || 'Mohon tunggu, server sedang menyusun dokumen Anda.',
        });
    });

    cancelBtn?.addEventListener('click', closeModal);
    closeBtn?.addEventListener('click', closeModal);
    retryBtn?.addEventListener('click', () => { if (lastRequest) startDownload(lastRequest); });
    againBtn?.addEventListener('click', () => {
        if (lastBlobUrl) triggerBrowserDownload(lastBlobUrl, lastFilename);
    });
})();
</script>
@endpush
@endonce
