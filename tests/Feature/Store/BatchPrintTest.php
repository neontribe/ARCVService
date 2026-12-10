<?php

namespace Tests\Feature\Store;

use App\Centre;
use App\CentreUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchPrintTest extends TestCase
{
    use RefreshDatabase;

    public function testItRedirectsWhenTheCentreHasNoRegistrations(): void
    {
        $centre = factory(Centre::class)->create();
        $centreUser = factory(CentreUser::class)->create();
        $centreUser->centres()->attach($centre->id, ['homeCentre' => true]);

        $this->actingAs($centreUser, 'store')
            ->get(route('store.registrations.print'))
            ->assertRedirect(route('store.dashboard'))
            ->assertSessionHas('error_message', 'No Registrations in that centre.');
    }
}