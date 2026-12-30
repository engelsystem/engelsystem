<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Api;

use Engelsystem\Controllers\Api\Resources\TagResource;
use Engelsystem\Http\Response;
use Engelsystem\Models\Tag;

class TagsController extends ApiController
{
    public function index(): Response
    {
        $models = Tag::query()
            ->orderBy('name')
            ->get();

        $data = ['data' => TagResource::collection($models)];
        return $this->response
            ->withContent(json_encode($data));
    }
}
