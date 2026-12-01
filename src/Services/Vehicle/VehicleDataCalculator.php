<?php

namespace Octfx\ScDataDumper\Services\Vehicle;

interface VehicleDataCalculator
{
    public function canCalculate(VehicleDataContext $context): bool;

    public function calculate(VehicleDataContext $context): array;

    public function getPriority(): int;
}
