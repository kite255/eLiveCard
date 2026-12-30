<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Contribution receipt - eLive Card</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f8fafc;color:#111827;font:16px/1.55 system-ui,sans-serif;padding:24px 12px}
main{max-width:540px;margin:auto;border:1px solid #e2e8f0;border-radius:16px;background:#fff;overflow:hidden}
header{background:#213B73;color:#fff;padding:24px;text-align:center}header img{max-width:180px;width:75%;height:auto}h1{font-size:22px;margin:12px 0 0}
section{padding:24px}.total{text-align:center;padding:18px;background:#f0fdf4;color:#166534;border-radius:12px}
.total strong{display:block;font-size:30px;overflow-wrap:anywhere}dl{margin:20px 0}dt{color:#64748b;font-size:13px}dd{margin:0 0 12px;font-weight:600;overflow-wrap:anywhere}
button{width:100%;border:0;background:#213B73;color:white;padding:12px;border-radius:8px;font:inherit;font-weight:600;cursor:pointer}
footer{font-size:13px;color:#64748b;text-align:center;margin-top:16px}
@media print{body{background:white;padding:0}main{border:none;max-width:none}header{background:white;color:#213B73}header img{display:none}button{display:none}.total{background:white;border:1px solid #cbd5e1}}
</style>
</head>
<body><main>
<header><img src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card"><h1>Contribution Receipt</h1></header>
<section>
<div class="total">Verified payment<strong>TZS {{ number_format($payment->amount) }}</strong></div>
<dl>
<dt>Receipt number</dt><dd>REC-{{ str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT) }}</dd>
<dt>Campaign</dt><dd>{{ $payment->campaign->name }}</dd>
<dt>Contributor</dt><dd>{{ $payment->recipient->name }}</dd>
<dt>Payment date</dt><dd>{{ $payment->payment_date->format('d M Y') }}</dd>
<dt>Payment method</dt><dd>{{ \App\Models\ContributionPayment::methods()[$payment->method] ?? $payment->method }}</dd>
<dt>Verified at</dt><dd>{{ $payment->verified_at?->format('d M Y H:i') ?? '—' }}</dd>
</dl>
<button type="button" onclick="window.print()">Print / Save as PDF</button>
<footer>Thank you for your contribution. This receipt records a verified payment at the time of issue; a later reversal invalidates it.</footer>
</section></main></body></html>