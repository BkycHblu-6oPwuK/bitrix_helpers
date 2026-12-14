<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Enum;

enum PickupType: int
{
    case FROM_DOOR = 1;
    case SELF_DELIVERY = 2;

    public function label(): string
    {
        return match ($this) {
            static::FROM_DOOR     => 'Забор от двери',
            static::SELF_DELIVERY => 'Самозавоз (привоз на склад СД)',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $result = [];
        foreach (static::cases() as $case) {
            $result[(string)$case->value] = $case->label();
        }
        return $result;
    }
}
