<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHabitRequest;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HabitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'];
        $weekday = (int) (new DateTimeImmutable($date))->format('N');

        return response()->json(['weekday' => $weekday]);
    }


    public function store(StoreHabitRequest $request): JsonResponse
    {
        $habit = $request->validated();
        $weekdays = $habit['weekdays'];
        $session = $request->session();
        $profileId = $session->get('profile_id');

        [$habitId, $profileId] = DB::transaction(function () use ($profileId, $habit, $weekdays): array {
            $timestamp = now();

            $profileId ??= DB::table('profiles')->insertGetId([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $habitId = DB::table('habits')->insertGetId([
                'profile_id' => $profileId,
                'title' => $habit['title'],
                'starts_on' => $habit['starts_on'],
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $schedule = [];
            foreach ($weekdays as $weekday) {
                $schedule[] = ['habit_id' => $habitId, 'weekday' => $weekday];
            }
            DB::table('habit_weekdays')->insert($schedule);

            return [$habitId, $profileId];
        });

        $session->put('profile_id', $profileId);

        return response()->json([
            'data' => [
                'id' => $habitId,
                'title' => $habit['title'],
                'starts_on' => $habit['starts_on'],
                'weekdays' => $weekdays,
            ],
        ], 201);
    }
}
