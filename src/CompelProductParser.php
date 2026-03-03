<?php

namespace Last1971\ChipDipParser;

use DiDom\Document;
use DiDom\Exceptions\InvalidSelectorException;

class CompelProductParser
{
    /**
     * Legacy SDS/Compel HTML parser.
     *
     * Current Compel flow is API-first (Search2/Load2 + Infosheet/Data) and
     * this parser is used only as a fallback when API data is unavailable.
     * Keep it to preserve backward compatibility for rare HTML-only cases.
     */
    private Document $doc;
    private string $url;

    public function __construct(string $html, string $url = '')
    {
        $this->doc = new Document($html);
        $this->url = $url;
    }

    /**
     * @throws InvalidSelectorException
     */
    public function __invoke(): array
    {
        return [
            'url' => $this->url !== '' ? $this->url : null,
            'code' => $this->textFirst([
                '[itemprop="sku"]',
                '.sku',
                '.product__sku',
                '.product-code',
                '.article',
            ]),
            'name' => $this->textFirst([
                'h1',
                '[itemprop="name"]',
                '.product__title',
                '.product-title',
            ]),
            'producer' => $this->textFirst([
                '[itemprop="brand"]',
                '.brand',
                '.manufacturer',
                '.product-brand',
            ]),
            'characteristics' => $this->parseCharacteristics(),
            'structured' => $this->parseJsonLd(),
        ];
    }

    /**
     * @throws InvalidSelectorException
     */
    private function textFirst(array $selectors): ?string
    {
        foreach ($selectors as $selector) {
            $nodes = $this->doc->find($selector);
            if (!$nodes) {
                continue;
            }

            foreach ($nodes as $node) {
                $text = $this->normText($node->text());
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * @throws InvalidSelectorException
     */
    private function parseCharacteristics(): array
    {
        $props = [];

        $rows = $this->doc->find('table tr');
        if ($rows) {
            foreach ($rows as $tr) {
                $th = $tr->find('th');
                $td = $tr->find('td');

                if ($th && $td) {
                    $this->putProp($props, $this->normText($th[0]->text()), $this->normText($td[0]->text()));
                    continue;
                }

                if ($td && count($td) >= 2) {
                    $this->putProp($props, $this->normText($td[0]->text()), $this->normText($td[1]->text()));
                }
            }
        }

        $dls = $this->doc->find('dl');
        if ($dls) {
            foreach ($dls as $dl) {
                $dts = $dl->find('dt');
                $dds = $dl->find('dd');
                if (!$dts || !$dds) {
                    continue;
                }

                foreach ($dts as $idx => $dt) {
                    if (!isset($dds[$idx])) {
                        continue;
                    }
                    $this->putProp($props, $this->normText($dt->text()), $this->normText($dds[$idx]->text()));
                }
            }
        }

        $lineSelectors = [
            '.specs__row',
            '.characteristics__row',
            '.product-params__row',
            '.params__row',
            '.property',
        ];

        foreach ($lineSelectors as $selector) {
            $nodes = $this->doc->find($selector);
            if (!$nodes) {
                continue;
            }

            foreach ($nodes as $row) {
                $k = $this->textFromWithin($row, ['.name', '.title', '.label', '.left', 'dt']);
                $v = $this->textFromWithin($row, ['.value', '.val', '.right', '.text', 'dd']);

                if ($k !== '' && $v !== '') {
                    $this->putProp($props, $k, $v);
                }
            }
        }

        return $props;
    }

    /**
     * @throws InvalidSelectorException
     */
    private function textFromWithin($node, array $selectors): string
    {
        foreach ($selectors as $selector) {
            $found = $node->find($selector);
            if (!$found) {
                continue;
            }

            foreach ($found as $f) {
                $text = $this->normText($f->text());
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return '';
    }

    private function putProp(array &$props, string $key, string $value): void
    {
        $key = rtrim(trim($key), ':');
        $value = trim($value);
        if ($key === '' || $value === '') {
            return;
        }

        if (array_key_exists($key, $props)) {
            if (is_array($props[$key])) {
                $props[$key][] = $value;
            } else {
                $props[$key] = [$props[$key], $value];
            }
            return;
        }

        $props[$key] = $value;
    }

    /**
     * @throws InvalidSelectorException
     */
    private function parseJsonLd(): array
    {
        $out = [];
        $scripts = $this->doc->find('script[type="application/ld+json"]');
        if (!$scripts) {
            return $out;
        }

        foreach ($scripts as $script) {
            $raw = trim($script->text());
            if ($raw === '') {
                continue;
            }

            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }

            if (is_array($decoded) && (isset($decoded['@type']) || isset($decoded['@context']))) {
                $out[] = $decoded;
                continue;
            }

            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (is_array($item)) {
                        $out[] = $item;
                    }
                }
            }
        }

        return $out;
    }

    private function normText(string $text): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
