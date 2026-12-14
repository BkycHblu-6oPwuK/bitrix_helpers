<?php
$basePath = '/modules/beeralex.apiship/admin/beeralex_apiship_webhooks.php';
$localPath = $_SERVER['DOCUMENT_ROOT'] . '/local' . $basePath;
$bitrixPath = $_SERVER['DOCUMENT_ROOT'] . '/bitrix' . $basePath;
if (file_exists($localPath)) {
    require_once $localPath;
} elseif (file_exists($bitrixPath)) {
    require_once $bitrixPath;
}
