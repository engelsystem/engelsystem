<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\Repository;

use Carbon\CarbonImmutable;
use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\AuthCodeEntity;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AuthCodeRepository::class, '__construct')]
#[CoversMethod(AuthCodeRepository::class, 'getNewAuthCode')]
#[CoversMethod(AuthCodeRepository::class, 'persistNewAuthCode')]
#[CoversMethod(AuthCodeRepository::class, 'revokeAuthCode')]
#[CoversMethod(AuthCodeRepository::class, 'isAuthCodeRevoked')]
#[CoversMethod(AuthCodeRepository::class, 'persistIdTokenClaims')]
#[CoversMethod(AuthCodeRepository::class, 'getIdTokenClaims')]
class AuthCodeRepositoryTest extends TestCase
{
    use HasDatabase;

    public function testPersistAndRevoke(): void
    {
        $this->initDatabase();
        $repository = new AuthCodeRepository(new OAuth2AuthCode());
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        $user = User::factory()->create();
        $expires = CarbonImmutable::now()->addMinutes(10)->startOfSecond();

        $code = $repository->getNewAuthCode();
        $this->assertInstanceOf(AuthCodeEntity::class, $code);
        $code->setIdentifier('some-code');
        $code->setClient(new ClientEntity($client));
        $code->setUserIdentifier($user->id);
        $code->addScope(new ScopeEntity('email'));
        $code->setExpiryDateTime($expires);
        $code->setRedirectUri('https://example.com/callback');
        $repository->persistNewAuthCode($code);

        /** @var OAuth2AuthCode $model */
        $model = OAuth2AuthCode::find('some-code');
        $this->assertEquals($client->id, $model->oauth2_client_id);
        $this->assertEquals($user->id, $model->user_id);
        $this->assertEquals(['email'], $model->scopes);
        $this->assertEquals($expires->getTimestamp(), $model->expires_at->getTimestamp());
        $this->assertEquals('https://example.com/callback', $model->redirect_uri);

        $this->assertFalse($repository->isAuthCodeRevoked('some-code'));
        $this->assertTrue($repository->isAuthCodeRevoked('unknown'));

        $this->assertTrue($repository->revokeAuthCode('some-code'));
        $this->assertTrue($repository->isAuthCodeRevoked('some-code'));
        $this->assertFalse($repository->revokeAuthCode('some-code'));
    }

    public function testPersistWithoutRedirectUri(): void
    {
        $this->initDatabase();
        $repository = new AuthCodeRepository(new OAuth2AuthCode());
        $code = $repository->getNewAuthCode();
        $code->setIdentifier('some-code');
        $code->setClient(new ClientEntity(OAuth2Client::factory()->create()));
        $code->setUserIdentifier(User::factory()->create()->id);
        $code->setExpiryDateTime(CarbonImmutable::now()->addMinutes(10));

        $repository->persistNewAuthCode($code);

        $this->assertNull(OAuth2AuthCode::find('some-code')->redirect_uri);
    }

    public function testIdTokenClaims(): void
    {
        $this->initDatabase();
        $repository = new AuthCodeRepository(new OAuth2AuthCode());
        OAuth2AuthCode::factory()->create(['id' => 'some-code']);
        $authTime = CarbonImmutable::now()->subHour()->startOfSecond()->getTimestamp();

        $this->assertEquals([], $repository->getIdTokenClaims('some-code'));

        $repository->persistIdTokenClaims('some-code', 'some-nonce', $authTime);
        $this->assertEquals(
            ['nonce' => 'some-nonce', 'auth_time' => $authTime],
            $repository->getIdTokenClaims('some-code')
        );

        $repository->persistIdTokenClaims('some-code', null, null);
        $this->assertEquals([], $repository->getIdTokenClaims('some-code'));
    }
}
