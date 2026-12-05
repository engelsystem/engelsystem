<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\OAuth2;

use Engelsystem\Controllers\OAuth2\DiscoveryController;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\Http\Response;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\Test\Unit\Controllers\ControllerTestCase;
use Engelsystem\Test\Unit\OAuth2Server\UsesOAuth2Server;
use Lcobucci\JWT\Encoding\JoseEncoder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(DiscoveryController::class, '__construct')]
#[CoversMethod(DiscoveryController::class, 'openidConfiguration')]
#[CoversMethod(DiscoveryController::class, 'jwks')]
#[CoversMethod(DiscoveryController::class, 'json')]
#[AllowMockObjectsWithoutExpectations]
class DiscoveryControllerTest extends ControllerTestCase
{
    use UsesOAuth2Server;

    public function testOpenidConfiguration(): void
    {
        $response = $this->app->make(DiscoveryController::class)->openidConfiguration();

        $this->assertEquals('application/json', $response->getHeaderLine('content-type'));
        $this->assertEquals('*', $response->getHeaderLine('access-control-allow-origin'));
        $this->assertEquals('max-age=3600, public', $response->getHeaderLine('cache-control'));
        $data = json_decode($response->getContent(), true);
        $this->assertEquals('https://engelsystem.example.com', $data['issuer']);
        $this->assertEquals('https://engelsystem.example.com/oauth2/authorize', $data['authorization_endpoint']);
        $this->assertEquals('https://engelsystem.example.com/oauth2/token', $data['token_endpoint']);
        $this->assertEquals('https://engelsystem.example.com/oauth2/userinfo', $data['userinfo_endpoint']);
        $this->assertEquals('https://engelsystem.example.com/oauth2/jwks', $data['jwks_uri']);
        $this->assertEquals(['openid', 'profile', 'email', 'angeltypes', 'groups'], $data['scopes_supported']);
        $this->assertEquals(['code'], $data['response_types_supported']);
        $this->assertEquals(['query'], $data['response_modes_supported']);
        $this->assertEquals(['authorization_code', 'refresh_token'], $data['grant_types_supported']);
        $this->assertEquals(['public'], $data['subject_types_supported']);
        $this->assertEquals(['RS256'], $data['id_token_signing_alg_values_supported']);
        $this->assertEquals(
            ['client_secret_basic', 'client_secret_post', 'none'],
            $data['token_endpoint_auth_methods_supported']
        );
        $this->assertEquals(['S256'], $data['code_challenge_methods_supported']);
        $this->assertFalse($data['request_uri_parameter_supported']);
        $this->assertContains('nonce', $data['claims_supported']);
        $this->assertContains('email_verified', $data['claims_supported']);
    }

    public function testOpenidConfigurationWithoutUrl(): void
    {
        $this->config->set('url', null);

        $this->expectException(HttpNotFound::class);

        $this->app->make(DiscoveryController::class)->openidConfiguration();
    }

    public function testJwks(): void
    {
        $response = $this->app->make(DiscoveryController::class)->jwks();

        $this->assertEquals('application/json', $response->getHeaderLine('content-type'));
        $this->assertEquals('*', $response->getHeaderLine('access-control-allow-origin'));
        $this->assertEquals('max-age=3600, public', $response->getHeaderLine('cache-control'));
        $keys = json_decode($response->getContent(), true)['keys'];
        $this->assertCount(1, $keys);

        // ID tokens are signed with the published key
        $client = OAuth2Client::factory()->create(['scopes' => ['openid']]);
        $idToken = $this->parseIdToken($this->issueTokens($client, User::factory()->create(), ['openid'])['id_token']);
        $this->assertEquals($keys[0]['kid'], $idToken->headers()->get('kid'));
        $publicKey = openssl_pkey_get_details(openssl_pkey_get_public(file_get_contents(
            $this->oauth2KeyPath('public.key')
        )));
        $this->assertEquals($publicKey['rsa']['n'], (new JoseEncoder())->base64UrlDecode($keys[0]['n']));
        $this->assertEquals($publicKey['rsa']['e'], (new JoseEncoder())->base64UrlDecode($keys[0]['e']));
    }

    public function testDisabled(): void
    {
        $this->config->set('oauth2_server.enabled', false);

        $this->expectException(HttpNotFound::class);

        $this->app->make(DiscoveryController::class);
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->config->set('url', 'https://engelsystem.example.com/');
        $this->setUpOAuth2Server($this->config);

        $this->response = new Response();
        $this->app->instance(Response::class, $this->response);
    }
}
