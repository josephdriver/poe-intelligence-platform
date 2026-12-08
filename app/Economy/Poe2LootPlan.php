<?php

namespace App\Economy;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** An explainable proposal. It never publishes, installs or sends a notification. */
final class Poe2LootPlan
{
    private const COLOURS = [
        'premium' => ['Yellow Star', '255 205 48', '5', 'Gold: exceptional traded currency'],
        'valuable' => ['Pink Star', '255 110 190', '6', 'Pink: high-value traded currency'],
        'build' => ['Green Diamond', '120 255 150', '3', 'Green: base watched for at least one build'],
        'trend' => ['Orange Triangle', '255 154 65', '2', 'Orange: rising price, verify before buying'],
    ];

    public function preview(array $input, ?array $previous = null): array
    {
        $scope = [
            'game' => $input['game'] ?? '',
            'league' => $this->label($input['league'] ?? null),
            'patch' => $this->label($input['patch'] ?? null),
        ];
        if ($scope['game'] !== 'poe2') {
            throw new InvalidArgumentException('This filter compiler is for PoE 2 only.');
        }
        $characters = $this->list($input['characters'] ?? [], 12);
        $market = $input['market'] ?? null;
        if ($market !== null && (! is_array($market) || count(array_intersect_key($market, $scope)) !== count($scope) || array_replace($scope, array_intersect_key($market, $scope)) !== $scope
            || ! in_array($market['origin'] ?? null, ['observed', 'fixture'], true)
            || ($market['source'] ?? null) !== 'ggg-hourly' || ($market['denomination'] ?? null) !== 'divine')) {
            throw new InvalidArgumentException('Market evidence must match game, league and patch, use GGG hourly data and be denominated in Divine Orbs.');
        }

        $rules = [];
        $builds = [];
        foreach ($characters as $character) {
            if (! is_array($character)) {
                throw new InvalidArgumentException('Invalid character entry.');
            }
            $name = $this->label($character['name'] ?? null);
            $key = mb_strtolower($name);
            $build = $this->label($character['build'] ?? null);
            $level = $this->between($character['level'] ?? null, 1, 100);
            if (isset($builds[$key])) {
                throw new InvalidArgumentException('Character names must be unique within the active league.');
            }
            $builds[$key] = ['name' => $name, 'build' => $build, 'level' => $level];
            foreach ($this->list($character['targets'] ?? [], 12) as $target) {
                if (! is_array($target)) {
                    throw new InvalidArgumentException('Invalid build target.');
                }
                $base = $this->label($target['base'] ?? null);
                $from = $this->between($target['from_level'] ?? 1, 1, 100);
                $until = $this->between($target['until_level'] ?? 100, $from, 100);
                $itemLevel = $this->between($target['min_item_level'] ?? 1, 1, 100);
                if ($level < $from || $level > $until) {
                    continue;
                }
                $id = 'build:'.$base;
                $rules[$id] ??= ['category' => 'build', 'base' => $base, 'min_item_level' => $itemLevel, 'for' => []];
                $rules[$id]['min_item_level'] = min($itemLevel, $rules[$id]['min_item_level']);
                $rules[$id]['for'][$key] = ['character' => $name, 'build' => $build, 'minimum_item_level' => $itemLevel];
            }
        }
        ksort($builds);
        foreach ($rules as &$rule) {
            ksort($rule['for']);
        }
        unset($rule);

        $observed = $market === null ? null : $this->time($market['observed_at'] ?? null);
        $now = now('UTC')->getTimestamp();
        if ($observed !== null && $observed > $now) {
            throw new InvalidArgumentException('A market observation cannot be in the future.');
        }
        $fresh = $observed !== null && ($now - $observed) < 6 * 3600;
        if ($fresh) {
            foreach ($this->list($market['items'] ?? [], 48) as $item) {
                if (! is_array($item) || ($item['kind'] ?? null) !== 'currency') {
                    continue; // No market valuation by shared unique base or unknown rare rolls.
                }
                $base = $this->label($item['base'] ?? null);
                $price = $this->positive($item['current'] ?? null);
                $prior = $this->positive($item['prior'] ?? null);
                $units = $this->between($item['units'] ?? null, 0, 100000000);
                if ($units < 10) {
                    continue;
                }
                $category = match (true) {
                    $price >= 10 => 'premium',
                    $price >= 1 => 'valuable',
                    $price >= $prior * 1.20 => 'trend',
                    default => null,
                };
                if ($category !== null) {
                    $id = 'market:'.$base;
                    if (isset($rules[$id])) {
                        throw new InvalidArgumentException('Market evidence must have one record per exact currency base.');
                    }
                    $rules[$id] = compact('category', 'base', 'price', 'prior', 'units');
                }
            }
        }
        ksort($rules);
        $snapshot = ['scope' => $scope, 'characters' => $builds, 'rule_keys' => $this->ruleKeys($rules)];
        $reasons = $this->changes($previous, $snapshot);
        if ($market !== null && ! $fresh) {
            $reasons[] = 'Market evidence is stale; refresh data before trusting currency cues.';
        }
        $filter = $this->render($rules, ($market['origin'] ?? null) === 'fixture');
        $legend = array_map(fn ($style) => $style[3], self::COLOURS);

        return [
            'snapshot' => $snapshot,
            'refresh_reasons' => $reasons,
            'refresh_needed' => $reasons !== [],
            'refresh_key' => $reasons === [] ? null : hash('sha256', json_encode([$scope, $snapshot['rule_keys'], $reasons], JSON_THROW_ON_ERROR)),
            'market_status' => $market === null ? 'missing' : ($fresh ? 'fresh' : 'stale'),
            'market_observed_at' => $market['observed_at'] ?? null,
            'market_origin' => $market['origin'] ?? null,
            'legend' => $legend,
            'highlights' => array_values($rules),
            'filter_prefix' => $filter,
        ];
    }

    private function ruleKeys(array $rules): array
    {
        return array_map(fn ($r) => array_diff_key($r, array_flip(['price', 'prior', 'units'])), $rules);
    }

    private function changes(?array $previous, array $snapshot): array
    {
        if ($previous === null) {
            return ['No previous reviewed filter for this scope.'];
        }
        if (($previous['scope'] ?? null) !== $snapshot['scope']) {
            return ['Game, league or patch changed; review the new scope.'];
        }

        $reasons = [];
        $before = $previous['characters'] ?? [];
        $after = $snapshot['characters'];
        if (! is_array($before) || array_keys($before) !== array_keys($after)) {
            $reasons[] = 'Active character list changed.';
        } else {
            foreach ($after as $key => $character) {
                $prior = $before[$key] ?? [];
                if (! is_array($prior) || ($prior['build'] ?? null) !== $character['build']) {
                    $reasons[] = 'A selected build changed.';
                    break;
                }
                if (! is_int($prior['level'] ?? null) || abs($prior['level'] - $character['level']) >= 5) {
                    $reasons[] = 'A character moved at least five levels since the reviewed filter.';
                    break;
                }
            }
        }
        $beforeRules = $previous['rule_keys'] ?? [];
        if (! is_array($beforeRules)) {
            $beforeRules = [];
        }
        foreach ($snapshot['rule_keys'] as $key => $rule) {
            if (($beforeRules[$key] ?? null) !== $rule) {
                $reasons[] = (isset($beforeRules[$key]) ? 'Changed: ' : 'Added: ').$rule['base'].' ('.$rule['category'].').';
            }
        }
        foreach (array_diff_key($beforeRules, $snapshot['rule_keys']) as $key => $rule) {
            $reasons[] = 'Removed watch: '.$this->label($rule['base'] ?? null).'.';
        }

        return $reasons;
    }

    private function render(array $rules, bool $fixture): string
    {
        $blocks = ['# PoE 2 Dynamic Loot Watch | Review-only prefix.'];
        if ($fixture) {
            $blocks[] = '# SYNTHETIC market sample: do not install this file as live advice.';
        }
        foreach (self::COLOURS as $category => [$icon, $rgb, $sound, $legend]) {
            foreach ($rules as $rule) {
                if ($rule['category'] !== $category) {
                    continue;
                }
                $condition = '    BaseType == "'.$rule['base'].'"';
                // Restrict market cues to the Currency item class; stackable
                // non-currency classes and rare/unique bases are separate.
                $type = $category === 'build' ? "    Rarity Normal Magic Rare\n    ItemLevel >= {$rule['min_item_level']}" : '    Class == "Stackable Currency"';
                $blocks[] = "# {$legend}.\nShow\n{$condition}\n{$type}\n    SetFontSize 42\n    SetBorderColor {$rgb} 255\n    PlayAlertSound {$sound} 175\n    MinimapIcon 1 {$icon}";
            }
        }
        $blocks[] = '# End of prefix. Append a copy of your existing PoE 2 filter here.';

        return implode("\n\n", $blocks)."\n";
    }

    private function label(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 80 || trim($value) !== $value
            || ! preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} .’\x{27},()\-]*\z/u', $value)) {
            throw new InvalidArgumentException('Use a valid game label or exact base name without quotes or line breaks.');
        }

        return $value;
    }

    private function list(mixed $value, int $limit): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > $limit) {
            throw new InvalidArgumentException('Expected a bounded list of watch entries.');
        }

        return $value;
    }

    private function between(mixed $value, int $min, int $max): int
    {
        if (! is_int($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException('A watch threshold is outside its supported range.');
        }

        return $value;
    }

    private function positive(mixed $value): float
    {
        if ((! is_int($value) && ! is_float($value)) || ! is_finite($value) || $value <= 0) {
            throw new InvalidArgumentException('Market prices must be positive finite numbers.');
        }

        return (float) $value;
    }

    private function time(mixed $value): int
    {
        $format = 'Y-m-d\\TH:i:s\\Z';
        $time = is_string($value) ? DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC')) : false;
        if (! $time || $time->format($format) !== $value) {
            throw new InvalidArgumentException('Supply market observation time as ISO UTC (YYYY-MM-DDTHH:MM:SSZ).');
        }

        return $time->getTimestamp();
    }
}
