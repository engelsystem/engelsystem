<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\Config\Config;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\OAuth2Server\JsonWebKey;
use Engelsystem\OAuth2Server\OAuth2ServerServiceProvider;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\ServiceProviderTestCase;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(OAuth2ServerServiceProvider::class, 'register')]
#[CoversMethod(OAuth2ServerServiceProvider::class, 'createAuthorizationServer')]
#[CoversMethod(OAuth2ServerServiceProvider::class, 'createResourceServer')]
#[CoversMethod(OAuth2ServerServiceProvider::class, 'createJsonWebKey')]
#[CoversMethod(OAuth2ServerServiceProvider::class, 'cryptKey')]
#[CoversMethod(OAuth2ServerServiceProvider::class, 'getConfigOrNotFound')]
class OAuth2ServerServiceProviderTest extends ServiceProviderTestCase
{
    use HasDatabase;
    use UsesOAuth2Server;

    protected Config $config;

    public function testRegister(): void
    {
        $this->setUpOAuth2Server($this->config);

        $server = $this->app->get(AuthorizationServer::class);
        $this->assertInstanceOf(AuthorizationServer::class, $server);
        $this->assertSame($server, $this->app->get(AuthorizationServer::class));
        $this->assertInstanceOf(ResourceServer::class, $this->app->get(ResourceServer::class));

        $jsonWebKey = $this->app->get(JsonWebKey::class);
        $this->assertInstanceOf(JsonWebKey::class, $jsonWebKey);
        $this->assertSame($jsonWebKey, $this->app->get(JsonWebKey::class));
    }

    public function testRegisterRelativeKeyPath(): void
    {
        $this->setUpOAuth2Server($this->config);
        $this->app->instance('path', dirname($this->oauth2KeyPath('public.key')));
        $this->config->set('oauth2_server.public_key', 'public.key');

        $this->assertInstanceOf(ResourceServer::class, $this->app->get(ResourceServer::class));
    }

    public function testRegisterDisabled(): void
    {
        $this->setUpOAuth2Server($this->config);
        $this->config->set('oauth2_server.enabled', false);

        $this->expectException(HttpNotFound::class);
        $this->app->get(AuthorizationServer::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->config = new Config();
        $this->app->instance('config', $this->config);
    }
}
