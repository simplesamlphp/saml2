<?php

declare(strict_types=1);

namespace SimpleSAML\Test\SAML2\Vulnerabilities;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SimpleSAML\SAML2\Compat\AbstractContainer;
use SimpleSAML\SAML2\Compat\ContainerSingleton;
use SimpleSAML\SAML2\Compat\MockContainer;
use SimpleSAML\SAML2\Configuration\IdentityProvider;
use SimpleSAML\SAML2\Signature\Validator;
use SimpleSAML\SAML2\XML\saml\Assertion;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XMLSecurity\Exception\SignatureVerificationFailedException;
use SimpleSAML\XMLSecurity\TestUtils\PEMCertificatesMock;

/**
 * @package simplesamlphp/saml2
 */
#[Group('vulnerabilities')]
final class XmlSignatureWrappingTest extends TestCase
{
    /** @var \SimpleSAML\SAML2\Signature\Validator */
    private static Validator $signatureValidator;

    /** @var \SimpleSAML\SAML2\Configuration\IdentityProvider */
    private static IdentityProvider $identityProviderConfiguration;

    /** @var \SimpleSAML\SAML2\Compat\AbstractContainer */
    private static AbstractContainer $containerBackup;


    /**
     */
    public static function setUpBeforeClass(): void
    {
        self::$containerBackup = ContainerSingleton::getInstance();

        $container = new MockContainer();
        $container->setBlacklistedSignatureAlgorithms([]);
        $container->setClock(self::$containerBackup->getClock());
        ContainerSingleton::setContainer($container);

        self::$signatureValidator = new Validator(new NullLogger());

        self::$identityProviderConfiguration = new IdentityProvider(
            ['certificateData' => PEMCertificatesMock::getPlainCertificateContents(PEMCertificatesMock::CERTIFICATE)],
        );
    }


    /**
     */
    public static function tearDownAfterClass(): void
    {
        ContainerSingleton::setContainer(self::$containerBackup);
    }


    /**
     */
    public function testThatASignatureReferencingAnEmbeddedAssertionIsNotValid(): void
    {
        $this->expectException(SignatureVerificationFailedException::class);
        $this->expectExceptionMessage('Failed to verify signature.');

        $assertion = $this->getSignedAssertionWithEmbeddedAssertionReferencedInSignature();
        self::$signatureValidator->hasValidSignature($assertion, self::$identityProviderConfiguration);
    }


    /**
     */
    public function testThatASignatureReferencingAnotherAssertionIsNotValid(): void
    {
        $this->expectException(SignatureVerificationFailedException::class);
        $this->expectExceptionMessage('Failed to verify signature.');

        $assertion = $this->getSignedAssertionWithSignatureThatReferencesAnotherAssertion();
        self::$signatureValidator->hasValidSignature($assertion, self::$identityProviderConfiguration);
    }


    /**
     * @return \SimpleSAML\SAML2\XML\saml\Assertion
     */
    private function getSignedAssertionWithSignatureThatReferencesAnotherAssertion(): Assertion
    {
        $document = DOMDocumentFactory::fromFile(
            dirname(__DIR__, 1) . '/resources/xml/vulnerabilities/signedAssertionWithInvalidReferencedId.xml',
        );

        /** @var \Dom\Element $element */
        $element = $document->firstChild;
        return Assertion::fromXML($element);
    }


    /**
     * @return \SimpleSAML\SAML2\XML\saml\Assertion
     */
    private function getSignedAssertionWithEmbeddedAssertionReferencedInSignature(): Assertion
    {
        $document = DOMDocumentFactory::fromFile(
            dirname(__DIR__, 1) . '/resources/xml/vulnerabilities/signedAssertionReferencedEmbeddedAssertion.xml',
        );

        /** @var \Dom\Element $element */
        $element = $document->firstChild;
        return Assertion::fromXML($element);
    }
}
