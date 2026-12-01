<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Exception;

/**
 * Ответ уже записан в ApiResult, дальше штатную обработку компонента продолжать нельзя.
 *
 * Штатный showAjaxAnswer() печатает JSON и вызывает die(). В API-режиме ответ идёт через ApiResult,
 * поэтому die() заменён этим исключением: оно прерывает цепочку вызовов компонента и перехватывается
 * в ApiCheckout::executeComponent(). Не перехватывайте его в своём коде.
 */
final class CheckoutResponseSent extends \RuntimeException
{
}
