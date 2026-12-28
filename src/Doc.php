<?php
namespace usualtool\Rag;
use RuntimeException;
use ZipArchive;
class Doc{
    public static function load(string $path): string{
        if (!is_file($path)) {
            throw new RuntimeException('file not found: ' . $path);
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        switch ($ext) {
            case 'md':
            case 'markdown':
            case 'txt':
            case 'text':
                return (string)file_get_contents($path);
            case 'docx':
                return self::loadDocx($path);
            case 'pdf':
                return self::loadPdf($path);
            default:
                throw new RuntimeException('unsupported file type: .' . $ext);
        }
    }
    public static function chunk(string $text, int $size = 512, int $overlap = 64): array{
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $sections = preg_split('/\n(?=#{1,6} )/', $text) ?: [$text];
        $chunks = [];
        foreach ($sections as $section) {
            $chunks = array_merge($chunks, self::splitSection(trim($section), $size, $overlap));
        }
        return array_values(array_filter($chunks, 'strlen'));
    }
    private static function splitSection(string $text, int $size, int $overlap): array{
        if (mb_strlen($text) <= $size) {
            return $text === '' ? [] : [$text];
        }
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [$text];
        $chunks = [];
        $buffer = '';
        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                continue;
            }
            if (mb_strlen($para) > $size) {
                if ($buffer !== '') {
                    $chunks[] = $buffer;
                    $buffer = '';
                }
                $chunks = array_merge($chunks, self::hardSplit($para, $size, $overlap));
                continue;
            }
            $candidate = $buffer === '' ? $para : $buffer . "\n" . $para;
            if (mb_strlen($candidate) > $size && $buffer !== '') {
                $chunks[] = $buffer;
                $buffer = $para;
            } else {
                $buffer = $candidate;
            }
        }
        if ($buffer !== '') {
            $chunks[] = $buffer;
        }
        return $chunks;
    }
    private static function hardSplit(string $text, int $size, int $overlap): array{
        $chunks = [];
        $len = mb_strlen($text);
        $pos = 0;
        while ($pos < $len) {
            $chunks[] = mb_substr($text, $pos, $size);
            if ($pos + $size >= $len) {
                break;
            }
            $pos += $size - $overlap;
        }
        return $chunks;
    }
    private static function loadDocx(string $path): string{
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('cannot open docx: ' . $path);
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('invalid docx: word/document.xml missing');
        }
        preg_match_all('/<w:p[ >].*?<\/w:p>|<w:p\/>/s', $xml, $paras);
        $lines = [];
        foreach ($paras[0] as $para) {
            preg_match_all('/<w:t[^>]*>(.*?)<\/w:t>/s', $para, $ts);
            $line = html_entity_decode(strip_tags(implode('', $ts[1])), ENT_QUOTES | ENT_XML1, 'UTF-8');
            if (trim($line) !== '') {
                $lines[] = trim($line);
            }
        }
        return implode("\n", $lines);
    }
    private static function loadPdf(string $path): string{
        if (!class_exists('\\Smalot\\PdfParser\\Parser')) {
            throw new RuntimeException('PDF support requires smalot/pdfparser: composer require smalot/pdfparser');
        }
        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($path);
        return $pdf->getText();
    }
}