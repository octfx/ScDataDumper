<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Formats\ScUnpacked\TractorBeam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TractorBeamTest extends TestCase
{
    #[DataProvider('authoredBeamActions')]
    public function test_tractor_beam_output_follows_authored_actions(string $className, string $attachType, string $fireActions, ?array $expected): void
    {
        $item = new EntityClassDefinition;

        $item->loadXML(<<<XML
            <EntityClassDefinition.$className>
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="$attachType" SubType="UNDEFINED" />
                    </SAttachableComponentParams>
                    <SCItemWeaponComponentParams>
                        <fireActions>$fireActions</fireActions>
                    </SCItemWeaponComponentParams>
                </Components>
            </EntityClassDefinition.$className>
            XML);

        self::assertSame($expected, (new TractorBeam($item))->toArray());
    }

    public static function authoredBeamActions(): iterable
    {
        $shipTractor = '<SWeaponActionFireTractorBeamParams name="TractorBeam" maxForce="1350000" />';
        $salvageMountTractor = '<SWeaponActionFireTractorBeamParams name="TractorBeam" maxForce="2100000" />';
        $salvageHead = <<<'XML'
            <SWeaponActionFireSalvageRepairParams name="Beam" salvageRepairMode="Salvage" />
            <SWeaponActionFireTractorBeamParams name="TractorBeam" maxForce="1200000" />
            XML;
        $towingBeam = <<<'XML'
            <SWeaponActionFireTractorBeamParams name="TractorBeam" maxForce="5E+09">
                <towingBeamParams>
                    <SWeaponActionFireTractorBeamTowingParams towingMaxDistance="%d" />
                </towingBeamParams>
            </SWeaponActionFireTractorBeamParams>
            XML;

        yield 'GRIN_TractorBeam_S2' => ['GRIN_TractorBeam_S2', 'TractorBeam', $shipTractor, ['MaxForce' => 1350000.0]];
        yield 'GRIN_TractorBeam_S3' => ['GRIN_TractorBeam_S3', 'SalvageHead', $salvageMountTractor, ['MaxForce' => 2100000.0]];
        yield 'renamed GRIN_TractorBeam_S3' => ['RenamedHead', 'SalvageHead', $salvageMountTractor, ['MaxForce' => 2100000.0]];
        yield 'ARGO_TowingBeam_S3' => ['ARGO_TowingBeam_S3', 'TowingBeam', sprintf($towingBeam, 125), ['MaxForce' => 5e9, 'Towing' => ['TowingMaxDistance' => 125.0]]];
        yield 'WEP_TowingBeam_S3_template' => ['WEP_TowingBeam_S3_template', 'SalvageHead', sprintf($towingBeam, 200), ['MaxForce' => 5e9, 'Towing' => ['TowingMaxDistance' => 200.0]]];
        yield 'Salvage_Head_standard' => ['Salvage_Head_standard', 'SalvageHead', $salvageHead, null];
        yield 'renamed Salvage_Head_standard' => ['Test_TractorBeam_Head', 'SalvageHead', $salvageHead, null];
        yield 'SalvageHead without tractor action' => ['Test_TractorBeam_Head', 'SalvageHead', '', null];
    }
}
