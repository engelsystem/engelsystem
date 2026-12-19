<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\Api;

use Engelsystem\Controllers\Api\OwnAuth;
use Engelsystem\Controllers\Api\Resources\UserAngelTypeReferenceResource;
use Engelsystem\Controllers\Api\Resources\UserDetailResource;
use Engelsystem\Controllers\Api\Resources\UserResource;
use Engelsystem\Controllers\Api\Resources\WorklogResource;
use Engelsystem\Controllers\Api\UsersController;
use Engelsystem\Helpers\Authenticator;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth;
use Engelsystem\Models\User\Contact;
use Engelsystem\Models\User\PersonalData;
use Engelsystem\Models\User\Settings;
use Engelsystem\Models\User\State;
use Engelsystem\Models\User\User;
use Engelsystem\Models\Worklog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversMethod(UsersController::class, 'index')]
#[CoversMethod(UsersController::class, 'user')]
#[CoversMethod(UserDetailResource::class, 'toArray')]
#[CoversMethod(UserResource::class, 'toArray')]
#[CoversMethod(UsersController::class, 'entriesByAngeltype')]
#[CoversMethod(UserAngelTypeReferenceResource::class, 'toArray')]
#[CoversMethod(UsersController::class, 'worklogs')]
#[CoversMethod(WorklogResource::class, 'toArray')]
#[CoversMethod(OwnAuth::class, 'hasPermission')]
#[AllowMockObjectsWithoutExpectations]
class UsersControllerTest extends ApiBaseControllerTestCase
{
    public function testIndex(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $controller = new UsersController(new Response());

        $response = $controller->index();
        $this->validateApiResponse('/users', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);

        $this->assertArrayHasKey('data', $data);
        $this->assertIsArray($data['data']);
        $this->assertNotEmpty($data['data']);

        $firstUser = $data['data'][0];
        $this->assertArrayHasKey('id', $firstUser);
        $this->assertEquals($user->id, $firstUser['id']);
        $this->assertArrayHasKey('name', $firstUser);
        $this->assertEquals($user->name, $firstUser['name']);
    }

    public function testUser(): void
    {
        $user = User::factory()
            ->has(Contact::factory())
            ->has(PersonalData::factory())
            ->has(Settings::factory())
            ->has(State::factory())
            ->has(OAuth::factory())
            ->create();

        $auth = $this->createMock(Authenticator::class);
        $this->setExpects($auth, 'user', null, $user, $this->atLeastOnce());

        $request = new Request();
        $request = $request->withAttribute('user_id', 'self');

        $controller = new UsersController(new Response());
        $controller->setAuth($auth);

        $response = $controller->user($request);
        $this->validateApiResponse('/users/{id}', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('id', $data['data']);
        $this->assertEquals($user->id, $data['data']['id']);
        $this->assertArrayHasKey('name', $data['data']);
        $this->assertEquals($user->name, $data['data']['name']);
        $this->assertArrayHasKey('email', $data['data']);
        $this->assertArrayHasKey('dates', $data['data']);
        $this->assertArrayHasKey('contact', $data['data']);
        $this->assertArrayHasKey('oauth', $data['data']);
    }

    public function testUserById(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()
            ->has(Contact::factory())
            ->has(PersonalData::factory())
            ->has(Settings::factory())
            ->has(State::factory())
            ->create();

        $auth = $this->createMock(Authenticator::class);
        $this->setExpects($auth, 'user', null, $user, $this->atLeastOnce());

        $request = new Request();
        $request = $request->withAttribute('user_id', $otherUser->id);

        $controller = new UsersController(new Response());
        $controller->setAuth($auth);

        $response = $controller->user($request);
        $this->validateApiResponse('/users/{id}', 'get', $response);

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('id', $data['data']);
        $this->assertEquals($otherUser->id, $data['data']['id']);
        $this->assertArrayNotHasKey('dates', $data['data']);
        $this->assertArrayNotHasKey('oauth', $data['data']);
    }

    public function testUserNotFound(): void
    {
        $request = new Request();
        $request = $request->withAttribute('user_id', 42);

        $controller = new UsersController(new Response());

        $this->expectException(ModelNotFoundException::class);
        $controller->user($request);
    }

    public function testEntriesByAngeltype(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $controller = new UsersController(new Response());
        /** @var AngelType $angelType */
        $angelType = AngelType::factory()->create();
        $user->userAngelTypes()->attach($angelType);
        $request = new Request([], [], ['angeltype_id' => $angelType->id]);

        $response = $controller->entriesByAngeltype($request);
        $this->validateApiResponse('/angeltypes/{id}/users', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);

        $this->assertArrayHasKey('data', $data);
        $this->assertIsArray($data['data']);
        $this->assertNotEmpty($data['data']);

        $firstEntry = $data['data'][0];
        $this->assertArrayHasKey('user', $firstEntry);
        $this->assertArrayHasKey('confirmed', $firstEntry);
        $this->assertArrayHasKey('supporter', $firstEntry);

        $firstUser = $firstEntry['user'];
        $this->assertArrayHasKey('id', $firstUser);
        $this->assertEquals($user->id, $firstUser['id']);
    }

    public function testWorklogs(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $controller = new UsersController(new Response());
        /** @var Worklog $worklog */
        $worklog = Worklog::factory()->create(['user_id' => $user->id, 'hours' => 1.23]);
        $request = new Request([], [], ['user_id' => $user->id]);

        $response = $controller->worklogs($request);
        $this->validateApiResponse('/users/{id}/worklogs', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);

        $this->assertArrayHasKey('data', $data);
        $this->assertIsArray($data['data']);
        $this->assertNotEmpty($data['data']);

        $firstEntry = $data['data'][0];
        $this->assertArrayHasKey('id', $firstEntry);
        $this->assertArrayHasKey('description', $firstEntry);
        $this->assertArrayHasKey('hours', $firstEntry);

        $this->assertEquals($worklog->hours, $firstEntry['hours']);
    }

    public function testWorklogsSelf(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        /** @var Worklog $worklog */
        $worklog = Worklog::factory()->create(['user_id' => $user->id, 'hours' => 1.23]);
        Worklog::factory()->create(['user_id' => $otherUser->id, 'hours' => 4.56]);

        $auth = $this->createMock(Authenticator::class);
        $this->setExpects($auth, 'user', null, $user, $this->atLeastOnce());

        $request = new Request();
        $request = $request->withAttribute('user_id', 'self');

        $controller = new UsersController(new Response());
        $controller->setAuth($auth);

        $response = $controller->worklogs($request);
        $this->validateApiResponse('/users/{id}/worklogs', 'get', $response);

        $data = json_decode($response->getContent(), true);

        $this->assertArrayHasKey('data', $data);
        $this->assertCount(1, $data['data']);
        $this->assertEquals($worklog->id, $data['data'][0]['id']);
        $this->assertEquals($worklog->hours, $data['data'][0]['hours']);
    }

    public function testWorklogsNotFound(): void
    {
        $request = new Request();
        $request = $request->withAttribute('user_id', 42);

        $controller = new UsersController(new Response());

        $this->expectException(ModelNotFoundException::class);
        $controller->worklogs($request);
    }

    public function testHasPermissionSelfWithApiOwn(): void
    {
        $user = User::factory()->create();

        /** @var Authenticator|MockObject $auth */
        $auth = $this->createMock(Authenticator::class);
        $auth->method('user')->willReturn($user);
        $auth->method('can')->with('api.own')->willReturn(true);

        $controller = new UsersController(new Response());
        $controller->setAuth($auth);
        $request = (new Request())->withAttribute('user_id', 'self');

        $this->assertTrue($controller->hasPermission($request, 'user'));
        $this->assertTrue($controller->hasPermission($request, 'worklogs'));
    }

    public function testHasPermissionFallsThroughForUnrelatedMethods(): void
    {
        $controller = new UsersController(new Response());
        $request = new Request();

        $this->assertNull($controller->hasPermission($request, 'index'));
    }
}
