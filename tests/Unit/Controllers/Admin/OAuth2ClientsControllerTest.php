<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\Admin;

use Engelsystem\Controllers\Admin\OAuth2ClientsController;
use Engelsystem\Controllers\OAuth2\ChecksOAuth2ServerEnabled;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\Http\Exceptions\ValidationException;
use Engelsystem\Http\Validation\Validator;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Test\Unit\Controllers\ControllerTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversMethod(OAuth2ClientsController::class, '__construct')]
#[CoversMethod(OAuth2ClientsController::class, 'index')]
#[CoversMethod(OAuth2ClientsController::class, 'edit')]
#[CoversMethod(OAuth2ClientsController::class, 'save')]
#[CoversMethod(OAuth2ClientsController::class, 'delete')]
#[CoversMethod(OAuth2ClientsController::class, 'showEdit')]
#[CoversTrait(ChecksOAuth2ServerEnabled::class)]
#[AllowMockObjectsWithoutExpectations]
class OAuth2ClientsControllerTest extends ControllerTestCase
{
    protected OAuth2Client $client;

    protected AngelType $angelType;

    public function testHasPermissionDisabled(): void
    {
        $controller = $this->app->make(OAuth2ClientsController::class);
        $this->config->set('oauth2_server.enabled', false);

        $this->expectException(HttpNotFound::class);
        $controller->hasPermission($this->request, 'index');
    }

    public function testIndex(): void
    {
        $this->response->expects($this->once())
            ->method('withView')
            ->willReturnCallback(function ($view, $data) {
                $this->assertEquals('admin/oauth2-clients/index', $view);
                $this->assertEquals([$this->client->id], $data['clients']->pluck('id')->all());

                return $this->response;
            });

        $this->createController()->index();
    }

    public function testEdit(): void
    {
        $this->request->attributes->set('client_id', $this->client->id);
        $this->response->expects($this->once())
            ->method('withView')
            ->willReturnCallback(function ($view, $data) {
                $this->assertEquals('admin/oauth2-clients/edit', $view);
                $this->assertEquals($this->client->id, $data['client']->id);
                $this->assertNull($data['secret']);
                $this->assertEquals([$this->angelType->id => $this->angelType->name], $data['angel_types']->all());
                $this->assertEquals(
                    ['authorization_code' => 'authorization_code', 'refresh_token' => 'refresh_token'],
                    $data['grants']
                );
                $this->assertEquals('oauth2.scope.email', $data['scopes']['email']);

                return $this->response;
            });

        $this->createController()->edit($this->request);
    }

    public function testSaveInvalid(): void
    {
        $this->expectException(ValidationException::class);

        $this->createController()->save($this->request->withParsedBody(['name' => 'Foo']));
    }

    public function testSaveCreate(): void
    {
        $this->request = $this->request->withParsedBody([
            'name'          => 'Wiki',
            'identifier'    => '',
            'redirect_uris' => " https://wiki.example.com/callback\n\nhttps://wiki.example.com/other \n",
            'grants'        => ['authorization_code', 'password'],
            'scopes'        => ['email', 'openid', 'offline_access'],
            'angel_types'   => [$this->angelType->id, 1337],
            'confidential'  => '1',
            'active'        => '1',
        ]);
        $this->response->expects($this->once())
            ->method('redirectTo')
            ->willReturnCallback(function ($url) {
                $id = OAuth2Client::whereName('Wiki')->firstOrFail()->id;
                $this->assertSame('http://localhost/admin/oauth2-clients/edit/' . $id, $url);

                return $this->response;
            });

        $controller = $this->createController();
        $controller->save($this->request);

        /** @var OAuth2Client $client */
        $client = OAuth2Client::whereName('Wiki')->first();
        $this->request->attributes->set('client_id', $client->id);
        $secrets = [];
        $this->response->expects($this->exactly(2))
            ->method('withView')
            ->willReturnCallback(function ($view, $data) use (&$secrets) {
                $this->assertSame('admin/oauth2-clients/edit', $view);
                $secrets[] = $data['secret'];

                return $this->response;
            });
        $controller->edit($this->request);
        $controller->edit($this->request);
        $this->assertTrue(password_verify($secrets[0], $client->secret));
        $this->assertNull($secrets[1]);

        $this->assertEquals(40, strlen($client->identifier));
        $this->assertEquals(
            ['https://wiki.example.com/callback', 'https://wiki.example.com/other'],
            $client->redirect_uris
        );
        $this->assertEquals(['authorization_code'], $client->grants);
        $this->assertEquals(['openid', 'email'], $client->scopes);
        $this->assertEquals([$this->angelType->id], $client->angelTypes->pluck('id')->all());
        $this->assertTrue($client->confidential);
        $this->assertTrue($client->active);
        $this->assertHasNotification('oauth2.client.edit.success');
        $this->assertTrue($this->log->hasInfoThatContains('Saved OAuth2 client'));
    }

    public function testSaveCustomIdentifier(): void
    {
        $data = [
            'name'          => 'Wiki',
            'identifier'    => 'wiki.example-40c3',
            'redirect_uris' => 'https://wiki.example.com/callback',
            'grants'        => ['authorization_code'],
            'scopes'        => ['profile'],
        ];
        $this->response->expects($this->once())->method('redirectTo')->willReturn($this->response);
        $controller = $this->createController();
        $controller->save($this->request->withParsedBody($data));
        $this->assertSame($data['identifier'], OAuth2Client::whereName('Wiki')->firstOrFail()->identifier);

        $data['name'] = 'Another wiki';
        try {
            $controller->save($this->request->withParsedBody($data));
            $this->fail('A duplicate client ID must be rejected');
        } catch (ValidationException $e) {
            $this->assertSame(['identifier' => ['validation.identifier.exists']], $e->getValidator()->getErrors());
        }
        $this->assertFalse(OAuth2Client::whereName('Another wiki')->exists());
    }

    public function testSaveInvalidIdentifier(): void
    {
        foreach ([' ', "wiki\n", str_repeat('a', 81)] as $identifier) {
            try {
                $this->createController()->save($this->request->withParsedBody([
                    'name'          => 'Wiki',
                    'identifier'    => $identifier,
                    'redirect_uris' => 'https://wiki.example.com/callback',
                    'grants'        => ['authorization_code'],
                    'scopes'        => ['profile'],
                ]));
                $this->fail('An invalid client ID must be rejected');
            } catch (ValidationException $e) {
                $this->assertSame(['identifier' => ['validation.identifier.regex']], $e->getValidator()->getErrors());
            }
        }
    }

    public function testSaveUpdate(): void
    {
        $this->client->angelTypes()->attach($this->angelType);
        $secret = $this->client->secret;
        $identifier = $this->client->identifier;
        $this->request->attributes->set('client_id', $this->client->id);
        $this->request = $this->request->withParsedBody([
            'name'          => 'Renamed',
            'identifier'    => 'replacement',
            'redirect_uris' => 'https://example.com/callback',
            'grants'        => ['authorization_code'],
            'confidential'  => '1',
        ]);
        $this->response->expects($this->once())
            ->method('redirectTo')
            ->with('http://localhost/admin/oauth2-clients/edit/' . $this->client->id)
            ->willReturn($this->response);

        $this->createController()->save($this->request);

        $this->client->refresh();
        $this->assertEquals('Renamed', $this->client->name);
        $this->assertSame([], $this->client->scopes);
        $this->assertEquals($identifier, $this->client->identifier);
        $this->assertEquals($secret, $this->client->secret);
        $this->assertFalse($this->client->active);
        $this->assertTrue($this->client->angelTypes->isEmpty());
    }

    public function testSaveRegenerateSecret(): void
    {
        $secret = $this->client->secret;
        $this->request->attributes->set('client_id', $this->client->id);
        $this->request = $this->request->withParsedBody([
            'name'              => $this->client->name,
            'redirect_uris'     => 'https://example.com/callback',
            'grants'            => ['authorization_code'],
            'scopes'            => ['profile'],
            'confidential'      => '1',
            'regenerate_secret' => '1',
        ]);
        $this->response->expects($this->once())
            ->method('redirectTo')
            ->with('http://localhost/admin/oauth2-clients/edit/' . $this->client->id)
            ->willReturn($this->response);

        $this->createController()->save($this->request);

        $this->client->refresh();
        $this->assertNotEquals($secret, $this->client->secret);
        $generated = $this->session->get('oauth2_client_secret.' . $this->client->id);
        $this->assertTrue(password_verify($generated, $this->client->secret));
    }

    public function testSavePublicClient(): void
    {
        $this->request->attributes->set('client_id', $this->client->id);
        $this->request = $this->request->withParsedBody([
            'name'          => $this->client->name,
            'redirect_uris' => 'https://example.com/callback',
            'grants'        => ['authorization_code'],
            'scopes'        => ['profile'],
        ]);
        $this->response->expects($this->once())
            ->method('redirectTo')
            ->willReturn($this->response);

        $this->createController()->save($this->request);

        $this->assertNull($this->client->fresh()->secret);
        $this->assertFalse($this->client->fresh()->confidential);
    }

    public function testSaveDelete(): void
    {
        OAuth2AccessToken::factory()->create(['oauth2_client_id' => $this->client->id]);
        $this->request->attributes->set('client_id', $this->client->id);
        $this->response->expects($this->once())
            ->method('redirectTo')
            ->with('http://localhost/admin/oauth2-clients')
            ->willReturn($this->response);

        $this->createController()->save($this->request->withParsedBody(['delete' => '1']));

        $this->assertNull(OAuth2Client::find($this->client->id));
        $this->assertEquals(0, OAuth2AccessToken::count());
        $this->assertHasNotification('oauth2.client.delete.success');
        $this->assertTrue($this->log->hasInfoThatContains('Deleted OAuth2 client'));
    }

    protected function createController(): OAuth2ClientsController
    {
        /** @var OAuth2ClientsController $controller */
        $controller = $this->app->make(OAuth2ClientsController::class);
        $controller->setValidator(new Validator());

        return $controller;
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->config->set('oauth2_server.enabled', true);

        $this->client = OAuth2Client::factory()->create();
        $this->angelType = AngelType::factory()->create();
    }
}
