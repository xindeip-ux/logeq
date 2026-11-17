# EQUORA – Campus Equipment Management System

**USTP Jasaan Campus**  
*“Every Device. Accounted For.”*

**EQUORA** (formerly CEMS) is an institutional, multi-role web platform designed for the Property & Supply Management Unit of USTP Jasaan Campus. It streamlines end-to-end campus equipment inventory tracking, student and faculty borrowing requests, faculty endorsements, walk-in/temporary borrowing (keys and remotes), overdue monitoring, automated alarm notifications, penalty & incident accountability, and consolidated reporting.

---

## Brand Identity & Design System

The platform follows the official **EQUORA** design system:
- **Primary / Trust**: Deep Navy (`#122746`) for structure, sidebar, and headers
- **Technology Blue**: `#1769D2` for active navigation, primary action buttons, and focal elements
- **Cyan Accent**: `#20B8D0` for digital highlights, badges, and brand emblems
- **Clean White**: `#FFFFFF` for readability and content cards
- **Collapsible Sidebar**: Desktop rail toggle (persisted via `localStorage`) and responsive off-canvas mobile drawer
- **Favicon & Logo**: Custom SVG digital node emblem with official wordmark

---

## Tech Stack

- **Backend**: Plain PHP (PHP 7.2+ compatible, zero external frameworks, lightweight and fast)
- **Database**: MariaDB / MySQL (PDO with parameterized prepared statements & composite indexes)
- **Frontend**: HTML5, CSS3 (CSS Variables, Flexbox/Grid, zero external UI libraries), Vanilla JavaScript
- **Environment**: XAMPP (Apache + MariaDB / MySQL)

---

## Setup Instructions (XAMPP)

1. **Place Project in Web Root**:
   - Clone or copy this repository into your XAMPP web root:  
     `C:\xampp\htdocs\cems-php-ui`
   - *Routing Note*: The application routes via `BASE_URL` defined in `core/config.php` (`define('BASE_URL', '/cems-php-ui/');`).

2. **Start Services**:
   - Open **XAMPP Control Panel**.
   - Start both **Apache** and **MySQL**.

3. **Database Configuration**:
   - Open phpMyAdmin (`http://localhost/phpmyadmin`) or MySQL CLI.
   - Ensure the database `cems_ustp` is created with collation `utf8mb4_unicode_ci`.
   - **For Fresh Installation**: Simply import `core/database.sql` (contains the complete, up-to-date schema, seed users, equipment, and composite performance indexes).
   - **For Existing Databases**: Apply the sequential migrations from `core/migrations/`:
     * `001_accountability.sql`: Adds accountability columns and strict foreign key relationships.
     * `002_notifications_and_equipment_flag.sql`: Adds `is_active` soft-retirement flag and user notifications.
     * `003_temporary_borrowing.sql`: Adds `borrow_type` (`standard`/`temporary`) and `room_destination`.
     * `004_penalty_enhancements_and_indexes.sql`: Adds penalty incident tracking columns and composite performance indexes.
   - Verify connection settings in `core/config.php` (default: host `localhost`, user `root`, password ``, database `cems_ustp`).

4. **Launch Application**:
   - Open your browser and navigate to:  
     **`http://localhost/cems-php-ui/auth/login.php`**  
     *(Visiting `http://localhost/cems-php-ui/` automatically routes authenticated users to their role dashboard or guests to sign-in)*.

---

## Core System Features & Implemented Capabilities

### 1. Equipment Inventory & Availability Status
- **"Not Available" Status**: All out-of-stock or fully reserved items clearly display `"Not Available"` (completely replacing legacy "Out of Stock" labels).
- **Categorization & Grouping**: Items categorized under *Audio/Visual, Computer Peripherals, Laboratory & Instrument, Facility and Keys, Cables and Power*.
- **Item-Specific Borrowing Restrictions & Return Rules**: Each equipment card and modal explicitly displays whether faculty endorsement is required, the release condition, required return condition, and overdue fine tier.

### 2. Multi-Role Borrowing Workflows
- **Student Borrowing**: Multi-step wizard modal with mandatory USTP Accountability Agreement check, purpose selection, quantity validation against available stock, future return schedule, and room destination.
- **Faculty Endorsement**: Restricted equipment automatically routes to the chosen faculty instructor for review prior to Custodian issuance.
- **Walk-in / Temporary Issuance**: Quick checkout modal for facility keys (*yabi*), remotes, and cables with direct release and 1-click return.
- **Student Location Tracking**: Every transaction captures the exact room/facility where equipment is utilized (`room_destination`).
- **Student Contact Details**: Borrower phone (`tel:`) and email (`mailto:`) are surfaced directly in Custodian and Overdue management views.

### 3. Overdue Alarm System & Tiered Penalties
- **Cron-Free Dual Notification**: Periodic header syncs automatically evaluate return schedules and dispatch in-app notifications to **BOTH borrower and Custodian/Lab Technician**:
  - *Due Soon Alarm*: Sent when return deadline is approaching (within 24 hours).
  - *Overdue Alarm*: Sent when the return deadline has been exceeded, indicating the item, borrower, and calculated consequences.
- **Tiered Consequences & Fines**: Auto-calculated based on overdue duration and item category/value:
  - *High-Value Lab & AV Equipment*: ₱25/hr (₱150/day)
  - *Facility Keys & Walk-in Items*: ₱20/hr (₱100/day)
  - *Standard Equipment*: ₱10/hr (₱50/day)
- **Penalty Management**: Custodians can log incident records (`damage_loss_records`) for overdue, damages, or missing items with status tracking (`Pending Assessment`, `Assessed`, `Settled / Cleared`).

### 4. Utilization & Analytics Engine
- **Admin Dashboard Intelligence (`admin/dashboard.php`)**:
  - **Asset Utilization Rate**: Live KPI measuring active deployed physical units against total inventory.
  - **High-Demand Equipment Leaderboard**: Ranked Top 5 most borrowed equipment items with checkout volume, active in-use count, and visual demand bars.
  - **Peak Circulation Days (Circulation Load Mon–Fri)**: Day-of-the-week distribution identifying laboratory load spikes.
  - **Borrower Group Distribution**: Ratio of student circulations vs faculty endorsements vs walk-in checkouts.
- **Custodian Dashboard Operations (`custodian/dashboard.php`)**:
  - **High-Demand Circulation Feed**: Top 4 items currently in circulation with real-time in-use vs available storage indicators.
  - **Daily Velocity & Turnaround**: Real-time counter of today's incoming requests and returns checked-in.
  - **Live Utilization Gauge**: Visual meter reflecting active equipment deployment across laboratory rooms.

### 5. Consolidated Reporting & Audit Trails
- Accessible by Custodian and Admin at `admin/reports.php`.
- Single-row filter toolbar with **"All (Consolidated Report)"** module, date range filtering, and **Transaction Status filtering** (`Borrowed`, `Returned`, `Overdue`, `Pending`, `Approved`, `Rejected`, `Cancelled`).
- Includes client-side pagination, real-time search, **CSV Export**, and clean **Print Report view**.

### 6. Institutional Email Gateway (PHPMailer SMTP)
- **Standalone Architecture**: Pure PHP standalone implementation located in `includes/phpmailer/` without Composer dependency overhead.
- **Branded HTML Email Templates**: Official EQUORA responsive design with Deep Navy (`#122746`) and Cyan Accent (`#20B8D0`), institutional disclaimer, and direct action deep-links.
- **Event-Driven Automated Dispatches**:
  - *Request Submission*: Emails Faculty instructor when student submits restricted lab equipment, and acknowledges borrower.
  - *Approval & Claim Slip*: Sends student notification with claim details when Custodian approves loan.
  - *Equipment Release Receipt*: Automatically delivers digital loan ticket with serial allocation and return deadline.
  - *Return Clearance*: Issues formal check-in confirmation and condition logged upon return.
  - *Approaching Deadline & Overdue Alarms*: Dispatches urgent email alerts to both borrower and technician.
- **Fail-Safe Offline Simulation Mode**:
  - Controlled by `MAIL_ENABLED` in `core/config.php`.
  - When running locally without SMTP credentials or during offline capstone defense, the system safely records transactions in `logs/mail.log` without UI freezing or throwing exceptions.

---

## Backend Architecture & Security Safeguards

1. **SQL Injection Defense**: 100% of dynamic queries use PDO parameterized prepared statements (`$stmt->prepare()` with `?` or named parameters).
2. **Password Hashing**: Cryptographically secure Bcrypt hashing via `password_hash()` and `password_verify()`.
3. **Database Performance Composite Indexes**:
   - `idx_br_status_due` on `borrowing_requests(status, expected_return_date)`
   - `idx_notif_user_unread` on `notifications(user_id, is_read)`
   - `idx_eq_active_status` on `equipment(is_active, status)`
   - `idx_dlr_status` on `damage_loss_records(penalty_status)`
4. **Negative Stock & Concurrency Guard**: Atomic quantity decrements enforce `WHERE available_quantity >= ?` inside ACID transactions, preventing race conditions.
5. **CSRF Protection**: Token generator (`getCsrfToken()`), input field helper (`csrfField()`), and validator (`verifyCsrfToken()`) with constant-time `hash_equals()`.
6. **File Upload Hardening**: Equipment photo uploads in `admin/equipment_admin.php` enforce a 3MB limit, MIME verification via `getimagesize()`, extension whitelisting, and sanitized filenames.
7. **Session Hardening**: 30-minute idle expiration (`SESSION_TIMEOUT = 1800`), `session.cookie_httponly = 1`, `session.use_strict_mode = 1`, and `session_regenerate_id(true)` upon authentication.
8. **Soft Deactivation**: Equipment (`is_active = 0`) and user accounts (`status = 'deactivated'`) support soft deactivation to preserve historical records.
9. **SMTP Non-Blocking Resilience**: Email triggers are encapsulated within non-blocking try-catch blocks with 6-second connection timeouts, preventing internet dropouts from halting user actions.

---

## Application Route Mapping

| Folder | Page | Access Guard | Purpose |
|---|---|---|---|
| **Root** | `index.php` | Public | Entrypoint router: redirects authenticated users to their dashboard or guests to login |
| **`auth/`** | `login.php` | Public | EQUORA sign-in portal with session regeneration and timeout detection |
| **`auth/`** | `logout.php` | Public | Destroys session, purges cookies, and redirects to login |
| **`student/`** | `dashboard.php` | `student`, `faculty` | Borrower summary, overdue alert banner, categories, and recent requests |
| **`student/`** | `equipment.php` | `student`, `faculty` | Equipment catalog with search, category filters, item policy rules, and 4-step wizard modal |
| **`student/`** | `requests.php` | `student`, `faculty` | Personal transaction tracker with claim slip generator and status history |
| **`student/`** | `borrow_request.php` | `student`, `faculty` | Standalone borrow form with required instructor selector |
| **`faculty/`** | `faculty_approval.php`| `faculty` | Endorsement queue for approving or rejecting restricted student requests |
| **`custodian/`**| `dashboard.php` | `custodian` | Operational overview: overdue alarm banner, pending queue, and stock watchlist |
| **`custodian/`**| `borrowing_management.php` | `custodian` | Borrowing desk, walk-in quick issuance, serial allocation, and return inspection |
| **`custodian/`**| `inventory.php` | `custodian` | Floor stock level adjustment, condition logging, and maintenance tracking |
| **`custodian/`**| `overdue.php` | `custodian`, `admin` | Overdue monitoring queue, contact shortcuts, automated consequence calculations, and penalty management |
| **`admin/`** | `dashboard.php` | `admin` | System-wide utilization metrics and equipment statistics |
| **`admin/`** | `users.php` | `admin` | User management, role provisioning, and account deactivation |
| **`admin/`** | `equipment_admin.php` | `admin` | Equipment inventory catalog, photo upload, and retirement toggle |
| **`admin/`** | `reports.php` | `admin`, `custodian` | Consolidated reports with status filters, search, CSV export, and print view |
| **`admin/`** | `settings.php` | `admin` | Campus system parameters and policy configurations |
| **`common/`** | `history.php` | Authenticated | Completed and returned transaction logs |
| **`common/`** | `notifications.php` | Authenticated | In-app notification center with read/unread filtering and mark-as-read actions |
| **`common/`** | `profile.php` | Authenticated | Account profile and credentials overview |

---

## Seed & Test Accounts

> **Development Notice**: The default password for all seed and test accounts is **`password`**.

### System Seed Accounts
| Role | School ID | Name | Email | Password |
|---|---|---|---|---|
| **Admin** | `ADM-001` | Engr. Mark Valderrama | `mark.valderrama@ustp.edu.ph` | `password` |
| **Custodian** | `CUST-001` | Roberto Tan | `roberto.tan@ustp.edu.ph` | `password` |
| **Faculty** | `FAC-10024` | Engr. Roberto Gomez | `roberto.gomez@ustp.edu.ph` | `password` |

### Dedicated Test Accounts
| Role | School ID | Name | Email | Password |
|---|---|---|---|---|
| **Admin** | `TEST-ADM-01` | Test Administrator | `test.admin@ustp.edu.ph` | `password` |
| **Custodian** | `TEST-CUST-01` | Test Custodian | `test.custodian@ustp.edu.ph` | `password` |
| **Faculty** | `TEST-FAC-01` | Test Faculty Instructor | `test.faculty@ustp.edu.ph` | `password` |
| **Student** | `TEST-STU-01` | Test Student One | `test.student1@ustp.edu.ph` | `password` |
| **Student** | `TEST-STU-02` | Test Student Two | `test.student2@ustp.edu.ph` | `password` |

---

## License & Academic Disclaimer

This project is developed for academic evaluation, capstone presentation, and property management at **USTP Jasaan Campus**. All rights reserved.
