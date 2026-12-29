<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Api\Resources;

use Engelsystem\Models\BaseModel;
use Engelsystem\Models\Tag;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

class TagResource extends BasicResource
{
    protected Collection|BaseModel|Pivot|Tag $model;

    public function toArray(): array
    {
        return [
            'id' => $this->model->id,
            'name' => $this->model->name,
            'color' => $this->model->color,
        ];
    }
}
