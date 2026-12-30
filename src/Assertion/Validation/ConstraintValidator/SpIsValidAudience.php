<?php

declare(strict_types=1);

namespace SimpleSAML\SAML2\Assertion\Validation\ConstraintValidator;

use SimpleSAML\SAML2\Assert\Assert;
use SimpleSAML\SAML2\Assertion\Validation\AssertionConstraintValidator;
use SimpleSAML\SAML2\Assertion\Validation\Result;
use SimpleSAML\SAML2\Configuration\ServiceProvider;
use SimpleSAML\SAML2\Configuration\ServiceProviderAware;
use SimpleSAML\SAML2\Constants as C;
use SimpleSAML\SAML2\XML\saml\Assertion;

use function implode;
use function sprintf;
use function strval;

class SpIsValidAudience implements
    AssertionConstraintValidator,
    ServiceProviderAware
{
    /**
     * @var \SimpleSAML\SAML2\Configuration\ServiceProvider
     */
    private ServiceProvider $serviceProvider;


    /**
     * @param \SimpleSAML\SAML2\Configuration\ServiceProvider $serviceProvider
     */
    public function setServiceProvider(ServiceProvider $serviceProvider): void
    {
        $this->serviceProvider = $serviceProvider;
    }


    /**
     * @param \SimpleSAML\SAML2\XML\saml\Assertion $assertion
     * @param \SimpleSAML\SAML2\Assertion\Validation\Result $result
     *
     * @throws \SimpleSAML\Assert\AssertionFailedException if assertions are false
     */
    public function validate(Assertion $assertion, Result $result): void
    {
        Assert::notEmpty($this->serviceProvider);

        $needAudience = false;

        // 4.1.4.2 <Response> Usage
        // The assertion(s) containing a bearer subject confirmation
        // MUST contain an <AudienceRestriction> including the
        // service provider's unique identifier as an <Audience>.
        $subjectConfirmation = $assertion->getSubject()?->getSubjectConfirmation() ?? [];
        foreach ($subjectConfirmation as $confirmation) {
            if ($confirmation->getMethod()->equals(C::CM_BEARER)) {
                $needAudience = true;
                break;
            }
        }

        $entityId = $this->serviceProvider->getEntityId();
        $audienceRestrictions = $assertion->getConditions()?->getAudienceRestriction();
        if (empty($audienceRestrictions)) {
            if ($needAudience) {
                $result->addError(sprintf(
                    'The configured Service Provider [%s] is not a valid audience for the assertion.'
                      . ' There is no %s-element',
                    strval($entityId),
                    $audienceRestrictions === null ? 'Conditions' : 'AudienceRestriction',
                ));
            }

            return;
        }

        foreach ($audienceRestrictions as $audienceRestriction) {
            $all = [];
            $validAudienceRestriction = false;

            $audiences = $audienceRestriction->getAudience();
            foreach ($audiences as $audience) {
                if ($entityId === $audience->getContent()->getValue()) {
                    $validAudienceRestriction = true;
                    break 1;
                }
                $all[] = $audience->getContent()->getValue();
            }

            if ($validAudienceRestriction === false) {
                $result->addError(sprintf(
                    'The configured Service Provider [%s] is not a valid audience for the assertion. Audiences: [%s]',
                    strval($entityId),
                    implode(', ', $all),
                ));
            }
        }
    }
}
