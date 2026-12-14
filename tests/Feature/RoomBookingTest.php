<?php

namespace Tests\Feature;

use App\Models\ExamCenter;
use App\Models\ExamRegistration;
use App\Models\ExamRoom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** A room holds one set of candidates at a time, whichever examination they sit. */
class RoomBookingTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_a_room_is_shared_between_examinations_held_at_the_same_time(): void
    {
        $center = ExamCenter::create(['code' => 'C1', 'name' => 'Main centre', 'is_active' => true]);
        $room = ExamRoom::create(['exam_center_id' => $center->id, 'name' => 'Hall A', 'code' => 'HA', 'capacity' => 3, 'computer_seats' => 0, 'is_active' => true]);
        $morning = now()->addDay()->setTime(9, 0);
        $first = $this->makeExam(['title' => 'Anatomy', 'mode' => 'onsite', 'starts_at' => $morning, 'duration_minutes' => 120]);
        $second = $this->makeExam(['title' => 'Physiology', 'mode' => 'onsite', 'starts_at' => $morning->copy()->addHour(), 'duration_minutes' => 60]);
        $later = $this->makeExam(['title' => 'Afternoon', 'mode' => 'onsite', 'starts_at' => $morning->copy()->addHours(3), 'duration_minutes' => 60]);
        foreach ([$first, $second, $later] as $exam) {
            $exam->centers()->attach($center->id);
        }
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $enrol = function ($exam, int $n) {
            foreach (range(1, $n) as $i) {
                $this->register($this->makeUser(User::ROLE_STUDENT), $exam);
            }
        };

        // Two Anatomy candidates take seats HA-001 and HA-002.
        $enrol($first, 2);
        $this->actingAs($admin)->post(route('admin.registrations.bulk', $first), ['action' => 'allocate_seats'])->assertSessionHas('success');

        // Physiology overlaps: only one seat is left, and it is not one Anatomy already uses.
        $enrol($second, 2);
        $this->actingAs($admin)->post(route('admin.registrations.bulk', $second), ['action' => 'allocate_seats'])
            ->assertSessionHas('warning', fn ($m) => str_starts_with($m, '1 candidate(s) seated. 1 could not be seated'));
        $seated = ExamRegistration::where('exam_id', $second->id)->whereNotNull('exam_room_id')->first();
        $this->assertSame('HA-003', $seated->seat_no);

        // Placing the other one by hand: a taken seat, then a full room, are refused.
        $waiting = ExamRegistration::where('exam_id', $second->id)->whereNull('exam_room_id')->first();
        $this->actingAs($admin)->put(route('admin.registrations.update', [$second, $waiting]), ['exam_room_id' => $room->id, 'seat_no' => 'HA-001'])
            ->assertSessionHas('error', 'Seat HA-001 in Hall A is already taken at this time (by a candidate of "Anatomy").');
        $this->actingAs($admin)->put(route('admin.registrations.update', [$second, $waiting]), ['exam_room_id' => $room->id, 'seat_no' => 'HA-009'])
            ->assertSessionHas('error', 'Hall A is full at this time: all 3 seats are taken, 2 of them by other examinations held there then.');
        $this->assertNull($waiting->fresh()->exam_room_id);
        // Moving an already-seated candidate to another seat in the same room is fine.
        $this->actingAs($admin)->put(route('admin.registrations.update', [$second, $seated]), ['exam_room_id' => $room->id, 'seat_no' => 'HA-010'])
            ->assertSessionHas('success');

        // The afternoon sitting does not overlap, so the whole room is free.
        $enrol($later, 3);
        $this->actingAs($admin)->post(route('admin.registrations.bulk', $later), ['action' => 'allocate_seats'])->assertSessionHas('success', '3 candidate(s) seated.');
    }
}
