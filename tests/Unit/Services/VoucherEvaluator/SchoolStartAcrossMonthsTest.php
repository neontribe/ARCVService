<?php

namespace Tests\Unit\Services\VoucherEvaluator;

use App\Child;
use App\Evaluation;
use App\Services\VoucherEvaluator\EvaluatorFactory;
use App\Specifications\IsScottishDeferralEligible;
use Carbon\Carbon;
use Config;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Runs the school start notices with the clock pinned to every month of the year,
 * so year-rollover bugs (e.g. December -> January) show up whenever CI runs.
 */
class SchoolStartAcrossMonthsTest extends TestCase
{
    use RefreshDatabase;

    // This has a | in the reason field because we want to carry the entity with it.
    public const NOTICE_TYPES = [
        'ChildIsAlmostPrimarySchoolAge' => ['reason' => 'Child|almost primary school age'],
        'ChildIsAlmostSecondarySchoolAge' => ['reason' => 'Child|almost secondary school age'],
        'ScottishChildIsAlmostPrimarySchoolAge' => ['reason' => 'Child|almost primary school age (SCOTLAND)'],
        'ScottishChildCanDefer' => ['reason' => 'Child|able to defer (SCOTLAND)'],
    ];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function months(): array
    {
        $months = [];
        foreach (range(1, 12) as $month) {
            $months[Carbon::create(2026, $month, 1)->format('F')] = [$month];
        }
        return $months;
    }

    /**
     * Pins "now" to the middle of the given month in 2026.
     */
    private function pinClockTo(int $month): void
    {
        Carbon::setTestNow(Carbon::create(2026, $month, 15, 12));
    }

    /**
     * The month after "now", wrapping December to January.
     */
    private function nextMonth(): int
    {
        return Carbon::now()->addMonthsNoOverflow(1)->month;
    }

    private function scottishRulesMods(): array
    {
        return [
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
                "name" => "ScottishChildCanDefer",
                "value" => 0,
                "purpose" => "notices",
                "entity" => "App\Child",
            ]),
        ];
    }

    #[DataProvider('months')]
    public function testItNoticesAChildIsAlmostPrimarySchoolAgeInEveryMonth(int $month): void
    {
        $this->pinClockTo($month);
        Config::set('arc.school_month', $this->nextMonth());
        $child = factory(Child::class)->state('readyForPrimarySchool')->make();

        $notices = EvaluatorFactory::make()->evaluate($child)["notices"];

        $this->assertContains(self::NOTICE_TYPES['ChildIsAlmostPrimarySchoolAge'], $notices);
    }

    #[DataProvider('months')]
    public function testItNoticesAChildIsAlmostSecondarySchoolAgeInEveryMonth(int $month): void
    {
        $this->pinClockTo($month);
        Config::set('arc.school_month', $this->nextMonth());
        $child = factory(Child::class)->state('readyForSecondarySchool')->make();

        $rulesMods = collect([
            new Evaluation([
                "name" => "ChildIsAlmostSecondarySchoolAge",
                "value" => 0,
                "purpose" => "notices",
                "entity" => "App\Child",
            ]),
        ]);
        $notices = EvaluatorFactory::make($rulesMods)->evaluate($child)["notices"];

        $this->assertContains(self::NOTICE_TYPES['ChildIsAlmostSecondarySchoolAge'], $notices);
    }

    #[DataProvider('months')]
    public function testItNoticesAScottishChildCanDeferWhenSchoolStartsNextMonth(int $month): void
    {
        // A January-born child is deferrable for any school month, so this covers the December -> January case.
        $this->pinClockTo($month);
        Config::set('arc.scottish_school_month', $this->nextMonth());
        $child = factory(Child::class)->state('canDefer')->make();

        $notices = EvaluatorFactory::make(collect($this->scottishRulesMods()))->evaluate($child)["notices"];

        $this->assertContains(self::NOTICE_TYPES['ScottishChildIsAlmostPrimarySchoolAge'], $notices);
        $this->assertContains(self::NOTICE_TYPES['ScottishChildCanDefer'], $notices);
    }

    #[DataProvider('months')]
    public function testScottishNoticesFollowAnAugustSchoolStartInEveryMonth(int $month): void
    {
        $this->pinClockTo($month);
        Config::set('arc.scottish_school_month', 8);
        // "Almost" means school starts this month or next.
        $expectAlmost = in_array($month, [7, 8], true);

        $canDefer = factory(Child::class)->state('canDefer')->make();
        $canNotDefer = factory(Child::class)->state('canNotDefer')->make();
        $readyForSchool = factory(Child::class)->state('readyForScottishPrimarySchool')->make();

        // The factory children are built against the next school start, whatever the month.
        $deferralEligible = new IsScottishDeferralEligible();
        $this->assertTrue($deferralEligible->isSatisfiedBy($canDefer));
        $this->assertFalse($deferralEligible->isSatisfiedBy($canNotDefer));
        $this->assertFalse($deferralEligible->isSatisfiedBy($readyForSchool));

        $evaluator = EvaluatorFactory::make(collect($this->scottishRulesMods()));
        $almost = self::NOTICE_TYPES['ScottishChildIsAlmostPrimarySchoolAge'];
        $defer = self::NOTICE_TYPES['ScottishChildCanDefer'];

        $notices = $evaluator->evaluate($canDefer)["notices"];
        $this->assertSame($expectAlmost, in_array($almost, $notices));
        $this->assertSame($expectAlmost, in_array($defer, $notices));

        foreach ([$canNotDefer, $readyForSchool] as $child) {
            $notices = $evaluator->evaluate($child)["notices"];
            $this->assertSame($expectAlmost, in_array($almost, $notices));
            $this->assertNotContains($defer, $notices);
        }
    }
}
