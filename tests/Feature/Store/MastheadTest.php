<?php

namespace Tests\Feature\Store;

use App\Centre;
use App\CentreUser;
use App\Sponsor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\StoreTestCase;
use URL;

class MastheadTest extends StoreTestCase
{
    use RefreshDatabase;

    private Centre $adminCentre;
    private Centre $standardCentre;
    private Centre $spCentreZ;
    private Centre $spCentreA;

    public function setUp(): void
    {
        parent::setUp();

        // keep the developer gate closed, so only admin rules show the programme
        config(['app.debug' => false]);

        $standardSponsor = factory(Sponsor::class)->create(['programme' => 0]);
        $spSponsor = factory(Sponsor::class)->create(['programme' => 1]);

        $this->spCentreZ = factory(Centre::class)->create(['name' => 'zz SP Centre', 'sponsor_id' => $spSponsor->id]);
        $this->spCentreA = factory(Centre::class)->create(['name' => 'Aa SP Centre', 'sponsor_id' => $spSponsor->id]);
        $this->adminCentre = factory(Centre::class)->create(['name' => 'Mm Admin', 'sponsor_id' => $standardSponsor->id]);
        $this->standardCentre = factory(Centre::class)->create(['name' => 'bb Standard', 'sponsor_id' => $standardSponsor->id]);

        config(['arc.admin_centre_id' => $this->adminCentre->id]);
    }

    public function testAdminSeesCentresGroupedByProgramme(): void
    {
        $admin = factory(CentreUser::class)->state('FMUser')->create();
        $admin->centres()->attach($this->adminCentre->id, ['homeCentre' => true]);

        $this->actingAs($admin, 'store')
            ->visit(URL::route('store.dashboard'))
            ->see('Programme: Standard')
            ->see('<optgroup label="Standard">')
            ->see('<optgroup label="Social Prescribing">')
            // seeIsSelected() can't look inside <optgroup>
            ->seeElement('select[name="centre"] option[value="' . $this->adminCentre->id . '"][selected]');

        $html = $this->response->getContent();

        // Standard group before SP group, A-Z (case-insensitive) within each
        $positions = array_map(static fn ($needle) => strpos($html, $needle), [
            '<optgroup label="Standard">',
            '>bb Standard<',
            '>Mm Admin<',
            '<optgroup label="Social Prescribing">',
            '>Aa SP Centre<',
            '>zz SP Centre<',
        ]);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
    }

    public function testAdminCanSwitchToAnSpCentre(): void
    {
        $admin = factory(CentreUser::class)->state('FMUser')->create();
        $admin->centres()->attach($this->adminCentre->id, ['homeCentre' => true]);

        $this->actingAs($admin, 'store')
            ->put(URL::route('store.session.put'), ['centre' => $this->spCentreA->id]);

        $this->actingAs($admin, 'store')
            ->visit(URL::route('store.dashboard'))
            ->see('Programme: Social Prescribing')
            ->seeElement('select[name="centre"] option[value="' . $this->spCentreA->id . '"][selected]')
            ->dontSeeElement('select[name="centre"] option[value="' . $this->adminCentre->id . '"][selected]');
    }

    public function testSingleProgrammeUserSeesAFlatList(): void
    {
        $user = factory(CentreUser::class)->create();
        $user->centres()->attach($this->standardCentre->id, ['homeCentre' => true]);
        $user->centres()->attach($this->adminCentre->id, ['homeCentre' => false]);

        $this->actingAs($user, 'store')
            ->visit(URL::route('store.dashboard'))
            ->dontSee('<optgroup')
            ->dontSee('Programme:')
            ->see('>bb Standard<')
            ->see('>Mm Admin<')
            ->seeIsSelected('centre', (string) $this->standardCentre->id);
    }
}
