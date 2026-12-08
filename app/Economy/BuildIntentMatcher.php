<?php

namespace App\Economy;

/** Local Model2Vec sentence embeddings for read-only guide questions and preferences. */
final class BuildIntentMatcher
{
    private array $vocabulary;

    private string $vectors;

    private int $width;

    private int $offset;

    public function __construct()
    {
        $folder = resource_path('models/potion');
        $this->vocabulary = array_flip(file("$folder/vocab.txt", FILE_IGNORE_NEW_LINES));
        $this->vectors = file_get_contents("$folder/model.safetensors");
        $length = unpack('P', substr($this->vectors, 0, 8))[1];
        $header = json_decode(substr($this->vectors, 8, $length), true, flags: JSON_THROW_ON_ERROR);
        $this->offset = 8 + $length + $header['embeddings']['data_offsets'][0];
        $this->width = $header['embeddings']['shape'][1];
    }

    /** Return a topic only when the closest example also beats the next topic. */
    public function topic(string $message, array $examples): ?string
    {
        $query = $this->embed($message);
        $scores = [];
        foreach ($examples as $topic => $phrases) {
            foreach ($phrases as $phrase) {
                $score = 0.0;
                foreach ($this->embed($phrase) as $i => $component) {
                    $score += $query[$i] * $component;
                }
                $scores[$topic] = max($scores[$topic] ?? -1, $score);
            }
        }
        arsort($scores);
        $rank = array_values($scores);

        return $rank && $rank[0] >= 0.56 && $rank[0] - ($rank[1] ?? 0) >= 0.045 ? array_key_first($scores) : null;
    }

    private function embed(string $sentence): array
    {
        preg_match_all('/[a-z0-9]+/', strtolower($sentence), $words);
        $sum = array_fill(0, $this->width, 0.0);
        foreach ($words[0] as $word) {
            $pieces = [];
            for ($start = 0; $start < strlen($word); $start = $end) {
                for ($end = strlen($word); $end > $start; $end--) {
                    $piece = ($start ? '##' : '').substr($word, $start, $end - $start);
                    if (isset($this->vocabulary[$piece])) {
                        $pieces[] = $this->vocabulary[$piece];
                        break;
                    }
                }
                if ($end === $start) {
                    continue 2;
                }
            }
            foreach ($pieces as $id) {
                $vector = unpack('g'.$this->width, $this->vectors, $this->offset + $id * $this->width * 4);
                foreach ($sum as $i => $value) {
                    $sum[$i] = $value + $vector[$i + 1];
                }
            }
        }
        $norm = sqrt(array_sum(array_map(fn ($n) => $n * $n, $sum))) ?: 1;

        return array_map(fn ($n) => $n / $norm, $sum);
    }
}
