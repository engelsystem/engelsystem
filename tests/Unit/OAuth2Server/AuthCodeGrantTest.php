<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\Config\Config;
use Engelsystem\Http\Request;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Grant\AuthCodeGrant;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AuthCodeGrant::class, 'validateRedirectUri')]
class AuthCodeGrantTest extends TestCase
{
    use HasDatabase;
    use UsesOAuth2Server;

    public function testValidateRedirectUri(): void
    {
        $this->initDatabase();
        $config = new Config();
        $this->app->instance('config', $config);
        $this->setUpOAuth2Server($config);
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create([
            'redirect_uris' => ['https://example.com/callback', 'http://127.0.0.1:8080/callback'],
        ]);
        $query = ['response_type' => 'code', 'client_id' => $client->identifier];

        $authRequest = $server->validateAuthorizationRequest(
            new Request($query + ['redirect_uri' => 'http://127.0.0.1:8080/callback'])
        );
        $this->assertEquals('http://127.0.0.1:8080/callback', $authRequest->getRedirectUri());

        // Ports of loopback addresses are matched exactly too
        $this->expectException(OAuthServerException::class);
        $this->expectExceptionMessage('Client authentication failed');
        $query['redirect_uri'] = 'http://127.0.0.1:1234/callback';
        $server->validateAuthorizationRequest(new Request($query));
    }
}
