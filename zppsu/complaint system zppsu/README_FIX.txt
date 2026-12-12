ZPPSU PHPUNIT ACT — DATABASE ISOLATION FIX

WHAT THIS PATCH FIXES
- Rebuilds incomplete/stale PHPUnit tables before every test.
- Removes old test-only users/notifications that caused unrelated recipients and count failures.
- Recreates complaint_updates with the user_id column required by the assignment helper.
- Recreates users with the full schema required by the tests.

DATABASE SAFETY
- The test file checks SELECT DATABASE() and stops unless the selected database is exactly:
  zppsu_complaint_test
- It drops/recreates only these tables inside that test database:
  notifications, complaint_updates, complaints, user_settings, users,
  departments, complaint_system_settings.
- It does not connect to or modify zppsu_complaint_system.
- Do not change the database name in the test file.

INSTALL
1. Stop any running PHPUnit process.
2. Back up your current tests folder (copy it to tests_backup).
3. Extract this ZIP into:
   C:\xampp\htdocs\complaint\zppsu\complaint system zppsu
4. Allow replacement of:
   tests\ComplaintSystemDatabaseTest.php
5. Ensure MySQL is running in XAMPP.
6. In CMD, run:
   vendor\bin\phpunit.bat

EXPECTED
15 tests should execute. The test results must be checked on your own XAMPP instance;
this patch has not been run against your local MySQL server.
