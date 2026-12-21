<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Vulnerabilities;

use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use SimpleSAML\SAML2\Certificate\Key;
use SimpleSAML\SAML2\Certificate\KeyCollection;
use SimpleSAML\SAML2\Certificate\KeyLoader;
use SimpleSAML\SAML2\Certificate\X509;
use SimpleSAML\SAML2\Configuration\CertificateProvider;
use SimpleSAML\SAML2\Configuration\IdentityProvider;
use SimpleSAML\SAML2\Signature\PublicKeyValidator;
use SimpleSAML\SAML2\XML\samlp\Response;
use SimpleSAML\TestUtils\SimpleTestLogger;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XMLSecurity\TestUtils\PEMCertificatesMock;

/**
 * Regression: PublicKeyValidator must only accept keys configured for signing.
 *
 * An IdP key marked encryption-only ('encryption' => true, 'signing' => false)
 * must never be used to validate Response / Assertion signatures.
 *
 * @package simplesamlphp/saml2
 */
#[CoversClass(PublicKeyValidator::class)]
final class PublicKeyValidatorKeyUsageTest extends MockeryTestCase
{
    /**
     * Control: KeyLoader with usage=signing returns only the signing key.
     * The bug was that PublicKeyValidator called extractPublicKeys() with no
     * usage argument, so the filter never ran.
     */
    #[Group('signature')]
    #[Group('vulnerabilities')]
    public function testKeyLoaderHonoursSigningUsageFilter(): void
    {
        $signingCert = PEMCertificatesMock::getPlainCertificateContents(
            PEMCertificatesMock::CERTIFICATE
        );
        // Use a different certificate for the encryption-only entry so the
        // two keys are distinguishable.
        $encryptionCert = PEMCertificatesMock::getPlainCertificateContents(
            PEMCertificatesMock::OTHER_CERTIFICATE
        );

        $config = new IdentityProvider([
            'keys' => [
                [
                    'type'            => 'X509Certificate',
                    'X509Certificate' => $signingCert,
                    'signing'         => true,
                    'encryption'      => false,
                ],
                [
                    'type'            => 'X509Certificate',
                    'X509Certificate' => $encryptionCert,
                    'signing'         => false,
                    'encryption'      => true,
                ],
            ],
        ]);

        $withUsage = KeyLoader::extractPublicKeys($config, Key::USAGE_SIGNING);
        $withoutUsage = KeyLoader::extractPublicKeys($config); // null usage

        $this->assertCount(1, $withUsage, 'usage=signing must return only the signing key');
        $this->assertCount(2, $withoutUsage, 'usage=null (the old PublicKeyValidator path) returns both keys');
    }

    /**
     * Regression: after the fix, canValidate() / hasValidSignature() must
     * ignore encryption-only keys.
     *
     * We mock KeyLoader so the test stays focused on PublicKeyValidator's
     * contract with extractPublicKeys().
     */
    #[Group('signature')]
    #[Group('vulnerabilities')]
    public function testPublicKeyValidatorRequestsSigningUsageFromKeyLoader(): void
    {
        $mockConfig = Mockery::mock(CertificateProvider::class);
        $mockSignedElement = Mockery::mock(Response::class);

        $keyLoader = Mockery::mock(KeyLoader::class);
        $keyLoader
            ->shouldReceive('extractPublicKeys')
            // The critical assertion: the usage argument must be 'signing'
            ->with($mockConfig, Key::USAGE_SIGNING)
            ->once()
            ->andReturn(new KeyCollection()); // empty → canValidate returns false

        $validator = new PublicKeyValidator(new NullLogger(), $keyLoader);

        $this->assertFalse(
            $validator->canValidate($mockSignedElement, $mockConfig),
            'With only encryption-only keys (or none), canValidate must be false'
        );
    }

    /**
     * End-to-end style: a Response signed with a key that is configured only
     * for encryption must be rejected once the usage filter is applied.
     *
     * Uses the real signed fixture that ships with the library and an
     * IdentityProvider that deliberately marks that certificate as
     * encryption-only.
     */
    #[Group('signature')]
    #[Group('vulnerabilities')]
    public function testEncryptionOnlyKeyIsRejectedForSignatureValidation(): void
    {
        // The fixture is signed with the "signed.simplesamlphp.org" certificate.
        $encryptionOnlyConfig = new IdentityProvider([
            'keys' => [
                [
                    'type'            => 'X509Certificate',
                    'X509Certificate' => PEMCertificatesMock::getPlainCertificateContents(
                        PEMCertificatesMock::CERTIFICATE
                    ),
                    'signing'         => false,   // <-- the bug allowed this
                    'encryption'      => true,
                ],
            ],
        ]);

        $validator = new PublicKeyValidator(new SimpleTestLogger(), new KeyLoader());

        $doc = DOMDocumentFactory::fromFile(
            dirname(__FILE__, 2) . '/resources/xml/response/signedresponse_with_unsignedassertion.xml'
        );
        $response = Response::fromXML($doc->documentElement);

        // After the fix the key is filtered out, so the validator cannot even
        // attempt validation.
        $this->assertFalse(
            $validator->canValidate($response, $encryptionOnlyConfig),
            'Encryption-only key must not be considered for signature validation'
        );
    }

    /**
     * Positive control: the same certificate marked for signing still works.
     */
    #[Group('signature')]
    #[Group('vulnerabilities')]
    public function testSigningKeyIsAccepted(): void
    {
        $signingConfig = new IdentityProvider([
            'keys' => [
                [
                    'type'            => 'X509Certificate',
                    'X509Certificate' => PEMCertificatesMock::getPlainCertificateContents(
                        PEMCertificatesMock::CERTIFICATE
                    ),
                    'signing'         => true,
                    'encryption'      => false,
                ],
            ],
        ]);

        $validator = new PublicKeyValidator(new SimpleTestLogger(), new KeyLoader());

        $doc = DOMDocumentFactory::fromFile(
            dirname(__FILE__, 2) . '/resources/xml/response/signedresponse_with_unsignedassertion.xml'
        );
        $response = Response::fromXML($doc->documentElement);

        $this->assertTrue($validator->canValidate($response, $signingConfig));
        $this->assertTrue($validator->hasValidSignature($response, $signingConfig));
    }
}
