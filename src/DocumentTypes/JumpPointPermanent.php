<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes;

final class JumpPointPermanent extends RootDocument
{
    public function getRequiredFuel(): ?int
    {
        return $this->getInt('Components/SJumpPointParams@requiredFuel');
    }

    public function getLargestShipSize(): ?string
    {
        return $this->getString('Components/SJumpPointParams@largestShipSize');
    }

    public function getLinkingRange(): ?int
    {
        return $this->getInt('Components/SJumpPointParams@linkingRange');
    }
}
