<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\OAuth2;

use Carbon\Carbon;
use Engelsystem\Controllers\NotificationType;
use Engelsystem\Controllers\OAuth2\AuthorizationController;
use Engelsystem\Controllers\OAuth2\ConvertsPsrResponses;
use Engelsystem\Helpers\Authenticator;
use Engelsystem\Http\Exceptions\HttpException;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\ScopeEntity;
use Engelsystem\OAuth2Server\Entity\UserEntity;
use Engelsystem\Renderer\Renderer;
use Engelsystem\Test\Unit\Controllers\ControllerTestCase;
use Engelsystem\Test\Unit\OAuth2Server\UsesOAuth2Server;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversMethod(AuthorizationController::class, '__construct')]
#[CoversMethod(AuthorizationController::class, 'authorize')]
#[CoversMethod(AuthorizationController::class, 'processAuthorization')]
#[CoversMethod(AuthorizationController::class, 'login')]
#[CoversMethod(AuthorizationController::class, 'promptNone')]
#[CoversMethod(AuthorizationController::class, 'authTime')]
#[CoversMethod(AuthorizationController::class, 'validateRequest')]
#[CoversMethod(AuthorizationController::class, 'redirectUriWithState')]
#[CoversMethod(AuthorizationController::class, 'errorResponse')]
#[CoversTrait(ConvertsPsrResponses::class)]
#[CoversMethod(UserEntity::class, '__construct')]
#[CoversMethod(UserEntity::class, 'getIdentifier')]
#[AllowMockObjectsWithoutExpectations]
class AuthorizationControllerTest extends ControllerTestCase
{
    use UsesOAuth2Server;

    protected ?User $loggedInUser;

    protected Renderer&MockObject $renderer;

    protected OAuth2Client $client;

    protected User $user;

    protected array $query;

    public function testAuthorizeNotLoggedIn(): void
    {
        $this->loggedInUser = null;
        $request = Request::create('http://localhost/oauth2/authorize?' . http_build_query($this->query));

        $response = $this->createController()->authorize($request);

        $this->assertEquals('http://localhost/login', $response->getHeaderLine('location'));
        $this->assertEquals(
            '/oauth2/authorize?' . http_build_query($this->query),
            $this->session->get('oauth2_target_url')
        );
        $this->assertTrue($this->session->get('oauth2_target_expires_at')->between(
            Carbon::now()->addMinutes(9),
            Carbon::now()->addMinutes(11)
        ));
    }

    public function testAuthorize(): void
    {
        $this->query['scope'] = 'profile email groups';
        $this->renderer->expects($this->once())
            ->method('render')
            ->willReturnCallback(function (string $view, array $data) {
                $this->assertEquals('pages/oauth2/authorize', $view);
                $this->assertEquals($this->client->id, $data['client']->id);
                $this->assertEquals(
                    ['profile', 'email'],
                    array_map(fn(ScopeEntity $scope) => $scope->getIdentifier(), $data['scopes'])
                );
                $this->assertEquals(
                    [$data['request_id'] => $this->query],
                    $this->session->get('oauth2_authorize_requests')
                );

                return 'consent';
            });

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertEquals('consent', $response->getContent());
    }

    public function testAuthorizeMaxAge(): void
    {
        $this->startSession(time() - 60);
        $this->query['max_age'] = '3600';
        $this->renderer->expects($this->once())
            ->method('render')
            ->willReturn('consent');

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertEquals('consent', $response->getContent());
    }

    public function testAuthorizeMaxAgeExceeded(): void
    {
        $this->startSession(time() - 60);
        $this->session->set('user_id', $this->user->id);
        $this->query['max_age'] = '30';
        $request = Request::create('http://localhost/oauth2/authorize?' . http_build_query($this->query));

        $response = $this->createController()->authorize($request);

        $this->assertEquals('http://localhost/login', $response->getHeaderLine('location'));
        $this->assertFalse($this->session->has('user_id'));
        unset($this->query['max_age']);
        $this->assertEquals(
            '/oauth2/authorize?' . http_build_query($this->query),
            $this->session->get('oauth2_target_url')
        );
    }

    public function testAuthorizePromptLogin(): void
    {
        $this->session->set('user_id', $this->user->id);
        $this->query['prompt'] = 'login consent';
        $request = Request::create('http://localhost/oauth2/authorize?' . http_build_query($this->query));

        $response = $this->createController()->authorize($request);

        $this->assertEquals('http://localhost/login', $response->getHeaderLine('location'));
        $this->assertFalse($this->session->has('user_id'));
        $this->assertStringNotContainsString('prompt', $this->session->get('oauth2_target_url'));
    }

    public function testAuthorizePromptNoneNotLoggedIn(): void
    {
        $this->loggedInUser = null;
        $this->query['prompt'] = 'none';

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertStringStartsWith(
            'https://example.com/callback?state=some-state&error=login_required',
            $response->getHeaderLine('location')
        );
        $this->assertNull($this->session->get('oauth2_target_url'));
    }

    public function testAuthorizePromptNoneMaxAgeExceeded(): void
    {
        $this->startSession(time() - 60);
        $this->query['prompt'] = 'none';
        $this->query['max_age'] = '0';

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertStringContainsString('error=login_required', $response->getHeaderLine('location'));
    }

    public function testAuthorizePromptNoneLoggedIn(): void
    {
        $this->query['prompt'] = 'none';

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertStringStartsWith(
            'https://example.com/callback?state=some-state&error=consent_required',
            $response->getHeaderLine('location')
        );
        $this->assertEmpty($this->session->get('oauth2_authorize_requests'));
    }

    public function testAuthorizePromptNoneInvalidClient(): void
    {
        $this->loggedInUser = null;
        $this->query['prompt'] = 'none';
        $this->query['client_id'] = 'unknown';

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('oauth2.authorize.invalid');

        $this->createController()->authorize($this->request->withQueryParams($this->query));
    }

    public function testAuthorizeInvalidClient(): void
    {
        $this->query['client_id'] = 'unknown';

        try {
            $this->createController()->authorize($this->request->withQueryParams($this->query));
            $this->fail('Expected HttpException');
        } catch (HttpException $e) {
            $this->assertEquals(401, $e->getStatusCode());
            $this->assertEquals('oauth2.authorize.invalid', $e->getMessage());
        }

        $this->assertTrue($this->log->hasWarningThatContains('OAuth2 authorization error'));
    }

    public function testAuthorizePlainCodeChallenge(): void
    {
        $this->query['code_challenge'] = str_repeat('a', 43);
        $this->query['code_challenge_method'] = 'plain';

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('oauth2.authorize.invalid');

        $this->createController()->authorize($this->request->withQueryParams($this->query));
    }

    public function testAuthorizeUserNotAllowed(): void
    {
        $this->client->angelTypes()->attach(AngelType::factory()->create());

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertEquals(302, $response->getStatusCode());
        $location = $response->getHeaderLine('location');
        $this->assertStringStartsWith('https://example.com/callback?state=some-state&error=access_denied', $location);
        $this->assertEmpty($this->session->get('oauth2_authorize_requests'));
    }

    public function testAuthorizeUserNotAllowedWithoutState(): void
    {
        unset($this->query['state']);
        $this->client->update(['redirect_uris' => ['https://example.com/callback?foo=bar']]);
        $this->query['redirect_uri'] = 'https://example.com/callback?foo=bar';
        $this->client->angelTypes()->attach(AngelType::factory()->create());

        $response = $this->createController()->authorize($this->request->withQueryParams($this->query));

        $this->assertStringStartsWith(
            'https://example.com/callback?foo=bar&error=access_denied',
            $response->getHeaderLine('location')
        );
    }

    public function testProcessAuthorizationNotLoggedIn(): void
    {
        $this->loggedInUser = null;

        $response = $this->createController()->processAuthorization($this->request);

        $this->assertEquals('http://localhost/login', $response->getHeaderLine('location'));
    }

    public function testProcessAuthorizationUnknownRequest(): void
    {
        $this->session->set('oauth2_authorize_requests', ['other-tab' => $this->query]);
        $request = $this->request->withParsedBody(['request_id' => 'unknown', 'approve' => '1']);

        $response = $this->createController()->processAuthorization($request);

        $this->assertEquals('http://localhost/', $response->getHeaderLine('location'));
        $this->assertHasNotification('oauth2.authorize.expired', NotificationType::ERROR);
        $this->assertEquals(['other-tab' => $this->query], $this->session->get('oauth2_authorize_requests'));
    }

    public function testProcessAuthorizationApprove(): void
    {
        $otherTab = ['client_id' => 'other'] + $this->query;
        $this->session->set('oauth2_authorize_requests', ['this-tab' => $this->query, 'other-tab' => $otherTab]);
        $request = $this->request->withParsedBody(['request_id' => 'this-tab', 'approve' => '1']);

        $response = $this->createController()->processAuthorization($request);

        $this->assertEquals(302, $response->getStatusCode());
        parse_str(parse_url($response->getHeaderLine('location'), PHP_URL_QUERY), $query);
        $this->assertEquals('some-state', $query['state']);
        $this->assertNotEmpty($query['code']);
        $this->assertEquals(1, OAuth2AuthCode::whereUserId($this->user->id)->count());
        $this->assertEquals(['other-tab' => $otherTab], $this->session->get('oauth2_authorize_requests'));
        $this->assertTrue($this->log->hasInfoThatContains('OAuth2 authorization {decision}'));
    }

    public function testProcessAuthorizationIdTokenClaims(): void
    {
        $this->query['nonce'] = 'some-nonce';
        $this->session->set('oauth2_authorize_requests', ['this-tab' => $this->query]);
        $request = $this->request->withParsedBody(['request_id' => 'this-tab', 'approve' => '1']);

        $this->createController()->processAuthorization($request);

        /** @var OAuth2AuthCode $authCode */
        $authCode = OAuth2AuthCode::whereUserId($this->user->id)->first();
        $this->assertEquals('some-nonce', $authCode->nonce);
        $this->assertEquals($this->session->getMetadataBag()->getCreated(), $authCode->auth_time);
    }

    public function testProcessAuthorizationDeny(): void
    {
        $this->session->set('oauth2_authorize_requests', ['this-tab' => $this->query]);
        $request = $this->request->withParsedBody(['request_id' => 'this-tab', 'deny' => '1']);

        $response = $this->createController()->processAuthorization($request);

        $this->assertStringStartsWith(
            'https://example.com/callback?state=some-state&error=access_denied',
            $response->getHeaderLine('location')
        );
        $this->assertEquals(0, OAuth2AuthCode::count());
    }

    public function testProcessAuthorizationUserLostAccess(): void
    {
        $angelType = AngelType::factory()->create(['restricted' => false]);
        $this->client->angelTypes()->attach($angelType);
        $this->session->set('oauth2_authorize_requests', ['this-tab' => $this->query]);
        $request = $this->request->withParsedBody(['request_id' => 'this-tab', 'approve' => '1']);

        $response = $this->createController()->processAuthorization($request);

        $this->assertStringContainsString('error=access_denied', $response->getHeaderLine('location'));
        $this->assertEquals(0, OAuth2AuthCode::count());
    }

    protected function startSession(int $createdAt): void
    {
        $storage = new MockArraySessionStorage();
        $storage->setSessionData(['_sf2_meta' => ['c' => $createdAt, 'u' => $createdAt, 'l' => 0]]);
        $this->session = new Session($storage);
        $this->session->start();
        $this->app->instance('session', $this->session);
        $this->app->instance(Session::class, $this->session);
        $this->app->instance(SessionInterface::class, $this->session);
    }

    protected function createController(): AuthorizationController
    {
        return $this->app->make(AuthorizationController::class);
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpOAuth2Server($this->config);

        $this->renderer = $this->mockRenderer(false);
        $this->response = new Response('', 200, [], $this->renderer);
        $this->app->instance(Response::class, $this->response);

        $this->user = User::factory()->create();
        $this->loggedInUser = $this->user;
        $auth = $this->createStub(Authenticator::class);
        $auth->method('user')->willReturnCallback(fn() => $this->loggedInUser);
        $this->app->instance(Authenticator::class, $auth);

        $this->client = OAuth2Client::factory()->create([
            'redirect_uris' => ['https://example.com/callback'],
            'scopes'        => ['profile', 'email'],
        ]);
        $this->query = [
            'response_type' => 'code',
            'client_id'     => $this->client->identifier,
            'redirect_uri'  => 'https://example.com/callback',
            'scope'         => 'profile',
            'state'         => 'some-state',
        ];
    }
}
