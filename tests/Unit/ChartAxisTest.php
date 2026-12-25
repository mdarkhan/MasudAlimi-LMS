<?php

namespace Tests\Unit;

use App\Support\ChartAxis;
use Tests\TestCase;

class ChartAxisTest extends TestCase
{
    private function labels(ChartAxis $a): array
    {
        return array_column($a->ticks, 'label');
    }

    public function test_the_steps_are_round_and_cover_the_highest_value(): void
    {
        app()->setLocale('en');
        $this->assertSame(['0', '500', '1,000', '1,500', '2,000', '2,500'], $this->labels(ChartAxis::count(2112, 'Taka')));
        $this->assertSame(['0', '1'], $this->labels(ChartAxis::count(0, 'x')));
        $this->assertSame(['0', '1', '2', '3'], $this->labels(ChartAxis::count(3, 'x')));
        foreach ([1, 4, 5, 6, 7, 11, 58, 99, 100, 101, 999, 1000, 12345, 700000] as $max) {
            $a = ChartAxis::count($max, 'x');
            $this->assertGreaterThanOrEqual($max, $a->top);
            $this->assertLessThanOrEqual(6, count($a->ticks), "$max");
            $this->assertSame((float) $a->top, (float) $a->ticks[array_key_last($a->ticks)]['value']);
        }
        app()->setLocale('bn');
        $this->assertSame('১,০০০', $this->labels(ChartAxis::count(2112, 'টাকা'))[2]);
    }

    public function test_time_storage_and_percent(): void
    {
        app()->setLocale('en');
        $this->assertSame(['0', '10', '20', '30', '40', '50'], $this->labels(ChartAxis::duration(47 * 60)));
        $this->assertSame(['0', '1', '2', '3'], $this->labels(ChartAxis::duration(9000)));
        $this->assertSame('MB', ChartAxis::bytes(300 * 1024 ** 2)->unit);
        $this->assertSame(['0', '0.5', '1', '1.5'], $this->labels(ChartAxis::bytes((int) (1.2 * 1024 ** 3))));
        $this->assertSame(['0%', '25%', '50%', '75%', '100%'], $this->labels(ChartAxis::percent('Done')));
    }

    public function test_a_bar_agrees_with_the_scale(): void
    {
        $a = ChartAxis::count(2112, 'x');
        $this->assertSame(0.0, $a->height(0));
        $this->assertSame(40.0, $a->height(1000));
        $this->assertSame(1.5, $a->height(1));
    }
}
