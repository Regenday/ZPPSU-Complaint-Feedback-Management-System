ZPPSU PHPUnit coverage expansion patch

This patch adds tests for helper modules that already exist in the supplied ZPPSU project:
- department_helper.php
- complaint_category_helper.php
- user_settings_helper.php
- feedback_helper.php

It does not modify application code or the live database. Each test uses temporary tables on a connection to zppsu_complaint_test and checks that exact database name before running.

INSTALL
1. Back up your current tests folder.
2. Copy AdditionalHelpersTest.php into:
   C:\xampp\htdocs\complaint\zppsu\complaint system zppsu\tests\
3. Do not replace your existing test files.

IMPORTANT: PHPUnit code coverage only counts files included in the coverage source configuration. Your current report lists only complaint_assignment_helper.php and notification_helper.php. To expand the report, edit your existing phpunit.xml and add these files to its existing <source><include> list:
   complaint_category_helper.php
   department_helper.php
   user_settings_helper.php
   feedback_helper.php

Do not replace the entire phpunit.xml because your current file also contains the test database and suite configuration. Keep its existing settings and add the four <file> entries inside the existing <include> element. Example entries:
   <file>complaint_category_helper.php</file>
   <file>department_helper.php</file>
   <file>user_settings_helper.php</file>
   <file>feedback_helper.php</file>

RUN FROM THE PROJECT ROOT
   set XDEBUG_MODE=coverage
   vendor\bin\phpunit.bat
   vendor\bin\phpunit.bat --coverage-html reports\coverage

Then open:
   start reports\coverage\index.html

The report percentage may change after adding files. Only claim the new percentage shown by the regenerated report. The existing 85.51% applies only to the two helper files currently listed in the report, not the entire application.
