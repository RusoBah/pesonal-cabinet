<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreHabitTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_saves_a_habit_with_its_weekdays_for_the_current_profile(): void
    {
        $profileId = DB::table('profiles')->insertGetId([]);
        $anotherProfileId = DB::table('profiles')->insertGetId([]);

        $response = $this->withSession(['profile_id' => $profileId])
            ->postJson(route('habits.store'), [
                'title' => 'Читать 15 минут',
                'starts_on' => '2026-12-09',
                'weekdays' => [1, 3, 5],
                'profile_id' => $anotherProfileId,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Читать 15 минут')
            ->assertJsonPath('data.starts_on', '2026-12-09')
            ->assertJsonPath('data.weekdays', [1, 3, 5])
            ->assertSessionHas('profile_id', $profileId);

        $habitId = $response->json('data.id');
        $this->assertDatabaseHas('habits', [
            'id' => $habitId,
            'profile_id' => $profileId,
            'title' => 'Читать 15 минут',
            'starts_on' => '2026-12-09',
        ]);
        $this->assertDatabaseCount('habit_weekdays', 3);
        foreach ([1, 3, 5] as $weekday) {
            $this->assertDatabaseHas('habit_weekdays', ['habit_id' => $habitId, 'weekday' => $weekday]);
        }
    }

    public function test_it_creates_a_guest_profile_when_saving_the_first_habit(): void
    {
        $response = $this->postJson(route('habits.store'), [
            'title' => 'Прогуляться',
            'starts_on' => '2026-12-09',
            'weekdays' => [3],
        ]);

        $response->assertCreated()->assertSessionHas('profile_id');

        $profileId = session()->get('profile_id');
        $this->assertDatabaseHas('profiles', ['id' => $profileId]);
        $this->assertDatabaseHas('habits', [
            'id' => $response->json('data.id'),
            'profile_id' => $profileId,
        ]);
    }

    public function test_it_rejects_duplicate_and_invalid_weekdays_without_creating_a_profile(): void
    {
        $this->postJson(route('habits.store'), [
            'title' => 'Читать 15 минут',
            'starts_on' => '2026-12-09',
            'weekdays' => [2, 2, 8, true],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['weekdays.0', 'weekdays.2', 'weekdays.3'])
            ->assertSessionMissing('profile_id');

        $this->assertDatabaseEmpty('profiles');
        $this->assertDatabaseEmpty('habits');
        $this->assertDatabaseEmpty('habit_weekdays');
    }

    public function test_it_rolls_back_the_profile_and_habit_when_the_schedule_cannot_be_saved(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reject_habit_weekdays
            BEFORE INSERT ON habit_weekdays
            BEGIN
                SELECT RAISE(ABORT, 'Schedule write failed');
            END
            SQL);

        $this->postJson(route('habits.store'), [
            'title' => 'Читать 15 минут',
            'starts_on' => '2026-12-09',
            'weekdays' => [1, 3, 5],
        ])->assertInternalServerError()->assertSessionMissing('profile_id');

        $this->assertDatabaseEmpty('profiles');
        $this->assertDatabaseEmpty('habits');
        $this->assertDatabaseEmpty('habit_weekdays');
    }
}
