<?php

namespace App\Services;

use RuntimeException;

/**
 * Penggabung dokumen PDF hasil render Dompdf (PDF 1.x dengan tabel xref standar)
 * menjadi 1 berkas PDF tunggal dengan dukungan orientasi campuran (Landscape + Portrait)
 * menggunakan hierarki Page Tree standar ISO 32000-1 (/Pages -> sub-/Pages).
 */
class PdfMergerService
{
    /**
     * Gabungkan dua atau lebih binary PDF Dompdf menjadi satu file PDF valid.
     *
     * @param  array<int, string>  $pdfBinaries
     */
    public function merge(array $pdfBinaries): string
    {
        $docs = array_values(array_filter($pdfBinaries, fn ($b) => is_string($b) && str_starts_with($b, '%PDF-')));
        if (count($docs) === 0) {
            throw new RuntimeException('Tidak ada dokumen PDF valid untuk digabungkan.');
        }
        if (count($docs) === 1) {
            return $docs[0];
        }

        $parsedDocs = [];
        $offset = 0;

        foreach ($docs as $pdf) {
            $parsed = $this->parseDompdfDocument($pdf);
            $parsed['offset'] = $offset;
            $offset += $parsed['max_id'];
            $parsedDocs[] = $parsed;
        }

        $masterPagesId = $offset + 1;
        $totalPageCount = 0;
        $childPagesRefs = [];

        foreach ($parsedDocs as $doc) {
            $totalPageCount += $doc['page_count'];
            $childPagesRefs[] = ($doc['pages_id'] + $doc['offset']) . ' 0 R';
        }

        // Bangun array final semua objek: [newId => bodyString]
        $allObjects = [];
        $rootCatalogId = $parsedDocs[0]['root_id'] + $parsedDocs[0]['offset'];
        $infoId = $parsedDocs[0]['info_id'] !== null
            ? ($parsedDocs[0]['info_id'] + $parsedDocs[0]['offset'])
            : null;

        foreach ($parsedDocs as $docIdx => $doc) {
            $docOffset = $doc['offset'];

            foreach ($doc['objects'] as $oldId => $rawBody) {
                $newId = $oldId + $docOffset;
                $body = $docOffset > 0
                    ? $this->shiftReferencesOutsideStream($rawBody, $docOffset)
                    : $rawBody;

                // Arahkan /Pages pada Catalog dokumen pertama ke Master /Pages
                if ($docIdx === 0 && $oldId === $doc['root_id']) {
                    $body = preg_replace(
                        '/\/Pages\s+\d+\s+0\s+R\b/',
                        "/Pages {$masterPagesId} 0 R",
                        $body,
                        1
                    ) ?? $body;
                }

                // Tambahkan /Parent menunjuk ke Master /Pages pada tiap sub-tree /Pages
                if ($oldId === $doc['pages_id']) {
                    $body = $this->attachParentToPagesObject($body, $masterPagesId);
                }

                $allObjects[$newId] = $body;
            }
        }

        // Buat node Master /Pages yang menampung seluruh sub-tree halaman (Landscape & Portrait)
        $allObjects[$masterPagesId] = sprintf(
            "<< /Type /Pages\n/Kids [%s]\n/Count %d\n>>",
            implode(' ', $childPagesRefs),
            $totalPageCount
        );

        ksort($allObjects);

        // Serialisasi ke PDF 1.7 dengan tabel xref offset byte yang presisi
        $out = "%PDF-1.7\n";
        $xrefOffsets = [];
        $maxObjId = $masterPagesId;

        for ($id = 1; $id <= $maxObjId; $id++) {
            if (! isset($allObjects[$id])) {
                $allObjects[$id] = 'null';
            }
            $xrefOffsets[$id] = strlen($out);
            $out .= "{$id} 0 obj\n{$allObjects[$id]}\nendobj\n";
        }

        $xrefStart = strlen($out);
        $size = $maxObjId + 1;
        $out .= "xref\n0 {$size}\n";
        $out .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxObjId; $id++) {
            $out .= sprintf("%010d 00000 n \n", $xrefOffsets[$id]);
        }

        $trailerEntries = [
            "/Size {$size}",
            "/Root {$rootCatalogId} 0 R",
        ];
        if ($infoId !== null) {
            $trailerEntries[] = "/Info {$infoId} 0 R";
        }

        $out .= "trailer\n<<\n" . implode("\n", $trailerEntries) . "\n>>\n";
        $out .= "startxref\n{$xrefStart}\n%%EOF\n";

        return $out;
    }

    /**
     * Ekstrak seluruh objek dari 1 PDF Dompdf menggunakan offset tabel xref resmi.
     *
     * @return array{
     *   objects: array<int, string>,
     *   max_id: int,
     *   root_id: int,
     *   info_id: ?int,
     *   pages_id: int,
     *   page_count: int
     * }
     */
    private function parseDompdfDocument(string $pdf): array
    {
        if (! preg_match('/startxref\s+(\d+)\s+%%EOF/s', $pdf, $sxMatch)) {
            throw new RuntimeException('Format PDF tidak memiliki penanda startxref yang valid.');
        }

        $xrefPos = (int) $sxMatch[1];
        $xrefSection = substr($pdf, $xrefPos);

        if (! preg_match('/trailer\s*<<(.*?)>>/s', $xrefSection, $trMatch)) {
            throw new RuntimeException('Trailer PDF tidak ditemukan.');
        }

        $trailer = $trMatch[1];
        if (! preg_match('/\/Root\s+(\d+)\s+0\s+R\b/', $trailer, $rootMatch)) {
            throw new RuntimeException('Referensi /Root tidak ditemukan pada trailer PDF.');
        }
        $rootId = (int) $rootMatch[1];

        $infoId = null;
        if (preg_match('/\/Info\s+(\d+)\s+0\s+R\b/', $trailer, $infoMatch)) {
            $infoId = (int) $infoMatch[1];
        }

        // Baca tabel offset tiap objek dari blok xref
        $offsets = [];
        $lines = preg_split('/\r?\n/', $xrefSection) ?: [];
        $currentId = 0;
        $remaining = 0;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === 'xref' || $trimmed === '') {
                continue;
            }
            if (str_starts_with($trimmed, 'trailer')) {
                break;
            }
            if ($remaining === 0 && preg_match('/^(\d+)\s+(\d+)$/', $trimmed, $hdr)) {
                $currentId = (int) $hdr[1];
                $remaining = (int) $hdr[2];
                continue;
            }
            if ($remaining > 0 && preg_match('/^(\d{10})\s+\d{5}\s+([nf])$/', $trimmed, $entry)) {
                if ($entry[2] === 'n') {
                    $offsets[$currentId] = (int) $entry[1];
                }
                $currentId++;
                $remaining--;
            }
        }

        if (count($offsets) === 0) {
            throw new RuntimeException('Tabel objek xref PDF kosong.');
        }

        // Urutkan berdasarkan posisi byte agar panjang slice tiap objek 100% akurat (aman terhadap isi stream biner!)
        asort($offsets);
        $orderedIds = array_keys($offsets);
        $orderedPos = array_values($offsets);
        $totalObjs = count($orderedIds);

        $objects = [];
        $maxId = 0;

        for ($i = 0; $i < $totalObjs; $i++) {
            $objId = $orderedIds[$i];
            $startByte = $orderedPos[$i];
            $endByte = ($i + 1 < $totalObjs) ? $orderedPos[$i + 1] : $xrefPos;
            $chunk = substr($pdf, $startByte, max(0, $endByte - $startByte));

            if (! preg_match('/^\s*\d+\s+0\s+obj\b\r?\n?/s', $chunk, $openMatch)) {
                continue;
            }
            $afterOpen = substr($chunk, strlen($openMatch[0]));
            $endObjPos = strrpos($afterOpen, 'endobj');
            if ($endObjPos === false) {
                continue;
            }

            $body = trim(substr($afterOpen, 0, $endObjPos));
            $objects[$objId] = $body;
            if ($objId > $maxId) {
                $maxId = $objId;
            }
        }

        if (! isset($objects[$rootId]) || ! preg_match('/\/Pages\s+(\d+)\s+0\s+R\b/', $objects[$rootId], $pagesMatch)) {
            throw new RuntimeException('Referensi /Pages pada Catalog PDF tidak ditemukan.');
        }

        $pagesId = (int) $pagesMatch[1];
        $pageCount = 1;
        if (isset($objects[$pagesId]) && preg_match('/\/Count\s+(\d+)\b/', $objects[$pagesId], $cntMatch)) {
            $pageCount = (int) $cntMatch[1];
        }

        return [
            'objects' => $objects,
            'max_id' => $maxId,
            'root_id' => $rootId,
            'info_id' => $infoId,
            'pages_id' => $pagesId,
            'page_count' => $pageCount,
        ];
    }

    /**
     * Geser seluruh indirect reference "N 0 R" pada bagian dictionary saja (TIDAK menyentuh payload biner stream!).
     */
    private function shiftReferencesOutsideStream(string $body, int $offset): string
    {
        $streamPos = strpos($body, "\nstream\n");
        if ($streamPos === false) {
            $streamPos = strpos($body, "\r\nstream\r\n");
        }
        if ($streamPos === false) {
            $streamPos = strpos($body, "\nstream\r\n");
        }

        $shiftFn = static fn (array $m): string => ((int) $m[1] + $offset) . ' 0 R';

        if ($streamPos === false) {
            return preg_replace_callback('/\b(\d+)\s+0\s+R\b/', $shiftFn, $body) ?? $body;
        }

        $dictPart = substr($body, 0, $streamPos);
        $streamAndAfter = substr($body, $streamPos);

        $shiftedDict = preg_replace_callback('/\b(\d+)\s+0\s+R\b/', $shiftFn, $dictPart) ?? $dictPart;

        return $shiftedDict . $streamAndAfter;
    }

    private function attachParentToPagesObject(string $pagesBody, int $masterPagesId): string
    {
        if (preg_match('/\/Parent\s+\d+\s+0\s+R\b/', $pagesBody)) {
            return preg_replace('/\/Parent\s+\d+\s+0\s+R\b/', "/Parent {$masterPagesId} 0 R", $pagesBody, 1) ?? $pagesBody;
        }

        return preg_replace('/\/Type\s+\/Pages\b/', "/Type /Pages\n/Parent {$masterPagesId} 0 R", $pagesBody, 1) ?? $pagesBody;
    }
}
