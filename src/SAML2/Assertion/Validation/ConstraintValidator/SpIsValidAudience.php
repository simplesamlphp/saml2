<?php

declare(strict_types=1);

namespace SAML2\Assertion\Validation\ConstraintValidator;

use SAML2\Assertion;
use SAML2\Assertion\Validation\AssertionConstraintValidator;
use SAML2\Assertion\Validation\Result;
use SAML2\Configuration\ServiceProvider;
use SAML2\Configuration\ServiceProviderAware;
use SAML2\Constants as C;

class SpIsValidAudience implements
    AssertionConstraintValidator,
    ServiceProviderAware
{
    /**
     * @var \SAML2\Configuration\ServiceProvider
     */
    private $serviceProvider;


    /**
     * @param ServiceProvider $serviceProvider
     * @return void
     */
    public function setServiceProvider(ServiceProvider $serviceProvider) : void
    {
        $this->serviceProvider = $serviceProvider;
    }


    /**
     * @param Assertion $assertion
     * @param Result $result
     * @return void
     */
    public function validate(Assertion $assertion, Result $result) : void
    {
        $needAudience = false;

        // 4.1.4.2 <Response> Usage
        // The assertion(s) containing a bearer subject confirmation
        // MUST contain an <AudienceRestriction> including the
        // service provider's unique identifier as an <Audience>.
        $subjectConfirmation = $assertion->getSubjectConfirmation();
        foreach ($subjectConfirmation as $confirmation) {
            if ($confirmation->getMethod() === C::CM_BEARER) {
                $needAudience = true;
                break;
            }
        }

        $entityId = $this->serviceProvider->getEntityId();
        $intendedAudiences = $assertion->getValidAudiences();
        if ($intendedAudiences === null) {
            if ($needAudience) {
                $result->addError(sprintf(
                    'The configured Service Provider [%s] is not a valid audience for the assertion.'
                      . ' There is no Audience',
                    strval($entityId)
                ));
            }
            return;
        }

        if (!in_array($entityId, $intendedAudiences, true)) {
            $result->addError(sprintf(
                'The configured Service Provider [%s] is not a valid audience for the assertion. Audiences: [%s]',
                strval($entityId),
                implode('], [', $intendedAudiences)
            ));
        }
    }
}
