<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>MovieCat Vault VIP • Flutterwave v4 Checkout</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: radial-gradient(circle at top, #1a1726 0%, #0b0a0f 70%);
            min-height: 100vh;
            color: #f8fafc;
        }
        .glass-card {
            background: rgba(22, 21, 31, 0.92);
            border: 1px solid rgba(245, 158, 11, 0.25);
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.85), 0 0 40px rgba(245, 158, 11, 0.08);
        }
        .tab-active {
            background: rgba(245, 158, 11, 0.16);
            border-color: #f59e0b;
            color: #fbbf24;
        }
        .input-dark {
            background: rgba(15, 14, 23, 0.9);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #ffffff;
            transition: all 0.2s ease;
        }
        .input-dark:focus {
            border-color: #f59e0b;
            outline: none;
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15);
        }
    </style>
</head>
<body class="flex items-center justify-center p-4">

<div class="w-full max-w-md glass-card rounded-3xl p-6 space-y-5 relative overflow-hidden">
    <!-- Top Header -->
    <div class="flex items-center justify-between border-b border-white/10 pb-4">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400 font-bold text-lg">
                ★
            </div>
            <div>
                <h1 class="text-base font-extrabold text-white tracking-tight">Offline Vault Pass</h1>
                <p class="text-[11px] text-slate-400">Account: <span class="text-slate-200 font-semibold">{{ $sub->username ?: 'Cinephile' }}</span></p>
            </div>
        </div>
        <div class="text-right">
            <div class="text-lg font-extrabold text-amber-400">{{ $sub->currency }} {{ number_format($sub->amount, 0) }}</div>
            <div class="text-[10px] text-slate-400 font-medium">{{ $sub->period_days ?: 7 }} Days VIP Access</div>
        </div>
    </div>

    @if($sub->status === 'active')
        <!-- Already Paid State -->
        <div class="py-8 text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-500/20 border border-emerald-500/40 text-emerald-400 flex items-center justify-center mx-auto text-3xl font-bold">
                ✓
            </div>
            <h2 class="text-xl font-extrabold text-white">VIP Pass Activated!</h2>
            <p class="text-xs text-slate-300 max-w-xs mx-auto leading-relaxed">
                Your Offline Vault Pass is now active. Return to the MovieCat app — your downloads are unlocked!
            </p>
            <div class="pt-2">
                <button onclick="window.close()" class="w-full py-3.5 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-extrabold text-sm transition-all">
                    Return to MovieCat App
                </button>
            </div>
        </div>
    @else
        <!-- Payment Method Selector Tabs -->
        <div id="checkout-form-container" class="space-y-4">
            <div class="grid grid-cols-2 gap-2.5">
                <button type="button" id="tab-momo" onclick="switchMethod('mobile_money')" class="tab-active py-2.5 px-3 rounded-xl border border-white/10 text-xs font-bold flex items-center justify-center gap-2 transition-all">
                    <span>📱</span>
                    <span>Mobile Money</span>
                </button>
                <button type="button" id="tab-card" onclick="switchMethod('card')" class="py-2.5 px-3 rounded-xl border border-white/10 text-slate-400 text-xs font-bold flex items-center justify-center gap-2 transition-all">
                    <span>💳</span>
                    <span>Bank Card</span>
                </button>
            </div>

            <!-- Alert Box -->
            <div id="alert-box" class="hidden rounded-xl p-3.5 text-xs font-medium border"></div>

            <!-- MOBILE MONEY FORM -->
            <form id="form-momo" onsubmit="submitMobileMoney(event)" class="space-y-3.5">
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Country</label>
                        <select id="momo-country" onchange="updateNetworks()" class="input-dark w-full rounded-xl px-3 py-2.5 text-xs font-medium">
                            <option value="254">🇰🇪 Kenya (+254)</option>
                            <option value="256">🇺🇬 Uganda (+256)</option>
                            <option value="255">🇹🇿 Tanzania (+255)</option>
                            <option value="250">🇷🇼 Rwanda (+250)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Network</label>
                        <select id="momo-network" class="input-dark w-full rounded-xl px-3 py-2.5 text-xs font-medium">
                            <option value="MPESA">M-Pesa</option>
                            <option value="AIRTEL">Airtel Money</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Mobile Money Number</label>
                    <input type="tel" id="momo-phone" value="{{ $sub->phone }}" placeholder="e.g. 0712345678" required class="input-dark w-full rounded-xl px-3.5 py-3 text-sm font-semibold tracking-wide">
                </div>

                <button type="submit" id="btn-momo" class="w-full py-3.5 rounded-2xl bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-400 hover:to-orange-400 text-slate-950 font-extrabold text-sm shadow-lg shadow-amber-500/20 transition-all">
                    Pay {{ $sub->currency }} {{ number_format($sub->amount, 0) }} & Unlock
                </button>
            </form>

            <!-- CARD FORM -->
            <form id="form-card" onsubmit="submitCard(event)" class="hidden space-y-3.5">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Card Number (Visa / Mastercard)</label>
                    <input type="text" id="card-number" placeholder="0000 0000 0000 0000" maxlength="19" required oninput="formatCardNumber(this)" class="input-dark w-full rounded-xl px-3.5 py-3 text-sm font-mono tracking-wider">
                </div>

                <div class="grid grid-cols-3 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Exp Month</label>
                        <input type="text" id="card-month" placeholder="MM" maxlength="2" required class="input-dark w-full rounded-xl px-3 py-2.5 text-sm font-mono text-center">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Exp Year</label>
                        <input type="text" id="card-year" placeholder="YY" maxlength="2" required class="input-dark w-full rounded-xl px-3 py-2.5 text-sm font-mono text-center">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">CVV</label>
                        <input type="password" id="card-cvv" placeholder="123" maxlength="4" required class="input-dark w-full rounded-xl px-3 py-2.5 text-sm font-mono text-center">
                    </div>
                </div>

                <button type="submit" id="btn-card" class="w-full py-3.5 rounded-2xl bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-400 hover:to-orange-400 text-slate-950 font-extrabold text-sm shadow-lg shadow-amber-500/20 transition-all">
                    Pay {{ $sub->currency }} {{ number_format($sub->amount, 0) }} by Card
                </button>
            </form>
        </div>

        <!-- Waiting / Polling State -->
        <div id="polling-container" class="hidden py-6 text-center space-y-4">
            <div class="w-12 h-12 rounded-full border-4 border-amber-500/30 border-t-amber-400 animate-spin mx-auto"></div>
            <h3 id="polling-title" class="text-base font-extrabold text-white">Check Your Phone</h3>
            <p id="polling-msg" class="text-xs text-slate-300 max-w-xs mx-auto leading-relaxed">
                A payment prompt has been sent to your phone. Enter your PIN to unlock VIP immediately.
            </p>
            <button type="button" onclick="resetForm()" class="text-[11px] text-amber-400 underline font-semibold pt-2">
                Change number or payment method
            </button>
        </div>

        <!-- Success State -->
        <div id="success-container" class="hidden py-8 text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-500/20 border border-emerald-500/40 text-emerald-400 flex items-center justify-center mx-auto text-3xl font-bold">
                ✓
            </div>
            <h2 class="text-xl font-extrabold text-white">VIP Pass Unlocked!</h2>
            <p class="text-xs text-slate-300 max-w-xs mx-auto leading-relaxed">
                Payment confirmed! Switch back to the MovieCat app — your Offline Vault is now unlocked.
            </p>
            <button type="button" onclick="window.close()" class="w-full py-3.5 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-extrabold text-sm transition-all">
                Return to MovieCat App
            </button>
        </div>
    @endif

    <!-- Footer Security Note -->
    <div class="pt-3 border-t border-white/10 flex items-center justify-between text-[10px] text-slate-500">
        <span>🔒 256-Bit AES-GCM Encrypted</span>
        <span>Flutterwave v4 • Ref: {{ $sub->reference }}</span>
    </div>
</div>

<script>
const processUrl = "{{ url('/checkout/flutterwave/' . $sub->reference . '/process') }}";
const queryUrl = "{{ url('/api/v1/subscription/query?reference=' . urlencode($sub->reference)) }}";
let pollTimer = null;

function switchMethod(method) {
    const tabMomo = document.getElementById('tab-momo');
    const tabCard = document.getElementById('tab-card');
    const formMomo = document.getElementById('form-momo');
    const formCard = document.getElementById('form-card');
    hideAlert();

    if (method === 'mobile_money') {
        tabMomo.className = 'tab-active py-2.5 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-2 transition-all';
        tabCard.className = 'py-2.5 px-3 rounded-xl border border-white/10 text-slate-400 text-xs font-bold flex items-center justify-center gap-2 transition-all';
        formMomo.classList.remove('hidden');
        formCard.classList.add('hidden');
    } else {
        tabCard.className = 'tab-active py-2.5 px-3 rounded-xl border text-xs font-bold flex items-center justify-center gap-2 transition-all';
        tabMomo.className = 'py-2.5 px-3 rounded-xl border border-white/10 text-slate-400 text-xs font-bold flex items-center justify-center gap-2 transition-all';
        formCard.classList.remove('hidden');
        formMomo.classList.add('hidden');
    }
}

function updateNetworks() {
    const country = document.getElementById('momo-country').value;
    const netSelect = document.getElementById('momo-network');
    netSelect.innerHTML = '';
    const map = {
        '254': [['MPESA', 'M-Pesa (Safaricom)'], ['AIRTEL', 'Airtel Money']],
        '256': [['MTN', 'MTN Mobile Money'], ['AIRTEL', 'Airtel Money']],
        '255': [['MPESA', 'Vodacom M-Pesa'], ['AIRTEL', 'Airtel Money'], ['TIGO', 'Tigo Pesa']],
        '250': [['MTN', 'MTN Mobile Money'], ['AIRTEL', 'Airtel Money']]
    };
    (map[country] || map['254']).forEach(([val, label]) => {
        const opt = document.createElement('option');
        opt.value = val;
        opt.textContent = label;
        netSelect.appendChild(opt);
    });
}

function formatCardNumber(input) {
    let v = input.value.replace(/\D/g, '').substring(0, 19);
    input.value = v.replace(/(.{4})/g, '$1 ').trim();
}

function showAlert(msg, isError = true) {
    const box = document.getElementById('alert-box');
    box.textContent = msg;
    box.className = isError
        ? 'rounded-xl p-3.5 text-xs font-medium border bg-rose-500/15 border-rose-500/40 text-rose-300'
        : 'rounded-xl p-3.5 text-xs font-medium border bg-emerald-500/15 border-emerald-500/40 text-emerald-300';
    box.classList.remove('hidden');
}

function hideAlert() {
    const box = document.getElementById('alert-box');
    if (box) box.classList.add('hidden');
}

function resetForm() {
    if (pollTimer) clearInterval(pollTimer);
    document.getElementById('polling-container').classList.add('hidden');
    document.getElementById('checkout-form-container').classList.remove('hidden');
}

function startPollingStatus() {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(async () => {
        try {
            const res = await fetch(queryUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (data && data.paid) {
                clearInterval(pollTimer);
                document.getElementById('polling-container').classList.add('hidden');
                document.getElementById('checkout-form-container').classList.add('hidden');
                document.getElementById('success-container').classList.remove('hidden');
            }
        } catch (e) {}
    }, 2200);
}

async function submitMobileMoney(e) {
    e.preventDefault();
    hideAlert();
    const btn = document.getElementById('btn-momo');
    const oldText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Sending Payment Prompt...';

    try {
        const res = await fetch(processUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                payment_type: 'mobile_money',
                country_code: document.getElementById('momo-country').value,
                network: document.getElementById('momo-network').value,
                phone: document.getElementById('momo-phone').value
            })
        });
        const data = await res.json();
        if (!data.success) {
            showAlert(data.message || 'Could not initiate mobile money payment.');
            btn.disabled = false;
            btn.textContent = oldText;
            return;
        }

        if (data.status === 'redirect' && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
        }

        document.getElementById('checkout-form-container').classList.add('hidden');
        document.getElementById('polling-container').classList.remove('hidden');
        document.getElementById('polling-msg').textContent = data.message || 'Check your phone and enter your Mobile Money PIN to complete payment.';
        startPollingStatus();
    } catch (err) {
        showAlert('Network error occurred. Please check your connection and try again.');
    } finally {
        btn.disabled = false;
        btn.textContent = oldText;
    }
}

async function submitCard(e) {
    e.preventDefault();
    hideAlert();
    const btn = document.getElementById('btn-card');
    const oldText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Encrypting & Authorizing Card...';

    try {
        const res = await fetch(processUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                payment_type: 'card',
                card_number: document.getElementById('card-number').value.replace(/\D/g, ''),
                expiry_month: document.getElementById('card-month').value.trim(),
                expiry_year: document.getElementById('card-year').value.trim(),
                cvv: document.getElementById('card-cvv').value.trim()
            })
        });
        const data = await res.json();
        if (!data.success) {
            showAlert(data.message || 'Card authorization failed.');
            btn.disabled = false;
            btn.textContent = oldText;
            return;
        }

        if (data.status === 'completed') {
            document.getElementById('checkout-form-container').classList.add('hidden');
            document.getElementById('success-container').classList.remove('hidden');
            return;
        }

        if (data.status === 'redirect' && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
        }

        document.getElementById('checkout-form-container').classList.add('hidden');
        document.getElementById('polling-container').classList.remove('hidden');
        document.getElementById('polling-title').textContent = 'Verifying Card Payment';
        document.getElementById('polling-msg').textContent = data.message || 'Confirming transaction with your card issuer...';
        startPollingStatus();
    } catch (err) {
        showAlert('Network error occurred. Please try again.');
    } finally {
        btn.disabled = false;
        btn.textContent = oldText;
    }
}
</script>
</body>
</html>
