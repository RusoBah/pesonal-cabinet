<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

        $category = self::TOPIC_CATEGORIES[$topic];
        $key = config('services.gnews.key');

        if (!$key) {
            return response()->json([
                'message' => 'Источник новостей ещё не настроен.',
            ], 503);
        }

        try {
            $articles = Cache::remember("news:gnews:ru:{$topic}", now()->addHours(2), function () use ($key, $category, $topic) {
                $articles = Http::acceptJson()
                    ->timeout(8)
                    ->get('https://gnews.io/api/v4/top-headlines', [
                        'apikey' => $key,
                        'lang' => 'ru',
                        'category' => $category,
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
        } catch (RequestException $exception) {
            Log::warning('GNews вернул ошибку', [
                'status' => $exception->response->status(),
            ]);

            return response()->json([
                'message' => 'Источник новостей временно недоступен.',
            ], 503);
        } catch (ConnectionException) {
            Log::warning('Не удалось подключиться к GNews');

            return response()->json([
                'message' => 'Источник новостей временно недоступен.',
            ], 503);
        }

        return response()->json(['data' => $articles]);
    }
}
