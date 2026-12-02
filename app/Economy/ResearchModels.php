<?php

namespace App\Economy;

use InvalidArgumentException;

final class ResearchModels
{
    /** Amounts share one denomination. Probabilities are explicitly supplied evidence. */
    public function craft(float $cost, array $outcomes): array
    {
        if ($cost <= 0 || ! $outcomes) {
            throw new InvalidArgumentException('Positive cost and outcomes required.');
        }
        $probability = $gross = $loss = 0.0;
        foreach ($outcomes as $outcome) {
            [$p,$value] = $outcome;
            if ($p < 0 || $p > 1 || $value < 0 || ! is_finite($value) || ! is_finite($p)) {
                throw new InvalidArgumentException('Invalid outcome.');
            }
            $gross += $p * $value;
            $probability += $p;
            if ($value < $cost) {
                $loss += $p;
            }
        }
        if (abs($probability - 1) > 0.00000001) {
            throw new InvalidArgumentException('Probabilities must sum to one.');
        }
        $variance = 0.0;
        foreach ($outcomes as [$p,$value]) {
            $variance += $p * ($value - $gross) ** 2;
        }

        return ['cost' => $cost, 'gross' => $gross, 'net' => $gross - $cost, 'return_pct' => 100 * ($gross / $cost - 1), 'variance' => $variance, 'loss_probability' => $loss];
    }

    /** Directed rates are units received per unit spent. Limit each leg by its input capacity. */
    public function cycles(array $edges, string $reference, float $capital, bool $wholeUnits = false): array
    {
        if ($capital <= 0) {
            throw new InvalidArgumentException('Positive capital required.');
        }
        $graph = [];
        $closing = [];
        foreach ($edges as $edge) {
            if ($edge['rate'] <= 0 || $edge['capacity'] <= 0 || $edge['slippage'] < 0 || $edge['slippage'] >= 1) {
                throw new InvalidArgumentException('Invalid conversion quote.');
            }
            $graph[$edge['from']][] = $edge;
            if ($edge['to'] === $reference) {
                $closing[$edge['from']][] = $edge;
            }
        }
        $routes = [];
        $walk = function (array $path, float $amount) use (&$walk, &$routes, $graph, $closing, $reference, $capital, $wholeUnits) {
            $edges = count($path) === 3 ? $closing : $graph;
            foreach ($edges[end($path)] ?? [] as $edge) {
                if ($amount > $edge['capacity']) {
                    continue;
                }
                $next = $edge['to'];
                $received = $amount * $edge['rate'] * (1 - $edge['slippage']);
                if ($wholeUnits) {
                    $received=floor($received);
                    if ($received<1) continue;
                }
                if ($next === $reference && count($path) > 1 && $received > $capital) {
                    $routes[] = ['path' => [...$path, $next], 'gross_after_slippage' => $received, 'net' => null, 'gold' => null, 'execution' => 'Unverified'];
                } elseif (count($path) < 3 && ! in_array($next, $path, true)) {
                    $walk([...$path, $next], $received);
                }
            }
        };
        $walk([$reference], $capital);

        return $routes;
    }
}
