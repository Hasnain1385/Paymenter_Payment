<?php

namespace Paymenter\Extensions\Gateways\MultiBankQR\Services;

use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankTransaction;
use Illuminate\Support\Facades\Log;

class PaymentApprovalService
{
    /**
     * Resolve the remaining unpaid balance of a Paymenter Invoice (accounting for partial payments & downgrades).
     */
    public static function resolveInvoiceRemaining($invoice): ?float
    {
        if (!$invoice || !is_object($invoice)) {
            return null;
        }

        if (isset($invoice->remaining) && is_numeric($invoice->remaining)) {
            return max(0.0, round((float) $invoice->remaining, 2));
        }

        if (isset($invoice->total) && is_numeric($invoice->total)) {
            return max(0.0, round((float) $invoice->total, 2));
        }

        return null;
    }

    /**
     * Compute a consistent invoice total / paid / remaining breakdown for checkout and status checks.
     *
     * @return array{invoice_total: float, remaining_due: float, already_paid: float, is_paid: bool}
     */
    public static function calculateInvoiceBreakdown($invoice, ?float $fallbackTotal = null): array
    {
        $status = $invoice && isset($invoice->status) ? strtolower((string) $invoice->status) : '';
        $isStatusPaid = in_array($status, ['paid', 'completed', 'active'], true);

        $invoiceTotal = ($invoice && isset($invoice->total) && is_numeric($invoice->total))
            ? max(0.0, round((float) $invoice->total, 2))
            : max(0.0, round((float) ($fallbackTotal ?? 0), 2));

        $liveRemaining = self::resolveInvoiceRemaining($invoice);
        if ($liveRemaining !== null) {
            $remainingDue = $liveRemaining;
        } elseif ($fallbackTotal !== null) {
            $remainingDue = max(0.0, round((float) $fallbackTotal, 2));
        } else {
            $remainingDue = $invoiceTotal;
        }

        if ($isStatusPaid) {
            $remainingDue = 0.0;
        }

        $alreadyPaid = max(0.0, round($invoiceTotal - $remainingDue, 2));
        $isPaid = $isStatusPaid || ($remainingDue <= 0.0001 && $invoiceTotal > 0);

        return [
            'invoice_total' => $invoiceTotal,
            'remaining_due' => $remainingDue,
            'already_paid'  => $alreadyPaid,
            'is_paid'       => $isPaid,
        ];
    }

    /**
     * Manually verify and approve a transaction (full, partial, or post-downgrade).
     * Records the exact verified amount against the Paymenter invoice without marking
     * the invoice fully PAID if a remaining balance still exists.
     *
     * @param MultiBankTransaction $transaction
     * @param int|null $adminId
     * @param float|null $approvedAmount Optional override when admin confirms a partial or adjusted amount
     * @param string|null $adminNote Optional audit note
     * @return bool
     */
    public static function approve(
        MultiBankTransaction $transaction,
        ?int $adminId = null,
        ?float $approvedAmount = null,
        ?string $adminNote = null
    ): bool {
        if ($transaction->isVerified()) {
            Log::warning("[MultiBankQR] Transaction #{$transaction->id} for Invoice #{$transaction->invoice_id} is already verified.");
            return false;
        }

        $originalAmount = (float) ($transaction->amount ?? 0);
        if ($originalAmount <= 0) {
            try {
                $invoiceClass = '\App\Models\Invoice';
                $inv = class_exists($invoiceClass) ? $invoiceClass::find($transaction->invoice_id) : null;
                $invRem = self::resolveInvoiceRemaining($inv);
                if ($invRem !== null && $invRem > 0) {
                    $originalAmount = $invRem;
                }
            } catch (\Throwable $e) {}
        }

        if ($transaction->submitted_amount === null && $originalAmount > 0) {
            $transaction->submitted_amount = round($originalAmount, 2);
        }

        if ($approvedAmount !== null) {
            $approvedAmount = round((float) $approvedAmount, 2);
            if ($approvedAmount <= 0) {
                return false;
            }
            $transaction->amount = $approvedAmount;
        } else {
            $approvedAmount = round($originalAmount, 2);
            if ($approvedAmount > 0 && (float) ($transaction->amount ?? 0) <= 0) {
                $transaction->amount = $approvedAmount;
            }
        }

        if ($approvedAmount <= 0) {
            return false;
        }

        $invoiceId = $transaction->invoice_id;
        $currency = $transaction->currency ?: 'PKR';
        $notes = [];
        if (!empty($adminNote)) {
            $notes[] = trim($adminNote);
        } elseif (!empty($transaction->admin_notes)) {
            $notes[] = trim($transaction->admin_notes);
        }

        try {
            $invoiceClass = '\App\Models\Invoice';
            $invoice = class_exists($invoiceClass) ? $invoiceClass::find($invoiceId) : null;

            $invoiceRemaining = self::resolveInvoiceRemaining($invoice);
            $invoiceTotal = ($invoice && isset($invoice->total) && is_numeric($invoice->total))
                ? round((float) $invoice->total, 2)
                : ($transaction->invoice_total !== null ? (float) $transaction->invoice_total : null);

            if ($invoiceTotal !== null && $transaction->invoice_total === null) {
                $transaction->invoice_total = $invoiceTotal;
            }

            $amountForInvoice = $approvedAmount;
            $excessAmount = 0.0;
            $isPartial = false;

            if ($invoiceRemaining !== null) {
                if ($invoiceRemaining <= 0.0001) {
                    // Invoice already settled (e.g. due to server downgrade or prior payment)
                    $amountForInvoice = 0.0;
                    $excessAmount = $approvedAmount;
                    $notes[] = "Invoice #{$invoiceId} already had 0.00 remaining (server downgrade or prior settlement). Full {$currency} " . number_format($excessAmount, 2) . " recorded as excess.";
                } elseif ($approvedAmount > ($invoiceRemaining + 0.01)) {
                    // Overpayment after downgrade or partial credit: apply only up to remaining due
                    $amountForInvoice = $invoiceRemaining;
                    $excessAmount = round($approvedAmount - $invoiceRemaining, 2);
                    $notes[] = "Applied {$currency} " . number_format($amountForInvoice, 2) . " to Invoice #{$invoiceId}; excess {$currency} " . number_format($excessAmount, 2) . " (downgrade / credit adjustment).";
                } elseif ($approvedAmount < ($invoiceRemaining - 0.01)) {
                    // Partial payment: leaves remaining balance open for next payment
                    $isPartial = true;
                    $newRemaining = round($invoiceRemaining - $amountForInvoice, 2);
                    $notes[] = "Partial payment of {$currency} " . number_format($amountForInvoice, 2) . " verified. Remaining balance: {$currency} " . number_format($newRemaining, 2) . ".";
                }
            } elseif ($invoiceTotal !== null && $approvedAmount < ($invoiceTotal - 0.01)) {
                $isPartial = true;
            }

            if ($invoice && $amountForInvoice > 0) {
                // Attempt 1: Paymenter ExtensionHelper::addPayment with Succeeded status (natively supports partial payments)
                if (class_exists(\App\Helpers\ExtensionHelper::class) && method_exists(\App\Helpers\ExtensionHelper::class, 'addPayment')) {
                    $statusEnum = class_exists(\App\Enums\InvoiceTransactionStatus::class)
                        ? \App\Enums\InvoiceTransactionStatus::Succeeded
                        : 'succeeded';

                    \App\Helpers\ExtensionHelper::addPayment(
                        $invoice,
                        'MultiBankQR',
                        $amountForInvoice,
                        fee: null,
                        transactionId: $transaction->transaction_id,
                        status: $statusEnum
                    );
                    Log::info("[MultiBankQR] Recorded {$currency} {$amountForInvoice} on Invoice #{$invoiceId} via ExtensionHelper::addPayment" . ($isPartial ? ' (partial)' : ''));
                } elseif (!$isPartial && class_exists(\App\Helpers\ExtensionHelper::class) && method_exists(\App\Helpers\ExtensionHelper::class, 'paymentDone')) {
                    // Attempt 2: Paymenter ExtensionHelper::paymentDone (only when full remaining is settled)
                    \App\Helpers\ExtensionHelper::paymentDone($invoiceId);
                    Log::info("[MultiBankQR] Invoice #{$invoiceId} marked paid via ExtensionHelper::paymentDone");
                } elseif (!$isPartial) {
                    // Attempt 3: Direct Eloquent Invoice update & event dispatch (only when full remaining is settled)
                    $invoice->status = 'paid';
                    if (isset($invoice->paid_at)) {
                        $invoice->paid_at = now();
                    }
                    $invoice->save();

                    if (class_exists(\App\Helpers\ExtensionHelper::class) && method_exists(\App\Helpers\ExtensionHelper::class, 'processOrder')) {
                        \App\Helpers\ExtensionHelper::processOrder($invoice);
                    }

                    if (class_exists(\App\Events\Invoice\Paid::class)) {
                        event(new \App\Events\Invoice\Paid($invoice));
                    } elseif (class_exists(\App\Events\Invoice\Updated::class)) {
                        event(new \App\Events\Invoice\Updated($invoice));
                    }

                    Log::info("[MultiBankQR] Invoice #{$invoiceId} status updated to paid directly.");
                } else {
                    Log::warning("[MultiBankQR] Partial payment of {$amountForInvoice} approved on Invoice #{$invoiceId}, but ExtensionHelper::addPayment is unavailable to reduce invoice remaining.");
                }
            }

            $transaction->status = MultiBankTransaction::STATUS_VERIFIED;
            $transaction->is_partial = $isPartial;
            $transaction->admin_notes = !empty($notes) ? implode(' | ', array_unique($notes)) : null;
            $transaction->decline_reason = null;
            $transaction->reviewed_by = $adminId;
            $transaction->reviewed_at = now();
            $transaction->save();

            return true;
        } catch (\Throwable $e) {
            Log::error("[MultiBankQR] Failed to approve invoice #{$invoiceId}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Decline the transaction with an optional reason.
     */
    public static function decline(MultiBankTransaction $transaction, ?string $reason = null, ?int $adminId = null): bool
    {
        $transaction->status = MultiBankTransaction::STATUS_DECLINED;
        $transaction->decline_reason = $reason ?: 'Transaction details could not be verified.';
        $transaction->reviewed_by = $adminId;
        $transaction->reviewed_at = now();
        $transaction->save();

        Log::info("[MultiBankQR] Transaction #{$transaction->id} for Invoice #{$transaction->invoice_id} declined. Reason: {$reason}");

        return true;
    }

    /**
     * Flag transaction with a custom admin note (Action Required / Under Review).
     */
    public static function flag(MultiBankTransaction $transaction, string $note, ?int $adminId = null): bool
    {
        $transaction->status = MultiBankTransaction::STATUS_FLAGGED;
        $transaction->admin_notes = $note;
        $transaction->reviewed_by = $adminId;
        $transaction->reviewed_at = now();
        $transaction->save();

        Log::info("[MultiBankQR] Transaction #{$transaction->id} for Invoice #{$transaction->invoice_id} flagged: {$note}");

        return true;
    }
}
