<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\VehicleDefinition;
use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipInsuranceTest extends ScDataTestCase
{
    #[TestWith(['<economyParams defaultLoadoutCooldownMultiplier="150" aUECperSecond="0.000001" />', 150, 0.000001], 'legacy')]
    #[TestWith(['<economyParams><cooldownParams defaultLoadoutMultiplier="200" aUECperSecond="0.000002" /><deliveryParams defaultLoadoutMultiplier="300" /></economyParams>', 200, 0.0], '5.0.0')]
    #[TestWith(['<economyParams defaultLoadoutCooldownMultiplier="150"><cooldownParams defaultLoadoutMultiplier="200" /></economyParams>', 200, 0.0], 'modern takes precedence')]
    public function test_ship_json_exports_loadout_cooldown_multiplier(string $economyParams, int $multiplier, float $legacyRate): void
    {
        $recoveryPath = $this->writeFile('records/entitlementpolicies/globalitemrecovery.xml', <<<XML
            <ItemRecoveryConfigurationParams.GlobalItemRecovery>
                {$economyParams}
            </ItemRecoveryConfigurationParams.GlobalItemRecovery>
            XML);

        $this->writeCacheFiles(classToPathMap: ['ItemRecoveryConfigurationParams' => ['GlobalItemRecovery' => $recoveryPath]]);
        $this->initializeMinimalItemServices();

        $entity = new VehicleDefinition;

        $entity->load($this->writeFile('records/entity/test_ship.xml', <<<'XML'
            <VehicleDefinition.TEST_SHIP __ref="ship-uuid">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="Vehicle" SubType="Ship"><Localization Name="Test Ship" Description="Test ship." /></AttachDef>
                    </SAttachableComponentParams>
                </Components>
                <StaticEntityClassData>
                    <SEntityInsuranceProperties>
                        <shipInsuranceParams baseExpeditingFee="500" mandatoryWaitTimeMinutes="2" baseWaitTimeMinutes="10" />
                    </SEntityInsuranceProperties>
                </StaticEntityClassData>
            </VehicleDefinition.TEST_SHIP>
            XML));

        $ship = new Ship(new VehicleWrapper(null, $entity, []));
        $json = json_decode($ship->toJson(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            'ExpeditedCost' => 500,
            'ExpeditedClaimTime' => 2,
            'StandardClaimTime' => 10,
            'LoadoutCooldownMultiplier' => $multiplier,
        ], $json['Insurance']);

        self::assertSame($legacyRate, ServiceFactory::getItemRecoveryConfiguration()?->getEconomyParams()['aUECperSecond']);
    }
}
