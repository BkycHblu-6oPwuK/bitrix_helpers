<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Bitrix\Sale\Order;

/**
 * Сумма наложенного платежа заказа. > 0 — наложенный платёж, 0 — заказ передаётся как оплаченный.
 *
 * - в профиле включено «все заказы наложенным платежом» — неоплаченный остаток заказа;
 * - иначе — неоплаченные платежи выбранных в настройках модуля платёжных систем;
 * - ничего не настроено — 0.
 */
class CodResolver
{
    /** @param int[] $codPaySystemIds */
    public static function sum(Order $order, ProfileConfig $config, array $codPaySystemIds): float
    {
        if ($config->codForAll) {
            return round(max(0.0, (float)$order->getPrice() - (float)$order->getSumPaid()), 2);
        }

        if ($codPaySystemIds === []) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($order->getPaymentCollection() as $payment) {
            if (!$payment->isPaid() && in_array((int)$payment->getPaymentSystemId(), $codPaySystemIds, true)) {
                $sum += (float)$payment->getSum();
            }
        }

        return round($sum, 2);
    }
}
