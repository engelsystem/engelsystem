<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Carbon\Carbon;
use Engelsystem\Config\Config;
use Engelsystem\Http\Request;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Grant\AuthCodeGrant;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AuthCodeGrant::class, 'validateRedirectUri')]
#[CoversMethod(AuthCodeGrant::class, 'respondToAccessTokenRequest')]
#[CoversMethod(AuthCodeGrant::class, 'issueAccessToken')]
#[CoversMethod(AuthCodeGrant::class, 'validateAuthorizationRequest')]
#[CoversMethod(AuthCodeGrant::class, 'issueAuthCode')]
class AuthCodeGrantTest extends TestCase
{
    use HasDatabase;
    use UsesOAuth2Server;

    protected Config $config;

    public function testValidateRedirectUri(): void
    {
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
        // Both requests pass the revocation check of league/oauth2-server before one of them revokes the code
        $this->app->instance(AuthCodeRepository::class, new class (new OAuth2AuthCode()) extends AuthCodeRepository {
            public function isAuthCodeRevoked(mixed $codeId): bool
            {
                return false;
            }
        });
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $code = $this->issueAuthCode($client, User::factory()->create(), ['profile']);

        $this->assertArrayHasKey('access_token', $this->exchangeAuthCode($client, $code));

        try {
            $this->exchangeAuthCode($client, $code);
            $this->fail('Expected OAuthServerException');
        } catch (OAuthServerException $e) {
            $this->assertEquals('invalid_grant', $e->getErrorType());
            $this->assertEquals('Authorization code has been used', $e->getHint());
        }

        $this->assertEquals(1, OAuth2AccessToken::count());
    }

    public function testIdToken(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['openid', 'email']]);
        $user = User::factory()->create();
        $authTime = Carbon::now()->subHour()->getTimestamp();

        $tokens = $this->issueTokens(
            $client,
            $user,
            ['openid', 'email'],
            ['nonce' => 'some-nonce'],
            ['auth_time' => $authTime]
        );

        $token = $this->parseIdToken($tokens['id_token']);
        $this->assertEquals('https://engelsystem.example.com', $token->claims()->get('iss'));
        $this->assertSame((string) $user->id, $token->claims()->get('sub'));
        $this->assertEquals([$client->identifier], $token->claims()->get('aud'));
        $this->assertEquals('some-nonce', $token->claims()->get('nonce'));
        $this->assertEquals($authTime, $token->claims()->get('auth_time'));

        /** @var OAuth2AuthCode $authCode */
        $authCode = OAuth2AuthCode::whereUserId($user->id)->first();
        $this->assertEquals('some-nonce', $authCode->nonce);
        $this->assertSame($authTime, $authCode->auth_time);
        $this->assertSame($authTime, OAuth2AccessToken::whereUserId($user->id)->first()->auth_time);
    }

    public function testIdTokenWithoutNonce(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['openid']]);
        $user = User::factory()->create();
        $this->issueTokens($client, $user, ['openid'], ['nonce' => 'other-nonce'], ['auth_time' => 1337]);

        // Parameters of the previous request are not reused
        $tokens = $this->issueTokens($client, $user, ['openid']);

        $claims = $this->parseIdToken($tokens['id_token'])->claims();
        $this->assertFalse($claims->has('nonce'));
        $this->assertFalse($claims->has('auth_time'));
    }

    public function testValidateAuthorizationRequestInvalidNonce(): void
    {
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();

        $this->expectException(OAuthServerException::class);
        $this->expectExceptionMessage('The request is missing a required parameter');

        $server->validateAuthorizationRequest(new Request([
            'response_type' => 'code',
            'client_id'     => $client->identifier,
            'nonce'         => ['foo'],
        ]));
    }

    public function testNoIdTokenWithoutOpenidScope(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['profile']]);

        $tokens = $this->issueTokens($client, User::factory()->create(), ['openid', 'profile'], ['nonce' => 'foo']);

        $this->assertNotEmpty($tokens['access_token']);
        $this->assertArrayNotHasKey('id_token', $tokens);
    }

    public function testOpenidScopeWithoutUrl(): void
    {
        $this->config->set('url', null);
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['openid']]);

        $this->expectException(OAuthServerException::class);
        $this->expectExceptionMessage('The requested scope is invalid');

        $server->validateAuthorizationRequest(new Request([
            'response_type' => 'code',
            'client_id'     => $client->identifier,
            'scope'         => 'openid',
        ]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->config = new Config(['url' => 'https://engelsystem.example.com/']);
        $this->app->instance('config', $this->config);
        $this->setUpOAuth2Server($this->config);
    }
}
