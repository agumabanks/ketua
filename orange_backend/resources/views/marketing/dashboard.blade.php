@extends('include.app')
@section('content')
<div class="aw-heading"><div><span class="aw-kicker">Client growth</span><h1>New clients</h1><p>Are we getting new customers? This page answers that at a glance.</p></div><div class="aw-actions"><a class="btn btn-primary" href="{{ route('marketing.clients') }}">View clients</a></div></div>

<div class="aw-stats">
    <div class="aw-stat"><span class="aw-stat-top">Total clients <i class="fas fa-users" aria-hidden="true"></i></span><strong>{{ number_format($totalClients) }}</strong><small>Real accounts (demo profiles excluded)</small></div>
    <div class="aw-stat"><span class="aw-stat-top">New today <i class="fas fa-user-plus" aria-hidden="true"></i></span><strong>{{ number_format($newToday) }}</strong><small>Joined today (EAT)</small></div>
    <div class="aw-stat"><span class="aw-stat-top">Last 7 days <i class="fas fa-calendar-week" aria-hidden="true"></i></span><strong>{{ number_format($newLast7) }}</strong><small>Previous 7 days: {{ number_format($newPrior7) }}</small></div>
    <div class="aw-stat"><span class="aw-stat-top">Last 30 days <i class="fas fa-calendar-alt" aria-hidden="true"></i></span><strong>{{ number_format($newLast30) }}</strong><small>Previous 30 days: {{ number_format($newPrior30) }}</small></div>
</div>

@if($undatedClients > 0)
<section class="aw-panel"><div class="aw-panel-body"><p class="mb-0"><strong>Note on older signups:</strong> {{ number_format($undatedClients) }} of {{ number_format($totalClients) }} clients joined before signup dates were recorded, so they cannot be placed on the daily / weekly / monthly trend above. Dates are now recorded for every new signup, so from today the “new clients” numbers above are exact.</p></div></section>
@endif

<section class="aw-panel"><div class="aw-panel-head"><div><h2>New clients — last 14 days</h2><p>Real accounts only. EAT calendar days.</p></div></div><div class="aw-panel-body">
@php $maxDaily = max(1, max(array_column($daily, 'count'))); @endphp
<div style="display:flex;align-items:flex-end;gap:6px;height:160px;border-bottom:1px solid #e3e6f0;padding-top:8px;">
@foreach($daily as $d)
<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;" title="{{ $d['label'] }}: {{ $d['count'] }} new">
<span style="font-size:12px;color:#34395e;">{{ $d['count'] ?: '' }}</span>
<div style="width:100%;max-width:34px;background:#6777ef;border-radius:4px 4px 0 0;height:{{ max(2, round($d['count'] / $maxDaily * 110)) }}px;"></div>
</div>
@endforeach
</div>
<div style="display:flex;gap:6px;margin-top:6px;">
@foreach($daily as $d)<div style="flex:1;text-align:center;font-size:10px;color:#8a97a9;">{{ \Carbon\Carbon::parse($d['date'])->format('d') }}<br>{{ \Carbon\Carbon::parse($d['date'])->format('M') }}</div>@endforeach
</div>
</div></section>

<div class="aw-columns">
<section class="aw-panel"><div class="aw-panel-head"><div><h2>How clients sign up</h2><p>All real clients</p></div></div><div class="aw-panel-body">
@if($signupMethods)
<table class="aw-table"><tbody>
@foreach($signupMethods as $row)<tr><td>{{ $row['label'] }}</td><td style="text-align:right;font-weight:600;">{{ number_format($row['total']) }}</td><td style="text-align:right;color:#8a97a9;">{{ $totalClients ? round($row['total'] / $totalClients * 100, 1) : 0 }}%</td></tr>@endforeach
</tbody></table>
@else<p class="aw-empty">No signups yet.</p>@endif
<h3 class="mt-4" style="font-size:14px;">Device</h3>
<table class="aw-table"><tbody>
@foreach($deviceTypes as $row)<tr><td>{{ $row['label'] }}</td><td style="text-align:right;font-weight:600;">{{ number_format($row['total']) }}</td><td style="text-align:right;color:#8a97a9;">{{ $totalClients ? round($row['total'] / $totalClients * 100, 1) : 0 }}%</td></tr>@endforeach
</tbody></table>
</div></section>

<section class="aw-panel"><div class="aw-panel-head"><div><h2>Audience</h2><p>All real clients</p></div></div><div class="aw-panel-body">
<h3 style="font-size:14px;">Gender</h3>
<table class="aw-table"><tbody>
@foreach($genders as $label => $count)<tr><td>{{ $label }}</td><td style="text-align:right;font-weight:600;">{{ number_format($count) }}</td></tr>@endforeach
</tbody></table>
<h3 class="mt-4" style="font-size:14px;">Top countries</h3>
@if($countries)<table class="aw-table"><tbody>
@foreach($countries as $row)<tr><td>{{ $row['label'] }}</td><td style="text-align:right;font-weight:600;">{{ number_format($row['total']) }}</td></tr>@endforeach
</tbody></table>@else<p class="aw-empty">Not recorded.</p>@endif
<h3 class="mt-4" style="font-size:14px;">Top cities</h3>
@if($cities)<table class="aw-table"><tbody>
@foreach($cities as $row)<tr><td>{{ $row['label'] }}</td><td style="text-align:right;font-weight:600;">{{ number_format($row['total']) }}</td></tr>@endforeach
</tbody></table>@else<p class="aw-empty">Not recorded.</p>@endif
</div></section>
</div>

<section class="aw-panel"><div class="aw-panel-head"><div><h2>Profile quality</h2><p>How complete the client base is</p></div></div><div class="aw-panel-body">
<table class="aw-table"><tbody>
<tr><td>Clients with a profile photo</td><td style="text-align:right;font-weight:600;">{{ number_format($withPhoto) }} <span style="color:#8a97a9;font-weight:400;">({{ $totalClients ? round($withPhoto / $totalClients * 100, 1) : 0 }}%)</span></td></tr>
<tr><td>Identity-verified clients</td><td style="text-align:right;font-weight:600;">{{ number_format($verifiedClients) }} <span style="color:#8a97a9;font-weight:400;">({{ $totalClients ? round($verifiedClients / $totalClients * 100, 1) : 0 }}%)</span></td></tr>
</tbody></table>
<p style="color:#8a97a9;margin-top:10px;">You see basic client information only (name, username, gender, country, city and how they signed up). Contact details, wallets and account controls are not shown to marketing accounts.</p>
</div></section>
@endsection
