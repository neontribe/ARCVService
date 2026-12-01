<?php

namespace Tests\Unit\Services\VoucherEvaluator;

use App\Centre;
use App\Child;
use App\Evaluation;
use App\Family;
use App\Sponsor;
use App\Services\VoucherEvaluator\EvaluatorFactory;
use Carbon\Carbon;
use Config;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SPVoucherEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    public const CREDIT_TYPES = [
        'HouseholdExists' => ['reason' => 'Family|exists', 'value' => 10],
        'HouseholdMember' => ['reason' => 'Child|member of the household', 'value' => 7],
        'DeductFromCarer' => ['reason' => 'Family|', 'value' => -7],
    ];

    public const NOTICE_TYPES = [
        'ChildIsAlmostPrimarySchoolAge' => ['reason' => 'Child|almost primary school age'],
    ];

    // A fixed "now" for date-sensitive school start tests; see pinClockForSchoolStart().
    private const PINNED_NOW = '2026-07-15 12:00:00';

    private $rulesMods = [];

    private $family;
    private $underOne;
    private $isAlmostOne;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rulesMods["credit-sp"] = [
            new Evaluation([
                "name" => "FamilyIsPregnant",
                "value" => null,
                "purpose" => "credits",
                "entity" => "App\Family",
            ]),
            new Evaluation([
                "name" => "ChildIsBetweenOneAndPrimarySchoolAge",
                "value" => null,
                "purpose" => "credits",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "ChildIsUnderOne",
                "value" => null,
                "purpose" => "credits",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "ChildIsPrimarySchoolAge",
                "value" => null,
                "purpose" => "disqualifiers",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "DeductFromCarer",
                "value" => -7,
                "purpose" => "credits",
                "entity" => "App\Family",
            ]),
            new Evaluation([
                "name" => "HouseholdMember",
                "value" => 7,
                "purpose" => "credits",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "HouseholdExists",
                "value" => 10,
                "purpose" => "credits",
                "entity" => "App\Family",
            ]),
            new Evaluation([
                "name" => "ChildIsAlmostPrimarySchoolAge",
                "value" => null,
                "purpose" => "notices",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "ChildIsAlmostOne",
                "value" => null,
                "purpose" => "notices",
                "entity" => "App\Child",
            ]),
        ];

        $this->sponsor = factory(Sponsor::class)->create([
            'programme' => 1
        ]);
        $this->centre = factory(Centre::class)->create([
            'sponsor_id' => $this->sponsor->id
        ]);
        $this->family = factory(Family::class)->create([
            'initial_centre_id' => $this->centre->id
        ]);

        // Add a 'child' to represent the first carer
        $this->carer = factory(Child::class)->create([
            'dob' => '2000-01-01',
            'family_id' => $this->family->id,
            'born' => 1
        ]);
        $this->isPrimarySchool = factory(Child::class)->state('isPrimarySchoolAge')->make();
        $this->underOne = factory(Child::class)->state('underOne')->make();
        $this->isAlmostOne = factory(Child::class)->state('almostOne')->make();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Pins "now" to a month before an August school start.
     *
     * Must be called before building the child and the evaluator, as both read the clock.
     */
    private function pinClockForSchoolStart(): void
    {
        Carbon::setTestNow(Carbon::parse(self::PINNED_NOW));
        Config::set('arc.school_month', 8);
    }


    public function testItCreditsWhenAHouseholdExists(): void
    {
        $rulesMods = collect($this->rulesMods["credit-sp"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->family);
        $credits = $evaluation["credits"];
        $this->assertCount(2, $credits);
        $this->assertContains(self::CREDIT_TYPES['HouseholdExists'], $credits);
        $this->assertEquals('10', $evaluation->getEntitlement());
    }


    public function testItCreditsWhenAHouseholdMemberExists(): void
    {
        $this->family->children()->save($this->isPrimarySchool);
        $rulesMods = collect($this->rulesMods["credit-sp"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->family);
        $this->assertEquals(2, $this->family->children()->count());
        $this->assertEquals('17', $evaluation->getEntitlement());
    }


    public function testItCreditsWhenMultipleHouseholdMembersExist(): void
    {
        $this->family->children()->saveMany([$this->isPrimarySchool, $this->underOne]);
        $rulesMods = collect($this->rulesMods["credit-sp"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->family);
        $this->assertEquals('24', $evaluation->getEntitlement());
    }


    public function testSocialPrescriptionUsersDontSeeNoticesForPrimary(): void
    {
        // Pin the clock to the month before school starts, so the child really is almost primary school age.
        $this->pinClockForSchoolStart();
        $readyForPrimarySchool = factory(Child::class)->state('readyForPrimarySchool')->make();

        // Control: the standard rules do notice this child.
        $evaluation = EvaluatorFactory::make()->evaluate($readyForPrimarySchool);
        $this->assertContains(self::NOTICE_TYPES['ChildIsAlmostPrimarySchoolAge'], $evaluation["notices"]);

        // The SP rules don't.
        $rulesMods = collect($this->rulesMods["credit-sp"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($readyForPrimarySchool);
        $notices = $evaluation["notices"];
        $this->assertCount(0, $notices);
    }


    public function testSocialPrescriptionUsersDontSeeNoticesForChildIsAlmostOne(): void
    {
        $this->family->children()->save($this->isAlmostOne);
        $rulesMods = collect($this->rulesMods["credit-sp"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->family);
        $notices = $evaluation["notices"];
        $this->assertCount(0, $notices);
    }
}
