<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services;

use Octfx\ScDataDumper\Services\ManufacturerService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class ManufacturerServiceResolverTest extends ScDataTestCase
{
    private ManufacturerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        ManufacturerService::resetDataOverrideCache();

        $this->writeCacheFiles();
        new ServiceFactory($this->tempDir)->initialize();
        $this->service = new ManufacturerService($this->tempDir);
    }

    public function test_resolves_known_display_name_to_canonical_code(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $result = $this->service->resolveCanonicalByNameOrCode('Aegis Dynamics', null);

        self::assertSame(['code' => 'AEGS', 'name' => 'Aegis Dynamics', 'uuid' => null], $result);
    }

    public function test_curated_code_wins_over_conflicting_name(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics', 'FSKI' => 'FireStorm Kinetics']);

        $result = $this->service->resolveCanonicalByNameOrCode('Aegis Dynamics', 'FSKI');

        self::assertSame(['code' => 'FSKI', 'name' => 'FireStorm Kinetics', 'uuid' => null], $result);
    }

    public function test_name_normalizes_ampersand_to_and(): void
    {
        $this->useWikiManufacturers(['MISC' => 'Musashi Industrial and Starflight Concern']);

        $result = $this->service->resolveCanonicalByNameOrCode(
            'Musashi Industrial & Starflight Concern',
            'WRONG',
        );

        self::assertNotNull($result);
        self::assertSame('MISC', $result['code']);
    }

    public function test_falls_back_to_code_when_name_is_a_raw_localization_token(): void
    {
        $this->useWikiManufacturers(['RSI' => 'Roberts Space Industries']);

        $result = $this->service->resolveCanonicalByNameOrCode('@manufacturer_NameRSI', 'RSI');

        self::assertSame(['code' => 'RSI', 'name' => 'Roberts Space Industries', 'uuid' => null], $result);
    }

    public function test_falls_back_to_code_when_name_is_null(): void
    {
        $this->useWikiManufacturers(['DRAK' => 'Drake Interplanetary']);

        $result = $this->service->resolveCanonicalByNameOrCode(null, 'DRAK');

        self::assertSame(['code' => 'DRAK', 'name' => 'Drake Interplanetary', 'uuid' => null], $result);
    }

    public function test_returns_null_when_neither_name_nor_code_resolve(): void
    {
        $result = $this->service->resolveCanonicalByNameOrCode('Nonexistent Manufacturer', 'NOPE');

        self::assertNull($result);
    }

    public function test_falls_through_to_code_when_name_does_not_normalize_match(): void
    {
        $this->useWikiManufacturers(['BANU' => 'Banu Souli']);

        $result = $this->service->resolveCanonicalByNameOrCode('Banu', 'BANU');

        self::assertSame(['code' => 'BANU', 'name' => 'Banu Souli', 'uuid' => null], $result);
    }

    public function test_returns_null_when_code_is_empty_and_name_unknown(): void
    {
        $result = $this->service->resolveCanonicalByNameOrCode('Unknown Brand', null);

        self::assertNull($result);
    }

    public function test_resolve_canonical_by_name_or_code_reloads_wiki_manufacturers_only_after_reset(): void
    {
        $fixture = 'wiki_manufacturers.json';
        $path = $this->writeFile($fixture, '{"ANVL":{"name":"Anvil"}}');
        $original = ['code' => 'ANVL', 'name' => 'Anvil', 'uuid' => null];
        $updated = ['code' => 'ANVL', 'name' => 'Anvil Aerospace', 'uuid' => null];

        ManufacturerService::useWikiDataPath($path);

        self::assertSame($original, $this->service->resolveCanonicalByNameOrCode(null, 'ANVL'));

        $this->writeFile($fixture, '{"ANVL":{"name":"Anvil Aerospace"}}');

        self::assertSame($original, $this->service->resolveCanonicalByNameOrCode(null, 'ANVL'));

        ManufacturerService::resetDataOverrideCache();

        self::assertSame($updated, $this->service->resolveCanonicalByNameOrCode(null, 'ANVL'));
    }

    public function test_resolve_canonical_by_code_returns_name_for_known_code(): void
    {
        $this->useWikiManufacturers(['BANU' => 'Banu Souli']);

        $result = $this->service->resolveCanonicalByCode('BANU');

        self::assertSame(['code' => 'BANU', 'name' => 'Banu Souli', 'uuid' => null], $result);
    }

    public function test_resolve_canonical_by_code_returns_null_for_unknown_code(): void
    {
        self::assertNull($this->service->resolveCanonicalByCode('NOPE'));
    }

    public function test_resolve_canonical_for_prefers_wiki_code(): void
    {
        $this->useWikiManufacturers(['ANVL' => 'Anvil Aerospace', 'GRIN' => 'Greycat Industrial']);

        $result = $this->service->resolveCanonicalFor('Anvil Aerospace', 'ANVL', 'GRIN');

        self::assertSame(['code' => 'GRIN', 'name' => 'Greycat Industrial', 'uuid' => null], $result);
    }

    public function test_resolve_canonical_for_falls_through_when_wiki_code_unknown(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $result = $this->service->resolveCanonicalFor('Aegis Dynamics', 'AEGS', 'NOPE');

        self::assertSame(['code' => 'AEGS', 'name' => 'Aegis Dynamics', 'uuid' => null], $result);
    }

    public function test_resolve_canonical_for_uses_code_resolution_with_curated_code(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $result = $this->service->resolveCanonicalFor('Aegis Dynamics', 'AEGS', null);

        self::assertSame(['code' => 'AEGS', 'name' => 'Aegis Dynamics', 'uuid' => null], $result);
    }

    public function test_resolve_by_code_returns_primary_uuid_collapsing_aliases(): void
    {
        $this->useWikiManufacturers(['RSI' => 'Roberts Space Industries']);

        $primaryPath = $this->writeManufacturerXml('scitemmanufacturer.rsi.xml', 'RSI', 'RSI', 'primary-rsi-uuid');
        $aliasPath = $this->writeManufacturerXml('rsi_2025.xml', 'RSI_2025', 'RSI', 'alias-rsi-uuid');

        $service = $this->bootServiceWithManufacturers([
            'primary-rsi-uuid' => $primaryPath,
            'alias-rsi-uuid' => $aliasPath,
        ]);

        $result = $service->resolveCanonicalByCode('RSI');

        self::assertSame('primary-rsi-uuid', $result['uuid']);
    }

    public function test_resolve_by_name_carries_canonical_uuid(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $path = $this->writeManufacturerXml('scitemmanufacturer.aegs.xml', 'AEGS', 'AEGS', 'aegs-primary-uuid');

        $service = $this->bootServiceWithManufacturers(['aegs-primary-uuid' => $path]);

        $result = $service->resolveCanonicalByNameOrCode('Aegis Dynamics', null);

        self::assertSame(['code' => 'AEGS', 'name' => 'Aegis Dynamics', 'uuid' => 'aegs-primary-uuid'], $result);
    }

    public function test_resolve_canonical_for_carries_uuid_for_wiki_code(): void
    {
        $this->useWikiManufacturers(['GRIN' => 'Greycat Industrial']);

        $path = $this->writeManufacturerXml('scitemmanufacturer.grin.xml', 'GRIN', 'GRIN', 'grin-primary-uuid');

        $service = $this->bootServiceWithManufacturers(['grin-primary-uuid' => $path]);

        $result = $service->resolveCanonicalFor('Anvil Aerospace', 'ANVL', 'GRIN');

        self::assertSame('grin-primary-uuid', $result['uuid']);
    }

    public function test_codeless_alias_token_uuid_matches_code_uuid(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $path = $this->writeManufacturerXml('scitemmanufacturer.aegs.xml', 'AEGS', 'AEGS', 'aegs-primary-uuid', '@manufacturer_NameAEGS');

        $service = $this->bootServiceWithManufacturers(['aegs-primary-uuid' => $path]);

        $byKey = $service->getCanonicalByNameKey('@manufacturer_NameAEGS');
        $byCode = $service->resolveCanonicalByCode('AEGS');

        self::assertSame('aegs-primary-uuid', $byKey['uuid']);
        self::assertSame('aegs-primary-uuid', $byCode['uuid']);
    }

    public function test_canonical_iterator_yields_one_primary_record_per_code(): void
    {
        $this->useWikiManufacturers(['RSI' => 'Roberts Space Industries', 'AEGS' => 'Aegis Dynamics']);

        $rsiPrimary = $this->writeManufacturerXml('scitemmanufacturer.rsi.xml', 'RSI', 'RSI', 'primary-rsi-uuid');
        $rsiAlias = $this->writeManufacturerXml('rsi_2025.xml', 'RSI_2025', 'RSI', 'alias-rsi-uuid');
        $aegs = $this->writeManufacturerXml('scitemmanufacturer.aegs.xml', 'AEGS', 'AEGS', 'aegs-uuid', '@manufacturer_NameAEGS');

        $service = $this->bootServiceWithManufacturers([
            'primary-rsi-uuid' => $rsiPrimary,
            'alias-rsi-uuid' => $rsiAlias,
            'aegs-uuid' => $aegs,
        ]);

        $codes = [];
        foreach ($service->canonicalIterator() as $mfr) {
            $codes[$mfr->getCode()] = $mfr->getUuid();
        }

        self::assertSame(['RSI' => 'primary-rsi-uuid', 'AEGS' => 'aegs-uuid'], $codes);
    }

    public function test_canonical_iterator_recovers_manufacturer_hidden_by_bugged_code(): void
    {
        $this->useWikiManufacturers([
            'MISC' => 'Musashi Industrial and Starflight Concern',
            'MRAI' => 'Mirai',
        ]);

        $misc = $this->writeManufacturerXml('scitemmanufacturer.misc.xml', 'MISC', 'MIS', 'misc-primary-uuid', '@manufacturer_NameMISC');
        $mrai = $this->writeManufacturerXml('mrai.xml', 'MIS', 'MIS', 'mrai-uuid', '@manufacturer_NameMRAI');

        $service = $this->bootServiceWithManufacturers([
            'misc-primary-uuid' => $misc,
            'mrai-uuid' => $mrai,
        ]);

        $mirai = $service->resolveCanonicalByCode('MRAI');
        self::assertNotNull($mirai);
        self::assertSame('Mirai', $mirai['name']);
        self::assertSame('mrai-uuid', $mirai['uuid']);

        $musashi = $service->resolveCanonicalByCode('MISC');
        self::assertNotNull($musashi);
        self::assertSame('misc-primary-uuid', $musashi['uuid']);
    }

    public function test_canonical_iterator_recovers_codeless_manufacturer_via_token_suffix(): void
    {
        $this->useWikiManufacturers(['STOR' => 'Stor*All']);

        $stor = $this->writeManufacturerXml('stor.xml', 'STOR', '', 'stor-uuid', '@manufacturer_NameSTOR');

        $service = $this->bootServiceWithManufacturers(['stor-uuid' => $stor]);

        $result = $service->resolveCanonicalByCode('STOR');
        self::assertNotNull($result);
        self::assertSame('Stor*All', $result['name']);
        self::assertSame('stor-uuid', $result['uuid']);
    }

    public function test_resolve_for_entity_returns_null_when_entity_is_null_and_no_wiki_code(): void
    {
        $service = $this->bootServiceWithManufacturers([]);

        self::assertNull($service->resolveForEntity(null, null));
    }

    public function test_resolve_for_entity_uses_wiki_code_when_entity_is_null(): void
    {
        $this->useWikiManufacturers(['ARGO' => 'Argo Astronautics']);

        $argo = $this->writeManufacturerXml('scitemmanufacturer.argo.xml', 'ARGO', 'ARGO', 'argo-xml-uuid', '@manufacturer_NameARGO');
        $service = $this->bootServiceWithManufacturers(['argo-xml-uuid' => $argo]);

        $result = $service->resolveForEntity(null, 'ARGO');

        self::assertSame('ARGO', $result['code']);
        self::assertSame('Argo Astronautics', $result['name']);
        self::assertSame('argo-xml-uuid', $result['uuid']);
    }

    public function test_resolve_for_entity_returns_null_when_entity_null_and_wiki_code_unknown(): void
    {
        $service = $this->bootServiceWithManufacturers([]);

        self::assertNull($service->resolveForEntity(null, 'NOPE'));
    }

    public function test_resolve_for_entity_returns_canonical_code_name_uuid(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $aegs = $this->writeManufacturerXml('scitemmanufacturer.aegs.xml', 'AEGS', 'AEGS', 'aegs-xml-uuid', '@manufacturer_NameAEGS');
        $service = $this->bootServiceWithManufacturers(['aegs-xml-uuid' => $aegs]);
        $mfr = $service->load($aegs);

        $result = $service->resolveForEntity($mfr, null);

        self::assertSame('AEGS', $result['code']);
        self::assertSame('Aegis Dynamics', $result['name']);
        self::assertSame('aegs-xml-uuid', $result['uuid']);
    }

    public function test_resolve_for_entity_resolves_codeless_alias_via_token(): void
    {
        $this->useWikiManufacturers(['AEGS' => 'Aegis Dynamics']);

        $primary = $this->writeManufacturerXml('scitemmanufacturer.aegs.xml', 'AEGS', 'AEGS', 'aegs-xml-uuid', '@manufacturer_NameAEGS');
        $alias = $this->writeManufacturerXml('paintcolorlogo_aegs.xml', 'AEGS_LOGO', '', 'alias-uuid', '@manufacturer_NameAEGS');
        $service = $this->bootServiceWithManufacturers([
            'aegs-xml-uuid' => $primary,
            'alias-uuid' => $alias,
        ]);
        $mfr = $service->load($alias);

        $result = $service->resolveForEntity($mfr, null);

        self::assertSame('AEGS', $result['code']);
        self::assertSame('aegs-xml-uuid', $result['uuid']);
    }

    public function test_resolve_for_entity_wiki_code_wins(): void
    {
        $this->useWikiManufacturers(['GRIN' => 'Greycat Industrial']);

        $anvl = $this->writeManufacturerXml('scitemmanufacturer.anvl.xml', 'ANVL', 'ANVL', 'anvl-uuid', '@manufacturer_NameANVL');
        $service = $this->bootServiceWithManufacturers(['anvl-uuid' => $anvl]);
        $mfr = $service->load($anvl);

        $result = $service->resolveForEntity($mfr, 'GRIN');

        self::assertSame('GRIN', $result['code']);
        self::assertSame('Greycat Industrial', $result['name']);
    }

    public function test_resolve_for_entity_falls_back_to_xml_values_when_uncurated(): void
    {
        $unknown = $this->writeManufacturerXml('scitemmanufacturer.xx.xml', 'XX', 'XX', 'xx-uuid', '@manufacturer_NameXX');
        $service = $this->bootServiceWithManufacturers(['xx-uuid' => $unknown]);
        $mfr = $service->load($unknown);

        $result = $service->resolveForEntity($mfr, null);

        self::assertSame('XX', $result['code']);
        self::assertSame('xx-uuid', $result['uuid']);
    }

    public function test_resolve_for_entity_returns_null_for_uncurated_paint_logo(): void
    {
        $placeholder = $this->writeManufacturerXml('paintcolorlogos/paint_x_logo.xml', 'Paint_X_Logo', '', 'logo-uuid', '@LOC_PLACEHOLDER');
        $copied = $this->writeManufacturerXml('paintcolorlogos/paint_y_logo.xml', 'Paint_Y_Logo', '', 'logo2-uuid', '@manufacturer_NameRSI');
        $service = $this->bootServiceWithManufacturers(['logo-uuid' => $placeholder, 'logo2-uuid' => $copied]);

        self::assertNull($service->resolveForEntity($service->load($placeholder), null));
        self::assertNull($service->resolveForEntity($service->load($copied), null));
    }

    public function test_resolve_for_entity_curated_fact_overrides_paint_logo(): void
    {
        $this->useWikiManufacturers(['KRIG' => 'Kruger Intergalactic']);

        $krig = $this->writeManufacturerXml('scitemmanufacturer.krig.xml', 'KRIG', 'KRIG', 'krig-uuid', '@manufacturer_NameKRIG');
        $logo = $this->writeManufacturerXml('paintcolorlogos/paint_x_logo.xml', 'Paint_X_Logo', '', 'logo-uuid', '@LOC_PLACEHOLDER');
        $service = $this->bootServiceWithManufacturers(['krig-uuid' => $krig, 'logo-uuid' => $logo]);
        $mfr = $service->load($logo);

        $result = $service->resolveForEntity($mfr, 'KRIG');

        self::assertSame('KRIG', $result['code']);
        self::assertSame('Kruger Intergalactic', $result['name']);
        self::assertSame('krig-uuid', $result['uuid']);
    }

    public function test_canonical_iterator_yields_manufacturers_with_non_manufacturer_name_tokens(): void
    {
        $this->useWikiManufacturers(['REYO' => 'Revel & York', 'SELA' => 'SELF-LAND']);

        $reyo = $this->writeManufacturerXml('scitemmanufacturer.reyo.xml', 'REYO', 'REYO', 'reyo-uuid', '@items_hangarNameRevelYork');
        $sela = $this->writeManufacturerXml('scitemmanufacturer.sela.xml', 'SELA', 'SELA', 'sela-uuid', '@items_hangarNameSelfLand');

        $service = $this->bootServiceWithManufacturers([
            'reyo-uuid' => $reyo,
            'sela-uuid' => $sela,
        ]);

        $codes = [];
        foreach ($service->canonicalIterator() as $mfr) {
            $codes[$mfr->getCode()] = $mfr->getUuid();
        }

        self::assertSame(['REYO' => 'reyo-uuid', 'SELA' => 'sela-uuid'], $codes);
        self::assertSame('reyo-uuid', $service->resolveCanonicalByCode('REYO')['uuid'] ?? null);
    }

    public function test_code_alias_relabels_code_and_name_but_preserves_xml_uuid(): void
    {
        $this->useWikiManufacturers(['BEHR' => 'Behring Applied Technology']);

        $beh = $this->writeManufacturerXml('scitemmanufacturer.behr.xml', 'BEH', 'BEH', 'beh-xml-uuid', '@manufacturer_NameBEH');

        $service = $this->bootServiceWithManufacturers(['beh-xml-uuid' => $beh]);

        $result = $service->resolveCanonicalByNameOrCode('Behring', 'BEH');

        self::assertSame('BEHR', $result['code']);
        self::assertSame('Behring Applied Technology', $result['name']);
        self::assertSame('beh-xml-uuid', $result['uuid']);
    }

    public function test_resolve_canonical_by_code_honors_alias(): void
    {
        $this->useWikiManufacturers(['VNCL' => 'Vanduul Clans']);

        $vnc = $this->writeManufacturerXml('scitemmanufacturer.vncl.xml', 'VNC', 'VNC', 'vnc-xml-uuid', '@manufacturer_NameVNC');

        $service = $this->bootServiceWithManufacturers(['vnc-xml-uuid' => $vnc]);

        $result = $service->resolveCanonicalByCode('VNC');

        self::assertSame('VNCL', $result['code']);
        self::assertSame('Vanduul Clans', $result['name']);
        self::assertSame('vnc-xml-uuid', $result['uuid']);
    }

    public function test_code_alias_does_not_apply_for_same_code_variant_names(): void
    {
        $this->useWikiManufacturers(['BANU' => 'Banu Souli']);

        $banu = $this->writeManufacturerXml('scitemmanufacturer.banu.xml', 'BANU', 'BANU', 'banu-xml-uuid');

        $service = $this->bootServiceWithManufacturers(['banu-xml-uuid' => $banu]);

        $result = $service->resolveCanonicalByNameOrCode('Banu', 'BANU');

        self::assertSame('BANU', $result['code']);
        self::assertSame('Banu Souli', $result['name']);
        self::assertSame('banu-xml-uuid', $result['uuid']);
    }

    public function test_canonical_iterator_yields_codeless_placeholder_record_with_curated_element_code(): void
    {
        $this->useWikiManufacturers(['LBCO' => 'Lightning Bolt Co.']);

        $path = $this->writeManufacturerXml(
            'lbco.xml',
            'LBCO',
            null,
            'lbco-placeholder-uuid',
            '@LOC_PLACEHOLDER',
        );

        $service = $this->bootServiceWithManufacturers(['lbco-placeholder-uuid' => $path]);

        $yielded = array_map(
            static fn ($doc) => $doc->getUuid(),
            iterator_to_array($service->canonicalIterator(), false),
        );

        self::assertContains('lbco-placeholder-uuid', $yielded);
    }

    public function test_resolve_for_entity_canonicalizes_codeless_placeholder_record(): void
    {
        $this->useWikiManufacturers(['LBCO' => 'Lightning Bolt Co.']);

        $path = $this->writeManufacturerXml(
            'lbco.xml',
            'LBCO',
            null,
            'lbco-placeholder-uuid',
            '@LOC_PLACEHOLDER',
        );

        $service = $this->bootServiceWithManufacturers(['lbco-placeholder-uuid' => $path]);

        $result = $service->resolveForEntity($service->load($path), null);

        self::assertSame('LBCO', $result['code']);
        self::assertSame('Lightning Bolt Co.', $result['name']);
        self::assertSame('lbco-placeholder-uuid', $result['uuid']);
    }

    public function test_identity_less_placeholder_record_resolves_to_null_for_entities(): void
    {
        $path = $this->writeManufacturerXml(
            'placeholder.xml',
            'PLACEHOLDER',
            null,
            'placeholder-uuid',
            '@LOC_PLACEHOLDER',
        );

        $service = $this->bootServiceWithManufacturers(['placeholder-uuid' => $path]);

        self::assertNull($service->resolveForEntity($service->load($path), null));
    }

    public function test_alias_record_joins_on_primary_record_uuid(): void
    {
        $this->useWikiManufacturers(['ASAD' => 'Associated Sciences & Development']);

        $primary = $this->writeManufacturerXml(
            'scitemmanufacturer.asad.xml',
            'ASAD',
            'ASAD',
            'primary-asad-uuid',
        );
        $alias = $this->writeManufacturerXml(
            'asd_lo.xml',
            'ASD_LO',
            'ASD',
            'alias-asd-uuid',
        );

        $service = $this->bootServiceWithManufacturers([
            'primary-asad-uuid' => $primary,
            'alias-asd-uuid' => $alias,
        ]);

        $result = $service->resolveForEntity($service->load($alias), null);

        self::assertSame('ASAD', $result['code']);
        self::assertSame('primary-asad-uuid', $result['uuid']);
    }

    public function test_uncurated_element_suffix_stays_dropped_from_canonical_iterator(): void
    {
        $this->useWikiManufacturers(['LBCO' => 'Lightning Bolt Co.']);

        $path = $this->writeManufacturerXml(
            'shop_kelto.xml',
            'Shop_KelTo',
            null,
            'shop-kelto-uuid',
            '@LOC_PLACEHOLDER',
        );

        $service = $this->bootServiceWithManufacturers(['shop-kelto-uuid' => $path]);

        $yielded = array_map(
            static fn ($doc) => $doc->getUuid(),
            iterator_to_array($service->canonicalIterator(), false),
        );

        self::assertNotContains('shop-kelto-uuid', $yielded);

        self::assertNull($service->resolveForEntity($service->load($path), null));
    }

    private function writeManufacturerXml(
        string $fileName,
        string $className,
        ?string $code,
        string $uuid,
        string $nameKey = '@manufacturer_NameRSI',
    ): string {
        $codeAttr = $code === null ? '' : sprintf(' Code="%s"', $code);

        return $this->writeFile(
            "records/scitemmanufacturer/{$fileName}",
            <<<XML
            <SCItemManufacturer.{$className}{$codeAttr} __type="SCItemManufacturer" __ref="{$uuid}" __path="libs/foundry/records/scitemmanufacturer/{$fileName}">
                <Localization Name="{$nameKey}" ShortName="@LOC_EMPTY" Description="@LOC_EMPTY" __type="SCItemLocalization">
                    <displayFeatures __type="SCExtendedLocalizationLevelParams" />
                </Localization>
            </SCItemManufacturer.{$className}>
            XML
        );
    }

    /**
     * @param  array<string, string>  $uuidToPathMap
     */
    private function bootServiceWithManufacturers(array $uuidToPathMap): ManufacturerService
    {
        $this->writeCacheFiles(uuidToPathMap: $uuidToPathMap);

        $service = new ManufacturerService($this->tempDir);
        $service->initialize();

        return $service;
    }
}
