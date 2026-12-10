<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(protected OAuth2Client $client)
    {
    }

    public function getClientEntity(mixed $clientIdentifier): ?ClientEntity
    {
        /** @var OAuth2Client|null $client */
        $client = $this->client
            ->where('identifier', (string) $clientIdentifier)
            ->where('active', true)
            ->first();

        return $client ? new ClientEntity($client) : null;
    }

    public function validateClient(mixed $clientIdentifier, mixed $clientSecret, mixed $grantType): bool
    {
        $client = $this->getClientEntity($clientIdentifier)?->getModel();

        if (!$client || ($grantType !== null && !in_array($grantType, $client->grants, true))) {
            return false;
        }

        return !$client->confidential || password_verify((string) $clientSecret, (string) $client->secret);
    }
}
