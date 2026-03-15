<?php

declare(strict_types=1);

namespace Engelsystem\Http\SessionHandlers;

use Engelsystem\Database\Database;
use Engelsystem\Helpers\Carbon;
use Engelsystem\Models\Session;
use Exception;
use Illuminate\Database\Eloquent\Builder;

class DatabaseHandler extends AbstractHandler
{
    public function __construct(protected Database $database, protected int $lifetime, protected int $anonymousLifetime)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function read(string $id): string
    {
        $session = Session::whereId($id)->first();

        return $session ? $session->payload : '';
    }

    /**
     * {@inheritdoc}
     */
    public function write(string $id, string $data): bool
    {
        $session = Session::findOrNew($id);
        $session->id = $id;
        $session->payload = $data;
        $session->last_activity = Carbon::now();
        try {
            $session->user_id = auth()->user()?->id ?? null;
        } catch (Exception) {
            // There might be some errors on early init
        }

        try {
            $session->save();
            // @codeCoverageIgnoreStart
        } catch (Exception) {
            // @codeCoverageIgnoreEnd
            // Ignore errors like too long keys etc.
        }

        // The save return can't be used directly as it won't change if the second call is in the same second
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function destroy(string $id): bool
    {
        Session::whereId($id)->delete();

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function gc(int $max_lifetime): int|false
    {
        $deleteBefore = Carbon::now()->subSeconds($this->lifetime);
        $deleteBeforeAnonymous = Carbon::now()->subSeconds($this->anonymousLifetime);

        return
            Session::where(function (Builder $query) use ($deleteBefore): void {
                $query->whereNotNull('user_id')
                    ->where('last_activity', '<', $deleteBefore);
            })->orWhere(function (Builder $query) use ($deleteBeforeAnonymous): void {
                $query->whereNull('user_id')
                    ->where('last_activity', '<', $deleteBeforeAnonymous);
            })->delete();
    }
}
