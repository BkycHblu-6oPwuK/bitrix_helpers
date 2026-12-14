<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Sdk\Adapter;

use Apiship\Adapter\GuzzleAdapter;
use Beeralex\Core\Traits\Cacheable;
use Apiship\Exception\ResponseException;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Apiship\Exception\ExceptionInterface;
use GuzzleHttp\ClientInterface;

/**
 * GuzzleAdapter SDK с таймаутами HTTP и хранением токена в кеше Bitrix.
 *
 * SDK сохраняет токен в файл только если файл уже существует (is_writable) — т.е. никогда,
 * из-за чего на каждый хит выполняется лишний POST /login; ключ к тому же не различает тест/прод.
 */
class BitrixGuzzleAdapter extends GuzzleAdapter
{
    use Cacheable;

    protected const CACHE_DIR = '/beeralex/apiship/token';
    protected const TOKEN_TTL = 3600;
    protected const TOKEN_TTL_MARGIN = 300;

    public function __construct(
        string $login,
        string $password,
        bool $test,
        float $timeout = 30.0,
        float $connectTimeout = 5.0,
        ?ClientInterface $client = null,
        ?ExceptionInterface $exception = null,
        ?string $platform = null,
    ) {
        if (is_string($login) && $login && is_string($password) && $password) {
            $this->login = trim($login);
            $this->password = trim($password);
        } else {
            throw new InvalidArgumentException(
                'Property "' . get_class($this) . '::login" and "' . get_class(
                    $this
                ) . '::password" might be a non empty string.'
            );
        }

        $this->test = (bool)$test;

        $that = $this;
        $this->exception = isset($exception) ? $exception : new ResponseException();

        $options = [];

        if (isset($_SERVER['X-Tracing-Id'])) {
            $options['query'] = ['X-Tracing-Id' => $_SERVER['X-Tracing-Id']];
        }

        if ($platform) {
            $options['headers'] = ['platform' => $platform];
        }

        $handler = HandlerStack::create();
        $handler->push(
            Middleware::mapRequest(function (RequestInterface $request) use ($that) {
                return $request->withHeader('Authorization', $that->getAccessToken());
            })
        );

        $handler->push(
            Middleware::mapResponse(function (ResponseInterface $response) use ($that) {
                if ($this->accessToken && $this->tokenRequested) {
                    $this->tokenRequested = false;
                }

                $that->handleResponse($response);
                return $response;
            })
        );


        $options['handler'] = $handler;
        $options['timeout'] = $timeout;
        $options['connect_timeout'] = $connectTimeout;

        $this->client = $client ?: new Client($options);
    }

    /**
     * При промахе кеша логин выполняется
     * внутри getCached(), поэтому saveToken() не нужен.
     */
    protected function getToken()
    {
        $cacheSettings = $this->getCacheSettingsDto(
            time: static::TOKEN_TTL,
            key: $this->getTokenCacheId(),
            dir: static::CACHE_DIR
        );

        $cached = $this->getCached($cacheSettings, function () use ($cacheSettings): array {
            $loginData = $this->login();
            $token = is_object($loginData) ? (string)($loginData->accessToken ?? '') : '';
            if ($token === '') {
                throw new \RuntimeException('ApiShip: пустой accessToken в ответе /login');
            }

            // Токен живёт меньше, чем TTL кеша (+ запас) — используем, но не кешируем.
            $expires = $loginData->expires ?? null;
            $expiresAt = is_string($expires) ? strtotime($expires) : false;
            if ($expiresAt !== false && $expiresAt - time() < static::TOKEN_TTL + static::TOKEN_TTL_MARGIN) {
                $cacheSettings->abortCache = true;
            }

            return ['token' => $token];
        });

        return $cached['token'];
    }

    public function getAccessToken()
    {
        if ($this->accessToken) {
            return $this->accessToken;
        }
        if ($this->tokenRequested) {
            return '';
        }

        $this->tokenRequested = true;
        try {
            $this->accessToken = $this->getToken();
            return $this->accessToken;
        } finally {
            $this->tokenRequested = false;
        }
    }

    protected function saveToken() {}

    protected function handleResponse(ResponseInterface $response)
    {
        if ($response->getStatusCode() === 401) {
            // Токен отозван/истёк раньше срока — следующий запрос выполнит логин заново.
            $this->accessToken = null;
            $this->tokenRequested = false;
            $this->initCacheInstance();
            $cacheSettings = $this->getCacheSettingsDto(
                time: static::TOKEN_TTL,
                key: $this->getTokenCacheId(),
                dir: static::CACHE_DIR
            );
            $this->cachebleInstance->clean($cacheSettings->key, $cacheSettings->dir);
        }

        parent::handleResponse($response);
    }

    protected function getTokenCacheId(): string
    {
        return md5(($this->test ? 'test' : 'prod') . '|' . $this->login . '|' . $this->password);
    }
}
