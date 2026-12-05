<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\OAuth2Server\Entity\AccessTokenEntity;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;

class AccessTokenRepository implements AccessTokenRepositoryInterface
{
    public function __construct(protected OAuth2AccessToken $accessToken)
    {
    }

    /**
     * @param ScopeEntityInterface[] $scopes
     */
    public function getNewToken(
        ClientEntityInterface $clientEntity,
        array $scopes,
        mixed $userIdentifier = null
    ): AccessTokenEntityInterface {
        $token = new AccessTokenEntity();
        $token->setClient($clientEntity);
        $token->setUserIdentifier($userIdentifier);
        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        /** @var ClientEntity $client */
        $client = $accessTokenEntity->getClient();

        $this->accessToken->create([
            'id'               => $accessTokenEntity->getIdentifier(),
            'oauth2_client_id' => $client->getModel()->id,
            'user_id'          => $accessTokenEntity->getUserIdentifier(),
            'scopes'           => array_map(
                fn(ScopeEntityInterface $scope) => $scope->getIdentifier(),
                $accessTokenEntity->getScopes()
            ),
            'expires_at'       => $accessTokenEntity->getExpiryDateTime(),
        ]);
    }

    public function revokeAccessToken(mixed $tokenId): void
    {
        $this->accessToken->find($tokenId)?->revoke();
    }

    /**
     * Also used to withdraw access when the client was deactivated or the user lost access to it
     */
    public function isAccessTokenRevoked(mixed $tokenId): bool
    {
        /** @var OAuth2AccessToken|null $token */
        $token = $this->accessToken->with(['client', 'user'])->find($tokenId);

        return !$token || $token->revoked || !$token->client->allowsUser($token->user);
    }

    /**
     * The authentication time is kept for ID tokens of refreshed access tokens
     */
    public function persistAuthTime(string $tokenId, ?int $authTime): void
    {
        $this->accessToken->whereKey($tokenId)->update(['auth_time' => $authTime]);
    }

    public function getAuthTime(string $tokenId): ?int
    {
        return $this->accessToken->find($tokenId)->auth_time;
    }
}
