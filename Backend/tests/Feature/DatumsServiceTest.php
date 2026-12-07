<?php

namespace Tests\Feature;

use App\Models\Datums;
use App\Services\DatumsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class DatumsServiceTest extends TestCase
{
    use RefreshDatabase;

    private DatumsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(DatumsService::class);
    }

    public function test_it_generates_all_weeks_covering_a_school_year(): void
    {
        $result = $this->service->generateSchoolYear(2025);

        $this->assertSame(39, $result['created']);
        $this->assertSame(0, $result['skipped']);
        $this->assertDatabaseCount('datums', 39);

        $weeks = Datums::orderBy('PirmaisDatums')->get();

        $this->assertSame('2025-09-01', Carbon::parse($weeks->first()->PirmaisDatums)->toDateString());
        $this->assertSame('2025-09-05', Carbon::parse($weeks->first()->PedejaisDatums)->toDateString());
        $this->assertSame('2026-05-25', Carbon::parse($weeks->last()->PirmaisDatums)->toDateString());
        $this->assertSame('2026-05-29', Carbon::parse($weeks->last()->PedejaisDatums)->toDateString());

        $weeks->each(function (Datums $week): void {
            $monday = Carbon::parse($week->PirmaisDatums);

            $this->assertTrue($monday->isMonday(), "{$week->PirmaisDatums} nav pirmdiena.");
            $this->assertSame(
                $monday->copy()->addDays(4)->toDateString(),
                Carbon::parse($week->PedejaisDatums)->toDateString()
            );
            $this->assertTrue(Carbon::parse($week->PedejaisDatums)->isFriday());
        });
    }

    public function test_running_the_generator_twice_does_not_create_duplicates(): void
    {
        $firstRun = $this->service->generateSchoolYear(2025);
        $secondRun = $this->service->generateSchoolYear(2025);

        $this->assertSame(39, $firstRun['created']);
        $this->assertSame(0, $secondRun['created']);
        $this->assertSame(39, $secondRun['skipped']);
        $this->assertDatabaseCount('datums', 39);
    }

    public function test_an_existing_week_is_not_overwritten(): void
    {
        Datums::create([
            'PirmaisDatums' => '2025-09-01',
            'PedejaisDatums' => '2025-09-06',
        ]);

        $result = $this->service->generateSchoolYear(2025);

        $this->assertSame(38, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertDatabaseCount('datums', 39);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2025-09-01',
            'PedejaisDatums' => '2025-09-06',
        ]);
    }

    public function test_it_includes_the_week_that_contains_the_end_date(): void
    {
        $result = $this->service->generateBetween(
            Carbon::parse('2025-09-01'),
            Carbon::parse('2025-09-30')
        );

        // The week of 29 September–3 October contains 30 September.
        $this->assertSame(5, $result['created']);
        $this->assertDatabaseCount('datums', 5);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2025-09-29',
            'PedejaisDatums' => '2025-10-03',
        ]);
    }

    public function test_it_starts_on_the_first_monday_when_the_start_is_a_weekend(): void
    {
        // 1 September 2024 is a Sunday, so the preceding week has no weekdays
        // left and must not be created.
        $result = $this->service->generateBetween(
            Carbon::parse('2024-09-01'),
            Carbon::parse('2024-09-30')
        );

        $this->assertSame(5, $result['created']);
        $this->assertDatabaseMissing('datums', [
            'PirmaisDatums' => '2024-08-26',
        ]);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2024-09-02',
            'PedejaisDatums' => '2024-09-06',
        ]);
    }

    public function test_it_includes_the_week_that_contains_a_midweek_start(): void
    {
        // 1 September 2026 is a Tuesday.
        $this->service->generateBetween(
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30')
        );

        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2026-08-31',
            'PedejaisDatums' => '2026-09-04',
        ]);
    }

    public function test_a_school_year_that_starts_midweek_includes_the_boundary_weeks(): void
    {
        // 1 September 2026 is a Tuesday and 31 May 2027 is a Monday.
        $result = $this->service->generateSchoolYear(2026);

        $this->assertSame(40, $result['created']);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2026-08-31',
            'PedejaisDatums' => '2026-09-04',
        ]);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2027-05-31',
            'PedejaisDatums' => '2027-06-04',
        ]);
    }

    public function test_it_generates_the_week_containing_a_leap_day(): void
    {
        $this->service->generateBetween(
            Carbon::parse('2028-02-01'),
            Carbon::parse('2028-03-31')
        );

        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2028-02-28',
            'PedejaisDatums' => '2028-03-03',
        ]);
    }

    public function test_a_dry_run_reports_weeks_without_writing_them(): void
    {
        $result = $this->service->generateSchoolYear(2025, true);

        $this->assertSame(39, $result['created']);
        $this->assertSame(0, $result['skipped']);
        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_rejects_a_school_year_outside_the_supported_range(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generateSchoolYear(DatumsService::MIN_YEAR - 1);
    }

    public function test_it_rejects_a_year_after_the_supported_range(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generateSchoolYear(DatumsService::MAX_YEAR + 1);
    }

    public function test_it_rejects_an_end_date_before_the_start_date(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generateBetween(
            Carbon::parse('2025-09-30'),
            Carbon::parse('2025-09-01')
        );
    }

    public function test_generate_weeks_requires_a_monday(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generateWeeks(Carbon::parse('2025-09-02'), 2);
    }

    public function test_generate_weeks_rejects_more_than_the_maximum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generateWeeks(
            Carbon::parse('2025-09-01'),
            DatumsService::MAX_WEEKS + 1
        );
    }

    public function test_create_or_skip_week_requires_a_monday(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->createOrSkipWeek(Carbon::parse('2025-09-03'));
    }
}
