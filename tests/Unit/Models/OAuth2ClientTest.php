<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Models;

use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(OAuth2Client::class, 'angelTypes')]
#[CoversMethod(OAuth2Client::class, 'accessTokens')]
#[CoversMethod(OAuth2Client::class, 'allowsUser')]
class OAuth2ClientTest extends ModelTestCase
{
    public function testAngelTypes(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $angelType = AngelType::factory()->create();

        $client->angelTypes()->attach($angelType);

        $this->assertEquals([$angelType->id], $client->angelTypes->pluck('id')->all());
    }

    public function testAccessTokens(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        OAuth2AccessToken::factory(2)->create(['oauth2_client_id' => $client->id]);
        OAuth2AccessToken::factory()->create();

        $this->assertCount(2, $client->accessTokens);
    }

    public function testAllowsUserUnrestricted(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $user = User::factory()->create();

        $this->assertTrue($client->allowsUser($user));

        $client->active = false;
        $this->assertFalse($client->allowsUser($user));
    }

    public function testAllowsUserRestricted(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $restricted = AngelType::factory()->create(['restricted' => true]);
        $open = AngelType::factory()->create(['restricted' => false]);
        $other = AngelType::factory()->create(['restricted' => false]);
        $client->angelTypes()->attach([$restricted->id, $open->id]);

        $confirmed = User::factory()->create();
        $confirmed->userAngelTypes()->attach($restricted, ['confirm_user_id' => $confirmed->id]);
        $unconfirmed = User::factory()->create();
        $unconfirmed->userAngelTypes()->attach($restricted);
        $openMember = User::factory()->create();
        $openMember->userAngelTypes()->attach($open);
        $otherMember = User::factory()->create();
        $otherMember->userAngelTypes()->attach($other);

        $this->assertTrue($client->allowsUser($confirmed));
        $this->assertFalse($client->allowsUser($unconfirmed));
        $this->assertTrue($client->allowsUser($openMember));
        $this->assertFalse($client->allowsUser($otherMember));

        $client->active = false;
        $this->assertFalse($client->allowsUser($confirmed));
    }
}
