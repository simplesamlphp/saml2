<?php

declare(strict_types=1);

namespace SimpleSAML\SAML2\Utils;

use DOMNode;
use DOMXPath;
use SimpleSAML\SAML2\Constants as C;

/**
 * Compilation of utilities for XPath.
 *
 * @package simplesamlphp/saml2
 */
class XPath extends \SimpleSAML\XMLSecurity\Utils\XPath
{
    /**
     * Get a DOMXPath object that can be used to search for SAML elements.
     *
     * @param \DOMNode $node The document to associate to the DOMXPath object.
     * @param bool $autoregister Whether to auto-register all namespaces used in the document
     *
     * @return \DOMXPath A DOMXPath object ready to use in the given document, with several
     *   saml-related namespaces already registered.
     */
    public static function getXPath(DOMNode $node, bool $autoregister = false): DOMXPath
    {
        $xp = parent::getXPath($node, $autoregister);

        $xp->registerNamespace('saml_protocol', C::NS_SAMLP);
        $xp->registerNamespace('saml_assertion', C::NS_SAML);
        $xp->registerNamespace('saml_metadata', C::NS_MD);
        $xp->registerNamespace('saml_shibmd', C::NS_SHIBMD);

        return $xp;
    }
}
