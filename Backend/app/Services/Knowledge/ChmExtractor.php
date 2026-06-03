<?php
declare(strict_types=1);

namespace App\Services\Knowledge;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Extrae el contenido de un archivo .chm a chunks de texto listos para indexar.
 *
 * Un .chm es HTML comprimido (LZX). No se puede leer en crudo: se descomprime
 * con la herramienta del sistema `extract_chmLib` (paquete `libchm-bin` /
 * `chmlib` en Debian/Ubuntu). Instalala en el servidor:
 *
 *     sudo apt-get install libchm-bin
 *
 * Flujo: descomprime a un temporal -> recorre los .htm/.html -> limpia el HTML
 * a texto -> parte cada pagina en chunks por tamano respetando parrafos.
 */
final class ChmExtractor
{
    /** Tamano objetivo de cada chunk en caracteres (~500-700 tokens). */
    private const CHUNK_CHARS = 2200;
    /** Solapamiento entre chunks para no cortar contexto a la mitad. */
    private const CHUNK_OVERLAP = 250;

    /**
     * @return array<int, array{title: string, path: string, content: string}>
     */
    public function extract(string $chmPath): array
    {
        if (!is_file($chmPath)) {
            throw new RuntimeException("CHM no encontrado: {$chmPath}");
        }

        $tmp = sys_get_temp_dir() . '/chm_' . bin2hex(random_bytes(6));
        mkdir($tmp, 0700, true);

        try {
            $this->decompress($chmPath, $tmp);

            $chunks = [];
            foreach ($this->htmlFiles($tmp) as $file) {
                $raw  = (string) file_get_contents($file);
                $html = $this->normalizeEncoding($raw);   // UTF-8 garantizado desde aqui
                $title = $this->extractTitle($html);
                $text = $this->htmlToText($html);
                if (trim($text) === '') {
                    continue;
                }

                $relPath = ltrim(str_replace($tmp, '', $file), '/\\');
                foreach ($this->chunkText($text) as $piece) {
                    $chunks[] = [
                        'title'   => mb_scrub($title !== '' ? $title : $relPath, 'UTF-8'),
                        'path'    => $relPath,
                        'content' => mb_scrub($piece, 'UTF-8'),
                    ];
                }
            }

            return $chunks;
        } finally {
            $this->rrmdir($tmp);
        }
    }

    private function decompress(string $chmPath, string $dest): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->decompressWindows($chmPath, $dest);
            return;
        }

        $proc = new Process(['extract_chmLib', $chmPath, $dest]);
        $proc->setTimeout(120);
        $proc->run();
        if (!$proc->isSuccessful()) {
            throw new RuntimeException(
                'extract_chmLib fallo. ¿Esta instalado libchm-bin? (' . trim($proc->getErrorOutput()) . ')',
            );
        }
    }

    private function decompressWindows(string $chmPath, string $dest): void
    {
        // 7-Zip es mucho mas fiable que hh.exe para extraer CHM en Windows moderno.
        $sevenZip = null;
        foreach ([
            'C:\\Program Files\\7-Zip\\7z.exe',
            'C:\\Program Files (x86)\\7-Zip\\7z.exe',
        ] as $candidate) {
            if (is_file($candidate)) {
                $sevenZip = $candidate;
                break;
            }
        }

        if ($sevenZip !== null) {
            $proc = new Process([$sevenZip, 'x', $chmPath, '-o' . $dest, '-y']);
            $proc->setTimeout(120);
            $proc->run();
            if (!$proc->isSuccessful()) {
                throw new RuntimeException(
                    '7-Zip fallo al extraer el CHM: ' . trim($proc->getErrorOutput()),
                );
            }
            return;
        }

        // Fallback: hh.exe (nativo, pero puede devolver exit 0 sin extraer nada).
        $proc = new Process(['hh.exe', '-decompile', $dest, $chmPath]);
        $proc->setTimeout(120);
        $proc->run();
        if (!$proc->isSuccessful()) {
            throw new RuntimeException(
                'hh.exe fallo al extraer el CHM (' . trim($proc->getErrorOutput()) . '). '
                . 'Instala 7-Zip en C:\\Program Files\\7-Zip\\ para mayor compatibilidad.',
            );
        }
    }

    /** @return array<int, string> rutas absolutas de archivos html */
    private function htmlFiles(string $root): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            $ext = strtolower($f->getExtension());
            if (in_array($ext, ['htm', 'html'], true)) {
                $out[] = $f->getPathname();
            }
        }
        sort($out);

        return $out;
    }

    private function extractTitle(string $html): string
    {
        if (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
            return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return '';
    }

    /** Detecta el encoding del HTML crudo y lo convierte a UTF-8. */
    private function normalizeEncoding(string $html): string
    {
        $enc = mb_detect_encoding($html, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'Windows-1252';
        if ($enc !== 'UTF-8') {
            $html = mb_convert_encoding($html, 'UTF-8', $enc);
        }
        return $html;
    }

    private function htmlToText(string $html): string
    {
        // Fuera script/style/nav/etc.
        $html = preg_replace('/<(script|style|head|nav|noscript)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        // Saltos legibles en bloques.
        $html = preg_replace('/<(br|\/p|\/div|\/tr|\/h[1-6]|\/li)\s*>/i', "\n", $html) ?? $html;

        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Parte por parrafos hasta llenar CHUNK_CHARS, con solapamiento.
     *
     * @return array<int, string>
     */
    private function chunkText(string $text): array
    {
        $paras = preg_split('/\n{2,}/', $text) ?: [$text];
        $chunks = [];
        $buf = '';

        foreach ($paras as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            if (mb_strlen($buf) + mb_strlen($p) + 2 > self::CHUNK_CHARS && $buf !== '') {
                $chunks[] = $buf;
                $tail = mb_substr($buf, max(0, mb_strlen($buf) - self::CHUNK_OVERLAP));
                $buf = $tail . "\n\n" . $p;
            } else {
                $buf = $buf === '' ? $p : $buf . "\n\n" . $p;
            }
        }
        if (trim($buf) !== '') {
            $chunks[] = $buf;
        }

        return $chunks;
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
