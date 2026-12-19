<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Models;

use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2RefreshToken;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(OAuth2RefreshToken::class, 'accessToken')]
class OAuth2RefreshTokenTest extends ModelTestCase
{
    public function testAccessToken(): void
    {
        /** @var OAuth2AccessToken $accessToken */
        $accessToken = OAuth2AccessToken::factory()->create();
        /** @var OAuth2RefreshToken $token */
        $token = OAuth2RefreshToken::factory()->create(['access_token_id' => $accessToken->id]);

        $this->assertEquals($accessToken->id, $token->accessToken->id);
    }
}
