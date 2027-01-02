<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\ValueObjects;

use Octfx\ScDataDumper\ValueObjects\ScuBox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScuBoxTest extends TestCase
{
    #[TestWith([[0.5, 0.5, 0.5], null])]
    #[TestWith([[1.0, 1.0, 1.0], 0.125])]
    #[TestWith([[1.25, 1.25, 1.25], 1])]
    #[TestWith([[1.25, 1.25, 2.5], 2])]
    #[TestWith([[1.25, 2.5, 1.25], 2])]
    #[TestWith([[1.25, 2.5, 2.5], 4])]
    #[TestWith([[2.5, 1.25, 2.5], 4])]
    #[TestWith([[2.5, 2.5, 2.5], 8])]
    #[TestWith([[2.5, 2.5, 5.0], 16])]
    #[TestWith([[2.5, 5.0, 5.0], 16])]
    #[TestWith([[5.0, 5.0, 5.0], 16])]
    #[TestWith([[2.5, 7.5, 2.5], 24])]
    #[TestWith([[2.5, 10.0, 2.5], 32])]
    #[TestWith([[20.0, 20.0, 20.0], 32])]
    public function test_largest_box_uses_standard_crate_dimensions(array $maximum, int|float|null $box): void
    {
        self::assertSame($box, ScuBox::largestThatFits(array_combine(['x', 'y', 'z'], $maximum)));
    }

    #[TestWith([['x' => 1.0, 'y' => 1.0, 'z' => 1.0], 0.125])]
    #[TestWith([['x' => 5.0, 'y' => 5.0, 'z' => 2.5], 16])]
    #[TestWith([['x' => 5.0, 'y' => 7.5, 'z' => 2.5], 24])]
    #[TestWith([['x' => 5.0, 'y' => 10.0, 'z' => 2.5], 32])]
    public function test_grid_interior_can_limit_the_largest_box(array $interior, int|float $box): void
    {
        self::assertSame($box, ScuBox::largestThatFits(['x' => 2.5, 'y' => 10.0, 'z' => 2.5], $interior));
    }

    #[TestWith([['x' => 0.5, 'y' => 0.5, 'z' => 0.5], 0.125])]
    #[TestWith([['x' => 2.5, 'y' => 5.0, 'z' => 2.5], 16])]
    #[TestWith([['x' => 2.5, 'y' => 7.5, 'z' => 2.5], 24])]
    #[TestWith([['x' => 2.5, 'y' => 10.0, 'z' => 2.5], 32])]
    #[TestWith([['x' => 2.5, 'y' => 5.0, 'z' => 5.0], null])]
    public function test_smallest_box_must_meet_the_minimum_dimensions(array $minimum, int|float|null $box): void
    {
        self::assertSame($box, ScuBox::smallestThatFits($minimum));
    }
}
