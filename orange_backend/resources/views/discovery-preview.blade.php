@extends('include.app')
@section('content')
<div class="container py-4">
    <a href="{{ route('viewUserDetails', $id) }}">Back to user #{{ $id }}</a>
    <div class="card mt-3">
        <div class="card-body">
            <h1 class="h4">Discovery for user #{{ $id }}</h1>
            @if ($errors->any())
                <p class="alert alert-warning" role="alert">{{ $errors->first() }}</p>
            @endif
            @if ($receipt = session('discovery_receipt'))
                <p class="alert alert-success" role="status">Replay enabled for up to {{ $receipt['eligible_count'] }} profiles.
                    Audit reference {{ $receipt['request_id'] }}.</p>
            @endif
            <p>{{ $preview['ordinary_count'] }} profiles currently eligible · {{ $preview['eligible_count'] }} eligible past passes</p>
            <p>Saved location · {{ $preview['has_location'] ? 'Available' : 'Unavailable' }}</p>
            <p>Last reset (UTC) · {{ $preview['last_reset'] ?? 'None' }}</p>
            @if ($preview['location_required'])
                <p>Ask this user to update their location to continue.</p>
            @elseif ($preview['cooldown'])
                <p>Wait 24 hours after the last reset before requesting another.</p>
            @elseif (!$preview['eligible_count'])
                <p>No previous passes currently meet the discovery rules.</p>
            @else
                <p>On compatible apps, the viewer can revisit up to {{ $preview['eligible_count'] }} previously passed profiles for seven days. Likes, matches, blocks, and paid allowances stay unchanged.</p>
                <form method="post" action="{{ route('discovery.reset', $id) }}">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ $preview['request_id'] }}">
                    <input type="hidden" name="preview_token" value="{{ $preview['preview_token'] }}">
                    <label for="reason">Reason</label>
                    <select class="form-control mb-3" id="reason" name="reason" required>
                        <option value="">Select a reason</option>
                        <option value="user_requested">User requested a reset</option>
                        <option value="authorized_support">Documented support authorization</option>
                    </select>
                    <label class="d-block mb-3"><input type="checkbox" name="confirmed" value="1" required> I confirm this reset is authorized for user #{{ $id }}.</label>
                    <button class="btn btn-primary" type="submit">Reset passed profiles</button>
                </form>
            @endif
            <a class="d-inline-block mt-3" href="{{ route('discovery.preview', $id) }}">Refresh preview</a>
        </div>
    </div>
</div>
@endsection
