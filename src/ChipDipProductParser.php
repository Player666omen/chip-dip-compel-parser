<?php

namespace Last1971\ChipDipParser;

use DiDom\Document;
use DiDom\Exceptions\InvalidSelectorException;

class ChipDipProductParser
{
    /**
     * ChipDip HTML product-page parser.
     *
     * Responsibility:
     * - receives already fetched HTML of a chipdip.ru product page
     * - extracts normalized product fields for API response/storage
     *
     * It is intentionally independent from HTTP requests and auth logic.
     */
    private Document $doc;

    public function __construct(string $html)
    {
        $this->doc = new Document($html);
    }

    /**
     * Invokable parser
     * @throws InvalidSelectorException
     */
    public function __invoke(): array
    {
        $data = [
            // “Код/артикул” — на ChipDip это часто строка вида "GRM...".
            // На вашей странице это совпадает с тем, что вы уже получали ранее.
            'code' => $this->textFirst([
                '.product_main-id span',
                '[itemprop="sku"]',
                '.product__sku',
                '.product__code',
            ]),

            // Название товара (h1 на ChipDip стабильно)
            'name' => $this->textFirst([
                'h1',
                '[itemprop="name"]',
                '.product__title',
            ]),

            // Производитель / бренд
            'producer' => $this->textFirst([
                '.brand a',
                '[itemprop="brand"]',
                '.product__brand a',
                '.product__brand',
            ]),

            // Кратность заказа
            'multiple' => $this->parseMultiple(),

            // Наличие/склады/сроки
            'quantities' => $this->parseQuantities(),

            // Цены (базовая + пороги)
            'prices' => $this->parsePrices(),

            // Все характеристики/параметры со страницы
            'characteristics' => $this->parseCharacteristics(),

            // Структурированные данные (JSON-LD), если есть
            'structured' => $this->parseJsonLd(),
        ];

        // Небольшая чистка пустых значений
        foreach (['code', 'name', 'producer'] as $k) {
            if (is_string($data[$k])) {
                $data[$k] = trim($data[$k]);
            }
            if ($data[$k] === '') {
                $data[$k] = null;
            }
        }

        return $data;
    }

    /**
     * Найти первый непустой текст по списку селекторов
     * @throws InvalidSelectorException
     */
    private function textFirst(array $selectors): string
    {
        foreach ($selectors as $sel) {
            $nodes = $this->doc->find($sel);
            if (!$nodes) continue;

            foreach ($nodes as $n) {
                $t = trim(preg_replace('/\s+/u', ' ', $n->text()));
                if ($t !== '') return $t;
            }
        }
        return '';
    }

    /**
     * Кратность заказа (если на странице указана)
     * @throws InvalidSelectorException
     */
    private function parseMultiple(): int
    {
        // Часто текст вида "Кратность заказа 5 шт." или просто "5"
        $candidates = [
            '.ordering__multiple',
            '.product__multiple',
            '.ordering-price-w .font-mini .nw',
            '.product__pack',
        ];

        $txt = $this->textFirst($candidates);

        if ($txt !== '' && preg_match('/(\d+)/u', $txt, $m)) {
            $v = (int)$m[1];
            return $v > 0 ? $v : 1;
        }

        return 1;
    }

    /**
     * Наличие/срок/склад
     * @throws InvalidSelectorException
     */
    private function parseQuantities(): array
    {
        $out = [];

        // На ChipDip бывают разные контейнеры доступности.
        // Мы берём несколько вариантов и пытаемся вытащить "число + шт."
        $nodes = $this->doc->find(
            '.item__avail, .product__avail, .availability, .product-availability, [data-avail], ' .
            '.product__availability, .availability__line, .product__stock'
        );

        if ($nodes) {
            foreach ($nodes as $n) {
                $t = trim(preg_replace('/\s+/u', ' ', $n->text()));
                if ($t === '') continue;

                $qty = null;
                $unit = 'шт.';

                if (preg_match('/([\d\s]+)\s*(шт\.|pcs|pc)/ui', $t, $m)) {
                    $qty = (int)str_replace(' ', '', $m[1]);
                    $unit = $m[2] ?: 'шт.';
                }

                if ($qty === null) continue;

                // Причина/склад/срок — всё, что остаётся после "XXXX шт."
                $reason = $t;
                $needle = preg_quote($m[1], '/') . '\s*' . preg_quote($m[2], '/');
                $reason = preg_replace('/^.*?' . $needle . '/ui', '', $reason);
                $reason = trim($reason);

                // Косметика: убрать ведущие запятые/точки
                $reason = ltrim($reason, ",;: ");

                $out[] = [
                    'quantity' => $qty,
                    'unit' => $unit,
                    'reason' => $reason,
                ];
            }
        }

        // Если не нашли — пустой массив (не ошибка)
        return $out;
    }

    /**
     * Цены и пороги (минимальная цена + скидки)
     * @throws InvalidSelectorException
     */
    private function parsePrices(): array
    {
        $prices = [];

        // Базовая цена
        $priceTxt = $this->textFirst([
            '.ordering__value',
            '.product__price',
            '[itemprop="price"]',
            '.price',
            '.product__price-value',
        ]);

        $min = $this->parseMultiple();
        $p = $this->toFloatPrice($priceTxt);

        if ($p !== null) {
            $prices[] = [
                'min' => $min > 0 ? $min : 1,
                'price' => $p,
                'valute' => 'RUB',
            ];
        }

        // Пороговые цены (скидки)
        // На ChipDip это может быть таблица или список.
        // Собираем текстовые блоки и парсим "от N ... PRICE ₽"
        $discountNodes = $this->doc->find(
            '.ordering__discount, .product__discount, .discount, .price-breaks, ' .
            '.product__prices, .price-table, .ordering__table, table.price'
        );

        if ($discountNodes) {
            foreach ($discountNodes as $dn) {
                $t = trim(preg_replace('/\s+/u', ' ', $dn->text()));
                if ($t === '') continue;

                // В одном блоке может быть несколько строк, поэтому пытаемся вытащить все совпадения
                if (preg_match_all('/от\s*([\d\s]+)\s*шт\.?.{0,20}?([\d.,]+)\s*₽/ui', $t, $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $m) {
                        $minQty = (int)str_replace(' ', '', $m[1]);
                        $price = (float)str_replace(',', '.', $m[2]);
                        if ($minQty > 0) {
                            $prices[] = [
                                'min' => $minQty,
                                'price' => $price,
                                'valute' => 'RUB',
                            ];
                        }
                    }
                }
            }
        }

        // Уникализация по min (последнее значение побеждает)
        $uniq = [];
        foreach ($prices as $row) {
            $uniq[(int)$row['min']] = $row;
        }
        ksort($uniq);

        return array_values($uniq);
    }

    private function toFloatPrice(string $txt): ?float
    {
        $t = trim($txt);
        if ($t === '') return null;

        // "7 ₽" / "7,93 ₽" / "2.90"
        if (preg_match('/([\d]+(?:[.,]\d+)?)/u', $t, $m)) {
            return (float)str_replace(',', '.', $m[1]);
        }
        return null;
    }

    /**
     * Собрать все характеристики в виде "Название" => "Значение"
     * @throws InvalidSelectorException
     */
    private function parseCharacteristics(): array
    {
        $props = [];

        // A) Табличные варианты (самый частый случай)
        $rows = $this->doc->find('table tr');
        if ($rows) {
            foreach ($rows as $tr) {
                $ths = $tr->find('th');
                $tds = $tr->find('td');

                // tr: th + td
                if ($ths && $tds) {
                    $k = $this->normText($ths[0]->text());
                    $v = $this->normText($tds[0]->text());
                    $this->putProp($props, $k, $v);
                    continue;
                }

                // tr: td + td
                if ($tds && count($tds) >= 2) {
                    $k = $this->normText($tds[0]->text());
                    $v = $this->normText($tds[1]->text());
                    $this->putProp($props, $k, $v);
                }
            }
        }

        // B) dl/dt/dd варианты
        $dts = $this->doc->find('dl dt');
        if ($dts) {
            foreach ($dts as $dt) {
                // nextSibling() может вернуть текстовый узел, поэтому пробуем найти ближайший dd
                $parent = $dt->parent();
                if ($parent) {
                    $dds = $parent->find('dd');
                    // Пытаемся сопоставить по индексу dt
                    $allDt = $parent->find('dt');
                    $idx = null;
                    if ($allDt) {
                        foreach ($allDt as $i => $item) {
                            if ($item->text() === $dt->text()) {
                                $idx = $i;
                                break;
                            }
                        }
                    }
                    if ($idx !== null && $dds && isset($dds[$idx])) {
                        $k = $this->normText($dt->text());
                        $v = $this->normText($dds[$idx]->text());
                        $this->putProp($props, $k, $v);
                    }
                }
            }
        }

        // C) “Строчные” варианты: .row с внутренними .name/.value
        $lineSelectors = [
            '.product-params__row',
            '.product__params-row',
            '.params__row',
            '.product__property',
            '.specs__row',
            '.characteristics__row',
        ];

        foreach ($lineSelectors as $sel) {
            $rows2 = $this->doc->find($sel);
            if (!$rows2) continue;

            foreach ($rows2 as $r) {
                $k = $this->textFromWithin($r, ['.name', '.param-name', '.title', '.left', 'dt']);
                $v = $this->textFromWithin($r, ['.value', '.param-value', '.val', '.right', 'dd']);

                if ($k !== '' && $v !== '') {
                    $this->putProp($props, $k, $v);
                }
            }
        }

        return $props;
    }

    private function normText(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    /**
     * Вытянуть текст из дочерних элементов
     * @throws InvalidSelectorException
     */
    private function textFromWithin($node, array $selectors): string
    {
        foreach ($selectors as $sel) {
            $found = $node->find($sel);
            if (!$found) continue;

            foreach ($found as $f) {
                $t = $this->normText($f->text());
                if ($t !== '') return $t;
            }
        }
        return '';
    }

    private function putProp(array &$props, string $k, string $v): void
    {
        $k = trim($k);
        $v = trim($v);

        if ($k === '' || $v === '') return;

        $k = rtrim($k, " \t\n\r\0\x0B:");
        $v = preg_replace('/\s+/u', ' ', $v);

        // Если ключ уже есть — складываем в массив (иногда одноимённые параметры встречаются несколько раз)
        if (array_key_exists($k, $props)) {
            if (is_array($props[$k])) {
                $props[$k][] = $v;
            } else {
                $props[$k] = [$props[$k], $v];
            }
            return;
        }

        $props[$k] = $v;
    }

    /**
     * JSON-LD иногда содержит SKU/brand/offers и др.
     * @return array
     * @throws InvalidSelectorException
     */
    private function parseJsonLd(): array
    {
        $out = [];

        $scripts = $this->doc->find('script[type="application/ld+json"]');
        if (!$scripts) return $out;

        foreach ($scripts as $s) {
            $json = trim($s->text());
            if ($json === '') continue;

            $decoded = json_decode($json, true);
            if (json_last_error() !== JSON_ERROR_NONE) continue;

            // Может быть объект или массив объектов
            if (is_array($decoded) && (isset($decoded['@type']) || isset($decoded['@context']))) {
                $out[] = $decoded;
            } elseif (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (is_array($item)) $out[] = $item;
                }
            }
        }

        return $out;
    }
}
