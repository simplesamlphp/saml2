<?php

declare(strict_types=1);

namespace SimpleSAML\Test\SAML2\Binding;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use Exception;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionMethod;
use SimpleSAML\Configuration;
use SimpleSAML\SAML2\Binding\HTTPArtifact;
use SimpleSAML\SAML2\XML\saml\Assertion;
use SimpleSAML\SAML2\XML\saml\Issuer;
use SimpleSAML\SAML2\XML\saml\Subject;
use SimpleSAML\SAML2\XML\samlp\AbstractMessage;
use SimpleSAML\SAML2\XML\samlp\ArtifactResponse;
use SimpleSAML\SAML2\XML\samlp\Response;
use SimpleSAML\Store\StoreFactory;
use SimpleSAML\Utils\HTTP;
use SimpleSAML\XMLSecurity\TestUtils\PEMCertificatesMock;
use SimpleSAML\XMLSecurity\XML\ds\Signature;

use function htmlspecialchars;
use function method_exists;

/**
 * @package simplesamlphp\saml2
 */
#[CoversClass(HTTPArtifact::class)]
final class HTTPArtifactTest extends MockeryTestCase
{
    /**
     * Test that getRedirectURL binds recipient SP entity ID when SP metadata is present.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testGetRedirectURLStoresBoundSPMetadata(): void
    {
        $this->assertRedirectURLStoresRecipient('https://sp.example.org');
    }


    /**
     * Test that getRedirectURL stores null recipient when SP metadata is omitted.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testGetRedirectURLStoresNullWhenNoSPMetadata(): void
    {
        $this->assertRedirectURLStoresRecipient(null);
    }


    private function assertRedirectURLStoresRecipient(?string $spEntityId): void
    {
        $config = Mockery::mock('alias:' . Configuration::class);
        $config->shouldReceive('getInstance')->once()->withNoArgs()->andReturn($config);
        $config->shouldReceive('getString')->once()->with('store.type')->andReturn('sql');

        $store = Mockery::mock();
        $storeFactory = Mockery::mock('alias:' . StoreFactory::class);
        $storeFactory->shouldReceive('getInstance')->once()->with('sql')->andReturn($store);

        $storedArtifact = null;
        $stored = null;
        $expires = null;
        $store->shouldReceive('set')->once()->andReturnUsing(
            function (
                string $type,
                string $artifact,
                array $data,
                int $expiry,
            ) use (
                &$storedArtifact,
                &$stored,
                &$expires,
            ): void {
                $this->assertSame('artifact', $type);
                $storedArtifact = $artifact;
                $stored = $data;
                $expires = $expiry;
            },
        );

        $http = Mockery::mock('overload:' . HTTP::class);
        $http->shouldReceive('addURLparameters')->once()->andReturnUsing(
            function (string $destination, array $params) use (&$storedArtifact): string {
                $this->assertSame('https://sp.example.org/acs', $destination);
                $this->assertSame(['SAMLart' => $storedArtifact], $params);
                return $destination . '?' . http_build_query($params);
            },
        );

        $response = new Response(
            assertion: new Assertion(
                issueInstant: new DateTimeImmutable('now', new DateTimeZone('Z')),
                subject: new Subject(null),
                issuer: new Issuer('https://idp.example.org'),
            ),
            issueInstant: new DateTimeImmutable('now', new DateTimeZone('Z')),
            issuer: new Issuer('https://idp.example.org'),
            destination: 'https://sp.example.org/acs',
        );

        $ha = new HTTPArtifact();
        if ($spEntityId !== null) {
            $config->shouldReceive('getOptionalString')->once()->with('entityid', null)->andReturn($spEntityId);
            $ha->setSPMetadata($config);
        }

        $before = Utilities\Temporal::getTime();
        $url = $ha->getRedirectURL($response);
        $after = Utilities\Temporal::getTime();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $this->assertArrayHasKey('SAMLart', $params);
        $this->assertSame($storedArtifact, $params['SAMLart']);
        $this->assertIsArray($stored);
        $this->assertArrayHasKey('sp', $stored);
        $this->assertSame($spEntityId, $stored['sp']);
        $this->assertIsString($stored['response']);
        $xml = $response->toUnsignedXML();
        $this->assertSame($xml->ownerDocument->saveXML($xml), $stored['response']);
        $this->assertGreaterThanOrEqual($before + 900, $expires);
        $this->assertLessThanOrEqual($after + 900, $expires);
    }


    /**
     * Test that the SAMLart parameter is required.
     */
    public function testArtifactMissingUrlParamThrowsException(): void
    {
        $q = ['a' => 'b', 'c' => 'd'];
        $request = new ServerRequest('GET', 'http://tnyholm.se');
        $request = $request->withQueryParams($q);

        $ha = new HTTPArtifact();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Missing SAMLart parameter.');
        $ha->receive($request);
    }


    /**
     * Distinguish the legacy and the new signature-validation APIs:
     * - Legacy messages: validate(XMLSecurityKey $key)
     * - New XML model: verify($verifier) returning a verified instance
     */
    public function testLegacyVsNewSignatureApiIsDifferent(): void
    {
        $legacyClass = \SAML2\Message::class;
        $newClass = \SimpleSAML\SAML2\XML\samlp\AbstractMessage::class;

        $this->assertTrue(method_exists($legacyClass, 'validate'));
        $this->assertFalse(method_exists($legacyClass, 'verify'));

        $this->assertTrue(method_exists($newClass, 'verify'));
        $this->assertFalse(method_exists($newClass, 'validate'));
    }


    /**
     * @return array<
     *     string,
     *     array{
     *         signed: bool,
     *         verifyThrowsMessage: ?string,
     *         idpMetadata: \SimpleSAML\Configuration,
     *         expectedExceptionMessage: ?string
     *     }
     * >
     */
    public static function provideVerifyArtifactResponseSignatureCases(): array
    {
        $base64Cert = PEMCertificatesMock::getPlainCertificateContents();

        $idpMetadataWithSigningKey = Configuration::loadFromArray(
            [
                'entityid' => 'https://idp.example.test',
                'keys' => [
                    [
                        'type' => 'X509Certificate',
                        'signing' => true,
                        'encryption' => false,
                        'X509Certificate' => $base64Cert,
                    ],
                ],
            ],
            '[idp]',
        );

        $idpMetadataWithoutKeys = Configuration::loadFromArray(
            [
                'entityid' => 'https://idp.example.test',
            ],
            '[idp]',
        );

        return [
            'unsigned ArtifactResponse => throws must be signed' => [
                'signed' => false,
                'verifyThrowsMessage' => null,
                'idpMetadata' => $idpMetadataWithSigningKey,
                'expectedExceptionMessage' => 'ArtifactResponse must be signed.',
            ],
            'signed ArtifactResponse but metadata has no keys => throws (metadata required)' => [
                'signed' => true,
                'verifyThrowsMessage' => null,
                'idpMetadata' => $idpMetadataWithoutKeys,
                'expectedExceptionMessage' => 'Missing certificate in metadata.',
            ],
            'signed ArtifactResponse but verification fails => throws verify exception' => [
                'signed' => true,
                'verifyThrowsMessage' => 'Unable to validate Signature',
                'idpMetadata' => $idpMetadataWithSigningKey,
                'expectedExceptionMessage' => 'Unable to validate Signature',
            ],
            'signed ArtifactResponse and verification ok => returns verified instance' => [
                'signed' => true,
                'verifyThrowsMessage' => null,
                'idpMetadata' => $idpMetadataWithSigningKey,
                'expectedExceptionMessage' => null,
            ],
        ];
    }


    #[DataProvider('provideVerifyArtifactResponseSignatureCases')]
    public function testVerifyArtifactResponseSignatureBasicScenarios(
        bool $signed,
        ?string $verifyThrowsMessage,
        Configuration $idpMetadata,
        ?string $expectedExceptionMessage,
    ): void {
        $artifactResponse = $this->buildArtifactResponseStub($signed, $verifyThrowsMessage);

        if ($expectedExceptionMessage !== null) {
            $this->expectException(Exception::class);
            $this->expectExceptionMessage($expectedExceptionMessage);
        }

        $ha = new HTTPArtifact();
        $verified = $this->callVerifyArtifactResponseSignature($ha, $artifactResponse, $idpMetadata);

        if ($expectedExceptionMessage === null) {
            $this->assertSame($artifactResponse, $verified);
        }
    }


    /**
     * @return array<
     *     string,
     *     array{
     *         verifyThrowsMessage: ?string,
     *         idpMetadata: \SimpleSAML\Configuration,
     *         expectedExceptionMessage: ?string
     *     }
     * >
     */
    public static function provideVerifyMessageSignatureCases(): array
    {
        $base64Cert = PEMCertificatesMock::getPlainCertificateContents();

        $idpMetadataWithSigningKey = Configuration::loadFromArray(
            [
                'entityid' => 'https://idp.example.test',
                'keys' => [
                    [
                        'type' => 'X509Certificate',
                        'signing' => true,
                        'encryption' => false,
                        'X509Certificate' => $base64Cert,
                    ],
                ],
            ],
            '[idp]',
        );

        $idpMetadataWithoutKeys = Configuration::loadFromArray(
            [
                'entityid' => 'https://idp.example.test',
            ],
            '[idp]',
        );

        return [
            'signed message but metadata has no keys => throws (metadata required)' => [
                'verifyThrowsMessage' => null,
                'idpMetadata' => $idpMetadataWithoutKeys,
                'expectedExceptionMessage' => 'Missing certificate in metadata.',
            ],
            'signed message but verification fails => throws verify exception' => [
                'verifyThrowsMessage' => 'Unable to validate Signature',
                'idpMetadata' => $idpMetadataWithSigningKey,
                'expectedExceptionMessage' => 'Unable to validate Signature',
            ],
            'signed message and verification ok => returns verified instance' => [
                'verifyThrowsMessage' => null,
                'idpMetadata' => $idpMetadataWithSigningKey,
                'expectedExceptionMessage' => null,
            ],
        ];
    }


    #[DataProvider('provideVerifyMessageSignatureCases')]
    public function testVerifyMessageSignatureBasicScenarios(
        ?string $verifyThrowsMessage,
        Configuration $idpMetadata,
        ?string $expectedExceptionMessage,
    ): void {
        $message = $this->buildSignedMessageStub($verifyThrowsMessage);

        if ($expectedExceptionMessage !== null) {
            $this->expectException(Exception::class);
            $this->expectExceptionMessage($expectedExceptionMessage);
        }

        $ha = new HTTPArtifact();
        $verified = $this->callVerifyMessageSignature($ha, $message, $idpMetadata);

        if ($expectedExceptionMessage === null) {
            $this->assertSame($message, $verified);
        }
    }


    private function callVerifyArtifactResponseSignature(
        HTTPArtifact $ha,
        ArtifactResponse $artifactResponse,
        Configuration $idpMetadata,
    ): ArtifactResponse {
        $m = new ReflectionMethod(HTTPArtifact::class, 'verifyArtifactResponseSignature');
        /** @var \SimpleSAML\SAML2\XML\samlp\ArtifactResponse $result */
        $result = $m->invoke($ha, $artifactResponse, $idpMetadata);
        return $result;
    }


    private function callVerifyMessageSignature(
        HTTPArtifact $ha,
        AbstractMessage $message,
        Configuration $idpMetadata,
    ): AbstractMessage {
        $m = new ReflectionMethod(HTTPArtifact::class, 'verifyMessageSignature');
        /** @var \SimpleSAML\SAML2\XML\samlp\AbstractMessage $result */
        $result = $m->invoke($ha, $message, $idpMetadata);
        return $result;
    }


    private function buildArtifactResponseStub(bool $signed, ?string $verifyThrowsMessage): ArtifactResponse
    {
        $stub = $this->createStub(ArtifactResponse::class);

        $stub->method('isSigned')->willReturn($signed);

        if ($signed) {
            $stub->method('getSignature')->willReturn(
                self::buildMinimalDsSignature('http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'),
            );
        } else {
            $stub->method('getSignature')->willReturn(null);
        }

        if ($verifyThrowsMessage !== null) {
            $stub->method('verify')->willThrowException(new Exception($verifyThrowsMessage));
        } else {
            $stub->method('verify')->willReturn($stub);
        }

        return $stub;
    }


    private function buildSignedMessageStub(?string $verifyThrowsMessage): AbstractMessage
    {
        $stub = $this->createStub(AbstractMessage::class);

        $stub->method('getSignature')->willReturn(
            self::buildMinimalDsSignature('http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'),
        );

        if ($verifyThrowsMessage !== null) {
            $stub->method('verify')->willThrowException(new Exception($verifyThrowsMessage));
        } else {
            $stub->method('verify')->willReturn($stub);
        }

        return $stub;
    }


    private static function buildMinimalDsSignature(string $signatureAlgorithm): Signature
    {
        $xml =
            '<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#">' .
            '<ds:SignedInfo>' .
            '<ds:CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>' .
            '<ds:SignatureMethod Algorithm="' . htmlspecialchars($signatureAlgorithm, ENT_QUOTES) . '"/>' .
            '<ds:Reference URI="#_dummy">' .
            '<ds:Transforms>' .
            '<ds:Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/>' .
            '<ds:Transform Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>' .
            '</ds:Transforms>' .
            '<ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>' .
            '<ds:DigestValue>AA==</ds:DigestValue>' .
            '</ds:Reference>' .
            '</ds:SignedInfo>' .
            '<ds:SignatureValue>AA==</ds:SignatureValue>' .
            '</ds:Signature>';

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadXML($xml);

        return Signature::fromXML($doc->documentElement);
    }
}
