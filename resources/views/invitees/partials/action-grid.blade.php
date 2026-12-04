@if (count($actions))
    <nav id="{{ $groupId }}" aria-label="{{ str_replace('-', ' ', $groupId) }}" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
        @foreach ($actions as $action)
            @php
                $tileStyle = 'display:flex;flex:1 1 calc((100% - 18px)/4);min-width:64px;max-width:100%;min-height:66px;align-items:center;justify-content:flex-start;flex-direction:column;gap:5px;text-align:center;padding:3px 1px;color:#213B73;font-size:12px;line-height:1.2;font-weight:600;overflow-wrap:anywhere;background:transparent;border:0;text-decoration:none';
                $iconStyle = 'display:flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:12px;background:'.(!empty($action['primary']) || !empty($action['active']) ? '#213B73;color:white' : (!empty($accent) ? '#FFF5E8;color:#9A5709' : '#F1F5F9;color:#213B73'));
            @endphp
            @if ($preview ?? false)
                <button type="button" style="{{ $tileStyle }}" @if(isset($action['section'])) x-on:click="section = @js($action['section'])" @else disabled @endif>
            @elseif (!empty($action['calendar']))
                <button type="button" id="calendar-open" aria-haspopup="dialog" aria-controls="calendar-options" style="{{ $tileStyle }}">
            @else
                <a href="{{ $action['href'] }}" style="{{ $tileStyle }}" @if(!empty($action['external'])) target="_blank" rel="noopener noreferrer" @endif @if(!empty($action['active'])) aria-current="page" @endif>
            @endif
                <span style="{{ $iconStyle }}">@include('invitees.partials.outline-icon', ['iconName'=>$action['icon']])</span>
                <span>{{ $action['label'] }}</span>
            @if (($preview ?? false) || !empty($action['calendar'])) </button> @else </a> @endif
        @endforeach
    </nav>
@endif
