<?php
$localOptionsFileName = 'beeralex_apiship_options.php';
$moduleDirPath = __DIR__;
$bitrixPath = $_SERVER['DOCUMENT_ROOT'] . '/bitrix';
$localPath = $_SERVER['DOCUMENT_ROOT'] . '/local';
$basePathToOptions = '/modules/beeralex.core/include/base_module_options.php';
if (file_exists($bitrixPath . $basePathToOptions)) {
    $beeralex_apiship_default_option = include $bitrixPath . $basePathToOptions;
} elseif (file_exists($localPath . $basePathToOptions)) {
    $beeralex_apiship_default_option = include $localPath . $basePathToOptions;
}

$options = \service(\Beeralex\Apiship\Options::class);
// свойство для типов плательщика, добавленных до регистрации обработчика OnPersonTypeAdd
\Beeralex\Apiship\Support\OrderPropertyInstaller::ensure();
\Beeralex\Apiship\Support\SettingsNotification::sync($options);
$missing = \Beeralex\Apiship\Support\RequiredSettings::missing($options);
if ($missing !== [] && \Beeralex\Apiship\Support\SettingsNotification::isDeliveryActive()) {
    CAdminMessage::ShowMessage([
        'TYPE' => 'ERROR',
        'MESSAGE' => 'Доставка ApiShip скрыта до заполнения обязательных настроек',
        'DETAILS' => htmlspecialcharsbx(implode(', ', $missing)),
        'HTML' => true,
    ]);
}
