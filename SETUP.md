# Campus Finds setup

Campus Finds is a plain PHP application (not Laravel). Its backend uses MySQL or MariaDB through PDO. Student accounts, item reports, report photos, ownership claims, and profile updates are saved in the database on the server.

## Requirements

- PHP 8.1 or later with `pdo_mysql` enabled.
- A running MySQL or MariaDB server; either allow the app's database user to create the database, or create it in advance.

## Run locally on Windows

1. Start MySQL from the XAMPP Control Panel.
2. Open PowerShell in this project folder and run:

   ```powershell
   & 'C:\xampp\php\php.exe' -d post_max_size=32M -d memory_limit=128M -S 127.0.0.1:8000
   ```

3. Keep the terminal open and visit [http://127.0.0.1:8000](http://127.0.0.1:8000).

This PHP built-in server is for local development only, not public production hosting. If you open `index.html` or `register.html` directly with `file://`, the page redirects to the local server.

By default, the app connects to MySQL on `127.0.0.1:3306` as `root` with an empty password and creates a database named `campus_finds` if needed. Override these defaults with environment variables before starting PHP:

- `CAMPUS_FINDS_DB_HOST`
- `CAMPUS_FINDS_DB_PORT`
- `CAMPUS_FINDS_DB_NAME` (letters, numbers, and underscores only)
- `CAMPUS_FINDS_DB_USER`
- `CAMPUS_FINDS_DB_PASSWORD`

The app creates its tables when it connects. On hosts that do not grant permission to create databases, create the database in the hosting control panel and set `CAMPUS_FINDS_DB_CREATE` to `0`; the app will connect to the existing database without trying to create it.

## Use Supabase PostgreSQL

The application also supports Supabase's PostgreSQL database. In the Supabase Dashboard, open the project, click **Connect**, choose **Session pooler**, and copy the host, port, database, and user values. Do not guess the pooler host; copy it from the Dashboard.

For the easiest setup, open the VS Code terminal in this project folder and run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\connect-supabase.ps1
```

The script asks for the Supabase Session pooler host, database user, and password locally. It does not save the password. It creates the PostgreSQL tables, copies the existing local MySQL data, and starts the PHP app at `http://127.0.0.1:8000`.

Set these private environment variables before starting PHP:

- `CAMPUS_FINDS_DB_DRIVER=pgsql`
- `CAMPUS_FINDS_DB_HOST` — the host copied from Supabase
- `CAMPUS_FINDS_DB_PORT=5432`
- `CAMPUS_FINDS_DB_NAME=postgres`
- `CAMPUS_FINDS_DB_USER` — normally `postgres.PROJECT_REF` for the shared session pooler
- `CAMPUS_FINDS_DB_PASSWORD` — the database password created for the Supabase project
- `CAMPUS_FINDS_DB_SSLMODE=require`

The first connection creates the PostgreSQL tables. The existing MySQL path remains available when `CAMPUS_FINDS_DB_DRIVER` is omitted or set to `mysql`.

For local XAMPP, confirm that `C:\xampp\php\ext\php_pdo_pgsql.dll` and `C:\xampp\php\ext\php_pgsql.dll` exist. In `C:\xampp\php\php.ini`, uncomment `extension=pdo_pgsql` and `extension=pgsql`, then restart the PHP server. The extension files are present in the current XAMPP installation but are not enabled yet.

To copy the current local XAMPP data, first export or back up the `campus_finds` database. Then set the Supabase variables above and these source variables:

- `CAMPUS_FINDS_SOURCE_DB_HOST` (default `127.0.0.1`)
- `CAMPUS_FINDS_SOURCE_DB_PORT` (default `3306`)
- `CAMPUS_FINDS_SOURCE_DB_NAME` (default `campus_finds`)
- `CAMPUS_FINDS_SOURCE_DB_USER` (default `root`)
- `CAMPUS_FINDS_SOURCE_DB_PASSWORD` (default empty)

Run the migration from the project folder:

```powershell
& 'C:\xampp\php\php.exe' '.\migrate-mysql-to-supabase.php'
```

The migration copies accounts, reports, claims, history, verification records, and stored image data. It does not delete the MySQL source and refuses to import into a Supabase table that already contains rows.

## Email verification and password reset

New student registrations are saved only after the student enters a 6-digit code sent to their CvSU email. The code expires after 10 minutes, allows up to five verification attempts, and can be requested again after 60 seconds. The **Forgot password?** page uses the same email sender and sends a reset code with the same expiry and attempt limits. Verification emails contain only the code in their body.

For Gmail, enable 2-Step Verification and create an App Password for the sending account. Do not use the account's regular Gmail password. Set these environment variables on the PHP server:

- `CAMPUS_FINDS_SMTP_USER` — the Gmail address used to send verification and reset codes.
- `CAMPUS_FINDS_SMTP_PASSWORD` — the Gmail App Password.
- `CAMPUS_FINDS_EMAIL_FROM` — optional; defaults to `CAMPUS_FINDS_SMTP_USER` and must match it.

For a local PowerShell session, enter the App Password at the hidden prompt before starting PHP:

```powershell
$env:CAMPUS_FINDS_SMTP_USER = Read-Host 'Gmail sender address'
$secureMailPassword = Read-Host 'Gmail App Password' -AsSecureString
$mailPasswordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureMailPassword)
try {
  $env:CAMPUS_FINDS_SMTP_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($mailPasswordPointer)
  & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000
} finally {
  Remove-Item Env:CAMPUS_FINDS_SMTP_USER -ErrorAction SilentlyContinue
  Remove-Item Env:CAMPUS_FINDS_SMTP_PASSWORD -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($mailPasswordPointer)
}
```

Keep both values in the hosting provider's private environment settings on a deployed site. Never put them in browser code or commit them to source control. Gmail SMTP uses a secure STARTTLS connection on port 587.

## Bootstrap the first Super Admin

Create the initial Super Admin account from PowerShell. The password prompt below is masked and the password is not written into the command itself:

```powershell
$env:CAMPUS_ADMIN_EMAIL = Read-Host 'Initial Super Admin CvSU email'
$securePassword = Read-Host 'Super Admin password (12+ characters)' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
  $env:CAMPUS_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
  & 'C:\xampp\php\php.exe' '.\create-admin.php'
} finally {
  Remove-Item Env:CAMPUS_ADMIN_EMAIL -ErrorAction SilentlyContinue
  Remove-Item Env:CAMPUS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
```

Run this once to bootstrap the first **Super Admin** account. If the email already belongs to a School Admin, the script promotes that account without changing its password; otherwise it creates a new Super Admin and uses the supplied password. It refuses to promote a student or staff account, or to run after a Super Admin already exists. On a hosted server, run it through the provider's secure shell/CLI and configure the database environment variables first. After logging in, the Super Admin can create School Admin accounts from **Admin accounts**; regular School Admins cannot create administrators or change account roles.

Students and staff can create accounts at `register.html` using their CvSU email, choose the **Student** or **Staff** role, and log in at `index.html`. Both roles use the same campus member portal. Successful logins are routed by the database role. Student and staff pages are protected by server-side member-role checks, while administration pages require an Admin or Super Admin account. Super Admins can view separate Admin and Super Admin activity logs, including administrator sign-ins, account changes, report reviews, custody updates, and claim decisions.

## Optional local demo accounts

For local demonstrations only, run `& 'C:\xampp\php\php.exe' '.\seed-demo-accounts.php'` from the project folder. This creates one Student and one Super Admin using strong randomly generated passwords, stores only password hashes, and displays the credentials once in the terminal. It refuses to overwrite an existing demo account. Do not use demo accounts on a public deployment.

## Lost-and-found workflow

1. A student or School Admin submits a lost/found report, with an optional JPEG, PNG, or WebP photo (up to 10 MB). A student may also attach one private claim-evidence photo up to 10 MB.
2. Newly submitted reports appear in student browse immediately; School Admin can hide a report when needed.
3. Students and staff can browse reports. For found items, non-admin members see the photo only; item details remain available to School Admin. Members can submit one private ownership claim per found item they did not report.
4. School Admin verifies ownership proof, then approves or declines the claim. Approval resolves the item and rejects any other open claims for it.
5. School Admin marks approved claims as **Ready for Pickup**. Students can track claim progress and updates on **My reports & claims**.

The app creates its MySQL tables automatically and upgrades the item-photo table to support multiple angle-labeled photos. Report forms accept up to four JPEG, PNG, or WebP photos (one each for front, back, left, and right), up to 5 MB per photo and 20 MB total. Claim evidence is limited to 10 MB. Because upload requests use base64 JSON, configure PHP with `post_max_size` of at least `32M` and `memory_limit` of at least `128M`. The local run command and VS Code PHP tasks set these values automatically; restart the server after changing them. Pending report photos are only accessible to their reporter and School Admin; published photos are viewable by logged-in students. Ownership evidence is private to the claimant and School Admin.

The **Browse lost and found** page also supports AI-assisted image search with up to 10 JPEG, PNG, or WebP photos (20 MB combined). Because these photos are sent as base64 JSON, configure PHP with `post_max_size` of at least `32M` and `memory_limit` of at least `128M` in `php.ini` so the full 20 MB combined search limit can be accepted. Restart the PHP server after changing `php.ini`.

### AI photo search

External AI photo search is not enabled. The report form does provide local image-based category suggestions; no report image is sent to an external AI API.

### Local image category recognition

When a student or School Admin selects report photos, they can ask the form to suggest a category. Each image is decoded as RGB, resized to 224x224, and normalized before the local MobileNetV3 model converts it into an embedding. The normalized embeddings from the selected angles are averaged into one item representation. A weighted k-nearest-neighbor algorithm compares it with up to 60 recent published reports that have photos and categories. At least three such reports are required. The user must review and apply the suggestion; it does not automatically change or submit the category.

This is example-based recognition: it learns from categories people selected for existing campus reports. Its vote share and image similarity are estimates, not calibrated confidence scores. Accuracy depends on having representative, correctly categorized report photos, and administrators should verify results.

### Local machine-learning match suggestions

The School Admin dashboard includes **Smart match suggestions**. It uses a local Random Forest model and MobileNet image embeddings to compare report text, category, location, date, image, and known attributes. TF-IDF text matching is used as a fallback if local model inference is unavailable. No external AI API or API key is used.

The optional **Brand** field helps compare reports. Admins can also enter or correct brands directly in each match suggestion. When both reports have known but different brands, the suggestion score is capped below medium confidence; an unknown brand is not guessed. Suggestions are not proof of ownership and must be verified by School Admin. The current model has a small labeled dataset, so its score is an estimate and can produce false matches.

In Admin **Lost & Found**, **Remove** hides a published report from public listings while retaining the report, photos, claims, and history. The Overview report table no longer exposes photo management.

Student pages: `student-overview.php`, `browse-items.php`, `report-item.php`, `item-details.php?id=ITEM_ID`, `my-reports.php`, and `student-profile.php`. Admin moderation and registered accounts are in `admin-dashboard.php`.

## Public deployment

The local server command above is not suitable for a public website. Public deployment requires a hosting provider that supports PHP 8.1+, the PDO driver for the selected database (`pdo_mysql` for MySQL/MariaDB or `pdo_pgsql` for Supabase), and a persistent database. Before launch:

1. Create a production database and a dedicated database user with access only to that database.
2. Configure the `CAMPUS_FINDS_DB_*` variables in the hosting provider's private environment settings. Use a strong database password; do not commit credentials to source control.
3. Set `CAMPUS_FINDS_DB_CREATE` to `0` unless the database user is intentionally allowed to create databases.
4. Use the provider's production PHP server and enable HTTPS. Do not expose the development server to the internet.
5. Bootstrap the Super Admin, create authorized School Admin accounts through the dashboard, avoid demo accounts, and arrange private, regular database backups.

Choose the hosting provider before following its deployment-specific steps; domain setup and environment-variable configuration vary by provider.
