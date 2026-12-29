<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\Api;

use Engelsystem\Controllers\Api\Resources\TagResource;
use Engelsystem\Controllers\Api\TagsController;
use Engelsystem\Http\Response;
use Engelsystem\Models\Tag;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(TagsController::class, 'index')]
#[CoversMethod(TagResource::class, 'toArray')]
#[AllowMockObjectsWithoutExpectations]
class TagsControllerTest extends ApiBaseControllerTestCase
{
    public function testIndex(): void
    {
        $items = Tag::factory(4)->create();

        $controller = new TagsController(new Response());

        $response = $controller->index();
        $this->validateApiResponse('/tags', 'get', $response);

        $this->assertEquals(['application/json'], $response->getHeader('content-type'));
        $this->assertJson($response->getContent());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $data);
        $this->assertCount(4, $data['data']);

        $this->assertCount(1, collect($data['data'])->filter(function ($item) use ($items) {
            return $item['name'] == $items->first()->getAttribute('name');
        }));
    }
}
