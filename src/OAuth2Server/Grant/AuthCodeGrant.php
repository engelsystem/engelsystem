<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server\Grant;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant as LeagueAuthCodeGrant;
use Psr\Http\Message\ServerRequestInterface;

class AuthCodeGrant extends LeagueAuthCodeGrant
{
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
}
