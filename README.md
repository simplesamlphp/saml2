# SimpleSAMLphp SAML2 library

![CI](https://github.com/simplesamlphp/saml2/actions/workflows/php.yml/badge.svg)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/simplesamlphp/saml2/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/simplesamlphp/saml2/?branch=master)
[![Coverage Status](https://codecov.io/gh/simplesamlphp/saml2/branch/master/graph/badge.svg)](https://codecov.io/gh/simplesamlphp/saml2)
[![Type coverage](https://shepherd.dev/github/simplesamlphp/saml2/coverage.svg)](https://shepherd.dev/github/simplesamlphp/saml2)
[![Psalm Level](https://shepherd.dev/github/simplesamlphp/saml2/level.svg)](https://shepherd.dev/github/simplesamlphp/saml2)

A PHP library for SAML2 related functionality.

It is used by several products, most notably [SimpleSAMLphp](https://www.simplesamlphp.org) and [OpenConext](https://www.openconext.org).

## Before you use it

**DO NOT USE THIS LIBRARY UNLESS YOU ARE INTIMATELY FAMILIAR WITH THE SAML2 SPECIFICATION.**

If you are not familiar with the SAML2 specification and are simply looking to connect your application using SAML2,
you should probably use [SimpleSAMLphp](https://www.simplesamlphp.org).

Note that the **HTTP Artifact Binding and SOAP client do not work** outside of SimpleSAMLphp.

## Which version to pick?

The latest released version (`7.x` range) is the _preferred version_.


## Supported Versions

<table class="tg">
<thead>
  <tr>
    <th class="tg-0pky">Version</th>
    <th class="tg-0pky">Active support</th>
    <th class="tg-0pky">Security support</th>
  </tr>
</thead>
<tbody>
  <tr>
    <td class="tg-d52n">7.0</td>
    <td class="tg-d52n">Next release +6mo</td>
    <td class="tg-d52n">Next release +1yr</td>
  </tr>
  <tr>
    <td class="tg-3wb8">6.3</td>
    <td class="tg-d52n">As long as SimpleSAMLphp 2.5 is supported</td>
    <td class="tg-d52n">As long as SimpleSAMLphp 2.5 is supported</td>
  </tr>
  <tr>
    <td class="tg-3wb8">6.0 - 6.2</td>
    <td class="tg-tw5s">No support</td>
    <td class="tg-tw5s">No support</td>
  </tr>
  <tr>
    <td class="tg-3wb8">5.0</td>
    <td class="tg-tw5s">2026-09-14</td>
    <td class="tg-3wb8">2027-03-14</td>
  </tr>
  <tr>
    <td class="tg-3wb8">4.21</td>
    <td class="tg-tw5s">As long as SimpleSAMLphp 2.6 is supported</td>
    <td class="tg-tw5s">As long as SimpleSAMLphp 2.6 is supported</td>
  </tr>
  <tr>
    <td class="tg-3wb8">4.20</td>
    <td class="tg-d52n">As long as SimpleSAMLphp 2.5 is supported</td>
    <td class="tg-d52n">As long as SimpleSAMLphp 2.5 is supported</td>
  </tr>
  <tr>
    <td class="tg-3wb8">4.19</td>
    <td class="tg-tw5s">2026-09-14</td>
    <td class="tg-3wb8">2027-03-14</td>
  </tr>
  <tr>
    <td class="tg-3wb8">&lt; 4.19</td>
    <td class="tg-tw5s">No support</td>
    <td class="tg-3wb8">No support</td>
  </tr>
</tbody>
</table>

Support is directly tied to supported releases of [SimpleSAMLphp](https://www.simplesamlphp.org).

As of version 5.x we conform to [Semantic Versioning](https://semver.org/).
Be sure to check the [UPGRADING.md](UPGRADING.md) file if you are upgrading from an older version. Here
you will find instructions on how to deal with BC breaking changes between versions.

## Usage

* Install with [Composer](https://getcomposer.org/doc/00-intro.md), run the following command in your project:

```bash
composer require simplesamlphp/saml2:^4.0
```

* Provide the required external dependencies by extending and implementing the ```\SimpleSAML\SAML2\Compat\AbstractContainer```
  then injecting it in the ContainerSingleton (see example below).

* **Make sure you've read the security section below**.

* Use at will.

Example:

```php
    // Use Composers autoloading
    require 'vendor/autoload.php';

    // Implement the Container interface (out of scope for example)
    require 'container.php';
    \SimpleSAML\SAML2\Compat\ContainerSingleton::setContainer($container);

    // Create Issuer
    $issuer = new \SimpleSAML\SAML2\XML\saml\Issuer('https://sp.example.edu');

    // Set up an AuthnRequest
    $request = new \SimpleSAML\SAML2\XML\samlp\AuthnRequest(
        $issuer,
        IDValue::generateId(),
        null,
        'https://idp.example.edu'
    );

    // Send it off using the HTTP-Redirect binding
    $binding = new \SimpleSAML\SAML2\HTTPRedirect();
    $binding->send($request);
```

## License

This library is licensed under the LGPL license version 2.1.
For more details see [LICENSE](https://raw.github.com/simplesamlphp/saml2/master/LICENSE).
