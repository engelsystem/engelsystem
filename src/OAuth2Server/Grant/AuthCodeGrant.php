<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Grant;

use DateInterval;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant as LeagueAuthCodeGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @property AuthCodeRepository $authCodeRepository
 */
class AuthCodeGrant extends LeagueAuthCodeGrant
{
    protected ServerRequestInterface $tokenRequest;

    // league/oauth2-server 8.x validates with League\Uri\Uri::createFromString(), deprecated on PHP 8.4+
    protected function validateRedirectUri(
        string $redirectUri,
        ClientEntityInterface $client,
        ServerRequestInterface $request
    ): void {
        if (!in_array($redirectUri, (array) $client->getRedirectUri(), true)) {
            throw OAuthServerException::invalidClient($request);
        }
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL
    ): ResponseTypeInterface {
        $this->tokenRequest = $request;

        return parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
    }

    /**
     * league/oauth2-server 8.x only revokes the auth code after issuing the tokens,
     * revoking it first lets only one of several parallel requests with the same code succeed
     *
     * @param ScopeEntityInterface[] $scopes
     */
    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        mixed $userIdentifier,
        array $scopes = []
    ): AccessTokenEntityInterface {
        $authCodePayload = json_decode($this->decrypt($this->getRequestParameter('code', $this->tokenRequest)));
        if (!$this->authCodeRepository->revokeAuthCode($authCodePayload->auth_code_id)) {
            throw OAuthServerException::invalidGrant('Authorization code has been used');
        }

        return parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
    }
}
