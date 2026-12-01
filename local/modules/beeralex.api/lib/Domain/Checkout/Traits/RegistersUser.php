<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\User\Auth\AuthCredentialsDto;
use Beeralex\User\Auth\Contracts\EmailAuthenticatorContract;
use Bitrix\Main\Loader;

/**
 * Регистрация покупателя при оформлении через beeralex.user вместо штатной.
 * Другая схема (по телефону, соцсети) — переопределите {@see registrationCredentials()} или registerAndLogIn().
 *
 * Требует {@see ApiCheckout} и модуль beeralex.user.
 */
trait RegistersUser
{
    protected function bootRegistersUser(): void
    {
        Loader::requireModule('beeralex.user');
    }

    /**
     * @param array $userProps NEW_EMAIL, NEW_PASSWORD, GROUP_ID и др. из штатного компонента
     * @return int ID нового пользователя
     */
    protected function registerAndLogIn($userProps)
    {
        $userData = $this->generateUserData($userProps);
        if (empty($userProps['NEW_PASSWORD'])) {
            $userProps['NEW_PASSWORD'] = $userData['NEW_PASSWORD'];
            $userProps['NEW_PASSWORD_CONFIRM'] = $userData['NEW_PASSWORD_CONFIRM'];
        }
        if (empty($userProps['GROUP_ID'])) {
            $userProps['GROUP_ID'] = $userData['GROUP_ID'];
        }

        $result = $this->attempt(
            fn() => \service(EmailAuthenticatorContract::class)->register($this->registrationCredentials($userProps, $userData)),
            'При регистрации пользователя произошла ошибка',
            'register'
        );

        if (!$result->isSuccess()) {
            $this->abortWithResult($result, 'При регистрации пользователя произошла ошибка', 'register');
        }

        return (int)$result->getData()['userId'];
    }

    /**
     * Данные для регистрации. Email и телефон берутся из значимых свойств штатного компонента
     * ($userProps: свойства с признаками «email» и «телефон»), имя и фамилия — из свойств NAME и LAST_NAME,
     * а при их отсутствии из ФИО плательщика ($generated — результат generateUserData()).
     *
     * Заказа на этом этапе ещё нет (регистрация идёт до createOrder), поэтому свойства читаются из запроса.
     */
    protected function registrationCredentials(array $userProps, array $generated): AuthCredentialsDto
    {
        $orderProps = $this->getOrderProperties();

        return new AuthCredentialsDto([
            'email'     => ($userProps['EMAIL'] ?? '') ?: ($orderProps['EMAIL']['VALUE'] ?? null),
            'phone'     => ($userProps['PHONE'] ?? '') ?: ($orderProps['PHONE']['VALUE'] ?? null),
            'password'  => $userProps['NEW_PASSWORD'],
            'name'      => ($orderProps['NAME']['VALUE'] ?? '') ?: (($generated['NEW_NAME'] ?? '') ?: null),
            'last_name' => ($orderProps['LAST_NAME']['VALUE'] ?? '') ?: (($generated['NEW_LAST_NAME'] ?? '') ?: null),
            'group'     => $userProps['GROUP_ID'],
        ]);
    }
}
