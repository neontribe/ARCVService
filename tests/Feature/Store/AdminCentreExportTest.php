<?php

namespace Tests\Feature\Store;

use App\Centre;
use App\CentreUser;
use App\Registration;
use App\Sponsor;
use Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\StoreTestCase;
use URL;

class AdminCentreExportTest extends StoreTestCase
{
    use RefreshDatabase;

    private Centre $adminCentre;
    private Centre $standardCentre;
    private Centre $spCentre;
    private Centre $otherSpCentre;
    private CentreUser $admin;
    private CentreUser $nonDownloaderAdmin;
    private CentreUser $downloader;
    private Collection $standardRegistrations;
    private Collection $spRegistrations;
    private Collection $otherSpRegistrations;

    public function setUp(): void
    {
        parent::setUp();

        $standardSponsor = factory(Sponsor::class)->create(['programme' => 0]);
        $spSponsor = factory(Sponsor::class)->create(['programme' => 1]);
        $otherSpSponsor = factory(Sponsor::class)->create(['programme' => 1]);

        $this->adminCentre = factory(Centre::class)->create(['sponsor_id' => $standardSponsor->id]);
        $this->standardCentre = factory(Centre::class)->create(['sponsor_id' => $standardSponsor->id]);
        $this->spCentre = factory(Centre::class)->create(['sponsor_id' => $spSponsor->id]);
        $this->otherSpCentre = factory(Centre::class)->create(['sponsor_id' => $otherSpSponsor->id]);

        config(['arc.admin_centre_id' => $this->adminCentre->id]);

        $this->admin = factory(CentreUser::class)->state('FMUser')->create();
        $this->admin->centres()->attach($this->adminCentre->id, ['homeCentre' => true]);

        $this->nonDownloaderAdmin = factory(CentreUser::class)->state('FMUser')->create(['downloader' => false]);
        $this->nonDownloaderAdmin->centres()->attach($this->adminCentre->id, ['homeCentre' => true]);

        $this->downloader = factory(CentreUser::class)->state('withDownloader')->create();
        $this->downloader->centres()->attach($this->standardCentre->id, ['homeCentre' => true]);

        $this->standardRegistrations = factory(Registration::class, 2)->create([
            'centre_id' => $this->standardCentre->id,
        ]);
        $this->spRegistrations = $this->makeSpRegistrations($this->spCentre, 3);
        $this->otherSpRegistrations = $this->makeSpRegistrations($this->otherSpCentre, 2);
    }

    private function makeSpRegistrations(Centre $centre, int $count): Collection
    {
        $registrations = factory(Registration::class, $count)->create(['centre_id' => $centre->id]);
        foreach ($registrations as $registration) {
            $child = $registration->family->children->first();
            if ($child) {
                $child->is_pri_carer = 1;
                $child->save();
            }
        }
        return $registrations;
    }

    /**
     * Parse the last response as a CSV of [headers, lines].
     */
    private function csv(): array
    {
        $data = array_filter(explode(PHP_EOL, $this->response->getContent()));
        $headers = str_getcsv(array_shift($data));
        $lines = array_map(
            static fn ($line) => array_combine($headers, str_getcsv($line)),
            $data
        );
        return [$headers, array_values($lines)];
    }

    public function testDashboardShowsExportLinksForAdminDownloader(): void
    {
        $this->actingAs($this->admin, 'store')
            ->visit(URL::route('store.dashboard'))
            ->see(URL::route('store.centres.registrations.summary'))
            ->see(URL::route('store.centres.registrations.summary', ['programme' => 1]))
            ->see(URL::route('store.centre.registrations.summary', ['centre' => $this->adminCentre->id]));
    }

    public function testDashboardHidesExportLinksForNonDownloaderAdmin(): void
    {
        $this->actingAs($this->nonDownloaderAdmin, 'store')
            ->visit(URL::route('store.dashboard'))
            ->dontSee('export-all-registrations')
            ->dontSee('export-all-sp-registrations')
            ->dontSee('export-centre-registrations')
            // MVL stays on the export policy
            ->see(URL::route('store.vouchers.mvl.export'));
    }

    public function testDashboardShowsOnlyCentreLinkForPlainDownloader(): void
    {
        $this->actingAs($this->downloader, 'store')
            ->visit(URL::route('store.dashboard'))
            ->dontSee('export-all-registrations')
            ->dontSee('export-all-sp-registrations')
            ->see(URL::route('store.centre.registrations.summary', ['centre' => $this->standardCentre->id]));
    }

    public function testAdminDownloaderCanExportSocialPrescribingProgramme(): void
    {
        $this->actingAs($this->admin, 'store')
            ->get(URL::route('store.centres.registrations.summary', ['programme' => 1]))
            ->seeStatusCode(200);

        [$headers, $lines] = $this->csv();

        $this->assertContains('Main Participant', $headers);
        $this->assertNotContains('Primary Carer', $headers);
        // all columns
        $this->assertContains('Active', $headers);
        $this->assertCount($this->spRegistrations->count() + $this->otherSpRegistrations->count(), $lines);
        $this->assertEqualsCanonicalizing(
            [$this->spCentre->name, $this->otherSpCentre->name],
            array_values(array_unique(array_column($lines, 'Centre')))
        );
    }

    public function testAdminDownloaderCanExportStandardProgramme(): void
    {
        $this->actingAs($this->admin, 'store')
            ->get(URL::route('store.centres.registrations.summary', ['programme' => 0]))
            ->seeStatusCode(200);

        [$headers, $lines] = $this->csv();

        $this->assertContains('Primary Carer', $headers);
        $this->assertCount($this->standardRegistrations->count(), $lines);
        $this->assertSame([$this->standardCentre->name], array_values(array_unique(array_column($lines, 'Centre'))));
    }

    public function testUnknownProgrammeIsNotFound(): void
    {
        $this->actingAs($this->admin, 'store')
            ->get(URL::route('store.centres.registrations.summary', ['programme' => 9]))
            ->seeStatusCode(404);

        $this->actingAs($this->admin, 'store')
            ->get(URL::route('store.centres.registrations.summary', ['programme' => 'abc']))
            ->seeStatusCode(404);
    }

    public function testNonDownloaderAdminCannotExportProgramme(): void
    {
        $this->actingAs($this->nonDownloaderAdmin, 'store')
            ->get(URL::route('store.centres.registrations.summary', ['programme' => 1]))
            ->seeStatusCode(403);
    }

    public function testAdminCentreExportContainsOnlyThatSpCentre(): void
    {
        $this->actingAs($this->admin, 'store')
            ->get(URL::route('store.centre.registrations.summary', ['centre' => $this->spCentre->id]))
            ->seeStatusCode(200);

        [$headers, $lines] = $this->csv();

        $this->assertContains('Main Participant', $headers);
        $this->assertCount($this->spRegistrations->count(), $lines);
        $this->assertSame([$this->spCentre->name], array_values(array_unique(array_column($lines, 'Centre'))));
    }

    public function testCentreExportIsForbiddenForANonRelevantCentre(): void
    {
        $this->actingAs($this->downloader, 'store')
            ->get(URL::route('store.centre.registrations.summary', ['centre' => $this->spCentre->id]))
            ->seeStatusCode(403);

        Auth::logout();

        // A downloader exporting their own centre gets the restricted columns
        $this->actingAs($this->downloader, 'store')
            ->get(URL::route('store.centre.registrations.summary', ['centre' => $this->standardCentre->id]))
            ->seeStatusCode(200);

        [$headers, $lines] = $this->csv();
        $this->assertNotContains('Active', $headers);
        $this->assertCount($this->standardRegistrations->count(), $lines);
    }
}
