<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Api\Resources;

use Engelsystem\Models\AngelType;
use Engelsystem\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

class AngelTypeResource extends BasicResource
{
    protected Collection | BaseModel | Pivot | AngelType $model;

    public function toArray(): array
    {
        return [
            'id' => $this->model->id,
            'name' => $this->model->name,
            'description' => $this->model->description,
            'restricted' => $this->model->restricted,
            'shift' => [
                'self_signup' => $this->model->shift_self_signup,
            ],
            'requirements' => [
                'introduction' => $this->model->restricted,
                'drivers_license' => $this->model->requires_driver_license,
                'ifsg_certificate' => $this->model->requires_ifsg_certificate,
            ],
            'display' => [
                'registration' => !$this->model->hide_register,
                'shift_view' => !$this->model->hide_on_shift_view,
                'dashboard' => $this->model->show_on_dashboard,
            ],
            'contact' => [
                'name' => $this->model->contact_name,
                'email' => $this->model->contact_email,
                'dect' => $this->model->contact_dect,
            ],
            'url' => url('/angeltypes', ['action' => 'view', 'angeltype_id' => $this->model->id]),
        ];
    }
}
