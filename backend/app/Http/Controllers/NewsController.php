<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NewsController extends Controller
{
    public function index(): JsonResponse
    {
        $key = config('services.gnews.key');

        if (!$key) {
            return response()->json([
                'message' => 'Источник новостей ещё не настроен.',
            ], 503);
        }

        try {
            $articles = Cache::remember('news:gnews:ru:technology', now()->addHours(2), function () use ($key) {
                $articles = Http::acceptJson()
                    ->timeout(8)
                    ->get('https://gnews.io/api/v4/top-headlines', [
                        'apikey' => $key,
                        'lang' => 'ru',
                        'category' => 'technology',
                        'max' => 10,
                    ])
                    ->throw()
                    ->json('articles', []);

                return array_map(fn(array $article) => [
                    'title' => $article['title'],
                    'url' => $article['url'],
                    'source' => $article['source']['name'],
                    'published_at' => $article['publishedAt'],
                    'topic' => 'technology',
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
