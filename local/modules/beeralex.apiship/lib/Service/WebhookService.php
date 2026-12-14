<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\WebhookServiceContract;
use Beeralex\Apiship\Dto\WebhookEventDto;
use Beeralex\Apiship\Repository\OrderRepository;
use Beeralex\Apiship\Repository\StatusLogRepository;
use Beeralex\Apiship\Repository\WebhookLogRepository;
use Beeralex\Apiship\StatusMapper;
use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Enum\WebhookEventType;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Options;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use function Beeralex\Apiship\log;

class WebhookService implements WebhookServiceContract
{
    protected ?string $webhookSecret = null;

    public function __construct(
        protected readonly ClientFactory $clientFactory,
        protected readonly Options $options,
        protected readonly WebhookLogRepository $webhookLogRepository,
        protected readonly OrderRepository $orderRepository,
        protected readonly StatusLogRepository $statusLogRepository,
        protected readonly StatusMapper $statusMapper,
    ) {}

    public function subscribe(string $url, string $type, array $extra = []): array
    {
        if (
            $url !== $this->getUrl()
            || (array_key_exists('url', $extra) && $extra['url'] !== $url)
            || (array_key_exists('type', $extra) && $extra['type'] !== $type)
        ) {
            throw new ApiShipException('Можно управлять вебхуками только текущего сайта');
        }
        try {
            $response = $this->clientFactory->getClient()->webhooks()->subscribe($url, $type, $extra);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
        return $response->toArray();
    }

    public function list(): array
    {
        $url = $this->getUrl();
        return array_values(array_filter(
            $this->allSubscriptions(),
            static fn(array $subscription): bool => ($subscription['url'] ?? '') === $url
        ));
    }

    public function getUrl(): string
    {
        $request = Context::getCurrent()->getRequest();
        return ($request->isHttps() ? 'https://' : 'http://') . $request->getHttpHost()
            . '/bitrix/services/main/ajax.php?action=beeralex:apiship.api.WebhookController.handle';
    }

    protected function allSubscriptions(): array
    {
        try {
            $data = $this->clientFactory->getClient()->webhooks()->list()->toArray();
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        $rows = isset($data['rows']) && is_array($data['rows']) ? $data['rows'] : $data;
        return array_values(array_filter($rows, 'is_array'));
    }

    public function unsubscribe(string $uuid): bool
    {
        foreach ($this->list() as $subscription) {
            if (($subscription['uuid'] ?? '') === $uuid) {
                $this->deleteSubscription($uuid);
                return true;
            }
        }
        throw new ApiShipException('Подписка текущего сайта не найдена');
    }

    protected function deleteSubscription(string $uuid): void
    {
        try {
            $this->clientFactory->getClient()->webhooks()->delete($uuid);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
    }

    /**
     * Чужие подписки не меняем. Свои действующие подписки и секрет сохраняем.
     */
    public function subscribeAll(string $url): void
    {
        if ($url !== $this->getUrl()) {
            throw new ApiShipException('Можно управлять вебхуками только текущего сайта');
        }
        $this->withSubscriptionsLock(function () use ($url): void {
            $types = array_column(WebhookEventType::cases(), 'value');
            $before = $this->allSubscriptions();
            foreach ($before as $subscription) {
                if (in_array($subscription['type'] ?? '', $types, true) && ($subscription['url'] ?? '') !== $url) {
                    throw new ApiShipException('Событие ' . $subscription['type']
                        . ' уже подписано на другом сайте. Чужая подписка не изменена.');
                }
            }

            $secret = $this->webhookSecret ?? $this->options->webhookSecret;
            if ($secret === '') {
                $secret = bin2hex(random_bytes(24));
                Option::set($this->options->getModuleId(), 'webhook_secret', $secret);
                $this->webhookSecret = $secret;
            }
            $extra = ['authHeaderName' => static::AUTH_HEADER_NAME, 'authHeaderValue' => $secret];
            $changed = [];
            try {
                foreach ($types as $type) {
                    $existing = array_values(array_filter(
                        $before,
                        static fn(array $item): bool => ($item['type'] ?? '') === $type
                    ));
                    if (
                        count($existing) === 1
                        && ($existing[0]['authHeaderName'] ?? '') === static::AUTH_HEADER_NAME
                        && ($existing[0]['authHeaderValue'] ?? '') === $secret
                    ) {
                        continue;
                    }
                    $changed[] = $type;
                    foreach ($existing as $subscription) {
                        $this->deleteSubscription((string)$subscription['uuid']);
                    }
                    $this->subscribe($url, $type, $extra);
                }
            } catch (\Throwable $e) {
                $this->restoreSubscriptions($before, $changed, $e);
            }
        });
    }

    /** Удаляет только подписки текущего сайта, не сбрасывая секрет. */
    public function unsubscribeAll(): void
    {
        $this->withSubscriptionsLock(function (): void {
            $before = $this->list();
            $changed = [];
            try {
                foreach ($before as $subscription) {
                    $changed[] = (string)$subscription['type'];
                    $this->deleteSubscription((string)$subscription['uuid']);
                }
            } catch (\Throwable $e) {
                $this->restoreSubscriptions($before, $changed, $e);
            }
        });
    }

    protected function withSubscriptionsLock(callable $callback): void
    {
        $connection = Application::getConnection();
        $key = 'apiship_subscriptions_' . md5($this->options->login . '|' . (int)$this->options->isTest);
        if (!$connection->lock($key, 30)) {
            throw new ApiShipException('Подписки ApiShip уже изменяются, повторите позже');
        }
        try {
            $callback();
        } finally {
            $connection->unlock($key);
        }
    }

    protected function restoreSubscriptions(array $before, array $types, \Throwable $cause): never
    {
        $errors = [];
        foreach (array_unique($types) as $type) {
            try {
                $original = array_values(array_filter(
                    $before,
                    fn(array $item): bool => ($item['type'] ?? '') === $type && ($item['url'] ?? '') === $this->getUrl()
                ));
                $current = array_values(array_filter(
                    $this->list(),
                    static fn(array $item): bool => ($item['type'] ?? '') === $type
                ));
                if ($current === $original) {
                    continue;
                }
                foreach ($current as $subscription) {
                    $this->deleteSubscription((string)$subscription['uuid']);
                }
                foreach ($original as $subscription) {
                    $this->subscribe((string)$subscription['url'], $type, array_intersect_key(
                        $subscription,
                        array_flip(['authHeaderName', 'authHeaderValue'])
                    ));
                }
            } catch (\Throwable $e) {
                $errors[] = $type . ': ' . $e->getMessage();
            }
        }
        $message = $cause->getMessage() . ($errors === []
            ? ' Исходные подписки восстановлены.'
            : ' Не удалось восстановить подписки: ' . implode('; ', $errors));
        log('ApiShip: ' . $message);
        throw new ApiShipException($message, 0, $cause);
    }

    public function isAuthorized(?string $headerValue): bool
    {
        $secret = $this->webhookSecret ?? $this->options->webhookSecret;
        return $secret !== '' && is_string($headerValue) && hash_equals($secret, $headerValue);
    }

    public function handle(WebhookEventDto $event, string $rawBody): bool
    {
        $connection = Application::getInstance()->getConnection();
        $key = 'apiship_webhook_' . md5($event->orderId !== '' ? $event->orderId : $rawBody);
        if (!$connection->lock($key, 30)) {
            throw new ApiShipException('Заказ ApiShip уже обновляется другим вебхуком');
        }
        try {
            return $this->handleLocked($event, $rawBody);
        } finally {
            $connection->unlock($key);
        }
    }

    protected function handleLocked(WebhookEventDto $event, string $rawBody): bool
    {
        $connection = Application::getConnection();
        if (!$this->webhookLogRepository->registerEvent($event, $rawBody)) {
            return false;
        }
        $connection->startTransaction();

        try {
            $apiShipOrderId = $event->orderId;
            if ($apiShipOrderId === '') {
                log('ApiShip: вебхук без orderId, событие только записано в журнал');
                $this->webhookLogRepository->markProcessed($event, $rawBody);
                $connection->commitTransaction();
                return true;
            }

            $bitrixOrderId = $this->orderRepository->getBitrixOrderId($apiShipOrderId);

            $statusAccepted = $this->orderRepository->updateFromWebhook(
                $apiShipOrderId,
                $this->buildOrderFields($event)
            );

            if ($event->isOrderStatus) {
                $this->handleOrderStatus($event, $bitrixOrderId, $statusAccepted);
            }

            $this->webhookLogRepository->markProcessed($event, $rawBody);
            $connection->commitTransaction();
            return true;
        } catch (\Throwable $e) {
            $connection->rollbackTransaction();
            try {
                $this->webhookLogRepository->markFailed($event, $rawBody, $e->getMessage());
            } catch (\Throwable $logError) {
                log('ApiShip: не удалось записать ошибку вебхука: ' . $logError->getMessage());
            }
            throw $e;
        }
    }

    /**
     * Снимок полей заказа из вебхука для beeralex_apiship_order (сырые значения; конвертацию
     * дат и логику флага изменения даты делает OrderRepository::updateFromWebhook).
     *
     * @return array<string,mixed>
     */
    protected function buildOrderFields(WebhookEventDto $event): array
    {
        return [
            'PROVIDER_NUMBER'             => $event->providerNumber,
            'CLIENT_NUMBER'              => $event->clientNumber,
            'BARCODE'                   => $event->barcode,
            'ADDITIONAL_PROVIDER_NUMBER' => $event->additionalProviderNumber,
            'RETURN_PROVIDER_NUMBER'    => $event->returnProviderNumber,
            'CHECK_URL'                 => $event->checkUrl,
            'TRACKING_URL'              => $event->trackingUrl,
            'PROVIDER_KEY'              => $event->providerKey,
            'STATUS_KEY'                => $event->statusKey,
            'STATUS_NAME'               => $event->statusName,
            'STATUS_DATE'               => $event->statusCreated,
            'PLANNED_DELIVERY_DATE'      => $event->plannedDeliveryDate,
            'PLANNED_DELIVERY_TIME_START' => $event->plannedDeliveryTimeStart,
            'PLANNED_DELIVERY_TIME_END'  => $event->plannedDeliveryTimeEnd,
        ];
    }

    /**
     * ORDER_STATUS: пишем строку в историю статусов и применяем статус к заказу/отгрузке Bitrix.
     * Событие, пришедшее позже более нового статуса (ApiShip не гарантирует порядок), только
     * попадает в историю — иначе статус заказа откатился бы назад.
     */
    protected function handleOrderStatus(WebhookEventDto $event, ?int $bitrixOrderId, bool $statusAccepted): void
    {
        $this->statusLogRepository->addFromEvent($event, $bitrixOrderId);

        $statusKey = $event->statusKey;
        if ($statusAccepted && $bitrixOrderId !== null && $statusKey !== null) {
            $this->statusMapper->applyToBitrixOrder($bitrixOrderId, $statusKey);
        }
    }
}
