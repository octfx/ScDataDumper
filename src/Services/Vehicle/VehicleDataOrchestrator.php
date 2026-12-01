<?php

namespace Octfx\ScDataDumper\Services\Vehicle;

final class VehicleDataOrchestrator
{
    /** @var array<VehicleDataCalculator> */
    private array $calculators;

    /**
     * @param  array<VehicleDataCalculator>  $calculators  Array of calculator instances
     */
    public function __construct(array $calculators)
    {
        usort($calculators, static fn (VehicleDataCalculator $a, VehicleDataCalculator $b) => $a->getPriority() <=> $b->getPriority());

        $this->calculators = $calculators;
    }

    public function calculate(VehicleDataContext $context): array
    {
        $results = [];
        $intermediateResults = [];

        foreach ($this->calculators as $calculator) {
            if (! $calculator->canCalculate($context)) {
                continue;
            }

            $enrichedContext = $context->withIntermediateResults($intermediateResults);

            $calculatorResult = $calculator->calculate($enrichedContext);

            $intermediateResults = array_merge($intermediateResults, $calculatorResult);

            $results = $this->mergeResults($results, $calculatorResult);
        }

        return $results;
    }

    private function mergeResults(array $existing, array $new): array
    {
        return array_merge($existing, $new);
    }
}
