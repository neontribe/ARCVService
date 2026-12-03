<?php

namespace Tests\Unit\Services\VoucherEvaluator;

use App\Centre;
use App\Child;
use App\Evaluation;
use App\Family;
use App\Registration;
use App\Services\VoucherEvaluator\EvaluatorFactory;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Config;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScottishVoucherEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    // This has a | in the reason field because we want to carry the entity with it.
    public const NOTICE_TYPES = [
        'ChildIsAlmostOne' => ['reason' => 'Child|almost 1 year old'],
        'ScottishChildIsAlmostPrimarySchoolAge' => ['reason' => 'Child|almost primary school age (SCOTLAND)'],
        'ChildIsAlmostSecondarySchoolAge' => ['reason' => 'Child|almost secondary school age'],
        'ChildIsPrimarySchoolAge' => ['reason' => 'Child|primary school age (SCOTLAND)'],
        'ChildIsSecondarySchoolAge' => ['reason' => 'Child|secondary school age'],
        'FamilyHasUnverifiedChildren' => ['reason' => 'Family|has one or more children that you haven\'t checked ID for yet'],
        'ScottishChildCanDefer' => ['reason' => 'Child|able to defer (SCOTLAND)'],
    ];

    // This has a | in the reason field because we want to carry the entity with it.
    public const CREDIT_TYPES = [
        'ChildIsUnderOne' => ['reason' => 'Child|under 1 year old', 'value' => 6],
        'ScottishChildIsBetweenOneAndPrimarySchoolAge' => ['reason' => 'Child|between 1 and start of primary school age (SCOTLAND)', 'value' => 4],
        'ChildIsPrimarySchoolAge' => ['reason' => 'Child|primary school age', 'value' => 4],
        'FamilyIsPregnant' => ['reason' => 'Family|pregnant', 'value' => 4],
    ];

    // A fixed "now" for date-sensitive Scottish school start tests; see pinClockForScottishSchoolStart().
    private const PINNED_NOW = '2026-07-15 12:00:00';

    private array $rulesMods = [];

    private $family;
    private $pregnancy;
    private $isPrimarySchool;
    private $isOverPrimarySchool;
    private $underPrimarySchool;
    private $underOne;
    private $isSecondarySchoolAge;
    private $isAlmostOne;
    private $readyForSecondarySchool;

    protected function setUp(): void
    {
        parent::setUp();

        // Changes for "extended age".
        $this->rulesMods["credit-primary"] = [
            new Evaluation([
                "name" => "FamilyIsPregnant",
                "value" => 4,
                "purpose" => "credits",
                "entity" => "App\Family",
            ]),
            new Evaluation([
                "name" => "ScottishChildIsBetweenOneAndPrimarySchoolAge",
                "value" => 4,
                "purpose" => "credits",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "ChildIsBetweenOneAndPrimarySchoolAge",
                "value" => null,
                "purpose" => "credits",
                "entity" => "App\Child",
            ]),
            new Evaluation([
                "name" => "ScottishChildIsPrimarySchoolAge",
                "value" => "4",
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
                    "name" => "ScottishFamilyHasNoEligibleChildren",
                    "value" => 0,
                    "purpose" => "disqualifiers",
                    "entity" => "App\Family",
            ]),
            new Evaluation([
                    "name" => "FamilyHasNoEligibleChildren",
                    "value" => null,
                    "purpose" => "disqualifiers",
                    "entity" => "App\Family",
            ]),
            new Evaluation([
                    "name" => "ChildIsAlmostPrimarySchoolAge",
                    "value" => null,
                    "purpose" => "notices",
                    "entity" => "App\Child",
            ]),
            new Evaluation([
                    "name" => "ScottishChildIsAlmostPrimarySchoolAge",
                    "value" => 0,
                    "purpose" => "notices",
                    "entity" => "App\Child",
            ]),
            new Evaluation([
                    "name" => "ChildIsAlmostSecondarySchoolAge",
                    "value" => 0,
                    "purpose" => "notices",
                    "entity" => "App\Child",
            ]),
            new Evaluation([
                    "name" => "ScottishChildCanDefer",
                    "value" => 0,
                    "purpose" => "notices",
                    "entity" => "App\Child",
            ]),
            new Evaluation([
                    "name" => "ChildIsSecondarySchoolAge",
                    "value" => 0,
                    "purpose" => "disqualifiers",
                    "entity" => "App\Child",
            ]),
        ];

        // This one can be standalone; combine with others in test
        $this->rulesMods["notice-unverified-kids"] = [
            // Turn on notice
            new Evaluation([
                "name" => "FamilyHasUnverifiedChildren",
                "value" => 0,
                "purpose" => "notices",
                "entity" => "App\Family",
            ]),
        ];

        $this->family = factory(Family::class)->create();
        $this->pregnancy = factory(Child::class)->state('unbornChild')->make();
        $this->isPrimarySchool = factory(Child::class)->state('isPrimarySchoolAge')->make();
        $this->isOverPrimarySchool = factory(Child::class)->state('isSecondarySchoolAge')->make();
        $this->underPrimarySchool = factory(Child::class)->state('betweenOneAndPrimarySchoolAge')->make();
        $this->underOne = factory(Child::class)->state('underOne')->make();
        $this->isSecondarySchoolAge = factory(Child::class)->state('isSecondarySchoolAge')->make();
        $this->isAlmostOne = factory(Child::class)->state('almostOne')->make();
        $this->readyForSecondarySchool = factory(Child::class)->state('readyForSecondarySchool')->make();
        $this->canNotDefer = factory(Child::class)->state('canNotDefer')->make();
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
     * Without this, a "school starts next month" setup rolls into next year in December,
     * while the factory DOBs are based on the current year, so no notices are raised.
     */
    private function pinClockForScottishSchoolStart(): void
    {
        Carbon::setTestNow(Carbon::parse(self::PINNED_NOW));
        Config::set('arc.scottish_school_month', 8);
    }


    public function testItCreditsWhenAFamilyIsPregnant(): void
    {
        $this->family->children()->save($this->pregnancy);

        // Make standard evaluator
        $rulesMods = collect($this->rulesMods["credit-primary"]);
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->family);
        $credits = $evaluation["credits"];

        // There should be a credit reason of 'FamilyIsPregnant'
        $this->assertCount(1, $credits);
        $this->assertContains(self::CREDIT_TYPES['FamilyIsPregnant'], $credits);
    }


    public function testItDoesntCreditPrimarySchoolChildren(): void
    {
        // get rules mods
        $rulesMods = collect($this->rulesMods["credit-primary"]);

        // Make evaluator
        $evaluator = EvaluatorFactory::make($rulesMods);

        // Add the kids and check they saved
        $this->family->children()->saveMany([$this->isPrimarySchool, $this->isOverPrimarySchool]);
        $this->assertEquals(2, $this->family->children()->count());

        $evaluation = $evaluator->evaluate($this->family);
        // Check it can find eligible children (0 vouchers)
        // - because no under primary school-ers validate the primary school-ers.
        $this->assertFalse($evaluation->getEligibility());
        $this->assertEquals('0', $evaluation->getEntitlement());
    }


    public function testItCreditsQualifiedPrimarySchoolChildrenButNotUnqualifiedOnes(): void
    {
        $rulesMods = collect($this->rulesMods["credit-primary"]);
        // Make evaluator
        $evaluator = EvaluatorFactory::make($rulesMods);

        // Add a set of ineligible kids (no under primary school age qualifiers) and check they saved
        $this->family->children()->saveMany([$this->isPrimarySchool, $this->isOverPrimarySchool]);
        $this->assertEquals(2, $this->family->children()->count());

        // Run the evaluation
        $evaluation = $evaluator->evaluate($this->family);
        // Check it can't find any eligible children (0 vouchers)
        // - because no under primary school-ers validate the primary school-ers.
        $this->assertFalse($evaluation->getEligibility());
        $this->assertEquals('0', $evaluation->getEntitlement());

        // Re-save with a kid that will make the child at primary school age qualified
        $this->family->children()->saveMany([$this->underPrimarySchool, $this->isPrimarySchool, $this->isOverPrimarySchool]);
        $family = $this->family->fresh();

        // Check we've saved the children correctly
        $this->assertEquals(3, $family->children->count());

        // Re-evaluate, based on the new reality
        $evaluation = $evaluator->evaluate($family);

        // Check it passes
        $this->assertTrue($evaluation->getEligibility());
        // We have :
        // - one child between 1 and primary school age (4 vouchers)
        // - who enables one child at primary school age (4 vouchers)
        // - and one child who is overage (0 vouchers)

        $this->assertEquals('8', $evaluation->getEntitlement());
    }


    public function testItCreditsWhenAChildIsBetweenOneAndPrimarySchoolAge(): void
    {
        $rulesMods = collect($this->rulesMods["credit-primary"]);
        // Make evaluator
        $evaluator = EvaluatorFactory::make($rulesMods);
        $evaluation = $evaluator->evaluate($this->underPrimarySchool);
        $credits = $evaluation["credits"];

        // Check there's one, because child is not under one.
        $this->assertCount(1, $credits);

        // Check the correct credit type is applied.
        $this->assertContains(self::CREDIT_TYPES['ScottishChildIsBetweenOneAndPrimarySchoolAge'], $credits);
        $this->assertEquals(4, $evaluation->getEntitlement());
    }



    public function testItNoticesWhenAChildIsAlmostPrimarySchoolAge(): void
    {
        // Pin the clock to the month before school starts, so it's year-rollover safe.
        $this->pinClockForScottishSchoolStart();
        $readyForScottishPrimarySchool = factory(Child::class)->state('readyForScottishPrimarySchool')->make();

        $rulesMod = collect($this->rulesMods["credit-primary"]);
        $evaluator = EvaluatorFactory::make($rulesMod);
        $evaluation = $evaluator->evaluate($readyForScottishPrimarySchool);
        $notices = $evaluation["notices"];

        // Check there's one, because no other event is pending.
        $this->assertCount(1, $notices);

        // Check the correct credit type is applied.
        $this->assertNotContains(self::NOTICE_TYPES['ChildIsAlmostOne'], $notices);
        $this->assertContains(self::NOTICE_TYPES['ScottishChildIsAlmostPrimarySchoolAge'], $notices);
    }


    public function testItNoticesWhenAChildCanDefer(): void
    {
        // Pin the clock to the month before school starts, so it's year-rollover safe.
        $this->pinClockForScottishSchoolStart();
        $canDefer = factory(Child::class)->state('canDefer')->make();

        $rulesMod = collect($this->rulesMods["credit-primary"]);
        $evaluator = EvaluatorFactory::make($rulesMod);
        $evaluation = $evaluator->evaluate($canDefer);
        $notices = $evaluation["notices"];

        // Check there's one
        $this->assertCount(2, $notices);

        // Check the correct credit type is applied.
        $this->assertNotContains(self::NOTICE_TYPES['ChildIsAlmostOne'], $notices);
        $this->assertContains(self::NOTICE_TYPES['ScottishChildCanDefer'], $notices);
        $this->assertContains(self::NOTICE_TYPES['ScottishChildIsAlmostPrimarySchoolAge'], $notices);
    }
}
