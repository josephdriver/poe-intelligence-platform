<?php

namespace App\Economy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

final class TelegramVendorPhoto
{
    private const MAX_BYTES = 2_000_000;

    private const MAX_PIXELS = 3_000_000;

    public const RETRY = 'I couldn’t verify the item from that photo. Send one cropped English tooltip showing the base, level requirement and modifiers, or paste the item text. Don’t vendor it based on this check.';

    /** Call only for an authenticated private owner message. */
    public function accepts(array $message): bool
    {
        $caption = $message['caption'] ?? '';

        return config('market.telegram_vendor_photos_enabled')
            && isset($message['photo'])
            && ! isset($message['media_group_id'])
            && ! isset($message['forward_origin'])
            && is_string($caption)
            && (trim($caption) === '' || preg_match('/\A(?:\/vendor|(?:anything here )?(?:should i|can i) vendor (?:this|it)[?.!]*|(?:item|vendor) check[?.!]*)\z/iu', trim($caption)) === 1);
    }

    public function review(mixed $photos): string
    {
        $token = config('market.telegram_token');
        $photo = $this->choosePhoto($photos);
        if (! is_string($token) || ! preg_match('/\A[0-9]{1,20}:[A-Za-z0-9_-]{1,128}\z/', $token) || ! $photo) {
            return self::RETRY;
        }

        try {
            $metadata = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(3)
                ->post('https://api.telegram.org/bot'.$token.'/getFile', ['file_id' => $photo['file_id']]);
            $path = $metadata->json('result.file_path');
            $size = $metadata->json('result.file_size');
            if (! $metadata->ok() || $metadata->json('ok') !== true
                || ! is_int($size) || $size < 1 || $size > self::MAX_BYTES
                || ! is_string($path) || ! preg_match('/\Aphotos\/[A-Za-z0-9_-]{1,128}\.(?:jpe?g|png)\z/i', $path)) {
                return self::RETRY;
            }
            $file = Http::withoutRedirecting()->connectTimeout(2)->timeout(3)
                ->withOptions(['stream' => true, 'read_timeout' => 2])
                ->get('https://api.telegram.org/file/bot'.$token.'/'.$path);
            $stream = $file->toPsrResponse()->getBody();
            try {
                $bytes = $file->ok() ? $this->readImage($stream, $size) : null;
            } finally {
                $stream->close();
            }

            $info = $bytes === null ? false : @getimagesizefromstring($bytes);
            if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
                || $info[0] !== $photo['width'] || $info[1] !== $photo['height']) {
                return self::RETRY;
            }

            $text = $this->ocr($bytes, 6);
            $stats = $this->bootStats($text);
            if ($stats === null) {
                return self::RETRY;
            }
            if (! $this->startsWithBoots($text)) {
                // Single-column segmentation can separate an ornate title border from the base name.
                $column = $this->ocr($bytes, 4);
                if (! $this->startsWithBoots($column) || $this->bootStats($column) !== $stats) {
                    return self::RETRY;
                }
            }

            [$level, $move] = $stats;

            return "Possible alt keeper: I read boots requiring level $level with $move% increased movement speed. Double-check those numbers on the tooltip. This isn’t a price check or a verdict on other gear.";
        } catch (ConnectionException|\Illuminate\Process\Exceptions\ProcessTimedOutException|RuntimeException) {
            // HTTP/decoder failures must not expose bot tokens, image contents or secrets.
            return self::RETRY;
        }
    }

    private function choosePhoto(mixed $photos): ?array
    {
        $best = null;
        foreach (is_array($photos) ? array_slice($photos, 0, 10) : [] as $photo) {
            if (! is_array($photo)) {
                continue;
            }
            $id = $photo['file_id'] ?? null;
            $size = $photo['file_size'] ?? null;
            $w = $photo['width'] ?? null;
            $h = $photo['height'] ?? null;
            if (! is_string($id) || ! preg_match('/\A[A-Za-z0-9_-]{1,256}\z/', $id)
                || ! is_int($size) || $size < 1 || $size > self::MAX_BYTES
                || ! is_int($w) || ! is_int($h) || $w < 120 || $h < 120 || $w > 2000 || $h > 2000
                || $w * $h > self::MAX_PIXELS) {
                continue;
            }
            if ($best === null || $w * $h > $best['width'] * $best['height']) {
                $best = $photo;
            }
        }

        return $best;
    }

    private function readImage(StreamInterface $stream, int $size): ?string
    {
        $bytes = '';
        $deadline = hrtime(true) + 3_000_000_000;
        while (! $stream->eof()) {
            if (hrtime(true) >= $deadline || strlen($bytes) > $size) {
                return null;
            }
            $chunk = $stream->read(min(8192, $size + 1 - strlen($bytes)));
            if ($chunk === '') {
                return $stream->eof() && strlen($bytes) === $size ? $bytes : null;
            }
            $bytes .= $chunk;
        }

        return strlen($bytes) === $size ? $bytes : null;
    }

    private function ocr(string $bytes, int $mode): string
    {
        $result = Process::timeout(4)->env(['OMP_THREAD_LIMIT' => '1'])->input($bytes)
            ->run(['tesseract', 'stdin', 'stdout', '-l', 'eng', '--psm', (string) $mode]);

        return $result->successful() ? $result->output() : '';
    }

    private function startsWithBoots(string $text): bool
    {
        $lines = preg_split('/\R/', trim(str_replace('’', "'", $text)));
        $lines = array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));
        $base = '/\A(?:[a-z][a-z \x27-]{0,49} )?boots\z/i';

        return count($lines) >= 4 && (preg_match($base, $lines[0])
            || (preg_match('/\A[a-z][a-z \x27-]{0,49}\z/i', $lines[0]) && preg_match($base, $lines[1])));
    }

    /** @return array{int, int}|null */
    private function bootStats(string $text): ?array
    {
        if (strlen($text) > 12000 || preg_match('/\bunidentified\b/i', $text)) {
            return null;
        }

        $text = implode("\n", array_map('trim', preg_split('/\R/', $text)));
        if (preg_match_all('/^Requires:? (?:Level )?(\d{1,3})(?:, [\d a-z,]+)?$/mi', $text, $levels, PREG_OFFSET_CAPTURE) !== 1
            || preg_match_all('/^(\d{1,2})% increased Movement Speed$/mi', $text, $speed, PREG_OFFSET_CAPTURE) !== 1
            || $levels[0][0][1] >= $speed[0][0][1]) {
            return null;
        }

        $level = (int) $levels[1][0][0];
        $move = (int) $speed[1][0][0];
        if ($level < 1 || $level > 20 || $move < 15) {
            return null;
        }

        return [$level, $move];
    }
}
