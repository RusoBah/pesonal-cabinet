<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHabitRequest;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\JoinClause;

class HabitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'];
        $weekday = (int) (new DateTimeImmutable($date))->format('N');
        $profileId = $request->session()->get('profile_id');
        
        if ($profileId === null){
            return response()->json(['data' => []]);
        }

        $habits = DB::table('habits as h')
            ->join('habit_weekdays as w', 'w.habit_id', '=', 'h.id')
            ->leftJoin('habit_completions as c', function (JoinClause $join) use ($date): void {
                $join->on('c.habit_id', '=', 'h.id')
                    ->where('c.completed_on', '=', $date);
            })
            ->where('h.profile_id', $profileId)
            ->where('h.starts_on', '<=', $date)
            ->where('w.weekday', $weekday)
            ->orderBy('h.id')
            ->get(['h.id', 'h.title', 'c.completed_on']);

        return response()->json([
                'data' => $habits->map(fn ($habit) => [
                'id' => $habit->id,
                'title' => $habit->title,
                'completed' => $habit->completed_on !== null,
            ]),
        ]);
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

    public function complete(Request $request, int $habitId): JsonResponse|Response
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'];
        $weekday = (int) (new DateTimeImmutable($date))->format('N');
        $profileId = $request->session()->get('profile_id');
        
        if ($profileId === null) {
            return response()->view('errors.404', [], 404);
        }

        $habit = DB::table('habits')
            ->where('id', $habitId)
            ->where('profile_id', $profileId)
            ->first(['starts_on']);

        if ($habit === null) {
            return response()->view('errors.404', [], 404);
        }

        if ($date < $habit->starts_on || ! DB::table('habit_weekdays')
            ->where('habit_id', $habitId)
            ->where('weekday', $weekday)
            ->exists()) {
            return response()->json(['message' => 'Привычка не запланирована на эту дату'], 422);
        }

        if ($request->isMethod('DELETE')) {
            DB::transaction(function () use ($habitId, $date): void {
                DB::table('habit_completions')
                    ->where('habit_id', $habitId)
                    ->where('completed_on', $date)
                    ->delete();
            });

            return response()->json(['data' => ['completed' => false]]);
        }

        DB::table('habit_completions')->upsert(
            [['habit_id' => $habitId, 'completed_on' => $date]],
            ['habit_id', 'completed_on'],
            ['completed_on'],
        );

        return response()->json(['data' => ['completed' => true]]);
    }
}
