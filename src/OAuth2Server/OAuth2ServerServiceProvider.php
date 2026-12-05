<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server;

use DateInterval;
use Engelsystem\Config\Config;
use Engelsystem\Container\ServiceProvider;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\OAuth2Server\Grant\AuthCodeGrant;
use Engelsystem\OAuth2Server\Grant\RefreshTokenGrant;
use Engelsystem\OAuth2Server\Repository\AccessTokenRepository;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use Engelsystem\OAuth2Server\Repository\ClientRepository;
use Engelsystem\OAuth2Server\Repository\RefreshTokenRepository;
use Engelsystem\OAuth2Server\Repository\ScopeRepository;
use Engelsystem\OAuth2Server\ResponseType\IdTokenResponse;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\ResourceServer;

class OAuth2ServerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Resolved lazily as config from the database is only available after booting
        $this->app->singleton(AuthorizationServer::class, fn() => $this->createAuthorizationServer());
        $this->app->singleton(ResourceServer::class, fn() => $this->createResourceServer());
        $this->app->singleton(JsonWebKey::class, fn() => $this->createJsonWebKey());
    }

    protected function createAuthorizationServer(): AuthorizationServer
    {
        $config = $this->getConfigOrNotFound();

        $server = new AuthorizationServer(
            $this->app->make(ClientRepository::class),
            $this->app->make(AccessTokenRepository::class),
            $this->app->make(ScopeRepository::class),
            $this->cryptKey($config['private_key']),
            $config['encryption_key'],
            new IdTokenResponse(
                rtrim((string) $this->app->get('config')->get('url'), '/'),
                $this->app->get(JsonWebKey::class)->getKeyId()
            )
        );

        $refreshTokenRepository = $this->app->make(RefreshTokenRepository::class);
        $accessTokenTtl = new DateInterval('PT' . (int) $config['access_token_ttl'] . 'S');
        $refreshTokenTtl = new DateInterval('PT' . (int) $config['refresh_token_ttl'] . 'S');

        $authCodeGrant = new AuthCodeGrant(
            $this->app->make(AuthCodeRepository::class),
            $refreshTokenRepository,
            new DateInterval('PT10M')
        );
        $authCodeGrant->setRefreshTokenTTL($refreshTokenTtl);
        $server->enableGrantType($authCodeGrant, $accessTokenTtl);

        $refreshTokenGrant = new RefreshTokenGrant($refreshTokenRepository);
        $refreshTokenGrant->setRefreshTokenTTL($refreshTokenTtl);
        $server->enableGrantType($refreshTokenGrant, $accessTokenTtl);

        return $server;
    }

    protected function createResourceServer(): ResourceServer
    {
        $config = $this->getConfigOrNotFound();

        return new ResourceServer(
            $this->app->make(AccessTokenRepository::class),
            $this->cryptKey($config['public_key'])
        );
    }

    protected function createJsonWebKey(): JsonWebKey
    {
        return new JsonWebKey($this->cryptKey($this->getConfigOrNotFound()['public_key']));
    }

    protected function cryptKey(string $path): CryptKey
    {
        return new CryptKey(str_starts_with($path, '/') ? $path : $this->app->get('path') . '/' . $path);
    }

    /**
     * The OAuth2 controllers resolve the servers and keys on construction, before ChecksOAuth2ServerEnabled runs
     */
    protected function getConfigOrNotFound(): array
    {
        /** @var Config $config */
        $config = $this->app->get('config');
        $serverConfig = $config->get('oauth2_server', []);

        if (empty($serverConfig['enabled'])) {
            throw new HttpNotFound();
        }

        return $serverConfig;
    }
}
