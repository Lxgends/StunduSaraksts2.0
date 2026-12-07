<?php

namespace Tests\Feature;

use App\Models\Datums;
use App\Models\IeplanotStundu;
use App\Models\Kabinets;
use App\Models\Kurss;
use App\Models\Laiks;
use App\Models\Pasniedzejs;
use App\Models\Stunda;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_datums_index_returns_all_weeks(): void
    {
        $this->createWeek('2025-09-01');
        $this->createWeek('2025-09-08');

        $this->getJson('/api/datums')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['PirmaisDatums' => '2025-09-01'])
            ->assertJsonFragment(['PirmaisDatums' => '2025-09-08']);
    }

    public function test_datums_show_returns_a_single_week(): void
    {
        $week = $this->createWeek('2025-09-01');

        $this->getJson("/api/datums/{$week->id}")
            ->assertOk()
            ->assertJsonPath('PirmaisDatums', '2025-09-01')
            ->assertJsonPath('PedejaisDatums', '2025-09-05');
    }

    public function test_datums_show_returns_404_for_an_unknown_week(): void
    {
        $this->getJson('/api/datums/999999')
            ->assertNotFound()
            ->assertJsonPath('error', 'Datums not found');
    }

    public function test_kurss_index_returns_courses(): void
    {
        Kurss::create(['Nosaukums' => 'Matemātika']);
        Kurss::create(['Nosaukums' => 'Fizika']);

        $this->getJson('/api/kurss')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['Nosaukums' => 'Matemātika'])
            ->assertJsonFragment(['Nosaukums' => 'Fizika']);
    }

    public function test_kurss_index_returns_404_when_there_are_no_courses(): void
    {
        $this->getJson('/api/kurss')
            ->assertNotFound()
            ->assertJsonPath('message', 'Netika atrasti kursi');
    }

    public function test_laiks_index_returns_lesson_times(): void
    {
        $this->createLaiks();

        $this->getJson('/api/laiks')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'sakumalaiks' => '08:00:00',
                'beigulaiks' => '08:40:00',
            ]);
    }

    public function test_laiks_index_returns_404_when_there_are_no_times(): void
    {
        $this->getJson('/api/laiks')
            ->assertNotFound()
            ->assertJsonPath('message', 'Netika atrasti pārstundu laiki');
    }

    public function test_pasniedzejs_index_returns_teachers(): void
    {
        Pasniedzejs::create([
            'Vards' => 'Anna',
            'Uzvards' => 'Bērziņa',
        ]);

        $this->getJson('/api/pasniedzejs')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'Vards' => 'Anna',
                'Uzvards' => 'Bērziņa',
            ]);
    }

    public function test_kabinets_index_returns_rooms(): void
    {
        Kabinets::create([
            'vieta' => '2. stāvs',
            'skaitlis' => '101',
        ]);

        $this->getJson('/api/kabinets')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'vieta' => '2. stāvs',
                'skaitlis' => '101',
            ]);
    }

    public function test_ieplanotas_stundas_index_returns_lessons_with_relations(): void
    {
        $this->createLesson();

        $this->getJson('/api/ieplanotas-stundas')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.kurss.Nosaukums', 'Matemātika')
            ->assertJsonPath('0.pasniedzejs.Vards', 'Anna')
            ->assertJsonPath('0.pasniedzejs.Uzvards', 'Bērziņa')
            ->assertJsonPath('0.kabinets.vieta', '2. stāvs')
            ->assertJsonPath('0.kabinets.skaitlis', '101')
            ->assertJsonPath('0.stunda.Nosaukums', 'Algebra')
            ->assertJsonPath('0.laiks.sakumalaiks', '08:00:00')
            ->assertJsonPath('0.datums.PirmaisDatums', '2025-09-01');
    }

    public function test_ieplanotas_stundas_index_returns_empty_array_without_lessons(): void
    {
        $this->getJson('/api/ieplanotas-stundas')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_ieplanotas_stundas_index_filters_by_course(): void
    {
        $this->createLesson(course: 'Matemātika');
        $this->createLesson(course: 'Fizika', subject: 'Mehānika');

        $this->getJson('/api/ieplanotas-stundas?' . http_build_query(['kurss' => 'Fizika']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.kurss.Nosaukums', 'Fizika');
    }

    public function test_ieplanotas_stundas_index_filters_by_teacher(): void
    {
        $this->createLesson();
        $this->createLesson(teacherFirst: 'Jānis', teacherLast: 'Ozols');

        $this->getJson('/api/ieplanotas-stundas?' . http_build_query([
            'pasniedzejs' => 'Jānis Ozols',
        ]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.pasniedzejs.Vards', 'Jānis')
            ->assertJsonPath('0.pasniedzejs.Uzvards', 'Ozols');
    }

    public function test_ieplanotas_stundas_index_filters_by_room(): void
    {
        $this->createLesson(room: '101');
        $this->createLesson(room: '202');

        $this->getJson('/api/ieplanotas-stundas?' . http_build_query(['kabinets' => '202']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.kabinets.skaitlis', '202');
    }

    public function test_ieplanotas_stundas_index_filters_by_week(): void
    {
        $this->createLesson(weekStart: '2025-09-01');
        $secondLesson = $this->createLesson(weekStart: '2025-09-08');

        $this->getJson('/api/ieplanotas-stundas?' . http_build_query([
            'datumsID' => $secondLesson->datumsID,
        ]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.datums.PirmaisDatums', '2025-09-08');
    }

    public function test_user_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    private function createWeek(string $monday): Datums
    {
        return Datums::create([
            'PirmaisDatums' => $monday,
            'PedejaisDatums' => Carbon::parse($monday)->addDays(4)->toDateString(),
        ]);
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

    private function createLesson(
        string $course = 'Matemātika',
        string $teacherFirst = 'Anna',
        string $teacherLast = 'Bērziņa',
        string $room = '101',
        string $subject = 'Algebra',
        string $weekStart = '2025-09-01',
        int $day = 1
    ): IeplanotStundu {
        $kurss = Kurss::create(['Nosaukums' => $course]);
        $laiks = $this->createLaiks();
        $datums = $this->createWeek($weekStart);
        $stunda = Stunda::create(['Nosaukums' => $subject]);
        $kabinets = Kabinets::create([
            'vieta' => '2. stāvs',
            'skaitlis' => $room,
        ]);
        $pasniedzejs = Pasniedzejs::create([
            'Vards' => $teacherFirst,
            'Uzvards' => $teacherLast,
            'KabinetsID' => $kabinets->id,
        ]);

        return IeplanotStundu::create([
            'skaitlis' => $day,
            'kurssID' => $kurss->id,
            'laiksID' => $laiks->id,
            'datumsID' => $datums->id,
            'stundaID' => $stunda->id,
            'pasniedzejsID' => $pasniedzejs->id,
            'kabinetaID' => $kabinets->id,
        ]);
    }
}
