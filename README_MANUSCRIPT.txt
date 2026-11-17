================================================================================
                    LOGEQ SYSTEM ARCHITECTURE & MANUSCRIPT CONTEXT
    Web-Based ICT Equipment Borrowing and Accountability Management System
                          for USTP Jasaan Campus
================================================================================

Document Purpose:
This README text document provides an authoritative, complete, and updated
technical and methodological context of the LOGEQ project for use in drafting
and defending Chapters 1, 2, 3, 4, and 5 of the Capstone/Thesis manuscript.

--------------------------------------------------------------------------------
1. GENERAL PROJECT IDENTITY & SCOPE
--------------------------------------------------------------------------------
* Official Capstone Title:
  "LOGEQ: Web-Based ICT Equipment Borrowing and Accountability Management System 
   for USTP Jasaan"
* System Name / Acronym: LOGEQ (Laboratory and Equipment Operations & Quality)
  [Formerly referenced as CEMS / EQUORA during early prototyping]
* Beneficiary & Locale:
  Property & Supply Management Unit and Academic Laboratories
  University of Science and Technology of Southern Philippines (USTP) - Jasaan Campus
* Project Repository / Local Root:
  C:\xampp\htdocs\cems-php-ui\
* Architecture / Tech Stack:
  - Backend Engine: Plain PHP (PHP 7.4 - 8.2+ compatible, zero external bulky frameworks)
  - Database: MariaDB / MySQL (PDO Driver with parameterized prepared statements)
  - Frontend: Semantic HTML5, CSS3 (Modern Flexbox/Grid, CSS Variables), Vanilla JavaScript
  - Server Environment: Apache HTTP Server via XAMPP
  - Email Gateway: PHPMailer SMTP Engine (with non-blocking offline logging fallback)

--------------------------------------------------------------------------------
2. TARGET USERS & ACTOR ROLES (4 ACTORS)
--------------------------------------------------------------------------------
1. Student (Borrower):
   - Accesses real-time equipment catalog with active availability indicators.
   - Submits formal borrowing requests (Room destination, academic purpose, return date).
   - Agrees to mandatory institutional Accountability Terms.
   - Monitors approval status, overdue notices, and downloadable claim slips.

2. Faculty (Academic Endorser):
   - Reviews requests for restricted or high-tier laboratory equipment.
   - Endorses or rejects requests with academic feedback notes.
   - Protects laboratory equipment from unauthorized or non-curricular use.

3. Equipment Custodian (Property Custodian / Lab In-Charge):
   - Reviews endorsed requests and grants final issuance authorization.
   - Assigns unique hardware serial numbers upon physical handover.
   - Conducts physical condition assessments upon release and return.
   - Dispatches walk-in/temporary loans (keys, remotes, adapters).
   - Files formal Damage/Loss Reports (DLR) and applies accountability holds.

4. System Administrator:
   - Manages user profiles, role assignments, and soft account deactivations.
   - Sets institutional policy parameters in system_settings (penalties, loan limits).
   - Audits global inventory logs and exports consolidated transaction reports.

================================================================================
3. SYSTEM DEVELOPMENT METHODOLOGY & PHASES (PHASES 1 TO 3)
================================================================================

--------------------------------------------------------------------------------
PHASE 1: PLANNING, REQUIREMENTS ANALYSIS, & POLICY FORMULATION
--------------------------------------------------------------------------------
1.1 Problem Identification & Baseline Analysis:
   - Previous State: Manual paper-based logbooks at USTP Jasaan suffered from
     illegible handwriting, unrecorded serial numbers, missing items without
     clear borrower accountability, and delayed return notifications.
   - Gap: Absence of a multi-tier approval workflow connecting students, subject
     teachers, and property custodians.

1.2 Objectives Formulation:
   - Primary Objective: Design and develop a centralized web-based equipment
     borrowing, tracking, and accountability platform for USTP Jasaan.
   - Specific Objectives:
     a. Implement a Two-Tier Approval System (Faculty Endorsement + Custodian Approval).
     b. Provide automated return deadline tracking and overdue alert notifications.
     c. Establish an immutable incident accountability mechanism for damages/losses.
     d. Deliver real-time inventory synchronization with complete audit logs.

1.3 Requirements Gathering & Scope Definition:
   - Functional Requirements:
     * Authentication with Bcrypt encryption and role-based access control (RBAC).
     * Equipment catalog search, filtering, and availability status ("Available", "Not Available").
     * Borrowing reservation wizard with mandatory Terms of Accountability checkbox.
     * Two-tier approval routing for restricted items.
     * Walk-in quick issuance module for daily items (keys, remotes).
     * Condition rating (Good vs Damaged) and serial number recording.
     * Damage/Loss report generation with case tracking codes (DLR-XXXX).
     * Automated in-app alerts and responsive HTML email dispatch.
   - Non-Functional Requirements:
     * Security: 100% parameterized queries, CSRF token validation, session hardening.
     * Usability: Mobile-responsive, high-contrast accessible UI, modal drilldowns.
     * Reliability: Negative stock concurrency prevention with database transactions.
     * Maintainability: 3NF normalized relational schema with zero redundant columns.

--------------------------------------------------------------------------------
PHASE 2: ARCHITECTURAL MODELING, SYSTEM DESIGN, & DATABASE NORMALIZATION
--------------------------------------------------------------------------------
2.1 System Architecture & Flow Design:
   - Layered Architecture: Presentation Layer (UI/Modals) -> Application Logic Layer 
     (Role Controllers & Handlers) -> Data Access Layer (PDO MySQL Database).
   - Workflow Modeling:
     * Activity Diagrams with Swimlanes:
       - Swimlane 1: Equipment Borrowing & Two-Tier Approval Flow (Student, LOGEQ, Faculty, Custodian)
       - Swimlane 2: Equipment Return, Inspection & Accountability Assessment (Student, Custodian, LOGEQ)
       - Swimlane 3: Admin Inventory Management & Global Audit Logging (Admin, LOGEQ)
     * Sequence Diagrams: High-Level Actor/System Blackbox interactions and unified flow.

2.2 Database Normalization & Schema Architecture (3rd Normal Form):
   The schema consists of 7 normalized relational tables designed to eliminate
   data redundancy and ensure referential integrity:

   1. `users`: Stores user credentials, institutional school_id, contact, role, status.
   2. `equipment`: Catalog of assets, total_quantity, available_quantity, status, location, restrictions.
   3. `borrowing_requests`: Central transaction ledger (TXN-YYYYMMDD-XXXX), 2-tier approval states,
      assigned physical serial number, release/return timestamps, and condition ratings.
   4. `damage_loss_records`: Accountability case ledger (DLR-YYYYMMDD-XXXX), incident narratives,
      sanction statuses (Pending Assessment, Assessed, Settled), and resolution notes.
   5. `inventory_logs`: Immutable audit trail for stock movements (Stock In, Stock Out, Maintenance).
   6. `notifications`: In-app broadcast and user-specific event alerts.
   7. `system_settings`: Dynamic key-value configuration table for institutional policies.

2.3 Technical Data Dictionary:
   - Formatted strictly to the 5-column institutional standard:
     [Field Name | Data Type | Size | Key/Constraint | Description]
   - Fully compiled into a formal Microsoft Word document:
     `c:\xampp\htdocs\cems-php-ui\LOGEQ_Data_Dictionary.docx`

2.4 User Interface & Experience Design (UI/UX):
   - Professional institutional palette: Deep Navy (#122746), Tech Blue (#1769D2), Cyan Accent (#20B8D0).
   - Clickable table rows that launch detailed inspection modals without cluttering tables with extra buttons.
   - Responsive sidebar with persistent state and mobile drawer navigation.

--------------------------------------------------------------------------------
PHASE 3: IMPLEMENTATION, SECURITY HARDENING, & SYSTEM TESTING
--------------------------------------------------------------------------------
3.1 Module Implementation & Full-Stack Development:
   - Core Modules Implemented:
     * `auth/login.php` & `auth/logout.php`: Session generation, session timeout guard (30 mins).
     * `student/equipment.php`: Multi-step borrow wizard, terms acceptance, stock validation.
     * `student/requests.php`: Live tracker, printable claim slips, status badges.
     * `faculty/faculty_approval.php`: Endorsement dashboard for subject instructors.
     * `custodian/borrowing_management.php`: Queue processing, serial allocation, physical return checkout.
     * `custodian/overdue.php`: Overdue tracking, contact shortcuts (tel/mailto), penalty calculation.
     * `custodian/inventory.php`: Direct stock level adjustments and condition monitoring.
     * `admin/dashboard.php`: Asset utilization rates, peak circulation days, demand leaderboards.
     * `admin/reports.php`: Consolidated report generator, multi-status filters, CSV export, Print CSS.
     * `common/history.php`: Comprehensive historical transaction ledger with modal drilldown.

3.2 Robust Security & Integrity Safeguards:
   - SQL Injection Defense: 100% PDO prepared statements with parameter binding.
   - Password Security: Cryptographic Bcrypt one-way hashing (`password_hash`, `password_verify`).
   - CSRF Defense: Cryptographic session tokens checked via constant-time `hash_equals()`.
   - Concurrency & Negative Stock Guard: Atomic SQL decrements using `WHERE available_quantity >= ?`
     wrapped in database ACID transactions.
   - File Upload Hardening: MIME verification via `getimagesize()`, whitelist extension check, 3MB cap.
   - Composite Performance Indexes:
     * `idx_br_status_due` on `borrowing_requests(status, expected_return_date)`
     * `idx_notif_user_unread` on `notifications(user_id, is_read)`
     * `idx_eq_active_status` on `equipment(is_active, status)`
     * `idx_dlr_status` on `damage_loss_records(penalty_status)`

3.3 Verification & Testing Results:
   - Functional & Unit Testing: Verified all 4 actor portals with zero critical logic breaks.
   - Concurrency Verification: Successfully prevented double-booking of last available physical units.
   - Dual Alarm System: In-app notifications and background overdue flags execute reliably
     without requiring external cron daemon configuration.
   - Fail-Safe Email Gateway: In offline mode, mail events log smoothly to `logs/mail.log`
     without crashing the UI or blocking transaction flows during thesis defense.

================================================================================
4. SUMMARY OF DELIVERABLES & DOCUMENTATION ARTIFACTS
================================================================================
1. `c:\xampp\htdocs\cems-php-ui\LOGEQ_Data_Dictionary.docx`
   -> Official 5-column Data Dictionary formatted for Chapter 3 / Appendices.
2. `LOGEQ_Clean_ERD_and_Database.md`
   -> Publication-ready normalized ERD (PlantUML) and schema reference.
3. `LOGEQ_Activity_Diagrams_Swimlanes.md`
   -> 3 Comprehensive Activity Diagrams with Swimlanes for Chapter 3 design.
4. `LOGEQ_Blackbox_Sequence_Diagrams.md`
   -> High-Level Blackbox Sequence Diagrams for System Interaction Architecture.
5. `LOGEQ_Actor_Feature_Flowcharts.md`
   -> Role-specific decision logic flowcharts.
6. `README_MANUSCRIPT.txt` (This Document)
   -> Complete project and methodology briefing file for new chats and defense prep.
================================================================================
