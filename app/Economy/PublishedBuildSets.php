<?php

namespace App\Economy;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PublishedBuildSets
{
    public function read(string $url, string $patch, float $deadline): array
    {
        if (!preg_match('~^https://pobb\.in/[a-zA-Z0-9_-]{4,40}$~D', $url) || $deadline - microtime(true) < 0.3) {
            return [];
        }
        try {
            $r = Http::withoutRedirecting()->connectTimeout(2)->timeout(min(3, $deadline - microtime(true)))->get($url.'/raw');
        } catch (ConnectionException) {
            return [];
        }
        if (! $r->ok() || strlen($r->body()) > 180000) {
            return [];
        }
        $compressed = base64_decode(strtr(trim($r->body()), '-_', '+/'), true);
        $xml = $compressed === false ? false : @gzuncompress($compressed, 2500000);
        $d = new DOMDocument;
        if (! $xml || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) || ! @$d->loadXML($xml, LIBXML_NONET) || $d->documentElement->tagName !== 'PathOfBuilding') {
            return [];
        }
        $x = new DOMXPath($d);
        $specs = $x->query('/PathOfBuilding/Tree/Spec');
        $versions = [];
        foreach ($specs as $spec) {
            $versions[] = str_replace('_', '.', $spec->getAttribute('treeVersion'));
        }
        if (array_values(array_unique($versions)) !== [$patch]) {
            return [['type' => 'version', 'title' => 'Linked PoB tree '.implode(', ', array_unique($versions)).' differs from written guide '.$patch.'.', 'source' => $url]];
        }
        $sets = [];
        foreach ($specs as $spec) {
            $title = $spec->getAttribute('title');
            if (preg_match('/^Act (\d+)\b/i', $title, $m) || preg_match('/^early maps/i', $title)) {
                $sets[] = ['type' => 'tree', 'title' => $title, 'act' => isset($m[1]) ? (int) $m[1] : null, 'source' => $url];
            }
        }
        foreach ($x->query('/PathOfBuilding/Skills/SkillSet') as $set) {
            $title = $set->getAttribute('title');
            $range = preg_match('/^levels? (\d+)\s*[-–]\s*(\d+)/iu', $title, $m);
            if (! $range && ! preg_match('/^early (maps|endgame)/i', $title)) {
                continue;
            }
            $links = [];
            foreach ($x->query('./Skill[not(@enabled="false")]', $set) as $group) {
                $gems = [];
                foreach ($x->query('./Gem[not(@enabled="false")]', $group) as $gem) {
                    $name = trim($gem->getAttribute('nameSpec'));
                    if ($name !== '') {
                        $gems[] = $name;
                    }
                }
                if ($gems) {
                    $links[] = implode(' + ', array_slice($gems, 0, 6));
                }
            }
            if ($links) {
                $sets[] = ['type' => 'gems', 'title' => $title, 'min' => $range ? (int) $m[1] : null,
                    'max' => $range ? (int) $m[2] : null, 'links' => array_slice($links, 0, 3), 'source' => $url];
            }
        }
        foreach ($x->query('/PathOfBuilding/Items/ItemSet') as $set) {
            $title = $set->getAttribute('title');
            if (! preg_match('/^(level[l]?ing|early maps|early endgame)\b/i', $title, $m)) {
                continue;
            }
            $slots = [];
            foreach (['Weapon 1','Body Armour','Boots'] as $slot) {
                $id = $x->evaluate('string(./Slot[@name="'.$slot.'"]/@itemId)', $set);
                if (! ctype_digit($id) || (int) $id < 1) {
                    continue;
                }
                $raw = trim($x->evaluate('string(/PathOfBuilding/Items/Item[@id="'.$id.'"])'));
                $lines = preg_split('/\R/u', $raw);
                if (count($lines) >= 3 && preg_match('/^Rarity:\s*(rare|unique)$/i', trim($lines[0]))) {
                    $slots[] = "$slot · ".trim($lines[2]);
                }
            }
            if ($slots) {
                $sets[] = ['type' => 'gear', 'title' => $title, 'maps' => str_starts_with(strtolower($title), 'early'), 'slots' => $slots,'source' => $url];
            }
        }
        return $sets;
    }

    public function advice(array $sets, ?int $act, ?int $level, bool $maps, string $topic): string
    {
        $lines = [];
        $tree = null;
        $skill = null;
        foreach ($sets as $set) {
            if ($set['type'] === 'version') {
                return $set['title']."\n".$set['source'];
            }
            if ($set['type'] === 'tree' && ($maps ? $set['act'] === null : $act && $set['act'] !== null && $set['act'] <= $act)
                && ($tree === null || $set['act'] > $tree['act'])) {
                $tree = $set;
            }
            if ($set['type'] === 'gems' && ($maps ? $set['min'] === null : $level && $set['min'] !== null && $level >= $set['min'] && $level <= $set['max'])) {
                $skill = $set;
            }
            if ($set['type'] === 'gear' && $set['maps'] === $maps && in_array($topic, ['gear','overview'], true)) {
                $lines[] = "Guide gear examples ({$set['title']}): ".implode(', ', $set['slots']).'. Check each item’s level requirement.';
            }
        }
        if ($skill && in_array($topic, ['gems','overview'], true)) {
            array_unshift($lines, "Guide gem set · {$skill['title']}\n".implode("\n", $skill['links']));
        }
        if ($tree && in_array($topic, ['tree','overview'], true)) {
            $lines[] = "Guide passive checkpoint · {$tree['title']}.";
        }
        return $lines ? implode("\n", $lines)."\n".$sets[0]['source'] : '';
    }
}
