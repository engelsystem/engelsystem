<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\Repository;

use Carbon\CarbonImmutable;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\OAuth2RefreshToken;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use Engelsystem\OAuth2Server\Repository\AccessTokenRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AccessTokenRepository::class, '__construct')]
#[CoversMethod(AccessTokenRepository::class, 'getNewToken')]
#[CoversMethod(AccessTokenRepository::class, 'persistNewAccessToken')]
#[CoversMethod(AccessTokenRepository::class, 'revokeAccessToken')]
#[CoversMethod(AccessTokenRepository::class, 'isAccessTokenRevoked')]
#[CoversMethod(AccessTokenRepository::class, 'persistAuthTime')]
#[CoversMethod(AccessTokenRepository::class, 'getAuthTime')]
class AccessTokenRepositoryTest extends TestCase
{
    use HasDatabase;

    protected AccessTokenRepository $repository;

    public function testPersistNewAccessToken(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $user = User::factory()->create();
        $expires = CarbonImmutable::now()->addHour()->startOfSecond();

        $token = $this->repository->getNewToken(
            new ClientEntity($client),
            [new ScopeEntity('profile'), new ScopeEntity('groups')],
            $user->id
        );
        $token->setIdentifier('some-token');
        $token->setExpiryDateTime($expires);
        $this->repository->persistNewAccessToken($token);

        /** @var OAuth2AccessToken $model */
        $model = OAuth2AccessToken::find('some-token');
        $this->assertEquals($client->id, $model->oauth2_client_id);
        $this->assertEquals($user->id, $model->user_id);
        $this->assertEquals(['profile', 'groups'], $model->scopes);
        $this->assertFalse($model->revoked);
        $this->assertEquals($expires->getTimestamp(), $model->expires_at->getTimestamp());
    }

    public function testRevokeAccessToken(): void
    {
        /** @var OAuth2RefreshToken $refreshToken */
        $refreshToken = OAuth2RefreshToken::factory()->create();
        $tokenId = $refreshToken->access_token_id;

        $this->assertFalse($this->repository->isAccessTokenRevoked($tokenId));

        $this->repository->revokeAccessToken($tokenId);
        $this->repository->revokeAccessToken('unknown');

        $this->assertTrue($this->repository->isAccessTokenRevoked($tokenId));
        $this->assertTrue($refreshToken->fresh()->revoked);
        $this->assertTrue($this->repository->isAccessTokenRevoked('unknown'));
    }

    public function testAuthTime(): void
    {
        /** @var OAuth2AccessToken $token */
        $token = OAuth2AccessToken::factory()->create();
        $this->assertNull($this->repository->getAuthTime($token->id));

        $this->repository->persistAuthTime($token->id, 1337);

        $this->assertSame(1337, $this->repository->getAuthTime($token->id));
    }

    public function testIsAccessTokenRevokedWhenClientIsInactive(): void
    {
        /** @var OAuth2AccessToken $token */
        $token = OAuth2AccessToken::factory()->create();

        $token->client->update(['active' => false]);

        $this->assertTrue($this->repository->isAccessTokenRevoked($token->id));
    }

    public function testIsAccessTokenRevokedWhenUserLeftAngelType(): void
    {
        /** @var OAuth2AccessToken $token */
        $token = OAuth2AccessToken::factory()->create();
        $angelType = AngelType::factory()->create(['restricted' => false]);
        $token->client->angelTypes()->attach($angelType);
        $token->user->userAngelTypes()->attach($angelType);

        $this->assertFalse($this->repository->isAccessTokenRevoked($token->id));

        $token->user->userAngelTypes()->detach($angelType);

        $this->assertTrue($this->repository->isAccessTokenRevoked($token->id));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->repository = new AccessTokenRepository(new OAuth2AccessToken());
    }
}
