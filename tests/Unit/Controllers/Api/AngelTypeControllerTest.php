<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\Api;

use Engelsystem\Controllers\Api\AngelTypeController;
use Engelsystem\Controllers\Api\Resources\AngelTypeResource;
use Engelsystem\Controllers\Api\Resources\UserAngelTypeResource;
use Engelsystem\Helpers\Authenticator;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\User\User;
use Engelsystem\Models\UserAngelType;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(AngelTypeController::class, 'index')]
#[CoversMethod(AngelTypeResource::class, 'toArray')]
#[CoversMethod(AngelTypeController::class, 'ofUser')]
#[CoversMethod(UserAngelTypeResource::class, 'toArray')]
#[AllowMockObjectsWithoutExpectations]
class AngelTypeControllerTest extends ApiBaseControllerTestCase
{
    public function testIndex(): void
    {
        $items = AngelType::factory(3)->create();

        $controller = new AngelTypeController(new Response());

        $response = $controller->index();
        $this->validateApiResponse('/angeltypes', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $data);
        $this->assertCount(3, $data['data']);
        $first = $items->first();
        $this->assertCount(1, collect($data['data'])->filter(function ($item) use ($first) {
            if ($item['name'] !== $first->getAttribute('name')) {
                return false;
            }

            $this->assertEquals($item['description'], $first->getAttribute('description'), 'Description matches');
            $this->assertEquals($item['restricted'], $first->getAttribute('restricted'), 'Restricted matches');
            $this->assertEquals($item['shift'], [
                'self_signup' => $first->getAttribute('shift_self_signup'),
            ], 'Shift matches');
            $this->assertEquals($item['requirements'], [
                'introduction' => $first->getAttribute('restricted'),
                'drivers_license' => $first->getAttribute('requires_driver_license'),
                'ifsg_certificate' => $first->getAttribute('requires_ifsg_certificate'),
            ], 'Requirements match');
            $this->assertEquals($item['display'], [
                'registration' => !$first->getAttribute('hide_register'),
                'shift_view' => !$first->getAttribute('hide_on_shift_view'),
                'dashboard' => $first->getAttribute('show_on_dashboard'),
            ], 'Display matches');
            $this->assertEquals($item['contact'], [
                'name' => $first->getAttribute('contact_name'),
                'email' => $first->getAttribute('contact_email'),
                'dect' => $first->getAttribute('contact_dect'),
            ], 'Contact matches');

            return true;
        }));
    }

    public function testOfUser(): void
    {
        $user = User::factory()->create();
        $items = UserAngelType::factory(3)->create(['user_id' => $user->id]);

        $controller = new AngelTypeController(new Response());

        $response = $controller->ofUser(new Request([], [], ['user_id' => $user->id]));
        $this->validateApiResponse('/users/{id}/angeltypes', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $data);
        $this->assertCount(3, $data['data']);
        $this->assertCount(1, collect($data['data'])->filter(function ($item) use ($items) {
            return $item['angeltype']['id'] == $items->first()->angelType->id;
        }));
    }

    public function testEntriesOfUserSelf(): void
    {
        $user = User::factory()->create();

        $auth = $this->createMock(Authenticator::class);
        $this->setExpects($auth, 'user', null, $user);

        $request = new Request();
        $request = $request->withAttribute('user_id', 'self');

        $controller = new AngelTypeController(new Response());
        $controller->setAuth($auth);

        $response = $controller->ofUser($request);
        $this->validateApiResponse('/users/{id}/angeltypes', 'get', $response);
    }

    public function testEntriesByUserNotFound(): void
    {
        $request = new Request();
        $request = $request->withAttribute('user_id', 42);

        $controller = new AngelTypeController(new Response());

        $this->expectException(ModelNotFoundException::class);
        $controller->ofUser($request);
    }
}
