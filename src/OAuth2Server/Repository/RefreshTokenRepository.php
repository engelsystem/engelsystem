<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2RefreshToken;
use Engelsystem\OAuth2Server\Entity\RefreshTokenEntity;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public function __construct(protected OAuth2RefreshToken $refreshToken)
    {
    }

    public function getNewRefreshToken(): RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $this->refreshToken->create([
            'id'              => $refreshTokenEntity->getIdentifier(),
            'access_token_id' => $refreshTokenEntity->getAccessToken()->getIdentifier(),
            'expires_at'      => $refreshTokenEntity->getExpiryDateTime(),
        ]);
    }

    public function revokeRefreshToken(mixed $tokenId): void
    {
        $this->refreshToken->whereKey($tokenId)->update(['revoked' => true]);
    }

    public function isRefreshTokenRevoked(mixed $tokenId): bool
    {
        /** @var OAuth2RefreshToken|null $token */
        $token = $this->refreshToken->with(['accessToken.client', 'accessToken.user'])->find($tokenId);
        if (!$token || $token->revoked) {
            return true;
        }

        $accessToken = $token->accessToken;

        return $accessToken->revoked || !$accessToken->client->allowsUser($accessToken->user);
    }
}
