<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\DocumentTypes\Contract;

use Octfx\ScDataDumper\DocumentTypes\Contract\ContractEntry;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ContractEntryTest extends TestCase
{
    #[TestWith(['durationSeconds="7200" clearRentalOnFail="1"', 7200, true], 'BattagliaStory1 entry')]
    #[TestWith(['durationSeconds="14400" clearRentalOnFail="0"', 14400, false], 'explicit false flag')]
    public function test_rent_ship_modifier_preserves_duration_seconds_and_clear_rental_on_fail(
        string $attributes,
        int $durationSeconds,
        bool $clearRentalOnFail,
    ): void {
        $entry = new ContractEntry;

        $entry->loadXML(<<<XML
        <Contract>
          <paramOverrides>
            <modifierOverrides>
              <MissionModifier_RequestRentShip modifierName="RentalMiner" enabled="1"
                itemRecordGUID="4b530bea-aab5-475a-a1b4-749989627940" {$attributes} />
            </modifierOverrides>
          </paramOverrides>
          <contractResults contractBuyInAmount="0" timeToComplete="15" />
        </Contract>
        XML);

        self::assertSame([[
            'modifierName' => 'RentalMiner',
            'enabled' => true,
            'itemRecordGUID' => '4b530bea-aab5-475a-a1b4-749989627940',
            'durationSeconds' => $durationSeconds,
            'clearRentalOnFail' => $clearRentalOnFail,
        ]], $entry->getRentShipModifiers());
    }
}
