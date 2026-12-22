<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Admin;

use Engelsystem\Controllers\BaseController;
use Engelsystem\Controllers\HasUserNotifications;
use Engelsystem\Http\Exceptions\ValidationException;
use Engelsystem\Http\Redirector;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Http\Validation\Validator;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\Location;
use Engelsystem\Models\Shifts\NeededAngelType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

class LocationsController extends BaseController
{
    use HasUserNotifications;

    /** @var array<string> */
    protected array $permissions = [
        'locations.view',
        'edit' => 'locations.edit',
        'save' => 'locations.edit',
        'delete' => 'locations.edit',
    ];

    public function __construct(
        protected LoggerInterface $log,
        protected Location $location,
        protected Redirector $redirect,
        protected Response $response
    ) {
    }

    public function edit(Request $request): Response
    {
        $locationId = (int) $request->getAttribute('location_id');

        $location = $this->location->find($locationId);

        return $this->showEdit($location);
    }

    public function save(Request $request): Response
    {
        $locationId = (int) $request->getAttribute('location_id');

        /** @var Location $location */
        $location = $this->location->findOrNew($locationId);
        /** @var Collection|AngelType[] $angelTypes */
        $angelTypes = AngelType::all();
        $validation = [];
        foreach ($angelTypes as $angelType) {
            $validation['angel_type_' . $angelType->id] = 'optional|int';
        }

        $data = $this->validate(
            $request,
            [
                'name'           => 'required|length:0:60',
                'schedule_guids' => 'optional',
                'description'    => 'optional',
                'dect'           => 'optional',
                'map_url'        => 'optional|url|length:0:300',
            ] + $validation
        );

        if (Location::whereName($data['name'])->where('id', '!=', $location->id)->exists()) {
            throw new ValidationException((new Validator())->addErrors(['name' => ['validation.name.exists']]));
        }

        $scheduleGuids = [];
        if ($data['schedule_guids']) {
            $otherLocations = Location::where('id', '!=', $location->id)
                ->whereNotNull('schedule_guids')
                ->get();

            foreach (explode("\n", $data['schedule_guids']) as $guid) {
                $guid = strtolower(trim($guid));
                if (!$guid) {
                    continue;
                }

                if (!Str::isUuid($guid)) {
                    throw new ValidationException(
                        (new Validator())->addErrors(['schedule_guids' => ['validation.schedule_guids.uuid']])
                    );
                }

                foreach ($otherLocations as $otherLocation) {
                    if (in_array($guid, $otherLocation->schedule_guids)) {
                        throw new ValidationException(
                            (new Validator())->addErrors(['schedule_guids' => ['validation.schedule_guids.exists']])
                        );
                    }
                }

                $scheduleGuids[] = $guid;
            }
        }

        $location->name = $data['name'];
        $location->schedule_guids = $scheduleGuids ?: null;
        $location->description = $data['description'];
        $location->dect = $data['dect'];
        $location->map_url = $data['map_url'];

        $location->save();
        $location->neededAngelTypes()->getQuery()->delete();
        $angelsInfo = '';

        // Associate angel types with the room
        foreach ($angelTypes as $angelType) {
            $count = $data['angel_type_' . $angelType->id];
            if (!$count) {
                continue;
            }

            $neededAngelType = new NeededAngelType();

            $neededAngelType->location()->associate($location);
            $neededAngelType->angelType()->associate($angelType);

            $neededAngelType->count = $data['angel_type_' . $angelType->id];

            $neededAngelType->save();

            $angelsInfo .= sprintf(', %s: %s', $angelType->name, $count);
        }

        $this->log->info(
            'Updated location "{name}" ({id}): {description} {dect} {map_url} {schedule_guids} {angels}',
            [
                'id'             => $location->id,
                'name'           => $location->name,
                'description'    => $location->description,
                'dect'           => $location->dect,
                'map_url'        => $location->map_url,
                'schedule_guids' => implode(', ', $scheduleGuids),
                'angels'         => $angelsInfo,
            ]
        );

        $this->addNotification('location.edit.success');

        return $this->redirect->to('/locations');
    }

    public function delete(Request $request): Response
    {
        $data = $this->validate($request, [
            'id'     => 'required|int',
            'delete' => 'checked',
        ]);

        $location = $this->location->findOrFail($data['id']);
        $location->delete();

        $this->log->info('Deleted location {location}', ['location' => $location->name]);
        $this->addNotification('location.delete.success');

        return $this->redirect->to('/locations');
    }

    protected function showEdit(?Location $location): Response
    {
        $angeltypes = AngelType::all()
            ->sortBy('name');

        return $this->response->withView(
            'admin/locations/edit',
            [
                'location' => $location,
                'angel_types' => $angeltypes,
                'needed_angel_types' => $location?->neededAngelTypes,
            ]
        );
    }
}
