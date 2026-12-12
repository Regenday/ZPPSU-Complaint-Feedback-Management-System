ZPPSU PHPUnit ACT - Expanded Tests (Schema-Compatible Fix)

INSTALLATION
1. In your project folder, make a backup copy of the current tests folder.
2. Extract this ZIP directly into:
   C:\xampp\htdocs\complaint\zppsu\complaint system zppsu
3. When Windows asks, allow the tests folder/files to be replaced.
4. Confirm the replacement: open tests\ComplaintSystemDatabaseTest.php and search for "is_active".
   There should be NO matches. These tests deliberately do not require departments.is_active.
5. Start MySQL in XAMPP.
6. Open CMD and run:
   cd /d "C:\xampp\htdocs\complaint\zppsu\complaint system zppsu"
   RUN_PHPUNIT_ACT.bat

WHAT THIS PACKAGE TESTS
- Forwarding-mode default, valid changes, invalid mode, and fallback behavior.
- Forwarding-settings schema initialization.
- Notification creation and response-notification preferences.
- Duplicate/empty recipient filtering.
- Role-based and department-specific notification targeting.
- Automatic assignment of eligible pending complaints.
- Complaint status history and department notification.
- Exclusion of pending complaints without a department and complaints that are not pending.

DATABASE SAFETY
The tests connect only to zppsu_complaint_test. They clean only fixed PHPUnit fixture IDs in that isolated test database. They do not import, truncate, or delete records from zppsu_complaint_system.

IMPORTANT
This update removes every dependency on the departments.is_active column because your current test database reports that the column does not exist. It does not modify the live application database or helper files. Run the suite on XAMPP to verify the local MySQL schema and results.
