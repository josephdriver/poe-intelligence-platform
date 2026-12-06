<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class SourcePassages
{
    public function refresh(int $id): void
    {
        $source = DB::table('source_content')->find($id);
        if (! $source) {
            return;
        }
        $league = (string) config('market.league');
        $catalog = array_flip(app(MarketNames::class)->guideCatalog($league));
        $transcript = DB::table('video_transcripts')->where('content_id', $id)->first();
        $sections = ['metadata' => $source->title."\n".$source->body];
        if ($transcript) {
            $sections['transcript'] = $transcript->body;
        }
        $allowMetadata = in_array($source->creator, config('market.remote_sources'), true);
        $records = [];
        foreach ($sections as $section => $text) {
            $allowRemote = $section === 'transcript' ? (bool) $transcript->remote_allowed : $allowMetadata;
            $found = [];
            // Overlap covers a complete maximum-length excerpt across chunk boundaries.
            for ($offset = 0; $offset < mb_strlen($text); $offset += 9000) {
                $part = mb_substr($text, $offset, 10000);
                $result = app(CatalystAnalysis::class)->extractEvidence($part, array_keys($catalog), $allowRemote, true);
                foreach ($result['mentions'] as $mention) {
                    $name = $mention['item'];
                    $claim = GuideRoles::match($text, $name);
                    $role = $claim && str_contains($mention['excerpt'], $claim['excerpt']) ? $claim['role'] : 'unknown';
                    $row = ['content_id' => $id, 'league' => $league, 'section' => $section,
                        'item' => $catalog[$name], 'excerpt' => $mention['excerpt'], 'role' => $role, 'extractor' => $result['extractor']];
                    if (! isset($found[$name]) || $role !== 'unknown') {
                        $found[$name] = $row;
                    }
                }
            }
            array_push($records, ...array_values($found));
        }
        DB::transaction(function () use ($id, $source, $transcript, $records, $league) {
            $current = DB::table('source_content')->where('id', $id)->lockForUpdate()->first();
            $currentTranscript = DB::table('video_transcripts')->where('content_id', $id)->first();
            if (! $current || $current->body !== $source->body || $current->title !== $source->title || $currentTranscript != $transcript) {
                return;
            }
            DB::table('source_passages')->where(['content_id' => $id, 'league' => $league])->delete();
            if ($records) {
                DB::table('source_passages')->insert($records);
            }
        });
    }
}
