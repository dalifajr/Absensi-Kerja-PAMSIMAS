(function (global) {
    'use strict';

    const MAX_DIMENSION = 1440;
    const JPEG_QUALITY = 0.78;

    function formatWibDateOnly(ymd) {
        if (!ymd || typeof ymd !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return '';
        const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const [y, m, d] = ymd.split('-');
        const idx = Math.max(0, Math.min(11, parseInt(m, 10) - 1));
        return `${d} ${bulan[idx]} ${y}`;
    }

    function toLocalYmd(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function formatWibDateTime(date) {
        const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const d = date.getDate().toString().padStart(2, '0');
        const m = bulan[date.getMonth()];
        const y = date.getFullYear();
        const hh = date.getHours().toString().padStart(2, '0');
        const mm = date.getMinutes().toString().padStart(2, '0');
        return `${d} ${m} ${y} ${hh}:${mm} WIB`;
    }

    function loadImage(file) {
        return new Promise((resolve, reject) => {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => resolve({ img, url });
            img.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error('Gagal membaca gambar: ' + file.name));
            };
            img.src = url;
        });
    }

    function wrapLines(ctx, text, maxWidth) {
        const words = String(text || '').split(/\s+/).filter(Boolean);
        if (words.length === 0) return [];
        const lines = [];
        let current = words[0];

        for (let i = 1; i < words.length; i++) {
            const test = current + ' ' + words[i];
            if (ctx.measureText(test).width <= maxWidth) {
                current = test;
            } else {
                lines.push(current);
                current = words[i];
            }
        }
        lines.push(current);
        return lines;
    }

    async function processSinglePhoto(file, meta) {
        const { img, url } = await loadImage(file);
        const canvas = document.createElement('canvas');

        try {
            let width = img.naturalWidth || img.width;
            let height = img.naturalHeight || img.height;

            if (width > MAX_DIMENSION || height > MAX_DIMENSION) {
                if (width >= height) {
                    height = Math.round((height * MAX_DIMENSION) / width);
                    width = MAX_DIMENSION;
                } else {
                    width = Math.round((width * MAX_DIMENSION) / height);
                    height = MAX_DIMENSION;
                }
            }

            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, width, height);

            // Susun baris teks watermark (Tahap + Nama Penerima + Alamat GPS Otomatis + GPS + Waktu)
            const baseFont = Math.max(16, Math.round(width * 0.022));
            const titleFont = Math.round(baseFont * 1.12);
            const padX = Math.round(width * 0.028);
            const padY = Math.round(baseFont * 0.75);
            const lineHeight = Math.round(baseFont * 1.38);
            const maxTextWidth = width - padX * 2;

            const jenisLabel = meta.jenisPekerjaan === 'sr' ? 'PEMASANGAN SR' : 'PEMASANGAN JALUR PIPA';
            const tahapSuffix = meta.tahapPekerjaan ? ` - ${meta.tahapPekerjaan}` : '';
            const headerLine = `HAMP PAMSIMAS 2026 | ${jenisLabel}${tahapSuffix}`;

            const bodyLines = [];
            ctx.font = `600 ${baseFont}px sans-serif`;

            if (meta.jenisPekerjaan === 'sr' && meta.namaPenerima) {
                bodyLines.push(...wrapLines(ctx, `Penerima: ${meta.namaPenerima}`, maxTextWidth));
            }

            const stripAdminPrefix = (s) => String(s || '').trim().replace(/^(?:desa|kelurahan|kel\.?|kecamatan|kec\.?|kabupaten|kab\.?)\s+/i, '').trim();
            const desaClean = stripAdminPrefix(meta.desaDefault || 'Tanjung Makmur');
            const kecClean = stripAdminPrefix(meta.kecamatanDefault || 'Sinar Peninjauan');

            const dedupeParts = (raw) => {
                const seen = new Map();
                const out = [];
                String(raw || '').split(',').forEach((seg) => {
                    let clean = seg.trim();
                    if (!clean) return;
                    // Koreksi otomatis desa tetangga salah deteksi OSM (Marga Mulya -> Desa Tanjung Makmur)
                    clean = clean.replace(/\b(?:desa\s+)?marga\s*mulya\b/gi, `Desa ${desaClean}`);
                    const core = stripAdminPrefix(clean).toLowerCase() || clean.toLowerCase();
                    if (seen.has(core)) {
                        const idx = seen.get(core);
                        if ((core === desaClean.toLowerCase() || core === kecClean.toLowerCase()) && clean.length > out[idx].length) {
                            out[idx] = clean;
                        }
                        return;
                    }
                    seen.set(core, out.length);
                    out.push(clean);
                });
                return out.join(', ');
            };

            let lokasiText = '';
            if (meta.gpsAddress) {
                const manual = (meta.lokasiTitik || '').trim();
                lokasiText = dedupeParts([manual, meta.gpsAddress].filter(Boolean).join(', '));
            } else {
                const lokasiParts = [];
                if (meta.lokasiTitik) lokasiParts.push(meta.lokasiTitik);
                if (meta.desaDefault) lokasiParts.push(`Desa ${meta.desaDefault}`);
                if (meta.kecamatanDefault) lokasiParts.push(`Kec. ${meta.kecamatanDefault}`);
                lokasiText = dedupeParts(lokasiParts.join(', ')) || 'Desa Tanjung Makmur, Sinar Peninjauan';
            }
            bodyLines.push(...wrapLines(ctx, `Alamat: ${lokasiText}`, maxTextWidth));

            const nowDate = new Date();
            const inputTimeStr = formatWibDateTime(nowDate);
            const tglKerja = (meta.tanggalKerja || '').trim();
            const isBackdated = tglKerja && /^\d{4}-\d{2}-\d{2}$/.test(tglKerja) && tglKerja !== toLocalYmd(nowDate);
            const timeStr = isBackdated
                ? `Tgl Kerja: ${formatWibDateOnly(tglKerja)} (Input: ${inputTimeStr})`
                : inputTimeStr;
            const gpsStr = (meta.latitude && meta.longitude)
                ? `GPS: ${Number(meta.latitude).toFixed(5)}, ${Number(meta.longitude).toFixed(5)} | ${timeStr}`
                : `Waktu: ${timeStr}`;
            bodyLines.push(...wrapLines(ctx, gpsStr, maxTextWidth));

            ctx.font = `700 ${titleFont}px sans-serif`;
            const headerLines = wrapLines(ctx, headerLine, maxTextWidth);
            const headerLineHeight = Math.round(titleFont * 1.32);

            const boxHeight = padY * 2 + (headerLines.length * headerLineHeight) + Math.round(baseFont * 0.35) + (bodyLines.length * lineHeight);
            const boxY = height - boxHeight;

            // Latar belakang gelap semi-transparan agar kontras sangat tinggi
            ctx.fillStyle = 'rgba(15, 23, 42, 0.82)';
            ctx.fillRect(0, boxY, width, boxHeight);

            // Garis aksen biru tipis di atas panel watermark
            ctx.fillStyle = '#60a5fa';
            ctx.fillRect(0, boxY, width, Math.max(3, Math.round(width * 0.004)));

            // Tulis judul watermark (multi-baris bila panjang)
            let cursorY = boxY + padY;
            ctx.font = `700 ${titleFont}px sans-serif`;
            ctx.fillStyle = '#dbeafe';
            for (const hLine of headerLines) {
                cursorY += headerLineHeight;
                ctx.fillText(hLine, padX, cursorY);
            }

            // Tulis baris detail
            ctx.font = `600 ${baseFont}px sans-serif`;
            ctx.fillStyle = '#ffffff';
            cursorY += Math.round(baseFont * 0.35);
            for (const line of bodyLines) {
                cursorY += lineHeight;
                ctx.fillText(line, padX, cursorY);
            }

            const blob = await new Promise((resolve, reject) => {
                canvas.toBlob((b) => {
                    if (b) resolve(b);
                    else reject(new Error('Gagal mengompresi foto.'));
                }, 'image/jpeg', JPEG_QUALITY);
            });

            const safeBase = (file.name || 'foto')
                .replace(/\.[^.]+$/, '')
                .replace(/[^a-zA-Z0-9_-]/g, '_')
                .slice(0, 40);
            const outFile = new File([blob], `${safeBase}_wm.jpg`, {
                type: 'image/jpeg',
                lastModified: Date.now(),
            });

            return {
                file: outFile,
                previewUrl: URL.createObjectURL(blob),
                sizeKb: Math.max(1, Math.ceil(blob.size / 1024)),
            };
        } finally {
            // Wajib lepaskan memori agar browser HP RAM 2-4GB tidak crash
            URL.revokeObjectURL(url);
            canvas.width = 0;
            canvas.height = 0;
        }
    }

    async function processPhotoQueue(fileList, meta, onProgress) {
        const files = Array.from(fileList || []);
        const results = [];

        for (let i = 0; i < files.length; i++) {
            if (typeof onProgress === 'function') {
                onProgress(i + 1, files.length, files[i].name);
            }
            const processed = await processSinglePhoto(files[i], meta);
            results.push(processed);
        }

        return results;
    }

    global.HampPhotoEngine = {
        processPhotoQueue,
        processSinglePhoto,
    };
})(window);
