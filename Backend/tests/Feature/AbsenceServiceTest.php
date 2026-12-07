<?php

namespace Tests\Feature;

use App\Models\Absences;
use App\Models\Datums;
use App\Models\Kurss;
use App\Models\Pasniedzejs;
use App\Services\AbsenceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceServiceTest extends TestCase
{
    use RefreshDatabase;

    private AbsenceService $service;

    private Pasniedzejs $teacher;

    private Kurss $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(AbsenceService::class);
        $this->teacher = Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
        ]);
        $this->course = Kurss::create(['Nosaukums' => 'Matemātika']);
    }

    public function test_teacher_is_absent_inside_the_absence_period(): void
    {
        $this->createTeacherAbsence('2025-09-01', '2025-09-05');

        $this->assertTrue($this->service->isTeacherAbsent($this->teacher->id, '2025-09-03'));
        $this->assertTrue($this->service->isTeacherAbsent($this->teacher->id, '2025-09-01'));
        $this->assertTrue($this->service->isTeacherAbsent($this->teacher->id, '2025-09-05'));
        $this->assertTrue(
            $this->service->isTeacherAbsent($this->teacher->id, Carbon::parse('2025-09-03 14:30:00'))
        );
    }

    public function test_teacher_is_not_absent_outside_the_absence_period(): void
    {
        $this->createTeacherAbsence('2025-09-01', '2025-09-05');

        $this->assertFalse($this->service->isTeacherAbsent($this->teacher->id, '2025-08-31'));
        $this->assertFalse($this->service->isTeacherAbsent($this->teacher->id, '2025-09-06'));
    }

    public function test_teacher_absence_does_not_apply_to_another_teacher(): void
    {
        $otherTeacher = Pasniedzejs::create([
            'Vards' => 'Jānis',
            'Uzvards' => 'Ozols',
        ]);
        $this->createTeacherAbsence('2025-09-01', '2025-09-05');

        $this->assertFalse($this->service->isTeacherAbsent($otherTeacher->id, '2025-09-03'));
    }

    public function test_course_is_absent_inside_the_absence_period(): void
    {
        $this->createCourseAbsence('2025-09-08', '2025-09-12');

        $this->assertTrue($this->service->isCourseAbsent($this->course->id, '2025-09-10'));
        $this->assertTrue($this->service->isCourseAbsent($this->course->id, '2025-09-08'));
        $this->assertTrue($this->service->isCourseAbsent($this->course->id, '2025-09-12'));
    }

    public function test_course_is_not_absent_outside_the_absence_period(): void
    {
        $this->createCourseAbsence('2025-09-08', '2025-09-12');

        $this->assertFalse($this->service->isCourseAbsent($this->course->id, '2025-09-07'));
        $this->assertFalse($this->service->isCourseAbsent($this->course->id, '2025-09-13'));
    }

    public function test_a_teacher_absence_does_not_mark_a_course_absent(): void
    {
        $this->createTeacherAbsence('2025-09-01', '2025-09-05');

        $this->assertFalse($this->service->isCourseAbsent($this->course->id, '2025-09-03'));
    }

    public function test_a_course_absence_does_not_mark_a_teacher_absent(): void
    {
        $this->createCourseAbsence('2025-09-08', '2025-09-12');

        $this->assertFalse($this->service->isTeacherAbsent($this->teacher->id, '2025-09-10'));
    }

    public function test_it_converts_a_day_number_to_a_concrete_date(): void
    {
        $week = Datums::create([
            'PirmaisDatums' => '2025-09-01',
            'PedejaisDatums' => '2025-09-05',
        ]);

        $this->assertSame(
            '2025-09-01',
            $this->service->getDateFromWeekAndSkaitlis($week, 1)->toDateString()
        );
        $this->assertSame(
            '2025-09-05',
            $this->service->getDateFromWeekAndSkaitlis($week, 5)->toDateString()
        );
        $this->assertNull($this->service->getDateFromWeekAndSkaitlis($week, 0));
        $this->assertNull($this->service->getDateFromWeekAndSkaitlis($week, 6));
    }

    public function test_it_returns_only_teacher_absences_inside_the_date_range(): void
    {
        $insideFirst = $this->createTeacherAbsence('2025-09-01', '2025-09-05');
        $insideSecond = $this->createTeacherAbsence('2025-09-10', '2025-09-12');
        $outside = $this->createTeacherAbsence('2025-10-01', '2025-10-02');

        $absences = $this->service->getTeacherAbsencesBetween(
            $this->teacher->id,
            '2025-09-01',
            '2025-09-30'
        );

        $this->assertCount(2, $absences);
        $this->assertTrue($absences->contains($insideFirst));
        $this->assertTrue($absences->contains($insideSecond));
        $this->assertFalse($absences->contains($outside));
    }

    public function test_it_includes_absences_that_overlap_the_range_boundaries(): void
    {
        $startsBeforeRange = $this->createTeacherAbsence('2025-08-25', '2025-09-02');
        $coversWholeRange = $this->createTeacherAbsence('2025-08-25', '2025-10-05');

        $absences = $this->service->getTeacherAbsencesBetween(
            $this->teacher->id,
            '2025-09-01',
            '2025-09-30'
        );

        $this->assertCount(2, $absences);
        $this->assertTrue($absences->contains($startsBeforeRange));
        $this->assertTrue($absences->contains($coversWholeRange));
    }

    private function createTeacherAbsence(string $start, string $end): Absences
    {
        return Absences::create([
            'absence_type' => 'pasniedzejs',
            'pasniedzejsID' => $this->teacher->id,
            'kurssID' => null,
            'sakuma_datums' => $start,
            'beigu_datums' => $end,
        ]);
    }

    private function createCourseAbsence(string $start, string $end): Absences
    {
        return Absences::create([
            'absence_type' => 'kurss',
            'pasniedzejsID' => null,
            'kurssID' => $this->course->id,
            'sakuma_datums' => $start,
            'beigu_datums' => $end,
        ]);
    }
}
