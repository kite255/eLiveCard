@if (count($actions))
    @php
        $singleRow = count($actions) === 1 && !in_array($groupId, ['primary-actions', 'preview-primary-actions'], true);
    @endphp
    <nav id="{{ $groupId }}" aria-label="{{ str_replace('-', ' ', $groupId) }}" data-action-layout="{{ $singleRow ? 'row' : 'grid' }}" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
        @foreach ($actions as $action)
            @php
                $tileStyle = 'display:flex;flex:1 1 calc((100% - 18px)/4);min-width:64px;max-width:100%;min-height:70px;align-items:center;justify-content:flex-start;flex-direction:column;gap:5px;text-align:center;padding:3px 1px;color:#213B73;font-size:12px;line-height:1.2;font-weight:600;overflow-wrap:anywhere;background:transparent;border:0;text-decoration:none';
                if ($singleRow) $tileStyle = 'display:flex;width:100%;min-width:0;min-height:44px;align-items:center;gap:10px;text-align:left;padding:0;color:#213B73;font-size:13px;font-weight:600;overflow-wrap:anywhere;background:transparent;border:0;text-decoration:none';
                $uniform = in_array($groupId, ['primary-actions', 'preview-primary-actions'], true);
                $iconStyle = 'display:flex;align-items:center;justify-content:center;flex-shrink:0;width:'.($singleRow ? '36' : ($uniform ? '48' : '44')).'px;height:'.($singleRow ? '36' : ($uniform ? '48' : '44')).'px;border-radius:12px;background:'.($uniform ? '#EFF3F9;color:#213B73' : (!empty($action['primary']) || !empty($action['active']) ? '#213B73;color:white' : (!empty($accent) ? '#FFF5E8;color:#9A5709' : '#F1F5F9;color:#213B73')));
            @endphp
            @if ($preview ?? false)
                <button type="button" style="{{ $tileStyle }}" @if(isset($action['section'])) x-on:click="section = @js($action['section'])" @else disabled @endif>
            @elseif (!empty($action['calendar']))
                <button type="button" id="calendar-open" aria-haspopup="dialog" aria-controls="calendar-options" style="{{ $tileStyle }}">
            @else
                <a href="{{ $action['href'] }}" style="{{ $tileStyle }}" @if(!empty($action['external'])) target="_blank" rel="noopener noreferrer" @endif @if(!empty($action['active'])) aria-current="page" @endif>
            @endif
                <span style="{{ $iconStyle }}">@include('invitees.partials.outline-icon', ['iconName'=>$action['icon'], 'iconSize'=>$uniform ? 22 : 16])</span>
                <span style="min-width:0;{{ $singleRow ? 'flex:1' : '' }}">{{ $action['label'] }}</span>
                @if ($singleRow)<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="1.7" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>@endif
            @if (($preview ?? false) || !empty($action['calendar'])) </button> @else </a> @endif
        @endforeach
    </nav>
@endif
