<?php

namespace Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankTransaction;
use Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR;

class MultiBankController extends Controller
{
    /**
     * Enforce invoice ownership or admin privilege when an invoice is bound to a user.
     */
    protected function authorizeInvoiceAccess($invoice): void
    {
        if (!$invoice || empty($invoice->user_id)) {
            return;
        }

        if (!auth()->check()) {
            abort(403, 'Authentication required to access this invoice.');
        }

        $user = auth()->user();
        $isAdmin = MultiBankAdminController::isUserAdmin($user);
        if (!$isAdmin && (int) $invoice->user_id !== (int) $user->id) {
            abort(403, 'Unauthorized access to this invoice.');
        }
    }

    /**
     * Standalone full-page checkout view for the invoice.
     */
    public function showCheckout(Request $request, $invoiceId)
    {
        $invoiceId = (int) $invoiceId;
        $invoiceClass = '\App\Models\Invoice';
        $invoice = class_exists($invoiceClass) ? $invoiceClass::findOrFail($invoiceId) : null;

        if (!$invoice) {
            abort(404, 'Invoice not found');
        }

        $this->authorizeInvoiceAccess($invoice);

        $gateway = new MultiBankQR();

        return $gateway->pay($invoice, $invoice->remaining ?? $invoice->total, isStandalone: true);
    }

    /**
     * Handle payment proof submission from the customer.
     * Transitions status from Pending Payment to Pending Verification.
     * Hardened against SQLi, XSS, and malicious file uploads.
     */
    public function submitProof(Request $request, $invoiceId)
    {
        $invoiceId = (int) $invoiceId;
        $invoiceClass = '\App\Models\Invoice';
        $invoice = class_exists($invoiceClass) ? $invoiceClass::findOrFail($invoiceId) : null;

        if (!$invoice) {
            abort(404, 'Invoice not found');
        }

        $this->authorizeInvoiceAccess($invoice);

        if (in_array(strtolower((string) ($invoice->status ?? '')), ['paid', 'completed', 'active'], true)) {
            return $this->errorResponse($request, 'This invoice is already paid and cannot accept new payment proofs.');
        }

        // Validate submission inputs
        $request->validate([
            'transaction_id'    => ['required', 'string', 'max:100'],
            'sender_name'       => ['required', 'string', 'max:150'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'sender_account'    => ['nullable', 'string', 'max:150'],
            'proof_image'       => ['nullable', 'file', 'max:5120'], // Max 5MB
            'customer_notes'    => ['nullable', 'string', 'max:1000'],
        ], [
            'transaction_id.required' => 'Please provide the Transaction ID (TRX / UTR / Reference Number) from your payment receipt.',
            'sender_name.required'    => 'Please enter the Account Name / Sender Title or mobile number used to pay.',
            'proof_image.max'         => 'The receipt file size must not exceed 5MB.',
        ]);

        // Strict Server-Side MIME Type and File Content Verification
        $storedPath = null;
        if ($request->hasFile('proof_image')) {
            $file = $request->file('proof_image');

            if (!$file->isValid()) {
                $errCode = method_exists($file, 'getError') ? $file->getError() : null;
                if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                    return $this->errorResponse($request, 'The receipt file exceeds the server upload size limit.');
                }
                return $this->errorResponse($request, 'Uploaded receipt file is invalid or corrupted.');
            }

            $realPath = $file->getRealPath();
            if (!$realPath || !is_file($realPath)) {
                return $this->errorResponse($request, 'Uploaded receipt temporary file could not be read.');
            }

            // Real MIME type inspection via fileinfo
            $realMime = null;
            if (function_exists('finfo_open')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $realMime = @finfo_file($finfo, $realPath) ?: null;
                    @finfo_close($finfo);
                }
            }
            if (!$realMime && method_exists($file, 'getMimeType')) {
                $realMime = $file->getMimeType();
            }

            $allowedMimes = [
                'image/jpeg'      => 'jpg',
                'image/jpg'       => 'jpg',
                'image/pjpeg'     => 'jpg',
                'image/png'       => 'png',
                'image/webp'      => 'webp',
                'image/gif'       => 'gif',
                'application/pdf' => 'pdf',
            ];

            if (!$realMime || !array_key_exists($realMime, $allowedMimes)) {
                return $this->errorResponse($request, 'Invalid receipt format. Only JPG, PNG, WEBP, GIF images or PDF files are allowed.');
            }

            // Secondary magic-byte / structure check to block disguised payloads
            $extension = $allowedMimes[$realMime];
            if ($extension === 'pdf') {
                $fh = @fopen($realPath, 'rb');
                $header = $fh ? @fread($fh, 5) : '';
                if ($fh) @fclose($fh);
                if ($header !== '%PDF-') {
                    return $this->errorResponse($request, 'Invalid PDF receipt file.');
                }
            } else {
                if (@getimagesize($realPath) === false) {
                    return $this->errorResponse($request, 'Invalid or corrupted image receipt file.');
                }
            }

            // Generate cryptographically random filename to completely prevent directory traversal & PHP execution
            $safeFilename = 'proof_' . $invoice->id . '_' . Str::random(32) . '.' . $extension;

            // Store reliably and verify file exists on disk
            $storedPath = $this->storeReceiptFile($file, $safeFilename);
            if (!$storedPath) {
                Log::error("[MultiBankQR] Failed to store uploaded receipt on disk for Invoice #{$invoice->id}.");
                return $this->errorResponse($request, 'Unable to store receipt file on the server. Please check storage permissions or contact support.');
            }
        }

        // Sanitize string inputs (strip HTML tags; Blade/DOM escaping handles output encoding)
        $sanitizedTrxId     = strip_tags(trim($request->transaction_id));
        $sanitizedSender    = strip_tags(trim($request->sender_name));
        $sanitizedBankName  = $request->bank_account_name ? strip_tags(trim($request->bank_account_name)) : 'Bank Transfer / Raast';
        $sanitizedSenderAcc = $request->sender_account ? strip_tags(trim($request->sender_account)) : null;
        $sanitizedNotes     = $request->customer_notes ? strip_tags(trim($request->customer_notes)) : null;

        // Atomic Database Transaction: transitions to Pending Verification
        $transaction = DB::transaction(function () use (
            $invoice,
            $sanitizedTrxId,
            $sanitizedSender,
            $sanitizedBankName,
            $sanitizedSenderAcc,
            $sanitizedNotes,
            $storedPath
        ) {
            $existing = MultiBankTransaction::where('invoice_id', $invoice->id)->lockForUpdate()->first();
            if ($existing && $existing->isVerified()) {
                return null;
            }

            $updateData = [
                'user_id'           => auth()->id() ?? ($invoice->user_id ?? null),
                'bank_account_name' => $sanitizedBankName,
                'amount'            => $invoice->remaining ?? $invoice->total,
                'currency'          => $invoice->currency_code ?? ($invoice->currency ?? 'PKR'),
                'transaction_id'    => $sanitizedTrxId,
                'sender_name'       => $sanitizedSender,
                'sender_account'    => $sanitizedSenderAcc,
                'customer_notes'    => $sanitizedNotes,
                'status'            => MultiBankTransaction::STATUS_PENDING_VERIFICATION,
                'admin_notes'       => null,
                'decline_reason'    => null,
            ];

            if ($storedPath) {
                $updateData['proof_image'] = $storedPath;
            }

            return MultiBankTransaction::updateOrCreate(
                ['invoice_id' => $invoice->id],
                $updateData
            );
        });

        if (!$transaction) {
            return $this->errorResponse($request, 'This invoice payment has already been verified.');
        }

        // Register processing transaction in Paymenter
        try {
            if (class_exists(\App\Helpers\ExtensionHelper::class) && method_exists(\App\Helpers\ExtensionHelper::class, 'addPayment')) {
                $statusEnum = class_exists(\App\Enums\InvoiceTransactionStatus::class)
                    ? \App\Enums\InvoiceTransactionStatus::Processing
                    : 'processing';

                \App\Helpers\ExtensionHelper::addPayment(
                    $invoice,
                    'MultiBankQR',
                    $transaction->amount,
                    fee: null,
                    transactionId: $transaction->transaction_id,
                    status: $statusEnum
                );
            }
        } catch (\Throwable $e) {
            Log::info('[MultiBankQR] ExtensionHelper::addPayment notice: ' . $e->getMessage());
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'message'      => 'Payment proof submitted successfully! Status updated to Pending Verification.',
                'transaction'  => $transaction,
                'status'       => $transaction->status,
                'status_label' => $transaction->getStatusLabel(),
            ]);
        }

        return redirect()->back()->with('success', 'Your payment proof has been submitted! Our team is verifying your payment.');
    }

    /**
     * Poll transaction status for real-time live UI updates without reloading.
     */
    public function checkStatus(Request $request, $invoiceId)
    {
        $invoiceId = (int) $invoiceId;
        $invoiceClass = '\App\Models\Invoice';
        $invoice = class_exists($invoiceClass) ? $invoiceClass::find($invoiceId) : null;

        if ($invoice) {
            $this->authorizeInvoiceAccess($invoice);
        } elseif (!auth()->check()) {
            abort(403, 'Authentication required.');
        }

        $transaction = MultiBankTransaction::where('invoice_id', $invoiceId)->first();

        $isPaid = $invoice && in_array(strtolower($invoice->status), ['paid', 'completed', 'active']);
        $isVerified = ($transaction && $transaction->isVerified()) || $isPaid;

        $redirectUrl = function_exists('route') && \Illuminate\Support\Facades\Route::has('invoices.show')
            ? route('invoices.show', $invoiceId)
            : "/invoices/{$invoiceId}";

        return response()->json([
            'is_paid'            => $isVerified,
            'has_transaction'    => $transaction !== null,
            'status'             => $transaction ? $transaction->status : 'pending_payment',
            'status_label'       => $transaction ? $transaction->getStatusLabel() : 'Pending Payment',
            'status_badge_class' => $transaction ? $transaction->getStatusBadgeClass() : 'bg-slate-100 text-slate-800',
            'admin_notes'        => $transaction ? $transaction->admin_notes : null,
            'decline_reason'     => $transaction ? $transaction->decline_reason : null,
            'redirect_url'       => $redirectUrl,
        ]);
    }

    /**
     * Store uploaded receipt reliably across Laravel storage and extension fallbacks,
     * verifying the file is physically written and non-empty before returning the relative path.
     */
    protected function storeReceiptFile($file, string $safeFilename): ?string
    {
        $relativePath = 'multibank_proofs/' . $safeFilename;

        // 1. Primary: Laravel 'public' disk (storage/app/public/multibank_proofs)
        try {
            $disk = Storage::disk('public');
            $disk->makeDirectory('multibank_proofs');
            $stored = $file->storeAs('multibank_proofs', $safeFilename, 'public');
            if ($stored) {
                $fullPath = method_exists($disk, 'path') ? $disk->path($stored) : null;
                if ($fullPath && is_file($fullPath) && filesize($fullPath) > 0) {
                    return $stored;
                }
                if ($disk->exists($stored)) {
                    return $stored;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[MultiBankQR] Public disk receipt store failed, trying fallback: ' . $e->getMessage());
        }

        // 2. Fallbacks: private app storage, extension storage directory, public/storage
        $fallbackDirs = [];
        if (function_exists('storage_path')) {
            $fallbackDirs[] = ['dir' => storage_path('app/multibank_proofs'), 'return' => $relativePath];
        }
        $fallbackDirs[] = ['dir' => dirname(__DIR__, 2) . '/storage/multibank_proofs', 'return' => $relativePath];
        if (function_exists('public_path')) {
            $fallbackDirs[] = ['dir' => public_path('storage/multibank_proofs'), 'return' => 'storage/' . $relativePath];
        }

        foreach ($fallbackDirs as $target) {
            $dir = $target['dir'];
            try {
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                if (is_dir($dir) && is_writable($dir)) {
                    $htaccessPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.htaccess';
                    if (!file_exists($htaccessPath)) {
                        @file_put_contents($htaccessPath, "<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|php8|phps|phar|sh|pl|cgi|asp|aspx|exe|js|html|htm)$\">\n    Order Deny,Allow\n    Deny from all\n</FilesMatch>\n");
                    }
                    $file->move($dir, $safeFilename);
                    $dest = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $safeFilename;
                    if (is_file($dest) && filesize($dest) > 0) {
                        return $target['return'];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[MultiBankQR] Fallback receipt store failed in {$dir}: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Helper for returning standardized error response.
     */
    protected function errorResponse(Request $request, string $message)
    {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return redirect()->back()->withErrors(['proof_image' => $message])->withInput();
    }
}
