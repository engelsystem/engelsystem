<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Repository;

use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\OAuth2Server\Entity\AuthCodeEntity;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;

class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(protected OAuth2AuthCode $authCode)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        /** @var ClientEntity $client */
        $client = $authCodeEntity->getClient();

        $this->authCode->create([
            'id'               => $authCodeEntity->getIdentifier(),
            'oauth2_client_id' => $client->getModel()->id,
            'user_id'          => $authCodeEntity->getUserIdentifier(),
            'scopes'           => array_map(
                fn(ScopeEntityInterface $scope) => $scope->getIdentifier(),
                $authCodeEntity->getScopes()
            ),
            'expires_at'       => $authCodeEntity->getExpiryDateTime(),
            'redirect_uri'     => $authCodeEntity->getRedirectUri(),
        ]);
    }

    /**
     * @return bool False if the code was revoked already
     */
    public function revokeAuthCode(mixed $codeId): bool
    {
        return (bool) $this->authCode->whereKey($codeId)->where('revoked', false)->update(['revoked' => true]);
    }

    public function isAuthCodeRevoked(mixed $codeId): bool
    {
        return !$this->authCode->whereKey($codeId)->where('revoked', false)->exists();
    }

    public function persistIdTokenClaims(string $codeId, ?string $nonce, ?int $authTime): void
    {
        $this->authCode->whereKey($codeId)->update([
            'nonce'     => $nonce,
            'auth_time' => $authTime,
        ]);
    }

    public function getIdTokenClaims(string $codeId): array
    {
        /** @var OAuth2AuthCode $authCode */
        $authCode = $this->authCode->find($codeId);

        return array_filter([
            'nonce'     => $authCode->nonce,
            'auth_time' => $authCode->auth_time,
        ], fn(mixed $value) => !is_null($value));
    }
}
