<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\OAuth2;

use Engelsystem\Config\Config;
use Engelsystem\Controllers\OAuth2\ChecksOAuth2ServerEnabled;
use Engelsystem\Http\Exceptions\HttpNotFound;
use Engelsystem\Http\Request;
use Engelsystem\Test\Unit\Controllers\Stub\ChecksOAuth2ServerEnabledImplementation;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversTrait(ChecksOAuth2ServerEnabled::class)]
class ChecksOAuth2ServerEnabledTest extends TestCase
{
    public function testHasPermission(): void
    {
        $config = new Config(['oauth2_server' => ['enabled' => true]]);
        $this->app->instance('config', $config);
        $controller = new ChecksOAuth2ServerEnabledImplementation();

        $this->assertNull($controller->hasPermission(new Request(), 'index'));

        $config->set('oauth2_server.enabled', false);
        $this->expectException(HttpNotFound::class);
        $controller->hasPermission(new Request(), 'index');
    }
}
