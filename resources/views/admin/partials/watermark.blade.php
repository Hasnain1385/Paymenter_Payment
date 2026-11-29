@php
    $creditName = defined(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::class . '::CREDIT_NAME')
        ? \Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::CREDIT_NAME
        : 'Nain Digital Services';
    $rawCreditUrl = defined(\Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::class . '::CREDIT_URL')
        ? trim((string) \Paymenter\Extensions\Gateways\MultiBankQR\MultiBankQR::CREDIT_URL)
        : '';
    $creditUrl = (preg_match('#^https?://#i', $rawCreditUrl) && filter_var($rawCreditUrl, FILTER_VALIDATE_URL))
        ? $rawCreditUrl
        : null;
@endphp
<footer class="mt-8 pt-4 border-t border-slate-800/80 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-slate-500">
    <span>PakPay Payment Gateway Extension</span>
    <span class="inline-flex items-center gap-1.5">
        <span>Made by</span>
        @if($creditUrl)
            <a href="{{ $creditUrl }}" target="_blank" rel="noopener" class="font-semibold text-emerald-400 hover:text-emerald-300 underline decoration-emerald-500/40 underline-offset-2 transition">{{ $creditName }}</a>
        @else
            <span class="font-semibold text-slate-300" data-credit-brand="{{ $creditName }}">{{ $creditName }}</span>
        @endif
    </span>
</footer>
