<?php

declare(strict_types=1);

namespace SimpleSAML\Test\SAML2\XML\shibmd;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use SimpleSAML\SAML2\Type\SAMLStringValue;
use SimpleSAML\SAML2\Utils\XPath;
use SimpleSAML\SAML2\XML\shibmd\AbstractShibmdElement;
use SimpleSAML\SAML2\XML\shibmd\Scope;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\TestUtils\ArrayizableElementTestTrait;
use SimpleSAML\XML\TestUtils\SchemaValidationTestTrait;
use SimpleSAML\XML\TestUtils\SerializableElementTestTrait;
use SimpleSAML\XMLSchema\Type\BooleanValue;

use function dirname;
use function strval;

/**
 * Class \SimpleSAML\SAML2\XML\shibmd\Scope
 *
 * @package simplesamlphp/saml2
 */
#[Group('shibmd')]
#[CoversClass(Scope::class)]
#[CoversClass(AbstractShibmdElement::class)]
final class ScopeTest extends TestCase
{
    use ArrayizableElementTestTrait;
    use SchemaValidationTestTrait;
    use SerializableElementTestTrait;


    /**
     */
    public static function setUpBeforeClass(): void
    {
        self::$testedClass = Scope::class;

        self::$xmlRepresentation = DOMDocumentFactory::fromFile(
            dirname(__FILE__, 4) . '/resources/xml/shibmd_Scope.xml',
        );

        self::$arrayRepresentation = [
            'scope' => '^(.*\.)?example\.edu$',
            'isRegexpScope' => true,
        ];
    }


    /**
     * Marshalling a scope in literal (non-regexp) form.
     */
    public function testMarshalling(): void
    {
        $scope = new Scope(
            SAMLStringValue::fromString('example.org'),
            BooleanValue::fromBoolean(false),
        );

        $expectedXml = self::$xmlRepresentation->saveXml(self::$xmlRepresentation->documentElement);
        $this->assertNotFalse($expectedXml);
        $actualXml = strval($scope);

        $this->assertXmlStringEqualsXmlString($expectedXml, $actualXml);
    }


    /**
     * Marshalling a scope which is in regexp form.
     */
    public function testMarshallingRegexp(): void
    {
        $scope = new Scope(
            SAMLStringValue::fromString('^(.*\.)?example\.edu$'),
            BooleanValue::fromBoolean(true),
        );

        $document = DOMDocumentFactory::fromString('<root />');
        $scopeElement = $scope->toXML($document->documentElement);

        $xpCache = XPath::getXPath($scopeElement);
        /** @var \Dom\Element[] $scopeElements */
        $scopeElements = XPath::xpQuery($scopeElement, '/root/saml_shibmd:Scope', $xpCache);
        $this->assertCount(1, $scopeElements);
        $scopeElement = $scopeElements[0];

        $this->assertEquals('^(.*\.)?example\.edu$', $scopeElement->textContent);
        $this->assertEquals('urn:mace:shibboleth:metadata:1.0', $scopeElement->namespaceURI);
        $this->assertEquals('true', $scopeElement->getAttribute('regexp'));
    }


    /**
     * Unmarshalling a scope that does not specify an explicit
     * regexp value (assumed to be false).
     */
    public function testUnmarshallingWithoutRegexpValue(): void
    {
        $scope = Scope::fromXML(self::$xmlRepresentation->documentElement);

        $this->assertEquals('example.org', $scope->getContent());
        $this->assertFalse($scope->isRegexpScope()->toBoolean());
    }


    /**
     * Unmarshalling a scope in regexp form.
     */
    public function testUnmarshallingRegexp(): void
    {
        $document = clone self::$xmlRepresentation;
        $document->documentElement->setAttribute('regexp', 'true');
        $document->documentElement->textContent = '^(.*|)example.edu$';

        $scope = Scope::fromXML($document->documentElement);
        $this->assertEquals('^(.*|)example.edu$', $scope->getContent());
        $this->assertTrue($scope->isRegexpScope()->toBoolean());
    }
}
