<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Beeralex\Apiship\Options;
use Beeralex\Apiship\Support\Concerns\ReadsOrderProperties;
use Bitrix\Main\UserTable;
use Bitrix\Sale\Order;
use Bitrix\Sale\EntityPropertyValue;
use Bitrix\Sale\PropertyValueCollectionBase;

class RecipientReader
{
    use ReadsOrderProperties;

    public function __construct(
        protected readonly Options $options,
        protected readonly OrderAddressReader $address,
    ) {}

    /** @return array<string,mixed> */
    public function read(Order $order): array
    {
        $p = $order->getPropertyCollection();

        return $this->address->read($order) + [
            'contactName' => $this->contactName($p, (int)$order->getUserId()),
            'phone'       => PhoneNormalizer::normalize(
                $this->propertyValue($p, $this->options->propPhone) ?? $this->value($p->getPhone())
            ),
            // свойства с флагами «Является e-mail» / «Является индексом», код — запасной вариант
            'email'       => $this->value($p->getUserEmail()) ?? $this->propertyValue($p, 'EMAIL'),
            'postIndex'   => $this->value($p->getDeliveryLocationZip()) ?? $this->propertyValue($p, 'ZIP'),
        ];
    }

    protected function value(?EntityPropertyValue $property): ?string
    {
        $value = $property?->getValue();
        return is_scalar($value) && trim((string)$value) !== '' ? trim((string)$value) : null;
    }

    protected function contactName(PropertyValueCollectionBase $p, int $userId): string
    {
        $name = $this->propertyValue($p, $this->options->propFio)
            ?? $this->value($p->getPayerName())
            ?? trim(($this->propertyValue($p, 'NAME') ?? '') . ' ' . ($this->propertyValue($p, 'LAST_NAME') ?? ''));

        if ($name === '' && $userId > 0) {
            $user = UserTable::getById($userId)->fetch() ?: [];
            $name = trim(($user['NAME'] ?? '') . ' ' . ($user['LAST_NAME'] ?? ''));
        }

        return $name;
    }
}
