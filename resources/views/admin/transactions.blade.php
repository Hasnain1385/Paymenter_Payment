<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-900 text-slate-100">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History & Verification - PakBank QR</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="min-h-full p-4 sm:p-8 bg-slate-950 font-sans antialiased text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">

        <!-- Top Header & Navigation -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-slate-800">
            <div class="flex items-center gap-3">
                <img src="https://raw.githubusercontent.com/Hasnain1385/Paymenter_Payment/main/logo.png" alt="PakBank" class="w-10 h-10 rounded-xl shadow-md shrink-0">
                <div>
                    <h1 class="text-xl font-bold text-white">Payment History & Verification</h1>
                    <p class="text-xs text-slate-400">Review customer payment proofs, approve or decline transactions with 1 click, and track revenue</p>
                </div>
            </div>

            <!-- Navigation & Live Controls Bar -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Auto-Update Toggle Rule -->
                <label class="inline-flex items-center gap-2 cursor-pointer bg-slate-900 px-3 py-2 rounded-lg border border-slate-800 text-xs hover:border-slate-700 transition" title="Automatically poll for new customer payments and paid invoices">
                    <input type="checkbox" id="trx_auto_refresh_toggle" checked onchange="toggleTrxAutoUpdate(this.checked)" class="w-3.5 h-3.5 text-emerald-600 rounded bg-slate-950 border-slate-700 focus:ring-0">
                    <span class="flex items-center gap-1.5 font-medium text-slate-300">
                        <span id="trx_live_indicator" class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span id="trx_auto_label">Auto-Update (10s)</span>
                    </span>
                </label>

                <!-- Refresh Logs Button -->
                <button type="button" onclick="refreshTrxLogs(true)" id="trx_refresh_btn" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg shadow transition" title="Refresh payment verification logs">
                    <svg id="trx_refresh_icon" class="w-3.5 h-3.5 text-white transition-transform duration-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Refresh Logs</span>
                </button>

                <a href="{{ route('multibankqr.admin.accounts') }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 rounded-lg transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span>Bank Accounts</span>
                </a>

                <a href="{{ route('multibankqr.admin.updates') }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 rounded-lg transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>GitHub Updates</span>
                </a>

                <a href="{{ url('/admin/extensions') }}" class="inline-flex items-center gap-1 px-3 py-2 text-xs font-medium bg-slate-800/80 hover:bg-slate-700 text-slate-300 rounded-lg border border-slate-700/70 transition">
                    <span>Back to Extensions</span>
                </a>
            </div>
        </div>

        <!-- Alert Notification Box -->
        <div id="statusAlert" class="hidden p-4 rounded-xl text-sm font-medium transition-all duration-300"></div>

        <!-- Metrics Overview Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Pending Verification Card -->
            <div id="card_pending" class="bg-slate-900 border {{ $pendingCount > 0 ? 'border-amber-500/50 bg-amber-950/20' : 'border-slate-800' }} rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold block">Pending Approval</span>
                    <p id="metric_pending_count" class="text-2xl font-black {{ $pendingCount > 0 ? 'text-amber-400 animate-pulse' : 'text-slate-300' }} mt-1">
                        {{ $pendingCount }}
                    </p>
                </div>
                <div class="p-3 {{ $pendingCount > 0 ? 'bg-amber-500/20 text-amber-400' : 'bg-slate-800 text-slate-400' }} rounded-lg">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>

            <!-- Total Verified Revenue -->
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold block">Verified Volume</span>
                    <p id="metric_verified_total" class="text-2xl font-black text-emerald-400 mt-1">
                        PKR {{ number_format((float) $verifiedTotal, 2) }}
                    </p>
                </div>
                <div class="p-3 bg-emerald-950/60 text-emerald-400 rounded-lg">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>

            <!-- Total Approved Orders -->
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold block">Verified Orders</span>
                    <p id="metric_verified_count" class="text-2xl font-black text-white mt-1">{{ $verifiedCount }}</p>
                </div>
                <div class="p-3 bg-slate-800 text-slate-400 rounded-lg">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                </div>
            </div>

            <!-- Total Submissions -->
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                <div>
                    <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold block">Total Submissions</span>
                    <p id="metric_total_count" class="text-2xl font-black text-indigo-400 mt-1">{{ $totalCount }}</p>
                </div>
                <div class="p-3 bg-indigo-950/60 text-indigo-400 rounded-lg">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
            </div>
        </div>

        <!-- Filter Tabs & Search Bar -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Filter Tabs -->
            <div class="flex items-center gap-1.5 overflow-x-auto text-xs font-semibold">
                <a href="{{ route('multibankqr.admin.transactions') }}"
                   class="px-3 py-1.5 rounded-lg transition {{ $currentStatus === 'all' ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                    All Submissions ({{ $totalCount }})
                </a>
                <a href="{{ route('multibankqr.admin.transactions', ['status' => 'pending']) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition {{ $currentStatus === 'pending' ? 'bg-amber-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                    <span>Pending Verification</span>
                    @if($pendingCount > 0)
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-amber-950 text-amber-200 border border-amber-700">{{ $pendingCount }}</span>
                    @endif
                </a>
                <a href="{{ route('multibankqr.admin.transactions', ['status' => 'verified']) }}"
                   class="px-3 py-1.5 rounded-lg transition {{ $currentStatus === 'verified' ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                    Verified ({{ $verifiedCount }})
                </a>
                <a href="{{ route('multibankqr.admin.transactions', ['status' => 'declined']) }}"
                   class="px-3 py-1.5 rounded-lg transition {{ $currentStatus === 'declined' ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                    Declined
                </a>
            </div>

            <!-- Search Form -->
            <form action="{{ route('multibankqr.admin.transactions') }}" method="GET" class="flex items-center gap-2">
                @if($currentStatus !== 'all')
                    <input type="hidden" name="status" value="{{ $currentStatus }}">
                @endif
                <div class="relative w-full md:w-64">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Search Invoice, TRX, Sender..."
                           class="w-full bg-slate-950 border border-slate-800 rounded-lg pl-8 pr-3 py-1.5 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-emerald-500">
                    <svg class="w-3.5 h-3.5 text-slate-500 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <button type="submit" class="px-3 py-1.5 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-lg border border-slate-700 transition">
                    Filter
                </button>
            </form>
        </div>

        <!-- Transactions Table -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            @if(count($transactions) === 0)
                <div class="p-12 text-center space-y-3">
                    <div class="mx-auto w-12 h-12 rounded-full bg-slate-800 flex items-center justify-center text-slate-500">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </div>
                    <h3 class="text-sm font-bold text-white">No Payment Records Found</h3>
                    <p class="text-xs text-slate-400">There are no payment submissions matching your current filter criteria.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-950/60 text-slate-400 uppercase text-[10px] font-bold border-b border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Invoice</th>
                                <th class="px-4 py-3">Transaction ID (TRX)</th>
                                <th class="px-4 py-3">Sender Details</th>
                                <th class="px-4 py-3">Amount</th>
                                <th class="px-4 py-3">Receipt Proof</th>
                                <th class="px-4 py-3">Submitted At</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="trx_tbody" class="divide-y divide-slate-800/80">
                            @foreach($transactions as $t)
                                <tr id="row-{{ $t->id }}" class="hover:bg-slate-800/40 transition">
                                    <!-- Invoice # -->
                                    <td class="px-4 py-3.5 font-bold text-white whitespace-nowrap">
                                        <a href="{{ url('/admin/invoices/' . $t->invoice_id) }}" target="_blank" class="text-indigo-400 hover:underline flex items-center gap-1" title="Open Invoice in Admin">
                                            <span>#{{ $t->invoice_id }}</span>
                                            <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                        </a>
                                    </td>

                                    <!-- Transaction ID with Copy -->
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="flex items-center gap-1.5 font-mono">
                                            <span id="trx-{{ $t->id }}" class="font-bold text-emerald-400 select-all">{{ $t->transaction_id }}</span>
                                            <button onclick="copyTrx('trx-{{ $t->id }}', this)" class="text-slate-500 hover:text-white" title="Copy TRX">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            </button>
                                        </div>
                                    </td>

                                    <!-- Sender Details -->
                                    <td class="px-4 py-3.5">
                                        <div class="font-semibold text-slate-200">{{ $t->sender_name }}</div>
                                        @if($t->sender_account)
                                            <div class="text-[11px] text-slate-400 font-mono">{{ $t->sender_account }}</div>
                                        @endif
                                    </td>

                                    <!-- Amount -->
                                    <td class="px-4 py-3.5 font-bold text-white whitespace-nowrap">
                                        <div>
                                            <span class="text-slate-400 text-[11px] mr-0.5">{{ $t->currency }}</span>
                                            {{ number_format((float) $t->amount, 2) }}
                                            @if($t->isPartial())
                                                <span class="ml-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-indigo-950 text-indigo-300 border border-indigo-800">Partial</span>
                                            @endif
                                        </div>
                                        @if($t->invoice_total !== null && (float) $t->invoice_total > (float) $t->amount + 0.01)
                                            <div class="text-[10px] text-slate-400 font-normal">of {{ $t->currency }} {{ number_format((float) $t->invoice_total, 2) }}</div>
                                        @endif
                                    </td>

                                    <!-- Receipt Proof Image Modal Trigger -->
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        @if(!empty($t->proof_image_path))
                                            @php $isPdf = str_ends_with(strtolower($t->proof_image ?? ''), '.pdf'); @endphp
                                            <button type="button" onclick='openReceiptModal(@json($t->proof_image_path), @json("Invoice #{$t->invoice_id} - TRX: {$t->transaction_id}"), {{ $isPdf ? "true" : "false" }})'
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-800 hover:bg-slate-700 text-indigo-300 border border-slate-700 transition" title="Inspect Receipt">
                                                <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                <span>View Receipt</span>
                                            </button>
                                        @else
                                            <span class="text-slate-500 text-[11px]">No File Uploaded</span>
                                        @endif
                                    </td>

                                    <!-- Submitted At -->
                                    <td class="px-4 py-3.5 text-slate-400 whitespace-nowrap text-[11px]">
                                        {{ $t->created_at ? $t->created_at->format('M d, Y H:i') : 'N/A' }}
                                    </td>

                                    <!-- Status Badge -->
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <span id="badge-{{ $t->id }}">
                                            @if($t->isVerified())
                                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800">{{ $t->getStatusLabel() }}</span>
                                            @elseif($t->isPendingVerification())
                                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-950 text-amber-400 border border-amber-800">Pending Verification</span>
                                            @elseif($t->isDeclined())
                                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-950 text-rose-400 border border-rose-800">Declined</span>
                                            @else
                                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-slate-800 text-slate-300">{{ $t->getStatusLabel() }}</span>
                                            @endif
                                        </span>
                                    </td>

                                    <!-- Action Buttons -->
                                    <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                        <div id="actions-{{ $t->id }}" class="flex items-center justify-end gap-1.5">
                                            <!-- Log Details Modal Trigger Button -->
                                            <button type="button" onclick='openTrxLogDetailsModal(@json($t))' class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-indigo-300 rounded border border-slate-700 transition" title="Inspect Full Payment Verification Log">
                                                <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Log Details</span>
                                            </button>

                                            @if($t->isPendingVerification())
                                                <!-- 1-Click Approve Button (Opens Partial/Full Amount Confirmation) -->
                                                <button type="button" onclick='openApproveTrxModal(@json($t))'
                                                        class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow transition active:scale-95"
                                                        title="Verify Full or Partial Payment">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                                    <span>Approve</span>
                                                </button>

                                                <!-- Decline Button -->
                                                <button type="button" onclick="declinePayment({{ $t->id }})"
                                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-950/70 hover:bg-rose-900 border border-rose-800/50 text-rose-300 text-xs transition"
                                                        title="Decline Payment">
                                                    <span>Decline</span>
                                                </button>
                                            @elseif($t->isVerified())
                                                <span class="text-xs text-emerald-400 font-semibold flex items-center justify-end gap-1">
                                                    <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                                    <span>Approved</span>
                                                </span>
                                            @else
                                                <span class="text-xs text-slate-500">Processed</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                @if($transactions->hasPages())
                    <div class="p-4 border-t border-slate-800 flex items-center justify-between text-xs text-slate-400">
                        {{ $transactions->links() }}
                    </div>
                @endif
            @endif
        </div>

        @include('multibankqr::admin.partials.watermark')

    </div>

    <!-- RECEIPT PROOF PREVIEW MODAL -->
    <div id="receiptModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/85 backdrop-blur-sm flex items-center justify-center p-4" onclick="closeReceiptModal()">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-2xl w-full p-5 space-y-4 shadow-2xl" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <h3 id="receiptModalTitle" class="text-sm font-bold text-white">Payment Receipt Proof</h3>
                <button onclick="closeReceiptModal()" class="text-slate-400 hover:text-white text-lg font-bold">&times;</button>
            </div>
            <div class="bg-black/40 rounded-xl p-2 flex items-center justify-center overflow-auto max-h-[70vh]">
                <img id="receiptModalImg" src="" alt="Receipt" class="max-w-full max-h-[65vh] object-contain rounded-lg" onerror="this.classList.add('hidden'); document.getElementById('receiptModalError').classList.remove('hidden');">
                <iframe id="receiptModalPdf" src="" class="hidden w-full h-[65vh] rounded-lg border-0 bg-white"></iframe>
                <div id="receiptModalError" class="hidden text-center py-8 px-4 text-rose-400 text-xs">
                    Receipt file could not be loaded from the server.
                </div>
            </div>
            <div class="flex items-center justify-between pt-2">
                <div class="flex items-center gap-2">
                    <a id="receiptOpenLink" href="" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-lg border border-slate-700 transition">
                        <span>Open in New Tab</span>
                    </a>
                    <a id="receiptDownloadLink" href="" download class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download</span>
                    </a>
                </div>
                <button onclick="closeReceiptModal()" class="px-4 py-1.5 text-xs font-medium text-slate-400 bg-slate-800 rounded-lg">Close</button>
            </div>
        </div>
    </div>

    <!-- TRANSACTION LOG DETAILS MODAL -->
    <div id="trxLogDetailsModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/85 backdrop-blur-sm flex items-center justify-center p-4" onclick="closeTrxLogDetailsModal()">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-2xl w-full p-6 space-y-5 shadow-2xl" onclick="event.stopPropagation()">
            <!-- Header -->
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-950/80 border border-indigo-800/60 flex items-center justify-center text-indigo-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-white flex items-center gap-2">
                            <span>Payment Verification Log</span>
                            <span id="trx_log_modal_id" class="text-xs text-slate-400 font-mono">#--</span>
                        </h3>
                        <p class="text-[11px] text-slate-400">Complete audit trail & customer submission details</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span id="trx_log_modal_status_badge" class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-slate-800 text-slate-300">--</span>
                    <button type="button" onclick="closeTrxLogDetailsModal()" class="text-slate-400 hover:text-white text-xl leading-none">&times;</button>
                </div>
            </div>

            <!-- Content Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <!-- Invoice Details Tile -->
                <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-800/80 space-y-1.5">
                    <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider">Invoice Details</span>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Invoice:</span>
                        <a id="trx_log_modal_invoice_link" href="#" target="_blank" class="font-bold text-indigo-400 hover:underline inline-flex items-center gap-1">
                            <span id="trx_log_modal_invoice_id">#--</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Amount Due:</span>
                        <span id="trx_log_modal_amount" class="font-bold text-emerald-400 font-mono">PKR --</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Payment Gateway:</span>
                        <span id="trx_log_modal_bank_name" class="text-slate-200 font-medium truncate max-w-[150px]">--</span>
                    </div>
                </div>

                <!-- Customer & Sender Tile -->
                <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-800/80 space-y-1.5">
                    <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider">Customer / Sender</span>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Account Title:</span>
                        <span id="trx_log_modal_sender_name" class="font-semibold text-slate-200 truncate max-w-[150px]">--</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Sender Account:</span>
                        <span id="trx_log_modal_sender_account" class="font-mono text-slate-300 select-all truncate max-w-[150px]">--</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Submitted:</span>
                        <span id="trx_log_modal_submitted_at" class="text-slate-400 truncate max-w-[150px]">--</span>
                    </div>
                </div>
            </div>

            <!-- Transaction Reference Tile (Full Width) -->
            <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-800/80 flex items-center justify-between gap-3 text-xs">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider">Transaction ID / UTR / Reference</span>
                    <span id="trx_log_modal_trx_id" class="font-mono font-bold text-emerald-400 text-sm select-all">--</span>
                </div>
                <button type="button" onclick="copyTrxLogModalId()" class="px-2.5 py-1 text-[11px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700 transition">
                    <span id="trx_log_modal_copy_text">Copy TRX</span>
                </button>
            </div>

            <!-- Customer Notes if any -->
            <div id="trx_log_modal_notes_box" class="hidden bg-slate-950/40 p-3 rounded-xl border border-slate-800/60 text-xs">
                <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider mb-1">Customer Remarks / Notes</span>
                <p id="trx_log_modal_notes" class="text-slate-300 italic"></p>
            </div>

            <!-- Receipt Proof Section -->
            <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-800/80 text-xs space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">Payment Receipt Screenshot</span>
                    <div id="trx_log_modal_receipt_links" class="hidden inline-flex items-center gap-3">
                        <a id="trx_log_modal_receipt_open" href="#" target="_blank" class="text-[11px] font-semibold text-slate-300 hover:text-white inline-flex items-center gap-1">
                            <span>Open Original</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                        <a id="trx_log_modal_receipt_download" href="#" download class="text-[11px] font-semibold text-indigo-400 hover:text-indigo-300 inline-flex items-center gap-1">
                            <span>Download</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        </a>
                    </div>
                </div>
                <div id="trx_log_modal_receipt_container" class="bg-black/60 rounded-lg p-2 flex items-center justify-center max-h-56 overflow-hidden">
                    <img id="trx_log_modal_receipt_img" src="" alt="Proof Screenshot" class="max-h-52 w-auto object-contain rounded cursor-pointer transition hover:opacity-95" onclick="openReceiptModal(this.src, 'Proof')" onerror="this.classList.add('hidden'); document.getElementById('trx_log_modal_receipt_error').classList.remove('hidden');">
                    <iframe id="trx_log_modal_receipt_pdf" src="" class="hidden w-full h-52 rounded border-0 bg-white"></iframe>
                    <div id="trx_log_modal_receipt_error" class="hidden text-center py-4 text-rose-400 text-xs">
                        Receipt file could not be loaded from the server.
                    </div>
                </div>
                <div id="trx_log_modal_no_receipt" class="hidden text-center py-4 text-slate-500 text-xs">
                    No screenshot receipt was uploaded for this transaction.
                </div>
            </div>

            <!-- Inline Verified Amount Input (Prefilled Full Amount by Default, Optional to Change) -->
            <div id="trx_log_modal_verify_box" class="bg-slate-950/60 p-3 rounded-xl border border-slate-800/80 text-xs space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <label for="trx_log_modal_amount_input" class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">
                        Amount Paid to Verify <span class="normal-case font-normal text-slate-500">(Optional to change)</span>
                    </label>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="setTrxLogModalQuick('full')" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700">Full Amount</button>
                        <button type="button" onclick="setTrxLogModalQuick('half')" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700">50%</button>
                        <button type="button" id="trx_log_modal_btn_sub" onclick="setTrxLogModalQuick('submitted')" class="hidden px-2 py-0.5 text-[10px] font-semibold bg-indigo-950 hover:bg-indigo-900 text-indigo-300 rounded border border-indigo-800">Submitted</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="number" step="0.01" min="0.01" id="trx_log_modal_amount_input" oninput="updateTrxLogModalHint()" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-sm font-mono font-bold text-emerald-400 focus:outline-none focus:border-emerald-500">
                    <input type="text" id="trx_log_modal_note_input" placeholder="Optional verification note..." class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-white focus:outline-none focus:border-emerald-500">
                </div>
                <p id="trx_log_modal_amount_hint" class="text-[11px] text-slate-400"></p>
            </div>

            <!-- Admin Audit Trail -->
            <div id="trx_log_modal_audit_box" class="bg-slate-950/40 p-3 rounded-xl border border-slate-800/60 text-xs space-y-1 text-slate-400">
                <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider mb-1">Verification Audit Trail</span>
                <div class="flex items-center justify-between">
                    <span>Reviewed By:</span>
                    <span id="trx_log_modal_reviewer" class="text-slate-300 font-medium">--</span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Reviewed At:</span>
                    <span id="trx_log_modal_reviewed_at" class="text-slate-300">--</span>
                </div>
                <div id="trx_log_modal_admin_notes_row" class="hidden pt-1 border-t border-slate-800">
                    <span class="text-slate-400 block mb-0.5">Admin Note:</span>
                    <span id="trx_log_modal_admin_notes" class="text-amber-300 font-medium"></span>
                </div>
                <div id="trx_log_modal_decline_row" class="hidden pt-1 border-t border-slate-800">
                    <span class="text-slate-400 block mb-0.5">Decline Reason:</span>
                    <span id="trx_log_modal_decline_reason" class="text-red-400 font-medium"></span>
                </div>
            </div>

            <!-- Modal Footer Actions -->
            <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                <button type="button" onclick="closeTrxLogDetailsModal()" class="px-4 py-2 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg transition">Close</button>
                <div id="trx_log_modal_actions" class="flex items-center gap-2">
                    <button type="button" id="trx_log_modal_approve_btn" onclick="approveFromTrxModal()" class="px-4 py-2 text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg shadow-md transition">✅ Verify & Mark Invoice Paid</button>
                    <button type="button" id="trx_log_modal_decline_btn" onclick="declineFromTrxModal()" class="px-3 py-2 text-xs font-bold bg-red-950/80 hover:bg-red-900 border border-red-700/60 text-red-300 rounded-lg transition">❌ Decline</button>
                </div>
            </div>
        </div>
    </div>

    <!-- APPROVE / PARTIAL PAYMENT MODAL -->
    <div id="approveTrxModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/85 backdrop-blur-sm flex items-center justify-center p-4" onclick="closeApproveTrxModal()">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-white">Verify & Approve Payment</h3>
                    <p id="approve_trx_subtitle" class="text-[11px] text-slate-400">Invoice #-- &middot; TRX --</p>
                </div>
                <button type="button" onclick="closeApproveTrxModal()" class="text-slate-400 hover:text-white text-xl leading-none">&times;</button>
            </div>

            <div class="bg-slate-950/60 border border-slate-800 rounded-xl p-3 text-xs space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-400">Submitted Amount:</span>
                    <span id="approve_trx_submitted" class="font-bold text-white font-mono">--</span>
                </div>
                <div id="approve_trx_remaining_row" class="hidden flex justify-between">
                    <span class="text-slate-400">Invoice Remaining:</span>
                    <span id="approve_trx_remaining" class="font-bold text-indigo-400 font-mono">--</span>
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <label for="approve_trx_amount_input" class="text-xs font-semibold text-slate-300">Amount Paid <span class="text-[11px] font-normal text-slate-400">(Optional to change)</span></label>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="setApproveTrxQuick('submitted')" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700">Full</button>
                        <button type="button" onclick="setApproveTrxQuick('half')" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700">50%</button>
                        <button type="button" id="approve_trx_btn_rem" onclick="setApproveTrxQuick('remaining')" class="hidden px-2 py-0.5 text-[10px] font-semibold bg-indigo-950 hover:bg-indigo-900 text-indigo-300 rounded border border-indigo-800">Match Due</button>
                    </div>
                </div>
                <input type="number" step="0.01" min="0.01" id="approve_trx_amount_input" oninput="updateApproveTrxHint()" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm font-mono font-bold text-emerald-400 focus:outline-none focus:border-emerald-500">
                <p id="approve_trx_hint" class="text-[11px] text-slate-400"></p>
            </div>

            <div class="space-y-1">
                <label for="approve_trx_note_input" class="text-xs font-semibold text-slate-300">Admin Note (Optional)</label>
                <input type="text" id="approve_trx_note_input" placeholder="e.g. Verified partial transfer or adjusted for downgrade" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" onclick="closeApproveTrxModal()" class="px-4 py-2 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg">Cancel</button>
                <button type="button" id="approve_trx_confirm_btn" onclick="submitApproveTrxModal()" class="px-4 py-2 text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg shadow">Confirm Verification</button>
            </div>
        </div>
    </div>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        const trxBase = '{{ url("") }}';
        let currentTrxLog = null;
        let trxAutoUpdateTimer = null;
        let knownTrxRowIds = new Set(@json($transactions->pluck('id')));
        const trxDataMap = new Map();

        function isSafeTrxReceiptUrl(url) {
            if (!url || typeof url !== 'string') return false;
            const trimmed = url.trim();
            return /^https?:\/\//i.test(trimmed) || (trimmed.startsWith('/') && !trimmed.startsWith('//'));
        }

        function openTrxLogDetailsById(id) {
            const t = trxDataMap.get(Number(id));
            if (t) openTrxLogDetailsModal(t);
        }

        function openReceiptById(id) {
            const t = trxDataMap.get(Number(id));
            if (!t) return;
            const proofPath = t.proof_image_path || (t.proof_image ? '/' + String(t.proof_image).replace(/^\//, '') : null);
            const isPdf = !!(t.proof_is_pdf || (t.proof_image && String(t.proof_image).toLowerCase().endsWith('.pdf')));
            if (proofPath) {
                openReceiptModal(proofPath, `Invoice #${Number(t.invoice_id)} - TRX: ${t.transaction_id || ''}`, isPdf);
            }
        }

        function openTrxLogDetailsModal(t) {
            if (!t) return;
            currentTrxLog = t;

            document.getElementById('trx_log_modal_id').textContent = '#' + (t.id || '');
            document.getElementById('trx_log_modal_invoice_id').textContent = '#' + (t.invoice_id || '');
            document.getElementById('trx_log_modal_invoice_link').href = `${trxBase}/admin/invoices/${t.invoice_id || ''}`;
            document.getElementById('trx_log_modal_amount').textContent = (t.currency || 'PKR') + ' ' + Number(t.amount || 0).toFixed(2);
            document.getElementById('trx_log_modal_bank_name').textContent = t.bank_account_name || 'Standard Gateway';
            document.getElementById('trx_log_modal_sender_name').textContent = t.sender_name || 'Customer';
            document.getElementById('trx_log_modal_sender_account').textContent = t.sender_account || 'Not specified';
            document.getElementById('trx_log_modal_submitted_at').textContent = t.created_at_human ? (t.created_at_human + ' (' + (t.created_at || '') + ')') : (t.created_at || 'Recently');
            document.getElementById('trx_log_modal_trx_id').textContent = t.transaction_id || 'N/A';

            // Status badge
            const badge = document.getElementById('trx_log_modal_status_badge');
            const isVerif = ['verified', 'approved', 'paid'].includes(t.status);
            const isDecl = ['declined', 'rejected'].includes(t.status);

            if (isVerif) {
                badge.className = 'px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800';
                badge.textContent = 'Verified / Paid';
            } else if (isDecl) {
                badge.className = 'px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-red-950 text-red-400 border border-red-800';
                badge.textContent = 'Declined';
            } else {
                badge.className = 'px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-amber-950 text-amber-300 border border-amber-800';
                badge.textContent = 'Pending Verification';
            }

            // Customer notes
            const notesBox = document.getElementById('trx_log_modal_notes_box');
            const notesText = document.getElementById('trx_log_modal_notes');
            if (t.customer_notes && t.customer_notes.trim()) {
                notesText.textContent = '"' + t.customer_notes.trim() + '"';
                notesBox.classList.remove('hidden');
            } else {
                notesBox.classList.add('hidden');
            }

            // Receipt Proof
            const receiptImg = document.getElementById('trx_log_modal_receipt_img');
            const receiptPdf = document.getElementById('trx_log_modal_receipt_pdf');
            const receiptError = document.getElementById('trx_log_modal_receipt_error');
            const receiptContainer = document.getElementById('trx_log_modal_receipt_container');
            const noReceipt = document.getElementById('trx_log_modal_no_receipt');
            const receiptLinks = document.getElementById('trx_log_modal_receipt_links');
            const openLink = document.getElementById('trx_log_modal_receipt_open');
            const downloadLink = document.getElementById('trx_log_modal_receipt_download');
            const proofPath = t.proof_image_path || (t.proof_image ? '/' + t.proof_image.replace(/^\//, '') : null);
            const isPdf = !!(t.proof_is_pdf || (t.proof_image && String(t.proof_image).toLowerCase().endsWith('.pdf')));

            if (proofPath && isSafeTrxReceiptUrl(proofPath)) {
                receiptError.classList.add('hidden');
                if (isPdf) {
                    receiptImg.classList.add('hidden');
                    receiptImg.removeAttribute('src');
                    receiptPdf.src = proofPath;
                    receiptPdf.classList.remove('hidden');
                } else {
                    receiptPdf.classList.add('hidden');
                    receiptPdf.removeAttribute('src');
                    receiptImg.src = proofPath;
                    receiptImg.classList.remove('hidden');
                }
                openLink.href = proofPath;
                downloadLink.href = buildTrxReceiptDownloadUrl(proofPath);
                receiptLinks.classList.remove('hidden');
                receiptContainer.classList.remove('hidden');
                noReceipt.classList.add('hidden');
            } else {
                receiptLinks.classList.add('hidden');
                receiptContainer.classList.add('hidden');
                noReceipt.classList.remove('hidden');
            }

            // Audit Trail
            document.getElementById('trx_log_modal_reviewer').textContent = t.reviewed_by ? ('Admin #' + t.reviewed_by) : 'Not yet reviewed';
            document.getElementById('trx_log_modal_reviewed_at').textContent = t.reviewed_at || 'Pending';

            const adminNotesRow = document.getElementById('trx_log_modal_admin_notes_row');
            if (t.admin_notes) {
                document.getElementById('trx_log_modal_admin_notes').textContent = t.admin_notes;
                adminNotesRow.classList.remove('hidden');
            } else {
                adminNotesRow.classList.add('hidden');
            }

            const declineRow = document.getElementById('trx_log_modal_decline_row');
            if (t.decline_reason) {
                document.getElementById('trx_log_modal_decline_reason').textContent = t.decline_reason;
                declineRow.classList.remove('hidden');
            } else {
                declineRow.classList.add('hidden');
            }

            // Action Buttons & Inline Verify Box
            const verifyBox = document.getElementById('trx_log_modal_verify_box');
            const approveBtn = document.getElementById('trx_log_modal_approve_btn');
            const declineBtn = document.getElementById('trx_log_modal_decline_btn');

            if (isVerif) {
                verifyBox.classList.add('hidden');
                approveBtn.classList.add('hidden');
                declineBtn.classList.remove('hidden');
            } else {
                verifyBox.classList.remove('hidden');
                const fullDue = Number(t.invoice_remaining ?? t.invoice_total ?? t.amount ?? 0);
                const prefillVal = Number(t.amount || fullDue || 0);
                const amtInput = document.getElementById('trx_log_modal_amount_input');
                amtInput.value = prefillVal > 0 ? prefillVal.toFixed(2) : '';
                amtInput.placeholder = fullDue > 0 ? fullDue.toFixed(2) : '0.00';
                document.getElementById('trx_log_modal_note_input').value = '';
                const subBtn = document.getElementById('trx_log_modal_btn_sub');
                const subAmt = Number(t.submitted_amount ?? t.amount ?? 0);
                if (subBtn) {
                    if (subAmt > 0 && Math.abs(subAmt - fullDue) > 0.01) {
                        subBtn.classList.remove('hidden');
                    } else {
                        subBtn.classList.add('hidden');
                    }
                }
                updateTrxLogModalHint();

                approveBtn.classList.remove('hidden');
                if (isDecl) {
                    declineBtn.classList.add('hidden');
                } else {
                    declineBtn.classList.remove('hidden');
                }
            }

            document.getElementById('trxLogDetailsModal').classList.remove('hidden');
        }

        function closeTrxLogDetailsModal() {
            document.getElementById('trxLogDetailsModal').classList.add('hidden');
            currentTrxLog = null;
        }

        function copyToClipboard(text, onSuccess) {
            if (!text) return;
            const fallback = () => {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    if (onSuccess) onSuccess();
                } catch (e) {
                    prompt('Copy text:', text);
                }
            };
            if (navigator.clipboard && window.isSecureContext && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(onSuccess).catch(fallback);
            } else {
                fallback();
            }
        }

        function copyTrxLogModalId() {
            if (!currentTrxLog || !currentTrxLog.transaction_id) return;
            copyToClipboard(currentTrxLog.transaction_id, () => {
                const btn = document.getElementById('trx_log_modal_copy_text');
                if (btn) {
                    btn.textContent = 'Copied!';
                    setTimeout(() => { btn.textContent = 'Copy TRX'; }, 1500);
                }
            });
        }

        let approveTargetTrx = null;

        function openApproveTrxModal(t) {
            if (!t) return;
            approveTargetTrx = t;
            const cur = t.currency || 'PKR';
            const submitted = Number(t.submitted_amount ?? t.amount ?? 0);
            const remaining = t.invoice_remaining !== null && t.invoice_remaining !== undefined ? Number(t.invoice_remaining) : null;

            document.getElementById('approve_trx_subtitle').textContent = `Invoice #${t.invoice_id} · TRX: ${t.transaction_id || 'N/A'}`;
            document.getElementById('approve_trx_submitted').textContent = `${cur} ${submitted.toFixed(2)}`;

            const remRow = document.getElementById('approve_trx_remaining_row');
            const remBtn = document.getElementById('approve_trx_btn_rem');
            if (remaining !== null) {
                document.getElementById('approve_trx_remaining').textContent = `${cur} ${remaining.toFixed(2)}`;
                remRow.classList.remove('hidden');
                remBtn.classList.remove('hidden');
            } else {
                remRow.classList.add('hidden');
                remBtn.classList.add('hidden');
            }

            const defaultVal = Number(t.amount || submitted || 0);
            document.getElementById('approve_trx_amount_input').value = defaultVal.toFixed(2);
            document.getElementById('approve_trx_note_input').value = '';
            updateApproveTrxHint();
            document.getElementById('approveTrxModal').classList.remove('hidden');
        }

        function openApproveTrxById(id) {
            const t = trxDataMap.get(Number(id));
            if (t) openApproveTrxModal(t);
        }

        function closeApproveTrxModal() {
            document.getElementById('approveTrxModal').classList.add('hidden');
            approveTargetTrx = null;
        }

        function setApproveTrxQuick(mode) {
            if (!approveTargetTrx) return;
            const input = document.getElementById('approve_trx_amount_input');
            const submitted = Number(approveTargetTrx.submitted_amount ?? approveTargetTrx.amount ?? 0);
            const remaining = approveTargetTrx.invoice_remaining !== null && approveTargetTrx.invoice_remaining !== undefined
                ? Number(approveTargetTrx.invoice_remaining)
                : submitted;
            if (mode === 'half') {
                input.value = (submitted / 2).toFixed(2);
            } else if (mode === 'remaining') {
                input.value = remaining.toFixed(2);
            } else {
                input.value = submitted.toFixed(2);
            }
            updateApproveTrxHint();
        }

        function updateApproveTrxHint() {
            if (!approveTargetTrx) return;
            const cur = approveTargetTrx.currency || 'PKR';
            const val = parseFloat(document.getElementById('approve_trx_amount_input').value || '0');
            const remaining = approveTargetTrx.invoice_remaining !== null && approveTargetTrx.invoice_remaining !== undefined
                ? Number(approveTargetTrx.invoice_remaining)
                : (approveTargetTrx.invoice_total !== null && approveTargetTrx.invoice_total !== undefined ? Number(approveTargetTrx.invoice_total) : null);
            const hint = document.getElementById('approve_trx_hint');

            if (isNaN(val) || val <= 0) {
                hint.textContent = 'Enter a valid amount greater than zero.';
                hint.className = 'text-[11px] text-rose-400';
                return;
            }
            if (remaining === null) {
                hint.textContent = `Will verify ${cur} ${val.toFixed(2)} on Invoice #${approveTargetTrx.invoice_id}.`;
                hint.className = 'text-[11px] text-slate-400';
            } else if (remaining <= 0.001) {
                hint.textContent = `Invoice #${approveTargetTrx.invoice_id} already has 0.00 remaining (downgrade/settled). ${cur} ${val.toFixed(2)} will be logged as excess.`;
                hint.className = 'text-[11px] text-amber-400';
            } else if (val < remaining - 0.01) {
                hint.textContent = `Partial payment: ${cur} ${(remaining - val).toFixed(2)} will remain unpaid on Invoice #${approveTargetTrx.invoice_id}.`;
                hint.className = 'text-[11px] text-amber-400';
            } else if (val > remaining + 0.01) {
                hint.textContent = `Applies ${cur} ${remaining.toFixed(2)} to settle invoice; ${cur} ${(val - remaining).toFixed(2)} excess logged (downgrade/overpayment).`;
                hint.className = 'text-[11px] text-indigo-400';
            } else {
                hint.textContent = `Settles Invoice #${approveTargetTrx.invoice_id} in full and marks it PAID.`;
                hint.className = 'text-[11px] text-emerald-400';
            }
        }

        async function submitApproveTrxModal() {
            if (!approveTargetTrx) return;
            const raw = document.getElementById('approve_trx_amount_input').value.trim();
            const fallbackAmt = Number(approveTargetTrx.amount || approveTargetTrx.invoice_remaining || approveTargetTrx.invoice_total || 0);
            const amount = raw === '' ? fallbackAmt : parseFloat(raw);
            if (isNaN(amount) || amount <= 0) {
                showAlert('Please enter a valid approved amount greater than zero.', false);
                return;
            }
            const note = document.getElementById('approve_trx_note_input').value.trim();
            const target = approveTargetTrx;
            closeApproveTrxModal();
            await approvePayment(target.id, target.invoice_id, amount, note);
        }

        function setTrxLogModalQuick(mode) {
            if (!currentTrxLog) return;
            const input = document.getElementById('trx_log_modal_amount_input');
            const fullAmt = Number(currentTrxLog.invoice_remaining ?? currentTrxLog.invoice_total ?? currentTrxLog.amount ?? 0);
            const subAmt = Number(currentTrxLog.submitted_amount ?? currentTrxLog.amount ?? fullAmt);
            if (mode === 'half') {
                input.value = ((fullAmt > 0 ? fullAmt : subAmt) / 2).toFixed(2);
            } else if (mode === 'submitted') {
                input.value = subAmt.toFixed(2);
            } else {
                input.value = (fullAmt > 0 ? fullAmt : subAmt).toFixed(2);
            }
            updateTrxLogModalHint();
        }

        function updateTrxLogModalHint() {
            if (!currentTrxLog) return;
            const cur = currentTrxLog.currency || 'PKR';
            const raw = document.getElementById('trx_log_modal_amount_input').value.trim();
            const fallbackAmt = Number(currentTrxLog.amount || currentTrxLog.invoice_remaining || currentTrxLog.invoice_total || 0);
            const val = raw === '' ? fallbackAmt : parseFloat(raw);
            const remaining = currentTrxLog.invoice_remaining !== null && currentTrxLog.invoice_remaining !== undefined
                ? Number(currentTrxLog.invoice_remaining)
                : (currentTrxLog.invoice_total !== null && currentTrxLog.invoice_total !== undefined ? Number(currentTrxLog.invoice_total) : null);
            const hint = document.getElementById('trx_log_modal_amount_hint');

            if (isNaN(val) || val <= 0) {
                hint.textContent = 'Enter a valid amount greater than zero.';
                hint.className = 'text-[11px] text-rose-400';
                return;
            }
            if (remaining === null) {
                hint.textContent = `Prefilled with ${cur} ${val.toFixed(2)}. Change only if a partial amount was paid.`;
                hint.className = 'text-[11px] text-slate-400';
            } else if (remaining <= 0.001) {
                hint.textContent = `Invoice #${currentTrxLog.invoice_id} already has 0.00 remaining (downgrade/settled). ${cur} ${val.toFixed(2)} logged as excess.`;
                hint.className = 'text-[11px] text-amber-400';
            } else if (val < remaining - 0.01) {
                hint.textContent = `Partial payment: ${cur} ${(remaining - val).toFixed(2)} will remain due after verification.`;
                hint.className = 'text-[11px] text-amber-400';
            } else if (val > remaining + 0.01) {
                hint.textContent = `Applies ${cur} ${remaining.toFixed(2)} to settle invoice; ${cur} ${(val - remaining).toFixed(2)} excess logged.`;
                hint.className = 'text-[11px] text-indigo-400';
            } else {
                hint.textContent = `Full amount (${cur} ${val.toFixed(2)}) prefilled — marks Invoice #${currentTrxLog.invoice_id} PAID.`;
                hint.className = 'text-[11px] text-emerald-400';
            }
        }

        async function approveFromTrxModal() {
            if (!currentTrxLog) return;
            const raw = document.getElementById('trx_log_modal_amount_input').value.trim();
            const fallbackAmt = Number(currentTrxLog.amount || currentTrxLog.invoice_remaining || currentTrxLog.invoice_total || 0);
            const amount = raw === '' ? fallbackAmt : parseFloat(raw);
            if (isNaN(amount) || amount <= 0) {
                showAlert('Please enter a valid approved amount greater than zero.', false);
                return;
            }
            const note = document.getElementById('trx_log_modal_note_input').value.trim();
            const t = currentTrxLog;
            closeTrxLogDetailsModal();
            await approvePayment(t.id, t.invoice_id, amount, note);
        }

        async function declineFromTrxModal() {
            if (!currentTrxLog) return;
            await declinePayment(currentTrxLog.id);
            currentTrxLog.status = 'declined';
            openTrxLogDetailsModal(currentTrxLog);
        }

        // Live async refresh of payment logs and metric cards
        async function refreshTrxLogs(isManual = false) {
            const icon = document.getElementById('trx_refresh_icon');
            if (icon) icon.classList.add('animate-spin');

            try {
                const currentStatus = '{{ $currentStatus }}';
                let url = `${trxBase}/admin/multibankqr/transactions/api?status=` + encodeURIComponent(currentStatus);
                let res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) {
                    res = await fetch(`${trxBase}/extensions/multibankqr/admin/transactions/api?status=` + encodeURIComponent(currentStatus), { headers: { 'Accept': 'application/json' } });
                }

                if (res.ok) {
                    const data = await res.json();
                    if (data.success && Array.isArray(data.transactions)) {
                        renderTrxTable(data.transactions);

                        // Update metrics overview cards
                        const elPending = document.getElementById('metric_pending_count');
                        const elVolume = document.getElementById('metric_verified_total');
                        const elVerified = document.getElementById('metric_verified_count');
                        const elTotal = document.getElementById('metric_total_count');

                        if (elPending) elPending.textContent = data.pendingCount;
                        if (elVolume) elVolume.textContent = 'PKR ' + (data.verifiedTotalFormatted || Number(data.verifiedTotal).toFixed(2));
                        if (elVerified) elVerified.textContent = data.verifiedCount;
                        if (elTotal) elTotal.textContent = data.totalCount;

                        if (isManual) {
                            showAlert('Payment verification logs refreshed!', true);
                        }
                    }
                }
            } catch (e) {
                if (isManual) showAlert('Failed to refresh logs: ' + e.message, false);
            } finally {
                if (icon) icon.classList.remove('animate-spin');
            }
        }

        function renderTrxTable(transactions) {
            const tbody = document.getElementById('trx_tbody');
            if (!tbody || !transactions) return;

            let rowsHtml = '';
            let hasNewSubmission = false;

            transactions.forEach(t => {
                const trxIdNum = Number(t.id);
                const invIdNum = Number(t.invoice_id);
                trxDataMap.set(trxIdNum, t);

                const isNew = !knownTrxRowIds.has(t.id);
                if (isNew) {
                    knownTrxRowIds.add(t.id);
                    hasNewSubmission = true;
                }

                const isVerif = ['verified', 'approved', 'paid'].includes(t.status);
                const isDecl = ['declined', 'rejected'].includes(t.status);
                const statusLabel = escapeTrxHtml(t.status_label || (isVerif ? (t.is_partial ? 'Verified (Partial)' : 'Verified') : (isDecl ? 'Declined' : 'Pending Verification')));

                const badgeHtml = isVerif
                    ? `<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800">${statusLabel}</span>`
                    : (isDecl ? '<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-950 text-rose-400 border border-rose-800">Declined</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-950 text-amber-400 border border-amber-800">Pending Verification</span>');

                const proofPath = t.proof_image_path || (t.proof_image ? '/' + String(t.proof_image).replace(/^\//, '') : null);
                const hasSafeProof = isSafeTrxReceiptUrl(proofPath);

                rowsHtml += `
                    <tr id="row-${trxIdNum}" class="hover:bg-slate-800/40 transition ${isNew ? 'bg-emerald-950/40 border-l-4 border-emerald-500' : ''}">
                        <td class="px-4 py-3.5 font-bold text-white whitespace-nowrap">
                            <a href="${trxBase}/admin/invoices/${invIdNum}" target="_blank" class="text-indigo-400 hover:underline flex items-center gap-1" title="Open Invoice in Admin">
                                <span>#${invIdNum}</span>
                                <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <div class="flex items-center gap-1.5 font-mono">
                                <span id="trx-${trxIdNum}" class="font-bold text-emerald-400 select-all">${escapeTrxHtml(t.transaction_id)}</span>
                                <button onclick="copyTrx('trx-${trxIdNum}', this)" class="text-slate-500 hover:text-white" title="Copy TRX">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="font-semibold text-slate-200">${escapeTrxHtml(t.sender_name || 'Customer')}</div>
                            ${t.sender_account ? `<div class="text-[11px] text-slate-400 font-mono">${escapeTrxHtml(t.sender_account)}</div>` : ''}
                        </td>
                        <td class="px-4 py-3.5 font-bold text-white whitespace-nowrap">
                            <div>
                                <span class="text-slate-400 text-[11px] mr-0.5">${escapeTrxHtml(t.currency)}</span>
                                ${escapeTrxHtml(t.amount_formatted || Number(t.amount).toFixed(2))}
                                ${t.is_partial ? `<span class="ml-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-indigo-950 text-indigo-300 border border-indigo-800">Partial</span>` : ''}
                            </div>
                            ${t.invoice_total !== null && t.invoice_total !== undefined && Number(t.invoice_total) > Number(t.amount) + 0.01
                                ? `<div class="text-[10px] text-slate-400 font-normal">of ${escapeTrxHtml(t.currency)} ${Number(t.invoice_total).toFixed(2)}</div>`
                                : ''}
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            ${hasSafeProof ? `
                                <button type="button" onclick="openReceiptById(${trxIdNum})"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-800 hover:bg-slate-700 text-indigo-300 border border-slate-700 transition" title="Inspect Receipt">
                                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span>View Receipt</span>
                                </button>
                            ` : `<span class="text-slate-500 text-[11px]">No File Uploaded</span>`}
                        </td>
                        <td class="px-4 py-3.5 text-slate-400 whitespace-nowrap text-[11px]">
                            ${escapeTrxHtml(t.created_at || 'Recently')}
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <span id="badge-${trxIdNum}">${badgeHtml}</span>
                        </td>
                        <td class="px-4 py-3.5 text-right whitespace-nowrap">
                            <div id="actions-${trxIdNum}" class="flex items-center justify-end gap-1.5">
                                <button type="button" onclick="openTrxLogDetailsById(${trxIdNum})" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-indigo-300 rounded border border-slate-700 transition" title="Inspect Full Payment Verification Log">
                                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>Log Details</span>
                                </button>
                                ${!isVerif ? `
                                    <button type="button" onclick="openApproveTrxById(${trxIdNum})"
                                            class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow transition active:scale-95"
                                            title="Verify Full or Partial Payment">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        <span>Approve</span>
                                    </button>
                                    <button type="button" onclick="declinePayment(${trxIdNum})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-950/70 hover:bg-rose-900 border border-rose-800/50 text-rose-300 text-xs transition"
                                            title="Decline Payment">
                                        <span>Decline</span>
                                    </button>
                                ` : `
                                    <span class="text-xs text-emerald-400 font-semibold flex items-center justify-end gap-1">
                                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        <span>Approved</span>
                                    </span>
                                `}
                            </div>
                        </td>
                    </tr>
                `;
            });

            tbody.innerHTML = rowsHtml;

            if (hasNewSubmission) {
                showAlert('🔔 New customer payment received! Table and metrics updated live.', true);
            }
        }

        function escapeTrxHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function toggleTrxAutoUpdate(enable) {
            const ind = document.getElementById('trx_live_indicator');
            const lbl = document.getElementById('trx_auto_label');

            if (enable) {
                if (ind) ind.className = 'w-2 h-2 rounded-full bg-emerald-400 animate-pulse';
                if (lbl) lbl.textContent = 'Auto-Update (10s)';
                startTrxAutoUpdate();
                refreshTrxLogs(false);
            } else {
                if (ind) ind.className = 'w-2 h-2 rounded-full bg-slate-600';
                if (lbl) lbl.textContent = 'Auto-Update (Paused)';
                stopTrxAutoUpdate();
            }
        }

        function startTrxAutoUpdate() {
            stopTrxAutoUpdate();
            trxAutoUpdateTimer = setInterval(() => {
                const toggle = document.getElementById('trx_auto_refresh_toggle');
                if (toggle && toggle.checked && !document.hidden) {
                    refreshTrxLogs(false);
                }
            }, 10000);
        }

        function stopTrxAutoUpdate() {
            if (trxAutoUpdateTimer) {
                clearInterval(trxAutoUpdateTimer);
                trxAutoUpdateTimer = null;
            }
        }

        document.addEventListener('visibilitychange', () => {
            const toggle = document.getElementById('trx_auto_refresh_toggle');
            if (!document.hidden && toggle && toggle.checked) {
                refreshTrxLogs(false);
            }
        });

        // Initialize auto-update rule on load
        startTrxAutoUpdate();

        function showAlert(msg, isSuccess = true) {
            const el = document.getElementById('statusAlert');
            el.className = `p-4 rounded-xl text-sm font-medium ${isSuccess ? 'bg-emerald-950/80 border border-emerald-500/40 text-emerald-300' : 'bg-rose-950/80 border border-rose-500/40 text-rose-300'}`;
            el.textContent = msg;
            el.classList.remove('hidden');
            setTimeout(() => el.classList.add('hidden'), 5000);
        }

        function copyTrx(id, btn) {
            const el = document.getElementById(id);
            const text = el ? (el.innerText || el.textContent || '').trim() : id;
            if (!text) return;
            copyToClipboard(text, () => {
                const orig = btn.innerHTML;
                btn.innerHTML = `<span class="text-[10px] text-emerald-400 font-bold">✓</span>`;
                setTimeout(() => { btn.innerHTML = orig; }, 1500);
            });
        }

        function buildTrxReceiptDownloadUrl(url) {
            if (!url) return '#';
            if (/^https?:\/\//i.test(url) && !url.includes('/receipt')) {
                return url;
            }
            return url + (url.includes('?') ? '&' : '?') + 'download=1';
        }

        function openReceiptModal(src, title, isPdf = false) {
            if (!isSafeTrxReceiptUrl(src)) return;
            const img = document.getElementById('receiptModalImg');
            const pdf = document.getElementById('receiptModalPdf');
            const err = document.getElementById('receiptModalError');
            err.classList.add('hidden');
            if (isPdf) {
                img.classList.add('hidden');
                img.removeAttribute('src');
                pdf.src = src;
                pdf.classList.remove('hidden');
            } else {
                pdf.classList.add('hidden');
                pdf.removeAttribute('src');
                img.src = src;
                img.classList.remove('hidden');
            }
            document.getElementById('receiptOpenLink').href = src;
            document.getElementById('receiptDownloadLink').href = buildTrxReceiptDownloadUrl(src);
            document.getElementById('receiptModalTitle').innerText = title;
            document.getElementById('receiptModal').classList.remove('hidden');
        }

        function closeReceiptModal() {
            document.getElementById('receiptModal').classList.add('hidden');
        }

        async function approvePayment(transactionId, invoiceId, approvedAmount = null, adminNotes = '') {
            const payload = {};
            if (approvedAmount !== null && !isNaN(approvedAmount)) {
                payload.approved_amount = Number(approvedAmount);
            }
            if (adminNotes) {
                payload.admin_notes = adminNotes;
            }

            try {
                let res = await fetch(`${trxBase}/admin/multibankqr/transactions/${transactionId}/approve`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload)
                });
                if (!res.ok && res.status === 404) {
                    res = await fetch(`${trxBase}/extensions/multibankqr/admin/transactions/${transactionId}/approve`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify(payload)
                    });
                }
                const data = await res.json();

                if (data.success) {
                    showAlert(data.message || `Invoice #${invoiceId} approved!`, true);
                    const badge = document.getElementById(`badge-${transactionId}`);
                    const actions = document.getElementById(`actions-${transactionId}`);
                    const statusLabel = escapeTrxHtml(data.status_label || (data.is_partial ? 'Verified (Partial)' : 'Verified'));
                    if (badge) {
                        badge.innerHTML = `<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800">${statusLabel}</span>`;
                    }
                    if (actions) {
                        actions.innerHTML = `<span class="text-xs text-emerald-400 font-semibold flex items-center justify-end gap-1"><svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><span>${data.is_partial ? 'Partial Approved' : 'Approved'}</span></span>`;
                    }
                    refreshTrxLogs(false);
                } else {
                    showAlert(data.message || 'Failed to approve invoice.', false);
                }
            } catch (e) {
                showAlert('Error approving payment: ' + e.message, false);
            }
        }

        async function declinePayment(transactionId) {
            const reason = prompt('Please enter an optional reason for declining this payment proof:');
            if (reason === null) return; // User cancelled

            try {
                let res = await fetch(`${trxBase}/admin/multibankqr/transactions/${transactionId}/decline`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ reason: reason })
                });
                if (!res.ok) {
                    res = await fetch(`${trxBase}/extensions/multibankqr/admin/transactions/${transactionId}/decline`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ reason: reason })
                    });
                }
                const data = await res.json();

                if (data.success) {
                    showAlert('Payment marked as Declined.', true);
                    const badge = document.getElementById(`badge-${transactionId}`);
                    const actions = document.getElementById(`actions-${transactionId}`);
                    if (badge) {
                        badge.innerHTML = `<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-950 text-rose-400 border border-rose-800">Declined</span>`;
                    }
                    if (actions) {
                        actions.innerHTML = `<span class="text-xs text-rose-400">Declined</span>`;
                    }
                } else {
                    showAlert('Failed to decline payment.', false);
                }
            } catch (e) {
                showAlert('Error declining payment: ' + e.message, false);
            }
        }
    </script>
</body>
</html>
