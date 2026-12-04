<p align="center">
  <img src="https://raw.githubusercontent.com/Hasnain1385/Paymenter_Payment/main/logo.png" width="128" height="128" alt="PakPay Logo" style="border-radius: 28px;">
</p>

# PakPay - Bank Transfer & QR Gateway for Paymenter

A dedicated, high-performance Pakistani payment gateway plugin for **Paymenter** (Raast P2P/P2M, Meezan Bank, Easypaisa, JazzCash, SadaPay, NayaPay, and commercial banks).

It enables merchants to accept payments with **scanned static QR codes**, provides **WhatsApp & Discord direct support buttons**, transitions invoices through a transparent **Pending Payment ➜ Pending Verification ➜ Verified** lifecycle, and features a **dedicated PakPay management page directly in the Paymenter admin sidebar** with in-place GitHub updating.

---

## 🌟 Key Features

### 1. Pakistani Payment Methods & Scanned Static QRs
* **Built-in Presets for Pakistani Rails**:
  * **Raast P2P / Commercial Banks** (Meezan Bank, HBL, Bank Alfalah, etc. with IBAN / Raast ID)
  * **Easypaisa Mobile Wallet** (Mobile Number & Scanned QR)
  * **JazzCash Mobile Wallet** (Mobile Number & Scanned QR)
  * **SadaPay / NayaPay / Digital Wallets**
* **Scanned Static QR Code Support**:
  * Display the merchant's exact scanned account QR image (uploaded from mobile banking apps).
  * Interactive **Click to Enlarge / Zoom Lightbox** modal.
* **1-Click Copy Details**:
  * Fast 1-click copy with animated feedback for Account Title, Account Number/IBAN/Raast ID, Bank Name, and Transfer Remarks (`INV-123`).

### 2. Pakistani E-Commerce Style WhatsApp & Discord Buttons
* **Pre-Payment WhatsApp Chat Button (`Chat on WhatsApp`)**:
  * Enables hesitant customers to contact you *before transferring money*.
  * Pre-fills a message:
    `Assalam-o-Alaikum! I have a query regarding Invoice #123 (5,000.00 PKR).`
* **Post-Payment WhatsApp Submission Button (`Send Screenshot on WhatsApp`)**:
  * Formatted message with customer transaction details:
    `Assalam-o-Alaikum! I have sent payment for Invoice #123 (5,000.00 PKR). TRX ID: 1928374829, Sender: Ali`
* **Discord Community & Ticket Support**:
  * Direct button linking to your Discord server or `#payment-proofs` ticket channel.

### 3. Clear Status Lifecycle
* **Stage 1 — Pending Payment**:
  * Invoice is created and awaiting transfer.
  * Screen displays bank account details, scanned QR (or dynamic QR), and pre-payment WhatsApp help button.
* **Stage 2 — Pending Verification**:
  * Triggered immediately when the customer enters their Transaction ID (TRX/UTR) and receipt screenshot (when required or provided).
  * Screen updates to an amber status card (`Verification in Progress`).
  * Background polling runs every 5 seconds.
* **Stage 3 — Verified (Full or Partial)**:
  * Once the administrator clicks **Approve** in the admin panel (with the full amount prefilled by default, or an adjusted partial amount), the exact verified amount is applied to the invoice. Full payments mark the invoice **Paid**, while partial payments or server-downgrade adjustments keep the remaining balance open for subsequent submissions.

---

## 🛡️ Security Audit & Hardening

| Threat Vector | Mitigation Strategy Implemented |
| :--- | :--- |
| **SQL Injection (SQLi)** | 100% Parameterized queries using Laravel Eloquent ORM, escaped `LIKE` wildcards (`\`, `%`, `_`), and strict integer casting for route IDs (`(int) $id`). |
| **Cross-Site Scripting (XSS) & URI Injection** | Inputs are sanitized with `strip_tags()`, Blade templates escape outputs with `{{ ... }}`, dynamic admin tables bind events via `Map` numeric IDs (no inline `onclick` string/JSON interpolation), and QR/receipt/Discord URLs enforce safe `http`/`https`/local path schemes. |
| **PHP & Polyglot File Upload Attacks** | File uploads undergo server-side MIME inspection via `finfo_file` (allowing `image/jpeg`, `image/png`, `image/webp`, `image/gif`, and `application/pdf` for receipts; images only for admin QRs) plus `getimagesize()` / `%PDF-` magic-byte verification, randomized `Str::random(32)` filenames, and a 5MB size cap. |
| **Script Execution in Storage & Inline Views** | Receipt and QR upload directories are protected via `.htaccess` to block script execution, and inline receipt previews are served with `X-Content-Type-Options: nosniff` and `Content-Security-Policy: sandbox`. |
| **IDOR & Privilege Escalation** | Admin routes enforce strict `isUserAdmin()` checks in `MultiBankAdminController.php` (blocking storefront customers). Customer checkout, proof submission, and status polling enforce authentication and invoice ownership (`authorizeInvoiceAccess`) when an invoice belongs to a user, and block overwrites on paid/verified invoices. |
| **CSRF, Rate Limiting & Safe Updates** | Form submissions require `@csrf` tokens. Routes are throttled (`throttle:15,1` for proof submissions, `throttle:120,1` for status polling, `throttle:60,1` for admin endpoints, and `throttle:10,1` / `throttle:5,1` for update checks/applies). In-place ZIP updates validate archive paths against Zip Slip and skip symlinks. |

---

## 🚀 Installation & Setup

### Method 1: Upload via Paymenter Admin UI (Recommended)
1. Download this repository as a ZIP from GitHub (**Code ➜ Download ZIP**).
2. Log into your **Paymenter Admin Panel**.
3. Navigate to **Extensions** ➜ click **Install Extension** (top right).
4. Drag and drop the downloaded ZIP file (or browse to select it).
5. Paymenter will automatically extract the files directly to `extensions/Gateways/MultiBankQR` and register the extension.

---

### Method 2: Manual Installation via Terminal
1. Clone or copy this repository into your Paymenter root directory under `extensions/Gateways/MultiBankQR`:

```bash
mkdir -p /var/www/paymenter/extensions/Gateways/MultiBankQR
cp -r ./* /var/www/paymenter/extensions/Gateways/MultiBankQR/
```

2. Set file permissions:
```bash
cd /var/www/paymenter
chmod -R 775 extensions/Gateways/MultiBankQR storage
chown -R www-data:www-data extensions/Gateways/MultiBankQR storage
```

3. Clear Caches & optimize:
```bash
php artisan optimize:clear
composer dump-autoload -o
```

---

### ⚙️ Admin Configuration & Access

You can manage bank accounts, verify customer payments, and update the extension through **three convenient access methods**:

#### Method 1: Native Paymenter Sidebar Navigation (Under "Payments" Group)
When the extension is loaded, three navigation links appear directly in the Paymenter admin sidebar under the **Payments** group:
* **💳 PakPay** (`/admin/multibankqr/pakpay`):
  * Unified PakPay hub with tabbed access to Bank Accounts & QRs, Payment Verifications, and GitHub Updates.
* **🏦 PakPay Accounts & QRs** (`/admin/multibankqr/accounts`):
  * **"➕ Add Bank Account"** button opens a modal to create accounts with scanned static QR images or dynamic QR payloads.
  * **"Edit"**, **"Delete"**, and active/inactive toggle controls on each account card.
  * **"GitHub Updates"** header button linking to the in-place updater.
* **✅ PakPay Verifications** (`/admin/multibankqr/transactions`):
  * Real-time pending count badge on the sidebar item.
  * 1-click **Approve** (marks invoice as Paid and provisions the customer's service).
  * 1-click **Decline** (marks as declined with optional reason).
  * **View Receipt** & **Log Details** modals to inspect customer receipt screenshots/PDFs and audit trails.

#### Method 2: Clean Gateway Configuration Form
Navigate to **Extensions ➜ Gateways ➜ PakPay ➜ Edit**:
* Clean, 100% clutter-free setup with exactly 5 essential fields (zero raw HTML, zero slot clutter):
  1. Gateway Display Name
  2. Support WhatsApp Number
  3. Discord Server Invite Link
  4. Checkout Payment Notice
  5. Require Screenshot Receipt Upload Checkbox

#### Method 3: Direct Admin URLs
* **Unified PakPay Hub**: `/admin/multibankqr/pakpay` (or `/extensions/multibankqr/admin/pakpay`)
* **Bank Accounts Manager**: `/admin/multibankqr/accounts` (or `/extensions/multibankqr/admin/accounts`)
* **Payment Verifications**: `/admin/multibankqr/transactions` (or `/extensions/multibankqr/admin/transactions`)
* **GitHub In-Place Updates**: `/admin/multibankqr/updates` (or `/extensions/multibankqr/admin/updates`)

---

### 💳 Payment History & 1-Click Verification Dashboard
Navigate to: **`/admin/multibankqr/transactions`**
* **Real-time Overview Metrics**: View Pending Approval count (with live animation), Total Verified Revenue, and Completed Orders.
* **Filter & Search**: Quickly filter by `Pending Verification`, `Verified`, or `Declined` status, and search by Invoice #, TRX/UTR ID, Customer Name, or Bank Name.
* **Inspect Proof Receipts**: 1-click preview lightbox for uploaded payment screenshots and receipts.
* **Partial Payments & Downgrade Support**: Customers can submit full or partial transfers (with the full remaining amount prefilled by default and optional to change), view per-invoice payment history, and pay remaining balances across multiple transfers; admins can verify full, partial, or downgrade-adjusted amounts directly in the verification log or approval modal.
* **1-Click Approve / Decline**: Instantly mark transactions as approved (recording full or partial amounts against the invoice) and alert the customer via live status polling, or decline invalid submissions with an optional reason.

---

### 🏦 Dynamic Bank Accounts Manager (Add / Edit / Remove Accounts)
Navigate to: **`/admin/multibankqr/accounts`**
* **Add Unlimited Accounts**: Add Pakistani bank accounts (Meezan, HBL, Alfalah, Standard Chartered), Raast IDs, or mobile wallets (Easypaisa, JazzCash, SadaPay, NayaPay).
* **Attach Scanned Static QR Codes**: Upload mobile banking QR code screenshots or enter direct URLs.
* **On/Off Toggles**: Instantly enable or disable any bank account without removing it.
* **Delete / Remove Accounts**: 1-click removal of outdated accounts with instant confirmation.
* **Import from Gateway Settings**: 1-click button to automatically import legacy `acc1..acc4` slots into the database.

---

### 🔄 In-Place GitHub Updates
Navigate to: **`/admin/multibankqr/updates`**
* **Check for Updates**: Queries GitHub (`Hasnain1385/Paymenter_Payment`) to compare your installed version against the latest releases and tags (read-only).
* **⚡ Update In-Place**: 1-click updates the extension directly on your server without needing to re-upload ZIP archives. If installed via Git, it runs a read-only `git pull`; if installed via ZIP (or if `git pull` fails), it safely extracts the latest GitHub archive in-place with Zip Slip validation while preserving customer uploads.

---

## 🧪 Automated Testing

Run the included test suite to verify Pakistani account resolution, static QR image prioritization, status lifecycle, and input sanitization:

```bash
php tests/MultiBankQRTest.php
```

---

## 📄 License
Licensed under the [MIT License](LICENSE).
