<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Models;

use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\OAuth2RefreshToken;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(OAuth2AccessToken::class, 'client')]
#[CoversMethod(OAuth2AccessToken::class, 'refreshTokens')]
#[CoversMethod(OAuth2AccessToken::class, 'revoke')]
class OAuth2AccessTokenTest extends ModelTestCase
{
    public function testClient(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        /** @var OAuth2AccessToken $token */
        $token = OAuth2AccessToken::factory()->create(['oauth2_client_id' => $client->id]);

        $this->assertEquals($client->id, $token->client->id);
    }

    public function testRevoke(): void
    {
        /** @var OAuth2AccessToken $token */
        $token = OAuth2AccessToken::factory()->create();
        OAuth2RefreshToken::factory(2)->create(['access_token_id' => $token->id]);
        /** @var OAuth2RefreshToken $otherRefreshToken */
        $otherRefreshToken = OAuth2RefreshToken::factory()->create();

        $this->assertCount(2, $token->refreshTokens);

        $token->revoke();

        $this->assertTrue($token->fresh()->revoked);
        $this->assertEquals([true, true], $token->refreshTokens()->pluck('revoked')->all());
        $this->assertFalse($otherRefreshToken->fresh()->revoked);
    }
}
