<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\Parser\ParserInterface;

/**
 * Cadangan parser HTML untuk PHP di bawah 8.4 (tanpa kelas Dom\HTMLDocument), hanya dipakai di lingkungan lokal.
 * Produksi memakai PHP 8.4 dengan parser bawaan Symfony.
 */
final class ParserHtmlLama implements ParserInterface
{
    public function parse(string $html, string $context = 'body'): ?\DOMNode
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $lama = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);

        return $ok ? $doc->getElementsByTagName('body')->item(0) : null;
    }
}
