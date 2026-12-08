COMPLAINT AND FEEDBACK SYSTEM - ADMIN DASHBOARD UPDATE

Updated:
- admin/dashboard.php
- admin/admin.css (new)
- admin/admin.js (new)

The dashboard uses the existing zppsu_complaint_system database tables and existing
session role check. No database schema changes are required.

Install:
1. Back up your current project folder.
2. Extract this ZIP and copy/replace the included project files into your XAMPP
   htdocs project folder, preserving the folder name "complaint system zppsu".
3. Import your SQL dump into MariaDB/MySQL if you have not already done so.
4. Confirm db.php points to your local database.
5. Sign in using an existing account whose users.role is 'admin'.

Important:
The supplied SQL dump contains student accounts but no admin account. Create or
promote an administrator account securely before testing the admin page. Password
values must be generated with PHP password_hash(); do not store a plain-text
password. The dashboard is a monitoring interface; complaint status editing,
department assignment, feedback moderation, and user administration are not
added in this update because those require separate action workflows.
