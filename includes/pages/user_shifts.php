<?php

use Engelsystem\Database\Db;
use Engelsystem\Helpers\Carbon;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\Location;
use Engelsystem\Models\Shifts\NeededAngelType;
use Engelsystem\Models\Shifts\Shift;
use Engelsystem\Models\Tag;
use Engelsystem\Models\UserAngelType;
use Engelsystem\ShiftsFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @return string
 */
function shifts_title()
{
    return __('general.shifts');
}

/**
 * Start different controllers for deleting shifts and shift_entries, edit shifts and add shift entries.
 * FIXME:
 * Transform into shift controller and shift entry controller.
 * Split actions into shift edit, shift delete, shift entry edit, shift entry delete
 * Introduce simpler and beautiful actions for shift entry join/leave for users
 *
 * @return string
 */
function user_shifts()
{
    $request = request();

    if (auth()->user()->isFreeloader()) {
        throw_redirect(url('/user-myshifts'));
    }

    if ($request->has('edit_shift')) {
        return shift_edit_controller();
    } elseif ($request->has('delete_shift')) {
        return shift_delete_controller();
    }
    return view_user_shifts();
}

/**
 * Helper function that updates the start and end time from request data.
 * Use update_ShiftsFilter().
 *
 * @param ShiftsFilter $shiftsFilter The shiftfilter to update.
 * @param string[]     $days
 */
function update_ShiftsFilter_timerange(ShiftsFilter $shiftsFilter, $days)
{
    $start_time = $shiftsFilter->getStartTime();
    if (is_null($start_time)) {
        $now = new DateTime();
        $today = $now->format('Y-m-d');
        if (in_array($today, $days)) {
            // Today has shifts, use current time
            $start_time = $now->getTimestamp();
        } elseif (!empty($days)) {
            // Today has no shifts, find the next upcoming day with shifts
            $selectedDay = $days[0];
            foreach ($days as $day) {
                if ($day >= $today) {
                    $selectedDay = $day;
                    break;
                }
            }
            $start_time = DateTime::createFromFormat('Y-m-d', $selectedDay)->getTimestamp();
        } else {
            // No days with shifts at all
            $start_time = $now->getTimestamp();
        }
    }

    $end_time = $shiftsFilter->getEndTime();
    if (is_null($end_time)) {
        $end_time = $start_time + 24 * 60 * 60;
        $end = Carbon::createFromTimestamp($end_time, Carbon::now()->timezone);
        if (!in_array($end->format('Y-m-d'), $days)) {
            $end->startOfDay()->subSecond(); // the day before
            $end_time = $end->timestamp;
        }
    }

    $shiftsFilter->setStartTime(check_request_datetime(
        'start_day',
        'start_time',
        $days,
        $start_time
    ));
    $shiftsFilter->setEndTime(check_request_datetime(
        'end_day',
        'end_time',
        $days,
        $end_time
    ));

    if ($shiftsFilter->getStartTime() > $shiftsFilter->getEndTime()) {
        $shiftsFilter->setEndTime($shiftsFilter->getStartTime() + 24 * 60 * 60);
    }
}

/**
 * Update given ShiftsFilter with filter params from user input
 *
 * @param ShiftsFilter $shiftsFilter The shifts filter to update from request data
 * @param boolean      $user_shifts_admin Has the user user_shift_admin privilege?
 * @param string[]     $days An array of available filter days
 */
function update_ShiftsFilter(ShiftsFilter $shiftsFilter, $user_shifts_admin, $days)
{
    $shiftsFilter->setUserShiftsAdmin($user_shifts_admin);
    $shiftsFilter->setFilled(check_request_int_array('filled', $shiftsFilter->getFilled()));
    if (is_array(request()->input('locations'))) {
        $allLocations = request()->input('all_locations');
        $shiftsFilter->setLocations(
            check_request_int_array('locations'),
            is_string($allLocations) ? explode(',', $allLocations) : []
        );
    }
    if (is_array(request()->input('types'))) {
        $ownTypes = request()->input('own_types');
        $shiftsFilter->setTypes(
            check_request_int_array('types'),
            is_string($ownTypes) ? explode(',', $ownTypes) : []
        );
    }
    if (request()->has('tags') || request()->has('excluded_tags')) {
        // Limit the number of tags to filter by to stop possible performance impact down the line
        $tags = array_slice(check_request_int_array('tags'), 0, 10);
        $excludedTags = array_slice(check_request_int_array('excluded_tags'), 0, 10);
        $shiftsFilter->setTags($tags, $excludedTags);
    }
    update_ShiftsFilter_timerange($shiftsFilter, $days);
}

/**
 * @return Location[]|Collection
 */
function load_locations(bool $onlyWithActiveShifts = false)
{
    $locations = Location::orderBy('name');

    if ($onlyWithActiveShifts) {
        $locationIdsFromAngelType = NeededAngelType::query()
            ->whereNotNull('location_id')
            ->select('location_id');

        $locationIdsFromShift = Shift::query()
            ->leftJoin('needed_angel_types', 'shifts.id', 'needed_angel_types.shift_id')
            ->leftJoin('needed_angel_types AS nast', 'shifts.shift_type_id', 'nast.shift_type_id')
            ->whereNotNull('needed_angel_types.id')
            ->orWhereNotNull('nast.id')
            ->select('shifts.location_id');

        $locations->whereIn('id', $locationIdsFromAngelType)
            ->orWhereIn('id', $locationIdsFromShift);
    }

    $locations = $locations->get();

    if ($locations->isEmpty()) {
        error(__('The administration has not configured any locations yet.'));
        throw_redirect(url('/'));
    }

    return $locations;
}

/**
 * @return array
 */
function load_days()
{
    $days = (new Collection(Db::select(
        '
                SELECT DISTINCT DATE(`start`) AS `id`, DATE(`start`) AS `name`
                FROM `shifts`
                ORDER BY `id`, `name`
            '
    )))
        ->pluck('id')
        ->toArray();

    if (empty($days)) {
        error(__('The administration has not configured any shifts yet.'));
        // Do not try to redirect to the current page
        if (config('home_site') != 'user_shifts') {
            throw_redirect(url('/'));
        }
    }
    return $days;
}

/**
 * @return array[]|false
 */
function load_types()
{
    $user = auth()->user();
    $isShico = auth()->can('admin_shifts');

    if (!AngelType::count()) {
        error(__('The administration has not configured any angel types yet - or you are not subscribed to any angel type.'));
        throw_redirect(url('/'));
    }

    $types = Db::select(
        '
            SELECT
                `angel_types`.`id`,
                `angel_types`.`name`,
                (
                    `angel_types`.`restricted`=0
                    OR (
                        NOT `user_angel_type`.`confirm_user_id` IS NULL
                        OR `user_angel_type`.`id` IS NULL
                    )
                ) AS `enabled`,
                (
                    `user_angel_type`.`id` IS NOT NULL
                    AND (
                        `angel_types`.`restricted`=0
                        OR `user_angel_type`.`confirm_user_id` IS NOT NULL
                    )
                ) AS `own`
            FROM `angel_types`
            LEFT JOIN `user_angel_type`
                ON (
                    `user_angel_type`.`angel_type_id`=`angel_types`.`id`
                    AND `user_angel_type`.`user_id`=?
                )'
            . ($isShico ? '' :
            'WHERE angel_types.hide_on_shift_view = 0
                OR user_angel_type.user_id IS NOT NULL ') .
            'ORDER BY `own` DESC, `angel_types`.`name`
        ',
        [
            $user->id,
        ]
    );

    if (empty($types)) {
        return unrestricted_angeltypes();
    }

    return $types;
}

/**
 * @return array[]
 */
function unrestricted_angeltypes()
{
    return AngelType::whereRestricted(0)->get(['id', 'name'])->toArray();
}

/**
 * @param int[] $includedTags
 * @param int[] $excludedTags
 */
function user_shifts_tag_url(array $includedTags, array $excludedTags): string
{
    return url(
        request()->getPathInfo(),
        [
            ...request()->getQueryParams(),
            // If we remove the last tag we still need to have a parameter to update the shift filter
            'tags'          => array_values($includedTags) ?: [''],
            'excluded_tags' => array_values($excludedTags),
        ]
    );
}

/**
 * @return string
 */
function view_user_shifts()
{
    $user = auth()->user();

    $session = session();
    $days = load_days();
    $locations = load_locations(true);
    $types = load_types();

    /** @var EloquentCollection|UserAngelType[] $ownAngelTypes */
    $ownAngelTypes = UserAngelType::whereUserId($user->id)
        ->leftJoin('angel_types', 'user_angel_type.angel_type_id', 'angel_types.id')
        ->where(function (Builder $query) {
            $query->whereNotNull('user_angel_type.confirm_user_id')
                ->orWhere('angel_types.restricted', false);
        })
        ->pluck('angel_type_id')->toArray();

    if (empty($ownAngelTypes)) {
        // Show at least some shifts even if the user is not in the needed angeltype / confirmed for it
        $ownAngelTypes = UserAngelType::whereUserId($user->id)->pluck('angel_type_id')->toArray()
            ?: AngelType::whereRestricted(false)->pluck('id')->toArray()
            ?: AngelType::pluck('id')->toArray();
    }

    $location_ids = $locations->pluck('id')->toArray();

    $shiftsFilter = new ShiftsFilter(auth()->can('user_shifts_admin'), $location_ids, $ownAngelTypes);
    if ($session->has('shifts-filter')) {
        $shiftsFilter->sessionImport($session->get('shifts-filter'));
    }
    update_ShiftsFilter($shiftsFilter, auth()->can('user_shifts_admin'), $days);
    $session->set('shifts-filter', $shiftsFilter->sessionExport());

    $shiftCalendarRenderer = shiftCalendarRendererByShiftFilter($shiftsFilter);

    if (empty($user->api_key)) {
        auth()->resetApiKey($user);
    }

    $filled = [
        [
            'id'   => '1',
            'name' => __('occupied'),
        ],
        [
            'id'   => '0',
            'name' => __('free'),
        ],
    ];
    $start_day = $shiftsFilter->getStart()->format('Y-m-d');
    $start_time = $shiftsFilter->getStart()->format('H:i');
    $end_day = $shiftsFilter->getEnd()->format('Y-m-d');
    $end_time = $shiftsFilter->getEnd()->format('H:i');

    $canSignUpForShifts = true;
    if (config('signup_requires_arrival') && !$user->state->arrived) {
        $canSignUpForShifts = false;
        info(render_user_arrived_hint());
    }

    $formattedDays = collect($days)->map(function ($value) {
        return dateWithEventDay(Carbon::make($value)->format('Y-m-d'));
    })->toArray();

    $link = button(url('/admin-shifts'), icon('plus-lg'), 'btn-sm add');

    $includedTags = $shiftsFilter->getIncludedTags();
    $excludedTags = $shiftsFilter->getExcludedTags();
    $tags = PHP_EOL;
    foreach (
        Tag::whereHas('shifts')
            ->orWhereHas('shiftTypes')
            ->orderBy('name')
            ->get() as $tag
    ) {
        $isIncluded = in_array($tag->id, $includedTags);
        $isExcluded = in_array($tag->id, $excludedTags);
        $name = htmlspecialchars($tag->name);

        if (!$isIncluded && !$isExcluded) {
            // Not included or excluded, so we just include on click
            $tags .= ' <a href="' . user_shifts_tag_url([...$includedTags, $tag->id], $excludedTags) . '">'
                . coloredBadge($tag->color, $name)
                . '</a>' . PHP_EOL;
            continue;
        }

        $includedTagsWithoutCurrent = array_diff($includedTags, [$tag->id]);
        $excludedTagsWithoutCurrent = array_diff($excludedTags, [$tag->id]);

        $toggleUrl = '';
        if ($isIncluded) {
            $toggleUrl = user_shifts_tag_url($includedTagsWithoutCurrent, [...$excludedTags, $tag->id]);
        } else {
            $toggleUrl = user_shifts_tag_url([...$includedTags, $tag->id], $excludedTagsWithoutCurrent);
        }

        $removeUrl = user_shifts_tag_url($includedTagsWithoutCurrent, $excludedTagsWithoutCurrent);

        $tags .= ' '
            . coloredBadge(
                $tag->color,
                '<a class="text-reset text-decoration-none" href="' . $toggleUrl . '"'
                . ' title="' . __($isIncluded ? 'shifts.tag.exclude' : 'shifts.tag.include') . '">'
                . ($isIncluded ? '+' : '−') . ' ' . $name
                . '</a> '
                . '<a class="text-reset text-decoration-none" href="' . $removeUrl . '">×</a>'
            ) . PHP_EOL;
    }
    $tags .= PHP_EOL;

    return page([
        div('col-md-12', [
            view(__DIR__ . '/../../resources/views/pages/user-shifts.html', [
                'title'         => shifts_title(),
                'all_locations' => implode(',', $location_ids),
                'own_types'     => implode(',', $ownAngelTypes),
                'add_link'      => auth()->can('admin_shifts') ? $link : '',
                'location_select' => make_select(
                    $locations,
                    $shiftsFilter->getLocations(),
                    'locations',
                    icon('pin-map-fill') . __('location.locations'),
                    [],
                    'limit-height',
                ),
                'start_select'  => html_select_key(
                    'start_day',
                    'start_day',
                    array_combine($days, $formattedDays),
                    $start_day
                ),
                'start_time'    => $start_time,
                'end_select'    => html_select_key(
                    'end_day',
                    'end_day',
                    array_combine($days, $formattedDays),
                    $end_day
                ),
                'end_time'      => $end_time,
                'type_select'   => make_select(
                    $types,
                    $shiftsFilter->getTypes(),
                    'types',
                    icon('person-lines-fill') . __('angeltype.angeltypes') . ' '
                    . '<a class="icon-link" href="' . url('/angeltypes/about') . '" title="' . __('angeltype.about') . '" target="_blank">'
                    . icon('question-circle') . '</a>',
                    $ownAngelTypes,
                    'limit-height',
                ),
                'filled_select' => make_select(
                    $filled,
                    $shiftsFilter->getFilled(),
                    'filled',
                    icon('person-fill-slash') . __('Occupancy'),
                    [],
                    'limit-height',
                ),
                'tags'  => $tags,
                'msg'  => msg(),
                'shifts_table'  => $shiftCalendarRenderer->render(),
                'filter'        => __('Filter shifts'),
                'filter_toggle' => __('shifts.filter.toggle'),
                'expand_toggle_title' => __('shifts.toggle.title'),
                'set_yesterday' => __('Yesterday'),
                'set_today'     => __('Today'),
                'set_tomorrow'  => __('Tomorrow'),
                'set_last_8h'   => __('last 8h'),
                'set_last_4h'   => __('last 4h'),
                'set_next_4h'   => __('next 4h'),
                'set_next_8h'   => __('next 8h'),
                'random'        => auth()->can('user_shifts') && $canSignUpForShifts ? button(
                    url('/shifts/random'),
                    icon('shuffle') . __('shifts.random'),
                    'btn-primary'
                ) : '',
                'dashboard'     => button(
                    public_dashboard_link(),
                    icon('speedometer2') . __('Public Dashboard')
                ),
                'search'         => icon('search') . __('form.search') . tooltip(__('shifts.search.tooltip')),
            ]),
        ]),
    ]);
}

/**
 * @param array  $items
 * @param array  $selected
 * @param string $name
 * @param string $title
 * @param int[]  $ownSelect
 * @return string
 */
function make_select($items, $selected, $name, $title = null, $ownSelect = [], $class = '')
{
    $html = '';
    if (isset($title)) {
        $html .= '<h4>' . $title . '</h4>' . "\n";
    }

    $buttons = [
        button_checkbox_selection($name, __('All'), 'true'),
        button_checkbox_selection($name, __('None'), 'false'),
    ];
    if (count($ownSelect) > 0) {
        $buttons[] = button_checkbox_selection($name, __('Own'), json_encode($ownSelect));
    }

    $html .= buttons($buttons);
    $html .= '<div id="selection_' . $name . '" class="mb-3 selection ' . $name . ' ' . $class . '">' . "\n";

    $htmlItems = [];
    foreach ($items as $i => $item) {
        $break = isset($item['own'], $items[$i + 1]) &&  $item['own'] && !$items[$i + 1]['own'];
        $id = $name . '_' . $item['id'];
        $htmlItems[] = '<div class="form-check">'
            . '<input class="form-check-input" type="checkbox" id="' . $id . '" name="' . $name . '[]" value="' . $item['id'] . '" '
            . (in_array($item['id'], $selected) ? ' checked="checked"' : '')
            . '><label class="form-check-label text-break" for="' . $id . '">' . htmlspecialchars($item['name']) . '</label>'
            . (!isset($item['enabled']) || $item['enabled'] ? '' : icon('mortarboard-fill'))
            . '</div>'
            . ($break ? '<hr class="border border-info border-2 opacity-75" id="angel_types_selection_hr">' : '');
    }
    $html .= implode("\n", $htmlItems);

    $html .= '</div>' . "\n";
    $html .= buttons($buttons);

    return $html;
}
