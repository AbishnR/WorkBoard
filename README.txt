WorkBoard Local Job Board
=========================

Author
------
Abishn Rajalogachandran 100982675
[Partner Full name] [Student Number]

TL;DR
-----
This job board uses separate employer and applicant accounts. Both must sign in
to browse job postings.

Employers can:
- Post job listings.
- Remove job listings created by their own account from public listings while
  retaining the job and its applications.
- Open the Applications page to see the applicant's name, email, message, and
  application date for jobs posted by their own account.
- Hire one applicant by writing a message to them. The job is removed from
  public listings but retained internally; other applications remain Pending.
- Reject pending applicants with a red Reject button. The site sends an
  automatic in-app message saying the applicant was not selected.

Applicants can:
- Browse and search job listings.
- Submit an application message and optionally attach a PDF resume (up to 5 MB).
- Open Applied to see Pending, Hired, or Not selected applications and read
  employer messages.
- Remove a rejected application from Applied; its record remains available in
  Application History.
- Request a password-reset link sent to their email address.

The board is a local PHP/MySQL learning project running with XAMPP

FEATURES AND WORKFLOWS
----------------------
1. A visitor registers as either an applicant or an employer. Registration
   signs the new account in automatically.
2. Both account types must be logged in to view job postings.
3. Employers can publish and remove job listings created by their own account.
   Removing a listing hides it from public listings while preserving its
   applications and history.
4. Applicants can apply to a job with a message. The application stores the
   applicant account, name, email, message, job, and submission date.
5. Employers select Applications in the job-board header to review submissions
   for their own jobs. They can hire one applicant and enter a message, or
   reject a pending applicant and send an automatic not-selected message.
   Hiring fills the job and hides it from listings; other applications remain
   Pending until the employer resolves them.
6. Applicants select Applied to see their own submissions, status, and
   messages. They can move rejected applications out of Applied; those records
   remain accessible from Application History. Messages are shown in the app
   and are not sent by email.
7. The job search filters the job cards currently loaded on the page; it does
   not perform a database search.
8. A user who forgets their password can request a single-use reset link sent
   by SMTP. The link expires after 15 minutes.
9. Applicants can optionally attach a PDF resume (up to 5 MB) to an
   application. The employer who posted the job can preview it inline or open
   it in a separate tab from the Applications page.

PROJECT FILES
-------------
index.php
  Displays open job postings, handles posting, application, and owner-only
  removal submissions, and shows controls appropriate to the signed-in role.
register.php
  Creates applicant or employer accounts and hashes passwords before storage.
login.php
  Verifies account credentials and creates the signed-in session.
logout.php
  Ends the session using a CSRF-protected POST form.
forgotpassword.php
  Creates a short-lived reset token and emails the reset link using SMTP.
resetpassword.php
  Validates and consumes a one-time reset token to update the account password.
mail.php
  Validates SMTP settings and sends password-reset messages with PHPMailer.
auth.php
  Starts sessions and provides login, CSRF-token, and HTML-escaping helpers.
employer_applications.php
  Shows an employer only the applications for jobs owned by that employer and
  handles hiring an applicant.
applicant_applications.php
  Shows an applicant's own submissions, status, and employer messages.
db.php
  Configures the PDO connection to the local MySQL/MariaDB database.
schema.sql
  Creates the database tables for a fresh installation.
auth_migration.sql
  One-time upgrade for a database made with the original, pre-login version.
hiring_migration.sql
  One-time upgrade for an existing database to add job/application statuses
  and employer messages.
rejection_migration.sql
  One-time upgrade to add rejected application status, applicant history, and
  removed job status.
password_reset_migration.sql
  Creates the password-reset-token table for an existing database.
resume_upload_migration.sql
  Adds the optional resume-file reference to applications in an existing database.
resume_storage.php
  Validates PDF uploads and stores them outside the public web directory.
view_application_resume.php
  Streams an applicant PDF inline after checking the employer owns its job.
assets/styles.css
  Contains the page and form styling.
assets/jobs.js
  Implements browser-side job-card filtering.
composer.json
  Declares the PHPMailer dependency used for SMTP email delivery.
composer.lock
  Records the exact dependency version installed by Composer.
vendor/
  Contains Composer's autoloader and the installed PHPMailer library.

DATABASE
--------
users stores each account's name, unique email, password hash, and role.
jobs stores job details and employer_id, which links a new posting to its
employer account, and a status of open, filled, or removed.
applications links a job and applicant account and stores the applicant's
name, email, message, submission time, application status, and any message
written by the employer when hiring. Name and email are retained with the
application as a snapshot of the details used when applying. resume_file
stores a random private filename for an optional applicant PDF; the PDF itself
is stored outside the public web directory. The employer who owns the job can
preview it in the Applications page.
password_reset_tokens stores only a hash of each reset token, its account, and
its expiration time. Tokens are single-use and expire after 15 minutes.
Hiring an applicant marks their application Hired and the job Filled. Filled
jobs no longer appear in public listings; the job and all its applications are
retained for employer and applicant history. Other applications for that job
remain Pending until the employer hires or rejects them. Rejecting an
application records a Not selected status and an automatic message for the
applicant. The applicant can hide that record from Applied; applicant_hidden
keeps it in the account's Application History. Removing a job sets its status
to Removed and preserves all applications.

Deleting an account removes its login record but keeps related jobs and
applications. Those records are detached from the deleted account; application
name and email snapshots are retained.

An employer's application page filters by the employer_id in the logged-in
session. Applicants cannot view that page, and one employer cannot see another
employer's applications. Existing jobs created before account support remain
visible, but have no employer_id and therefore do not appear in an employer's
application review page.

RUN WITH XAMPP
--------------
1. Put the project folder (for example, Job_Board_OG) in C:\xampp\htdocs\.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. For a fresh database, open http://localhost/phpmyadmin/ and import
   schema.sql.
4. For an existing database from the pre-login version, import
   auth_migration.sql once. It adds the users table and account-link columns
   without deleting existing postings or applications. The current local
   job_board database has already been migrated; do not import this file
   again into that database.
5. For an existing database, import hiring_migration.sql once to add job and
   application statuses and the employer-message column. The current local
   job_board database has already been upgraded for hiring; do not import this
   file again into that database.
6. For an existing database, import rejection_migration.sql once to add
   rejection status, applicant history, and removed job status. The current
   local job_board database has been upgraded for these features; do not
   import this file again into that database.
7. For an existing database, import password_reset_migration.sql once to add
   the password-reset-token table. Fresh databases get this table from
   schema.sql.
8. For an existing database, import resume_upload_migration.sql once to add
   optional resume attachments. Fresh databases get the column from schema.sql.
9. If your MySQL account uses a password, update $username and $password in
   db.php. XAMPP commonly uses username root with an empty password locally.
10. Open http://localhost/Job_Board_OG/register.php to create an account, or
   http://localhost/Job_Board_OG/login.php to sign in. Use the actual folder
   name if you named it differently.
11. Install Composer if needed, then run composer install from the project
    folder to install PHPMailer. Keep the generated vendor folder when copying
    or deploying this project.
12. Configure the SMTP environment variables described below in Apache's
    configuration, then restart Apache.
13. Resume PDFs are stored in C:\xampp\Job_Board_OG_uploads by default, outside
    htdocs. The folder is created automatically when the first PDF is uploaded.
    To use another private location, set WORKBOARD_UPLOAD_DIR in Apache to a
    writable directory outside the web document root and restart Apache.
14. With Apache and MySQL running, open the job board at
    http://localhost/Job_Board_OG/. Use your actual folder name if different.

SMTP (Simple Mail Transfer Protocol) EMAIL CONFIGURATION 
------------------------
Password reset uses PHPMailer over authenticated SMTP. Configure these
environment variables for Apache (for XAMPP, add SetEnv entries to
C:\xampp\apache\conf\httpd.conf, then restart Apache):

WORKBOARD_SMTP_HOST       SMTP server hostname (example: smtp.gmail.com)
WORKBOARD_SMTP_PORT       SMTP port (587 for TLS, commonly 465 for SSL)
WORKBOARD_SMTP_USERNAME   SMTP account username
WORKBOARD_SMTP_PASSWORD   SMTP password or provider app password
WORKBOARD_SMTP_ENCRYPTION tls or ssl (use tls with port 587)
WORKBOARD_MAIL_FROM_ADDRESS
                          Sender address authorized by the SMTP provider
WORKBOARD_MAIL_FROM_NAME  Sender display name (example: WorkBoard)
WORKBOARD_BASE_URL        Site URL recipients can open, without a trailing slash

Example Apache settings for Gmail (replace the example values; use an app
password, not your normal account password):

SetEnv WORKBOARD_SMTP_HOST smtp.gmail.com
SetEnv WORKBOARD_SMTP_PORT 587
SetEnv WORKBOARD_SMTP_USERNAME your-address@gmail.com
SetEnv WORKBOARD_SMTP_PASSWORD your-app-password
SetEnv WORKBOARD_SMTP_ENCRYPTION tls
SetEnv WORKBOARD_MAIL_FROM_ADDRESS your-address@gmail.com
SetEnv WORKBOARD_MAIL_FROM_NAME WorkBoard
SetEnv WORKBOARD_BASE_URL http://192.168.1.25/Job_Board_OG

Use the actual folder name and laptop IP in WORKBOARD_BASE_URL. A localhost
URL only works for a browser on the server computer; other devices need a
reachable LAN address. Recipients outside your local network need the site
deployed to a public HTTPS host. Never commit SMTP credentials or share them
in the README/project files. If mail settings are missing or SMTP delivery
fails, the recovery page reports an error and does not claim the email was sent.
To reduce repeated reset email requests, only one link is issued per account
per minute.


ACCESS FROM DEVICES ON THE SAME LOCAL NETWORK
---------------------------------------------
To let another device on the same Wi-Fi or local network use the job board,
keep Apache and MySQL running in XAMPP. On the laptop running XAMPP, open
Command Prompt, run ipconfig, and find the IPv4 Address for the Wi-Fi adapter.
On the other device, open http://<laptop-ip>/Job_Board_OG/ and replace
<laptop-ip> with that address (for example,
http://192.168.1.25/Job_Board_OG/). Use your actual project folder name.
Use the laptop's IP address instead of localhost; localhost on another device
refers to that device itself. If Windows Firewall prompts you, allow Apache on
private networks. Both devices must be on the same network, and guest Wi-Fi
may block communication between devices. This local-network address does not
work for people using a different Wi-Fi network or accessing the public
internet.

PASSWORD RECOVERY
------------------
Use “Forgot your password?” on the login page and enter the account email.
The app sends a single-use reset link by SMTP. It expires after 15 minutes;
only one link per account is issued each minute.
Configure SMTP and WORKBOARD_BASE_URL before using this feature. Use HTTPS
for a publicly hosted site.

SECURITY AND LIMITATIONS (For Practice for Proper Documentation)
------------------------
Passwords are stored as password hashes, SQL inputs use prepared statements,
rendered user-provided text is HTML-escaped, and state-changing forms use
CSRF tokens. Session cookies are HttpOnly and SameSite Lax. Role permissions
are checked in PHP as well as reflected in the page controls. Sessions are
checked against the users table, so deleting an account invalidates its active
login the next time it makes a request.

This is still a local learning demo, not a production service. Employer roles
are self-selected and not verified. Password recovery requires secured SMTP
credentials and a reachable base URL. There is no email verification, general
rate limiting, job editing, application email notifications, or a way to
reopen a filled job. Resume PDFs are private applicant information and are
available only to the employer who posted the associated job. Do not expose
this version publicly or use it to collect real applicant data without
additional security, privacy, and legal review.

SOURCES
-------
MDN (Mozilla Developer Network): HTML forms
https://developer.mozilla.org/en-US/docs/Learn_web_development/Extensions/Forms

MDN: CSS styling basics
https://developer.mozilla.org/en-US/docs/Learn_web_development/Core/Styling_basics

MDN: JavaScript
https://developer.mozilla.org/en-US/docs/Learn_web_development/Core/Scripting

PHP Manual: PDO prepared statements
https://www.php.net/manual/en/pdo.prepared-statements.php

PHP Manual: password_hash
https://www.php.net/manual/en/function.password-hash.php

PHP Manual: random_bytes
https://www.php.net/manual/en/function.random-bytes.php

PHP Manual: hash
https://www.php.net/manual/en/function.hash.php

OWASP: Forgot Password Cheat Sheet
https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html

PHPMailer: SMTP email library
https://github.com/PHPMailer/PHPMailer

PHPMailer: SMTP configuration guide
https://github.com/PHPMailer/PHPMailer/wiki/SMTP

Composer: Basic usage and dependency installation
https://getcomposer.org/doc/01-basic-usage.md

Google Account Help: Create and use app passwords
https://support.google.com/accounts/answer/185833?hl=en

Google Account Help: Add Gmail to another email client
https://support.google.com/mail/answer/7126229?hl=en

PHP Manual: Sessions
https://www.php.net/manual/en/book.session.php

MySQL Reference Manual: CREATE TABLE
https://dev.mysql.com/doc/refman/8.4/en/create-table.html

MySQL Reference Manual: SELECT
https://dev.mysql.com/doc/refman/8.4/en/select.html

MySQL Reference Manual: ALTER TABLE
https://dev.mysql.com/doc/refman/8.4/en/alter-table.html

PHP Manual: PDO transactions
https://www.php.net/manual/en/pdo.transactions.php

PHP Manual: PDOStatement::rowCount
https://www.php.net/manual/en/pdostatement.rowcount.php

PHP Manual: htmlspecialchars
https://www.php.net/manual/en/function.htmlspecialchars.php

PHP Manual: Handling file uploads
https://www.php.net/manual/en/features.file-upload.php

PHP Manual: Fileinfo extension
https://www.php.net/manual/en/book.fileinfo.php

OWASP: File Upload Cheat Sheet
https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html

MySQL Reference Manual: ENUM data type
https://dev.mysql.com/doc/refman/8.4/en/enum.html

MySQL Reference Manual: UPDATE statement
https://dev.mysql.com/doc/refman/8.4/en/update.html

MySQL Reference Manual: InnoDB locking reads
https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html

MySQL Reference Manual: Foreign key constraints
https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html

OWASP: Authorization Cheat Sheet (Would use if publishing)
https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html

OWASP: Cross-Site Request Forgery Prevention Cheat Sheet (Would use if publishing)
https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html

Apache Friends: XAMPP for Windows FAQ
https://www.apachefriends.org/faq_windows.html

Related beginner PHP/MySQL job-board example
https://github.com/Akshay-Kapur/Job-board-project