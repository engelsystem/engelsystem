<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server\ResponseType;

use Carbon\CarbonImmutable;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Entity\AccessTokenEntity;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use Engelsystem\OAuth2Server\ResponseType\IdTokenResponse;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\OAuth2Server\UsesOAuth2Server;
use Engelsystem\Test\Unit\TestCase;
use Lcobucci\JWT\Encoding\JoseEncoder;
use League\OAuth2\Server\CryptKey;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(IdTokenResponse::class, '__construct')]
#[CoversMethod(IdTokenResponse::class, 'setClaims')]
#[CoversMethod(IdTokenResponse::class, 'getExtraParams')]
class IdTokenResponseTest extends TestCase
{
    use HasDatabase;
    use UsesOAuth2Server;

    protected OAuth2Client $client;

    public function testGenerateHttpResponse(): void
    {
        $expires = CarbonImmutable::now()->addHour()->startOfSecond();
        $response = $this->createResponse(['openid', 'email'], $expires);
        $response->setClaims(['nonce' => 'some-nonce', 'auth_time' => 1337]);

        $data = json_decode((string) $response->generateHttpResponse(new PsrResponse())->getBody(), true);

        $token = $this->parseIdToken($data['id_token']);
        $this->assertEquals('RS256', $token->headers()->get('alg'));
        $this->assertEquals('some-key-id', $token->headers()->get('kid'));

        $payload = json_decode((new JoseEncoder())->base64UrlDecode(explode('.', $data['id_token'])[1]), true);
        $this->assertEquals('https://engelsystem.example.com', $payload['iss']);
        $this->assertSame('42', $payload['sub']);
        $this->assertSame($this->client->identifier, $payload['aud']);
        $this->assertSame($expires->getTimestamp(), $payload['exp']);
        $this->assertIsInt($payload['iat']);
        $this->assertEqualsWithDelta(time(), $payload['iat'], 5);
        $this->assertEquals('some-nonce', $payload['nonce']);
        $this->assertEquals(1337, $payload['auth_time']);
    }

    public function testGenerateHttpResponseWithoutOpenidScope(): void
    {
        $response = $this->createResponse(['profile'], CarbonImmutable::now()->addHour());
        $response->setClaims(['nonce' => 'some-nonce']);

        $data = json_decode((string) $response->generateHttpResponse(new PsrResponse())->getBody(), true);

        $this->assertNotEmpty($data['access_token']);
        $this->assertArrayNotHasKey('id_token', $data);
    }

    /**
     * @param string[] $scopes
     */
    protected function createResponse(array $scopes, CarbonImmutable $expires): IdTokenResponse
    {
        $privateKey = new CryptKey($this->oauth2KeyPath('private.key'));

        $accessToken = new AccessTokenEntity();
        $accessToken->setIdentifier('some-token');
        $accessToken->setClient(new ClientEntity($this->client));
        $accessToken->setUserIdentifier(42);
        $accessToken->setExpiryDateTime($expires);
        $accessToken->setPrivateKey($privateKey);
        foreach ($scopes as $scope) {
            $accessToken->addScope(new ScopeEntity($scope));
        }

        $response = new IdTokenResponse('https://engelsystem.example.com', 'some-key-id');
        $response->setPrivateKey($privateKey);
        $response->setAccessToken($accessToken);

        return $response;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->client = OAuth2Client::factory()->create();
    }
}
