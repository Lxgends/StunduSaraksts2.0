<?php

namespace App\Services;

use App\Models\Datums;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DatumsService
{
    /**
     * Minimum and maximum supported school year start.
     */
    public const MIN_YEAR = 2000;
    public const MAX_YEAR = 2100;

    /**
     * Safety limit for a single generation run.
     */
    public const MAX_WEEKS = 60;

    /**
     * Generate every week that contains a school day in a school year.
     *
     * A school year starts on September 1 and ends on May 31. A Monday–Friday
     * week is included when at least one weekday falls inside that period, so
     * a week starting in August or ending in June is created when the school
     * year starts or ends midweek. This guarantees that every school day has
     * a matching Datums record.
     *
     * @param  int  $startYear  The calendar year in which the school year starts (e.g. 2025 for 2025/2026).
     * @param  bool  $dryRun  When true, nothing is written to the database.
     * @return array{created: int, skipped: int, weeks: array<int, array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}>}
     *
     * @throws InvalidArgumentException
     */
    public function generateSchoolYear(int $startYear, bool $dryRun = false): array
    {
        if ($startYear < self::MIN_YEAR || $startYear > self::MAX_YEAR) {
            throw new InvalidArgumentException(
                'Mācību gada sākuma gadam jābūt starp ' . self::MIN_YEAR . ' un ' . self::MAX_YEAR . '.'
            );
        }

        return $this->generateBetween(
            Carbon::create($startYear, 9, 1)->startOfDay(),
            Carbon::create($startYear + 1, 5, 31)->startOfDay(),
            $dryRun
        );
    }

    /**
     * Generate every week that contains at least one weekday in the range.
     *
     * A week is created when its Monday–Friday interval overlaps the given
     * dates. This means the week containing the start or end date is included,
     * even when its Monday or Friday falls just outside the range.
     *
     * @return array{created: int, skipped: int, weeks: array<int, array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}>}
     *
     * @throws InvalidArgumentException
     */
    public function generateBetween(CarbonInterface $start, CarbonInterface $end, bool $dryRun = false): array
    {
        $start = Carbon::instance($start)->startOfDay();
        $end = Carbon::instance($end)->startOfDay();

        if ($end->lessThan($start)) {
            throw new InvalidArgumentException('Beigu datumam jābūt pēc sākuma datuma.');
        }

        $generate = fn (): array => $this->collectWeeks($start, $end, $dryRun);

        // Wrap a real run in a transaction so a failure cannot leave a
        // partially generated school year behind.
        return $dryRun ? $generate() : DB::transaction($generate);
    }

    /**
     * Generate a fixed number of weeks starting on the given Monday.
     *
     * @return array{created: int, skipped: int, weeks: array<int, array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}>}
     *
     * @throws InvalidArgumentException
     */
    public function generateWeeks(CarbonInterface $start, int $weeks, bool $dryRun = false): array
    {
        if ($weeks < 1) {
            throw new InvalidArgumentException('Nedēļu skaitam jābūt vismaz 1.');
        }

        if ($weeks > self::MAX_WEEKS) {
            throw new InvalidArgumentException(
                'Vienā reizē var izveidot ne vairāk kā ' . self::MAX_WEEKS . ' nedēļas.'
            );
        }

        $start = Carbon::instance($start)->startOfDay();

        if (! $start->isMonday()) {
            throw new InvalidArgumentException('Sākuma datumam jābūt pirmdienai.');
        }

        $end = $start->copy()->addWeeks($weeks - 1)->addDays(4);

        return $this->generateBetween($start, $end, $dryRun);
    }

    /**
     * Create one Monday–Friday record unless that week is already planned.
     *
     * Weeks are identified by their Monday. If a record for the same Monday
     * already exists, it is returned untouched (even if its end date differs).
     *
     * @return array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}
     *
     * @throws InvalidArgumentException
     */
    public function createOrSkipWeek(CarbonInterface $monday, bool $dryRun = false): array
    {
        $monday = Carbon::instance($monday)->startOfDay();

        if (! $monday->isMonday()) {
            throw new InvalidArgumentException('Nedēļas sākumam jābūt pirmdienai.');
        }

        $first = $monday->toDateString();
        $last = $monday->copy()->addDays(4)->toDateString();

        $existing = Datums::whereDate('PirmaisDatums', $first)->first();

        if ($existing) {
            return [
                'id' => (int) $existing->id,
                'PirmaisDatums' => Carbon::parse($existing->PirmaisDatums)->toDateString(),
                'PedejaisDatums' => Carbon::parse($existing->PedejaisDatums)->toDateString(),
                'created' => false,
            ];
        }

        if ($dryRun) {
            return [
                'id' => null,
                'PirmaisDatums' => $first,
                'PedejaisDatums' => $last,
                'created' => true,
            ];
        }

        $datums = Datums::create([
            'PirmaisDatums' => $first,
            'PedejaisDatums' => $last,
        ]);

        return [
            'id' => (int) $datums->id,
            'PirmaisDatums' => $first,
            'PedejaisDatums' => $last,
            'created' => true,
        ];
    }

    /**
     * Walk week by week and create/skip every record.
     *
     * @return array{created: int, skipped: int, weeks: array<int, array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}>}
     *
     * @throws InvalidArgumentException
     */
    private function collectWeeks(Carbon $start, Carbon $end, bool $dryRun): array
    {
        $monday = $start->copy()->startOfWeek(CarbonInterface::MONDAY);

        // If the start date is a weekend, that week has no weekdays left, so
        // begin with the following Monday instead.
        if ($monday->copy()->addDays(4)->lessThan($start)) {
            $monday->addWeek();
        }

        $weeks = [];

        while ($monday->lessThanOrEqualTo($end)) {
            if (count($weeks) >= self::MAX_WEEKS) {
                throw new InvalidArgumentException(
                    'Vienā reizē var izveidot ne vairāk kā ' . self::MAX_WEEKS . ' nedēļas.'
                );
            }

            $weeks[] = $this->createOrSkipWeek($monday, $dryRun);
            $monday = $monday->copy()->addWeek();
        }

        return [
            'created' => count(array_filter($weeks, fn (array $week): bool => $week['created'])),
            'skipped' => count(array_filter($weeks, fn (array $week): bool => ! $week['created'])),
            'weeks' => $weeks,
        ];
    }
}
