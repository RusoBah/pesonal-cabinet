<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_ranks_interests_and_resets_reactions_for_every_topic(): void
    {
        config(['services.gnews.mode' => 'demo', 'services.gnews.key' => null]);
        Http::preventStrayRequests();

        foreach (['technology', 'science', 'business', 'sports', 'culture'] as $topic) {
            $this->putJson('/api/profile', ['interests' => [$topic], 'birth_date' => null])->assertOk();
            $feed = $this->getJson('/api/news/feed')->assertOk()->json('data');
            $matches = array_values(array_filter($feed, fn ($item) => $item['topic'] === $topic));
            $this->assertNotEmpty($matches);
            $this->assertSame($matches, array_slice($feed, 0, count($matches)));
            $this->assertSame('profile_interest', $feed[0]['reason']);

            $this->putJson('/api/news/reactions/'.$feed[0]['id'], ['reaction' => 'like'])->assertOk();
            $this->getJson('/api/news/feed')->assertJsonPath('data.0.reaction', 'like')
                ->assertJsonPath('data.0.score_breakdown.reactions', 1);
            $this->deleteJson('/api/news/reactions')->assertNoContent();
            $this->getJson('/api/news/feed')->assertJsonPath('data.0.reaction', null)
                ->assertJsonPath('data.0.score_breakdown.reactions', 0)
                ->assertJsonPath('data.0.reason', 'profile_interest');
        }
    }

    public function test_live_feed_spaces_requests_and_reuses_all_five_cached_categories(): void
    {
        config(['services.gnews.mode' => 'live', 'services.gnews.key' => 'test']);
        $calls = [];
        Http::fake(function ($request) use (&$calls) {
            $calls[$request['category']] = microtime(true);

            return Http::response(['articles' => []]);
        });
        $this->getJson('/api/news/feed')->assertOk();
        $this->getJson('/api/news/feed')->assertOk();
        Http::assertSentCount(5);
        $this->assertSame(['technology', 'science', 'entertainment', 'sports', 'business'], array_keys($calls));
        $times = array_values($calls);
        for ($i = 1; $i < count($times); $i++) {
            $this->assertGreaterThanOrEqual(0.99, $times[$i] - $times[$i - 1]);
        }
    }

    public function test_source_failure_returns_a_readable_message(): void
    {
        config(['services.gnews.mode' => 'live', 'services.gnews.key' => 'test']);
        Http::fake(['*' => Http::response([], 429)]);
        $this->getJson('/api/news/feed')->assertStatus(503)
            ->assertJsonPath('message', 'Источник новостей временно недоступен.');
    }
}
