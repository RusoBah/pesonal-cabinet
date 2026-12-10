<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

            $reactions = $profileId === null
                ? collect()
                : DB::table('news_reactions')
                    ->where('profile_id', $profileId)
                    ->get(['article_id', 'topic', 'reaction']);

            $reactionsByArticle = $reactions->pluck('reaction', 'article_id');

            $topicWeights = $reactions
                ->groupBy('topic')
                ->map(function ($topicReactions): int {
                    $balance = $topicReactions->sum(
                        fn ($row) => $row->reaction === 'like' ? 1 : -1,
                    );

                    return max(-3, min(3, $balance));
                });

            $articles = [];
            foreach (array_keys(self::TOPIC_CATEGORIES) as $topic) {
                array_push($articles, ...$this->articlesForTopic($topic));
            }

            return collect($articles)
                ->map(function (array $article) use ($interests, $topicWeights, $reactionsByArticle): array {
                    $matchesInterest = in_array($article['topic'], $interests, true);
                    $interestScore = $matchesInterest ? 2 : 0;
                    $reactionScore = $topicWeights->get($article['topic'], 0);

                    return [
                        ...$article,
                        'matches_interest' => $matchesInterest,
                        'reason' => $matchesInterest ? 'profile_interest' : null,
                        'reaction' => $reactionsByArticle->get($article['id']),
                        'score' => $interestScore + $reactionScore,
                        'score_breakdown' => [
                            'interest' => $interestScore,
                            'reactions' => $reactionScore,
                        ],
                    ];
                })
                ->sortBy([
                    ['score', 'desc'],
                    ['published_at', 'desc'],
                ])
                ->unique('url', true)
                ->values()
                ->all();
        });
    }

    public function react(Request $request, string $articleId): JsonResponse
    {
        $validated = $request->validate([
            'reaction' => ['required', 'string', 'in:like,dislike'],
        ]);

        $article = null;

        foreach (array_keys(self::TOPIC_CATEGORIES) as $topic) {
            $articles = config('services.gnews.mode') === 'demo'
                ? $this->articlesForTopic($topic)
                : Cache::get($this->topicCacheKey($topic), []);
            $article = collect($articles)->firstWhere('id', $articleId);

            if ($article !== null) {
                break;
            }
        }

        if ($article === null) {
            return response()->json(['message' => 'Новость не найдена. Обнови ленту.'], 404);
        }

        $session = $request->session();
        $profileId = $session->get('profile_id');

        $profileId = DB::transaction(function () use ($profileId, $article, $validated) {
            $now = now();

            $profileId ??= DB::table('profiles')->insertGetId([
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('news_reactions')->upsert(
                [[
                    'profile_id' => $profileId,
                    'article_id' => $article['id'],
                    'topic' => $article['topic'],
                    'reaction' => $validated['reaction'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['profile_id', 'article_id'],
                ['reaction', 'updated_at'],
            );

            return $profileId;
        });

        $session->put('profile_id', $profileId);

        return response()->json([
            'data' => [
                'article_id' => $articleId,
                'reaction' => $validated['reaction'],
            ],
        ]);
    }

    public function resetReactions(Request $request): Response
    {
        $profileId = $request->session()->get('profile_id');

        if ($profileId !== null) {
            DB::table('news_reactions')
                ->where('profile_id', $profileId)
                ->delete();
        }

        return response()->noContent();
    }

    private function newsResponse(callable $loadArticles): JsonResponse
    {

        if (config('services.gnews.mode') !== 'demo' && ! config('services.gnews.key')) {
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
        } catch (LockTimeoutException|ConnectionException) {
            Log::warning('Не удалось подключиться к GNews');
        }

        if (! isset($articles)) {
            return response()->json([
                'message' => 'Источник новостей временно недоступен.',
            ], 503);
        }

        return response()->json([
            'data' => $articles,
            'mode' => config('services.gnews.mode'),
        ]);
    }

    private function topicCacheKey(string $topic): string
    {
        return "news:gnews:v2:ru:{$topic}";
    }

    private function articlesForTopic(string $topic): array
    {
        if (config('services.gnews.mode') === 'demo') {
            $articles = require resource_path('data/news.php');

            return array_map(fn (array $article): array => [
                ...$article,
                'id' => hash('sha256', $article['url']),
            ], $articles[$topic] ?? []);
        }

        $key = $this->topicCacheKey($topic);
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        return Cache::lock('news:gnews:request', 15)->block(12, function () use ($key, $topic): array {
            return Cache::remember($key, now()->addHours(2), fn () => $this->fetchTopic($topic));
        });
    }

    private function fetchTopic(string $topic): array
    {
        if (Cache::has('news:gnews:recent-request')) {
            sleep(1);
        }
        Cache::put('news:gnews:recent-request', true, 2);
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

        return array_map(fn (array $article) => [
            'title' => $article['title'],
            'url' => $article['url'],
            'id' => hash('sha256', $article['url']),
            'source' => $article['source']['name'],
            'published_at' => $article['publishedAt'],
            'topic' => $topic,
        ], $articles);
    }
}
