<?php

namespace App\Http\Controllers;

use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    private const INTERESTS = [
        'technology',
        'science',
        'culture',
        'sports',
        'business',
    ];

    public function show(Request $request): JsonResponse
    {
        $profileId = $request->session()->get('profile_id');

        $profile = $profileId === null
            ? null
            : DB::table('profiles')->find($profileId, ['birth_date', 'interests']);

        $interests = isset($profile->interests)
            ? json_decode($profile->interests, true, 512, JSON_THROW_ON_ERROR)
            : [];

        return $this->profileResponse($profile?->birth_date, $interests);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'birth_date' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'interests' => ['present', 'array', 'list', 'max:5'],
            'interests.*' => ['required', 'string', 'distinct', Rule::in(self::INTERESTS)],
        ]);

        $session = $request->session();
        $profileId = $session->get('profile_id');

        $values = [
            'birth_date' => $validated['birth_date'],
            'interests' => json_encode($validated['interests'], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];

        if ($profileId === null || ! DB::table('profiles')->where('id', $profileId)->exists()) {
            $profileId = DB::table('profiles')->insertGetId([
                ...$values,
                'created_at' => $values['updated_at'],
            ]);

            $session->put('profile_id', $profileId);
        } else {
            DB::table('profiles')->where('id', $profileId)->update($values);
        }

        return $this->profileResponse($validated['birth_date'], $validated['interests']);
    }

    private function profileResponse(?string $birthDate, array $interests): JsonResponse
    {
        $birthday = $birthDate === null ? null : new DateTimeImmutable($birthDate);

        return response()->json([
            'data' => [
                'birth_date' => $birthDate,
                'interests' => $interests,
                'age' => $birthday?->diff(new DateTimeImmutable('today'))->y,
                'zodiac_sign' => $birthday === null ? null : $this->zodiacSign($birthday),
            ],
        ]);
    }

    private function zodiacSign(DateTimeImmutable $birthday): string
    {
        $monthAndDay = (int) $birthday->format('md');

        return match (true) {
            $monthAndDay < 120 => 'capricorn',
            $monthAndDay < 219 => 'aquarius',
            $monthAndDay < 321 => 'pisces',
            $monthAndDay < 420 => 'aries',
            $monthAndDay < 521 => 'taurus',
            $monthAndDay < 621 => 'gemini',
            $monthAndDay < 723 => 'cancer',
            $monthAndDay < 823 => 'leo',
            $monthAndDay < 923 => 'virgo',
            $monthAndDay < 1023 => 'libra',
            $monthAndDay < 1122 => 'scorpio',
            $monthAndDay < 1222 => 'sagittarius',
            default => 'capricorn',
        };
    }
}
