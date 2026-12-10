<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NewsController extends Controller
{
    private const TOPIC_CATEGORIES = [
        'technology' => 'technology',
        'science' => 'science',
        'culture' => 'entertainment',
        'sports' => 'sports',
        'business' => 'business',
    ];

    public function index(Request $request): JsonResponse
    {
        $topic = $request->query('topic', 'technology');

        if (! is_string($topic) || ! isset(self::TOPIC_CATEGORIES[$topic])) {
            return response()->json(['message' => 'Неизвестная тема новостей.'], 422);
        }

        return $this->newsResponse(fn () => $this->articlesForTopic($topic));
    }

    public function feed(Request $request): JsonResponse
    {
        return $this->newsResponse(function () use ($request): array {
            $profileId = $request->session()->get('profile_id');
            $profile = $profileId === null
                ? null
                : DB::table('profiles')->find($profileId, ['interests']);
            $interests = isset($profile->interests)
                ? json_decode($profile->interests, true, 512, JSON_THROW_ON_ERROR)
                : [];

            $technologyCached = Cache::has($this->topicCacheKey('technology'));
            $technology = $this->articlesForTopic('technology');

            if (! $technologyCached && ! Cache::has($this->topicCacheKey('science'))) {
                sleep(1);
            }

            $articles = [...$technology, ...$this->articlesForTopic('science')];

            return collect($articles)
                ->map(function (array $article) use ($interests): array {
                    $matchesInterest = in_array($article['topic'], $interests, true);

                    return [
                        ...$article,
                        'matches_interest' => $matchesInterest,
                        'reason' => $matchesInterest ? 'profile_interest' : null,
                    ];
                })
                ->sortBy([
                    ['matches_interest', 'desc'],
                    ['published_at', 'desc'],
                ])
                ->unique('url', true)
                ->values()
                ->all();
        });
    }

    private function newsResponse(callable $loadArticles): JsonResponse
    {

        if (! config('services.gnews.key')) {
            return response()->json([
                'message' => 'Источник новостей ещё не настроен.',
            ], 503);
        }

        try {
            $articles = $loadArticles();
        } catch (RequestException $exception) {
            Log::warning('GNews вернул ошибку', [
                'status' => $exception->response->status(),
            ]);
        } catch (ConnectionException) {
            Log::warning('Не удалось подключиться к GNews');
        }

        if (! isset($articles)) {
            return response()->json([
                'message' => 'Источник новостей временно недоступен.',
            ], 503);
        }

        return response()->json(['data' => $articles]);
    }

    private function topicCacheKey(string $topic): string
    {
        return "news:gnews:ru:{$topic}";
    }

    private function articlesForTopic(string $topic): array
    {
        return Cache::remember($this->topicCacheKey($topic), now()->addHours(2), function () use ($topic): array {
            $articles = Http::acceptJson()
                ->timeout(8)
                ->get('https://gnews.io/api/v4/top-headlines', [
                    'apikey' => config('services.gnews.key'),
                    'lang' => 'ru',
                    'category' => self::TOPIC_CATEGORIES[$topic],
                    'max' => 10,
                ])
                ->throw()
                ->json('articles', []);

            return array_map(fn(array $article) => [
                'title' => $article['title'],
                'url' => $article['url'],
                'source' => $article['source']['name'],
                'published_at' => $article['publishedAt'],
                'topic' => $topic,
            ], $articles);
        });
    }
}
