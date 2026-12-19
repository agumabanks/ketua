@extends('include.app')
@section('content')
<div class="aw-heading"><div><span class="aw-kicker">Clients</span><h1>Client list</h1><p>Basic client information only — {{ number_format($totalClients) }} real clients. Demo profiles are excluded.</p></div><div class="aw-actions"><a class="btn btn-primary" href="{{ route('marketing.dashboard') }}">Growth dashboard</a></div></div>

<section class="aw-panel"><div class="aw-panel-body">
<form method="get" action="{{ route('marketing.clients') }}" class="form-inline" style="gap:8px;flex-wrap:wrap;">
    <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" class="form-control" placeholder="Search name, username or ID" maxlength="100" style="min-width:220px;">
    <select name="signup" class="form-control" aria-label="Signup method">
        <option value="all" @selected(($filter['signup'] ?? 'all') === 'all')>All signup methods</option>
        @foreach(['1'=>'Google','2'=>'Apple','3'=>'Facebook','4'=>'Email / Phone','phone'=>'Phone'] as $value=>$label)
        <option value="{{ $value }}" @selected(($filter['signup'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="gender" class="form-control" aria-label="Gender">
        <option value="all" @selected(($filter['gender'] ?? 'all') === 'all')>All genders</option>
        <option value="1" @selected(($filter['gender'] ?? '') === '1')>Male</option>
        <option value="2" @selected(($filter['gender'] ?? '') === '2')>Female</option>
    </select>
    <select name="country" class="form-control" aria-label="Country">
        <option value="">All countries</option>
        @foreach($countries as $row)
        <option value="{{ $row['label'] }}" @selected(($filter['country'] ?? '') === $row['label'])>{{ $row['label'] }} ({{ $row['total'] }})</option>
        @endforeach
    </select>
    <button type="submit" class="btn btn-primary">Search</button>
    <a class="btn btn-light" href="{{ route('marketing.clients') }}">Clear</a>
</form>
</div></section>

<section class="aw-panel"><div class="aw-table-wrap"><table class="aw-table">
<thead><tr><th>#</th><th>Client</th><th>Gender</th><th>Country</th><th>City</th><th>Signed up via</th><th>Device</th><th>Photo</th><th>Joined</th></tr></thead>
<tbody>
@forelse($clients as $client)
<tr>
    <td>{{ $client->id }}</td>
    <td><strong>{{ $client->fullname ?: 'Unnamed user' }}</strong>@if($client->username)<br><small style="color:#8a97a9;">&#64;{{ $client->username }}</small>@endif</td>
    <td>{{ \App\Http\Controllers\MarketingController::genderLabel($client->gender) }}</td>
    <td>{{ $client->country ?: '—' }}</td>
    <td>{{ $client->city ?: '—' }}</td>
    <td>{{ \App\Http\Controllers\MarketingController::loginTypeLabel($client->login_type) }}</td>
    <td>{{ \App\Http\Controllers\MarketingController::deviceLabel($client->device_type) }}</td>
    <td>{{ $client->images_count > 0 ? 'Yes' : 'No' }}</td>
    <td style="white-space:nowrap;">{{ $client->created_at ? \Carbon\Carbon::parse($client->created_at, 'UTC')->setTimezone('Africa/Kampala')->format('d M Y') : 'Before tracking' }}</td>
</tr>
@empty
<tr><td colspan="9" class="aw-empty">No clients match. Try clearing the filters.</td></tr>
@endforelse
</tbody></table></div>
<div class="aw-panel-body">{{ $clients->links() }}</div>
</section>
<p style="color:#8a97a9;">Marketing view: names, usernames and signup basics only. Email addresses, phone numbers, wallets and account controls are hidden from this account.</p>
@endsection
