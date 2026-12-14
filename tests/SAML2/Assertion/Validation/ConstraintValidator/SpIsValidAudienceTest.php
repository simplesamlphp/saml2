<?php

declare(strict_types=1);

namespace SimpleSAML\Test\SAML2\Assertion\Validation\ConstraintValidator;

use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Clock\ClockInterface;
use SimpleSAML\SAML2\Assertion\Validation\ConstraintValidator\SpIsValidAudience;
use SimpleSAML\SAML2\Assertion\Validation\Result;
use SimpleSAML\SAML2\Configuration\ServiceProvider;
use SimpleSAML\SAML2\Utils;
use SimpleSAML\SAML2\XML\saml\Assertion;
use SimpleSAML\SAML2\XML\saml\Audience;
use SimpleSAML\SAML2\XML\saml\AudienceRestriction;
use SimpleSAML\SAML2\XML\saml\AuthnContext;
use SimpleSAML\SAML2\XML\saml\AuthnContextClassRef;
use SimpleSAML\SAML2\XML\saml\AuthnStatement;
use SimpleSAML\SAML2\XML\saml\Conditions;
use SimpleSAML\SAML2\XML\saml\Issuer;
use SimpleSAML\SAML2\XML\saml\NameID;
use SimpleSAML\SAML2\XML\saml\Subject;
use SimpleSAML\Test\SAML2\Constants as C;

/**
 * Because we're mocking a static call, we have to run it in separate processes so as to no contaminate the other
 * tests.
 *
 * @package simplesamlphp/saml2
 */
#[CoversClass(SpIsValidAudience::class)]
final class SpIsValidAudienceTest extends MockeryTestCase
{
    /** @var \SimpleSAML\SAML2\XML\saml\AuthnStatement */
    private static AuthnStatement $authnStatement;

    /** @var \SimpleSAML\SAML2\XML\saml\Conditions */
    private static Conditions $conditions;

    /** @var \SimpleSAML\SAML2\XML\saml\Issuer */
    private static Issuer $issuer;

    /** @var \SimpleSAML\SAML2\XML\saml\Subject */
    private static Subject $subject;

    /** @var \SimpleSAML\SAML2\Configuration\ServiceProvider&\Mockery\MockInterface */
    private MockInterface $serviceProvider;

    /** @var \Psr\Clock\ClockInterface */
    private static ClockInterface $clock;


    /**
     */
    public static function setUpBeforeClass(): void
    {
        self::$clock = Utils::getContainer()->getClock();

        // Create an Issuer
        self::$issuer = new Issuer(C::ENTITY_IDP);

        // Create Subject
        self::$subject = new Subject(
            new NameID(
                value: "just_a_basic_identifier",
                Format: C::NAMEID_TRANSIENT,
            ),
        );

        // Create the conditions
        self::$conditions = new Conditions(
            null,
            null,
            [],
            [new AudienceRestriction([new Audience(C::ENTITY_SP), new Audience(C::ENTITY_URN)])],
        );

        // Create the statements
        self::$authnStatement = new AuthnStatement(
            new AuthnContext(
                new AuthnContextClassRef(C::AUTHNCONTEXT_CLASS_REF_LOA1),
                null,
                null,
            ),
            self::$clock->now(),
        );
    }


    /**
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->serviceProvider = Mockery::mock(ServiceProvider::class);
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testWhenNoValidAudiencesAreGivenTheAssertionIsValid(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn('entityId');

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertTrue($result->isValid());
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testIfTheSpEntityIdIsNotInTheValidAudiencesTheAssertionIsInvalid(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            conditions: self::$conditions,
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn('anotherEntityId');

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertFalse($result->isValid());
        $this->assertCount(1, $result->getErrors());
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testIfTheSpEntityIdIsNotInAllAudienceRestrictionTheAssertionIsInvalid(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            id: 'abc123',
            subject: self::$subject,
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            conditions: new Conditions(
                null,
                null,
                [],
                [
                    new AudienceRestriction([
                        new Audience(C::ENTITY_SP),
                        new Audience(C::ENTITY_URN),
                    ]),
                    new AudienceRestriction([
                        new Audience(C::ENTITY_URN),
                    ]),
                ],
            ),
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn(C::ENTITY_SP);

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertFalse($result->isValid());
        $this->assertCount(1, $result->getErrors());
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testIfTheSpEntityIdIsNotInEveryAudienceRestrictionTheAssertionIsInvalid(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            id: 'abc123',
            subject: self::$subject,
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            conditions: new Conditions(
                null,
                null,
                [],
                [
                    new AudienceRestriction([
                        new Audience(C::ENTITY_OTHER),
                    ]),
                    new AudienceRestriction([
                        new Audience(C::ENTITY_URN),
                    ]),
                ],
            ),
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn(C::ENTITY_SP);

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertFalse($result->isValid());
        $this->assertCount(2, $result->getErrors());
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testIfTheSpEntityIdIsInEveryAudienceRestrictionTheAssertionIsValid(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            id: 'abc123',
            subject: self::$subject,
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            conditions: new Conditions(
                null,
                null,
                [],
                [
                    new AudienceRestriction([
                        new Audience(C::ENTITY_SP),
                        new Audience(C::ENTITY_OTHER),
                    ]),
                    new AudienceRestriction([
                        new Audience(C::ENTITY_SP),
                        new Audience(C::ENTITY_URN),
                    ]),
                ],
            ),
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn(C::ENTITY_SP);

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertTrue($result->isValid());
        $this->assertCount(0, $result->getErrors());
    }


    /**
     */
    #[Group('assertion-validation')]
    public function testTheAssertionIsValidWhenTheCurrentSpEntityIdIsAValidAudience(): void
    {
        // Create an assertion
        $assertion = new Assertion(
            issuer: self::$issuer,
            issueInstant: self::$clock->now(),
            conditions: self::$conditions,
            statements: [self::$authnStatement],
        );

        $this->serviceProvider->shouldReceive('getEntityId')->andReturn(C::ENTITY_SP);

        $validator = new SpIsValidAudience();
        $validator->setServiceProvider($this->serviceProvider);
        $result    = new Result();

        $validator->validate($assertion, $result);

        $this->assertTrue($result->isValid());
    }
}
