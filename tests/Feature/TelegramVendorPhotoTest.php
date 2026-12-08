<?php

namespace Tests\Feature;

use App\Economy\TelegramVendorPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

final class TelegramVendorPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.telegram.org/bot123:fixture/getFile';

    private const FILE = 'https://api.telegram.org/file/bot123:fixture/photos/file_1.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.telegram_secret' => 'hook',
            'market.telegram_chat' => '123',
            'market.telegram_token' => '123:fixture',
        ]);
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
    }

    public function test_private_owner_photo_checks_a_keeper_once_with_no_trade_or_raw_id_saved(): void
    {
        config(['market.telegram_vendor_photos_enabled' => true]);
        $bytes = $this->png();
        $this->telegram($bytes);
        Process::fake(['*' => Process::result(output: "Quick Step\nRawhide Boots\nEvasion Rating: 25\nRequires: Level 12, 15 Dex\n20% increased Movement Speed\n")]);

        $this->photo(1, ['from' => ['id' => 999]])->assertForbidden();
        $this->photo(1, [], 'wrong')->assertForbidden();
        $this->photo(1, ['chat' => ['id' => 123, 'type' => 'group']])->assertForbidden();
        Http::assertNothingSent();
        $reply = $this->photo(1)->assertOk()->assertJsonPath('method', 'sendMessage')->json('text');
        $this->assertStringContainsString('Possible alt keeper', $reply);
        $this->assertStringContainsString('level 12 with 20%', $reply);
        $this->photo(1)->assertNoContent();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->url() === self::API && $request['file_id'] === 'large');
        Process::assertRanTimes(fn ($process) => $process->command === ['tesseract', 'stdin', 'stdout', '-l', 'eng', '--psm', '6'], 1);
        $this->assertDatabaseCount('trades', 0);
        $this->assertDatabaseCount('telegram_bug_reports', 0);
        $this->assertDatabaseHas('callback_receipts', ['receipt' => 'message:1']);
    }

    public function test_decorated_header_requires_matching_stats_and_a_named_base_on_the_second_read(): void
    {
        config(['market.telegram_vendor_photos_enabled' => true]);
        $this->telegram($this->png());
        $stats = "\nBoots\nRequires Level 16, 18 Dex, 18 Int\n20% increased Movement Speed";
        $border = "a Nomic’s Storm =\n(34 Strapped Boots Ee)";
        $clear = "Nomic’s Storm\nStrapped Boots";
        Process::fake(['*' => Process::sequence()
            ->push($border.$stats)->push($clear.$stats)
            ->push($border.$stats)->push($clear.str_replace('Level 16', 'Level 18', $stats))
            ->push($border.$stats)->push($border.$stats)]);

        $this->assertStringContainsString('level 16 with 20%', $this->photo(1)->json('text'));
        $this->photo(2)->assertJsonPath('text', TelegramVendorPhoto::RETRY);
        $this->photo(3)->assertJsonPath('text', TelegramVendorPhoto::RETRY);
        Process::assertRanTimes(fn ($process) => end($process->command) === '4', 3);
    }

    public function test_feature_is_off_by_default_and_does_not_steal_albums_or_bug_reports(): void
    {
        $this->photo(1)->assertNoContent();
        config(['market.telegram_vendor_photos_enabled' => true]);
        $this->photo(2, ['caption' => 'Bug in stash view'])->assertNoContent();
        $this->photo(3, ['media_group_id' => 'album'])->assertNoContent();
        $this->photo(4, ['forward_origin' => ['type' => 'user']])->assertNoContent();
        Http::assertNothingSent();
        Process::assertNothingRan();
    }

    public function test_ocr_without_matching_evidence_does_not_clear_item_for_sale(): void
    {
        config(['market.telegram_vendor_photos_enabled' => true]);
        $this->telegram($this->png());
        Process::fake(['*' => Process::sequence()
            ->push("Rawhide Boots\nEvasion Rating: 25\nRequires Level 12\n20% increased Movement Speed\nRequires Level 22")
            ->push("Rawhide Boots\nUnidentified\nRequires Level 12\n20% increased Movement Speed")
            ->push("Rawhide Boots\nEvasion Rating: 25\nRequires Level 42\n20% increased Movement Speed")
            ->push("Unknown Item\nEvasion Rating: 25\nRequires Level 12\n20% increased Movement Speed")
            ->push("Unknown Item\nEvasion Rating: 25\nRequires Level 12\n20% increased Movement Speed")]);
        foreach (range(1, 4) as $update) {
            $this->photo($update, ['caption' => 'Should I vendor this?'])->assertOk()->assertJsonPath('text', TelegramVendorPhoto::RETRY);
        }
    }

    public function test_untrusted_file_path_and_non_image_never_reach_decoder(): void
    {
        config(['market.telegram_vendor_photos_enabled' => true]);
        $bytes = str_repeat('x', 25);
        $ok = ['ok' => true, 'result' => ['file_size' => strlen($bytes), 'file_path' => 'photos/file_1.jpg']];
        Http::fake([
            self::API => Http::sequence()->push(['ok' => true, 'result' => ['file_size' => 25, 'file_path' => '../../token']])->push($ok),
            self::FILE => Http::response($bytes),
        ]);
        $this->photo(1)->assertOk()->assertJsonPath('text', TelegramVendorPhoto::RETRY);
        $this->photo(2)->assertOk()->assertJsonPath('text', TelegramVendorPhoto::RETRY);
        Http::assertSentCount(3);
        Process::assertNothingRan();
    }

    private function telegram(string $bytes): void
    {
        Http::fake([
            self::API => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/file_1.jpg', 'file_size' => strlen($bytes)]]),
            self::FILE => fn () => Http::response($bytes),
        ]);
    }

    private function photo(int $id, array $override = [], string $secret = 'hook')
    {
        return $this->postJson('/api/telegram/callback', [
            'update_id' => $id,
            'message' => array_replace([
                'chat' => ['type' => 'private', 'id' => 123],
                'from' => ['id' => 123],
                'photo' => [
                    ['file_id' => 'small', 'file_size' => 100, 'width' => 120, 'height' => 120],
                    ['file_id' => 'large', 'file_size' => 100, 'width' => 240, 'height' => 160],
                    ['file_id' => 'too_big', 'file_size' => 2_000_001, 'width' => 500, 'height' => 400],
                ],
            ], $override),
        ], ['X-Telegram-Bot-Api-Secret-Token' => $secret]);
    }

    private function png(): string
    {
        $chunk = fn (string $tag, string $data) => pack('N', strlen($data)).$tag.$data.pack('N', crc32($tag.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', 240, 160, 8, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat("\x00".str_repeat("\xff", 240), 160)))
            .$chunk('IEND', '');
    }
}
