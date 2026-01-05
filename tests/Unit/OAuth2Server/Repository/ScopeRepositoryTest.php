<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use Engelsystem\OAuth2Server\Repository\ScopeRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(ScopeRepository::class, 'getScopeEntityByIdentifier')]
#[CoversMethod(ScopeRepository::class, 'finalizeScopes')]
#[CoversMethod(ScopeEntity::class, '__construct')]
class ScopeRepositoryTest extends TestCase
{
    use HasDatabase;

    public function testGetScopeEntityByIdentifier(): void
    {
        $repository = new ScopeRepository();

        $this->assertEquals('email', $repository->getScopeEntityByIdentifier('email')->getIdentifier());
        $this->assertNull($repository->getScopeEntityByIdentifier('openid'));
    }

    public function testFinalizeScopes(): void
    {
        $this->initDatabase();
        $repository = new ScopeRepository();
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['scopes' => ['profile', 'groups']]);

        $scopes = $repository->finalizeScopes(
            [new ScopeEntity('profile'), new ScopeEntity('email'), new ScopeEntity('groups')],
            'authorization_code',
            new ClientEntity($client)
        );

        $this->assertEquals(
            ['profile', 'groups'],
            array_map(fn(ScopeEntity $scope) => $scope->getIdentifier(), $scopes)
        );
    }
}
