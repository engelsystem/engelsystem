<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\Repository;

use Carbon\CarbonImmutable;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2RefreshToken;
use Engelsystem\OAuth2Server\Entity\AccessTokenEntity;
use Engelsystem\OAuth2Server\Entity\RefreshTokenEntity;
use Engelsystem\OAuth2Server\Repository\RefreshTokenRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(RefreshTokenRepository::class, '__construct')]
#[CoversMethod(RefreshTokenRepository::class, 'getNewRefreshToken')]
#[CoversMethod(RefreshTokenRepository::class, 'persistNewRefreshToken')]
#[CoversMethod(RefreshTokenRepository::class, 'revokeRefreshToken')]
#[CoversMethod(RefreshTokenRepository::class, 'isRefreshTokenRevoked')]
class RefreshTokenRepositoryTest extends TestCase
{
    use HasDatabase;

    protected RefreshTokenRepository $repository;

    public function testPersistAndRevoke(): void
    {
        /** @var OAuth2AccessToken $accessToken */
        $accessToken = OAuth2AccessToken::factory()->create();
        $accessTokenEntity = new AccessTokenEntity();
        $accessTokenEntity->setIdentifier($accessToken->id);
        $expires = CarbonImmutable::now()->addDay()->startOfSecond();

        $token = $this->repository->getNewRefreshToken();
        $this->assertInstanceOf(RefreshTokenEntity::class, $token);
        $token->setIdentifier('some-token');
        $token->setAccessToken($accessTokenEntity);
        $token->setExpiryDateTime($expires);
        $this->repository->persistNewRefreshToken($token);

        /** @var OAuth2RefreshToken $model */
        $model = OAuth2RefreshToken::find('some-token');
        $this->assertEquals($accessToken->id, $model->access_token_id);
        $this->assertEquals($expires->getTimestamp(), $model->expires_at->getTimestamp());

        $this->assertFalse($this->repository->isRefreshTokenRevoked('some-token'));
        $this->assertTrue($this->repository->isRefreshTokenRevoked('unknown'));

        $this->repository->revokeRefreshToken('some-token');
        $this->assertTrue($this->repository->isRefreshTokenRevoked('some-token'));
    }

    public function testIsRefreshTokenRevokedWhenAccessTokenIsRevoked(): void
    {
        /** @var OAuth2RefreshToken $token */
        $token = OAuth2RefreshToken::factory()->create();

        $token->accessToken->update(['revoked' => true]);

        $this->assertTrue($this->repository->isRefreshTokenRevoked($token->id));
    }

    public function testIsRefreshTokenRevokedWhenClientIsInactive(): void
    {
        /** @var OAuth2RefreshToken $token */
        $token = OAuth2RefreshToken::factory()->create();

        $token->accessToken->client->update(['active' => false]);

        $this->assertTrue($this->repository->isRefreshTokenRevoked($token->id));
    }

    public function testIsRefreshTokenRevokedWhenMembershipIsUnconfirmed(): void
    {
        /** @var OAuth2RefreshToken $token */
        $token = OAuth2RefreshToken::factory()->create();
        $accessToken = $token->accessToken;
        $angelType = AngelType::factory()->create(['restricted' => true]);
        $accessToken->client->angelTypes()->attach($angelType);
        $accessToken->user->userAngelTypes()->attach($angelType, ['confirm_user_id' => $accessToken->user_id]);

        $this->assertFalse($this->repository->isRefreshTokenRevoked($token->id));

        $accessToken->user->userAngelTypes()->updateExistingPivot($angelType, ['confirm_user_id' => null]);

        $this->assertTrue($this->repository->isRefreshTokenRevoked($token->id));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->repository = new RefreshTokenRepository(new OAuth2RefreshToken());
    }
}
