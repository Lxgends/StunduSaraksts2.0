<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateDatumsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_generates_a_full_school_year(): void
    {
        $this->artisan('datums:generate', ['--school-year' => '2025'])
            ->expectsOutputToContain('Izveidotas nedēļas: 39, jau eksistēja: 0.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('datums', 39);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2025-09-01',
            'PedejaisDatums' => '2025-09-05',
        ]);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2026-05-25',
            'PedejaisDatums' => '2026-05-29',
        ]);
    }

    public function test_running_the_command_twice_is_idempotent(): void
    {
        $this->artisan('datums:generate', ['--school-year' => '2025'])->assertExitCode(0);

        $this->artisan('datums:generate', ['--school-year' => '2025'])
            ->expectsOutputToContain('Izveidotas nedēļas: 0, jau eksistēja: 39.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('datums', 39);
    }

    public function test_defaults_to_the_current_school_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00'));

        $this->artisan('datums:generate')
            ->expectsOutputToContain('Izveidotas nedēļas: 39, jau eksistēja: 0.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('datums', ['PirmaisDatums' => '2025-09-01']);
    }

    public function test_defaults_to_the_upcoming_school_year_during_summer(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-01 12:00:00'));

        $this->artisan('datums:generate')->assertExitCode(0);

        // 1 September 2026 is a Tuesday, so the week from 31 August is included.
        $this->assertDatabaseHas('datums', ['PirmaisDatums' => '2026-08-31']);
        $this->assertDatabaseCount('datums', 40);
    }

    public function test_dry_run_does_not_save_anything(): void
    {
        $this->artisan('datums:generate', ['--school-year' => '2025', '--dry-run' => true])
            ->expectsOutputToContain('Sausā režīma pārbaude')
            ->expectsOutputToContain('Izveidotas nedēļas: 39, jau eksistēja: 0.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_generates_a_fixed_number_of_weeks_from_a_start_date(): void
    {
        $this->artisan('datums:generate', ['--start' => '2025-09-01', '--weeks' => '2'])
            ->expectsOutputToContain('Izveidotas nedēļas: 2, jau eksistēja: 0.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('datums', 2);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2025-09-08',
            'PedejaisDatums' => '2025-09-12',
        ]);
    }

    public function test_it_generates_weeks_up_to_an_end_date(): void
    {
        $this->artisan('datums:generate', ['--start' => '2025-09-01', '--end' => '2025-09-30'])
            ->expectsOutputToContain('Izveidotas nedēļas: 5, jau eksistēja: 0.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('datums', 5);
        $this->assertDatabaseHas('datums', [
            'PirmaisDatums' => '2025-09-29',
            'PedejaisDatums' => '2025-10-03',
        ]);
    }

    public function test_it_rejects_a_start_date_that_is_not_a_monday(): void
    {
        $this->artisan('datums:generate', ['--start' => '2025-09-02', '--weeks' => '2'])
            ->expectsOutputToContain('Opcijai --start jābūt pirmdienai.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_rejects_an_invalid_date(): void
    {
        $this->artisan('datums:generate', ['--start' => '2025-02-30', '--weeks' => '2'])
            ->expectsOutputToContain('Opcijai --start jābūt derīgam datumam formātā YYYY-MM-DD.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_requires_a_range_when_start_is_given(): void
    {
        $this->artisan('datums:generate', ['--start' => '2025-09-01'])
            ->expectsOutputToContain('Lūdzu, norādiet --weeks vai --end kopā ar --start.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_requires_start_when_weeks_is_given(): void
    {
        $this->artisan('datums:generate', ['--weeks' => '3'])
            ->expectsOutputToContain('Opcijas --weeks un --end jāizmanto kopā ar --start.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_rejects_combining_start_and_school_year(): void
    {
        $this->artisan('datums:generate', [
            '--start' => '2025-09-01',
            '--weeks' => '2',
            '--school-year' => '2025',
        ])
            ->expectsOutputToContain('Opcijas --start un --school-year nevar izmantot vienlaikus.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_rejects_combining_weeks_and_end(): void
    {
        $this->artisan('datums:generate', [
            '--start' => '2025-09-01',
            '--weeks' => '2',
            '--end' => '2025-09-30',
        ])
            ->expectsOutputToContain('Izmantojiet tikai vienu no opcijām --weeks vai --end.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }

    public function test_it_rejects_an_invalid_school_year(): void
    {
        $this->artisan('datums:generate', ['--school-year' => '1999'])
            ->expectsOutputToContain('Mācību gada sākuma gadam jābūt starp 2000 un 2100.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('datums', 0);
    }
}
