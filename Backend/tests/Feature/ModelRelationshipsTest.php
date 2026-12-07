<?php

namespace Tests\Feature;

use App\Models\Absences;
use App\Models\Datums;
use App\Models\IeplanotStundu;
use App\Models\Kabinets;
use App\Models\Kurss;
use App\Models\Laiks;
use App\Models\Pasniedzejs;
use App\Models\Stunda;
use App\Models\StundaAmount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ieplanot_stundu_belongs_to_all_related_records(): void
    {
        $kurss = Kurss::create(['Nosaukums' => 'Matemātika']);
        $laiks = $this->createLaiks();
        $datums = Datums::create([
            'PirmaisDatums' => '2025-09-01',
            'PedejaisDatums' => '2025-09-05',
        ]);
        $stunda = Stunda::create(['Nosaukums' => 'Algebra']);
        $kabinets = Kabinets::create([
            'vieta' => '2. stāvs',
            'skaitlis' => '101',
        ]);
        $pasniedzejs = Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
            'KabinetsID' => $kabinets->id,
        ]);

        $lesson = IeplanotStundu::create([
            'skaitlis' => 1,
            'kurssID' => $kurss->id,
            'laiksID' => $laiks->id,
            'datumsID' => $datums->id,
            'stundaID' => $stunda->id,
            'pasniedzejsID' => $pasniedzejs->id,
            'kabinetaID' => $kabinets->id,
        ]);

        $this->assertTrue($lesson->kurss->is($kurss));
        $this->assertTrue($lesson->laiks->is($laiks));
        $this->assertTrue($lesson->datums->is($datums));
        $this->assertTrue($lesson->stunda->is($stunda));
        $this->assertTrue($lesson->pasniedzejs->is($pasniedzejs));
        $this->assertTrue($lesson->kabinets->is($kabinets));
    }

    public function test_absence_belongs_to_a_teacher_or_a_course(): void
    {
        $teacher = Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
        ]);
        $course = Kurss::create(['Nosaukums' => 'Matemātika']);

        $teacherAbsence = Absences::create([
            'absence_type' => 'pasniedzejs',
            'pasniedzejsID' => $teacher->id,
            'kurssID' => null,
            'sakuma_datums' => '2025-09-01',
            'beigu_datums' => '2025-09-05',
        ]);

        $courseAbsence = Absences::create([
            'absence_type' => 'kurss',
            'pasniedzejsID' => null,
            'kurssID' => $course->id,
            'sakuma_datums' => '2025-09-08',
            'beigu_datums' => '2025-09-12',
        ]);

        $this->assertTrue($teacherAbsence->pasniedzejs->is($teacher));
        $this->assertNull($teacherAbsence->kurss);

        $this->assertTrue($courseAbsence->kurss->is($course));
        $this->assertNull($courseAbsence->pasniedzejs);
    }

    public function test_pasniedzejs_belongs_to_a_room(): void
    {
        $room = Kabinets::create([
            'vieta' => '2. stāvs',
            'skaitlis' => '101',
        ]);

        $teacher = Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
            'KabinetsID' => $room->id,
        ]);

        $this->assertTrue($teacher->kabinets->is($room));
    }

    public function test_stunda_amount_belongs_to_related_records(): void
    {
        $kurss = Kurss::create(['Nosaukums' => 'Matemātika']);
        $stunda = Stunda::create(['Nosaukums' => 'Algebra']);
        $pasniedzejs = Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
        ]);

        $amount = StundaAmount::create([
            'daudzums' => 12,
            'kurssID' => $kurss->id,
            'stundaID' => $stunda->id,
            'pasniedzejsID' => $pasniedzejs->id,
        ]);

        $this->assertTrue($amount->kurss->is($kurss));
        $this->assertTrue($amount->stunda->is($stunda));
        $this->assertTrue($amount->pasniedzejs->is($pasniedzejs));
    }

    private function createLaiks(): Laiks
    {
        return Laiks::forceCreate([
            'DienasTips' => 'normal',
            'sakumalaiks' => '08:00:00',
            'beigulaiks' => '08:40:00',
            'Diena' => 'Pirmdiena',
        ]);
    }
}
