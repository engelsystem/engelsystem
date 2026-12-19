<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Engelsystem\Http\Response;
use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Message\ResponseInterface;

/**
 * league/oauth2-server writes to the response body stream which Engelsystem responses do not support
 *
 * @property Response $response
 */
trait ConvertsPsrResponses
{
    protected function newPsrResponse(): ResponseInterface
    {
        return new PsrResponse();
    }

    protected function fromPsrResponse(ResponseInterface $psrResponse): Response
    {
        $response = $this->response
            ->withStatus($psrResponse->getStatusCode())
            ->withContent((string) $psrResponse->getBody());

        foreach ($psrResponse->getHeaders() as $name => $values) {
            $response = $response->withHeader($name, $values);
        }

        return $response;
    }
}
