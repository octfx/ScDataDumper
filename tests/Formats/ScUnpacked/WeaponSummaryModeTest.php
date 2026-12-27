<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Formats\ScUnpacked\Weapon;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class WeaponSummaryModeTest extends ScDataTestCase
{
    public function test_volt_parallax_uses_conditional_beam_range_but_defaults_to_rapid_fire(): void
    {
        $ammoPath = $this->writeFile(
            'records/ammoparams/parallax.xml',
            '<AmmoParams.Parallax speed="600" lifetime="2" __type="AmmoParams" __ref="aaaaaaaa-0000-0000-0000-000000000001" />'
        );

        $this->writeCacheFiles(uuidToPathMap: ['aaaaaaaa-0000-0000-0000-000000000001' => $ammoPath]);
        $this->initializeMinimalItemServices(['FireMode_Rapid' => '[AUTO]']);

        $path = $this->writeFile(
            'records/entities/scitem/weapons/fps_weapons/volt_rifle_energy_01.xml',
            <<<'XML'
            <EntityClassDefinition.volt_rifle_energy_01 __type="EntityClassDefinition" __ref="b144a16c-bba4-427e-9f78-bd379f9509f8">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="WeaponPersonal" SubType="Medium" Size="2" />
                    </SAttachableComponentParams>
                    <SAmmoContainerComponentParams ammoParamsRecord="aaaaaaaa-0000-0000-0000-000000000001" />
                    <SCItemWeaponComponentParams>
                        <fireActions>
                            <SWeaponActionDynamicConditionParams name="RapidBeam">
                                <conditionalWeaponActions>
                                    <SConditionalWeaponAction>
                                        <condition>
                                            <SWeaponConditionHeatLevel>
                                                <comparer mode="GreaterOrEqual" value="0.4" />
                                            </SWeaponConditionHeatLevel>
                                        </condition>
                                        <weaponAction>
                                            <SWeaponActionFireBeamParams name="Beam" heatPerSecond="17" fullDamageRange="65" zeroDamageRange="65">
                                                <damagePerSecond>
                                                    <DamageInfo DamageEnergy="210" DamageDistortion="50" />
                                                </damagePerSecond>
                                            </SWeaponActionFireBeamParams>
                                        </weaponAction>
                                    </SConditionalWeaponAction>
                                </conditionalWeaponActions>
                                <defaultWeaponAction>
                                    <SWeaponActionFireRapidParams name="Rapid" localisedName="@FireMode_Rapid" fireRate="600" heatPerShot="3.5">
                                        <launchParams>
                                            <SProjectileLauncher pelletCount="1" projectileType="Primary">
                                                <spreadParams min="0.5" max="3" firstAttack="0.5" attack="0.25" decay="0.4" />
                                            </SProjectileLauncher>
                                        </launchParams>
                                    </SWeaponActionFireRapidParams>
                                </defaultWeaponAction>
                            </SWeaponActionDynamicConditionParams>
                        </fireActions>
                    </SCItemWeaponComponentParams>
                </Components>
            </EntityClassDefinition.volt_rifle_energy_01>
            XML
        );

        $item = new EntityClassDefinition;

        $item->load($path);

        $result = (new Weapon($item))->toArray();

        self::assertNotNull($result);
        self::assertSame(['Beam', 'Rapid'], array_column($result['Modes'], 'Name'));
        self::assertArrayNotHasKey('RoundsPerMinute', $result['Modes'][0]);
        self::assertSame(260.0, $result['Modes'][0]['Dps']);
        self::assertSame(3.5, $result['Modes'][1]['HeatPerShot']);
        self::assertSame(600.0, $result['RateOfFire']);
        self::assertSame('Rapid', $result['FireMode']);
        self::assertSame(65.0, $result['EffectiveRange']);
        self::assertSame(0.4, $result['Spread']['Decay']);
    }
}
