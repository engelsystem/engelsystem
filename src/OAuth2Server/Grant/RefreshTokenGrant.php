<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Grant;

use DateInterval;
use Engelsystem\OAuth2Server\Repository\AccessTokenRepository;
use Engelsystem\OAuth2Server\ResponseType\IdTokenResponse;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Grant\RefreshTokenGrant as LeagueRefreshTokenGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Keeps the authentication time of the refreshed access token for the ID token (OpenID Connect Core 12.2)
 *
 * @property AccessTokenRepository $accessTokenRepository
 */
class RefreshTokenGrant extends LeagueRefreshTokenGrant
{
    protected ?int $authTime = null;

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL
    ): ResponseTypeInterface {
        /** @var IdTokenResponse $responseType */
        $responseType = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
        $responseType->setClaims(array_filter(['auth_time' => $this->authTime]));

        return $responseType;
    }

    protected function validateOldRefreshToken(ServerRequestInterface $request, mixed $clientId): array
    {
        $refreshTokenData = parent::validateOldRefreshToken($request, $clientId);
        $this->authTime = $this->accessTokenRepository->getAuthTime($refreshTokenData['access_token_id']);

        return $refreshTokenData;
    }

    /**
     * @param ScopeEntityInterface[] $scopes
     */
    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        mixed $userIdentifier,
        array $scopes = []
    ): AccessTokenEntityInterface {
        $accessToken = parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
        $this->accessTokenRepository->persistAuthTime($accessToken->getIdentifier(), $this->authTime);

        return $accessToken;
    }
}
