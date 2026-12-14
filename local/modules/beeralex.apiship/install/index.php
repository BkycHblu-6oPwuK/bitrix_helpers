<?php

use Beeralex\Apiship\Delivery\ApiShipHandler;
use Beeralex\Apiship\Delivery\ApiShipProfile;
use Beeralex\Apiship\Support\OrderPropertyInstaller;
use Beeralex\Apiship\Admin\OrderViewBlock;
use Beeralex\Apiship\EventHandlers;
use Beeralex\Apiship\Model\OrderTable;
use Beeralex\Apiship\Model\StatusLogTable;
use Beeralex\Apiship\Model\WebhookLogTable;
use Bitrix\Main\EventManager;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Loader;

Loc::loadMessages(__FILE__);

class beeralex_apiship extends CModule
{
    public function __construct()
    {
        if (is_file(__DIR__ . '/version.php')) {
            include __DIR__ . '/version.php';
            $this->MODULE_ID           = 'beeralex.apiship';
            $this->MODULE_VERSION      = $arModuleVersion['VERSION'];
            $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
            $this->MODULE_NAME         = Loc::getMessage('BEERALEX_APISHIP_NAME');
            $this->MODULE_DESCRIPTION  = Loc::getMessage('BEERALEX_APISHIP_DESCRIPTION');
            $this->PARTNER_NAME        = 'Beeralex';
            $this->PARTNER_URI         = '#';
        } else {
            CAdminMessage::showMessage(
                (Loc::getMessage('BEERALEX_APISHIP_FILE_NOT_FOUND')) . ' version.php'
            );
        }
    }

    public function DoInstall()
    {
        global $APPLICATION;
        if ($this->checkRequirements()) {
            ModuleManager::registerModule($this->MODULE_ID);
            Loader::includeModule($this->MODULE_ID);
            Loader::includeModule('sale');
            $this->InstallDB();
            $this->InstallOrderProperties();
            $this->InstallEvents();
            $this->InstallFiles();
        } else {
            $APPLICATION->ThrowException(
                Loc::getMessage('BEERALEX_APISHIP_REQUIREMENTS_NOT_MET')
            );
        }
        $APPLICATION->IncludeAdminFile(Loc::getMessage('BEERALEX_APISHIP_INSTALL_TITLE'), __DIR__ . '/step.php');
    }

    public function checkRequirements(): bool
    {
        return version_compare(ModuleManager::getVersion('main'), '25.00.00') >= 0
            && Loader::includeModule('sale')
            && Loader::includeModule('beeralex.core');
    }

    public function InstallFiles()
    {
        CopyDirFiles(__DIR__ . '/files/bitrix/admin', $_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin', true, true);
        return true;
    }

    public function UnInstallFiles()
    {
        DeleteDirFiles(__DIR__ . '/files/bitrix/admin', $_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin');
        return true;
    }

    protected function InstallOrderProperties(): void
    {
        OrderPropertyInstaller::ensure();
    }

    public function InstallDB()
    {
        foreach ([OrderTable::class, WebhookLogTable::class, StatusLogTable::class] as $table) {
            $table::createTable();
        }

        $db = \Bitrix\Main\Application::getInstance()->getConnection();

        $indexes = [
            'beeralex_apiship_order' => [
                'ux_apiship_order_bitrix' => [
                    'columns' => 'BITRIX_ORDER_ID',
                    'unique' => true,
                ],
                'ix_apiship_order_apiship' => [
                    'columns' => 'APISHIP_ORDER_ID',
                    'unique' => false,
                ],
            ],
            'beeralex_apiship_webhook_log' => [
                'ux_apiship_wh_event' => [
                    'columns' => 'EVENT_ID',
                    'unique' => true,
                ],
                'ix_apiship_wh_order' => [
                    'columns' => 'APISHIP_ORDER_ID',
                    'unique' => false,
                ],
            ],
            'beeralex_apiship_status_log' => [
                'ix_apiship_slog_order' => [
                    'columns' => 'APISHIP_ORDER_ID',
                    'unique' => false,
                ],
            ],
        ];

        $helper = $db->getSqlHelper();
        foreach ($indexes as $table => $tableIndexes) {
            foreach ($tableIndexes as $indexName => $index) {
                if ($db->isIndexExists($table, [$index['columns']])) {
                    continue;
                }
                $db->queryExecute(sprintf(
                    'CREATE %sINDEX %s ON %s (%s)',
                    $index['unique'] ? 'UNIQUE ' : '',
                    $helper->quote($indexName),
                    $helper->quote($table),
                    $helper->quote($index['columns'])
                ));
            }
        }
    }

    public function UnInstallDB()
    {
        $connection = \Bitrix\Main\Application::getConnection();
        foreach ([StatusLogTable::class, WebhookLogTable::class, OrderTable::class] as $table) {
            if ($connection->isTableExists($table::getTableName())) {
                $table::dropTable();
            }
        }

        OrderPropertyInstaller::remove();
        \Bitrix\Main\Config\Option::delete($this->MODULE_ID);
    }

    /**
     * Службы доставки ApiShip без модуля работать не могут (класс обработчика пропадает из списка),
     * поэтому выключаем их, а не удаляем: на них ссылаются отгрузки существующих заказов.
     */
    protected function DeactivateDeliveryServices(): void
    {
        if (!Loader::includeModule('sale')) {
            return;
        }

        $services = \Bitrix\Sale\Delivery\Services\Manager::getList([
            'select' => ['ID'],
            'filter' => [
                '=ACTIVE' => 'Y',
                '@CLASS_NAME' => [
                    ApiShipHandler::class, '\\' . ApiShipHandler::class,
                    ApiShipProfile::class, '\\' . ApiShipProfile::class,
                ],
            ],
        ]);
        while ($service = $services->fetch()) {
            \Bitrix\Sale\Delivery\Services\Manager::update((int)$service['ID'], ['ACTIVE' => 'N']);
        }
    }

    public function InstallEvents()
    {
        $eventManager = EventManager::getInstance();

        $eventManager->registerEventHandler(
            'sale',
            'onSaleDeliveryHandlersClassNamesBuildList',
            $this->MODULE_ID,
            ApiShipHandler::class,
            'onSaleDeliveryHandlersClassNamesBuildList'
        );
        $eventManager->registerEventHandler(
            'main',
            'OnAdminSaleOrderViewDraggable',
            $this->MODULE_ID,
            OrderViewBlock::class,
            'onInit'
        );
        $eventManager->registerEventHandler(
            'sale',
            'OnSaleOrderSaved',
            $this->MODULE_ID,
            EventHandlers::class,
            'onSaleOrderSaved',
            50
        );
        $eventManager->registerEventHandler(
            'sale',
            'OnSaleOrderBeforeSaved',
            $this->MODULE_ID,
            EventHandlers::class,
            'onSaleOrderBeforeSaved',
            50
        );
        $eventManager->registerEventHandler(
            'sale',
            'OnPersonTypeAdd',
            $this->MODULE_ID,
            EventHandlers::class,
            'onPersonTypeAdd'
        );
    }

    public function UnInstallEvents()
    {
        $eventManager = EventManager::getInstance();
        CAdminNotify::DeleteByTag(\Beeralex\Apiship\Support\SettingsNotification::TAG_PREFIX);

        $eventManager->unRegisterEventHandler(
            'sale',
            'onSaleDeliveryHandlersClassNamesBuildList',
            $this->MODULE_ID,
            ApiShipHandler::class,
            'onSaleDeliveryHandlersClassNamesBuildList'
        );
        $eventManager->unRegisterEventHandler(
            'main',
            'OnAdminSaleOrderViewDraggable',
            $this->MODULE_ID,
            OrderViewBlock::class,
            'onInit'
        );
        $eventManager->unRegisterEventHandler(
            'sale',
            'OnSaleOrderSaved',
            $this->MODULE_ID,
            EventHandlers::class,
            'onSaleOrderSaved'
        );
        $eventManager->unRegisterEventHandler(
            'sale',
            'OnSaleOrderBeforeSaved',
            $this->MODULE_ID,
            EventHandlers::class,
            'onSaleOrderBeforeSaved'
        );
        $eventManager->unRegisterEventHandler(
            'sale',
            'OnPersonTypeAdd',
            $this->MODULE_ID,
            EventHandlers::class,
            'onPersonTypeAdd'
        );
    }

    public function DoUninstall()
    {
        global $APPLICATION;

        $context = \Bitrix\Main\Context::getCurrent();
        $request = $context->getRequest();
        Loader::includeModule($this->MODULE_ID);

        if ($request['step'] < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('BEERALEX_APISHIP_UNINSTALL_TITLE'),
                __DIR__ . '/unstep1.php'
            );
        } else {
            if ($request['savedata'] !== 'Y') {
                $this->UnInstallDB();
            }
            $this->DeactivateDeliveryServices();
            $this->UnInstallEvents();
            $this->UnInstallFiles();
            ModuleManager::unRegisterModule($this->MODULE_ID);
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('BEERALEX_APISHIP_UNINSTALL_TITLE'),
                __DIR__ . '/unstep2.php'
            );
        }
    }
}
