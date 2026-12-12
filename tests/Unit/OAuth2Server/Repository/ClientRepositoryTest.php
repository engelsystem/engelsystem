<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Repository\ClientRepository;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(ClientRepository::class, '__construct')]
#[CoversMethod(ClientRepository::class, 'getClientEntity')]
#[CoversMethod(ClientRepository::class, 'validateClient')]
#[CoversMethod(ClientEntity::class, '__construct')]
#[CoversMethod(ClientEntity::class, 'getModel')]
class ClientRepositoryTest extends TestCase
{
    use HasDatabase;

    protected ClientRepository $repository;

    public function testGetClientEntity(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['confidential' => false]);
        /** @var OAuth2Client $inactive */
        $inactive = OAuth2Client::factory()->create(['active' => false]);

        $entity = $this->repository->getClientEntity($client->identifier);
        $this->assertEquals($client->id, $entity->getModel()->id);
        $this->assertEquals($client->name, $entity->getName());
        $this->assertEquals($client->redirect_uris, $entity->getRedirectUri());
        $this->assertFalse($entity->isConfidential());

        $this->assertNull($this->repository->getClientEntity($inactive->identifier));
        $this->assertNull($this->repository->getClientEntity('unknown'));
    }

    public function testValidateClient(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['grants' => ['authorization_code']]);

        $this->assertTrue($this->repository->validateClient($client->identifier, 'secret', 'authorization_code'));
        $this->assertTrue($this->repository->validateClient($client->identifier, 'secret', null));
        $this->assertFalse($this->repository->validateClient($client->identifier, 'wrong', 'authorization_code'));
        $this->assertFalse($this->repository->validateClient($client->identifier, null, 'authorization_code'));
        $this->assertFalse($this->repository->validateClient($client->identifier, 'secret', 'refresh_token'));
        $this->assertFalse($this->repository->validateClient('unknown', 'secret', 'authorization_code'));
    }

    public function testValidateClientPublic(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create(['confidential' => false, 'secret' => null]);

        $this->assertTrue($this->repository->validateClient($client->identifier, null, 'authorization_code'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->repository = new ClientRepository(new OAuth2Client());
    }
}
