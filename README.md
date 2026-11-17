# LOGEQ – Web-Based ICT Equipment Borrowing and Accountability Management System

**USTP Jasaan Campus**  
*“Every Device. Accounted For.”*

**LOGEQ** is a multi-role web platform developed for the Information and Communications Technology (ICT) Office of the **University of Science and Technology of Southern Philippines – Jasaan Campus**. It replaces manual paper logbooks by streamlining end-to-end ICT equipment inventory monitoring, online and walk-in borrowing workflows, mandatory terms of accountability, two-tier approval routing with faculty endorsements, serial number release/return inspections, automated overdue reminders, non-monetary sanction tracking, and consolidated reporting.

---

## Brand Identity & Editorial Design System

- **USTP Midnight Navy**: `#080C16` and `#152B52` for sidebar chrome, primary actions, and structured typography
- **Academic Gold**: `#F5B82E` for subtle editorial highlights, modal top accents, and official identity markers
- **Minimal Editorial Surface**: `#FFFFFF` cards and `#F8FAFC` / `#E2E8F0` neutral borders for clean high-contrast readability
- **Typography**: `Plus Jakarta Sans` for interface text and `JetBrains Mono` for transaction codes, IDs, and serial numbers
- **Unified Dialog System**: Minimal editorial modal styling (`.logeq-modal-*`) across all role workflows
- **Collapsible Sidebar & Page Feedback**: Desktop rail toggle persisted via `localStorage`, mobile drawer navigation, toast notifications, and top progress feedback

---

## Tech Stack & Modular Architecture

- **Backend**: Modular Plain PHP (PDO with parameterized prepared statements, ACID transactions, and service layer separation)
- **Database**: MariaDB / MySQL (`cems_ustp` schema with foreign keys and composite performance indexes)
- **Frontend**: HTML5, external page CSS (`assets/css/pages/`), and Vanilla JavaScript (`assets/js/pages/`)
- **Environment**: XAMPP (Apache + MariaDB / MySQL) with `.env` configuration separation

### Directory Structure

```text
logeq/
├── admin/                  # Admin dashboard, master catalog, user management, reports, settings
├── assets/
│   ├── css/                # Global style.css + assets/css/pages/*.css
│   ├── img/                # Official logos, favicon, and campus login background
│   └── js/pages/           # Extracted page-specific client scripts
├── auth/                   # Sign-in portal and session termination (login.php, logout.php)
├── common/                 # Shared history log, notification center, and user profile
├── core/                   # Environment-aware config.php and database.sql schema dump
├── custodian/              # Custodian dashboard, counter borrowing, inventory, overdue & penalties
│   └── modals/             # Extracted modal dialog partials (protected by .htaccess)
├── faculty/                # Faculty borrowing pages and student request endorsement queue
├── includes/
│   ├── phpmailer/          # Standalone PHPMailer SMTP library
│   ├── services/           # Business logic layer (custodian_service, reports_service, profile_service)
│   ├── footer.php          # Global progress bar, toast system, and UI scripts
│   ├── functions.php       # RBAC guards, CSRF helpers, code generators, notifications, settings
│   ├── header.php          # Editorial sidebar, topbar notifications, logout modal, loader
│   └── mailer.php          # Branded LOGEQ HTML email dispatchers with offline log fallback
├── logs/                   # Mail dispatch audit log (logs/mail.log, HTTP-blocked via .htaccess)
├── student/                # Borrower dashboard, equipment catalog, request tracker, borrow form
├── uploads/                # Equipment photos and user avatars (script execution blocked via .htaccess)
├── .env.example            # Safe environment configuration template
├── .gitignore              # Excludes .env, logs, and local scratch files from Git
├── .htaccess               # Apache directory, dotfile, internal folder, and header hardening
└── index.php               # Role-based entrypoint router
```

---

## Setup Instructions (XAMPP)

1. **Place Project in Web Root**:
   - Clone or copy this repository into your XAMPP web root:  
     `C:\xampp\htdocs\logeq`
   - *Routing Note*: `core/config.php` automatically detects `BASE_URL` from the server `DOCUMENT_ROOT` (resolving to `/logeq/` under XAMPP or `/` at a root domain).

2. **Configure Environment Credentials (`.env`)**:
   - Copy `.env.example` to `.env` in the project root.
   - Update database and SMTP settings inside `.env` (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`).
   - `.env` is excluded by `.gitignore` and blocked from HTTP access by `.htaccess`.

3. **Start XAMPP Services**:
   - Open **XAMPP Control Panel** and start **Apache** and **MySQL**.

4. **Database Import**:
   - Open phpMyAdmin (`http://localhost/phpmyadmin`).
   - Create a database named `cems_ustp` (`utf8mb4_unicode_ci`).
   - Import `core/database.sql` to create all 7 tables (`borrowing_requests`, `damage_loss_records`, `equipment`, `inventory_logs`, `notifications`, `system_settings`, `users`) and seed data.

5. **Launch Application**:
   - Navigate to **`http://localhost/logeq/`** (or **`http://localhost/logeq/auth/login.php`**).

---

## Core System Features

### 1. Equipment Inventory & Availability Monitoring
- Real-time stock availability tracking (`Available`, `Unavailable`, `Under Maintenance`) across categories.
- Master equipment registration managed by the System Administrator, with Custodian floor stock and condition updates.
- Equipment cards clearly surface borrowing restrictions (standard vs. Faculty Approval Required for Students).

### 2. One-to-One Borrowing & Two-Tier Approval Routing
- **Single-Unit Per Transaction**: Each request tracks one equipment type/unit per transaction code (`TXN-YYYYMMDD-XXXX`) to maintain strict serial assignment and condition accountability.
- **Faculty Endorsement**: Restricted equipment requested by students routes through faculty approval before reaching the ICT Custodian.
- **Quick Walk-in Borrow**: Direct counter checkout (`TMP-YYYYMMDD-XXXX`) for rapid classroom/laboratory issuance.
- **Release & Return Inspection**: Serial number assignment at release and pre-/post-use condition assessment (`Good`, `Minor Damage`, `Major Damage`, `Lost`) upon return.

### 3. Overdue Tracking & Accountability Sanctions
- Automatic overdue status synchronization (`expected_return_date < NOW()`).
- In-app notifications and optional SMTP email alerts for due-soon and overdue items.
- Non-monetary institutional sanction logging in `damage_loss_records` (`Warning / First Offense Notice`, `Temporary Borrowing Suspension`, `Clearance Hold`, `Property Office Assessment`), tracking status through `Pending Assessment`, `Assessed`, and `Settled`. Financial computations remain governed outside the system under university policy.

### 4. Consolidated Reporting & Audit Logs
- Filterable reports (`admin/reports.php`) covering Borrowing Transactions, Equipment Inventory, Overdue Equipment, Utilization, Damage/Loss Incidents, and User Borrowing Audit.
- Includes print-ready institutional USTP report layout and UTF-8 CSV export.

---

## Security Safeguards

1. **Environment Separation**: Database and SMTP credentials live in `.env` (outside source code) with zero hardcoded secrets in `core/config.php`.
2. **SQL Injection Defense**: Parameterized PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).
3. **Authentication & Session Hardening**: Bcrypt password hashing (`password_verify()`), `session_regenerate_id(true)` on sign-in, `session.cookie_httponly = 1`, `session.use_strict_mode = 1`, and 30-minute idle timeout (`SESSION_TIMEOUT = 1800`).
4. **Role-Based Access Control (RBAC)**: Strict `requireLogin()` and `requireRole()` checks on every protected route.
5. **Apache Hardening (`.htaccess` & `uploads/.htaccess`)**: Disables directory browsing (`Options -Indexes`), blocks dotfiles (`.env`, `.git`) and internal folders (`core/`, `includes/`, `logs/`, `custodian/modals/`), prevents public download of `.sql`/`.log` files, blocks script execution in `uploads/`, and sets security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).
6. **File Upload & Concurrency Safety**: Image MIME validation (`getimagesize()`) and atomic stock decrements (`WHERE available_quantity >= ?`) inside database transactions.

---

## Application Routes

| Folder | Page | Allowed Roles | Purpose |
|---|---|---|---|
| **Root** | `index.php` | Public | Routes signed-in users to their role dashboard or guests to login |
| **`auth/`** | `login.php` | Public | LOGEQ sign-in portal with session regeneration |
| **`auth/`** | `logout.php` | Public | Destroys session, clears cookies, redirects to login |
| **`student/`** | `dashboard.php` | `student`, `faculty` | Borrower summary, overdue alert banner, and recent requests |
| **`student/`** | `equipment.php` | `student`, `faculty` | Searchable ICT equipment catalog and borrow request modal |
| **`student/`** | `requests.php` | `student`, `faculty` | Personal transaction tracker and printable Borrowing Slip |
| **`student/`** | `borrow_request.php` | `student`, `faculty` | Standalone borrow request submission form |
| **`faculty/`** | `faculty_approval.php` | `faculty` | Endorsement queue for student requests on restricted items |
| **`custodian/`** | `dashboard.php` | `custodian` | Daily circulation overview, overdue watchlist, and queue counts |
| **`custodian/`** | `borrowing_management.php` | `custodian` | Request approval, walk-in checkout, serial release, and return check-in |
| **`custodian/`** | `inventory.php` | `custodian` | Floor stock updates and equipment condition tracking |
| **`custodian/`** | `overdue.php` | `custodian`, `admin` | Overdue queue, return reminders, and penalty/sanction management |
| **`admin/`** | `dashboard.php` | `admin` | System-wide asset utilization analytics and summary KPIs |
| **`admin/`** | `users.php` | `admin` | User provisioning, role assignment, and account status management |
| **`admin/`** | `equipment_admin.php` | `admin` | Master equipment catalog, image upload, and retirement toggle |
| **`admin/`** | `reports.php` | `admin`, `custodian` | Filtered reports, CSV export, and printable USTP report sheets |
| **`admin/`** | `settings.php` | `admin` | Campus, office unit, borrowing duration, and sanction policy settings |
| **`common/`** | `history.php` | Authenticated | Full borrowing transaction history log |
| **`common/`** | `notifications.php` | Authenticated | In-app notification center and AJAX mark-as-read handler |
| **`common/`** | `profile.php` | Authenticated | Account details, profile photo upload, and password update |

---

## Seed Accounts

> **Note**: Verify or change default seed passwords before production deployment.

| Role | School ID | Name | Email |
|---|---|---|---|
| **Admin** | `ADM-001` | Engr. Mark Valderrama | `mark.valderrama@ustp.edu.ph` |
| **Custodian** | `CUST-001` | Roberto Tan | `roberto.tan@ustp.edu.ph` |
| **Faculty** | `FAC-10024` | Engr. Roberto Gomez | `roberto.gomez@ustp.edu.ph` |

---

## Academic Notice

Developed as a capstone project for the **ICT Office – University of Science and Technology of Southern Philippines (USTP) Jasaan Campus**.
