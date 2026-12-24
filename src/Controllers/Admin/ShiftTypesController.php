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
use Engelsystem\Models\Shifts\NeededAngelType;
use Engelsystem\Models\Shifts\ShiftType;
use Engelsystem\Models\Tag;
use Illuminate\Database\Eloquent\Collection;
use Psr\Log\LoggerInterface;

class ShiftTypesController extends BaseController
{
    use HasUserNotifications;

    /** @var array<string> */
    protected array $permissions = [
        'shifttypes.view',
        'edit' => 'shifttypes.edit',
        'delete' => 'shifttypes.edit',
        'save' => 'shifttypes.edit',
    ];

    public function __construct(
        protected LoggerInterface $log,
        protected ShiftType $shiftType,
        protected Redirector $redirect,
        protected Response $response
    ) {
    }

    public function index(): Response
    {
        $shiftTypes = $this->shiftType
            ->with('tags')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        return $this->response->withView(
            'admin/shifttypes/index',
            ['shifttypes' => $shiftTypes, 'is_index' => true]
        );
    }

    public function edit(Request $request): Response
    {
        $shiftTypeId = (int) $request->getAttribute('shift_type_id');

        $shiftType = $this->shiftType->find($shiftTypeId);
        $angeltypes = AngelType::all()
            ->sortBy('name');

        return $this->response->withView(
            'admin/shifttypes/edit',
            [
                'shifttype' => $shiftType,
                'angel_types' => $angeltypes,
                'all_tags' => Tag::query()->orderBy('name')->get(),
            ]
        );
    }

    public function view(Request $request): Response
    {
        $shiftTypeId = (int) $request->getAttribute('shift_type_id');
        /** @var ShiftType $shiftType */
        $shiftType = $this->shiftType->findOrFail($shiftTypeId);

        $days = $shiftType->shifts()
            ->scopes('needsUsers')
            ->selectRaw('DATE(start) AS date')
            ->orderBy('date')
            ->groupBy('date')
            ->pluck('date');

        $day = $request->get('day');
        $day = $days->contains($day) ? $day : $days->first();

        $shifts = $shiftType->shifts()
            ->with([
                'neededAngelTypes.angelType',
                'schedule',
                'tags',
                'shiftEntries.user.personalData',
                'shiftEntries.user.state',
                'shiftEntries.angelType',
                'shiftType.neededAngelTypes.angelType',
                'shiftType.tags',
                'location.neededAngelTypes.angelType',
            ])
            ->whereDate('start', $day)
            ->orderBy('start')
            ->get();

        return $this->response->withView(
            'admin/shifttypes/view',
            [
                'shifttype' => $shiftType,
                'is_view' => true,
                'shifts_active' => $request->has('shifts') || $request->get('day'),
                'days' => $days,
                'selected_day' => $day,
                'shifts' => $shifts,
            ]
        );
    }

    public function save(Request $request): Response
    {
        $shiftTypeId = (int) $request->getAttribute('shift_type_id');

        /** @var ShiftType $shiftType */
        $shiftType = $this->shiftType->findOrNew($shiftTypeId);

        if ($request->request->has('delete')) {
            return $this->delete($request);
        }

        /** @var Collection|AngelType[] $angelTypes */
        $angelTypes = AngelType::all();
        $validation = [];
        foreach ($angelTypes as $angelType) {
            $validation['angel_type_' . $angelType->id] = 'optional|int';
        }

        $data = $this->validate(
            $request,
            [
                'name' => 'required|length:0:255',
                'description' => 'optional',
                'signup_advance_hours' => 'optional|float',
                'tags' => 'optional',
            ] + $validation
        );

        if (ShiftType::whereName($data['name'])->where('id', '!=', $shiftType->id)->exists()) {
            throw new ValidationException((new Validator())->addErrors(['name' => ['validation.name.exists']]));
        }

        $shiftType->name = $data['name'];
        $shiftType->description = $data['description'] ?? '';
        $shiftType->signup_advance_hours = $data['signup_advance_hours'] ?: null;

        $shiftType->save();

        $tags = collect(explode(',', $data['tags'] ?? ''))
            ->transform(fn($value) => trim($value))
            ->filter(fn($value) => $value != '')
            ->unique();
        $shiftType->tags()->detach();
        foreach ($tags as $tagName) {
            $tag = Tag::whereName($tagName)->firstOrCreate(['name' => $tagName]);
            $shiftType->tags()->attach($tag);
        }

        $shiftType->neededAngelTypes()->delete();

        // Associate angel types with the shift type
        $angelsInfo = '';
        foreach ($angelTypes as $angelType) {
            $count = $data['angel_type_' . $angelType->id];
            if (!$count) {
                continue;
            }

            $neededAngelType = new NeededAngelType();

            $neededAngelType->shiftType()->associate($shiftType);
            $neededAngelType->angelType()->associate($angelType);

            $neededAngelType->count = $data['angel_type_' . $angelType->id];

            $neededAngelType->save();

            $angelsInfo .= sprintf(', %s: %s', $angelType->name, $count);
        }

        $this->log->info(
            'Saved shift type "{name}" ({id}): {description}, ({tags}), {signup_advance_hours}, {angels}',
            [
                'id' => $shiftType->id,
                'name' => $shiftType->name,
                'description' => $shiftType->description,
                'tags' => implode(', ', $tags->toArray()),
                'signup_advance_hours' => $shiftType->signup_advance_hours,
                'angels' => $angelsInfo,
            ]
        );

        $this->addNotification('shifttype.edit.success');

        return $this->redirect->to('/admin/shifttypes');
    }

    public function delete(Request $request): Response
    {
        $data = $this->validate($request, [
            'id' => 'required|int',
            'delete' => 'checked',
        ]);

        $shiftType = $this->shiftType->findOrFail($data['id']);
        $shiftType->delete();

        $this->log->info('Deleted shift type {name} ({id})', ['name' => $shiftType->name, 'id' => $shiftType->id]);
        $this->addNotification('shifttype.delete.success');

        return $this->redirect->to('/admin/shifttypes');
    }
}
