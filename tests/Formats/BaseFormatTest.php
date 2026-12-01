<?php

namespace Octfx\ScDataDumper\Tests\Formats;

use DOMDocument;
use DOMElement;
use Octfx\ScDataDumper\Formats\BaseFormat;
use Octfx\ScDataDumper\Helper\Element;
use Octfx\ScDataDumper\Tests\Fixtures\TestableFormat;
use Octfx\ScDataDumper\Tests\Fixtures\TestRootDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseFormat::class)]
class BaseFormatTest extends TestCase
{
    protected ?DOMDocument $domDocument = null;

    protected ?DOMElement $rootElement = null;

    protected ?DOMElement $localizationElement = null;

    protected ?TestableFormat $testableFormat = null;

    protected function setUp(): void
    {
        parent::setUp();

        $xmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $this->domDocument = new DOMDocument;
        $this->domDocument->load($xmlFile);

        $this->rootElement = $this->domDocument->documentElement;

        $localizationList = $this->domDocument->getElementsByTagName('Localization');
        if ($localizationList->length > 0) {
            $this->localizationElement = $localizationList->item(0);
        }

        $this->testableFormat = new TestableFormat($this->rootElement);
    }

    protected function tearDown(): void
    {
        $this->domDocument = null;
        $this->rootElement = null;
        $this->localizationElement = null;
        $this->testableFormat = null;

        parent::tearDown();
    }

    public function test_get_basic_path_queries(): void
    {

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityDom = new DOMDocument;
        $entityDom->load($entityXmlFile);
        $entityRoot = $entityDom->documentElement;
        $entityFormat = new TestableFormat($entityRoot);

        $componentsElement = $entityFormat->get('Components/EAPhaseActivePropComponentDef');
        $this->assertInstanceOf(Element::class, $componentsElement, 'Should return Element for valid path');
        $this->assertEquals('EAPhaseActivePropComponentDef', $componentsElement->nodeName, 'Element nodeName should match expected value');

        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;
        $manufacturerFormat = new TestableFormat($manufacturerRoot);

        $displayFeaturesElement = $manufacturerFormat->get('Localization/displayFeatures');
        $this->assertInstanceOf(Element::class, $displayFeaturesElement, 'Should return Element for Localization/displayFeatures path');
        $this->assertEquals('displayFeatures', $displayFeaturesElement->nodeName, 'Element nodeName should be displayFeatures');

        $nonExistentElement = $manufacturerFormat->get('NonExistent/Path', 'default_value');
        $this->assertEquals('default_value', $nonExistentElement, 'Should return default value for non-existent path');

        $nonExistentElement2 = $manufacturerFormat->get('Components/NonExistent', null);
        $this->assertNull($nonExistentElement2, 'Should return null for non-existent path with null default');

        $audioTriggerElement = $manufacturerFormat->get('Localization/displayFeatures/locationAudioPlayTrigger');
        $this->assertInstanceOf(Element::class, $audioTriggerElement, 'Should return Element for 3-level path');
        $this->assertEquals('locationAudioPlayTrigger', $audioTriggerElement->nodeName, 'Element nodeName should be locationAudioPlayTrigger');
        $this->assertEquals('GlobalResourceAudio', $audioTriggerElement->getAttribute('__polymorphicType'), 'Should have correct polymorphicType');
    }

    public function test_get_attribute_queries(): void
    {

        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;
        $manufacturerFormat = new TestableFormat($manufacturerRoot);

        $codeValue = $manufacturerFormat->get('@Code');
        $this->assertEquals('ACAS', $codeValue, 'Should return string attribute value for @Code');

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityDom = new DOMDocument;
        $entityDom->load($entityXmlFile);
        $entityRoot = $entityDom->documentElement;
        $entityFormat = new TestableFormat($entityRoot);

        $invisibleValue = $entityFormat->get('@Invisible');
        $this->assertIsFloat($invisibleValue, 'Should return float for numeric attribute value');
        $this->assertEquals(0.0, $invisibleValue, 'Should return 0.0 for "0" attribute value');

        $bboxValue = $entityFormat->get('@BBoxSelection');
        $this->assertIsFloat($bboxValue, 'Should return float for numeric attribute value');
        $this->assertEquals(0.0, $bboxValue, 'Should return 0.0 for "0" attribute value');

        $typeValue = $manufacturerFormat->get('@__type');
        $this->assertIsString($typeValue, 'Should return string for non-numeric attribute value');
        $this->assertEquals('SCItemManufacturer', $typeValue, 'Should return correct string value');

        $pathValue = $manufacturerFormat->get('@__path');
        $this->assertIsString($pathValue, 'Should return string for path attribute');
        $this->assertEquals('libs/foundry/records/scitemmanufacturer/acas.xml', $pathValue, 'Should return correct path value');

        $missingValue = $manufacturerFormat->get('@NonExistentAttribute', 'default_value');
        $this->assertEquals('default_value', $missingValue, 'Should return default value for non-existent attribute');

        $missingValue2 = $entityFormat->get('@MissingAttribute', null);
        $this->assertNull($missingValue2, 'Should return null for non-existent attribute with null default');
    }

    public function test_get_default_values(): void
    {
        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;
        $manufacturerFormat = new TestableFormat($manufacturerRoot);

        $nonExistentKeyResult = $manufacturerFormat->get('NonExistentKey', 'default_value');
        $this->assertEquals('default_value', $nonExistentKeyResult, 'Should return provided default for non-existent key');

        $nonExistentKeyWithNull = $manufacturerFormat->get('AnotherNonExistentKey', null);
        $this->assertNull($nonExistentKeyWithNull, 'Should return null for missing key when default is null');

        $nonExistentKeyWithFallback = $manufacturerFormat->get('YetAnotherNonExistentKey', 'fallback');
        $this->assertEquals('fallback', $nonExistentKeyWithFallback, 'Should return string default "fallback" for missing key');

        $missingAttributeDefault = $manufacturerFormat->get('Localization/@MissingAttribute', 'attribute_default');
        $this->assertEquals('attribute_default', $missingAttributeDefault, 'Should return default for missing attribute on element query');

        $missingAttributeNull = $manufacturerFormat->get('Localization/@AnotherMissingAttribute', null);
        $this->assertNull($missingAttributeNull, 'Should return null for missing attribute with null default');

        $numericDefault = $manufacturerFormat->get('NonExistentNumericKey', 42);
        $this->assertEquals(42, $numericDefault, 'Should return numeric default for missing key');

        $arrayDefault = $manufacturerFormat->get('NonExistentArrayKey', ['default', 'array']);
        $this->assertEquals(['default', 'array'], $arrayDefault, 'Should return array default for missing key');
    }

    public function test_get_local_mode(): void
    {
        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;
        $manufacturerFormat = new TestableFormat($manufacturerRoot);

        $localizationLocal = $manufacturerFormat->get('Localization', null, true);
        $this->assertInstanceOf(Element::class, $localizationLocal, 'Should return Element for local=true with single-segment key');

        $localizationExplicit = $manufacturerFormat->get('./Localization');
        $this->assertInstanceOf(Element::class, $localizationExplicit, 'Should return Element for ./Localization path');

        $this->assertEquals($localizationExplicit->nodeName, $localizationLocal->nodeName, 'Local=true with single-segment key should match explicit ./ prefix');
        $this->assertEquals('Localization', $localizationLocal->nodeName, 'Element nodeName should be Localization');

        $pathWithSlashLocalFalse = $manufacturerFormat->get('Localization/displayFeatures', null, false);
        $this->assertInstanceOf(Element::class, $pathWithSlashLocalFalse, 'Should return Element for path with / and local=false');

        $pathWithSlashLocalTrue = $manufacturerFormat->get('Localization/displayFeatures', null, true);
        $this->assertInstanceOf(Element::class, $pathWithSlashLocalTrue, 'Should return Element for path with / and local=true');

        $this->assertEquals($pathWithSlashLocalFalse->nodeName, $pathWithSlashLocalTrue->nodeName, 'Path containing / should behave same for local=true and local=false');
        $this->assertEquals('displayFeatures', $pathWithSlashLocalTrue->nodeName, 'Element nodeName should be displayFeatures');

        $attributeLocalTrue = $manufacturerFormat->get('@Code', null, true);
        $this->assertEquals('ACAS', $attributeLocalTrue, 'Should return attribute value with local=true');

        $attributeLocalFalse = $manufacturerFormat->get('@Code', null, false);
        $this->assertEquals('ACAS', $attributeLocalFalse, 'Should return attribute value with local=false');

        $this->assertEquals($attributeLocalFalse, $attributeLocalTrue, 'Attribute query should behave same for local=true and local=false');

        $typeAttribute = $manufacturerFormat->get('@__type', null, true);
        $this->assertEquals('SCItemManufacturer', $typeAttribute, 'Should return correct attribute value with local=true');

    }

    public function test_creating_format_from_child_node(): void
    {
        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;
        $manufacturerFormat = new TestableFormat($manufacturerRoot);

        $localizationElement = $manufacturerFormat->get('Localization', null, true);
        $this->assertInstanceOf(Element::class, $localizationElement, 'Should return Element for Localization child node');

        $localizationFormat = new TestableFormat($localizationElement);

        $displayFeaturesFromChild = $localizationFormat->get('displayFeatures', null, true);
        $this->assertInstanceOf(Element::class, $displayFeaturesFromChild, 'Should return Element for displayFeatures from child format');
        $this->assertEquals('displayFeatures', $displayFeaturesFromChild->nodeName, 'Element nodeName should be displayFeatures');
    }

    public function test_get_with_element_key(): void
    {

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityDom = new DOMDocument;
        $entityDom->load($entityXmlFile);
        $entityRoot = $entityDom->documentElement;

        $formatWithElementKey = new class($entityRoot) extends TestableFormat
        {
            protected ?string $elementKey = 'Components/EAPhaseActivePropComponentDef';
        };

        $elementByElementKey = $formatWithElementKey->get(null);
        $this->assertInstanceOf(Element::class, $elementByElementKey, 'Should return Element when using $elementKey with null $key');
        $this->assertEquals('EAPhaseActivePropComponentDef', $elementByElementKey->nodeName, 'Element nodeName should match $elementKey path');

        $elementWithExplicitKey = $formatWithElementKey->get('Components/EAPhaseActivePropComponentDef');
        $this->assertInstanceOf(Element::class, $elementWithExplicitKey, 'Should return Element for explicit key path');
        $this->assertEquals('EAPhaseActivePropComponentDef', $elementWithExplicitKey->nodeName, 'Element nodeName should match expected value');

        $this->assertEquals(
            $elementByElementKey->nodeName,
            $elementWithExplicitKey->nodeName,
            'Both null $key and explicit key should return same element'
        );

        $formatWithNullElementKey = new class($entityRoot) extends TestableFormat
        {
            protected ?string $elementKey = null;
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Either $key must be provided or $elementKey set');

        $formatWithNullElementKey->get(null);
    }

    public function test_get_root_document_attribute_fix(): void
    {

        $xmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $rootDocument = new TestRootDocument;
        $rootDocument->load($xmlFile);

        $format = new TestableFormat($rootDocument);

        $codeValue = $format->get('@Code');
        $this->assertEquals('ACAS', $codeValue, 'Should return Code attribute value from documentElement');

        $typeValue = $format->get('@__type');
        $this->assertEquals('SCItemManufacturer', $typeValue, 'Should return __type attribute value from documentElement');

        $pathValue = $format->get('@__path');
        $this->assertEquals('libs/foundry/records/scitemmanufacturer/acas.xml', $pathValue, 'Should return __path attribute value from documentElement');

        $refValue = $format->get('@__ref');
        $this->assertEquals('cfc0122d-5275-415a-a656-3dcb3346feb5', $refValue, 'Should return correct __ref value');

        $nonExistentAttribute = $format->get('@NonExistentAttribute', 'default_value');
        $this->assertEquals('default_value', $nonExistentAttribute, 'Should return default value for non-existent attribute');

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityRootDocument = new TestRootDocument;
        $entityRootDocument->load($entityXmlFile);

        $entityFormat = new TestableFormat($entityRootDocument);

        $invisibleValue = $entityFormat->get('@Invisible');
        $this->assertIsFloat($invisibleValue, 'Should return float for numeric attribute "0"');
        $this->assertEquals(0.0, $invisibleValue, 'Should return 0.0 for "0" attribute value');
    }

    public function test_get_exception_both_params_null(): void
    {

        $xmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $dom = new DOMDocument;
        $dom->load($xmlFile);
        $rootElement = $dom->documentElement;

        $formatWithNullElementKey = new class($rootElement) extends TestableFormat
        {
            protected ?string $elementKey = null;
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Element key cannot be null');

        $formatWithNullElementKey->canTransform();
    }

    public function test_has_method(): void
    {

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityDom = new DOMDocument;
        $entityDom->load($entityXmlFile);
        $entityRoot = $entityDom->documentElement;
        $entityFormat = new TestableFormat($entityRoot);

        $hasValidElement = $entityFormat->has('Components/EAPhaseActivePropComponentDef', 'EAPhaseActivePropComponentDef');
        $this->assertTrue($hasValidElement, 'Should return true for existing element with matching name');

        $hasNonExistentPath = $entityFormat->has('nonexistent/path');
        $this->assertFalse($hasNonExistentPath, 'Should return false for non-existent path');

        $hasAnotherNonExistent = $entityFormat->has('Components/NonExistentElement');
        $this->assertFalse($hasAnotherNonExistent, 'Should return false for non-existent element in existing path');

        $hasWrongName = $entityFormat->has('Components/EAPhaseActivePropComponentDef', 'WrongName');
        $this->assertFalse($hasWrongName, 'Should return false for existing element with wrong name');

        $hasAnotherWrongName = $entityFormat->has('Components/EAPhaseActivePropComponentDef', 'EAPhaseActivePropComponentDefXYZ');
        $this->assertFalse($hasAnotherWrongName, 'Should return false for existing element with mismatched name');

        $hasAttribute = $entityFormat->has('@Invisible');
        $this->assertTrue($hasAttribute, 'Should return true for existing attribute query');

        $hasMissingAttribute = $entityFormat->has('@MissingAttribute');
        $this->assertFalse($hasMissingAttribute, 'Should return false for missing attribute query');

        $hasLocalPath = $entityFormat->has('./Components');
        $this->assertTrue($hasLocalPath, 'Should return true for existing element with ./ prefix');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Element key contains invalid format');

        $entityFormat->has('invalid.format');
    }

    public function test_can_transform(): void
    {

        $entityXmlFile = __DIR__.'/../Fixtures/xml/entityclassdefinition_sample.xml';
        $entityDom = new DOMDocument;
        $entityDom->load($entityXmlFile);
        $entityRoot = $entityDom->documentElement;

        $formatWithElementKey = new class($entityRoot) extends TestableFormat
        {
            protected ?string $elementKey = 'Components/EAPhaseActivePropComponentDef';
        };

        $canTransformWithElement = $formatWithElementKey->canTransform();
        $this->assertTrue($canTransformWithElement, 'Should return true when element exists at $elementKey path');

        $manufacturerXmlFile = __DIR__.'/../Fixtures/xml/scitemmanufacturer_sample.xml';
        $manufacturerDom = new DOMDocument;
        $manufacturerDom->load($manufacturerXmlFile);
        $manufacturerRoot = $manufacturerDom->documentElement;

        $formatWithNonExistentElement = new class($manufacturerRoot) extends TestableFormat
        {
            protected ?string $elementKey = 'NonExistent/Path';
        };

        $canTransformWithNonExistent = $formatWithNonExistentElement->canTransform();
        $this->assertFalse($canTransformWithNonExistent, 'Should return false when element does not exist at $elementKey path');

        $formatWithNullItem = new TestableFormat(null);
        $this->assertFalse($formatWithNullItem->canTransform(), 'Should return false when item is null');

        $formatWithNonExistentChild = new class($manufacturerRoot) extends TestableFormat
        {
            protected ?string $elementKey = 'Components/NonExistentElement';
        };

        $canTransformWithNonExistentChild = $formatWithNonExistentChild->canTransform();
        $this->assertFalse($canTransformWithNonExistentChild, 'Should return false for non-existent child element');
    }

    public function test_constructor_rejects_unsupported_type(): void
    {
        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage('must be of type Octfx\\ScDataDumper\\DocumentTypes\\RootDocument|Octfx\\ScDataDumper\\Helper\\Element|DOMNode|null, string given');

        new TestableFormat('not a dom node');
    }

    public function test_helper_methods(): void
    {

        $pascalCase1 = $this->testableFormat->testableToPascalCase('drive_speed');
        $this->assertEquals('DriveSpeed', $pascalCase1, 'Should convert snake_case to PascalCase');

        $pascalCase2 = $this->testableFormat->testableToPascalCase('driveSpeed');
        $this->assertEquals('DriveSpeed', $pascalCase2, 'Should convert camelCase to PascalCase');

        $uuidResult = $this->testableFormat->testableToPascalCase('Uuid');
        $this->assertEquals('UUID', $uuidResult, 'Should convert Uuid to UUID acronym');

        $scuResult = $this->testableFormat->testableToPascalCase('Scu');
        $this->assertEquals('SCU', $scuResult, 'Should convert Scu to SCU acronym');

        $ifcsResult = $this->testableFormat->testableToPascalCase('Ifcs');
        $this->assertEquals('IFCS', $ifcsResult, 'Should convert Ifcs to IFCS acronym');

        $empResult = $this->testableFormat->testableToPascalCase('Emp');
        $this->assertEquals('EMP', $empResult, 'Should convert Emp to EMP acronym');

        $stdItemResult = $this->testableFormat->testableToPascalCase('StdItem');
        $this->assertEquals('stdItem', $stdItemResult, 'Should convert StdItem to stdItem acronym');

        $alreadyPascal = $this->testableFormat->testableToPascalCase('DriveSpeed');
        $this->assertEquals('DriveSpeed', $alreadyPascal, 'Should preserve already PascalCase values');

        $kebabCase = $this->testableFormat->testableToPascalCase('drive-speed');
        $this->assertEquals('DriveSpeed', $kebabCase, 'Should convert kebab-case to PascalCase');

        $mixedUnderscore = $this->testableFormat->testableToPascalCase('some_long_name');
        $this->assertEquals('SomeLongName', $mixedUnderscore, 'Should convert multi-word snake_case to PascalCase');

        $snakeArray = [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'age' => 30,
        ];

        $pascalArray = $this->testableFormat->testableTransformArrayKeysToPascalCase($snakeArray);
        $this->assertEquals('John', $pascalArray['FirstName'], 'Should convert first_name to FirstName');
        $this->assertEquals('Doe', $pascalArray['LastName'], 'Should convert last_name to LastName');
        $this->assertEquals(30, $pascalArray['Age'], 'Should convert age to Age');
        $this->assertArrayNotHasKey('first_name', $pascalArray, 'Should remove snake_case key first_name');
        $this->assertArrayNotHasKey('last_name', $pascalArray, 'Should remove snake_case key last_name');
        $this->assertArrayNotHasKey('age', $pascalArray, 'Should remove snake_case key age');

        $nestedArray = [
            'user_data' => [
                'first_name' => 'Jane',
                'contact_info' => [
                    'email_address' => 'jane@example.com',
                    'phone_number' => '123-456-7890',
                ],
            ],
            'system_settings' => [
                'drive_speed' => 100,
                'Uuid' => 'some-uuid',
            ],
        ];

        $transformedNested = $this->testableFormat->testableTransformArrayKeysToPascalCase($nestedArray);

        $this->assertArrayHasKey('UserData', $transformedNested, 'Should have UserData key at top level');
        $this->assertArrayHasKey('FirstName', $transformedNested['UserData'], 'Should have FirstName in nested array');
        $this->assertEquals('Jane', $transformedNested['UserData']['FirstName'], 'Should preserve value for FirstName');
        $this->assertArrayHasKey('ContactInfo', $transformedNested['UserData'], 'Should have ContactInfo in nested array');
        $this->assertArrayHasKey('EmailAddress', $transformedNested['UserData']['ContactInfo'], 'Should have EmailAddress in deeply nested array');
        $this->assertEquals('jane@example.com', $transformedNested['UserData']['ContactInfo']['EmailAddress'], 'Should preserve email value');
        $this->assertArrayHasKey('SystemSettings', $transformedNested, 'Should have SystemSettings key');
        $this->assertArrayHasKey('DriveSpeed', $transformedNested['SystemSettings'], 'Should have DriveSpeed');
        $this->assertEquals(100, $transformedNested['SystemSettings']['DriveSpeed'], 'Should preserve speed value');
        $this->assertArrayHasKey('UUID', $transformedNested['SystemSettings'], 'Should convert Uuid to UUID acronym');
        $this->assertEquals('some-uuid', $transformedNested['SystemSettings']['UUID'], 'Should preserve UUID value');

        $nullInput = $this->testableFormat->testableTransformArrayKeysToPascalCase(null);
        $this->assertEquals([], $nullInput, 'Should return empty array for null input');

        $formatInput = $this->testableFormat;
        $formatResult = $this->testableFormat->testableTransformArrayKeysToPascalCase($formatInput);
        $this->assertIsArray($formatResult, 'Should convert BaseFormat to array');
        $this->assertArrayHasKey('code', $formatResult, 'Should have code key from BaseFormat toArray()');
        $this->assertEquals('ACAS', $formatResult['code'], 'Should preserve code value from toArray()');

        $arrayWithNulls = [
            'name' => 'Test',
            'description' => null,
            'tags' => [],
            'value' => 42,
            'metadata' => null,
            'empty_collection' => [],
        ];

        $cleanedArray = $this->testableFormat->testableRemoveNullValues($arrayWithNulls);

        $this->assertArrayHasKey('name', $cleanedArray, 'Should keep name key');
        $this->assertEquals('Test', $cleanedArray['name'], 'Should keep name value');

        $this->assertArrayHasKey('value', $cleanedArray, 'Should keep value key');
        $this->assertEquals(42, $cleanedArray['value'], 'Should keep value');

        $this->assertArrayNotHasKey('description', $cleanedArray, 'Should remove description key (null)');
        $this->assertArrayNotHasKey('tags', $cleanedArray, 'Should remove tags key (empty array)');
        $this->assertArrayNotHasKey('metadata', $cleanedArray, 'Should remove metadata key (null)');
        $this->assertArrayNotHasKey('empty_collection', $cleanedArray, 'Should remove empty_collection key (empty array)');

        $nestedWithNulls = [
            'user' => [
                'name' => 'Alice',
                'email' => null,
                'profile' => [
                    'bio' => 'A bio',
                    'avatar' => null,
                ],
                'settings' => [],
            ],
            'options' => [
                'theme' => 'dark',
                'notifications' => null,
            ],
            'empty_section' => [],
        ];

        $cleanedNested = $this->testableFormat->testableRemoveNullValues($nestedWithNulls);

        $this->assertArrayHasKey('user', $cleanedNested, 'Should keep user key');
        $this->assertArrayHasKey('name', $cleanedNested['user'], 'Should keep user.name');
        $this->assertEquals('Alice', $cleanedNested['user']['name'], 'Should keep user.name value');

        $this->assertArrayNotHasKey('email', $cleanedNested['user'], 'Should remove user.email (null)');

        $this->assertArrayHasKey('profile', $cleanedNested['user'], 'Should keep user.profile');
        $this->assertArrayHasKey('bio', $cleanedNested['user']['profile'], 'Should keep user.profile.bio');
        $this->assertEquals('A bio', $cleanedNested['user']['profile']['bio'], 'Should keep bio value');

        $this->assertArrayNotHasKey('avatar', $cleanedNested['user']['profile'], 'Should remove user.profile.avatar (null)');
        $this->assertArrayNotHasKey('settings', $cleanedNested['user'], 'Should remove user.settings (empty array)');

        $this->assertArrayHasKey('options', $cleanedNested, 'Should keep options');
        $this->assertArrayHasKey('theme', $cleanedNested['options'], 'Should keep options.theme');
        $this->assertEquals('dark', $cleanedNested['options']['theme'], 'Should keep theme value');
        $this->assertArrayNotHasKey('notifications', $cleanedNested['options'], 'Should remove options.notifications (null)');

        $this->assertArrayNotHasKey('empty_section', $cleanedNested, 'Should remove empty_section (empty array)');

        $arrayWithEmptyString = [
            'name' => '',
            'null_value' => null,
            'number' => 0,
            'boolean' => false,
        ];

        $cleanedWithEmptyString = $this->testableFormat->testableRemoveNullValues($arrayWithEmptyString);
        $this->assertArrayHasKey('name', $cleanedWithEmptyString, 'Should keep empty string key');
        $this->assertEquals('', $cleanedWithEmptyString['name'], 'Should preserve empty string value');
        $this->assertArrayHasKey('number', $cleanedWithEmptyString, 'Should keep zero key');
        $this->assertEquals(0, $cleanedWithEmptyString['number'], 'Should preserve zero value');
        $this->assertArrayHasKey('boolean', $cleanedWithEmptyString, 'Should keep false key');
        $this->assertFalse($cleanedWithEmptyString['boolean'], 'Should preserve false value');
        $this->assertArrayNotHasKey('null_value', $cleanedWithEmptyString, 'Should remove null value');
    }

    public function test_to_json(): void
    {

        $jsonOutput = $this->testableFormat->toJson();
        $this->assertIsString($jsonOutput, 'Should return JSON string');
        $this->assertNotEmpty($jsonOutput, 'Should return non-empty JSON string');

        $decodedData = json_decode($jsonOutput, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decodedData, 'Should decode to array');

        $this->assertStringNotContainsString("\n", $jsonOutput, 'Should not contain newlines');
        $this->assertStringNotContainsString('    ', $jsonOutput, 'Should not contain indentation');

        $originalArray = $this->testableFormat->toArray();
        $this->assertEquals($originalArray, $decodedData, 'Decoded JSON should match original array from toArray()');

        $formatWithSlashes = new class($this->rootElement) extends TestableFormat
        {
            public function toArray(): ?array
            {
                return [
                    'path' => 'libs/foundry/records/scitemmanufacturer/acas.xml',
                    'url' => 'https://example.com/api/v1/data',
                    'file' => 'C:/Users/test/file.json',
                ];
            }
        };

        $jsonWithSlashes = $formatWithSlashes->toJson();
        $this->assertStringNotContainsString('\\/', $jsonWithSlashes, 'Should not have escaped slashes (\\/)');
        $this->assertStringContainsString('libs/foundry/records/scitemmanufacturer/acas.xml', $jsonWithSlashes, 'Should preserve slashes in path');
        $this->assertStringContainsString('https://example.com/api/v1/data', $jsonWithSlashes, 'Should preserve slashes in URL');
        $this->assertStringContainsString('C:/Users/test/file.json', $jsonWithSlashes, 'Should preserve slashes in file path');

        $decodedSlashes = json_decode($jsonWithSlashes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals('libs/foundry/records/scitemmanufacturer/acas.xml', $decodedSlashes['path'], 'Path value should be correct');
        $this->assertEquals('https://example.com/api/v1/data', $decodedSlashes['url'], 'URL value should be correct');
        $this->assertEquals('C:/Users/test/file.json', $decodedSlashes['file'], 'File path value should be correct');

        $formatWithUnencodable = new class($this->rootElement) extends TestableFormat
        {
            public function toArray(): ?array
            {
                return [
                    'infinity' => INF,
                    'nan' => NAN,
                ];
            }
        };

        $this->expectException(\JsonException::class);
        $this->expectExceptionMessage('Inf and NaN cannot be JSON encoded');

        $formatWithUnencodable->toJson();
    }
}
