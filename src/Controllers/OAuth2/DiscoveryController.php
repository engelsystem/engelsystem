<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Engelsystem\Config\Config;
use Engelsystem\Controllers\BaseController;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\Http\Response;
use Engelsystem\Http\UrlGeneratorInterface;
use Engelsystem\OAuth2Server\JsonWebKey;
use Engelsystem\OAuth2Server\Repository\ScopeRepository;

class DiscoveryController extends BaseController
{
    use ChecksOAuth2ServerEnabled;

    public function __construct(
        protected Config $config,
        protected JsonWebKey $jsonWebKey,
        protected Response $response,
        protected UrlGeneratorInterface $url
    ) {
    }

    public function openidConfiguration(): Response
    {
        $issuer = rtrim((string) $this->config->get('url'), '/');
        if (!$issuer) {
            throw new HttpNotFound();
        }

        return $this->json([
            'issuer'                                => $issuer,
            'authorization_endpoint'                => $this->url->to('/oauth2/authorize'),
            'token_endpoint'                        => $this->url->to('/oauth2/token'),
            'userinfo_endpoint'                     => $this->url->to('/oauth2/userinfo'),
            'jwks_uri'                              => $this->url->to('/oauth2/jwks'),
            'scopes_supported'                      => ScopeRepository::SCOPES,
            'response_types_supported'              => ['code'],
            'response_modes_supported'              => ['query'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'subject_types_supported'               => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'code_challenge_methods_supported'      => ['S256'],
            'request_uri_parameter_supported'       => false,
            'claims_supported'                      => [
                'iss',
                'sub',
                'aud',
                'exp',
                'iat',
                'auth_time',
                'nonce',
                'name',
                'preferred_username',
                'given_name',
                'family_name',
                'pronoun',
                'email',
                'email_verified',
                'angeltypes',
                'groups',
            ],
        ]);
    }

    public function jwks(): Response
    {
        return $this->json(['keys' => [$this->jsonWebKey->toArray()]]);
    }

    protected function json(array $data): Response
    {
        return $this->response
            ->withHeader('content-type', 'application/json')
            ->withHeader('access-control-allow-origin', '*')
            ->withHeader('cache-control', 'public, max-age=3600')
            ->withContent(json_encode($data));
    }
}
