<?php

namespace Paymenter\Extensions\Gateways\MultiBankQR\Models;

use Illuminate\Database\Eloquent\Model;

class MultiBankTransaction extends Model
{
    protected $table = 'multibank_transactions';

    // Status lifecycle: Pending Payment -> Pending Verification -> Verified
    public const STATUS_PENDING_PAYMENT      = 'pending_payment';
    public const STATUS_PENDING_VERIFICATION = 'pending_verification';
    public const STATUS_VERIFIED             = 'verified';
    public const STATUS_DECLINED             = 'declined';
    public const STATUS_FLAGGED              = 'flagged';

    // Backward-compatibility aliases
    public const STATUS_PENDING  = 'pending_verification';
    public const STATUS_APPROVED = 'verified';

    protected $fillable = [
        'invoice_id',
        'user_id',
        'bank_account_name',
        'amount',
        'submitted_amount',
        'invoice_total',
        'currency',
        'is_partial',
        'transaction_id',
        'sender_name',
        'sender_account',
        'proof_image',
        'customer_notes',
        'status',
        'admin_notes',
        'decline_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'amount'           => 'decimal:2',
        'submitted_amount' => 'decimal:2',
        'invoice_total'    => 'decimal:2',
        'is_partial'       => 'boolean',
        'reviewed_at'      => 'datetime',
    ];

    protected $appends = [
        'proof_image_path',
    ];

    /**
     * Get authenticated admin URL or sanitized path for proof receipt file.
     */
    public function getProofImagePathAttribute(): ?string
    {
        if (empty($this->proof_image)) {
            return null;
        }

        if (preg_match('#^https?://#i', $this->proof_image)) {
            return $this->proof_image;
        }

        if (!empty($this->id) && function_exists('url')) {
            try {
                return url('/extensions/multibankqr/admin/transactions/' . (int) $this->id . '/receipt');
            } catch (\Throwable $e) {
                // Fall back to path formatting outside HTTP request context
            }
        }

        $clean = ltrim($this->proof_image, '/');
        if (!str_starts_with($clean, 'storage/')) {
            $clean = 'storage/' . $clean;
        }

        return '/' . $clean;
    }

    /**
     * Candidate server directories where uploaded payment receipts may be stored.
     *
     * @return array<int, string>
     */
    public static function getReceiptStorageDirectories(): array
    {
        $dirs = [];

        if (function_exists('storage_path')) {
            try {
                $dirs[] = storage_path('app/public/multibank_proofs');
                $dirs[] = storage_path('app/multibank_proofs');
            } catch (\Throwable $e) {}
        }

        if (class_exists(\Illuminate\Support\Facades\Storage::class)) {
            try {
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                if (method_exists($disk, 'path')) {
                    $dirs[] = $disk->path('multibank_proofs');
                }
            } catch (\Throwable $e) {}
        }

        $dirs[] = dirname(__DIR__) . '/storage/multibank_proofs';

        if (function_exists('public_path')) {
            try {
                $dirs[] = public_path('storage/multibank_proofs');
                $dirs[] = public_path('multibank_proofs');
            } catch (\Throwable $e) {}
        }

        return array_values(array_unique(array_filter($dirs)));
    }

    /**
     * Resolve the absolute filesystem path of the uploaded receipt if it exists on disk.
     */
    public function resolveReceiptFilePath(): ?string
    {
        if (empty($this->proof_image) || preg_match('#^https?://#i', $this->proof_image)) {
            return null;
        }

        $normalized = str_replace('\\', '/', ltrim($this->proof_image, '/'));
        if (str_contains($normalized, '..')) {
            return null;
        }

        $filename = basename($normalized);
        if (empty($filename) || $filename === '.' || $filename === '..') {
            return null;
        }

        $relNoStorage = preg_replace('#^storage/#', '', $normalized);
        $candidates = [];

        if (class_exists(\Illuminate\Support\Facades\Storage::class)) {
            try {
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                if (method_exists($disk, 'path')) {
                    $candidates[] = $disk->path($relNoStorage);
                }
            } catch (\Throwable $e) {}
        }

        if (function_exists('storage_path')) {
            try {
                $candidates[] = storage_path('app/public/' . $relNoStorage);
                $candidates[] = storage_path('app/' . $relNoStorage);
            } catch (\Throwable $e) {}
        }

        if (function_exists('public_path')) {
            try {
                $candidates[] = public_path($normalized);
                $candidates[] = public_path('storage/' . $relNoStorage);
            } catch (\Throwable $e) {}
        }

        foreach (self::getReceiptStorageDirectories() as $dir) {
            $candidates[] = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        }

        foreach (array_unique($candidates) as $candidate) {
            if (!empty($candidate) && is_file($candidate) && is_readable($candidate)) {
                $real = realpath($candidate);
                if ($real !== false && is_file($real)) {
                    return $real;
                }
            }
        }

        return null;
    }

    /**
     * Check whether the receipt file currently exists on disk.
     */
    public function hasReceiptFile(): bool
    {
        if (empty($this->proof_image)) {
            return false;
        }

        if (preg_match('#^https?://#i', $this->proof_image)) {
            return true;
        }

        return $this->resolveReceiptFilePath() !== null;
    }

    public function isPendingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }

    public function isPendingVerification(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_VERIFICATION, 'pending', 'under_review']);
    }

    public function isPending(): bool
    {
        return $this->isPendingVerification();
    }

    public function isVerified(): bool
    {
        return in_array($this->status, [self::STATUS_VERIFIED, 'approved', 'paid']);
    }

    public function isApproved(): bool
    {
        return $this->isVerified();
    }

    public function isDeclined(): bool
    {
        return $this->status === self::STATUS_DECLINED;
    }

    public function isFlagged(): bool
    {
        return $this->status === self::STATUS_FLAGGED;
    }

    public function isPartial(): bool
    {
        return (bool) ($this->is_partial ?? false);
    }

    /**
     * Total verified amount recorded in MultiBankQR for a given invoice.
     */
    public static function getVerifiedAmountForInvoice(int $invoiceId): float
    {
        try {
            return (float) static::where('invoice_id', $invoiceId)
                ->whereIn('status', [self::STATUS_VERIFIED, 'approved', 'paid'])
                ->sum('amount');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Total amount currently awaiting verification for a given invoice.
     */
    public static function getPendingAmountForInvoice(int $invoiceId): float
    {
        try {
            return (float) static::where('invoice_id', $invoiceId)
                ->whereIn('status', [self::STATUS_PENDING_VERIFICATION, 'pending', 'under_review'])
                ->sum('amount');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Exact lifecycle status label.
     */
    public function getStatusLabel(): string
    {
        if ($this->isVerified() && $this->isPartial()) {
            return 'Verified (Partial)';
        }

        return match ($this->status) {
            self::STATUS_PENDING_PAYMENT      => 'Pending Payment',
            self::STATUS_PENDING_VERIFICATION => 'Pending Verification',
            'pending'                         => 'Pending Verification',
            self::STATUS_VERIFIED             => 'Verified',
            'approved'                        => 'Verified',
            self::STATUS_DECLINED             => 'Payment Declined',
            self::STATUS_FLAGGED              => 'Action Required / Under Review',
            default                           => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    /**
     * Status badge Tailwind CSS classes.
     */
    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_PAYMENT      => 'bg-slate-100 text-slate-800 border-slate-300 dark:bg-slate-800 dark:text-slate-200',
            self::STATUS_PENDING_VERIFICATION => 'bg-amber-100 text-amber-800 border-amber-300 dark:bg-amber-900/40 dark:text-amber-300',
            'pending'                         => 'bg-amber-100 text-amber-800 border-amber-300 dark:bg-amber-900/40 dark:text-amber-300',
            self::STATUS_VERIFIED             => 'bg-emerald-100 text-emerald-800 border-emerald-300 dark:bg-emerald-900/40 dark:text-emerald-300',
            'approved'                        => 'bg-emerald-100 text-emerald-800 border-emerald-300 dark:bg-emerald-900/40 dark:text-emerald-300',
            self::STATUS_DECLINED             => 'bg-rose-100 text-rose-800 border-rose-300 dark:bg-rose-900/40 dark:text-rose-300',
            self::STATUS_FLAGGED              => 'bg-sky-100 text-sky-800 border-sky-300 dark:bg-sky-900/40 dark:text-sky-300',
            default                           => 'bg-gray-100 text-gray-800 border-gray-300',
        };
    }

    /**
     * Relationship to Paymenter Invoice model if available.
     */
    public function invoice()
    {
        $invoiceModel = '\App\Models\Invoice';
        if (class_exists($invoiceModel)) {
            return $this->belongsTo($invoiceModel, 'invoice_id');
        }

        return null;
    }

    /**
     * Relationship to User model if available.
     */
    public function user()
    {
        $userModel = '\App\Models\User';
        if (class_exists($userModel)) {
            return $this->belongsTo($userModel, 'user_id');
        }

        return null;
    }
}
