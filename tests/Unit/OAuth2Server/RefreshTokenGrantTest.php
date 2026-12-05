<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\Config\Config;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Grant\RefreshTokenGrant;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(RefreshTokenGrant::class, 'respondToAccessTokenRequest')]
#[CoversMethod(RefreshTokenGrant::class, 'validateOldRefreshToken')]
#[CoversMethod(RefreshTokenGrant::class, 'issueAccessToken')]
class RefreshTokenGrantTest extends TestCase
{
    use HasDatabase;
    use UsesOAuth2Server;

    public function testIdTokenKeepsAuthTime(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['openid']]);
        $user = User::factory()->create();
        $tokens = $this->issueTokens($client, $user, ['openid'], ['nonce' => 'some-nonce'], ['auth_time' => 1337]);

        $tokens = $this->refreshTokens($client, $tokens['refresh_token']);
        $tokens = $this->refreshTokens($client, $tokens['refresh_token']);

        $claims = $this->parseIdToken($tokens['id_token'])->claims();
        $this->assertSame((string) $user->id, $claims->get('sub'));
        $this->assertEquals([$client->identifier], $claims->get('aud'));
        $this->assertEquals(1337, $claims->get('auth_time'));
        $this->assertFalse($claims->has('nonce'));
        $this->assertEquals([1337, 1337, 1337], OAuth2AccessToken::pluck('auth_time')->all());
    }

    public function testIdTokenWithoutAuthTime(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['openid']]);
        $tokens = $this->issueTokens($client, User::factory()->create(), ['openid']);

        $tokens = $this->refreshTokens($client, $tokens['refresh_token']);

        $this->assertFalse($this->parseIdToken($tokens['id_token'])->claims()->has('auth_time'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $config = new Config(['url' => 'https://engelsystem.example.com']);
        $this->app->instance('config', $config);
        $this->setUpOAuth2Server($config);
    }
}
