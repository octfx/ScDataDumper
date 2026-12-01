<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services;

use Octfx\ScDataDumper\DocumentTypes\AmmoParams;
use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Helper\Element;

final class AmmoParamsService extends BaseService
{
    public function initialize(): void {}

    public function getByReference(?string $uuid): ?AmmoParams
    {
        return ServiceFactory::getFoundryLookupService()->getAmmoParamsByReference($uuid);
    }

    public function getByEntity(Element|EntityClassDefinition $item): ?AmmoParams
    {
        if ($item instanceof EntityClassDefinition) {
            return $item->getAmmoParams() ?? $item->getMagazine()?->getAmmoParams();
        }

        $ammoRef = $item->get('Components/SAmmoContainerComponentParams@ammoParamsRecord');
        if ($ammoRef !== null) {
            return $this->getByReference($ammoRef);
        }

        $magRef = $item->get('Components/SCItemWeaponComponentParams@ammoContainerRecord');
        if ($magRef === null) {
            return null;
        }

        $mag = ServiceFactory::getItemService()->getByReference($magRef);
        if ($mag === null) {
            return null;
        }

        return $this->getByReference($mag->get('Components/SAmmoContainerComponentParams@ammoParamsRecord'));
    }
}
