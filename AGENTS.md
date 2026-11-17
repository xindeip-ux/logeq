# AGENTS.md — LOGEQ Project Instructions

## 1. Project Identity & Environment
- **System Name:** **LOGEQ** — Web-Based ICT Equipment Borrowing and Accountability Management System (`USTP Jasaan Campus`)
- **Workspace:** `c:\xampp\htdocs\cems-php-ui`
- **Tech Stack:** Vanilla PHP + PDO MySQL (`cems_ustp` on `localhost`, user `root`, empty password) + custom CSS/JS (zero external UI frameworks or build step).
- **PHP CLI:** `php` is not in the global Windows `PATH`. Always use `C:\xampp\php\php.exe` (e.g., `C:\xampp\php\php.exe -l <file>`) for syntax checks and CLI scripts.
- **Communication Preference:** Communicate with the user in **Cebuano/Bisaya**, while keeping all UI copy, labels, emails, and code comments in **minimal, formal English**.

---

## 2. UI/UX Expert & Anti-"AI Slop" Directive
Act like a **senior UI/UX expert and product designer**. Design and refine every page for **LOGEQ** so that it **never looks like generic "AI slop"** (no generic purple/indigo SaaS gradients, no cookie-cutter stock layouts, no cluttered badges/emojis, no overused glow/glassmorphism clichés).

### Visual & Craft Standards
- **Authentic Institutional Identity:** Ground every layout in USTP Jasaan Campus's authoritative academic-tech identity:
  - **Deep / Midnight Navy:** `#080C16`, `#0F1E36`, `#152B52`
  - **USTP Academic Gold:** `#F5B82E`, `#D97706`, `#FEF3C7`
  - Clean high-contrast surfaces, intentional typography hierarchy, disciplined spacing, and crisp alignment.
- **Purposeful, Realistic Media & Visuals:**
  - When designing or updating **landing, login, registration, dashboard, or empty-state pages**, generate or use **unique, domain-authentic, realistic images/illustrations** tailored to ICT equipment management and university campus accountability (e.g., projectors, laptops, networking gear, lab rooms, custodial checkouts) rather than generic abstract blobs or unrelated stock photos.
  - Design **role dashboards** (`admin`, `custodian`, `faculty`, `student`) with high-craft institutional hierarchy—clear KPI summaries, purposeful data tables, crisp visual accents, and zero generic template clutter.
  - Keep SVGs crisp, unified in stroke weight, and purposeful.
- **Clean UX Patterns:**
  - Maintain hidden scrollbars inside modals (`.no-visible-scrollbar`) where scrollable containers are used.
  - Use custom searchable `.logeq-combo-*` autocomplete dropdowns instead of clunky native `<select>` elements for long lists.
  - Keep labels minimal, formal, and unambiguous. Avoid redundant action buttons or duplicate cards.
  - Respect the universal **LOGEQ Spinner** (`.page-skeleton-overlay` / `.logeq-page-spinner`) and `#globalProgressBar` so slow SMTP/PHPMailer requests (~3–5s) always provide immediate visual feedback without blank screens.

---

## 3. Coding & Data Integrity Rules
- **Phone Formatting:** Standardize Philippine mobile numbers with a separate `+63` UI prefix and store in `+639XXXXXXXXX` format.
- **Security:** Always use PDO prepared statements, `htmlspecialchars()` / `e()` escaping, CSRF protection where applicable, and strict role checks (`admin`, `custodian`, `faculty`, `student`).
- **Verification:** Run `C:\xampp\php\php.exe -l` on every modified PHP file before reporting completion.
