<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Engelsystem\Http\Exceptions\HttpNotFound;
use Psr\Http\Message\ServerRequestInterface;

trait ChecksOAuth2ServerEnabled
{
    public function hasPermission(ServerRequestInterface $request, string $method): ?bool
    {
        if (!config('oauth2_server.enabled')) {
            throw new HttpNotFound();
        }

        return parent::hasPermission($request, $method);
    }
}
