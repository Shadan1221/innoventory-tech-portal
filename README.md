# Tech_Portal

Tech_Portal is a PHP and MySQL-based business portal for Innoventory Solutions. It supports multi-role access for admin, sub-admin, client, and vendor users, with OTP-based sign-in, role-based dashboards, order management, payment tracking, commission handling, OTT reminder workflows, and document uploads.

This README is based on the current application code in `index.php`, `includes/`, `admin/`, `client/`, `vendor/`, and `sql/schema.sql`.

## Overview

The application is organized around a central `users` table and role-specific modules:

- Admin and sub-admin users manage the operational side of the portal.
- Clients track their orders, reports, and payments.
- Vendors track assigned work, payments, and portfolio data.
- Shared infrastructure in `includes/` handles authentication, database access, encryption, routing, and email delivery.

The runtime uses a filesystem-backed upload model, MySQL for persistence, and SMTP for transactional email such as OTPs and reminders.

## Key Features

- OTP-based login for every sign-in.
- Strict role selection during authentication.
- Forced password change on first login when required.
- Admin and sub-admin dashboards for operations, payments, commissions, and OTT subscriptions.
- Client portal for reports, payments, portfolio, and profile access.
- Vendor portal for assigned work, payments, portfolio, and profile access.
- Structured file uploads for clients, vendors, orders, commissions, and sub-admin onboarding.
- Payment tracking for both client receivables and vendor payables.
- Commission tracking with invoice and payment-level granularity.
- OTT renewal reminder workflow with email and file-log fallback.
- Auto-healing schema helpers for missing columns and tables during runtime.

## Technology Stack

- Backend: PHP
- Database: MySQL / MariaDB
- Authentication: PHP sessions + password hashing + OTP verification
- Email: PHPMailer-compatible SMTP flow with local mail fallback
- Frontend: HTML, CSS, vanilla JavaScript, Chart.js for dashboards
- Storage: MySQL tables plus filesystem uploads under `uploads/`

## Project Structure

```text
Tech_Portal/
├── index.php                  # Login + OTP entry point
├── change-password.php        # Forced password change flow
├── logout.php                 # Session logout
├── includes/                  # Shared bootstrap, auth, DB, helpers, layout
├── admin/                     # Admin and sub-admin operations
├── client/                    # Client portal pages
├── vendor/                    # Vendor portal pages
├── assets/                    # CSS, JavaScript, static app assets
├── logo/                      # Branding assets
├── uploads/                   # Runtime upload storage
├── sql/                       # Schema and migration SQL
└── scratch/                   # Local experimental scripts and diagnostics
```

## Core Runtime Flow

The request lifecycle is:

1. The user opens `index.php`.
2. The app verifies username, password, and the selected role preference.
3. A 6-digit OTP is generated and sent to the primary email tied to the account.
4. The user verifies the OTP within the 10-minute window.
5. The session is populated with `user_id`, `username`, and `role`.
6. If password change is required, the user is redirected to `change-password.php`.
7. Otherwise, the user is routed to the correct dashboard.
8. All protected pages use role guards from `includes/auth.php`.

## Authentication And Access Control

Authentication is centered in `index.php` and `includes/auth.php`.

- `require_login()` blocks access unless `$_SESSION['user_id']` is set.
- `require_admin()` allows `admin` and `sub-admin` roles.
- `require_client()` routes non-client users away from client pages.
- `require_vendor()` routes non-vendor users away from vendor pages.
- `require_subadmin()` is available for sub-admin-specific protection.

The login screen always requires role selection before OTP delivery. This prevents privilege escalation by forcing the user to prove both credentials and intended role.

## Shared Helpers

The shared helper layer in `includes/functions.php` provides the core infrastructure used throughout the app:

- `encrypt_data()` and `decrypt_data()` for AES-256-CBC handling of sensitive values.
- `asset()` for generating base-path-aware asset URLs.
- `redirect()` for safe application redirects.
- `send_no_cache_headers()` to prevent caching of authenticated pages.
- `sanitize()` for lightweight HTML escaping.
- `normalize_email_value()` and `decode_email_value()` for email storage compatibility.
- `get_structured_upload_paths()` and `build_unique_filename()` for filesystem uploads.
- `save_order_applicants()` and `save_order_inventors()` for order party data.
- `sync_order_pending_payments()` for automatic client and vendor payment records.
- `send_otp_email()` and `send_email()` for transactional mail.
- `get_primary_email_by_user()` and `get_primary_email_by_entity()` for email resolution.
- `is_field_hidden()` and `is_field_readonly()` for policy-driven UI control.

## Main Modules

### Admin And Sub-Admin

The admin area is the operational center of the portal.

- `admin/dashboard.php` shows receivables, overdue items, recurring revenue, and payment status.
- `admin/clients/` manages onboarding, editing, export, file actions, and contact validation.
- `admin/vendors/` manages vendor onboarding, editing, exports, and file operations.
- `admin/orders/` creates and maintains order records, documents, applicants, inventors, and status history.
- `admin/payments/` records client receipts and vendor disbursements.
- `admin/commissions/` handles commission invoices and payment registration.
- `admin/ott/` tracks OTT renewals and reminder actions.
- `admin/document-templates/` and `admin/email-templates/` manage reusable content.
- `admin/sub-admins/` handles secondary admin records and onboarding files.
- `admin/auth-control.php` manages field-level access control.
- `admin/cleanup.php` provides bulk maintenance and data cleanup operations.

### Client Portal

The client area is focused on visibility and self-service.

- `client/dashboard.php` provides charts, pending work, and pending payment summaries.
- `client/reports.php` presents order-level reporting and status history.
- `client/payments.php` shows payment-related data.
- `client/profile/` supports profile management.

### Vendor Portal

The vendor area is focused on assigned work and operational tracking.

- `vendor/dashboard.php` shows active orders, earnings, and pending tasks.
- `vendor/orders.php` lists assigned orders and order details.
- `vendor/payments.php` shows payment information.
- `vendor/portfolio.php` supports portfolio management.
- `vendor/profile/` supports profile management.

## Data Model

The database is centered on `users`, `clients`, `vendors`, and `orders`.

| Table | Purpose |
|---|---|
| `users` | Login identity, role, password hash, password-change flag, soft-delete state |
| `clients` | Client profile, onboarding metadata, company data |
| `client_emails`, `client_phones`, `client_contacts` | Client contact data and primary email selection |
| `client_files` | Client document storage and metadata |
| `vendors` | Vendor profile and service metadata |
| `vendor_emails`, `vendor_phones`, `vendor_contacts` | Vendor contact data and primary email selection |
| `vendor_files` | Vendor document storage and metadata |
| `orders` | Core work order record and lifecycle state |
| `order_applicants`, `order_inventors` | Party details attached to an order |
| `order_files` | Uploaded files attached to an order |
| `order_status_history` | Timeline of order status changes |
| `payments` | Legacy client payment table still used by some views |
| `payments_client`, `payments_vendor` | Current receivable and payable records keyed to orders |
| `payment_entries` | Individual payment transactions for client or vendor payments |
| `commissions` | Commission invoice and aggregate payment tracking |
| `commission_payments` | Individual commission payment entries |
| `ott_customers` | OTT subscription tracking and reminder state |
| `sub_admins`, `sub_admin_files` | Sub-admin profile and onboarding files |
| `settings_work_types` | Work-type configuration and policy-driven UI controls |
| `custom_suggestions` | Stored values for custom lookup inputs |

## Data Flow Diagram

```mermaid
flowchart LR
    A[Admin / Sub-Admin] --> P1((Authenticate and Route))
    C[Client] --> P1
    V[Vendor] --> P1

    P1 --> P2((Role Dashboards and CRUD Modules))
    P1 --> M[(SMTP Mail Service)]

    P2 --> D1[(MySQL Database)]
    P2 --> D2[(Uploads Filesystem)]

    D1 --> P2
    D2 --> P2

    P2 --> R[Reports / Notifications / Files]

    P2 -->|OTP, reminders, alerts| M
```

This diagram represents the high-level data movement:

- users authenticate through the login process.
- role-specific modules read and write data to MySQL.
- uploaded documents are written to the filesystem and referenced by relative paths in the database.
- OTPs and reminders are delivered through SMTP.

## Activity Diagram

```mermaid
flowchart TD
    S([Start]) --> L[Open index.php and submit username, password, and role]
    L --> R{Role matches the account?}
    R -- No --> X[Reject access]
    R -- Yes --> O[Generate OTP and send email]
    O --> E[User enters OTP]
    E --> V{OTP valid and not expired?}
    V -- No --> F[Show invalid or expired OTP]
    V -- Yes --> P{Password change required?}
    P -- Yes --> C[Redirect to change-password.php]
    P -- No --> D{Route by role}
    D -- Admin / Sub-Admin --> AD[Open admin dashboard and modules]
    D -- Client --> CL[Open client dashboard and reports]
    D -- Vendor --> VD[Open vendor dashboard and assigned work]

    AD --> W1[Create or update client / vendor / order / payment records]
    AD --> W2[Upload documents, commissions, templates, or sub-admin files]
    AD --> W3[Send reminders and notifications]
    CL --> W4[Review reports and payment status]
    VD --> W5[Review orders, payments, and portfolio]

    W1 --> DB[(MySQL)]
    W2 --> FS[(Uploads)]
    W3 --> SMTP[(SMTP)]
    W4 --> DB
    W5 --> DB
    DB --> Z([End])
    FS --> Z
    SMTP --> Z
```

This is the principal operational flow of the portal:

- authentication gates all access,
- the OTP step is mandatory,
- users are routed to role-specific pages,
- admin work results in database writes, file uploads, and notifications,
- client and vendor pages are read-focused with limited self-service actions.

## Use Case Diagram

```mermaid
flowchart LR
    A[[Admin]]
    SA[[Sub-Admin]]
    C[[Client]]
    V[[Vendor]]
    M[[SMTP / Mail Server]]

    subgraph UC[Tech_Portal Use Cases]
        U1((Authenticate with OTP))
        U2((Change Password))
        U3((Manage Clients))
        U4((Manage Vendors))
        U5((Manage Orders))
        U6((Record Client Payments))
        U7((Record Vendor Payments))
        U8((Manage Commissions))
        U9((Manage OTT Reminders))
        U10((Manage Templates))
        U11((View Reports))
        U12((Manage Portfolio))
        U13((Upload and Download Files))
    end

    A --> U1
    A --> U2
    A --> U3
    A --> U4
    A --> U5
    A --> U6
    A --> U7
    A --> U8
    A --> U9
    A --> U10
    A --> U13

    SA --> U1
    SA --> U2
    SA --> U3
    SA --> U4
    SA --> U5
    SA --> U6
    SA --> U7
    SA --> U8
    SA --> U9
    SA --> U10
    SA --> U13

    C --> U1
    C --> U2
    C --> U11
    C --> U13

    V --> U1
    V --> U2
    V --> U11
    V --> U12
    V --> U13

    U1 --> M
    U9 --> M
```

## Architecture Overview

```mermaid
flowchart TB
    B[Browser]

    subgraph App[PHP Application]
        I[index.php\nLogin + OTP entry]
        H[includes/auth.php\nSession and role guards]
        F[includes/functions.php\nEncryption, email, uploads, permissions]
        D[includes/db.php\nPDO connection and schema healing]
        L[includes/header.php and footer.php\nLayout and navigation]
        A[admin/*\nOperations]
        C[client/*\nClient portal]
        V[vendor/*\nVendor portal]
    end

    DB[(MySQL / MariaDB)]
    FS[(uploads/ filesystem)]
    SMTP[(SMTP mail server)]
    CDN[(Chart.js / external assets)]

    B --> I
    I --> H
    H --> F
    F --> D
    D --> DB
    A --> F
    C --> F
    V --> F
    A --> DB
    C --> DB
    V --> DB
    A --> FS
    C --> FS
    V --> FS
    F --> SMTP
    C --> CDN
    A --> CDN
    V --> CDN
    L --> A
    L --> C
    L --> V
```

### Architectural Layers

1. Presentation layer
   - `index.php`, `admin/*`, `client/*`, and `vendor/*` render the user interface.
   - `includes/header.php` and `includes/footer.php` provide the shared layout and navigation.

2. Shared application services
   - `includes/auth.php` enforces access control.
   - `includes/functions.php` contains encryption, email delivery, upload path generation, payment helpers, and UI policy helpers.
   - `includes/db.php` creates the PDO connection and can heal missing schema pieces.

3. Persistence layer
   - MySQL stores users, role profiles, orders, files, payments, commissions, OTT plans, and configuration data.

4. Filesystem layer
   - `uploads/` stores client files, vendor files, order documents, commission receipts, sub-admin documents, and reminder logs.

5. External services
   - SMTP handles OTP delivery and reminder notifications.
   - External CDN assets are used for chart rendering and fonts in selected pages.

## Key Workflows

### Client Onboarding

The client onboarding flow is implemented primarily in `admin/clients/create.php`.

- A user account is created first with the `client` role.
- Client profile data is stored in `clients`.
- Emails, phones, and contacts are stored in their dedicated tables.
- Client documents are uploaded under a structured folder generated by `get_structured_upload_paths()`.
- A welcome email is sent with login credentials.

### Order Creation

The order creation flow is implemented primarily in `admin/orders/create.php`.

- The admin selects a client and optionally assigns a vendor.
- Order metadata, dates, status, and type-specific data are captured.
- Applicants and inventors are saved using the shared helper functions.
- Order files are stored under `uploads/orders/<order_id>/`.
- Pending receivable and payable rows are synchronized into the payment tables.
- Status history is written when provided.

### Payment Recording

The payment recording flow is implemented in `admin/payments/record.php`.

- The admin chooses whether the payment is for a client receipt or a vendor payout.
- The application loads the selected order and existing payment record if present.
- A payment entry is inserted into `payment_entries`.
- The aggregate payment record is updated or created in `payments_client` or `payments_vendor`.
- Status notifications are sent after the transaction is committed.

### OTT Reminder Workflow

The OTT reminder workflow is implemented in `admin/ott/action.php`.

- The admin selects a subscription record.
- If SMTP is available, a reminder email is sent.
- If SMTP is not available, the reminder is logged into `uploads/logs/` as an HTML file.
- The plan record is updated with the latest reminder date and reminder status.

### File Upload Workflow

Client file management is implemented in `admin/clients/file-action.php`.

- Files are validated for size and MIME type.
- Files are written to the role-specific structured upload directory.
- Database rows store relative file paths and original filenames.
- Soft deletion and restore are handled through file actions rather than physical removal.

## Configuration

Environment-sensitive configuration is handled in `includes/config.php`.

Important settings include:

- `APP_ENV` - development or production behavior.
- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` - database connection settings.
- `BASE_PATH` and `BASE_URL` - generated automatically when not supplied.
- `ENCRYPTION_KEY` and `ENCRYPTION_IV` - used for sensitive data encryption.
- `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM`, and `SMTP_FROM_NAME` - mail delivery settings.
- `ADMIN_REMINDER_EMAIL` - fallback recipient for operational reminders.

## Local Setup

Typical local setup:

1. Place the project in a PHP-capable web server such as XAMPP.
2. Create the MySQL database expected by `includes/config.php`.
3. Import `sql/schema.sql` if needed.
4. Configure environment variables or local defaults for database and SMTP access.
5. Ensure `uploads/` is writable by the web server.
6. Open `index.php` in the browser and log in with a valid role account.

## Operational Notes

- The application uses soft deletes across much of the data model.
- `ensure_system_schema()` can create or repair missing tables and columns when the database connection initializes.
- Sensitive data is encrypted before storage in many parts of the app.
- Uploaded paths are stored as relative URLs and resolved with `asset()`.
- The client dashboard still reads a legacy payment table in some views, while the admin payment module uses the newer client/vendor payment tables.
- Sub-admins are treated as admin-equivalent for most operational access paths.

## Security Notes

- Change the default encryption key and IV before production use.
- Set live SMTP credentials for OTP and reminder delivery.
- Keep `uploads/` out of source control because it contains runtime data.
- Review the field-level permissions in `admin/auth-control.php` if you need to scope sub-admin visibility further.

## Reference Files

- [index.php](index.php)
- [includes/config.php](includes/config.php)
- [includes/auth.php](includes/auth.php)
- [includes/functions.php](includes/functions.php)
- [includes/db.php](includes/db.php)
- [includes/header.php](includes/header.php)
- [admin/dashboard.php](admin/dashboard.php)
- [admin/orders/create.php](admin/orders/create.php)
- [admin/payments/record.php](admin/payments/record.php)
- [admin/clients/file-action.php](admin/clients/file-action.php)
- [admin/ott/action.php](admin/ott/action.php)
- [client/dashboard.php](client/dashboard.php)
- [client/reports.php](client/reports.php)
- [vendor/dashboard.php](vendor/dashboard.php)
- [vendor/orders.php](vendor/orders.php)
- [sql/schema.sql](sql/schema.sql)
