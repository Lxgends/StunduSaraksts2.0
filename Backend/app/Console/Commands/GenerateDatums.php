<?php

namespace App\Console\Commands;

use App\Services\DatumsService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use InvalidArgumentException;

class GenerateDatums extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'datums:generate
                            {--school-year= : Mācību gada sākuma gads (piem., 2025 nozīmē 2025./2026.)}
                            {--start= : Pirmais datums formātā YYYY-MM-DD (jābūt pirmdienai)}
                            {--weeks= : Nedēļu skaits, sākot no --start}
                            {--end= : Pēdējais datums formātā YYYY-MM-DD, līdz kuram ģenerēt}
                            {--dry-run : Parādīt rezultātu, bet neko nesaglabāt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automātiski izveido nedēļu datumus (pirmdiena–piektdiena) mācību gadam';

    /**
     * Execute the console command.
     */
    public function handle(DatumsService $datumsService): int
    {
        try {
            $result = $this->generate($datumsService);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->warn('Sausā režīma pārbaude — izmaiņas netika saglabātas.');
        }

        if ($result['weeks'] !== []) {
            $this->table(
                ['Pirmdiena', 'Piektdiena', 'Statuss'],
                array_map(
                    fn (array $week): array => [
                        $week['PirmaisDatums'],
                        $week['PedejaisDatums'],
                        $week['created'] ? 'Izveidota' : 'Jau eksistē',
                    ],
                    $result['weeks']
                )
            );
        }

        $this->info(sprintf(
            'Izveidotas nedēļas: %d, jau eksistēja: %d.',
            $result['created'],
            $result['skipped']
        ));

        if ($result['weeks'] === []) {
            $this->comment('Norādītajā periodā nav nevienas pilnas pirmdiena–piektdiena nedēļas.');
        }

        return self::SUCCESS;
    }

    /**
     * Resolve the requested range and hand it to the service.
     *
     * @return array{created: int, skipped: int, weeks: array<int, array{id: int|null, PirmaisDatums: string, PedejaisDatums: string, created: bool}>}
     *
     * @throws InvalidArgumentException
     */
    private function generate(DatumsService $datumsService): array
    {
        $start = $this->option('start');
        $weeks = $this->option('weeks');
        $end = $this->option('end');
        $schoolYear = $this->option('school-year');
        $dryRun = (bool) $this->option('dry-run');

        if ($start !== null) {
            if ($schoolYear !== null) {
                throw new InvalidArgumentException('Opcijas --start un --school-year nevar izmantot vienlaikus.');
            }

            if ($weeks !== null && $end !== null) {
                throw new InvalidArgumentException('Izmantojiet tikai vienu no opcijām --weeks vai --end.');
            }

            if ($weeks === null && $end === null) {
                throw new InvalidArgumentException('Lūdzu, norādiet --weeks vai --end kopā ar --start.');
            }

            $startDate = $this->parseDate((string) $start, '--start');

            if (! $startDate->isMonday()) {
                throw new InvalidArgumentException('Opcijai --start jābūt pirmdienai.');
            }

            if ($weeks !== null) {
                return $datumsService->generateWeeks(
                    $startDate,
                    $this->parsePositiveInteger((string) $weeks, '--weeks'),
                    $dryRun
                );
            }

            return $datumsService->generateBetween(
                $startDate,
                $this->parseDate((string) $end, '--end'),
                $dryRun
            );
        }

        if ($weeks !== null || $end !== null) {
            throw new InvalidArgumentException('Opcijas --weeks un --end jāizmanto kopā ar --start.');
        }

        if ($schoolYear !== null) {
            return $datumsService->generateSchoolYear(
                $this->parseYear((string) $schoolYear),
                $dryRun
            );
        }

        return $datumsService->generateSchoolYear($this->currentSchoolYearStart(), $dryRun);
    }

    /**
     * Determine which school year is current (or upcoming, during summer).
     */
    private function currentSchoolYearStart(): int
    {
        $today = Carbon::today();

        // September–December belong to the school year that started this year.
        // January–May belong to the previous year. June–August are summer, so
        // the upcoming school year is the useful default.
        return $today->month >= 6 ? $today->year : $today->year - 1;
    }

    /**
     * Parse a strict YYYY-MM-DD date.
     *
     * @throws InvalidArgumentException
     */
    private function parseDate(string $value, string $option): Carbon
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)
            || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            throw new InvalidArgumentException(
                "Opcijai {$option} jābūt derīgam datumam formātā YYYY-MM-DD."
            );
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value);

        if (! $date instanceof Carbon) {
            throw new InvalidArgumentException(
                "Opcijai {$option} jābūt derīgam datumam formātā YYYY-MM-DD."
            );
        }

        return $date->startOfDay();
    }

    /**
     * @throws InvalidArgumentException
     */
    private function parsePositiveInteger(string $value, string $option): int
    {
        if (! ctype_digit($value) || (int) $value < 1) {
            throw new InvalidArgumentException("Opcijai {$option} jābūt veselam skaitlim, kas lielāks par 0.");
        }

        return (int) $value;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function parseYear(string $value): int
    {
        if (! ctype_digit($value)) {
            throw new InvalidArgumentException('Opcijai --school-year jābūt gadam, piemēram, 2025.');
        }

        return (int) $value;
    }
}
