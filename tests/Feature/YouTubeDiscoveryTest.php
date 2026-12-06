<?php

namespace Tests\Feature;

use App\Economy\YouTubeDiscovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class YouTubeDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_upload_metadata_only(): void
    {
        $channel = 'UC'.str_repeat('a', 22);
        Http::fake(['*/channels?*' => Http::response(['items' => [['contentDetails' => ['relatedPlaylists' => ['uploads' => 'uploads']]]]]), '*/playlistItems?*' => Http::response(['items' => [['contentDetails' => ['videoId' => 'video123456']]]]), '*/videos?*' => Http::response(['items' => [['id' => 'video123456', 'snippet' => ['channelId' => $channel, 'title' => 'Campaign build', 'description' => 'Uses Storm Rune', 'publishedAt' => now()->subHour()->toIso8601String()], 'statistics' => ['viewCount' => '12']]]])]);
        $this->assertSame(1, (new YouTubeDiscovery)->poll($channel, 'fixture'));
        $this->assertDatabaseHas('source_content', ['creator' => 'youtube:'.$channel, 'title' => 'Campaign build']);
        $this->assertSame(0, (new YouTubeDiscovery)->poll($channel, 'fixture'));
        Http::assertSentCount(3);
        $this->travel(7)->hours();
        $this->assertSame(0, (new YouTubeDiscovery)->poll($channel, 'fixture'));
        $this->assertDatabaseCount('source_content', 1);
        Http::assertSentCount(5);
    }
}
