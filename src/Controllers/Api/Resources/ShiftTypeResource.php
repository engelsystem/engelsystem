<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Api\Resources;

use Engelsystem\Models\BaseModel;
use Engelsystem\Models\Shifts\ShiftType;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

class ShiftTypeResource extends BasicResource
{
    protected Collection | BaseModel | Pivot | ShiftType $model;

    public function toArray(): array
    {
        $tags = [];
        foreach ($this->model->tags as $tag) {
            $tags[] = TagResource::toIdentifierArray($tag);
        }

        return [
            'id' => $this->model->id,
            'name' => $this->model->name,
            'description' => $this->model->description,
            'shift' => [
                'signup_advance' => (int) (
                    ($this->model->signup_advance_hours ?: config('signup_advance_hours')) * 60 * 60
                ) ?: null,
            ],
            'tags' => $tags,
        ];
    }
}
