<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Services;

use Bitrix\Main\Request;
use Bitrix\Main\Type\IRequestFilter;

class RequestService
{
    /**
     * Записывает значения в объект запроса Bitrix.
     *
     * $request (Request -> ParameterDictionary) доступен только на чтение:
     * offsetSet()/setValues() бросают NotSupportedException. Единственный штатный
     * способ модифицировать значения — addFilter(), который внутри вызывает
     * защищённый setValuesNoDemand() в обход readonly-механизма.
     *
     * ВАЖНО: Request::addFilter() переопределён и вызывает фильтр со
     * структурой ['get' => ..., 'post' => ..., 'files' => ..., 'cookie' => ...,
     * 'json' => ...], после чего пересобирает общий набор values из get + post.
     * Поэтому значения нужно подмешивать именно в ветку 'post', иначе они
     * будут затёрты. Дополнительно поддерживаем «плоский» вызов из
     * Request::addFilter() ради совместимости.
     *
     * @param array $values Ассоциативный массив [имя_параметра => значение]
     */
    public function setRequestValues(Request $request, array $values): void
    {
        if (empty($values)) {
            return;
        }

        $request->addFilter(new class($values) implements IRequestFilter {
            /** @var array */
            private $overrides;

            public function __construct(array $overrides)
            {
                $this->overrides = $overrides;
            }

            public function filter(array $values)
            {
                // Вызов из HttpRequest::addFilter() — структура по источникам.
                if (array_key_exists('post', $values)) {
                    $values['post'] = array_merge((array)$values['post'], $this->overrides);
                    return $values;
                }

                // Плоский вызов из Request::addFilter().
                return array_merge($values, $this->overrides);
            }
        });
    }
}
