<?php

use Carbon\CarbonInterval;
use Engelsystem\Config\GoodieType;
use Engelsystem\Events\DataEvent;
use Engelsystem\Helpers\Carbon;
use Engelsystem\Helpers\Confirmation;
use Engelsystem\Helpers\Language;
use Engelsystem\Helpers\UserVouchers;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\Group;
use Engelsystem\Models\Shifts\Shift;
use Engelsystem\Models\Shifts\ShiftEntry;
use Engelsystem\Models\User\PasswordReset;
use Engelsystem\Models\User\User;
use Engelsystem\Models\Worklog;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Gui for deleting user with password field.
 *
 * @param User $user
 * @return string
 */
function User_delete_view($user)
{
    $link = back_button(user_edit_link($user->id));
    return page_with_title($link . ' ' . sprintf(__('Delete %s'), User_Nick_render($user)), [
        msg(),
        error(
            __('Do you really want to delete the user including all his shifts and every other piece of his data? All created shifts, news, answers etc. will be reassigned to you.'),
            true
        ),
        form([
            form_password('password', __('Your password'), 'current-password'),
            form_submit('submit', __('form.delete')),
        ]),
    ]);
}

/**
 * @param User[]|LengthAwarePaginator $users
 * @param string $order_by
 * @param int $arrived_count
 * @param int $active_count
 * @param int $force_active_count
 * @param int $force_food_count
 * @param int $freeloads_count
 * @param int $goodies_count
 * @param int $voucher_count
 * @param bool $admin_user_privilege
 * @return string
 */
function Users_view(
    $users,
    $order_by,
    $arrived_count,
    $active_count,
    $force_active_count,
    $force_food_count,
    $freeloads_count,
    $goodies_count,
    $voucher_count,
    $admin_user_privilege
) {
    $auth = auth();
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $goodie_tshirt = $goodie === GoodieType::Tshirt;
    $usersList = [];
    foreach ($users as $user) {
        $voucher_field = '';

        if (config('enable_voucher')) {
            $voucher_template = <<<EOT
            <div class="d-flex align-items-center text-nowrap">
                <div data-field="voucher-status" class="flex-grow-1 text-end">
                    {issued} / {eligible}
                </div>
                {plus_one}
            </div>
EOT;

            if ($admin_user_privilege || $auth->can('voucher.edit')) {
                $plus_one = <<<EOT
                <button
                    class="btn btn-sm btn-secondary ms-2 js-only"
                    data-voucher-amount="{amount}"
                    data-voucher-user-id="{user}"
                >
                    +1
                </button>
EOT;

                $voucher_template = strtr($voucher_template, [
                    '{plus_one}' => $plus_one,
                ]);
            }

            $voucher_field = strtr(
                $voucher_template,
                [
                    '{issued}' => $user->state->got_voucher,
                    '{eligible}' => $user->state->got_voucher + UserVouchers::eligibleVoucherCount($user),
                    '{user}' => $user->id,
                    '{amount}' => $user->state->got_voucher + 1,
                ]
            );
        }

        $u = [];
        $u['name'] = User_Nick_render($user)
            . User_Pronoun_render($user)
            . user_info_icon($user);
        $u['first_name'] = htmlspecialchars((string) $user->personalData->first_name);
        $u['last_name'] = htmlspecialchars((string) $user->personalData->last_name);
        $u['dect'] = sprintf('<a href="tel:%s">%1$s</a>', htmlspecialchars((string) $user->contact->dect));
        $u['arrived'] = icon_bool($user->state->arrived);
        if (config('enable_voucher')) {
            $u['got_voucher'] = $voucher_field;
        }
        $u['freeloads'] = $user->getAttribute('freeloads');
        $u['active'] = icon_bool($user->state->active);
        if (config('enable_force_active')) {
            $u['force_active'] = icon_bool($user->state->force_active);
        }
        if (config('enable_force_food')) {
            $u['force_food'] = icon_bool($user->state->force_food);
        }
        if ($goodie_enabled) {
            $u['got_goodie'] = icon_bool($user->state->got_goodie);
            if ($goodie_tshirt) {
                $u['shirt_size'] = $user->personalData->shirt_size;
            }
        }
        $u['arrival_date'] = $user->personalData->planned_arrival_date
            ? $user->personalData->planned_arrival_date->format(__('general.date')) : '';
        $u['departure_date'] = $user->personalData->planned_departure_date
            ? $user->personalData->planned_departure_date->format(__('general.date')) : '';
        $u['last_login_at'] = $user->last_login_at ? $user->last_login_at->format(__('general.datetime')) : '';
        $u['actions'] = table_buttons([
            $auth->user()->getHighestGroup()->id >= $user->getHighestGroup()?->id ?
            button(
                url(
                    '/admin-user',
                    ['id' => $user->id]
                ),
                icon('pencil'),
                'btn-sm',
                '',
                __('form.edit')
            ) : '',
        ]);
        $usersList[] = $u;
    }
    $usersList[] = [
        'name' => '<strong>' . __('Sum') . '</strong>',
        'arrived' => $arrived_count,
        'got_voucher'  => '<div id="voucher-count" class="text-center">' . $voucher_count . '</div>',
        'active' => $active_count,
        'force_active' => $force_active_count,
        'force_food' => $force_food_count,
        'freeloads' => $freeloads_count,
        'got_goodie' => $goodies_count,
        'actions' => '<strong>' . count($usersList) . '</strong>',
    ];

    $user_table_headers = [];

    if (!config('display_full_name')) {
        $user_table_headers['name'] = Users_table_header_link('name', __('general.nick'), $order_by);
    }
    if (config('enable_full_name')) {
        $user_table_headers['first_name'] = Users_table_header_link('first_name', __('settings.profile.firstname'), $order_by);
        $user_table_headers['last_name'] = Users_table_header_link('last_name', __('settings.profile.lastname'), $order_by);
    }
    if (config('enable_dect')) {
        $user_table_headers['dect'] = Users_table_header_link('dect', __('general.dect'), $order_by);
    }
    $user_table_headers['arrived'] = Users_table_header_link('arrived', __('user.arrived'), $order_by);
    if (config('enable_voucher')) {
        $user_table_headers['got_voucher'] = Users_table_header_link('got_voucher', __('voucher.vouchers'), $order_by);
    }
    $user_table_headers['freeloads'] = Users_table_header_link('freeloads', __('Freeloads'), $order_by);
    $user_table_headers['active'] = Users_table_header_link('active', __('user.active'), $order_by);
    if (config('enable_force_active')) {
        $user_table_headers['force_active'] = Users_table_header_link('force_active', __('Forced'), $order_by);
    }
    if (config('enable_force_food')) {
        $user_table_headers['force_food'] = Users_table_header_link('force_food', __('Food'), $order_by);
    }
    if ($goodie_enabled) {
        $user_table_headers['got_goodie'] = Users_table_header_link('got_goodie', __('Goodie'), $order_by);
        if ($goodie_tshirt) {
            $user_table_headers['shirt_size'] = Users_table_header_link('shirt_size', __('Size'), $order_by);
        }
    }
    $user_table_headers['arrival_date'] = Users_table_header_link(
        'planned_arrival_date',
        __('Planned arrival'),
        $order_by
    );
    $user_table_headers['departure_date'] = Users_table_header_link(
        'planned_departure_date',
        __('Planned departure'),
        $order_by
    );
    $user_table_headers['last_login_at'] = Users_table_header_link('last_login_at', __('Last login'), $order_by);
    $user_table_headers['actions'] = '';

    foreach (config('disabled_user_view_columns') ?? [] as $key) {
        unset($user_table_headers[$key]);
    }

    $pagination = '';
    if ($users instanceof LengthAwarePaginator) {
        $pagination = pagination($users, config('display_users'));
    }
    $link = button(url('/register'), icon('plus-lg'), 'btn-sm add');
    return page_with_title(__('All users') . ' ' . $link, [
        msg(),
        $pagination,
        table($user_table_headers, $usersList),
        $pagination,
    ]);
}

/**
 * @param string $column
 * @param string $label
 * @param string $order_by
 * @return string
 */
function Users_table_header_link($column, $label, $order_by)
{
    // Preserve pagination count when changing sort order
    $params = ['OrderBy' => $column];
    $count = request()->query->get('c');
    if ($count) {
        $params['c'] = $count;
    }
    return '<a href="'
        . url('/users', $params)
        . '">'
        . $label . ($order_by == $column ? ' <span class="caret"></span>' : '')
        . '</a>';
}

/**
 * @param User $user
 * @return string|false
 */
function User_shift_state_render($user)
{
    if (!$user->state->arrived) {
        return '';
    }

    $upcoming_shifts = ShiftEntries_upcoming_for_user($user);
    if ($upcoming_shifts->isEmpty()) {
        return '<span class="text-success">' . __('free') . '</span>';
    }

    /** @var ShiftEntry $nextShiftEntry */
    $nextShiftEntry = $upcoming_shifts->first();

    $start = $nextShiftEntry->shift->start;
    $end = $nextShiftEntry->shift->end;
    $startFormat = $start->format(__('general.datetime'));
    $endFormat = $end->format(__('general.datetime'));
    $startTimestamp = $start->timestamp;
    $endTimestamp = $end->timestamp;

    if ($startTimestamp > time()) {
        if ($startTimestamp - time() > 3600) {
            return '<span class="text-success" title="' . $startFormat . '" data-countdown-ts="' . $startTimestamp . '">'
                . __('Next shift %c')
                . '</span>';
        }
        return '<span class="text-warning" title="' . $startFormat . '" data-countdown-ts="' . $startTimestamp . '">'
            . __('Next shift %c')
            . '</span>';
    }

    $halfway = ($startTimestamp + $endTimestamp) / 2;
    if (time() < $halfway) {
        return '<span class="text-danger" title="' . $startFormat . '" data-countdown-ts="' . $startTimestamp . '">'
            . __('Shift started %c')
            . '</span>';
    }

    return '<span class="text-danger" title="' . $endFormat . '" data-countdown-ts="' . $endTimestamp . '" data-countdown-expired-template="' . htmlspecialchars(__('Shift ended %c'), ENT_QUOTES) . '">'
        . __('Shift ends %c')
        . '</span>';
}

function User_last_shift_render($user)
{
    if (!$user->state->arrived) {
        return '';
    }

    $last_shifts = ShiftEntries_finished_by_user($user);
    if ($last_shifts->isEmpty()) {
        return '';
    }

    /** @var ShiftEntry $lastShiftEntry */
    $lastShiftEntry = $last_shifts->first();
    $end = $lastShiftEntry->shift->end;

    return '<span title="' . $end->format(__('general.datetime')) . '" data-countdown-ts="' . $end->timestamp . '">'
        . __('Shift ended %c')
        . '</span>';
}

/**
 * @param array $needed_angel_type
 * @return string
 */
function User_view_shiftentries($needed_angel_type)
{
    $shift_info = '<br><b><a href="'
        . url('/angeltypes', ['action' => 'view', 'angeltype_id' => $needed_angel_type['id']])
        . '">' . htmlspecialchars($needed_angel_type['name']) . '</a>:</b> ';

    $shift_entries = [];
    foreach (collect($needed_angel_type['users'])->sortBy('name', SORT_STRING | SORT_FLAG_CASE) as $user_shift) {
        $member = User_Nick_render($user_shift);
        if ($user_shift['freeloaded_by']) {
            $member = '<del>' . $member . '</del>';
        }

        $shift_entries[] = $member;
    }
    $shift_info .= join(', ', $shift_entries);

    return $shift_info;
}

/**
 * Helper that renders a shift line for user view
 *
 * @param Shift $shift
 * @param User $user_source
 * @param bool $its_me
 * @param bool $supporter
 * @return array
 */
function User_view_myshift(Shift $shift, $user_source, $its_me, $supporter)
{
    $nightShiftsConfig = config('night_shifts');
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $supporter = auth()->user()->isAngelTypeSupporter(AngelType::findOrFail($shift->angel_type_id));

    $shift_info = '<a href="' . shift_link($shift) . '">' . htmlspecialchars($shift->shiftType->name) . '</a>';
    if ($shift->title) {
        $shift_info .= '<br /><a href="' . shift_link($shift) . '">' . htmlspecialchars($shift->title) . '</a>';
    }
    foreach ($shift->needed_angeltypes as $needed_angel_type) {
        $shift_info .= User_view_shiftentries($needed_angel_type);
    }

    $shift_info = div('table-myshifts-shift-info-limit-height', $shift_info);

    $night_shift = '';
    if ($shift->isNightShift() && $goodie_enabled) {
        $night_shift = render_night_shift_hint($nightShiftsConfig);
    }
    $myshift = [
        'date' => icon('calendar-event')
            . $shift->start->format(__('general.date')) . '<br>'
            . icon('clock-history') . $shift->start->format('H:i')
            . ' - '
            . $shift->end->format(__('H:i')),
        'duration' => Carbon::formatDuration(CarbonInterval::diff($shift->start, $shift->end), __('general.duration')),
        'hints' => $night_shift,
        'location' => location_name_render($shift->location),
        'shift_info' => $shift_info,
        'comment' => '',
        'start' => $shift->start,
        'end' => $shift->end,
        'freeloaded' => $shift->freeloaded_by,
    ];

    if ($its_me) {
        $myshift['comment'] = htmlspecialchars($shift->user_comment);
    }

    if ($shift->freeloaded_by) {
        $myshift['duration'] = '<p class="text-danger"><s>'
            . Carbon::formatDuration(CarbonInterval::diff($shift->start, $shift->end), __('general.duration'))
            . '</s></p>';
        if (auth()->can('user_shifts_admin') || $supporter) {
            $myshift['comment'] .= '<br />'
                . '<p class="text-danger">'
                . __('Freeloaded by %s', [User_Nick_render(User::find($shift->freeloaded_by))])
                . ': ' . htmlspecialchars($shift->freeloaded_comment)
                . '</p>';
        } else {
            $myshift['comment'] .= '<br /><p class="text-danger">'
                . __('Freeloaded')
                . '</p>';
        }
        if (!$goodie_enabled) {
            $freeload_info = __('freeload.info');
        } else {
            $freeload_info = __('freeload.info.goodie', [__('Goodie score')]);
        }
        $myshift['hints'] .= ' <span class="bi bi-info-circle-fill text-danger" data-bs-toggle="tooltip" title="'
            . $freeload_info
            . '"></span>';
    }

    $myshift['actions'] = [
        button(shift_link($shift), icon('eye'), 'btn-sm btn-info', '', __('form.view')),
    ];
    if ($its_me || auth()->can('user_shifts_admin') || $supporter) {
        $myshift['actions'][] = button(
            url('/user-myshifts', ['edit' => $shift->shift_entry_id, 'id' => $user_source->id]),
            icon('pencil'),
            'btn-sm',
            '',
            __('form.edit')
        );
    }

    if (Shift_signout_allowed($shift, (new AngelType())->forceFill(['id' => $shift->angel_type_id]), $user_source->id)) {
        $myshift['actions'][] = button(
            shift_entry_delete_link($shift),
            icon('box-arrow-right'),
            'btn-sm btn-danger',
            '',
            __('Sign off')
        );
    }
    $myshift['actions'] = '<div class="text-end">' . table_buttons($myshift['actions']) . '</div>';

    return $myshift;
}

/**
 * Helper that prepares the shift table for user view
 *
 * @param Shift[]|Collection $shifts
 * @param User $user_source
 * @param bool $its_me
 * @param string $goodie_score
 * @param bool $goodie_admin
 * @param Worklog[]|Collection $user_worklogs
 * @param bool $admin_user_worklog_privilege
 * @param string $shift_filter Filter: '', 'upcoming', 'running', 'completed'
 *
 * @return array
 */
function User_view_myshifts(
    $shifts,
    $user_source,
    $its_me,
    $goodie_score,
    $goodie_admin,
    $user_worklogs,
    $admin_user_worklog_privilege,
    $shift_filter = '',
) {
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $supported_angeltypes = auth()->user()
        ->userAngelTypes()
        ->where('supporter', true)
        ->pluck('angel_types.id');
    $show_sum = true;

    $myshifts_table = [];
    $timeSum = 0;
    $now = Carbon::now();
    foreach ($shifts as $shift) {
        $key = $shift->start->timestamp . '-shift-' . $shift->shift_entry_id . $shift->id;
        $supporter = $supported_angeltypes->contains($shift->angel_type_id);
        if (!auth()->can('user_shifts_admin') && !$supporter && !$its_me) {
            $show_sum = false;
            continue;
        }

        // Determine shift state for server-side filtering
        $shift_state = '';
        if ($now < $shift->start) {
            $shift_state = 'upcoming';
        } elseif ($now > $shift->end) {
            $shift_state = 'completed';
        } else {
            $shift_state = 'running';
        }

        // Apply server-side filter if set
        if ($shift_filter !== '' && $shift_state !== $shift_filter) {
            continue;
        }

        $myshifts_table[$key] = User_view_myshift($shift, $user_source, $its_me, $supporter);
        $myshifts_table[$key]['shift_state'] = $shift_state;
        if (!$shift->freeloaded_by) {
            $timeSum += ($shift->end->timestamp - $shift->start->timestamp);
        }
    }

    foreach ($user_worklogs as $worklog) {
        // Worklogs are always in the past, so they're always "completed"
        if ($shift_filter !== '' && $shift_filter !== 'completed') {
            continue;
        }

        $key = $worklog->worked_at->timestamp . '-worklog-' . $worklog->id;
        $myshifts_table[$key] = User_view_worklog($worklog, $admin_user_worklog_privilege, $its_me);
        $myshifts_table[$key]['shift_state'] = 'completed';
        $timeSum += $worklog->hours * 3600;
    }

    if (count($myshifts_table) > 0) {
        ksort($myshifts_table);
        $myshifts_table = array_values($myshifts_table);
        foreach ($myshifts_table as $i => &$shift) {
            $before = $myshifts_table[$i - 1] ?? null;
            $after = $myshifts_table[$i + 1] ?? null;

            $shift['row-class'] = '';
            if ($shift['freeloaded']) {
                $shift['row-class'] = 'border border-danger border-2';
            } elseif ($shift['shift_state'] === 'running') {
                $shift['row-class'] = 'border border-info border-2';
            } elseif ($after && $shift['shift_state'] === 'completed' && ($after['shift_state'] ?? '') === 'upcoming') {
                $shift['row-class'] = 'border-bottom border-info';
            } elseif (!$before && $shift['shift_state'] === 'upcoming') {
                $shift['row-class'] = 'border-top-info';
            } elseif (!$after && $shift['shift_state'] === 'completed') {
                $shift['row-class'] = 'border-bottom border-info';
            }
            // Use stored shift_state for CSS class (for JS progressive enhancement)
            $shift['row-class'] .= $shift['shift_state'] ? ' shift-state-' . $shift['shift_state'] : '';
        }
        if ($show_sum) {
            $myshifts_table[] = [
                'date' => '<b>' . __('Sum:') . '</b>',
                'duration' => '<b>' . Carbon::formatDuration(CarbonInterval::seconds((int) $timeSum), __('general.duration')) . '</b>',
                'hints' => '',
                'location' => '',
                'shift_info' => '',
                'comment' => '',
                'actions' => '',
            ];
        }
        if ($goodie_enabled && ($its_me || $goodie_admin || auth()->can('admin_user'))) {
            $myshifts_table[] = [
                'date' => '<b>' . __('Goodie score') . '&trade;:</b>',
                'duration' => '<b>' . $goodie_score . '</b>',
                'hints' => '',
                'location' => '',
                'shift_info' => '',
                'comment' => '',
                'actions' => '',
            ];
        }
    }
    return $myshifts_table;
}

/**
 * Renders table entry for user work log
 *
 * @param Worklog $worklog
 * @param bool $admin_user_worklog_privilege
 * @return array
 */
function User_view_worklog(Worklog $worklog, $admin_user_worklog_privilege, $its_me)
{
    $actions = '';
    $self_worklog = config('enable_self_worklog') || !$its_me;
    $nightShiftsConfig = config('night_shifts');
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;

    if ($admin_user_worklog_privilege && $self_worklog) {
        $actions = '<div class="text-end">' . table_buttons([
            button(
                url('/admin/user/' . $worklog->user->id . '/worklog/' . $worklog->id),
                icon('pencil'),
                'btn-sm',
                '',
                __('form.edit')
            ),
            form(
                [
                    form_submit(
                        'delete',
                        icon('trash'),
                        'btn-sm',
                        false,
                        'danger',
                        __('form.delete'),
                        [
                            'confirm_submit_title' => __('worklog.delete.info', [$worklog->user->displayName]),
                            'confirm_button_text' => icon('trash') . __('form.delete'),
                        ]
                    ),
                ],
                url('/admin/user/' . $worklog->user->id . '/worklog/' . $worklog->id . '/delete'),
            ),
        ]) . '</div>';
    }

    $night_shift = '';
    if ($worklog->night_shift && $goodie_enabled && $nightShiftsConfig['enabled']) {
        $night_shift = render_night_shift_hint($nightShiftsConfig);
    }

    return [
        'date' => icon('calendar-event') . date(__('general.date'), $worklog->worked_at->timestamp),
        'duration' => Carbon::formatDuration(CarbonInterval::minutes(round($worklog->hours * 60)), __('general.duration')),
        'hints' => $night_shift,
        'location' => '',
        'shift_info' => __('Work log entry'),
        'comment' => htmlspecialchars($worklog->description) . '<br>'
            . sprintf(
                __('Added by %s at %s'),
                User_Nick_render($worklog->creator),
                $worklog->created_at->format(__('general.datetime'))
            ),
        'actions' => $actions,
        'start' => $worklog->worked_at,
        'end' => $worklog->worked_at,
        'freeloaded' => false,
    ];
}

/**
 * Renders view for a single user
 *
 * @param User $user_source
 * @param bool $admin_user_privilege
 * @param bool $freeloader
 * @param AngelType[] $user_angeltypes
 * @param Group[] $user_groups
 * @param Shift[]|Collection $shifts
 * @param bool $its_me
 * @param string $goodie_score
 * @param bool $goodie_admin
 * @param bool $admin_user_worklog_privilege
 * @param Worklog[]|Collection $user_worklogs
 * @param bool $admin_certificates
 * @param string $shift_filter Filter: '', 'upcoming', 'running', 'completed'
 *
 * @return string
 */
function User_view(
    $user_source,
    $admin_user_privilege,
    $freeloader,
    $user_angeltypes,
    $user_groups,
    $shifts,
    $its_me,
    $goodie_score,
    $goodie_admin,
    $admin_user_worklog_privilege,
    $user_worklogs,
    $admin_certificates,
    $shift_filter = ''
) {
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $auth = auth();
    $nightShiftsConfig = config('night_shifts');
    $user_name = htmlspecialchars((string) $user_source->personalData->first_name) . ' '
        . htmlspecialchars((string) $user_source->personalData->last_name);
    $myshifts_table = '';
    $supported_angeltypes = auth()->user()
        ->userAngelTypes()
        ->where('supporter', true)
        ->pluck('angel_types.id');
    $user_angeltypes_supporter = false;
    foreach ($user_source->userAngelTypes as $user_angeltype) {
        if ($supported_angeltypes->contains($user_angeltype->id)) {
            $user_angeltypes_supporter = true;
            break;
        }
    }

    if ($its_me || $admin_user_privilege || $goodie_admin || $user_angeltypes_supporter) {
        $my_shifts = User_view_myshifts(
            $shifts,
            $user_source,
            $its_me,
            $goodie_score,
            $goodie_admin,
            $user_worklogs,
            $admin_user_worklog_privilege,
            $shift_filter,
        );
        // Build filter URLs, preserving user_id if viewing another user
        $filter_base_params = ['action' => 'view'];
        if (!$its_me) {
            $filter_base_params['user_id'] = $user_source->id;
        }

        $filter_url_all = url('/users', $filter_base_params);
        $filter_url_upcoming = url('/users', array_merge($filter_base_params, ['shift_filter' => 'upcoming']));
        $filter_url_running = url('/users', array_merge($filter_base_params, ['shift_filter' => 'running']));
        $filter_url_completed = url('/users', array_merge($filter_base_params, ['shift_filter' => 'completed']));

        $shift_filter_buttons = '<div class="btn-group mb-2" role="group" aria-label="' . __('profile.shifts.filter') . '" id="shift-filter-buttons">'
            . button($filter_url_all, __('form.all'), 'btn-outline-primary btn-sm' . (!$shift_filter ? ' active' : ''), '', '', false, ['filter' => 'all'])
            . button($filter_url_upcoming, icon('calendar-plus') . ' ' . __('profile.shifts.upcoming'), 'btn-outline-success btn-sm' . ($shift_filter === 'upcoming' ? ' active' : ''), '', '', false, ['filter' => 'upcoming'])
            . button($filter_url_running, icon('play-circle') . ' ' . __('profile.shifts.running'), 'btn-outline-info btn-sm' . ($shift_filter === 'running' ? ' active' : ''), '', '', false, ['filter' => 'running'])
            . button($filter_url_completed, icon('calendar-check') . ' ' . __('profile.shifts.completed'), 'btn-outline-' . (theme_type() == 'dark' ? 'light' : 'dark') . ' btn-sm' . ($shift_filter === 'completed' ? ' active' : ''), '', '', false, ['filter' => 'completed'])
            . '</div>';
        if (count($my_shifts) > 0) {
            $shifts_table_html = table([
                'date' => __('Day & Time'),
                'duration' => __('Duration'),
                'hints' => '',
                'location' => __('Location'),
                'shift_info' => __('Name & Workmates'),
                'comment' => __('worklog.description'),
                'actions' => __('general.actions'),
            ], $my_shifts);
            $myshifts_table = $shift_filter_buttons . '<div id="shifts-table-container">' . $shifts_table_html . '</div>';
        } elseif ($user_source->state->force_active && config('enable_force_active')) {
            $myshifts_table = ($its_me ? $shift_filter_buttons : '') . success(
                ($its_me ? __('You have done enough.') : (__('%s has done enough.', [$user_source->name]))),
                true
            );
        } elseif ($shift_filter) {
            $myshifts_table = $shift_filter_buttons;
        }
    }

    if ($its_me && $freeloader) {
        error(__('freeload.freeloader.info', [config('max_freeloadable_shifts')]));
    }

    $needs_drivers_license = false;
    foreach ($user_angeltypes as $angeltype) {
        $needs_drivers_license = $needs_drivers_license || $angeltype->requires_driver_license;
    }

    $needs_ifsg_certificate = false;
    foreach ($user_angeltypes as $angeltype) {
        $needs_ifsg_certificate = $needs_ifsg_certificate || $angeltype->requires_ifsg_certificate;
    }
    $my_shifts_title = $its_me ? __('profile.my_shifts') : __('general.shifts');
    $iCalUrl = url('/ical', ['key' => $user_source->api_key]);

    $self_worklog = config('enable_self_worklog') || !$its_me;
    $canEditUser = $admin_user_privilege
        && $auth->user()->getHighestGroup()->id >= $user_source->getHighestGroup()?->id;

    return page_with_title(
        implode(' ', event(new DataEvent('user_page_name', ['parts' => [
            'icon' => '<span class="icon-icon_angel"></span>',
            'name' => htmlspecialchars($user_source->name),
            'full_name' => (config('enable_full_name') ? '<small>' . $user_name . '</small>' : ''),
            'pronoun' => ((config('enable_pronoun') && $user_source->personalData->pronoun)
                ? ' <small>(' . htmlspecialchars($user_source->personalData->pronoun) . ')</small> '
                : ''),
            'info' => user_info_icon($user_source),
        ], 'user' => $user_source]))->data['parts']),
        [
            msg(),
            div('row', [
                div('col-md-12', [
                    table_buttons([
                        $auth->can('user.goodie.edit') && $goodie_enabled ? button(
                            url('/admin/user/' . $user_source->id . '/goodie'),
                            icon('gift') . __('Goodie')
                        ) : '',
                        $canEditUser ? button(
                            url('/admin-user', ['id' => $user_source->id]),
                            icon('pencil') . __('form.edit'),
                        ) : '',
                        ($auth->can('admin_arrive') && !$user_source->state->arrived) ?
                            form([
                                form_hidden('action', 'arrived'),
                                form_hidden('user', $user_source->id),
                                form_submit('send', icon('house') . __('user.arrive'), '', false),
                            ], url('/admin-arrive'), 'float:left') : '',
                        ($auth->can('voucher.edit') && config('enable_voucher')) ?
                            button(
                                url('/admin/user/' . $user_source->id . '/voucher'),
                                icon('valentine') . __('voucher.vouchers')
                            )
                            : '',
                        (
                            $admin_certificates
                            && (config('ifsg_enabled') || config('driving_license_enabled'))
                        ) ? button(
                            url('/users/' . $user_source->id . '/certificates'),
                            icon('card-checklist') . __('settings.certificates')
                        ) : '',
                        $auth->can(['admin_log', 'logs.all']) ?
                            form([
                                form_hidden('search_user_id', $user_source->id),
                                form_submit('submit', icon('journal-text') . __('log.log'), '', false, 'secondary'),
                            ], url('/admin/logs')) : '',
                        ($admin_user_worklog_privilege && $self_worklog) ? button(
                            url('/admin/user/' . $user_source->id . '/worklog'),
                            icon('clock-history') . __('worklog.add')
                        ) : '',
                    ], 'mb-2'),
                    $its_me ? table_buttons([
                        event(new DataEvent(
                            'user_view_me_buttons',
                            ['user' => $user_source, 'content' => ''],
                        ))->data['content'],
                        button(
                            url('/settings/profile'),
                            icon('person-fill-gear') . __('settings.settings')
                        ),
                        $auth->can('ical') ? button(
                            $iCalUrl,
                            icon('calendar-week') . __('iCal Export'),
                            '',
                            '',
                            '',
                            false,
                            [
                                'js-link-remove' => 'true',
                                'bs-toggle' => 'popover',
                                'bs-placement' => 'bottom',
                                'bs-content' =>  __('settings.api.ical_feed') . ':<br>
                                    <code><a href="' . $iCalUrl . '">' . $iCalUrl . '</a></code>
                                ',
                                'bs-html' => 'true',
                            ],
                        ) : '',
                        $auth->can('shifts_json_export') ? button(
                            url('/shifts-json-export', ['key' => $user_source->api_key]),
                            icon('braces') . __('JSON Export')
                        ) : '',
                        $auth->canAny(['api', 'shifts_json_export', 'ical', 'atom']) ? button(
                            url('/settings/api'),
                            icon('arrow-repeat') . __('API Settings')
                        ) : '',
                    ], 'mb-2') : '',
                ]),
            ]),
            div('row user-info', [
                div('col-md-2', [
                    config('enable_dect') && $user_source->contact->dect ?
                        heading(
                            icon('phone')
                            . ' <a href="tel:' . htmlspecialchars($user_source->contact->dect) . '">'
                            . htmlspecialchars($user_source->contact->dect)
                            . '</a>'
                        )
                        : '',
                    config('enable_mobile_show') && $user_source->contact->mobile ?
                        $user_source->settings->mobile_show ?
                            heading(
                                icon('phone')
                                . ' <a href="tel:' . htmlspecialchars($user_source->contact->mobile) . '">'
                                . htmlspecialchars($user_source->contact->mobile)
                                . '</a>'
                            )
                            : ''
                        : '',
                    $auth->can('user_messages') ?
                        heading(
                            '<a href="' . url('/messages/' . $user_source->id) . '">'
                            . icon('envelope')
                            . '</a>'
                        )
                        : '',
                ]),
                User_view_state($admin_user_privilege, $freeloader, $user_source),
                User_angeltypes_render($user_angeltypes),
                User_groups_render($user_groups),
                User_languages_render($user_source),
                $admin_user_privilege ? User_oauth_render($user_source) : '',
            ]),
            ($its_me || $admin_user_privilege) ? '<h2>' . $my_shifts_title . '</h2>' : '',
            $myshifts_table,
            ($its_me && $nightShiftsConfig['enabled'] && $goodie_enabled) ? info(
                icon('moon-stars')
                . __(
                    'Night shifts between %d and %d am are multiplied by %d for the goodie score.',
                    [
                        $nightShiftsConfig['start'],
                        $nightShiftsConfig['end'],
                        $nightShiftsConfig['multiplier'],
                    ]
                ),
                true,
                true
            ) : '',
            $its_me && count($shifts) == 0
                ? error(sprintf(
                    __('Go to the <a href="%s">shifts table</a> to sign yourself up for some shifts.'),
                    url('/user-shifts')
                ), true, true)
                : '',
        ]
    );
}

/**
 * Render the state section of user view
 *
 * @param bool $admin_user_privilege
 * @param bool $freeloader
 * @param User $user_source
 * @return string
 */
function User_view_state($admin_user_privilege, $freeloader, $user_source)
{
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $password_reset = PasswordReset::whereUserId($user_source->id)
        ->where('created_at', '>', $user_source->last_login_at ?: '')
        ->count();
    $confirmation = app(Confirmation::class);
    $its_me = auth()->user() === $user_source;
    $state = [];

    if ($freeloader && $admin_user_privilege) {
        $state['freeload'] = '<span class="text-danger">' . icon('exclamation-circle') . __('Freeloader') . '</span>';
    }

    $state['shift'] = User_shift_state_render($user_source);

    if ($user_source->state->arrived) {
        if ($admin_user_privilege) {
            $state['arrived'] = '<span class="text-success">' . icon('house')
                . sprintf(
                    __('Arrived at %s'),
                    $user_source->state->arrival_date
                        ? $user_source->state->arrival_date->format(__('general.date')) : ''
                )
                . '</span>';

            if ($user_source->state->force_active && config('enable_force_active')) {
                $state['force_active'] = '<span class="text-success">' . __('user.force_active') . ' '
                    .  __('user.by', [User_Nick_render($user_source->state->forceActiveBy)]) . '</span>';
            } elseif ($user_source->state->active) {
                $state['active'] = '<span class="text-success">' . __('user.active') . '</span>';
            }
            if ($user_source->state->force_food && config('enable_force_food')) {
                $state['force_food'] = '<span class="text-success">' . __('user.force_food') . ' '
                    .  __('user.by', [User_Nick_render($user_source->state->forceFoodBy)]) . '</span>';
            }
            if ($user_source->state->got_goodie && $goodie_enabled) {
                $state['goodie'] = '<span class="text-success">' . __('Goodie') . ' '
                    .  __('user.by', [User_Nick_render($user_source->state->gotGoodieBy)]) . '</span>';
            }
        } else {
            $state['arrived'] = '<span class="text-success">' . icon('house') . __('user.arrived') . '</span>';
        }
    } else {
        if ($admin_user_privilege) {
            $arrivalDate = $user_source->personalData->planned_arrival_date;
            $state['arrived'] = '<span class="text-danger">'
                . ($arrivalDate ? sprintf(
                    __('Not arrived (Planned: %s)'),
                    $arrivalDate->format(__('general.date'))
                ) : __('Not arrived'))
                . '</span>';
        } else {
            $state['arrived'] = '<span class="text-danger">' . __('Not arrived') . '</span>';
        }
    }

    if (config('enable_voucher') && ($admin_user_privilege || $its_me)) {
        $voucherCount = $user_source->state->got_voucher;
        $availableCount = $voucherCount + UserVouchers::eligibleVoucherCount($user_source);
        $availableVoucher = $availableCount;
        if (
            (config('enable_force_active') && $user_source->state->force_active)
            || config('enable_force_food') && $user_source->state->force_food
        ) {
            $availableVoucher = __('user.state.vouchers.force', [$availableCount]);
        }
        $state['vouchers'] = '<span class="'
            . (($voucherCount > 0) ? 'text-success' : 'text-danger')
            . '">'
            . icon('valentine')
            . __('user.state.vouchers', [$voucherCount, $availableVoucher])
            . '</span>';
    }

    if ($password_reset && $admin_user_privilege) {
        $state['password'] = __('Password reset in progress');
    }

    if ($confirmation->confirmationAvailable() && !$user_source->state->email_confirmed && $admin_user_privilege) {
        $state['email_confirmation'] = '<span class="text-danger">'
            . icon('envelope-exclamation')
            . __('user.email_unconfirmed')
            . '</span>';
    }

    $state = event(new DataEvent('user_view_states', ['states' => $state, 'user' => $user_source]))->data['states'];

    return div('col-md-2', [
        heading(__('general.state'), 4),
        join('<br>', $state),
    ]);
}

/**
 * @param AngelType[] $user_angeltypes
 * @return string
 */
function User_angeltypes_render($user_angeltypes)
{
    $output = [];
    foreach ($user_angeltypes as $angeltype) {
        $class = 'text-success';
        if ($angeltype->restricted && !$angeltype->pivot->confirm_user_id) {
            $class = 'text-warning';
        }
        $output[] = '<a href="' . angeltype_link($angeltype->id) . '" class="' . $class . '">'
            . ($angeltype->pivot->supporter ? icon('patch-check') : '') . htmlspecialchars($angeltype->name)
            . '</a>';
    }
    return div('col-md-2', [
        heading(__('angeltype.angeltypes'), 4),
        join('<br>', $output),
    ]);
}

/**
 * @param Group[] $user_groups
 * @return string
 */
function User_groups_render($user_groups)
{
    $output = [];
    foreach ($user_groups as $group) {
        $output[] = __(htmlspecialchars($group->name));
    }

    return div('col-md-2', [
        '<h4>' . __('Rights') . '</h4>',
        join('<br>', $output),
    ]);
}

/**
 * Render user's spoken languages
 *
 * @param User $user
 * @return string
 */
function User_languages_render(User $user)
{
    if (!config('enable_user_languages')) {
        return '';
    }

    $languages = $user->languages;
    if ($languages->isEmpty()) {
        return '';
    }

    $output = [];
    foreach ($languages as $lang) {
        $name = Language::getName($lang->language_code);
        if ($lang->is_native) {
            $output[] = '<strong>' . htmlspecialchars($name) . '</strong>'
                . ' <span class="badge bg-secondary">' . __('settings.spoken_languages.native') . '</span>';
        } else {
            $output[] = htmlspecialchars($name);
        }
    }

    return div('col-md-2', [
        heading(__('settings.spoken_languages'), 4),
        join('<br>', $output),
    ]);
}

/**
 * @param User $user
 * @return string
 */
function User_oauth_render(User $user)
{
    $config = config('oauth');

    $output = [];
    foreach ($user->oauth as $oauth) {
        $output[] = __(
            htmlspecialchars(
                isset($config[$oauth->provider]['name'])
                    ? $config[$oauth->provider]['name']
                    : Str::ucfirst($oauth->provider)
            )
        );
    }

    if (!$output) {
        return '';
    }

    return div('col-md-2', [
        heading(__('OAuth'), 4),
        join('<br>', $output),
    ]);
}

/**
 * Render a user nickname.
 *
 * @param array|User $user
 * @param bool $plain
 * @return string
 */
function User_Nick_render($user, $plain = false)
{
    if (is_array($user)) {
        $user = (new User())->forceFill($user);
    }

    if ($plain) {
        return sprintf('%s (%u)', $user->displayName, $user->id);
    }

    return render_profile_link(
        '<span class="text-nowrap"><span class="icon-icon_angel"></span> '
            . htmlspecialchars($user->displayName) . '</span>',
        $user->id,
        ($user->state->arrived ? '' : 'text-muted')
    );
}

/**
 * Format the user pronoun
 *
 * @param User $user
 * @return string
 */
function User_Pronoun_render(User $user): string
{
    if (!config('enable_pronoun') || !$user->personalData->pronoun) {
        return '';
    }

    return ' (' . htmlspecialchars($user->personalData->pronoun) . ')';
}

/**
 * @param string $text
 * @param int $user_id
 * @param string $class
 * @return string
 */
function render_profile_link($text, $user_id = null, $class = '')
{
    $profile_link = url('/settings/profile');
    if (!is_null($user_id)) {
        $profile_link = url('/users', ['action' => 'view', 'user_id' => $user_id]);
    }

    return sprintf(
        '<a class="%s" href="%s">%s</a>',
        $class,
        $profile_link,
        $text
    );
}

/**
 * @return string|null
 */
function render_user_departure_date_hint()
{
    if (config('enable_planned_arrival') && !auth()->user()->personalData->planned_departure_date) {
        $text = __('Please enter your planned date of departure on your settings page to give us a feeling for teardown capacities.');
        return render_profile_link($text, null, 'text-danger');
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_freeloader_hint()
{
    if (auth()->user()->isFreeloader()) {
        return sprintf(
            __('freeload.freeloader.info'),
            config('max_freeloadable_shifts')
        );
    }

    return null;
}

/**
 * hint for angels, which are not arrived yet
 *
 * @return string|null
 */
function render_user_arrived_hint(bool $is_sys_menu = false)
{
    $user = auth()->user();
    $user_arrival_date = $user->personalData->planned_arrival_date;
    $is_before_arrival_date = $is_sys_menu && $user_arrival_date && Carbon::now() < $user_arrival_date;
    if (config('signup_requires_arrival') && !$user->state->arrived && !$is_before_arrival_date) {
        /** @var Carbon $buildup */
        $buildup = config('buildup_start');
        if (!empty($buildup) && $buildup->lessThan(new Carbon())) {
            return $user->state->user_info
                ? ($is_sys_menu ? null : __('user_info.not_arrived_hint'))
                : __('You are not marked as arrived. Please go to heaven, get your angel badge and/or tell them that you arrived already.');
        }
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_goodie_hint()
{
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_tshirt = $goodie === GoodieType::Tshirt;
    if (
        $goodie_tshirt
        && in_array('tshirt_size', config('required_user_fields'))
        && !auth()->user()->personalData->shirt_size
    ) {
        $text = __('tshirt.required.hint');
        return render_profile_link($text);
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_dect_hint()
{
    $user = auth()->user();
    if (
        (in_array('dect', config('required_user_fields')) || $user->state->arrived)
        && config('enable_dect') && !$user->contact->dect
    ) {
        $text = __('dect.required.hint');
        return render_profile_link($text);
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_pronoun_hint()
{
    $user = auth()->user();
    if (
        in_array('pronoun', config('required_user_fields'))
        && config('enable_pronoun')
        && !$user->personalData->pronoun
    ) {
        $text = __('pronoun.required.hint');
        return render_profile_link($text);
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_firstname_hint()
{
    $user = auth()->user();
    if (
        in_array('firstname', config('required_user_fields'))
        && config('enable_full_name')
        && !$user->personalData->first_name
    ) {
        $text = __('firstname.required.hint');
        return render_profile_link($text);
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_lastname_hint()
{
    $user = auth()->user();
    if (
        in_array('lastname', config('required_user_fields'))
        && config('enable_full_name')
        && !$user->personalData->last_name
    ) {
        $text = __('lastname.required.hint');
        return render_profile_link($text);
    }

    return null;
}

/**
 * @return string|null
 */
function render_user_mobile_hint()
{
    $user = auth()->user();
    if (
        in_array('mobile', config('required_user_fields'))
        && !$user->contact->mobile
    ) {
        $text = __('mobile.required.hint');
        return render_profile_link($text);
    }

    return null;
}

function render_user_email_hint(): ?string
{
    $user = auth()->user();
    $confirmation = app(Confirmation::class);
    if (!$confirmation->confirmationAvailable() || $user->state->email_confirmed) {
        return null;
    }

    $text = __('settings.profile.email.unconfirmed');
    $url = url('/settings/profile#email');
    return sprintf('<a href="%s" class="text-danger">%s</a>', $url, $text);
}

function render_night_shift_hint(mixed $nightShiftsConfig): string
{
    return ' <span class="bi bi-moon-stars text-info" data-bs-toggle="tooltip" title="'
        . __('Night shifts between %d and %d am are multiplied by %d for the goodie score.', [
            $nightShiftsConfig['start'],
            $nightShiftsConfig['end'],
            $nightShiftsConfig['multiplier'],
        ])
        . '"></span>';
}
