<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Grant;

use DateInterval;
use Engelsystem\OAuth2Server\Repository\AccessTokenRepository;
use Engelsystem\OAuth2Server\Repository\AuthCodeRepository;
use Engelsystem\OAuth2Server\ResponseType\IdTokenResponse;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant as LeagueAuthCodeGrant;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * league/oauth2-server 8.x has no OpenID Connect support, the nonce and authentication time
 * are stored with the auth code and added to the ID token when the code is exchanged
 *
 * @property AccessTokenRepository $accessTokenRepository
 * @property AuthCodeRepository    $authCodeRepository
 */
class AuthCodeGrant extends LeagueAuthCodeGrant
{
    protected ServerRequestInterface $tokenRequest;

    protected ?string $nonce = null;

    protected ?int $authTime = null;

    /** @var array<string, mixed> */
    protected array $idTokenClaims = [];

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

        /** @var IdTokenResponse $responseType */
        $responseType = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
        $responseType->setClaims($this->idTokenClaims);

        return $responseType;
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

        $this->idTokenClaims = $this->authCodeRepository->getIdTokenClaims($authCodePayload->auth_code_id);
        $accessToken = parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
        $this->accessTokenRepository->persistAuthTime(
            $accessToken->getIdentifier(),
            $this->idTokenClaims['auth_time'] ?? null
        );

        return $accessToken;
    }

    /**
     * The AuthorizationController validates a request right before completing it and sets the auth_time attribute,
     * both values are kept until the auth code is issued
     */
    public function validateAuthorizationRequest(ServerRequestInterface $request): AuthorizationRequest
    {
        $nonce = $this->getQueryStringParameter('nonce', $request);
        if ($nonce !== null && !is_string($nonce)) {
            throw OAuthServerException::invalidRequest('nonce');
        }

        $this->nonce = $nonce;
        $this->authTime = $request->getAttribute('auth_time');

        return parent::validateAuthorizationRequest($request);
    }

    /**
     * @param ScopeEntityInterface[] $scopes
     */
    protected function issueAuthCode(
        DateInterval $authCodeTTL,
        ClientEntityInterface $client,
        mixed $userIdentifier,
        mixed $redirectUri,
        array $scopes = []
    ): AuthCodeEntityInterface {
        $authCode = parent::issueAuthCode($authCodeTTL, $client, $userIdentifier, $redirectUri, $scopes);
        $this->authCodeRepository->persistIdTokenClaims($authCode->getIdentifier(), $this->nonce, $this->authTime);

        return $authCode;
    }
}
