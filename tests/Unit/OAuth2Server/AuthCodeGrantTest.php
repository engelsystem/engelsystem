<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\Config\Config;
use Engelsystem\Http\Request;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\UserEntity;
use Engelsystem\OAuth2Server\Grant\AuthCodeGrant;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AuthCodeGrant::class, 'validateRedirectUri')]
#[CoversMethod(AuthCodeGrant::class, 'respondToAccessTokenRequest')]
#[CoversMethod(AuthCodeGrant::class, 'issueAccessToken')]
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

    public function testRespondToAccessTokenRequestCodeUsedInParallel(): void
    {
        $this->initDatabase();
        $config = new Config();
        $this->app->instance('config', $config);
        // Both requests pass the revocation check of league/oauth2-server before one of them revokes the code
        $this->app->instance(AuthCodeRepository::class, new class (new OAuth2AuthCode()) extends AuthCodeRepository {
            public function isAuthCodeRevoked(mixed $codeId): bool
            {
                return false;
            }
        });
        $this->setUpOAuth2Server($config);
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['redirect_uris' => ['https://example.com/callback']]);

        $authRequest = $server->validateAuthorizationRequest(new Request([
            'response_type' => 'code',
            'client_id'     => $client->identifier,
            'redirect_uri'  => 'https://example.com/callback',
            'scope'         => 'profile',
        ]));
        $authRequest->setUser(new UserEntity(User::factory()->create()));
        $authRequest->setAuthorizationApproved(true);
        $location = $server->completeAuthorizationRequest($authRequest, new PsrResponse())->getHeaderLine('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $tokenRequest = (new Request())->withParsedBody([
            'grant_type'    => 'authorization_code',
            'code'          => $query['code'],
            'redirect_uri'  => 'https://example.com/callback',
            'client_id'     => $client->identifier,
            'client_secret' => 'secret',
        ]);

        $response = $server->respondToAccessTokenRequest($tokenRequest, new PsrResponse());
        $this->assertEquals(200, $response->getStatusCode());

        try {
            $server->respondToAccessTokenRequest($tokenRequest, new PsrResponse());
            $this->fail('Expected OAuthServerException');
        } catch (OAuthServerException $e) {
            $this->assertEquals('invalid_grant', $e->getErrorType());
            $this->assertEquals('Authorization code has been used', $e->getHint());
        }

        $this->assertEquals(1, OAuth2AccessToken::count());
    }
}
