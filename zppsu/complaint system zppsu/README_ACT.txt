ZPPSU PHPUnit ACT starter bundle

INSTALL:
1. Extract ALL contents of this ZIP directly into:
   C:\xampp\htdocs\complaint\zppsu\complaint system zppsu
2. Allow Windows to merge the tests folder and replace composer.json/phpunit.xml if prompted.
3. Start Apache and MySQL in XAMPP.
4. Double-click RUN_PHPUNIT_ACT.bat.

The script creates/uses ONLY the separate database zppsu_complaint_test.
It does not import, clear, or modify zppsu_complaint_system.
The tests themselves clear only the test tables they create/use.

Expected initial suite: 6 tests. Coverage is limited to the two helper files
listed in phpunit.xml, matching the existing project test configuration.
Do not claim 70% whole-system coverage from this starter suite; additional
production modules must be added to the coverage source and tested separately.

Requirements: XAMPP PHP 8.2+, MySQL running, Composer available in PATH,
mysqli enabled, and Xdebug enabled for coverage.
