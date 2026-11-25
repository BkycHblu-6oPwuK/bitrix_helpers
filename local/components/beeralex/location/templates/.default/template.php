<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

/**
 * Компонент отдаёт данные, а не разметку: результат в $arResult и в значении, которое возвращает
 * IncludeComponent. Шаблон проекта (result_modifier / component_epilog) формирует нужный вывод.
 */
