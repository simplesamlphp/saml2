<?php

declare(strict_types=1);

namespace SAML2;

use Exception;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use SAML2\XML\saml\Issuer;

class HTTPArtifactTest extends TestCase
{
    private const IDP = 'https://idp.example.org';

    private const OTHER_IDP = 'https://other-idp.example.org';


    /**
     * The Artifact binding depends on simpleSAMLphp, so receive() itself can only be
     * unit tested for a missing SAMLart parameter.
     * @return void
     */
    public function testArtifactMissingUrlParamThrowsException() : void
    {
        $_REQUEST = ['a' => 'b', 'c' => 'd'];

        $ha = new HTTPArtifact();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Missing SAMLart parameter.');
        $request = $ha->receive();
    }


    /**
     * @return void
     */
    public function testUnsignedArtifactResponseDoesNotValidateEmbeddedResponse() : void
    {
        $message = $this->process($this->buildArtifactResponse($this->buildResponse(self::IDP)));

        $this->assertFalse($message->validate(CertificatesMock::getPublicKeySha256()));
        $this->assertFalse($message->validate(CertificatesMock::getPublicKey2Sha256()));
    }


    /**
     * @return void
     */
    public function testSignedArtifactResponseValidatesEmbeddedResponse() : void
    {
        $message = $this->process($this->buildArtifactResponse($this->buildResponse(self::IDP), true));

        $this->assertTrue($message->validate(CertificatesMock::getPublicKeySha256()));
    }


    /**
     * @return void
     */
    public function testArtifactResponseSignedWithOtherKeyIsRejected() : void
    {
        $message = $this->process($this->buildArtifactResponse($this->buildResponse(self::IDP), true));

        $this->expectException(Exception::class);
        $message->validate(CertificatesMock::getPublicKey2Sha256());
    }


    /**
     * A signature that cannot be processed is ignored on construction, so it must count as unsigned.
     * @return void
     */
    public function testArtifactResponseWithUnusableSignatureDoesNotValidateEmbeddedResponse() : void
    {
        // Duplicate IDs make the signature reference ambiguous.
        $artifactResponse = $this->buildArtifactResponse($this->buildResponse(self::IDP), true, '_response');

        $this->assertFalse($this->process($artifactResponse)->validate(CertificatesMock::getPublicKeySha256()));
    }


    /**
     * @return void
     */
    public function testSignedResponseInUnsignedArtifactResponseValidates() : void
    {
        $message = $this->process($this->buildArtifactResponse($this->buildResponse(self::IDP, true)));

        $this->assertTrue($message->validate(CertificatesMock::getPublicKeySha256()));
    }


    /**
     * @return void
     */
    public function testResponseFromOtherIssuerIsRejected() : void
    {
        $artifactResponse = $this->buildArtifactResponse($this->buildResponse(self::OTHER_IDP), true);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('does not match');
        $this->process($artifactResponse);
    }


    /**
     * @return void
     */
    public function testResponseWithoutIssuerIsBoundThroughItsAssertions() : void
    {
        $message = $this->process($this->buildArtifactResponse($this->buildResponse(null, false, [self::IDP]), true));
        $this->assertInstanceOf(Response::class, $message);

        $artifactResponse = $this->buildArtifactResponse(
            $this->buildResponse(null, false, [self::IDP, self::OTHER_IDP]),
            true
        );
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('does not match');
        $this->process($artifactResponse);
    }


    /**
     * @return void
     */
    public function testMessageWithoutAnyIssuerIsRejected() : void
    {
        $artifactResponse = $this->buildArtifactResponse($this->buildResponse(null), true);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Missing issuer');
        $this->process($artifactResponse);
    }


    private function process(ArtifactResponse $artifactResponse) : Message
    {
        $method = new ReflectionMethod(HTTPArtifact::class, 'extractMessage');
        $method->setAccessible(true);

        return $method->invoke(new HTTPArtifact(), $artifactResponse, self::IDP);
    }


    /**
     * @param string|null $issuer
     * @param bool $sign
     * @param string[] $assertionIssuers
     */
    private function buildResponse(?string $issuer, bool $sign = false, array $assertionIssuers = []) : Response
    {
        $response = new Response();
        $response->setId('_response');
        if ($issuer !== null) {
            $response->setIssuer($this->buildIssuer($issuer));
        }

        $assertions = [];
        foreach ($assertionIssuers as $index => $assertionIssuer) {
            $assertion = new Assertion();
            $assertion->setId('_assertion' . $index);
            $assertion->setIssuer($this->buildIssuer($assertionIssuer));
            $assertions[] = $assertion;
        }
        $response->setAssertions($assertions);

        if ($sign) {
            $response->setSignatureKey($this->getPrivateKey());
        }

        return $response;
    }


    /**
     * Build an ArtifactResponse and parse it back, as if it was received over SOAP.
     */
    private function buildArtifactResponse(
        Response $response,
        bool $sign = false,
        string $id = '_artifactresponse'
    ) : ArtifactResponse {
        $artifactResponse = new ArtifactResponse();
        $artifactResponse->setId($id);
        $artifactResponse->setIssuer($this->buildIssuer(self::IDP));
        $artifactResponse->setAny($response->toSignedXML());
        if ($sign) {
            $artifactResponse->setSignatureKey($this->getPrivateKey());
        }

        $xml = $artifactResponse->toSignedXML();
        $document = DOMDocumentFactory::fromString($xml->ownerDocument->saveXML($xml));

        return new ArtifactResponse($document->documentElement);
    }


    private function buildIssuer(string $value) : Issuer
    {
        $issuer = new Issuer();
        $issuer->setValue($value);

        return $issuer;
    }


    private function getPrivateKey() : XMLSecurityKey
    {
        $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
        $key->loadKey(CertificatesMock::PRIVATE_KEY_PEM);

        return $key;
    }
}
