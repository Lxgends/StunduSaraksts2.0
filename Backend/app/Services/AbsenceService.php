<?php

namespace App\Services;

use App\Models\Absences;
use App\Models\Datums;
use Carbon\Carbon;

class AbsenceService
{
    /**
     * Check if a teacher is absent on a specific date
     *
     * @param int $pasniedzejsId
     * @param string|\DateTimeInterface $date
     * @return bool
     */
    public function isTeacherAbsent(int $pasniedzejsId, $date): bool
    {
        $date = $this->toDateString($date);
        
        return Absences::where('absence_type', 'pasniedzejs')
            ->where('pasniedzejsID', $pasniedzejsId)
            ->whereDate('sakuma_datums', '<=', $date)
            ->whereDate('beigu_datums', '>=', $date)
            ->exists();
    }
    
    /**
     * Check if a course is absent on a specific date
     *
     * @param int $kurssId
     * @param string|\DateTimeInterface $date
     * @return bool
     */
    public function isCourseAbsent(int $kurssId, $date): bool
    {
        $date = $this->toDateString($date);
        
        return Absences::where('absence_type', 'kurss')
            ->where('kurssID', $kurssId)
            ->whereDate('sakuma_datums', '<=', $date)
            ->whereDate('beigu_datums', '>=', $date)
            ->exists();
    }
    
    /**
     * Get concrete dates from a Datums record and skaitlis (day number)
     *
     * @param Datums $weekDates
     * @param int $skaitlis
     * @return Carbon|null
     */
    public function getDateFromWeekAndSkaitlis(Datums $weekDates, int $skaitlis): ?Carbon
    {
        if ($skaitlis < 1 || $skaitlis > 5) {
            return null;
        }
        
        $startDate = Carbon::parse($weekDates->PirmaisDatums);
        
        // Skaitlis 1 is Monday, 2 is Tuesday, etc.
        return $startDate->copy()->addDays($skaitlis - 1);
    }
    
    /**
     * Get all teacher absences between two dates
     *
     * @param int $pasniedzejsId
     * @param string|\DateTimeInterface $startDate
     * @param string|\DateTimeInterface $endDate
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getTeacherAbsencesBetween(int $pasniedzejsId, $startDate, $endDate)
    {
        $startDate = $this->toDateString($startDate);
        $endDate = $this->toDateString($endDate);
        
        return Absences::where('absence_type', 'pasniedzejs')
            ->where('pasniedzejsID', $pasniedzejsId)
            ->where(function ($query) use ($startDate, $endDate) {
                $query->where(function ($q) use ($startDate, $endDate) {
                    $q->whereDate('sakuma_datums', '>=', $startDate)
                      ->whereDate('sakuma_datums', '<=', $endDate);
                })->orWhere(function ($q) use ($startDate, $endDate) {
                    $q->whereDate('beigu_datums', '>=', $startDate)
                      ->whereDate('beigu_datums', '<=', $endDate);
                })->orWhere(function ($q) use ($startDate, $endDate) {
                    $q->whereDate('sakuma_datums', '<=', $startDate)
                      ->whereDate('beigu_datums', '>=', $endDate);
                });
            })
            ->get();
    }

    /**
     * Normalise a date value to the Y-m-d format used by the database.
     *
     * Comparing a DATE column against a full "Y-m-d H:i:s" value can miss
     * the last day of an absence, so always bind a date-only value.
     *
     * @param string|\DateTimeInterface $date
     */
    private function toDateString($date): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return Carbon::parse($date)->toDateString();
    }
}
