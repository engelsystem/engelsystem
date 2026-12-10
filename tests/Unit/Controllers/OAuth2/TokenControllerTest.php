<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\OAuth2;

use Engelsystem\Controllers\OAuth2\ConvertsPsrResponses;
use Engelsystem\Controllers\OAuth2\TokenController;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\Test\Unit\Controllers\ControllerTestCase;
use Engelsystem\Test\Unit\OAuth2Server\UsesOAuth2Server;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversMethod(TokenController::class, '__construct')]
#[CoversMethod(TokenController::class, 'token')]
#[CoversTrait(ConvertsPsrResponses::class)]
#[AllowMockObjectsWithoutExpectations]
class TokenControllerTest extends ControllerTestCase
{
    use UsesOAuth2Server;

    protected OAuth2Client $client;

    protected User $user;

    public function testTokenRefresh(): void
    {
        $tokens = $this->issueTokens($this->client, $this->user);

        $response = $this->refresh($tokens['refresh_token']);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('no-store, private', $response->headers->get('cache-control'));
        $this->assertEquals('no-cache', $response->getHeaderLine('pragma'));
        $data = json_decode($response->getContent(), true);
        $this->assertEquals('Bearer', $data['token_type']);
        $this->assertNotEquals($tokens['access_token'], $data['access_token']);
        $this->assertNotEquals($tokens['refresh_token'], $data['refresh_token']);
    }

    public function testTokenRefreshAfterUserLostAccess(): void
    {
        $angelType = AngelType::factory()->create(['restricted' => false]);
        $this->client->angelTypes()->attach($angelType);
        $this->user->userAngelTypes()->attach($angelType);
        $tokens = $this->issueTokens($this->client, $this->user);

        $this->user->userAngelTypes()->detach($angelType);
        $response = $this->refresh($tokens['refresh_token']);

        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals('invalid_request', json_decode($response->getContent(), true)['error']);
        $this->assertTrue($this->log->hasWarningThatContains('OAuth2 token error'));
    }

    public function testTokenInvalidClient(): void
    {
        $request = $this->request->withParsedBody([
            'grant_type'    => 'refresh_token',
            'refresh_token' => 'foo',
            'client_id'     => $this->client->identifier,
            'client_secret' => 'wrong',
        ]);

        $response = $this->app->make(TokenController::class)->token($request);

        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals('invalid_client', json_decode($response->getContent(), true)['error']);
    }

    protected function refresh(string $refreshToken): Response
    {
        $request = $this->request->withParsedBody([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id'     => $this->client->identifier,
            'client_secret' => 'secret',
        ]);

        return $this->app->make(TokenController::class)->token($request);
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpOAuth2Server($this->config);

        $this->response = new Response();
        $this->app->instance(Response::class, $this->response);

        $this->client = OAuth2Client::factory()->create();
        $this->user = User::factory()->create();
    }
}
