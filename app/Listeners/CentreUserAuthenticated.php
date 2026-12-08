<?php

namespace App\Listeners;

use App\CentreUser;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class CentreUserAuthenticated
{
    /**
     * Handle the event.
     */
    public function handle(Authenticated $event): void
    {
        // only work for centre users
        if ($event->guard !== 'store') {
            return;
        }
        // a fresh login won't have this key
        if (Session::missing('CentreUserCurrentCentreId')) {
            /** @var CentreUser $user */
            $user = $event->user;
            $id = $user->homeCentre?->id
                ?? $user->centres()->first()?->id;

            if (!$user->homeCentre?->id) {
                Log::warning("Centre User {$user->id} does not have a home centre");
            }

            Session::put('CentreUserCurrentCentreId', $id);
        }
    }
}
