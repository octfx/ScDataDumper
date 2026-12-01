<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\DocumentTypes;

use Octfx\ScDataDumper\DocumentTypes\InventoryContainer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InventoryContainerTest extends TestCase
{
    public function test_crafting_bench_grid_has_no_capacity(): void
    {
        $container = new InventoryContainer;

        $container->load(__DIR__.'/../Fixtures/xml/inventorycontainers/basebuilding_cargogrid_fpscraftingbench.xml');

        self::assertNull($container->getCapacityValue());
        self::assertNull($container->getSCU());
        self::assertNull($container->getCapacityName());
        self::assertNull($container->getScuConversionUnit());
    }

    #[TestWith(['argo_mpuv-1t_cargogrid.xml', 16.0], 'MPUV-1T main grid')]
    #[TestWith(['crus_starlifter_cargogrid_small_c2.xml', 216.0], 'C2 small grid')]
    public function test_open_grid_capacity_uses_interior_dimensions_in_scu(string $file, float $scu): void
    {
        $container = new InventoryContainer;

        $container->load(__DIR__.'/../Fixtures/xml/inventorycontainers/'.$file);

        self::assertSame($scu, $container->getCapacityValue());
        self::assertSame('SCU', $container->getCapacityName());
        self::assertSame(0, $container->getScuConversionUnit());
        self::assertSame($scu, $container->getSCU());
    }

    #[TestWith(['armouryinventory.xml', 500.0, 'SCU', 0, 500.0], 'Armoury inventory')]
    #[TestWith(['grin_roc_cargogrid_ds.xml', 340.0, 'cSCU', 2, 3.4], 'ROC-DS grid')]
    #[TestWith(['backpack_combat_heavy.xml', 150000.0, 'µSCU', 6, 0.15], 'Heavy combat backpack')]
    public function test_closed_container_capacity_uses_explicit_total_and_unit(
        string $file,
        float $capacity,
        string $unit,
        int $conversionUnit,
        float $scu,
    ): void {
        $container = new InventoryContainer;

        $container->load(__DIR__.'/../Fixtures/xml/inventorycontainers/'.$file);

        self::assertSame($capacity, $container->getCapacityValue());
        self::assertSame($unit, $container->getCapacityName());
        self::assertSame($conversionUnit, $container->getScuConversionUnit());
        self::assertSame($scu, $container->getSCU());
    }
}
