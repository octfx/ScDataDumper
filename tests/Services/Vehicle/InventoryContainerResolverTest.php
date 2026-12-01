<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services\Vehicle;

use Octfx\ScDataDumper\DocumentTypes\VehicleDefinition;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\Vehicle\InventoryContainerResolver;
use Octfx\ScDataDumper\Services\Vehicle\SocpakObject;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class InventoryContainerResolverTest extends ScDataTestCase
{
    public function test_vehicle_container_uuid_dedup_prevents_double_counting(): void
    {
        $containerPath = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/personal/test_ps.xml',
            <<<'XML'
            <InventoryContainer.TEST_PERSONAL_STORAGE __type="InventoryContainer" __ref="uuid-ps-container" __path="libs/foundry/records/inventorycontainers/personal/test_ps.xml">
              <interiorDimensions x="0.5" y="0.5" z="0.5" />
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity>
                    <SStandardCargoUnit standardCargoUnits="0.5" />
                  </capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.TEST_PERSONAL_STORAGE>
            XML
        );
        $vehiclePath = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/vehicles/test_dedup_vehicle.xml',
            <<<'XML'
            <VehicleDefinition.TEST_DEDUP_VEHICLE __type="VehicleDefinition" __ref="uuid-dedup-vehicle" __path="libs/foundry/records/entities/vehicles/test_dedup_vehicle.xml">
              <Components>
                <SAttachableComponentParams>
                  <AttachDef Type="Vehicle" SubType="Ship">
                    <Localization>
                      <English Name="Test Dedup Vehicle" />
                    </Localization>
                  </AttachDef>
                </SAttachableComponentParams>
                <SCItemInventoryContainerComponentParams containerParams="uuid-ps-container" />
              </Components>
            </VehicleDefinition.TEST_DEDUP_VEHICLE>
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'EntityClassDefinition' => [
                    'TEST_DEDUP_VEHICLE' => $vehiclePath,
                ],
                'InventoryContainer' => [
                    'TEST_PERSONAL_STORAGE' => $containerPath,
                ],
            ],
            uuidToClassMap: [
                'uuid-dedup-vehicle' => 'TEST_DEDUP_VEHICLE',
                'uuid-ps-container' => 'TEST_PERSONAL_STORAGE',
            ],
            classToUuidMap: [
                'TEST_DEDUP_VEHICLE' => 'uuid-dedup-vehicle',
                'TEST_PERSONAL_STORAGE' => 'uuid-ps-container',
            ],
            uuidToPathMap: [
                'uuid-dedup-vehicle' => $vehiclePath,
                'uuid-ps-container' => $containerPath,
            ],
        );
        $this->initializeMinimalItemServices();

        $vehicle = new VehicleDefinition;
        $vehicle->load($vehiclePath);

        $loadout = [[
            'portName' => 'hardpoint_seat_access',
            'className' => 'TEST_DEDUP_VEHICLE',
            'entries' => [],
            'ItemRaw' => [
                'className' => 'SeatAccess_DuplicateRef',
                'Components' => [
                    'SAttachableComponentParams' => [
                        'AttachDef' => [
                            'Type' => 'UNDEFINED',
                        ],
                    ],
                    'SCItemInventoryContainerComponentParams' => [
                        'containerParams' => 'uuid-ps-container',
                    ],
                ],
            ],
        ]];

        $resolver = new InventoryContainerResolver;

        $result = $resolver->resolveInventoryContainers(
            new VehicleWrapper(null, $vehicle, $loadout),
        );

        self::assertCount(1, $result->containers);
        self::assertSame('vehicle', $result->containers->first()['source']);
        self::assertSame('uuid-ps-container', $result->containers->first()['uuid']);
    }

    public function test_loadout_container_not_deduped_when_vehicle_has_no_container(): void
    {
        $containerPath = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/personal/test_standalone.xml',
            <<<'XML'
            <InventoryContainer.TEST_STANDALONE_PS __type="InventoryContainer" __ref="uuid-standalone-ps" __path="libs/foundry/records/inventorycontainers/personal/test_standalone.xml">
              <interiorDimensions x="0.5" y="0.5" z="0.5" />
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity>
                    <SStandardCargoUnit standardCargoUnits="1.0" />
                  </capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.TEST_STANDALONE_PS>
            XML
        );
        $vehiclePath = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/vehicles/test_no_container_vehicle.xml',
            <<<'XML'
            <VehicleDefinition.TEST_NO_CONTAINER_VEHICLE __type="VehicleDefinition" __ref="uuid-no-container-vehicle" __path="libs/foundry/records/entities/vehicles/test_no_container_vehicle.xml">
              <Components>
                <SAttachableComponentParams>
                  <AttachDef Type="Vehicle" SubType="Ship">
                    <Localization>
                      <English Name="Test No Container Vehicle" />
                    </Localization>
                  </AttachDef>
                </SAttachableComponentParams>
              </Components>
            </VehicleDefinition.TEST_NO_CONTAINER_VEHICLE>
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'EntityClassDefinition' => [
                    'TEST_NO_CONTAINER_VEHICLE' => $vehiclePath,
                ],
                'InventoryContainer' => [
                    'TEST_STANDALONE_PS' => $containerPath,
                ],
            ],
            uuidToClassMap: [
                'uuid-no-container-vehicle' => 'TEST_NO_CONTAINER_VEHICLE',
                'uuid-standalone-ps' => 'TEST_STANDALONE_PS',
            ],
            classToUuidMap: [
                'TEST_NO_CONTAINER_VEHICLE' => 'uuid-no-container-vehicle',
                'TEST_STANDALONE_PS' => 'uuid-standalone-ps',
            ],
            uuidToPathMap: [
                'uuid-no-container-vehicle' => $vehiclePath,
                'uuid-standalone-ps' => $containerPath,
            ],
        );
        $this->initializeMinimalItemServices();

        $vehicle = new VehicleDefinition;
        $vehicle->load($vehiclePath);

        $loadout = [[
            'portName' => 'hardpoint_storage',
            'className' => 'SomeItem',
            'entries' => [],
            'ItemRaw' => [
                'className' => 'LoadoutStorageItem',
                'Components' => [
                    'SAttachableComponentParams' => [
                        'AttachDef' => [
                            'Type' => 'UNDEFINED',
                        ],
                    ],
                    'SCItemInventoryContainerComponentParams' => [
                        'containerParams' => 'uuid-standalone-ps',
                    ],
                ],
            ],
        ]];

        $resolver = new InventoryContainerResolver;

        $result = $resolver->resolveInventoryContainers(
            new VehicleWrapper(null, $vehicle, $loadout),
        );

        self::assertCount(1, $result->containers);
        self::assertSame('loadout', $result->containers->first()['source']);
        self::assertSame('uuid-standalone-ps', $result->containers->first()['uuid']);
    }

    public function test_socpak_personal_storage_dedup_includes_physical_placement_identity(): void
    {
        $containerPath = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/personal/test_socpak_ps.xml',
            <<<'XML'
            <InventoryContainer.TEST_SOCPAK_PS __type="InventoryContainer" __ref="uuid-socpak-ps" __path="libs/foundry/records/inventorycontainers/personal/test_socpak_ps.xml">
              <interiorDimensions x="0.5" y="0.5" z="0.5" />
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity>
                    <SStandardCargoUnit standardCargoUnits="0.39" />
                  </capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.TEST_SOCPAK_PS>
            XML
        );
        $psEntityPath = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/scitem/ships/test_personal_storage.xml',
            <<<'XML'
            <EntityClassDefinition.PersonalStorage_Test __type="EntityClassDefinition" __ref="uuid-ps-entity" __path="libs/foundry/records/entities/scitem/ships/test_personal_storage.xml">
              <Components>
                <SAttachableComponentParams>
                  <AttachDef Type="UNDEFINED" />
                </SAttachableComponentParams>
                <SCItemInventoryContainerComponentParams containerParams="uuid-socpak-ps" />
              </Components>
            </EntityClassDefinition.PersonalStorage_Test>
            XML
        );
        $vehiclePath = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/vehicles/test_socpak_vehicle.xml',
            <<<'XML'
            <VehicleDefinition.TEST_SOCPAK_VEHICLE __type="VehicleDefinition" __ref="uuid-socpak-vehicle" __path="libs/foundry/records/entities/vehicles/test_socpak_vehicle.xml">
              <Components>
                <SAttachableComponentParams>
                  <AttachDef Type="Vehicle" SubType="Ship" />
                </SAttachableComponentParams>
              </Components>
            </VehicleDefinition.TEST_SOCPAK_VEHICLE>
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'EntityClassDefinition' => [
                    'TEST_SOCPAK_VEHICLE' => $vehiclePath,
                    'PersonalStorage_Test' => $psEntityPath,
                ],
                'InventoryContainer' => [
                    'TEST_SOCPAK_PS' => $containerPath,
                ],
            ],
            uuidToClassMap: [
                'uuid-socpak-vehicle' => 'TEST_SOCPAK_VEHICLE',
                'uuid-ps-entity' => 'PersonalStorage_Test',
                'uuid-socpak-ps' => 'TEST_SOCPAK_PS',
            ],
            classToUuidMap: [
                'TEST_SOCPAK_VEHICLE' => 'uuid-socpak-vehicle',
                'PersonalStorage_Test' => 'uuid-ps-entity',
                'TEST_SOCPAK_PS' => 'uuid-socpak-ps',
            ],
            uuidToPathMap: [
                'uuid-socpak-vehicle' => $vehiclePath,
                'uuid-ps-entity' => $psEntityPath,
                'uuid-socpak-ps' => $containerPath,
            ],
        );
        $this->initializeMinimalItemServices();

        $vehicle = new VehicleDefinition;
        $vehicle->load($vehiclePath);

        $result = (new InventoryContainerResolver)->resolveInventoryContainers(
            new VehicleWrapper(null, $vehicle, []),
            socpakObjects: [
                new SocpakObject('PersonalStorage_Test', 'PersonalStorage_Template-Left_01', 'module_left_t3', null, '/tmp/t3_left.socpak'),
                new SocpakObject('PersonalStorage_Test', 'PersonalStorage_Template-Left_01', 'module_left_t2', null, '/tmp/t2_left.socpak'),
            ],
        );

        self::assertCount(2, $result->containers);
        self::assertSame(0.78, $result->stowageCapacity);
        self::assertEqualsCanonicalizing(['socpak', 'socpak'], $result->containers->pluck('source')->all());
    }

    public function test_socpak_detects_renamed_personal_storage_but_not_closed_loot_container(): void
    {
        $locker = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/scitem/ships/personalstorage/cutter_hab_stowage.xml',
            <<<'XML'
            <EntityClassDefinition.Cutter_Hab_Stowage __type="EntityClassDefinition" __ref="12f5b88a-d0ef-410b-86d7-59493aa0379f">
              <Components>
                <SCItemInventoryContainerComponentParams containerParams="f6a7ee14-89e2-4fd3-b11d-be8bf1dda5e6" />
                <SInteractionStateMachineParams>
                  <StateTypes>
                    <SInteractionStateType StateTypeName="PersonalStorageStates">
                      <StateModifiers>
                        <InventoryStateModifier />
                      </StateModifiers>
                    </SInteractionStateType>
                  </StateTypes>
                </SInteractionStateMachineParams>
              </Components>
            </EntityClassDefinition.Cutter_Hab_Stowage>
            XML
        );
        $loot = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/scitem/lootables/lootable_container_small.xml',
            <<<'XML'
            <EntityClassDefinition.Lootable_Container_Small __type="EntityClassDefinition" __ref="fa3c6503-f6ab-45bf-8c96-5d40faa256a3">
              <Components>
                <SCItemInventoryContainerComponentParams containerParams="5bf1ff91-ce15-4bab-bf29-36ad5af7f8d2" />
                <SInteractionStateMachineParams>
                  <StateTypes>
                    <SInteractionStateType StateTypeName="ContainerState">
                      <StateModifiers>
                        <InventoryStateModifier />
                      </StateModifiers>
                    </SInteractionStateType>
                  </StateTypes>
                </SInteractionStateMachineParams>
              </Components>
            </EntityClassDefinition.Lootable_Container_Small>
            XML
        );
        $lockerContainer = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/groundvehicles/groundvehicle_small_bike_1seat.xml',
            <<<'XML'
            <InventoryContainer.GroundVehicle_Small_Bike_1Seat __type="InventoryContainer" __ref="f6a7ee14-89e2-4fd3-b11d-be8bf1dda5e6">
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity><SStandardCargoUnit standardCargoUnits="0.39" /></capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.GroundVehicle_Small_Bike_1Seat>
            XML
        );
        $lootContainer = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/lootcontainers/lootable_container_small_armour.xml',
            <<<'XML'
            <InventoryContainer.Lootable_Container_Small_Armour __type="InventoryContainer" __ref="5bf1ff91-ce15-4bab-bf29-36ad5af7f8d2">
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity><SMicroCargoUnit microSCU="60000" /></capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.Lootable_Container_Small_Armour>
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'EntityClassDefinition' => [
                    'Cutter_Hab_Stowage' => $locker,
                    'Lootable_Container_Small' => $loot,
                ],
            ],
            uuidToPathMap: [
                'f6a7ee14-89e2-4fd3-b11d-be8bf1dda5e6' => $lockerContainer,
                '5bf1ff91-ce15-4bab-bf29-36ad5af7f8d2' => $lootContainer,
            ],
        );

        $this->initializeMinimalItemServices();

        $vehicle = new VehicleDefinition;

        $vehicle->loadXML('<VehicleDefinition.DRAK_Cutter __type="VehicleDefinition" />');

        $result = (new InventoryContainerResolver)->resolveInventoryContainers(
            new VehicleWrapper(null, $vehicle, []),
            socpakObjects: [
                new SocpakObject('Lootable_Container_Small', 'Lootable_Container_Small', 'hab', null, '/tmp/cutter_base_int.socpak'),
                new SocpakObject('Cutter_Hab_Stowage', 'Cutter_Hab_Stowage', 'hab', null, '/tmp/cutter_base_int.socpak'),
            ],
        );

        self::assertSame(['Cutter_Hab_Stowage'], $result->containers->pluck('class')->all());
        self::assertSame('socpak', $result->containers->first()['source']);
        self::assertTrue($result->containers->first()['isClosedContainer']);
        self::assertSame(0.39, $result->stowageCapacity);
    }

    public function test_different_containers_both_appear(): void
    {
        $vehicleContainerPath = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/personal/test_vehicle_ps.xml',
            <<<'XML'
            <InventoryContainer.TEST_VEHICLE_PS __type="InventoryContainer" __ref="uuid-vehicle-ps" __path="libs/foundry/records/inventorycontainers/personal/test_vehicle_ps.xml">
              <interiorDimensions x="0.5" y="0.5" z="0.5" />
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity>
                    <SStandardCargoUnit standardCargoUnits="0.5" />
                  </capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.TEST_VEHICLE_PS>
            XML
        );
        $loadoutContainerPath = $this->writeFile(
            'Data/Libs/Foundry/Records/inventorycontainers/personal/test_loadout_ps.xml',
            <<<'XML'
            <InventoryContainer.TEST_LOADOUT_PS __type="InventoryContainer" __ref="uuid-loadout-ps" __path="libs/foundry/records/inventorycontainers/personal/test_loadout_ps.xml">
              <interiorDimensions x="0.5" y="0.5" z="0.5" />
              <inventoryType>
                <InventoryClosedContainerType>
                  <capacity>
                    <SStandardCargoUnit standardCargoUnits="1.0" />
                  </capacity>
                </InventoryClosedContainerType>
              </inventoryType>
            </InventoryContainer.TEST_LOADOUT_PS>
            XML
        );
        $vehiclePath = $this->writeFile(
            'Data/Libs/Foundry/Records/entities/vehicles/test_two_container_vehicle.xml',
            <<<'XML'
            <VehicleDefinition.TEST_TWO_CONTAINER_VEHICLE __type="VehicleDefinition" __ref="uuid-two-container-vehicle" __path="libs/foundry/records/entities/vehicles/test_two_container_vehicle.xml">
              <Components>
                <SAttachableComponentParams>
                  <AttachDef Type="Vehicle" SubType="Ship">
                    <Localization>
                      <English Name="Test Two Container Vehicle" />
                    </Localization>
                  </AttachDef>
                </SAttachableComponentParams>
                <SCItemInventoryContainerComponentParams containerParams="uuid-vehicle-ps" />
              </Components>
            </VehicleDefinition.TEST_TWO_CONTAINER_VEHICLE>
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'EntityClassDefinition' => [
                    'TEST_TWO_CONTAINER_VEHICLE' => $vehiclePath,
                ],
                'InventoryContainer' => [
                    'TEST_VEHICLE_PS' => $vehicleContainerPath,
                    'TEST_LOADOUT_PS' => $loadoutContainerPath,
                ],
            ],
            uuidToClassMap: [
                'uuid-two-container-vehicle' => 'TEST_TWO_CONTAINER_VEHICLE',
                'uuid-vehicle-ps' => 'TEST_VEHICLE_PS',
                'uuid-loadout-ps' => 'TEST_LOADOUT_PS',
            ],
            classToUuidMap: [
                'TEST_TWO_CONTAINER_VEHICLE' => 'uuid-two-container-vehicle',
                'TEST_VEHICLE_PS' => 'uuid-vehicle-ps',
                'TEST_LOADOUT_PS' => 'uuid-loadout-ps',
            ],
            uuidToPathMap: [
                'uuid-two-container-vehicle' => $vehiclePath,
                'uuid-vehicle-ps' => $vehicleContainerPath,
                'uuid-loadout-ps' => $loadoutContainerPath,
            ],
        );
        $this->initializeMinimalItemServices();

        $vehicle = new VehicleDefinition;
        $vehicle->load($vehiclePath);

        $loadout = [[
            'portName' => 'hardpoint_storage',
            'className' => 'SomeItem',
            'entries' => [],
            'ItemRaw' => [
                'className' => 'LoadoutStorageItem',
                'Components' => [
                    'SAttachableComponentParams' => [
                        'AttachDef' => [
                            'Type' => 'UNDEFINED',
                        ],
                    ],
                    'SCItemInventoryContainerComponentParams' => [
                        'containerParams' => 'uuid-loadout-ps',
                    ],
                ],
            ],
        ]];

        $resolver = new InventoryContainerResolver;

        $result = $resolver->resolveInventoryContainers(
            new VehicleWrapper(null, $vehicle, $loadout),
        );

        self::assertCount(2, $result->containers);
        $sources = $result->containers->pluck('source')->sort()->values()->all();
        self::assertEqualsCanonicalizing(['loadout', 'vehicle'], $sources);

        $uuids = $result->containers->pluck('uuid')->all();
        self::assertEqualsCanonicalizing(['uuid-vehicle-ps', 'uuid-loadout-ps'], $uuids);
    }
}
