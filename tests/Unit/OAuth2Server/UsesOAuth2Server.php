<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\Config\Config;
use Engelsystem\Http\Request;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\UserEntity;
use Engelsystem\OAuth2Server\OAuth2ServerServiceProvider;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use League\OAuth2\Server\AuthorizationServer;
use Nyholm\Psr7\Response as PsrResponse;

trait UsesOAuth2Server
{
    protected static ?string $oauth2KeyDir = null;

    protected function setUpOAuth2Server(Config $config): void
    {
        $config->set('oauth2_server', [
            'enabled'           => true,
            'private_key'       => $this->oauth2KeyPath('private.key'),
            'public_key'        => $this->oauth2KeyPath('public.key'),
            'encryption_key'    => str_repeat('0123456789abcdef', 4),
            'access_token_ttl'  => 60 * 60,
            'refresh_token_ttl' => 60 * 60 * 24,
        ]);
        $this->app->instance(Config::class, $config);

        (new OAuth2ServerServiceProvider($this->app))->register();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$oauth2KeyDir) {
            array_map('unlink', glob(self::$oauth2KeyDir . '/*'));
            rmdir(self::$oauth2KeyDir);
            self::$oauth2KeyDir = null;
        }

        parent::tearDownAfterClass();
    }

    protected function oauth2KeyPath(string $file): string
    {
        if (!self::$oauth2KeyDir) {
            self::$oauth2KeyDir = sys_get_temp_dir() . '/engelsystem-oauth2-test-' . getmypid();
            if (!is_dir(self::$oauth2KeyDir)) {
                mkdir(self::$oauth2KeyDir);
            }

            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export_to_file($key, self::$oauth2KeyDir . '/private.key');
            file_put_contents(self::$oauth2KeyDir . '/public.key', openssl_pkey_get_details($key)['key']);
            chmod(self::$oauth2KeyDir . '/private.key', 0600);
            chmod(self::$oauth2KeyDir . '/public.key', 0600);
        }

        return self::$oauth2KeyDir . '/' . $file;
    }

    /**
     * Runs the authorization code flow and returns the token response
     *
     * @param string[] $scopes
     * @param array<string, mixed> $parameters Additional authorization request parameters
     * @param array<string, mixed> $attributes Authorization request attributes
     */
    protected function issueTokens(
        OAuth2Client $client,
        User $user,
        array $scopes = ['profile'],
        array $parameters = [],
        array $attributes = []
    ): array {
        $code = $this->issueAuthCode($client, $user, $scopes, $parameters, $attributes);

        return $this->exchangeAuthCode($client, $code);
    }

    /**
     * @param string[] $scopes
     * @param array<string, mixed> $parameters Additional authorization request parameters
     * @param array<string, mixed> $attributes Authorization request attributes
     */
    protected function issueAuthCode(
        OAuth2Client $client,
        User $user,
        array $scopes,
        array $parameters = [],
        array $attributes = []
    ): string {
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);

        $authRequest = $server->validateAuthorizationRequest(new Request([
            'response_type' => 'code',
            'client_id'     => $client->identifier,
            'redirect_uri'  => $client->redirect_uris[0],
            'scope'         => implode(' ', $scopes),
        ] + $parameters, [], $attributes));
        $authRequest->setUser(new UserEntity($user));
        $authRequest->setAuthorizationApproved(true);

        $location = $server->completeAuthorizationRequest($authRequest, new PsrResponse())->getHeaderLine('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $query['code'];
    }

    protected function exchangeAuthCode(OAuth2Client $client, string $code): array
    {
        return $this->requestTokens([
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => $client->redirect_uris[0],
            'client_id'     => $client->identifier,
            'client_secret' => 'secret',
        ]);
    }

    protected function refreshTokens(OAuth2Client $client, string $refreshToken): array
    {
        return $this->requestTokens([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id'     => $client->identifier,
            'client_secret' => 'secret',
        ]);
    }

    protected function requestTokens(array $body): array
    {
        /** @var AuthorizationServer $server */
        $server = $this->app->get(AuthorizationServer::class);
        $response = $server->respondToAccessTokenRequest((new Request())->withParsedBody($body), new PsrResponse());

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * Parses the ID token and asserts that it is signed with the public key
     */
    protected function parseIdToken(string $idToken): UnencryptedToken
    {
        /** @var UnencryptedToken $token */
        $token = (new Parser(new JoseEncoder()))->parse($idToken);

        $this->assertTrue((new Validator())->validate(
            $token,
            new SignedWith(new Sha256(), InMemory::file($this->oauth2KeyPath('public.key')))
        ));

        return $token;
    }
}
