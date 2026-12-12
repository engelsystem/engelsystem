<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\OAuth2;

use Engelsystem\Controllers\OAuth2\UserInfoController;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\Group;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\PersonalData;
use Engelsystem\Models\User\State;
use Engelsystem\Models\User\User;
use Engelsystem\Test\Unit\Controllers\ControllerTestCase;
use Engelsystem\Test\Unit\OAuth2Server\UsesOAuth2Server;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(UserInfoController::class, '__construct')]
#[CoversMethod(UserInfoController::class, 'userinfo')]
#[CoversMethod(UserInfoController::class, 'claims')]
#[AllowMockObjectsWithoutExpectations]
class UserInfoControllerTest extends ControllerTestCase
{
    use UsesOAuth2Server;

    protected OAuth2Client $client;

    protected User $user;

    public function testUserinfoWithoutAllowedScopes(): void
    {
        $this->client->update(['scopes' => []]);
        foreach ([[], ['profile', 'email']] as $requestedScopes) {
            $token = $this->issueTokens($this->client, $this->user, $requestedScopes)['access_token'];
            $this->assertSame(['sub' => (string) $this->user->id], $this->userinfo($token));
        }
    }

    public function testUserinfoProfile(): void
    {
        $token = $this->issueTokens($this->client, $this->user)['access_token'];

        $this->assertEquals([
            'sub'                => (string) $this->user->id,
            'name'               => $this->user->name,
            'preferred_username' => $this->user->name,
        ], $this->userinfo($token));

        $this->config->set('display_full_name', true);
        $this->config->set('enable_pronoun', true);

        $this->assertEquals([
            'sub'                => (string) $this->user->id,
            'name'               => 'Jane Doe',
            'preferred_username' => $this->user->name,
            'given_name'         => 'Jane',
            'family_name'        => 'Doe',
            'pronoun'            => 'she/her',
        ], $this->userinfo($token));
    }

    public function testUserinfoOmitsEmptyClaims(): void
    {
        $this->config->set('display_full_name', true);
        $this->config->set('enable_pronoun', true);
        $this->user->personalData->update(['first_name' => '', 'last_name' => 'Doe', 'pronoun' => null]);
        $token = $this->issueTokens($this->client, $this->user)['access_token'];

        $this->assertEquals([
            'sub'                => (string) $this->user->id,
            'name'               => 'Doe',
            'preferred_username' => $this->user->name,
            'family_name'        => 'Doe',
        ], $this->userinfo($token));
    }

    public function testUserinfoEmail(): void
    {
        $token = $this->issueTokens($this->client, $this->user, ['email'])['access_token'];

        $this->assertEquals(
            ['sub' => (string) $this->user->id, 'email' => $this->user->email, 'email_verified' => false],
            $this->userinfo($token)
        );

        $this->user->state->update(['email_confirmed' => true]);

        $this->assertTrue($this->userinfo($token)['email_verified']);
    }

    public function testUserinfoAngelTypesAndGroups(): void
    {
        $restricted = AngelType::factory()->create(['restricted' => true]);
        $unconfirmed = AngelType::factory()->create(['restricted' => true]);
        $open = AngelType::factory()->create(['restricted' => false]);
        $this->user->userAngelTypes()->attach($restricted, ['confirm_user_id' => $this->user->id, 'supporter' => true]);
        $this->user->userAngelTypes()->attach($unconfirmed);
        $this->user->userAngelTypes()->attach($open);
        $group = Group::factory()->create();
        $this->user->groups()->attach($group);

        $token = $this->issueTokens($this->client, $this->user, ['angeltypes', 'groups'])['access_token'];
        $info = $this->userinfo($token);

        $this->assertEqualsCanonicalizing([
            ['id' => $restricted->id, 'name' => $restricted->name, 'supporter' => true],
            ['id' => $open->id, 'name' => $open->name, 'supporter' => false],
        ], $info['angeltypes']);
        $this->assertEquals([$group->name], $info['groups']);
        $this->assertArrayNotHasKey('name', $info);
    }

    public function testUserinfoInvalidToken(): void
    {
        $response = $this->request('invalid');

        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals('Bearer error="invalid_token"', $response->getHeaderLine('WWW-Authenticate'));
        $this->assertEquals('invalid_token', json_decode($response->getContent(), true)['error']);
        $this->assertTrue($this->log->hasWarningThatContains('OAuth2 userinfo error'));
    }

    public function testUserinfoUserLostAccess(): void
    {
        $angelType = AngelType::factory()->create(['restricted' => false]);
        $this->client->angelTypes()->attach($angelType);
        $this->user->userAngelTypes()->attach($angelType);
        $token = $this->issueTokens($this->client, $this->user)['access_token'];

        $this->assertEquals(200, $this->request($token)->getStatusCode());

        $this->user->userAngelTypes()->detach($angelType);

        $this->assertEquals(401, $this->request($token)->getStatusCode());
    }

    public function testUserinfoClientDeactivated(): void
    {
        $token = $this->issueTokens($this->client, $this->user)['access_token'];

        $this->client->update(['active' => false]);

        $this->assertEquals(401, $this->request($token)->getStatusCode());
    }

    protected function request(string $token): Response
    {
        $request = Request::create('http://localhost/oauth2/userinfo', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        return $this->app->make(UserInfoController::class)->userinfo($request);
    }

    protected function userinfo(string $token): array
    {
        $response = $this->request($token);
        $this->assertEquals('application/json', $response->getHeaderLine('content-type'));

        return json_decode($response->getContent(), true);
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpOAuth2Server($this->config);

        $this->response = new Response();
        $this->app->instance(Response::class, $this->response);

        $this->client = OAuth2Client::factory()->create();
        $this->user = User::factory()
            ->has(PersonalData::factory(['first_name' => 'Jane', 'last_name' => 'Doe', 'pronoun' => 'she/her']))
            ->has(State::factory(['email_confirmed' => false]))
            ->create();
    }
}
