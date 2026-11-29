<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\TestCase;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Services\ActivityFundsService;
use PHPUnit\Framework\Attributes\Test;

final class ActivityFundsServiceTest extends TestCase
{
    #[Test]
    public function test_sums_activity_budgets_payments_and_cash_balance(): void
    {
        $breakfast = Activity::factory()->create([
            'name' => 'Breakfast',
            'budget_amount' => 50000,
            'scheduled_at' => '2026-12-01',
        ]);
        $lunch = Activity::factory()->create([
            'name' => 'Lunch',
            'budget_amount' => 30000,
        ]);

        ActivityExpense::factory()->for($breakfast)->create(['amount' => '20000.00']);
        ActivityExpense::factory()->for($lunch)->create(['amount' => '35000.00']);

        $summary = app(ActivityFundsService::class)->summary(90000.0);

        $this->assertSame(2, $summary['totals']['activities']);
        $this->assertSame(80000.0, $summary['totals']['allocated']);
        $this->assertSame(55000.0, $summary['totals']['paidToActivities']);
        $this->assertSame(25000.0, $summary['totals']['unspentBudget']);
        $this->assertSame(35000.0, $summary['totals']['cashBalance']);
        $this->assertSame(['Breakfast', 'Lunch'], $summary['activities']->pluck('name')->all());
        $this->assertSame(20000.0, $summary['activities']->firstWhere('name', 'Breakfast')->paidAmount());
    }

    #[Test]
    public function test_excludes_the_refund_reserve_from_the_cash_balance(): void
    {
        $activity = Activity::factory()->create(['budget_amount' => 10000]);
        ActivityExpense::factory()->for($activity)->create(['amount' => '2000.00']);

        $summary = app(ActivityFundsService::class)->summary(90000.0, 10000.0);

        $this->assertSame(78000.0, $summary['totals']['cashBalance']);
    }

    #[Test]
    public function test_reports_negative_budget_and_cash_balances(): void
    {
        $activity = Activity::factory()->create(['budget_amount' => 10000]);

        ActivityExpense::factory()->for($activity)->create(['amount' => '15000.00']);

        $summary = app(ActivityFundsService::class)->summary(5000.0);

        $this->assertSame(-5000.0, $summary['totals']['unspentBudget']);
        $this->assertSame(-10000.0, $summary['totals']['cashBalance']);
        $this->assertTrue($summary['activities']->first()->isOverBudget());
    }

    #[Test]
    public function test_returns_zero_activity_totals_when_no_activities_exist(): void
    {
        $summary = app(ActivityFundsService::class)->summary(4000.0);

        $this->assertSame(0, $summary['totals']['activities']);
        $this->assertSame(0.0, $summary['totals']['allocated']);
        $this->assertSame(0.0, $summary['totals']['paidToActivities']);
        $this->assertSame(0.0, $summary['totals']['unspentBudget']);
        $this->assertSame(4000.0, $summary['totals']['cashBalance']);
        $this->assertTrue($summary['activities']->isEmpty());
    }
}
