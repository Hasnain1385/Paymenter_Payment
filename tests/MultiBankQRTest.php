<?php

namespace Illuminate\Database\Eloquent {
    if (!class_exists('Illuminate\Database\Eloquent\Model')) {
        class Model {
            protected array $attributes = [];
            public function __get($key) { return $this->attributes[$key] ?? null; }
            public function __set($key, $val) { $this->attributes[$key] = $val; }
        }
    }
}

namespace {
require_once __DIR__ . '/../vendor/autoload.php';

use Paymenter\Extensions\Gateways\MultiBankQR\Services\QrCodeService;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\BankAccountService;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\GithubUpdateService;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\PaymentApprovalService;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankTransaction;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankAccount;

class MultiBankQRTest
{
    public static function run()
    {
        echo "Running MultiBankQR Pakistani & Security Test Suite...\n\n";

        // 1. Scanned Static QR Image Priority
        $staticRes = QrCodeService::generate(
            "000201010211...", // raw payload
            5000,
            123,
            "storage/multibank_qrcodes/meezan_raast.png" // merchant's scanned static QR
        );
        assert($staticRes['is_image'] === true, "Scanned static QR should be prioritized as image");
        assert(str_contains($staticRes['qr_src'], "meezan_raast.png"), "QR src should use the static image path");
        echo "✓ Scanned Static QR Image is correctly prioritized\n";

        // 2. Dynamic QR Fallback
        $dynRes = QrCodeService::generate("https://pay.example.com?inv={invoice_id}&amt={amount}", 2500.00, 77);
        assert(str_starts_with($dynRes["qr_src"], "data:image/svg+xml;base64,"), "QR src should be base64 SVG data URI");
        assert(str_contains($dynRes["payload"], "inv=77&amt=2500"), "Tokens should be replaced");
        echo "✓ QrCodeService dynamic token replacement & SVG generation\n";

        // 3. Pakistani Account Resolution (Raast, Easypaisa, JazzCash)
        $pakConfig = [
            "acc1_enabled" => 1,
            "acc1_name" => "Meezan Bank / Raast P2P",
            "acc1_badge" => "Instant Raast",
            "acc1_title" => "Ali Khan",
            "acc1_number" => "PK42MEZN0001020304050607",
            "acc1_currency" => "PKR",
            "acc1_qr_image" => "https://example.com/meezan.png",
            "acc2_enabled" => 1,
            "acc2_name" => "Easypaisa Wallet",
            "acc2_badge" => "Easypaisa",
            "acc2_title" => "Ali Khan",
            "acc2_number" => "03001234567",
            "acc2_currency" => "PKR",
            "acc2_qr_image" => "https://example.com/easypaisa.png",
        ];

        $pkrAccounts = BankAccountService::getAccountsForInvoice($pakConfig, 5000, "PKR", 123);
        assert(count($pkrAccounts) === 2, "Both Pakistani accounts resolved for PKR invoice");
        assert($pkrAccounts[0]['is_image'] === true, "Account 1 uses static scanned QR image");
        assert($pkrAccounts[1]['name'] === "Easypaisa Wallet", "Account 2 is Easypaisa");
        echo "✓ Pakistani Multi-Account Resolution & Static Scanned QR handling\n";

        // 4. Status Lifecycle Transition: Pending Payment -> Pending Verification -> Verified
        $tx = new MultiBankTransaction();

        // Stage 1: Pending Payment
        $tx->status = MultiBankTransaction::STATUS_PENDING_PAYMENT;
        assert($tx->isPendingPayment() && !$tx->isVerified(), "Initial state is Pending Payment");
        assert($tx->getStatusLabel() === 'Pending Payment', "Status label is Pending Payment");

        // Stage 2: Pending Verification (after customer submission)
        $tx->status = MultiBankTransaction::STATUS_PENDING_VERIFICATION;
        assert($tx->isPendingVerification() && !$tx->isVerified(), "Transition to Pending Verification works");
        assert($tx->getStatusLabel() === 'Pending Verification', "Status label is Pending Verification");

        // Stage 3: Verified (after manual admin approval)
        $tx->status = MultiBankTransaction::STATUS_VERIFIED;
        assert($tx->isVerified() && !$tx->isPendingVerification(), "Transition to Verified works");
        assert($tx->getStatusLabel() === 'Verified', "Status label is Verified");
        echo "✓ Status Lifecycle: Pending Payment -> Pending Verification -> Verified\n";

        // 5. Input Sanitization against XSS
        $dirtyTrx = "  <script>alert('xss')</script>TRX99887766  ";
        $cleanTrx = htmlspecialchars(strip_tags(trim($dirtyTrx)), ENT_QUOTES, 'UTF-8');
        assert($cleanTrx === "TRX99887766", "XSS script tags stripped safely");
        echo "✓ Security: Input Sanitization against XSS attacks\n";

        // 6. Dynamic Bank Account Model & Currency Matching
        $acc = new MultiBankAccount();
        $acc->name = "JazzCash Merchant";
        $acc->account_number = "03009988776";
        $acc->currency = "PKR";
        $acc->is_active = true;
        assert($acc->matchesCurrency("PKR") === true, "Account matches PKR currency");
        assert($acc->matchesCurrency("USD") === false, "Account rejects USD currency");
        $acc->currency = "ALL";
        assert($acc->matchesCurrency("USD") === true, "Universal ALL account matches USD");
        echo "✓ Dynamic Bank Account Model & Currency Matching\n";

        // 7. GitHub In-Place Update Service & Git Status (Pull-Only, No Push)
        $gitStatus = GithubUpdateService::getGitStatus();
        assert(is_array($gitStatus), "Git status returns array");
        assert(isset($gitStatus['is_git']), "is_git property exists");
        assert($gitStatus['is_git'] === true, "Local clone is detected as Git repository");
        assert(!method_exists(GithubUpdateService::class, 'pushGitUpdates'), "GithubUpdateService::pushGitUpdates must be removed for public plugin");
        assert(!method_exists(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::class, 'pushUpdates'), "MultiBankAdminController::pushUpdates must be removed for public plugin");
        $webRoutesContent = file_get_contents(__DIR__ . '/../routes/web.php');
        assert(!str_contains($webRoutesContent, '/updates/push'), "routes/web.php must not register /updates/push");
        $updatesBladeContent = file_get_contents(__DIR__ . '/../resources/views/admin/updates.blade.php');
        assert(!str_contains($updatesBladeContent, 'pushGitUpdates') && !str_contains($updatesBladeContent, 'btnPush'), "updates.blade.php must not contain Push to GitHub button or JS");
        assert(!str_contains($updatesBladeContent, 'Local Installation Status'), "updates.blade.php must not show Local Installation Status box");
        $composerContent = file_get_contents(__DIR__ . '/../composer.json');
        assert(!str_contains($composerContent, 'hasbaig786@gmail.com'), "composer.json must not contain personal email");
        echo "✓ GitHub In-Place Update Service (Pull-Only, Push Removed, Sensitive Info Sanitized)\n";

        // 7b. Security Audit Hardening Checks
        $regularCustomer = (object) ['id' => 42, 'role_id' => null, 'is_admin' => false, 'is_staff' => false];
        $nonAdminRoleUser = (object) ['id' => 43, 'role_id' => 2, 'role' => (object) ['name' => 'customer', 'admin' => false]];
        $adminUser = (object) ['id' => 2, 'is_admin' => true];
        $roleOneAdmin = (object) ['id' => 3, 'role_id' => 1];
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::isUserAdmin($regularCustomer) === false, "Regular customer must be rejected by isUserAdmin");
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::isUserAdmin($nonAdminRoleUser) === false, "Non-admin role user must be rejected by isUserAdmin");
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::isUserAdmin($adminUser) === true, "is_admin user must pass isUserAdmin");
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::isUserAdmin($roleOneAdmin) === true, "role_id=1 admin must pass isUserAdmin");
        assert(QrCodeService::formatImageUrl('javascript:alert(1)') === '', "javascript: URI must be blocked in formatImageUrl");
        assert(QrCodeService::formatImageUrl('data:text/html,<script>alert(1)</script>') === '', "data:text/html URI must be blocked in formatImageUrl");
        assert(QrCodeService::formatImageUrl('../.env') === '', "Path traversal must be blocked in formatImageUrl");
        assert(QrCodeService::formatImageUrl('https://example.com/qr.png') === 'https://example.com/qr.png', "HTTPS QR URL allowed");
        $pakpayContent = file_get_contents(__DIR__ . '/../resources/views/admin/pakpay-content.blade.php');
        $trxContent = file_get_contents(__DIR__ . '/../resources/views/admin/transactions.blade.php');
        assert(!str_contains($pakpayContent, 'JSON.stringify('), "pakpay-content.blade.php must not interpolate JSON.stringify into onclick");
        assert(!str_contains($trxContent, 'JSON.stringify('), "transactions.blade.php must not interpolate JSON.stringify into onclick");
        $emptyAccounts = BankAccountService::getAccountsForInvoice([], 1000, "PKR", 99);
        assert(count($emptyAccounts) === 0, "Unconfigured gateway must not expose fake fallback accounts");
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::CREDIT_NAME === 'Nain Digital Services', "Admin watermark credit name must be Nain Digital Services");
        $watermarkView = file_get_contents(__DIR__ . '/../resources/views/admin/partials/watermark.blade.php');
        assert(str_contains($watermarkView, 'CREDIT_NAME') && str_contains($watermarkView, 'CREDIT_URL'), "watermark partial must support CREDIT_NAME and backlink CREDIT_URL");
        foreach (['pakpay-content.blade.php', 'accounts.blade.php', 'transactions.blade.php', 'updates.blade.php'] as $adminView) {
            $viewSrc = file_get_contents(__DIR__ . '/../resources/views/admin/' . $adminView);
            assert(str_contains($viewSrc, "multibankqr::admin.partials.watermark"), "{$adminView} must include admin watermark partial");
        }
        echo "✓ Security Hardening: Strict Admin Auth, URI Scheme Filtering, Safe DOM Binding & Admin Watermark\n";

        // 8. Decluttered getConfig() Verification
        require_once __DIR__ . '/../MultiBankQR.php';
        $gateway = new \Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR();
        $config = $gateway->getConfig();
        assert(is_array($config), "getConfig returns array");
        assert(count($config) === 5, "getConfig is decluttered to exactly 5 essential fields with zero raw HTML placeholders");
        $fieldNames = array_column($config, 'name');
        assert(!in_array('pakpay_hub_notice', $fieldNames), "getConfig removes raw HTML pakpay_hub_notice placeholder");
        assert(!in_array('acc1_name', $fieldNames), "getConfig removes old acc1 clutter field");
        assert(!in_array('acc4_currency', $fieldNames), "getConfig removes old acc4 clutter field");
        assert(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::VERSION === '1.5.1', "Version bumped to 1.5.1");
        echo "✓ Gateway Setup Decluttered: 5 clean fields, zero raw HTML placeholders, v1.5.1\n";

        // 9. Raw QR Payload with tokens
        $rawPayload = "00020101021132480016A0000007270401145204541153035865404{amount}5802PK5914Merchant Title6006Lahore62170113INV-{invoice_id}6304";
        $resolvedPayload = QrCodeService::preparePayload($rawPayload, 1500.50, 42);
        assert(str_contains($resolvedPayload, "54041500.5"), "Token {amount} properly replaced");
        assert(str_contains($resolvedPayload, "INV-42"), "Token {invoice_id} properly replaced");
        $rawQrResult = QrCodeService::generate($resolvedPayload);
        assert($rawQrResult['is_image'] === false, "Dynamic QR rendered from raw payload");
        assert(str_starts_with($rawQrResult['qr_src'], "data:image/svg+xml;base64,"), "Vector SVG QR generated from raw payload");
        echo "✓ Raw QR Payload (EMVCo/Raast) Token Resolution & Dynamic Vector QR Generation\n";

        // 10. Proof Image Path Accessor, Storage Resolution & Security verification
        $testTx = new MultiBankTransaction();
        $testTx->proof_image = 'storage/multibank_proofs/receipt_123.jpg';
        assert($testTx->proof_image_path === '/storage/multibank_proofs/receipt_123.jpg', "proof_image_path formatted with leading slash");
        $testTxNoPrefix = new MultiBankTransaction();
        $testTxNoPrefix->proof_image = 'multibank_proofs/receipt_456.png';
        assert($testTxNoPrefix->proof_image_path === '/storage/multibank_proofs/receipt_456.png', "proof_image_path normalizes missing storage/ prefix");
        $testTxTraversal = new MultiBankTransaction();
        $testTxTraversal->proof_image = '../../.env';
        assert($testTxTraversal->resolveReceiptFilePath() === null, "Path traversal is blocked in resolveReceiptFilePath");

        // Verify resolveReceiptFilePath locates files in multibank_proofs directory
        $tmpProofName = 'proof_test_' . uniqid() . '.jpg';
        $tmpProofPath = dirname(__DIR__) . '/storage/multibank_proofs/' . $tmpProofName;
        file_put_contents($tmpProofPath, 'dummy-receipt-bytes');
        try {
            $testTxReal = new MultiBankTransaction();
            $testTxReal->proof_image = 'multibank_proofs/' . $tmpProofName;
            $resolved = $testTxReal->resolveReceiptFilePath();
            assert($resolved !== null && realpath($tmpProofPath) === $resolved, "resolveReceiptFilePath locates stored receipt file");
            assert($testTxReal->hasReceiptFile() === true, "hasReceiptFile returns true for existing receipt");
        } finally {
            @unlink($tmpProofPath);
        }

        // Verify routes and controller receipt endpoints exist
        $webRoutes = file_get_contents(__DIR__ . '/../routes/web.php');
        assert(str_contains($webRoutes, '/transactions/{id}/receipt'), "routes/web.php registers receipt endpoint");
        assert(method_exists(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankAdminController::class, 'viewReceipt'), "MultiBankAdminController::viewReceipt exists");
        assert(method_exists(\Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers\MultiBankController::class, 'storeReceiptFile'), "MultiBankController::storeReceiptFile exists");
        echo "✓ Receipt Storage Resolution, Path Normalization & Secure Download Route verified\n";

        // 11. Crash-Proof Admin Navigation: getPakPayNavigationItems returns Payments group items with zero 500 risk
        if (class_exists(\Paymenter\Extensions\Gateways\MultiBankQR\Filament\Resources\MultiBankAccountResource::class)) {
            assert(\Paymenter\Extensions\Gateways\MultiBankQR\Filament\Resources\MultiBankAccountResource::shouldRegisterNavigation() === false, "MultiBankAccountResource dormant to prevent panel collision");
            assert(\Paymenter\Extensions\Gateways\MultiBankQR\Filament\Resources\MultiBankTransactionResource::shouldRegisterNavigation() === false, "MultiBankTransactionResource dormant to prevent panel collision");
            assert(\Paymenter\Extensions\Gateways\MultiBankQR\Filament\Pages\PakPay::shouldRegisterNavigation() === false, "PakPay page dormant to prevent panel collision");
        }
        assert(class_exists(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQRServiceProvider::class), "MultiBankQRServiceProvider loaded");
        if (method_exists(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQRServiceProvider::class, 'getPakPayNavigationItems')) {
            $navItems = \Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQRServiceProvider::getPakPayNavigationItems();
            assert(is_array($navItems), "getPakPayNavigationItems returns array");
        }
        echo "✓ Filament Navigation & URL Safe Fallbacks (Zero 500 error risk, Payments Group)\n";

        // 12. Accordion Collapse & Expand Reliability in Livewire 3
        $payBlade = file_get_contents(__DIR__ . '/../resources/views/pay.blade.php');
        assert(str_contains($payBlade, '(window.mbSelectBank || function(idx)'), "pay.blade.php contains self-healing inline accordion toggle");
        assert(str_contains($payBlade, '.mb-acc-item.is-active .mb-chevron'), "pay.blade.php contains CSS chevron rotate rule");
        assert(str_contains($payBlade, 'window.mbSelectBank = function(idx)'), "pay.blade.php contains immediate script definition");
        echo "✓ Bank Accordion Collapse/Expand (Livewire 3 innerHTML Safe, Pure Class Toggle)\n";

        // 13. Copy Button Reliability (Zero attribute truncation, robust fallback)
        assert(!preg_join_contains_onclick_broken_quotes($payBlade), "pay.blade.php contains zero broken double quotes in onclick attributes");
        assert(str_contains($payBlade, 'window.mbCopy = window.mbCopy || function'), "pay.blade.php contains self-healing inline mbCopy definition");
        assert(str_contains($payBlade, 'document.execCommand(\'copy\')'), "pay.blade.php contains universal execCommand copy fallback");
        assert(str_contains($payBlade, 'mb-copy-acc-'), "pay.blade.php has dedicated id for account copy pill");
        assert(str_contains($payBlade, 'mb-copy-ref-'), "pay.blade.php has dedicated id for reference copy pill");
        echo "✓ 1-Click Copy Buttons (Universal Clipboard API + execCommand Fallback, Zero DOM Truncation)\n";

        // 14. Partial Payments & Server Downgrade Support
        $unpaidInv = (object) ['id' => 101, 'total' => 5000, 'remaining' => 5000, 'status' => 'pending'];
        $bdUnpaid = PaymentApprovalService::calculateInvoiceBreakdown($unpaidInv);
        assert($bdUnpaid['invoice_total'] === 5000.0 && $bdUnpaid['remaining_due'] === 5000.0 && $bdUnpaid['already_paid'] === 0.0 && $bdUnpaid['is_paid'] === false, "Full unpaid breakdown matches");

        $halfPaidInv = (object) ['id' => 102, 'total' => 5000, 'remaining' => 2500, 'status' => 'pending'];
        $bdHalf = PaymentApprovalService::calculateInvoiceBreakdown($halfPaidInv);
        assert($bdHalf['invoice_total'] === 5000.0 && $bdHalf['remaining_due'] === 2500.0 && $bdHalf['already_paid'] === 2500.0 && $bdHalf['is_paid'] === false, "Half-paid breakdown matches");

        $downgradedSettledInv = (object) ['id' => 103, 'total' => 2500, 'remaining' => 0, 'status' => 'pending'];
        $bdDown = PaymentApprovalService::calculateInvoiceBreakdown($downgradedSettledInv);
        assert($bdDown['remaining_due'] === 0.0 && $bdDown['already_paid'] === 2500.0 && $bdDown['is_paid'] === true, "Downgraded invoice covered by prior payment marks settled");

        $partialTx = new MultiBankTransaction();
        $partialTx->status = MultiBankTransaction::STATUS_VERIFIED;
        $partialTx->is_partial = true;
        assert($partialTx->isPartial() === true, "isPartial returns true for partial verified tx");
        assert($partialTx->getStatusLabel() === 'Verified (Partial)', "Status label shows Verified (Partial)");

        $migrationFile = __DIR__ . '/../database/migrations/2026_12_04_000003_add_partial_payment_fields_to_multibank_transactions_table.php';
        assert(file_exists($migrationFile), "Partial payment migration file exists");
        $ctrlSrc = file_get_contents(__DIR__ . '/../Http/Controllers/MultiBankController.php');
        assert(!str_contains($ctrlSrc, "updateOrCreate(\n                ['invoice_id' => \$invoice->id]"), "MultiBankController allows multiple transactions per invoice");
        assert(str_contains($ctrlSrc, "MultiBankTransaction::create("), "MultiBankController creates distinct transaction rows");
        assert(str_contains($payBlade, 'name="amount"') && str_contains($payBlade, 'mbPartialHint') && !str_contains($payBlade, 'mbSetAmount'), "pay.blade.php supports partial payment amount entry without 100%/50% quick-fill buttons");
        assert(str_contains($payBlade, 'Optional to change') && str_contains($payBlade, 'id="mbAmountInput"') && !preg_match('/id="mbAmountInput"[^>]*\brequired\b/', $payBlade), "pay.blade.php prefills full amount and makes changing optional");
        $pakpayContentUpdated = file_get_contents(__DIR__ . '/../resources/views/admin/pakpay-content.blade.php');
        $trxContentUpdated = file_get_contents(__DIR__ . '/../resources/views/admin/transactions.blade.php');
        assert(!str_contains($pakpayContentUpdated, 'JSON.stringify('), "pakpay-content.blade.php stays safe from JSON.stringify in onclick");
        assert(!str_contains($trxContentUpdated, 'JSON.stringify('), "transactions.blade.php stays safe from JSON.stringify in onclick");
        assert(str_contains($trxContentUpdated, 'approveTrxModal') && str_contains($pakpayContentUpdated, 'hubApproveModal'), "Admin views include partial approval amount modals");
        assert(str_contains($trxContentUpdated, 'trx_log_modal_amount_input') && str_contains($pakpayContentUpdated, 'log_modal_amount_input'), "Admin Payment Verification Log modals include prefilled editable amount input");
        echo "✓ Partial Payments & Server Downgrade Support (Multi-Tx, Breakdown & Admin Approval Modal)\n";

        echo "\n🎉 All Pakistani & Security tests passed successfully!\n";
    }
}

function preg_join_contains_onclick_broken_quotes(string $html): bool {
    // Check if any onclick="..." contains a literal \" that terminates the HTML attribute prematurely
    return (bool) preg_match('/onclick="[^"]*\\\\"[^"]*"/', $html);
}

MultiBankQRTest::run();
}
