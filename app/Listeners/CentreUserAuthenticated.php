<?php

namespace App\Listeners;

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
            $id = $event->user->homeCentre?->id
                ?? $event->user->centres()->first()?->id;

            // strict null check; the admin centre's id is 0
            if ($event->user->homeCentre?->id === null) {
                Log::warning("Centre User {$event->user->id} does not have a home centre");
            }

            Session::put('CentreUserCurrentCentreId', $id);
        }
    }
}
