<?php

namespace Octfx\ScDataDumper\Services\Vehicle\DriveCharacteristics;

use Octfx\ScDataDumper\DocumentTypes\Vehicle;

final class TrackDetector
{
    public function detect(?Vehicle $vehicle): array
    {
        if (! $vehicle) {
            return $this->emptyResult();
        }

        $trackWheeled = $vehicle->get('MovementParams/TrackWheeled');

        if ($trackWheeled === null) {
            return $this->emptyResult();
        }

        $trackCount = $vehicle->get('MovementParams/TrackWheeled/Tracks@count');

        if ($trackCount === null) {
            $trackCount = 2;
        }

        return [
            'IsTracked' => true,
            'TrackCount' => (int) $trackCount,
        ];
    }

    private function emptyResult(): array
    {
        return [
            'IsTracked' => false,
            'TrackCount' => null,
        ];
    }
}
