<?php

use Engelsystem\Helpers\BarChart;
use Engelsystem\Http\Response;
use Engelsystem\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @return string
 */
function admin_arrive_title()
{
    return auth()->can('admin_arrive') ? __('Arrive angels') : __('Angels');
}

/**
 * @return string
 */
function admin_arrive()
{
    $msg = '';
    $search = '';
    $request = request();
    $admin_arrive = auth()->can('admin_arrive');

    $exactSearch = $request->has('exact');
    if ($request->has('search')) {
        $search = strip_request_item('search');
        $search = trim($search);
    }
    if ($request->has('reset')) {
        $search = '';
        $exactSearch = false;
    }

    if ($admin_arrive) {
        $action = $request->get('action');
        if (
            $action == 'reset'
            && preg_match('/^\d+$/', $request->input('user'))
            && $request->hasPostData('send')
        ) {
            $user_id = $request->input('user');
            $user_source = User::find($user_id);
            if ($user_source) {
                $user_source->state->arrival_date = null;
                $user_source->state->save();

                engelsystem_log('User set to not arrived: ' . User_Nick_render($user_source, true));

                if (in_array('application/json', $request->getAcceptableContentTypes())) {
                    // This was an async request, send a JSON response.
                    return arrive_respond_json($user_source);
                }

                success(__('Reset done. Angel has not arrived.'));

                throw_redirect(back()->getHeaderLine('location'));
            } else {
                $msg = error(__('Angel not found.'), true);
            }
        } elseif (
            $action == 'arrived'
            && preg_match('/^\d+$/', $request->input('user'))
            && $request->hasPostData('send')
        ) {
            $user_id = $request->input('user');
            $user_source = User::find($user_id);
            if ($user_source) {
                $user_source->state->arrival_date = new Carbon\Carbon();
                $user_source->state->save();

                engelsystem_log('User set as arrived: ' . User_Nick_render($user_source, true));

                if (in_array('application/json', $request->getAcceptableContentTypes())) {
                    // This was an async request, send a JSON response.
                    return arrive_respond_json($user_source);
                }

                success(__('Angel has been marked as arrived.'));

                throw_redirect(back()->getHeaderLine('location'));
            } else {
                $msg = error(__('Angel not found.'), true);
            }
        }
    }

    /** @var User[] $users */
    $users = $request->isMethod('post')
        ? User::with(['personalData', 'state', 'contact'])->orderBy('name')->get()
        : [];
    $arrival_count_at_day = [];
    $planned_arrival_count_at_day = [];
    $planned_departure_count_at_day = [];
    $users_matched = [];
    if ($search == '') {
        $tokens = [];
    } else {
        $tokens = explode(' ', $search);
    }
    foreach ($users as $usr) {
        if (count($tokens) > 0) {
            if ($exactSearch && Str::lower($usr->name) != Str::lower(implode(' ', $tokens))) {
                continue;
            }

            if (!$exactSearch) {
                $match = false;
                $data = collect($usr->toArray())->flatten()->filter(function ($value) {
                    // Remove empty values
                    return !empty($value) &&
                        // Skip datetime
                        !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}.\d{6}Z$/', (string) $value);
                });
                $index = join(' ', $data->toArray());
                foreach ($tokens as $token) {
                    $token = trim($token);
                    if (!empty($token) && mb_stripos(normalize_for_search($index), normalize_for_search($token)) !== false) {
                        $match = true;
                        break;
                    }
                }

                if (!$match) {
                    continue;
                }
            }
        }

        $usr->name = User_Nick_render($usr)
            . User_Pronoun_render($usr)
            . user_info_icon($usr);
        $plannedDepartureDate = $usr->personalData->planned_departure_date;
        $arrivalDate = $usr->state->arrival_date;
        $plannedArrivalDate = $usr->personalData->planned_arrival_date;
        $usr['rendered_planned_departure_date'] = $plannedDepartureDate
            ? $plannedDepartureDate->format(__('general.date'))
            : '-';
        $usr['rendered_planned_arrival_date'] = $plannedArrivalDate ? $plannedArrivalDate->format(__('general.date')) : '-';
        $usr['rendered_arrival_date'] = $arrivalDate ? $arrivalDate->format(__('general.date')) : '-';
        $usr['arrived'] = icon_bool($usr->state->arrived);
        $usr['actions'] = form([
            form_hidden('action', $usr->state->arrived ? 'reset' : 'arrived'),
            form_hidden('user', $usr->id),
            form_submit(
                'send',
                $usr->state->arrived
                    ? icon('arrow-counterclockwise')
                    : icon('house'),
                'btn-sm',
                true,
                $usr->state->arrived ? 'danger' : 'primary',
                $usr->state->arrived
                    ? __('Reset')
                    : __('user.arrive'),
                $usr->state->arrived ? [
                    'confirm_submit_title' => __('Reset arrival state for %s?', [$usr->name]),
                    'confirm_button_text' => __('Reset'),
                ] : [],
            ),
        ], '', '', false, 'arrive_form');

        if ($usr->state->arrival_date) {
            $day = $usr->state->arrival_date->format('Y-m-d');
            if (!isset($arrival_count_at_day[$day])) {
                $arrival_count_at_day[$day] = [
                    'day'   => $usr->state->arrival_date,
                    'count' => 0,
                ];
            }
            $arrival_count_at_day[$day]['count']++;
        }

        if ($usr->personalData->planned_arrival_date) {
            $day = $usr->personalData->planned_arrival_date->format('Y-m-d');
            if (!isset($planned_arrival_count_at_day[$day])) {
                $planned_arrival_count_at_day[$day] = [
                    'day'   => $usr->personalData->planned_arrival_date,
                    'count' => 0,
                ];
            }
            $planned_arrival_count_at_day[$day]['count']++;
        }

        if ($usr->personalData->planned_departure_date && $usr->state->arrived) {
            $day = $usr->personalData->planned_departure_date->format('Y-m-d');
            if (!isset($planned_departure_count_at_day[$day])) {
                $planned_departure_count_at_day[$day] = [
                    'day'   => $usr->personalData->planned_departure_date,
                    'count' => 0,
                ];
            }
            $planned_departure_count_at_day[$day]['count']++;
        }

        $users_matched[] = $usr;
    }

    ksort($arrival_count_at_day);
    ksort($planned_arrival_count_at_day);
    ksort($planned_departure_count_at_day);

    $arrival_at_day = [];
    $arrival_sum = 0;
    foreach ($arrival_count_at_day as $day => $entry) {
        $arrival_sum += $entry['count'];
        $arrival_at_day[$day] = [
            'day'   => $entry['day']->format(__('general.date')),
            'count' => $entry['count'],
            'sum'   => $arrival_sum,
        ];
    }

    $planned_arrival_at_day = [];
    $planned_arrival_sum = 0;
    foreach ($planned_arrival_count_at_day as $day => $entry) {
        $planned_arrival_sum += $entry['count'];
        $planned_arrival_at_day[$day] = [
            'day'   => $entry['day']->format(__('general.date')),
            'count' => $entry['count'],
            'sum'   => $planned_arrival_sum,
        ];
    }

    $planned_departure_at_day = [];
    $planned_departure_sum = 0;
    foreach ($planned_departure_count_at_day as $day => $entry) {
        $planned_departure_sum += $entry['count'];
        $planned_departure_at_day[$day] = [
            'day'   => $entry['day']->format(__('general.date')),
            'count' => $entry['count'],
            'sum'   => $planned_departure_sum,
        ];
    }

    return page_with_title(admin_arrive_title(), [
        $msg . msg(),
        form([
            form_text('search', __('form.search'), $search),
            div('row mb-3 align-items-center', [
                div('col-sm-auto', [form_submit('submit', icon('search') . __('form.search'), '', false)]),
                div('col', [form_checkbox('exact', __('form.exact_match'), $exactSearch)]),
                div('col-sm-auto', [form_submit('reset', icon('arrow-counterclockwise') . __('Show all'), '', false, 'secondary')]),
            ]),
        ], url('/admin-arrive')),
        $request->isMethod('post') ? table(array_merge(
            ['name' => __('general.name'),],
            ($admin_arrive ? ['rendered_planned_arrival_date' => __('Planned arrival')] : []),
            ['arrived' => __('Arrived')],
            ($admin_arrive ? [
                'rendered_arrival_date' => __('Arrival date'),
                'rendered_planned_departure_date' => __('Planned departure'),
                'actions' => __('general.actions'),
            ] : [])
        ), $users_matched) : info(__('You can search for angels above.'), true),
        div('row', $admin_arrive ? [
            div('col-md-4', [
                heading(__('Planned arrival statistics'), 3),
                BarChart::render([
                    'count' => __('user.arrived'),
                    'sum'   => __('arrived sum'),
                ], [
                    'count' => '#090',
                    'sum'   => '#888',
                ], $planned_arrival_at_day),
                table([
                    'day'   => __('title.date'),
                    'count' => __('general.count'),
                    'sum'   => __('Sum'),
                ], $planned_arrival_at_day),
            ]),
            div('col-md-4', [
                heading(__('Arrival statistics'), 3),
                BarChart::render([
                    'count' => __('user.arrived'),
                    'sum'   => __('arrived sum'),
                ], [
                    'count' => '#090',
                    'sum'   => '#888',
                ], $arrival_at_day),
                table([
                    'day'   => __('title.date'),
                    'count' => __('general.count'),
                    'sum'   => __('Sum'),
                ], $arrival_at_day),
            ]),
            div('col-md-4', [
                heading(__('Planned departure statistics'), 3),
                BarChart::render([
                    'count' => __('user.arrived'),
                    'sum'   => __('arrived sum'),
                ], [
                    'count' => '#090',
                    'sum'   => '#888',
                ], $planned_departure_at_day),
                table([
                    'day'   => __('title.date'),
                    'count' => __('general.count'),
                    'sum'   => __('Sum'),
                ], $planned_departure_at_day),
            ]),
        ] : []),
    ]);
}

function arrive_respond_json(Model $user_source): Response
{
    return response()
        ->withHeader('content-type', 'application/json')
        ->withContent(json_encode([
            'state' => $user_source->state->arrived ? 'arrived' : 'not_arrived',
            'arrival_date' => $user_source->state->arrival_date?->format(
                __('general.date')
            ) ?: '-',
            'button' => form_submit(
                'send',
                $user_source->state->arrived
                    ? icon('arrow-counterclockwise')
                    : icon('house'),
                'btn-sm',
                false,
                $user_source->state->arrived ? 'danger' : 'primary',
                $user_source->state->arrived
                    ? __('Reset')
                    : __('user.arrive'),
                $user_source->state->arrived ? [
                    'confirm_submit_title' => __('Reset arrival state for %s?', [$user_source->name]),
                    'confirm_button_text' => __('Reset'),
                ] : [],
            ),
        ]));
}
