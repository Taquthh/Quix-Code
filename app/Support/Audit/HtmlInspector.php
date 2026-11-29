<?php

declare(strict_types=1);

namespace App\Support\Audit;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/** Membaca HTML halaman publik: tautan `<a href>`, semua `id`, dan teks yang terlihat pembaca (T6-10). */
class HtmlInspector
{
    /**
     * @return array{links: list<string>, ids: list<string>, text: string}
     */
    public static function inspect(string $html): array
    {
        if (trim($html) === '') {
            return ['links' => [], 'ids' => [], 'text' => ''];
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);

        $links = [];
        $anchors = $xpath->query('//a[@href]');
        foreach ($anchors === false ? [] : $anchors as $anchor) {
            if ($anchor instanceof DOMElement) {
                $links[] = trim($anchor->getAttribute('href'));
            }
        }

        $ids = [];
        $withIds = $xpath->query('//*[@id]');
        foreach ($withIds === false ? [] : $withIds as $element) {
            if ($element instanceof DOMElement) {
                $ids[] = $element->getAttribute('id');
            }
        }

        $parts = [];
        $texts = $xpath->query('//body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::noscript) and not(ancestor::svg) and not(ancestor::template)]');
        foreach ($texts === false ? [] : $texts as $node) {
            if ($node instanceof DOMNode) {
                $value = trim((string) $node->nodeValue);

                if ($value !== '') {
                    $parts[] = $value;
                }
            }
        }

        return [
            'links' => $links,
            'ids' => array_values(array_unique($ids)),
            'text' => implode(' ', $parts),
        ];
    }
}
