<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Beeralex\Apiship\Contracts\WebhookServiceContract;
use Beeralex\Apiship\Enum\WebhookEventType;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Service\WebhookService;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;

/** @var CMain $APPLICATION */

$MODULE_ID = 'beeralex.apiship';
$POST_RIGHT = $APPLICATION->GetGroupRight($MODULE_ID);
if ($POST_RIGHT < 'R') {
    $APPLICATION->AuthForm(GetMessage('ACCESS_DENIED'));
}

Loader::includeModule($MODULE_ID);

$request = Application::getInstance()->getContext()->getRequest();
/** @var WebhookServiceContract $webhookService */
$webhookService = service(WebhookServiceContract::class);

$defaultUrl = $webhookService->getUrl();

$errors = [];
$message = '';

if ($request->isPost() && $POST_RIGHT >= 'W' && check_bitrix_sessid()) {
    $action = $request->getPost('subscribe') !== null ? 'subscribe'
        : ($request->getPost('unsubscribe') !== null ? 'unsubscribe' : '');
    try {
        if ($action === 'subscribe') {
            $webhookService->subscribeAll($defaultUrl);
            LocalRedirect($APPLICATION->GetCurPage() . '?lang=' . LANGUAGE_ID . '&done=subscribe');
        } elseif ($action === 'unsubscribe') {
            $webhookService->unsubscribeAll();
            LocalRedirect($APPLICATION->GetCurPage() . '?lang=' . LANGUAGE_ID . '&done=unsubscribe');
        }
    } catch (\Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

if ($request->get('done') === 'subscribe') {
    $message = 'Подписка на все события выполнена';
} elseif ($request->get('done') === 'unsubscribe') {
    $message = 'Подписки текущего сайта удалены';
}

$subscriptions = [];
try {
    $subscriptions = $webhookService->list();
} catch (\Throwable $e) {
    $errors[] = 'Не удалось получить список подписок: ' . $e->getMessage();
}

$byType = [];
foreach ($subscriptions as $subscription) {
    $byType[(string)($subscription['type'] ?? '')][] = $subscription;
}

$hasSecret = service(Options::class)->webhookSecret !== '';

$APPLICATION->SetTitle('ApiShip: вебхуки');
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

if ($errors) {
    CAdminMessage::ShowMessage(['MESSAGE' => implode('<br>', array_map('htmlspecialcharsbx', $errors)), 'TYPE' => 'ERROR', 'HTML' => true]);
}
if ($message !== '') {
    CAdminMessage::ShowNote($message);
}
?>
<div class="adm-detail-content-wrap">
    <div class="adm-detail-content">
        <div class="adm-detail-content-item-block">
            <table class="internal" width="100%">
                <tr class="heading">
                    <td>Событие</td>
                    <td>Статус</td>
                    <td>URL</td>
                    <td>UUID</td>
                </tr>
                <?php foreach (WebhookEventType::cases() as $type): ?>
                    <?php $items = $byType[$type->value] ?? []; ?>
                    <?php if (!$items): ?>
                        <tr>
                            <td><?= htmlspecialcharsbx($type->label()) ?><br><small><?= $type->value ?></small></td>
                            <td><span style="color:#b00">Не подписан</span></td>
                            <td></td>
                            <td></td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $headerName = (string)($item['authHeaderName'] ?? '');
                        $status = '<span style="color:#080">Подписан</span>';
                        if ((string)($item['url'] ?? '') !== $defaultUrl) {
                            $status .= '<br><small style="color:#c60">URL отличается от URL этого сайта</small>';
                        }
                        if ($headerName !== '' && strcasecmp($headerName, WebhookService::AUTH_HEADER_NAME) !== 0) {
                            $status .= '<br><small style="color:#c60">Другой заголовок авторизации: ' . htmlspecialcharsbx($headerName) . '</small>';
                        }
                        ?>
                        <tr>
                            <td><?= htmlspecialcharsbx($type->label()) ?><br><small><?= $type->value ?></small></td>
                            <td><?= $status ?></td>
                            <td><?= htmlspecialcharsbx((string)($item['url'] ?? '')) ?></td>
                            <td><?= htmlspecialcharsbx((string)($item['uuid'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </table>

            <p>
                Проверка подписи входящих вебхуков (заголовок <code><?= WebhookService::AUTH_HEADER_NAME ?></code>):
                <?= $hasSecret ? '<b style="color:#080">включена</b>' : '<b style="color:#b00">секрет не задан</b> — запросы отклоняются' ?>
            </p>

            <?php if ($POST_RIGHT >= 'W'): ?>
                <form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?lang=<?= LANGUAGE_ID ?>">
                    <?= bitrix_sessid_post() ?>
                    <p>
                        <label for="webhook_url">URL обработчика:</label><br>
                        <input type="text" id="webhook_url" size="110" readonly
                            value="<?= htmlspecialcharsbx($defaultUrl) ?>">
                        <br><small>Откройте страницу по конечному HTTPS-адресу сайта без редиректов — при редиректе ApiShip теряет заголовок авторизации.</small>
                        <br><small>Отображаются и изменяются только подписки этого сайта. Подписки других сайтов не затрагиваются.</small>
                    </p>
                    <input type="submit" name="subscribe" value="Подписаться на все события" class="adm-btn-save"
                        onclick="return confirm('Подписаться на все события для текущего сайта?');">
                    <input type="submit" name="unsubscribe" value="Отписаться от всех событий" class="adm-btn"
                        onclick="return confirm('Удалить подписки на вебхуки только текущего сайта?');">
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
