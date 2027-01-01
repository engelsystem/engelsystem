<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Renderer;

use Engelsystem\Renderer\TwigLoader;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversMethod(TwigLoader::class, 'findTemplate')]
#[CoversMethod(TwigLoader::class, 'getCacheKey')]
class TwigLoaderTest extends TestCase
{
    public function testFindTemplate(): void
    {
        $loader = new TwigLoader();

        $loader->setPaths(__DIR__);
        $realPath = __DIR__ . '/Stub/foo.twig';

        $return = $loader->findTemplate('Stub/foo.twig');
        $this->assertEquals($realPath, $return);

        $return = $loader->findTemplate('Stub/foo');
        $this->assertEquals($realPath, $return);
    }

    public function testGetCacheKeyDependsOnPaths(): void
    {
        $loader = new TwigLoader(__DIR__ . '/Stub');
        $key = $loader->getCacheKey('foo.twig');

        $loader->prependPath(__DIR__ . '/Stub/Plugin/A/views');
        $this->assertNotEquals($key, $loader->getCacheKey('foo.twig'));

        $loader->setPaths([__DIR__ . '/Stub']);
        $this->assertEquals($key, $loader->getCacheKey('foo.twig'));
    }
}
