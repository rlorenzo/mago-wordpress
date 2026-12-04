# Third-party code

`src/Internal/{Calls,Values,FileGate,Shape}.php` are adapted from
[amateescu/mago-drupal](https://github.com/amateescu/mago-drupal) (MIT License, Copyright (c) 2026 the mago-drupal authors),
with the namespace changed and Drupal-specific behavior removed.

Function and constant lists in `src/Internal/WordPress/` are derived from
[WordPress Coding Standards](https://github.com/WordPress/WordPress-Coding-Standards) (MIT License).

`resources/stubs/wordpress-constants.php` is adapted from the `bootstrap.php` of
[szepeviktor/phpstan-wordpress](https://github.com/szepeviktor/phpstan-wordpress) (MIT License), with the
site-configured constants given non-literal values.
