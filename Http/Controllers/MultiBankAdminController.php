<?php

namespace Paymenter\Extensions\Gateways\MultiBankQR\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankAccount;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankTransaction;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\PaymentApprovalService;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\GithubUpdateService;

class MultiBankAdminController extends Controller
{
    /**
     * Resolve User model from ID across potential namespace models.
     */
    protected function findUserModel(int $id)
    {
        $candidates = [
            \App\Models\User::class,
            \Paymenter\Models\User::class,
        ];
        if (function_exists('config')) {
            $configured = config('auth.providers.users.model');
            if ($configured) {
                array_unshift($candidates, $configured);
            }
        }
        foreach ($candidates as $class) {
            if (class_exists($class)) {
                try {
                    $u = $class::find($id);
                    if ($u) return $u;
                } catch (\Throwable $e) {}
            }
        }
        return null;
    }

    /**
     * Get the authenticated administrator instance across guards (Filament, Web, Admin, and Session).
     */
    protected function getAdminUser()
    {
        $user = null;

        // 1. Filament Active Panel Auth
        if (class_exists(\Filament\Facades\Filament::class)) {
            try {
                // Ensure current panel is set if not already present
                if (!\Filament\Facades\Filament::getCurrentPanel()) {
                    $panel = null;
                    if (method_exists(\Filament\Facades\Filament::class, 'getPanel')) {
                        try {
                            $panel = \Filament\Facades\Filament::getPanel('admin');
                        } catch (\Throwable $e) {}
                        if (!$panel && method_exists(\Filament\Facades\Filament::class, 'getDefaultPanel')) {
                            try {
                                $panel = \Filament\Facades\Filament::getDefaultPanel();
                            } catch (\Throwable $e) {}
                        }
                    }
                    if ($panel) {
                        \Filament\Facades\Filament::setCurrentPanel($panel);
                    }
                }
                $user = \Filament\Facades\Filament::auth()->user();
            } catch (\Throwable $e) {}
        }

        // 2. Default Laravel Auth
        if (!$user && auth()->check()) {
            $user = auth()->user();
        }

        // 3. Registered Guards in config('auth.guards')
        if (!$user) {
            $guards = ['admin', 'filament', 'web'];
            if (function_exists('config')) {
                $configuredGuards = array_keys(config('auth.guards', []));
                if (!empty($configuredGuards)) {
                    $guards = array_unique(array_merge($configuredGuards, $guards));
                }
            }
            foreach ($guards as $guard) {
                try {
                    if (auth()->guard($guard)->check()) {
                        $user = auth()->guard($guard)->user();
                        if ($user) break;
                    }
                } catch (\Throwable $e) {}
            }
        }

        // 4. Session Inspect (Resolves user via Laravel's SessionGuard 'login_<hash>' key if outside standard request context)
        if (!$user && function_exists('session')) {
            try {
                $allSession = session()->all();
                foreach ($allSession as $key => $val) {
                    if (is_string($key) && str_starts_with($key, 'login_') && is_numeric($val) && (int) $val > 0) {
                        $user = $this->findUserModel((int) $val);
                        if ($user) break;
                    }
                }
            } catch (\Throwable $e) {}
        }

        return $user;
    }

    /**
     * Determine whether a resolved user object holds legitimate admin/staff privileges.
     */
    public static function isUserAdmin($user): bool
    {
        if (!$user || !is_object($user)) {
            return false;
        }

        // 1. Explicit admin/staff boolean flags
        if (!empty($user->is_admin) || !empty($user->is_staff)) {
            return true;
        }

        // 2. Paymenter / Filament panel authorization
        if (method_exists($user, 'hasAdminAccess')) {
            try {
                if ($user->hasAdminAccess()) {
                    return true;
                }
            } catch (\Throwable $e) {}
        }

        if (method_exists($user, 'canAccessPanel')) {
            try {
                $panel = null;
                if (class_exists(\Filament\Facades\Filament::class)) {
                    $panel = \Filament\Facades\Filament::getCurrentPanel();
                    if (!$panel && method_exists(\Filament\Facades\Filament::class, 'getPanel')) {
                        try {
                            $panel = \Filament\Facades\Filament::getPanel('admin');
                        } catch (\Throwable $e) {}
                    }
                    if (!$panel && method_exists(\Filament\Facades\Filament::class, 'getDefaultPanel')) {
                        try {
                            $panel = \Filament\Facades\Filament::getDefaultPanel();
                        } catch (\Throwable $e) {}
                    }
                }
                if ($panel && $user->canAccessPanel($panel)) {
                    return true;
                }
            } catch (\Throwable $e) {}
        }

        // 3. Paymenter Role relation / role attribute
        $adminRoleNames = ['admin', 'administrator', 'staff', 'owner', 'superadmin', 'super-admin'];
        if (isset($user->role)) {
            if (is_object($user->role)) {
                $roleName = strtolower((string) ($user->role->name ?? ''));
                $hasPermissions = !empty($user->role->permissions) && (is_array($user->role->permissions) ? count($user->role->permissions) > 0 : true);
                if (in_array($roleName, $adminRoleNames, true) || !empty($user->role->admin) || $hasPermissions) {
                    return true;
                }
            } elseif (is_string($user->role) && in_array(strtolower($user->role), $adminRoleNames, true)) {
                return true;
            }
        }

        // 4. Legacy Paymenter primary admin role_id (1 = Admin)
        if (isset($user->role_id) && (int) $user->role_id === 1) {
            return true;
        }

        // 5. Laravel policy/gate capabilities
        if (method_exists($user, 'can')) {
            try {
                if ($user->can('manage-invoices') || $user->can('admin')) {
                    return true;
                }
            } catch (\Throwable $e) {}
        }

        return false;
    }

    /**
     * Verify that the current user is an authenticated administrator.
     * Fully compatible with Paymenter's role_id and Filament architecture.
     */
    protected function authorizeAdmin(): void
    {
        $user = $this->getAdminUser();

        if (!$user) {
            if (request()->wantsJson()) {
                abort(401, 'Unauthenticated: Please log into the Paymenter Admin Panel.');
            }
            response()->view('multibankqr::admin.unauthorized', [
                'message' => 'Please log into the Paymenter Admin Panel at /admin to manage PakPay.',
                'loginUrl' => '/admin/login'
            ], 403)->send();
            exit;
        }

        if (!self::isUserAdmin($user)) {
            if (request()->wantsJson()) {
                abort(403, 'Forbidden: Administrative privilege required.');
            }
            response()->view('multibankqr::admin.unauthorized', [
                'message' => 'Forbidden: Administrative privileges required.',
                'loginUrl' => '/admin/login'
            ], 403)->send();
            exit;
        }
    }

    /**
     * Render the unified PakPay Management Hub (Accounts, Verifications, Updates).
     */
    public function indexDashboard(Request $request)
    {
        $this->authorizeAdmin();

        $accounts = MultiBankAccount::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $transactions = MultiBankTransaction::orderBy('created_at', 'desc')->take(50)->get();

        $pendingCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_PENDING_VERIFICATION,
            'pending',
            'under_review'
        ])->count();

        $verifiedCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->count();

        $verifiedTotal = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->sum('amount');

        $declinedCount = MultiBankTransaction::where('status', MultiBankTransaction::STATUS_DECLINED)->count();
        $totalTransactions = MultiBankTransaction::count();

        $updateInfo = null;
        try {
            $updateInfo = GithubUpdateService::checkForUpdates();
        } catch (\Throwable $e) {}

        return view('multibankqr::admin.dashboard', [
            'accounts'          => $accounts,
            'transactions'      => $transactions,
            'pendingCount'      => $pendingCount,
            'verifiedCount'     => $verifiedCount,
            'verifiedTotal'     => $verifiedTotal,
            'declinedCount'     => $declinedCount,
            'totalTransactions' => $totalTransactions,
            'updateInfo'        => $updateInfo,
            'version'           => defined(MultiBankQR::class . '::VERSION') ? MultiBankQR::VERSION : '1.2.8',
            'tab'               => $request->query('tab', 'accounts'),
        ]);
    }

    /**
     * Approve transaction manually (full, partial, or downgrade-adjusted) and record payment on the invoice.
     * Status transition: Pending Verification -> Verified.
     */
    public function approve(Request $request, $id)
    {
        $this->authorizeAdmin();

        $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'min:0.01'],
            'admin_notes'     => ['nullable', 'string', 'max:500'],
        ]);

        $id = (int) $id;
        $transaction = MultiBankTransaction::findOrFail($id);

        if ($transaction->isVerified()) {
            $msg = "Transaction #{$transaction->id} is already verified.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $adminId = $this->getAdminUser()?->id ?? auth()->id();
        $approvedAmount = $request->filled('approved_amount')
            ? round((float) $request->input('approved_amount'), 2)
            : null;
        $adminNote = $request->filled('admin_notes')
            ? strip_tags(trim((string) $request->input('admin_notes')))
            : null;

        $success = PaymentApprovalService::approve($transaction, $adminId, $approvedAmount, $adminNote);

        $invoiceRemaining = null;
        $invoicePaid = false;
        if ($success) {
            $transaction->refresh();
            try {
                $invoiceClass = '\App\Models\Invoice';
                if (class_exists($invoiceClass)) {
                    $inv = $invoiceClass::find($transaction->invoice_id);
                    if ($inv) {
                        $breakdown = PaymentApprovalService::calculateInvoiceBreakdown($inv);
                        $invoiceRemaining = $breakdown['remaining_due'];
                        $invoicePaid = $breakdown['is_paid'];
                    }
                }
            } catch (\Throwable $e) {}
        }

        $currency = $transaction->currency ?: 'PKR';
        $formattedAmt = number_format((float) $transaction->amount, 2);
        if (!$success) {
            $message = 'Failed to approve invoice.';
        } elseif ($transaction->isPartial() || ($invoiceRemaining !== null && $invoiceRemaining > 0.01)) {
            $remText = $invoiceRemaining !== null ? " Remaining due: {$currency} " . number_format($invoiceRemaining, 2) . '.' : '';
            $message = "Partial payment of {$currency} {$formattedAmt} verified for Invoice #{$transaction->invoice_id}.{$remText}";
        } else {
            $message = "Invoice #{$transaction->invoice_id} manually verified and marked as PAID!";
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success'           => $success,
                'message'           => $message,
                'status'            => $transaction->status,
                'status_label'      => $transaction->getStatusLabel(),
                'amount'            => (float) $transaction->amount,
                'amount_formatted'  => $formattedAmt,
                'is_partial'        => $transaction->isPartial(),
                'invoice_remaining' => $invoiceRemaining,
                'invoice_paid'      => $invoicePaid,
            ]);
        }

        return redirect()->back()->with($success ? 'success' : 'error', $message);
    }

    /**
     * Decline transaction with reason.
     */
    public function decline(Request $request, $id)
    {
        $this->authorizeAdmin();

        $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $id = (int) $id;
        $transaction = MultiBankTransaction::findOrFail($id);
        $adminId = $this->getAdminUser()?->id ?? auth()->id();

        $sanitizedReason = $request->reason ? strip_tags(trim($request->reason)) : null;

        $success = PaymentApprovalService::decline($transaction, $sanitizedReason, $adminId);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $success,
                'message' => "Transaction #{$transaction->id} has been declined.",
            ]);
        }

        return redirect()->back()->with('success', "Transaction #{$transaction->id} declined.");
    }

    /**
     * Flag transaction with an admin note (Action Required / Under Review).
     */
    public function flag(Request $request, $id)
    {
        $this->authorizeAdmin();

        $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        $id = (int) $id;
        $transaction = MultiBankTransaction::findOrFail($id);
        $adminId = $this->getAdminUser()?->id ?? auth()->id();

        $sanitizedNote = strip_tags(trim($request->note));

        $success = PaymentApprovalService::flag($transaction, $sanitizedNote, $adminId);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $success,
                'message' => "Transaction #{$transaction->id} flagged: {$sanitizedNote}",
            ]);
        }

        return redirect()->back()->with('success', "Transaction #{$transaction->id} updated with note.");
    }

    // =========================================================================
    // Payment History & Manual Verification Dashboard
    // =========================================================================

    /**
     * Render the Payment History & Manual Verification admin dashboard.
     */
    public function indexTransactions(Request $request)
    {
        $this->authorizeAdmin();

        $query = MultiBankTransaction::query()->orderBy('created_at', 'desc');

        // Status Filter
        $status = $request->query('status');
        if ($status === 'pending') {
            $query->whereIn('status', [
                MultiBankTransaction::STATUS_PENDING_VERIFICATION,
                'pending',
                'under_review'
            ]);
        } elseif ($status === 'verified') {
            $query->whereIn('status', [
                MultiBankTransaction::STATUS_VERIFIED,
                'approved',
                'paid'
            ]);
        } elseif ($status === 'declined') {
            $query->where('status', MultiBankTransaction::STATUS_DECLINED);
        }

        // Search Filter
        $search = $request->query('search');
        if (!empty($search)) {
            $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('invoice_id', 'like', "%{$escapedSearch}%")
                  ->orWhere('transaction_id', 'like', "%{$escapedSearch}%")
                  ->orWhere('sender_name', 'like', "%{$escapedSearch}%")
                  ->orWhere('bank_account_name', 'like', "%{$escapedSearch}%");
            });
        }

        $transactions = $query->paginate(25)->appends($request->query());

        // Overview Metric Counts
        $pendingCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_PENDING_VERIFICATION,
            'pending',
            'under_review'
        ])->count();

        $verifiedCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->count();

        $verifiedTotal = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->sum('amount');

        $totalCount = MultiBankTransaction::count();

        return view('multibankqr::admin.transactions', [
            'transactions'  => $transactions,
            'pendingCount'  => $pendingCount,
            'verifiedCount' => $verifiedCount,
            'verifiedTotal' => $verifiedTotal,
            'totalCount'    => $totalCount,
            'currentStatus' => $status ?: 'all',
            'search'        => $search ?: '',
            'version'       => defined(MultiBankQR::class . '::VERSION') ? MultiBankQR::VERSION : '1.3.1',
        ]);
    }

    /**
     * API endpoint to fetch recent transactions with live metrics for async auto-refresh.
     */
    public function apiTransactions(Request $request)
    {
        $this->authorizeAdmin();

        $query = MultiBankTransaction::query()->orderBy('created_at', 'desc');

        $status = $request->query('status');
        if ($status === 'pending') {
            $query->whereIn('status', [
                MultiBankTransaction::STATUS_PENDING_VERIFICATION,
                'pending',
                'under_review'
            ]);
        } elseif ($status === 'verified') {
            $query->whereIn('status', [
                MultiBankTransaction::STATUS_VERIFIED,
                'approved',
                'paid'
            ]);
        } elseif ($status === 'declined') {
            $query->where('status', MultiBankTransaction::STATUS_DECLINED);
        }

        $search = $request->query('search');
        if (!empty($search)) {
            $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('invoice_id', 'like', "%{$escapedSearch}%")
                  ->orWhere('transaction_id', 'like', "%{$escapedSearch}%")
                  ->orWhere('sender_name', 'like', "%{$escapedSearch}%")
                  ->orWhere('bank_account_name', 'like', "%{$escapedSearch}%");
            });
        }

        $limit = (int) $request->query('limit', 50);
        if ($limit < 1 || $limit > 200) $limit = 50;

        $transactions = $query->take($limit)->get();

        $pendingCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_PENDING_VERIFICATION,
            'pending',
            'under_review'
        ])->count();

        $verifiedCount = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->count();

        $verifiedTotal = MultiBankTransaction::whereIn('status', [
            MultiBankTransaction::STATUS_VERIFIED,
            'approved',
            'paid'
        ])->sum('amount');

        $declinedCount = MultiBankTransaction::where('status', MultiBankTransaction::STATUS_DECLINED)->count();
        $totalCount = MultiBankTransaction::count();

        $invoiceMap = [];
        try {
            $invoiceClass = '\App\Models\Invoice';
            $invoiceIds = $transactions->pluck('invoice_id')->filter()->unique()->values()->all();
            if (class_exists($invoiceClass) && !empty($invoiceIds)) {
                foreach ($invoiceClass::whereIn('id', $invoiceIds)->get() as $inv) {
                    $invoiceMap[(int) $inv->id] = PaymentApprovalService::calculateInvoiceBreakdown($inv) + [
                        'status' => $inv->status ?? 'pending',
                    ];
                }
            }
        } catch (\Throwable $e) {}

        $items = $transactions->map(function ($t) use ($invoiceMap) {
            $inv = $invoiceMap[(int) $t->invoice_id] ?? null;
            return [
                'id'                => $t->id,
                'invoice_id'        => $t->invoice_id,
                'user_id'           => $t->user_id,
                'bank_account_name' => $t->bank_account_name ?: 'Standard',
                'amount'            => (float) $t->amount,
                'amount_formatted'  => number_format((float) $t->amount, 2),
                'submitted_amount'  => $t->submitted_amount !== null ? (float) $t->submitted_amount : (float) $t->amount,
                'invoice_total'     => $inv ? $inv['invoice_total'] : ($t->invoice_total !== null ? (float) $t->invoice_total : null),
                'invoice_remaining' => $inv ? $inv['remaining_due'] : null,
                'invoice_status'    => $inv ? $inv['status'] : null,
                'is_partial'        => $t->isPartial(),
                'currency'          => $t->currency,
                'transaction_id'    => $t->transaction_id,
                'sender_name'       => $t->sender_name ?: 'Customer',
                'sender_account'    => $t->sender_account ?: '',
                'proof_image'       => $t->proof_image,
                'proof_image_path'  => $t->proof_image_path,
                'proof_exists'      => $t->hasReceiptFile(),
                'proof_is_pdf'      => $t->proof_image ? str_ends_with(strtolower($t->proof_image), '.pdf') : false,
                'customer_notes'    => $t->customer_notes ?: '',
                'status'            => $t->status,
                'status_label'      => $t->getStatusLabel(),
                'is_verified'       => $t->isVerified(),
                'is_pending'        => $t->isPendingVerification(),
                'is_declined'       => $t->isDeclined(),
                'is_flagged'        => $t->isFlagged(),
                'admin_notes'       => $t->admin_notes ?: '',
                'decline_reason'    => $t->decline_reason ?: '',
                'reviewed_by'       => $t->reviewed_by,
                'reviewed_at'       => $t->reviewed_at ? $t->reviewed_at->format('M d, Y H:i') : null,
                'created_at'        => $t->created_at ? $t->created_at->format('M d, H:i') : 'Recently',
                'created_at_full'   => $t->created_at ? $t->created_at->format('M d, Y H:i:s') : 'Recently',
                'created_at_human'  => $t->created_at ? $t->created_at->diffForHumans() : '',
                'timestamp'         => $t->created_at ? $t->created_at->timestamp : 0,
            ];
        });

        return response()->json([
            'success'                => true,
            'transactions'           => $items,
            'pendingCount'           => $pendingCount,
            'verifiedCount'          => $verifiedCount,
            'verifiedTotal'          => (float) $verifiedTotal,
            'verifiedTotalFormatted' => number_format((float) $verifiedTotal, 2),
            'declinedCount'          => $declinedCount,
            'totalCount'             => $totalCount,
            'synced_at'              => now()->format('H:i:s'),
        ]);
    }

    /**
     * API endpoint to retrieve complete payment log details for a single transaction.
     */
    public function apiTransactionDetails(Request $request, $id)
    {
        $this->authorizeAdmin();

        $id = (int) $id;
        $t = MultiBankTransaction::findOrFail($id);

        $invoiceInfo = null;
        try {
            $invoiceClass = '\App\Models\Invoice';
            if (class_exists($invoiceClass)) {
                $inv = $invoiceClass::find($t->invoice_id);
                if ($inv) {
                    $invBreakdown = PaymentApprovalService::calculateInvoiceBreakdown($inv);
                    $invoiceInfo = [
                        'id'           => $inv->id,
                        'status'       => $inv->status,
                        'total'        => $invBreakdown['invoice_total'],
                        'remaining'    => $invBreakdown['remaining_due'],
                        'already_paid' => $invBreakdown['already_paid'],
                        'currency'     => $inv->currency_code ?? ($inv->currency ?? 'PKR'),
                        'user_name'    => $inv->user ? ($inv->user->name ?? 'Customer') : 'Customer',
                        'user_email'   => $inv->user ? ($inv->user->email ?? '') : '',
                    ];
                }
            }
        } catch (\Throwable $e) {}

        return response()->json([
            'success'     => true,
            'transaction' => [
                'id'                => $t->id,
                'invoice_id'        => $t->invoice_id,
                'user_id'           => $t->user_id,
                'bank_account_name' => $t->bank_account_name ?: 'Standard',
                'amount'            => (float) $t->amount,
                'amount_formatted'  => number_format((float) $t->amount, 2),
                'submitted_amount'  => $t->submitted_amount !== null ? (float) $t->submitted_amount : (float) $t->amount,
                'invoice_total'     => $invoiceInfo ? $invoiceInfo['total'] : ($t->invoice_total !== null ? (float) $t->invoice_total : null),
                'invoice_remaining' => $invoiceInfo ? $invoiceInfo['remaining'] : null,
                'is_partial'        => $t->isPartial(),
                'currency'          => $t->currency,
                'transaction_id'    => $t->transaction_id,
                'sender_name'       => $t->sender_name ?: 'Customer',
                'sender_account'    => $t->sender_account ?: '',
                'proof_image'       => $t->proof_image,
                'proof_image_path'  => $t->proof_image_path,
                'proof_exists'      => $t->hasReceiptFile(),
                'proof_is_pdf'      => $t->proof_image ? str_ends_with(strtolower($t->proof_image), '.pdf') : false,
                'customer_notes'    => $t->customer_notes ?: '',
                'status'            => $t->status,
                'status_label'      => $t->getStatusLabel(),
                'is_verified'       => $t->isVerified(),
                'is_pending'        => $t->isPendingVerification(),
                'is_declined'       => $t->isDeclined(),
                'is_flagged'        => $t->isFlagged(),
                'admin_notes'       => $t->admin_notes ?: '',
                'decline_reason'    => $t->decline_reason ?: '',
                'reviewed_by'       => $t->reviewed_by,
                'reviewed_at'       => $t->reviewed_at ? $t->reviewed_at->format('M d, Y H:i:s') : null,
                'created_at'        => $t->created_at ? $t->created_at->format('M d, Y H:i:s') : 'Recently',
                'created_at_human'  => $t->created_at ? $t->created_at->diffForHumans() : '',
            ],
            'invoice'     => $invoiceInfo,
        ]);
    }

    /**
     * Stream or download a customer payment receipt securely for authenticated admins.
     */
    public function viewReceipt(Request $request, $id)
    {
        $this->authorizeAdmin();

        $id = (int) $id;
        $transaction = MultiBankTransaction::findOrFail($id);

        if (empty($transaction->proof_image)) {
            abort(404, 'No receipt was uploaded for this transaction.');
        }

        if (preg_match('#^https?://#i', $transaction->proof_image) && filter_var($transaction->proof_image, FILTER_VALIDATE_URL)) {
            return redirect()->away($transaction->proof_image);
        }

        $filePath = $transaction->resolveReceiptFilePath();
        if (!$filePath || !is_file($filePath)) {
            abort(404, 'Receipt file does not exist on the server.');
        }

        $filename = basename($filePath);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'pdf'  => 'application/pdf',
        ];

        $mime = null;
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $filePath);
                if (is_string($detected) && in_array($detected, array_values($mimeMap), true)) {
                    $mime = $detected;
                }
                @finfo_close($finfo);
            }
        }
        if (!$mime) {
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        }

        if ($request->boolean('download')) {
            return response()->download($filePath, $filename, [
                'Content-Type'           => $mime,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file($filePath, [
            'Content-Type'            => $mime,
            'Content-Disposition'     => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'X-Content-Type-Options'  => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control'           => 'private, max-age=300',
        ]);
    }

    // =========================================================================
    // Dynamic Bank Accounts Management (Add, Edit, Remove, Toggle, Reorder)
    // =========================================================================

    /**
     * Render the Bank Accounts Management admin page.
     */
    public function indexAccounts(Request $request)
    {
        $this->authorizeAdmin();
        $accounts = MultiBankAccount::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();

        return view('multibankqr::admin.accounts', [
            'accounts' => $accounts,
            'version'  => defined(MultiBankQR::class . '::VERSION') ? MultiBankQR::VERSION : '1.2.0',
        ]);
    }

    /**
     * Validate and store an uploaded static QR image using server-side MIME inspection.
     */
    protected function handleQrImageUpload(Request $request): ?string
    {
        if (!$request->hasFile('qr_image_file')) {
            return null;
        }

        $file = $request->file('qr_image_file');
        if (!$file || !$file->isValid()) {
            return null;
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !is_file($realPath)) {
            return null;
        }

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
            'image/jpeg'  => 'jpg',
            'image/jpg'   => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png'   => 'png',
            'image/webp'  => 'webp',
            'image/gif'   => 'gif',
        ];

        if (!$realMime || !array_key_exists($realMime, $allowedMimes)) {
            return null;
        }

        if (@getimagesize($realPath) === false) {
            return null;
        }

        $uploadDir = public_path('storage/multibank_qrcodes');
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        // Harden upload directory against script execution
        $htaccessPath = $uploadDir . '/.htaccess';
        if (!file_exists($htaccessPath)) {
            @file_put_contents($htaccessPath, "<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|php8|phps|phar|sh|pl|cgi|asp|aspx|exe|js|html|htm)$\">\n    Order Deny,Allow\n    Deny from all\n</FilesMatch>\n");
        }

        $filename = 'qr_' . Str::random(32) . '.' . $allowedMimes[$realMime];
        $file->move($uploadDir, $filename);

        return '/storage/multibank_qrcodes/' . $filename;
    }

    /**
     * Sanitize QR image URL, rejecting unsafe schemes such as javascript: or HTML data URIs.
     */
    protected function sanitizeQrImageUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $url = trim($url);
        if (str_contains($url, '..')) {
            return null;
        }

        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
        }

        if (str_starts_with($url, '/') || str_starts_with($url, 'storage/')) {
            return $url;
        }

        return null;
    }

    /**
     * Store a newly created bank account in database.
     */
    public function storeAccount(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:100'],
            'badge'          => ['nullable', 'string', 'max:50'],
            'account_title'  => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:100'],
            'routing_code'   => ['nullable', 'string', 'max:100'],
            'currency'       => ['nullable', 'string', 'max:10'],
            'qr_payload'     => ['nullable', 'string', 'max:5000'],
            'qr_image_url'   => ['nullable', 'string', 'max:500'],
            'qr_image_file'  => ['nullable', 'file', 'max:5120'],
            'instructions'   => ['nullable', 'string', 'max:1000'],
            'is_active'      => ['nullable'],
            'sort_order'     => ['nullable', 'integer'],
        ]);

        // Handle uploaded static QR image file if provided
        $uploadedQr = $this->handleQrImageUpload($request);
        if ($uploadedQr) {
            $validated['qr_image_url'] = $uploadedQr;
        }

        $safeQrUrl = $this->sanitizeQrImageUrl($validated['qr_image_url'] ?? null);

        $account = MultiBankAccount::create([
            'name'           => strip_tags(trim($validated['name'])),
            'badge'          => !empty($validated['badge']) ? strip_tags(trim($validated['badge'])) : 'Active',
            'account_title'  => strip_tags(trim($validated['account_title'])),
            'account_number' => strip_tags(trim($validated['account_number'])),
            'routing_code'   => !empty($validated['routing_code']) ? strip_tags(trim($validated['routing_code'])) : null,
            'currency'       => !empty($validated['currency']) ? strtoupper(strip_tags(trim($validated['currency']))) : 'PKR',
            'qr_payload'     => !empty($validated['qr_payload']) ? trim($validated['qr_payload']) : null,
            'qr_image_url'   => $safeQrUrl,
            'instructions'   => !empty($validated['instructions']) ? strip_tags(trim($validated['instructions'])) : null,
            'is_active'      => $request->has('is_active') ? (bool) $request->is_active : true,
            'sort_order'     => (int) ($validated['sort_order'] ?? 0),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Account '{$account->name}' added successfully!",
                'account' => $account,
            ]);
        }

        return redirect()->back()->with('success', "Account '{$account->name}' added successfully!");
    }

    /**
     * Update an existing bank account.
     */
    public function updateAccount(Request $request, $id)
    {
        $this->authorizeAdmin();
        $id = (int) $id;
        $account = MultiBankAccount::findOrFail($id);

        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:100'],
            'badge'          => ['nullable', 'string', 'max:50'],
            'account_title'  => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:100'],
            'routing_code'   => ['nullable', 'string', 'max:100'],
            'currency'       => ['nullable', 'string', 'max:10'],
            'qr_payload'     => ['nullable', 'string', 'max:5000'],
            'qr_image_url'   => ['nullable', 'string', 'max:500'],
            'qr_image_file'  => ['nullable', 'file', 'max:5120'],
            'instructions'   => ['nullable', 'string', 'max:1000'],
            'is_active'      => ['nullable'],
            'sort_order'     => ['nullable', 'integer'],
        ]);

        $uploadedQr = $this->handleQrImageUpload($request);
        if ($uploadedQr) {
            $validated['qr_image_url'] = $uploadedQr;
        }

        $safeQrUrl = !empty($validated['qr_image_url'])
            ? $this->sanitizeQrImageUrl($validated['qr_image_url'])
            : ($request->has('qr_image_url') && !$request->hasFile('qr_image_file') ? null : $account->qr_image_url);

        $account->update([
            'name'           => strip_tags(trim($validated['name'])),
            'badge'          => !empty($validated['badge']) ? strip_tags(trim($validated['badge'])) : $account->badge,
            'account_title'  => strip_tags(trim($validated['account_title'])),
            'account_number' => strip_tags(trim($validated['account_number'])),
            'routing_code'   => !empty($validated['routing_code']) ? strip_tags(trim($validated['routing_code'])) : null,
            'currency'       => !empty($validated['currency']) ? strtoupper(strip_tags(trim($validated['currency']))) : 'PKR',
            'qr_payload'     => !empty($validated['qr_payload']) ? trim($validated['qr_payload']) : null,
            'qr_image_url'   => $safeQrUrl,
            'instructions'   => !empty($validated['instructions']) ? strip_tags(trim($validated['instructions'])) : null,
            'is_active'      => $request->has('is_active') ? (bool) $request->is_active : $account->is_active,
            'sort_order'     => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $account->sort_order,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Account '{$account->name}' updated successfully!",
                'account' => $account,
            ]);
        }

        return redirect()->back()->with('success', "Account '{$account->name}' updated successfully!");
    }

    /**
     * Remove / Delete a bank account.
     */
    public function deleteAccount(Request $request, $id)
    {
        $this->authorizeAdmin();
        $id = (int) $id;
        $account = MultiBankAccount::findOrFail($id);
        $name = $account->name;
        $account->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Account '{$name}' removed successfully!",
            ]);
        }

        return redirect()->back()->with('success', "Account '{$name}' removed successfully!");
    }

    /**
     * Toggle active/inactive state of an account on the fly.
     */
    public function toggleAccount(Request $request, $id)
    {
        $this->authorizeAdmin();
        $id = (int) $id;
        $account = MultiBankAccount::findOrFail($id);
        $account->is_active = !$account->is_active;
        $account->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success'   => true,
                'is_active' => $account->is_active,
                'message'   => "Account '{$account->name}' is now " . ($account->is_active ? 'Active' : 'Disabled') . '.',
            ]);
        }

        return redirect()->back()->with('success', "Account '{$account->name}' status updated.");
    }

    /**
     * Import configured accounts from Gateway Settings into the database table.
     */
    public function importFromConfig(Request $request)
    {
        $this->authorizeAdmin();
        $imported = 0;

        $gateway = class_exists(\App\Models\Gateway::class) ? \App\Models\Gateway::where('id', 'MultiBankQR')->first() : null;
        $config = $gateway->data ?? [];

        for ($i = 1; $i <= 4; $i++) {
            $prefix = "acc{$i}_";
            $enabled = $config[$prefix . 'enabled'] ?? null;
            $name = $config[$prefix . 'name'] ?? null;
            $number = $config[$prefix . 'number'] ?? null;

            if ($enabled && !empty($name) && !empty($number)) {
                $exists = MultiBankAccount::where('account_number', $number)->exists();
                if (!$exists) {
                    MultiBankAccount::create([
                        'name'           => strip_tags(trim($name)),
                        'badge'          => strip_tags(trim($config[$prefix . 'badge'] ?? 'Direct')),
                        'account_title'  => strip_tags(trim($config[$prefix . 'title'] ?? 'Merchant')),
                        'account_number' => strip_tags(trim($number)),
                        'routing_code'   => strip_tags(trim($config[$prefix . 'routing'] ?? '')) ?: null,
                        'qr_image_url'   => $this->sanitizeQrImageUrl($config[$prefix . 'qr_image'] ?? null),
                        'qr_payload'     => trim($config[$prefix . 'qr_payload'] ?? '') ?: null,
                        'instructions'   => strip_tags(trim($config[$prefix . 'instructions'] ?? '')) ?: null,
                        'currency'       => strtoupper(trim($config[$prefix . 'currency'] ?? 'PKR')),
                        'is_active'      => true,
                        'sort_order'     => $i,
                    ]);
                    $imported++;
                }
            }
        }

        $msg = $imported > 0
            ? "Successfully imported {$imported} accounts into the database!"
            : "No new accounts found in gateway settings to import (or already imported).";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'imported' => $imported]);
        }

        return redirect()->back()->with('success', $msg);
    }

    // =========================================================================
    // GitHub Updates (Check & Apply In-Place)
    // =========================================================================

    /**
     * Render the GitHub Updates management admin page.
     */
    public function indexUpdates(Request $request)
    {
        $this->authorizeAdmin();
        $updateInfo = GithubUpdateService::checkForUpdates();

        return view('multibankqr::admin.updates', [
            'updateInfo' => $updateInfo,
            'version'    => defined(MultiBankQR::class . '::VERSION') ? MultiBankQR::VERSION : '1.2.0',
        ]);
    }

    /**
     * AJAX endpoint: Check GitHub for releases and commits.
     */
    public function checkUpdates(Request $request)
    {
        $this->authorizeAdmin();
        $info = GithubUpdateService::checkForUpdates();

        return response()->json($info);
    }

    /**
     * POST endpoint: Apply GitHub update in-place.
     */
    public function applyUpdate(Request $request)
    {
        $this->authorizeAdmin();
        $result = GithubUpdateService::applyUpdateInPlace();

        return response()->json($result);
    }
}
