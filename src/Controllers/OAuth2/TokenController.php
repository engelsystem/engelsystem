<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Engelsystem\Controllers\BaseController;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Log\LoggerInterface;

class TokenController extends BaseController
{
    use ChecksOAuth2ServerEnabled;
    use ConvertsPsrResponses;

    public function __construct(
        protected AuthorizationServer $server,
        protected LoggerInterface $log,
        protected Response $response
    ) {
    }

    public function token(Request $request): Response
    {
        try {
            $response = $this->server->respondToAccessTokenRequest($request, $this->newPsrResponse());
        } catch (OAuthServerException $e) {
            $this->log->warning('OAuth2 token error: {error} {hint}', [
                'error' => $e->getMessage(),
                'hint'  => $e->getHint(),
            ]);

            $response = $e->generateHttpResponse($this->newPsrResponse());
        }

        return $this->fromPsrResponse($response);
    }
}
