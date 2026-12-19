<?php

use Carbon\Carbon;
use Engelsystem\Config\GoodieType;
use Engelsystem\Helpers\Confirmation;
use Engelsystem\Http\Exceptions\HttpForbidden;
use Engelsystem\Http\Validation\Rules\Username;
use Engelsystem\Models\Group;
use Engelsystem\Models\User\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * @return string
 */
function admin_user_title()
{
    return __('All Angels');
}

/**
 * @return string
 */
function admin_user()
{
    $user = auth()->user();
    $tshirt_sizes = config('tshirt_sizes');
    $request = request();
    $html = '';
    $goodie = GoodieType::from(config('goodie_type'));
    $goodie_enabled = $goodie !== GoodieType::None;
    $goodie_tshirt = $goodie === GoodieType::Tshirt;
    $user_info_edit = auth()->can('user.info.edit');
    $user_goodie_edit = auth()->can('user.goodie.edit');
    $user_nick_edit = auth()->can('user.nick.edit');
    $admin_arrive = auth()->can('admin_arrive');
    $confirmation = app(Confirmation::class);

    if (!$request->has('id')) {
        throw_redirect(users_link());
    }

    $user_id = $request->input('id');
    $user_source = User::findOrFail($user_id);
    $editAllowed = $user->getHighestGroup()->id >= $user_source->getHighestGroup()?->id;

    if (!$request->has('action') || !$request->isMethod('POST')) {
        $formDisable = $editAllowed ? '' : ' disabled';

        $html .= __('Here you can change the user entry. Under the item \'Arrived\' the angel is marked as present, a yes at Active means that the angel was active.');
        if ($goodie_enabled && $user_goodie_edit) {
            $html .= ' ' . __('If the angel is active, it can claim a goodie. If goodie is set to \'Yes\', the angel already got their goodie.');
        }
        $html .= '<br><br>';
        $html .= '<form action="'
            . url('/admin-user', ['action' => 'save', 'id' => $user_id])
            . '" method="post">' . "\n";
        $html .= form_csrf();
        $html .= '<table>' . "\n";
        $html .= '<input type="hidden" name="Type" value="Normal">' . "\n";
        $html .= '<tr><td>' . "\n";
        $html .= '<table>' . "\n";
        $html .= '  <tr><td>' . __('general.nick') . '</td><td>'
            . '<input size="40" name="nick" value="' . htmlspecialchars($user_source->name)
            . '" class="form-control" maxlength="24"' . ($user_nick_edit && $editAllowed ? '' : ' disabled') . '>'
            . '</td></tr>' . "\n";
        if (config('enable_pronoun')) {
            $html .= '  <tr><td>' . __('settings.profile.pronoun') . '</td><td>'
                . '<input size="40" name="pronoun" value="' . htmlspecialchars((string) $user_source->personalData->pronoun) . '" class="form-control" maxlength="15"' . $formDisable . '>'
                . '</td></tr>' . "\n";
        }
        $html .= '  <tr><td>' . __('Last login') . '</td><td><p class="help-block">'
            . ($user_source->last_login_at ? $user_source->last_login_at->format(__('general.datetime')) : '-')
            . '</p></td></tr>' . "\n";
        if (config('enable_full_name')) {
            $html .= '  <tr><td>' . __('settings.profile.firstname') . '</td><td>'
                . '<input size="40" name="first_name" value="' . htmlspecialchars((string) $user_source->personalData->first_name) . '" class="form-control" maxlength="64"' . $formDisable . '>'
                . '</td></tr>' . "\n";
            $html .= '  <tr><td>' . __('settings.profile.lastname') . '</td><td>'
                . '<input size="40" name="last_name" value="' . htmlspecialchars((string) $user_source->personalData->last_name) . '" class="form-control" maxlength="64"' . $formDisable . '>'
                . '</td></tr>' . "\n";
        }
        $html .= '  <tr><td>' . __('settings.profile.mobile') . '</td><td>'
            . '<input type= "tel" size="40" name="mobile" value="' . htmlspecialchars((string) $user_source->contact->mobile) . '" class="form-control" maxlength="40"' . $formDisable . '>'
            . '</td></tr>' . "\n";
        if (config('enable_dect')) {
            $html .= '  <tr><td>' . __('general.dect') . '</td><td>'
                . '<input size="40" name="dect" value="' . htmlspecialchars((string) $user_source->contact->dect) . '" class="form-control" maxlength="40"' . $formDisable . '>'
                . '</td></tr>' . "\n";
        }
        if ($user_source->settings->email_human) {
            $html .= '  <tr><td>' . __('general.email') . '</td><td>'
                . '<input type="email" size="40" name="mail" value="' . htmlspecialchars($user_source->email) . '" class="form-control" maxlength="254"' . $formDisable . '>'
                . '</td></tr>' . "\n";
        }
        if ($goodie_tshirt && $user_goodie_edit) {
            $html .= '  <tr><td>' . __('user.shirt_size') . '</td><td>'
                . html_select_key(
                    'size',
                    'shirt_size',
                    $tshirt_sizes,
                    $user_source->personalData->shirt_size,
                    __('form.select_placeholder'),
                    !$editAllowed,
                )
                . '</td></tr>' . "\n";
        }

        // User info
        if ($user_info_edit) {
            $html .= '  <tr><td>'
            . __('user.info')
            . ' <span class="bi bi-info-circle-fill text-info" data-bs-toggle="tooltip" title="'
            . __('user.info.hint')
            . '"></span>'
            . '</td><td>'
            . '<textarea cols="40" rows="" name="userInfo" class="form-control"' . $formDisable . '>'
            . htmlspecialchars((string) $user_source->state->user_info)
            . '</textarea>'
            . '</td></tr>' . "\n";
        }

        $options = [
            '1' => __('general.yes'),
            '0' => __('general.no'),
        ];

        if ($confirmation->confirmationAvailable()) {
            $html .= '  <tr><td>' . __('settings.email.confirmation') . '</td><td>' . "\n";
            $html .= $user_source->settings->email_human && $editAllowed
                ? html_options('email_confirmed', $options, $user_source->state->email_confirmed)
                : icon_bool($user_source->state->email_confirmed);
            $html .= '</td></tr>' . "\n";
        }

        // Arrived?
        $html .= '  <tr><td>' . __('user.arrived') . '</td><td>' . "\n";
        $html .= $admin_arrive && $editAllowed
            ? html_options('arrive', $options, $user_source->state->arrived)
            : icon_bool($user_source->state->arrived);
        $html .= '</td></tr>' . "\n";

        // Active?
        $html .= '  <tr><td>' . __('user.active') . '</td><td>' . "\n";
        $html .= $user_goodie_edit && $editAllowed
            ? html_options('active', $options, $user_source->state->active)
            : icon_bool($user_source->state->active);
        $html .= '</td></tr>' . "\n";

        // Forced active?
        if (config('enable_force_active')) {
            $html .= '  <tr><td>' . __('Force active') . '</td><td>' . "\n";
            $html .= auth()->can('user.fa.edit') && $editAllowed
                ? html_options('force_active', $options, $user_source->state->force_active)
                : icon_bool($user_source->state->force_active);
            if ($user_source->state->force_active) {
                $html .= __('user.by', [User_Nick_render($user_source->state->forceActiveBy)]);
            }
            $html .= '</td></tr>' . "\n";
        }

        // Forced food?
        if (config('enable_force_food')) {
            $html .= '  <tr><td>' . __('Force food') . '</td><td>' . "\n";
            $html .= auth()->can('user.ff.edit') && $editAllowed
                ? html_options('force_food', $options, $user_source->state->force_food)
                : icon_bool($user_source->state->force_food);
            if ($user_source->state->force_food) {
                $html .= __('user.by', [User_Nick_render($user_source->state->forceFoodBy)]);
            }
            $html .= '</td></tr>' . "\n";
        }

        if ($goodie_enabled) {
            // reserved_goodie
            if (config('enable_reserved_goodie') && !$user_source->state->got_goodie) {
                // got goodie?
                $html .= '  <tr><td>'
                    . __('goodie.reserved')
                    . '</td><td>' . "\n";
                $html .= $user_goodie_edit && $editAllowed
                    ? html_options('reserved_goodie', $options, $user_source->state->reserved_goodie)
                    : icon_bool($user_source->state->reserved_goodie);
                if ($user_source->state->reserved_goodie) {
                    $html .= __('user.by', [User_Nick_render($user_source->state->reservedGoodieBy)]);
                }
                $html .= '</td></tr>' . "\n";
            }

            // got goodie?
            $html .= '  <tr><td>'
                . __('Goodie')
                . '</td><td>' . "\n";
            $html .= $user_goodie_edit && $editAllowed
                ? html_options('goodie', $options, $user_source->state->got_goodie)
                : icon_bool($user_source->state->got_goodie);
            if ($user_source->state->got_goodie) {
                $html .= __('user.by', [User_Nick_render($user_source->state->gotGoodieBy)]);
            }
            $html .= '</td></tr>' . "\n";
        }

        $html .= '</table>' . "\n" . '</td><td></td></tr>';

        $html .= '</td></tr>' . "\n";
        $html .= '</table>' . "\n" . '<br>' . "\n";
        $html .= '<button type="submit" class="btn btn-primary"' . $formDisable . '>'
            . icon('save') . __('form.save') . '</button>' . "\n";
        $html .= '</form>';

        $html .= '<hr>';

        if ($editAllowed) {
            $html .= __('Here you can reset the password of this angel:');

            $html .= '<form id="change_password" action="'
                . url('/admin-user', ['action' => 'change_pw', 'id' => $user_id])
                . '" method="post">' . "\n";
            $html .= form_csrf();
            $html .= '<table>' . "\n";
            $html .= '  <tr><td>' . __('settings.password')
                . ' <span class="bi bi-info-circle-fill text-info" data-bs-toggle="tooltip" title="'
                . __('password.minimal_length', [config('password_min_length')]) . '"></span>'
                . '</td><td>'
                . '<input type="password" size="40" name="new_pw" value="" class="form-control" autocomplete="new-password">'
                . '</td></tr>' . "\n";
            $html .= '  <tr><td>' . __('password.reset.confirm') . '</td><td>'
                . '<input type="password" size="40" name="new_pw2" value="" class="form-control" autocomplete="new-password">'
                . '</td></tr>' . "\n";

            $html .= '</table>' . "\n" . '<br>' . "\n";

            $html .= '<div class="row justify-content-start">';
            $html .= '<div class="col-sm-auto">';
            $html .= '<button type="submit" form="change_password" class="btn btn-primary">'
                . icon('save') . __('form.save') . '</button>' . "\n";
            $html .= '</div>';
            $html .= '</form>';
        }
        $html .= '<form id="send_password_mail" class="col-sm-auto" action="'
            . url('/users/' . $user_id . '/password/reset')
            . '" method="post">' . "\n";
        $html .= form_csrf();
        $html .= '<button type="submit" form="send_password_mail" class="btn btn-warning">'
            . icon('envelope-at')
            . __('password.recovery.send')
            . '</button>';
        $html .= '</form>';
        if ($editAllowed) {
            $html .= '</div>';
        }

        $html .= '<hr>';

        $my_highest_group = $user->getHighestGroup();
        if (!empty($my_highest_group)) {
            $my_highest_group = $my_highest_group->id;
        }

        $angel_highest_group = $user_source->getHighestGroup();
        if (!empty($angel_highest_group)) {
            $angel_highest_group = $angel_highest_group->id;
        }

        if (
            ($user_id != $user->id || auth()->can('admin_groups'))
            && ($my_highest_group >= $angel_highest_group || is_null($angel_highest_group))
        ) {
            $html .= __('Here you can define the user groups of the angel:') . '<form action="'
                . url('/admin-user', ['action' => 'save_groups', 'id' => $user_id])
                . '" method="post">' . "\n";
            $html .= form_csrf();
            $html .= '<div>';

            $groups = changeableGroups($my_highest_group, $user_id);
            foreach ($groups as $group) {
                $html .= '<div class="form-check">'
                    . '<input class="form-check-input" type="checkbox" id="' . $group->id . '" name="groups[]" value="' . $group->id . '" '
                    . ($group->selected ? ' checked="checked"' : '')
                    . ' /><label class="form-check-label" for="' . $group->id . '">'
                    . htmlspecialchars($group->name)
                    . '</label></div>';
            }

            $html .= '</div><br>';

            $html .= '<button type="submit" class="btn btn-primary">'
                . icon('save') . __('form.save') . '</button>' . "\n";
            $html .= '</form>';

            $html .= '<hr>';
        }

        if ($my_highest_group > $angel_highest_group) {
            $html .= buttons([
                button(user_delete_link($user_source->id), icon('trash') . __('form.delete'), 'btn-danger'),
            ]);

            $html .= '<hr>';
        }
    } elseif ($editAllowed) {
        switch ($request->input('action')) {
            case 'save_groups':
                if ($user_source->id != $user->id || auth()->can('admin_groups')) {
                    /** @var Group $my_highest_group */
                    $my_highest_group = $user->getHighestGroup();
                    /** @var Group $angel_highest_group */
                    $angel_highest_group = $user_source->getHighestGroup();

                    if (
                        $my_highest_group
                        && (
                            empty($angel_highest_group)
                            || ($my_highest_group->id >= $angel_highest_group->id)
                        )
                    ) {
                        $groups_source = changeableGroups($my_highest_group->id, $user_source->id);
                        $groups = [];
                        $groupList = [];
                        foreach ($groups_source as $group) {
                            $groups[$group->id] = $group;
                            $groupList[] = $group->id;
                        }

                        $groupsRequest = $request->input('groups');
                        if (!is_array($groupsRequest)) {
                            $groupsRequest = [];
                        }

                        $defaultGroup = auth()->getDefaultRole();
                        if (
                            !in_array($defaultGroup, $groupsRequest)
                            && $user_source->groups->where('id', $defaultGroup)->count()
                        ) {
                            if (!auth()->can('admin_groups') && !config('default_group_removable')) {
                                $html .= error(__('You cannot remove the default group.'), true);
                                break;
                            } else {
                                $html .= warning(
                                    __('You removed the default group, this has unintended side effects!'),
                                    true
                                );
                            }
                        }

                        $user_source->groups()->detach();
                        $user_groups_info = [];
                        foreach ($groupsRequest as $group) {
                            if (in_array($group, $groupList)) {
                                $group = $groups[$group];
                                $user_source->groups()->attach($group);
                                $user_groups_info[] = $group->name;
                            }
                        }
                        engelsystem_log(
                            'Set groups of ' . User_Nick_render($user_source, true) . ' to: '
                            . join(', ', $user_groups_info)
                        );
                        $html .= success(__('User groups saved.'), true);
                    } else {
                        $html .= error(__('You cannot edit angels with more rights.'), true);
                    }
                } else {
                    $html .= error(__('You cannot edit your own rights.'), true);
                }
                break;

            case 'save':
                /** @var User $user_source */
                $user_source = User::findOrFail($user_id);

                $changed_email = false;
                $email = $request->postData('mail');
                if (
                    $user_source->email !== $email
                    && User::whereEmail($email)->whereNot('id', $user_source->id)->exists()
                ) {
                    $html .= error(__('settings.profile.email.already-taken') . "\n", true);
                    break;
                }
                if ($user_source->settings->email_human && !is_null($email)) {
                    $changed_email = $user_source->email !== $email;
                    $user_source->email = $email;
                    $user_source->state->email_confirmed = false;
                }

                $changed_nick = false;
                $nick = trim((string) $request->get('nick'));
                $nickValid = (new Username())->validate($nick);
                if (
                    $user_source->name !== $nick
                    && User::whereName($nick)->whereNot('id', $user_source->id)->exists()
                ) {
                    $html .= error(__('settings.profile.nick.already-taken') . "\n", true);
                    break;
                }
                $old_nick = $user_source->name;
                if ($nickValid && $user_nick_edit) {
                    $changed_nick = $user_source->name !== $nick
                        && !User::whereName($nick)->whereNot('id', $user_source->id)->exists();
                    $user_source->name = $nick;
                }
                $user_source->save();

                if (config('enable_pronoun')) {
                    $user_source->personalData->pronoun = $request->postData('pronoun');
                }
                if (config('enable_full_name')) {
                    $user_source->personalData->first_name = $request->postData('first_name');
                    $user_source->personalData->last_name = $request->postData('last_name');
                }
                if ($goodie_tshirt && $user_goodie_edit) {
                    $user_source->personalData->shirt_size = $request->postData('shirt_size');
                }
                $user_source->personalData->save();

                $user_source->contact->mobile = $request->postData('mobile');
                if (config('enable_dect')) {
                    $user_source->contact->dect = $request->postData('dect');
                }
                $user_source->contact->save();

                if ($goodie_enabled && $user_goodie_edit) {
                    if (
                        config('enable_reserved_goodie')
                        && !$request->postData('goodie')
                        && !$user_source->state->got_goodie
                        && $user_source->state->reserved_goodie != $request->postData('reserved_goodie')
                    ) {
                        $user_source->state->reserved_goodie_by = $request->postData('reserved_goodie') ? $user->id : null;
                    }

                    if ($user_source->state->got_goodie != $request->postData('goodie')) {
                        $user_source->state->got_goodie_by = $request->postData('goodie') ? $user->id : null;
                    }
                }

                if ($user_info_edit) {
                    $user_source->state->user_info = $request->postData('userInfo');
                }
                if (
                    $user_source->settings->email_human
                    && !$changed_email
                    && $confirmation->confirmationAvailable()
                    && $user_source->state->email_confirmed != (bool) $request->postData('email_confirmed')
                ) {
                    $user_source->state->email_confirmed = (bool) $request->postData('email_confirmed');
                }
                if ($admin_arrive) {
                    if ($user_source->state->arrived != $request->postData('arrive')) {
                        $user_source->state->arrival_date = $request->postData('arrive') ? new Carbon() : null;
                    }
                }

                if ($user_goodie_edit) {
                    $user_source->state->active = $request->postData('active');
                }
                if (auth()->can('user.fa.edit') && config('enable_force_active')) {
                    if ($user_source->state->force_active != $request->input('force_active')) {
                        $user_source->state->force_active_by = $request->input('force_active') ? $user->id : null;
                    }
                }
                if (auth()->can('user.ff.edit') && config('enable_force_food')) {
                    if ($user_source->state->force_food != $request->input('force_food')) {
                        $user_source->state->force_food_by = $request->input('force_food') ? $user->id : null;
                    }
                }
                $user_source->state->save();

                engelsystem_log(
                    'Updated user: ' . ($changed_nick
                        ? ('nick modified from ' . $old_nick . ' (' . $user_source->id . ') to ' . $user_source->name)
                        : $user_source->name)
                    . ' (' . $user_source->id . ')'
                    . ($changed_email ? ', e-mail modified' : '')
                    . ($goodie_tshirt ? ', T-shirt size: ' . $user_source->personalData->shirt_size : '')
                    . ($confirmation->confirmationAvailable() ? ', e-mail confirmed: ' . (int) $user_source->state->email_confirmed : '')
                    . ', arrived: ' . (int) $user_source->state->arrived
                    . ', active: ' . (int) $user_source->state->active
                    . (config('enable_force_active') ? (', force-active: ' . (int) $user_source->state->force_active) : '')
                    . (config('enable_force_food') ? (', force-food: ' . (int) $user_source->state->force_food) : '')
                    . ($goodie_enabled ? ', goodie: ' . (int) $user_source->state->got_goodie : '')
                    . ($user_info_edit ? ', user-info: ' . $user_source->state->user_info : '')
                );
                $html .= success(__('Changes were saved.') . "\n", true);
                break;

            case 'change_pw':
                if (
                    $request->postData('new_pw') != ''
                    && $request->postData('new_pw') == $request->postData('new_pw2')
                ) {
                    $user_source = User::find($user_id);
                    auth()->setPassword($user_source, $request->postData('new_pw'));
                    engelsystem_log('Set new password for ' . User_Nick_render($user_source, true));
                    $html .= success(__('Password reset done.'), true);
                } else {
                    $html .= error(
                        __('The entries must match and must not be empty!'),
                        true
                    );
                }
                break;
        }
    } else {
        throw new HttpForbidden();
    }

    $link = back_button(url('/users', ['action' => 'view', 'user_id' => $user_id]));
    return page_with_title(
        $link . ' ' . __('Edit user'),
        [
        $html,
        ]
    );
}

/**
 * @param $myHighestGroup
 * @param $angelId
 * @return Collection|Group[]
 */
function changeableGroups($myHighestGroup, $angelId): Collection
{
    return Group::query()
        ->where('groups.id', '<=', $myHighestGroup)
        ->join('users_groups', function ($query) use ($angelId) {
            /** @var JoinClause $query */
            $query->where('users_groups.group_id', '=', $query->raw('groups.id'))
                ->where('users_groups.user_id', $angelId);
        }, null, null, 'left outer')
        ->orderBy('name')
        ->get([
            'groups.*',
            'users_groups.group_id as selected',
        ]);
}
