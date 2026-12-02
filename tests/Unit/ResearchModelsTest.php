<?php

namespace Tests\Unit;

use App\Economy\ResearchModels;
use PHPUnit\Framework\TestCase;

final class ResearchModelsTest extends TestCase
{
    public function test_craft_distribution(): void
    {
        $r = (new ResearchModels)->craft(5, [[0.5, 2], [0.5, 12]]);
        $this->assertEquals(2, $r['net']);
        $this->assertEquals(25, $r['variance']);
        $this->assertEquals(0.5, $r['loss_probability']);
    }

    public function test_capacity_and_slippage(): void
    {
        $edges = [['from' => 'A', 'to' => 'B', 'rate' => 2, 'capacity' => 5, 'slippage' => 0.1], ['from' => 'B', 'to' => 'A', 'rate' => 0.6, 'capacity' => 9, 'slippage' => 0]];
        $m = new ResearchModels;
        $this->assertEqualsWithDelta(5.4, $m->cycles($edges, 'A', 5)[0]['gross_after_slippage'], 1e-10);
        $this->assertSame([], $m->cycles($edges, 'A', 6));
    }
}
