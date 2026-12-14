<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Beeralex\Apiship\Dto\ShipmentLine;
use Beeralex\Apiship\Exception\ApiShipValidationException;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Support\Concerns\ConvertsUnits;
use Beeralex\Core\Service\UrlService;
use Bitrix\Iblock\ElementTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use function Beeralex\Apiship\log;

class OrderItemsMapper
{
    use ConvertsUnits;

    public function __construct(protected readonly Options $options) {}

    /**
     * items.cost — полная цена единицы; сумму к получению раскладывает CodDistributor.
     *
     * @param ShipmentLine[] $lines
     * @return array<int,array<string,mixed>>
     */
    public function map(array $lines): array
    {
        $seller = $this->options->sender;
        $items = [];
        $defaults = [
            'length' => $this->options->defaultLength,
            'width'  => $this->options->defaultWidth,
            'height' => $this->options->defaultHeight,
        ];
        $articles = $this->readArticles($lines);

        foreach ($lines as $line) {
            $basketItem = $line->basketItem;
            $dims = $line->dimensionsOrDefault($defaults);
            $vat = $basketItem->getVatRate();
            $name = (string)$basketItem->getField('NAME');
            $quantity = (int)round($line->quantity);
            $price = $line->price;
            $weight = $line->weightOrDefault($this->options->defaultWeight);

            // ApiShip принимает только целое количество: дробную позицию (весовой товар)
            // передаём одной единицей на всю сумму и вес.
            if (abs($line->quantity - $quantity) > 1e-6) {
                $name .= ' (' . rtrim(rtrim(number_format($line->quantity, 3, '.', ''), '0'), '.') . ' '
                    . ((string)$basketItem->getField('MEASURE_NAME') ?: 'ед.') . ')';
                $price = round($line->price * $line->quantity, 2);
                $weight = max(1, (int)ceil($weight * $line->quantity));
                $quantity = 1;
            }

            $items[] = [
                'description'  => $name,
                'articul'      => $articles[(int)$basketItem->getProductId()] ?? (string)$basketItem->getField('PRODUCT_XML_ID'),
                'quantity'     => $quantity,
                'cost'         => $price,
                'assessedCost' => $price,
                'costVat'      => static::vatToPercent($vat === null ? null : (float)$vat),
                'weight'       => $weight,
                'length'       => static::mmToCm($dims[0]),
                'width'        => static::mmToCm($dims[1]),
                'height'       => static::mmToCm($dims[2]),
                'url'          => $this->itemUrl((string)$basketItem->getField('DETAIL_PAGE_URL')),
                'companyName'  => $seller['companyName'] ?? null,
                'companyInn'   => $seller['companyInn'] ?? null,
                'companyPhone' => PhoneNormalizer::normalize($seller['phone'] ?? null),
            ];
        }

        return $items;
    }

    /** @param ShipmentLine[] $lines @return array<int,string> */
    protected function readArticles(array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            $id = (int)$line->basketItem->getProductId();
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        Loader::requireModule('iblock');
        $articles = $this->readArticleProperties(array_values($ids));
        $missing = array_values(array_diff($ids, array_keys($articles)));
        if ($missing === []) {
            return $articles;
        }

        Loader::requireModule('catalog');
        $parents = \CCatalogSku::getProductList($missing);
        if (!$parents) {
            return $articles;
        }

        $parentIds = array_unique(array_map(static fn(array $parent): int => (int)$parent['ID'], $parents));
        $parentArticles = $this->readArticleProperties(array_values($parentIds));
        foreach ($parents as $offerId => $parent) {
            $parentId = (int)$parent['ID'];
            if (isset($parentArticles[$parentId])) {
                $articles[(int)$offerId] = $parentArticles[$parentId];
            }
        }

        return $articles;
    }

    /** @param int[] $ids @return array<int,string> */
    protected function readArticleProperties(array $ids): array
    {
        $groups = [];
        $elements = ElementTable::getList([
            'select' => ['ID', 'IBLOCK_ID'],
            'filter' => ['@ID' => $ids],
        ]);
        while ($element = $elements->fetch()) {
            $groups[(int)$element['IBLOCK_ID']][] = (int)$element['ID'];
        }

        $articles = [];
        $code = $this->options->productArticleProperty;
        foreach ($groups as $iblockId => $elementIds) {
            $properties = [];
            \CIBlockElement::GetPropertyValuesArray(
                $properties,
                $iblockId,
                ['ID' => $elementIds],
                ['CODE' => $code],
                ['GET_RAW_DATA' => 'Y']
            );
            foreach ($properties as $elementId => $elementProperties) {
                $value = $elementProperties[$code]['VALUE'] ?? null;
                $values = is_array($value) ? $value : [$value];
                $values = array_values(array_filter(
                    $values,
                    static fn($v) => $v !== null && $v !== false && (!is_scalar($v) || trim((string)$v) !== '')
                ));
                if (count($values) > 1 || ($values !== [] && !is_scalar($values[0]))) {
                    throw new ApiShipValidationException("Свойство артикула {$code} товара #{$elementId} должно содержать одно значение");
                }
                if ($values !== []) {
                    $articles[(int)$elementId] = trim((string)$values[0]);
                }
            }
        }

        return $articles;
    }

    protected function itemUrl(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        if (preg_match('~^https?://~i', $path)) {
            $url = $path;
        } else {
            $host = (string)Option::get('main', 'server_name', '');
            if ($host === '') {
                log('ApiShip: ссылка на товар не передана: не задан адрес сайта');
                return null;
            }
            $url = 'https://' . $host . $path;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || !filter_var($url, FILTER_VALIDATE_URL)) {
            log('ApiShip: ссылка на товар не передана: некорректный URL');
            return null;
        }

        $host = strtolower(trim(rtrim($host, '.'), '[]'));
        $localDomain = $host === 'localhost'
            || preg_match('/\.(localhost|local|test|invalid)$/', $host);
        $localIp = filter_var($host, FILTER_VALIDATE_IP)
            && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if ($localDomain || $localIp) {
            log('ApiShip: ссылка на товар не передана: указан локальный адрес сайта');
            return null;
        }

        return \service(UrlService::class)->cleanUrl($url);
    }
}
