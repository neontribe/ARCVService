<?php

namespace Tests\Unit\Models;

use App\Centre;
use App\CentreUser;
use App\Note;
use App\Sponsor;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CentreUserModelTest extends TestCase
{
    use RefreshDatabase;

    protected $centreUser;
    protected $notes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->centreUser = factory(CentreUser::class)->create()->fresh();
        $this->notes = factory(Note::class, 2)->create(['user_id' => $this->centreUser->id]);
    }


    public function testCentreUserHasExpectedAttributes(): void
    {
        $cu = $this->centreUser;
        $this->assertNotNull($cu->name);
        $this->assertNotNull($cu->email);
        $this->assertContains($cu->role, ['centre_user', 'foodmatters_user']);
        // Default false
        $this->assertFalse($cu->downloader);
    }


    public function testCentreUserCanHaveNotes(): void
    {
        $this->assertCount(2, $this->centreUser->notes);
    }

    /** */
    public function testCentreUserCanHaveDownloadTrue(): void
    {
        // Standard CU
        $cu = $this->centreUser;
        $this->assertFalse($cu->downloader);

        // Change their settings
        $cu->downloader = true;
        $cu->fresh();
        $this->assertTrue($cu->downloader);

        $cu = factory(CentreUser::class)->state('withDownloader')->create()->fresh();
        $this->assertTrue($cu->downloader);
    }


    public function testCentreUserCanHaveAHomeCentre(): void
    {
        $cu = $this->centreUser;
        // Has no centres;
        $this->assertEmpty($cu->centres);
        $this->assertNull($cu->homeCentre);

        // Make one, set it to Home
        $centre = factory(Centre::class)->create();
        $cu->centres()->attach($centre->id, ['homeCentre' => true]);

        // There is one
        $this->assertSame(1, $cu->centres()->count());
        // It is the homeCentre
        $this->assertSame($centre->id, $cu->homeCentre->id);
    }


    public function testCentreUserCanHaveAlternativeCentres(): void
    {
        $cu = $this->centreUser;
        // Has no centres;
        $this->assertEmpty($cu->centres);

        // Make some
        $centres = factory(Centre::class, 4)->create();
        $cu->centres()->attach($centres->pluck('id')->all());

        // There is 4
        $this->assertSame(4, $cu->centres()->count());

        // But We have no homeCentre
        $this->assertEmpty($cu->homeCentre);
    }

    // -----------------------------------------------------------------------
    // Retirable — CentreUser-specific tests
    //
    // These tests cover the concrete PII replacement values declared in
    // CentreUser::retirableFields() and the survival of CentreUser's own
    // relations after retirement. Generic trait behaviour (idempotency,
    // soft-delete, scopes, boot guard) is covered in RetirableTest.
    // -----------------------------------------------------------------------

    public function testCentreUserIsNotRetiredByDefault(): void
    {
        $this->assertFalse($this->centreUser->isRetired());
        $this->assertNull($this->centreUser->retired_at);
    }

    public function testRetiredCentreUserHasNameCleared(): void
    {
        $cu = factory(CentreUser::class)->state('retired')->create()->fresh();

        $this->assertSame('[User Retired]', $cu->name);
    }

    public function testRetiredCentreUserHasEmailReplacedWithSafeRetiredPlaceholder(): void
    {
        $originalEmail = $this->centreUser->email; // capture before retire() mutates the instance

        $this->centreUser->delete();
        $this->centreUser->retire();

        $email = CentreUser::withTrashed()->find($this->centreUser->id)->email;

        // Confirm format matches CentreUser::retirableFields() convention.
        $this->assertStringStartsWith('retired_', $email);
        $this->assertStringEndsWith('@retired.invalid', $email);

        // Confirm the original email is gone.
        $this->assertNotSame($originalEmail, $email);
    }

    public function testRetiredCentreUserHasPasswordReplacedWithANewHash(): void
    {
        $originalPassword = $this->centreUser->password; // capture before retire() mutates the instance

        $this->centreUser->delete();
        $this->centreUser->retire();

        $replacedPassword = CentreUser::withTrashed()->find($this->centreUser->id)->password;

        $this->assertTrue(Hash::isHashed($replacedPassword));
        $this->assertNotSame($originalPassword, $replacedPassword);
    }

    public function testRetiredCentreUserHasRememberTokenCleared(): void
    {
        $cu = factory(CentreUser::class)->state('retired')->create()->fresh();

        $this->assertNull($cu->remember_token);
    }

    public function testRetiredCentreUserRetainsNoteRelations(): void
    {
        // Notes exist before retirement.
        $notesCount = count($this->centreUser->notes);
        $this->assertCount($notesCount, $this->centreUser->notes);

        $this->centreUser->delete();
        $this->centreUser->retire();

        // Notes are still associated via FK after retirement.
        $fresh = CentreUser::withTrashed()->find($this->centreUser->id);
        $this->assertCount($notesCount, $fresh->notes);
    }

    public function testRetiredCentreUserRetainsCentreRelations(): void
    {
        $centre = factory(Centre::class)->create();
        $this->centreUser->centres()->attach($centre->id, ['homeCentre' => true]);

        $this->centreUser->delete();
        $this->centreUser->retire();

        $fresh = CentreUser::withTrashed()->find($this->centreUser->id);
        $this->assertSame(1, $fresh->centres()->count());
    }

    public function testRetiredCentreUserCannotBeRestored(): void
    {
        $cu = factory(CentreUser::class)->state('retired')->create()->fresh();

        $this->expectException(DomainException::class);

        CentreUser::withTrashed()->find($cu->id)->restore();
    }

    // -----------------------------------------------------------------------
    // Admin centre users
    // -----------------------------------------------------------------------

    /**
     * Builds an admin centre plus Standard and SP centres.
     */
    private function makeProgrammeCentres(): array
    {
        $standardSponsor = factory(Sponsor::class)->create(['programme' => 0]);
        $spSponsor = factory(Sponsor::class)->create(['programme' => 1]);

        $adminCentre = factory(Centre::class)->create(['name' => 'Admin', 'sponsor_id' => $standardSponsor->id]);
        $standard = factory(Centre::class, 2)->create(['sponsor_id' => $standardSponsor->id]);
        $sp = factory(Centre::class, 2)->create(['sponsor_id' => $spSponsor->id]);

        config(['arc.admin_centre_id' => $adminCentre->id]);

        return [$adminCentre, $standard, $sp];
    }

    private function makeUserHomedAt(Centre $centre, string $state = ''): CentreUser
    {
        $builder = factory(CentreUser::class);
        if ($state !== '') {
            $builder = $builder->state($state);
        }
        $user = $builder->create();
        $user->centres()->attach($centre->id, ['homeCentre' => true]);
        return $user->fresh();
    }

    public function testIsAdminCentreUser(): void
    {
        [$adminCentre, $standard] = $this->makeProgrammeCentres();

        $this->assertTrue($this->makeUserHomedAt($adminCentre, 'FMUser')->isAdminCentreUser());
        $this->assertTrue($this->makeUserHomedAt($adminCentre)->isAdminCentreUser());
        $this->assertFalse($this->makeUserHomedAt($standard[0], 'FMUser')->isAdminCentreUser());
        // no home centre at all
        $this->assertFalse($this->centreUser->isAdminCentreUser());
    }

    public function testIsAdminCentreUserWhenAdminCentreIdIsZero(): void
    {
        $centre = factory(Centre::class)->create(['name' => 'ARC Admin']);
        DB::table('centres')->where('id', $centre->id)->update(['id' => 0]);
        config(['arc.admin_centre_id' => 0]);

        $user = factory(CentreUser::class)->state('FMUser')->create();
        $user->centres()->attach(0, ['homeCentre' => true]);
        $user = $user->fresh();

        $this->assertSame(0, $user->homeCentre->id);
        $this->assertTrue($user->isAdminCentreUser());
    }

    public function testAdminRelevantCentresSpanAllProgrammes(): void
    {
        [$adminCentre, $standard, $sp] = $this->makeProgrammeCentres();
        $admin = $this->makeUserHomedAt($adminCentre, 'FMUser');

        $all = $admin->relevantCentres()->pluck('id');
        $this->assertCount(5, $all);
        foreach ($sp->merge($standard) as $centre) {
            $this->assertTrue($admin->isRelevantCentre($centre));
        }

        $this->assertEqualsCanonicalizing($sp->pluck('id')->all(), $admin->relevantCentres(1)->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            $standard->pluck('id')->push($adminCentre->id)->all(),
            $admin->relevantCentres(0)->pluck('id')->all()
        );
    }

    public function testNonAdminFoodmattersUserOnlySeesStandardCentres(): void
    {
        [, $standard, $sp] = $this->makeProgrammeCentres();
        $fm = $this->makeUserHomedAt($standard[0], 'FMUser');

        $this->assertCount(3, $fm->relevantCentres());
        $this->assertTrue($fm->isRelevantCentre($standard[1]));
        $this->assertFalse($fm->isRelevantCentre($sp[0]));
        $this->assertEqualsCanonicalizing($sp->pluck('id')->all(), $fm->relevantCentres(1)->pluck('id')->all());
    }

    public function testSwitchableCentresByProgrammeGroupsAndSorts(): void
    {
        $standardSponsor = factory(Sponsor::class)->create(['programme' => 0]);
        $spSponsor = factory(Sponsor::class)->create(['programme' => 1]);
        // create SP first, to check the keys are sorted
        factory(Centre::class)->create(['name' => 'zeta SP', 'sponsor_id' => $spSponsor->id]);
        factory(Centre::class)->create(['name' => 'Alpha SP', 'sponsor_id' => $spSponsor->id]);
        $adminCentre = factory(Centre::class)->create(['name' => 'Middle', 'sponsor_id' => $standardSponsor->id]);
        factory(Centre::class)->create(['name' => 'beta', 'sponsor_id' => $standardSponsor->id]);
        factory(Centre::class)->create(['name' => 'Zulu', 'sponsor_id' => $standardSponsor->id]);
        config(['arc.admin_centre_id' => $adminCentre->id]);

        $grouped = $this->makeUserHomedAt($adminCentre, 'FMUser')->switchableCentresByProgramme();

        $this->assertSame([0, 1], $grouped->keys()->all());
        $this->assertSame(['beta', 'Middle', 'Zulu'], $grouped[0]->pluck('name')->all());
        $this->assertSame(['Alpha SP', 'zeta SP'], $grouped[1]->pluck('name')->all());
    }

    public function testSwitchableCentresForNormalUserAreAssignedCentres(): void
    {
        [, $standard] = $this->makeProgrammeCentres();
        $user = $this->makeUserHomedAt($standard[0]);
        $user->centres()->attach($standard[1]->id, ['homeCentre' => false]);

        $grouped = $user->switchableCentresByProgramme();

        $this->assertSame([0], $grouped->keys()->all());
        $this->assertEqualsCanonicalizing($standard->pluck('id')->all(), $grouped[0]->pluck('id')->all());
    }

    public function testAdminCanUseAnyCentreAsCurrentCentre(): void
    {
        [$adminCentre, , $sp] = $this->makeProgrammeCentres();
        $admin = $this->makeUserHomedAt($adminCentre, 'FMUser');

        session(['CentreUserCurrentCentreId' => $sp[0]->id]);

        $this->assertSame($sp[0]->id, $admin->centre->id);
    }

    public function testNormalUserCannotUseUnassignedCentreAsCurrentCentre(): void
    {
        [, $standard, $sp] = $this->makeProgrammeCentres();
        $user = $this->makeUserHomedAt($standard[0], 'FMUser');

        session(['CentreUserCurrentCentreId' => $sp[0]->id]);

        // falls back to the home centre
        $this->assertSame($standard[0]->id, $user->centre->id);
    }
}
