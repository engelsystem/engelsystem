<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\ResponseType;

use DateTimeImmutable;
use Lcobucci\JWT\Encoding\ChainedFormatter;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Builder;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;

/**
 * Adds an OpenID Connect ID token to the token response if the openid scope was granted
 */
class IdTokenResponse extends BearerTokenResponse
{
    /** @var array<string, mixed> */
    protected array $claims = [];

    public function __construct(protected string $issuer, protected string $keyId)
    {
    }

    /**
     * @param array<string, mixed> $claims Additional claims like nonce and auth_time
     */
    public function setClaims(array $claims): void
    {
        $this->claims = $claims;
    }

    protected function getExtraParams(AccessTokenEntityInterface $accessToken): array
    {
        $scopes = array_map(fn(ScopeEntityInterface $scope) => $scope->getIdentifier(), $accessToken->getScopes());
        if (!in_array('openid', $scopes, true)) {
            return [];
        }

        $builder = (new Builder(new JoseEncoder(), ChainedFormatter::withUnixTimestampDates()))
            ->withHeader('kid', $this->keyId)
            ->issuedBy($this->issuer)
            ->relatedTo((string) $accessToken->getUserIdentifier())
            ->permittedFor($accessToken->getClient()->getIdentifier())
            ->issuedAt(new DateTimeImmutable())
            ->expiresAt($accessToken->getExpiryDateTime());

        foreach ($this->claims as $name => $value) {
            $builder = $builder->withClaim($name, $value);
        }

        $key = InMemory::plainText($this->privateKey->getKeyContents(), $this->privateKey->getPassPhrase() ?? '');

        return ['id_token' => $builder->getToken(new Sha256(), $key)->toString()];
    }
}
