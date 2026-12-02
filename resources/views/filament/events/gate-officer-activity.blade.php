<div style="display:grid;gap:10px">
    @forelse ($officers as $officer)
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #94a3b833;padding:10px 0">
            <div style="min-width:0;overflow-wrap:anywhere">
                <div style="font-weight:600">{{ $officer['name'] }}</div>
                <div style="font-size:12px;opacity:.75">{{ $officer['entrance'] ?: 'No entrance assigned' }} · {{ $officer['revoked'] ? 'Revoked' : 'Active' }}</div>
            </div>
            <div style="text-align:right;flex-shrink:0">
                <div style="font-weight:600">{{ number_format($officer['guests']) }} guests</div>
                <div style="font-size:12px;opacity:.75">{{ number_format($officer['cards']) }} cards</div>
            </div>
        </div>
    @empty
        <p style="font-size:14px;opacity:.75">No individual scanner officers have been created for this event.</p>
    @endforelse
    <p style="font-size:12px;opacity:.75">General shared links and logged-in users without individual officer links are not included in these figures.</p>
</div>
