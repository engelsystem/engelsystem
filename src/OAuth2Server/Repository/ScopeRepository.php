<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Repository;

use Engelsystem\Config\Config;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

class ScopeRepository implements ScopeRepositoryInterface
{
    /** @var string[] Descriptions are translated as oauth2.scope.[scope] */
    public const SCOPES = ['openid', 'profile', 'email', 'angeltypes', 'groups'];

    public function __construct(protected Config $config)
    {
    }

    /**
     * OpenID Connect requires the application URL as issuer
     */
    public function getScopeEntityByIdentifier(mixed $identifier): ?ScopeEntityInterface
    {
        if ($identifier === 'openid' && !$this->config->get('url')) {
            return null;
        }

        return in_array($identifier, self::SCOPES, true) ? new ScopeEntity($identifier) : null;
    }

    /**
     * Limits the requested scopes to the ones allowed for the client
     *
     * @param ScopeEntityInterface[] $scopes
     * @return ScopeEntityInterface[]
     */
    public function finalizeScopes(
        array $scopes,
        mixed $grantType,
        ClientEntityInterface $clientEntity,
        mixed $userIdentifier = null
    ): array {
        /** @var ClientEntity $clientEntity */
        $allowedScopes = $clientEntity->getModel()->scopes;

        return array_values(array_filter(
            $scopes,
            fn(ScopeEntityInterface $scope) => in_array($scope->getIdentifier(), $allowedScopes, true)
        ));
    }
}
