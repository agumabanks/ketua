@extends('include.app')

@section('content')
    <div class="card mt-3">
        <div class="card-header">
            <h4>Admin Activity Log</h4>
        </div>
        <div class="card-body">

            {{-- Filters --}}
            <form method="GET" action="{{ route('adminActivityLog.index') }}" class="form-inline mb-3">
                <div class="form-group mr-2 mb-2">
                    <input type="text" name="action" class="form-control" placeholder="Filter by action (e.g. user.block)"
                           value="{{ $filter['action'] ?? '' }}">
                </div>
                <div class="form-group mr-2 mb-2">
                    <input type="text" name="search" class="form-control" placeholder="Search admin / description / target"
                           value="{{ $filter['search'] ?? '' }}">
                </div>
                <button type="submit" class="btn btn-primary mb-2">Filter</button>
                <a href="{{ route('adminActivityLog.index') }}" class="btn btn-light mb-2 ml-1">Reset</a>
            </form>

            <div class="table-responsive">
                <table class="table table-striped" id="activityLogTable">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Admin</th>
                            <th>Action</th>
                            <th>Target</th>
                            <th>Description</th>
                            <th>IP</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr data-id="{{ $log->id }}">
                                <td>{{ $log->created_at ? \Carbon\Carbon::parse($log->created_at)->format('M j, Y H:i') : '—' }}</td>
                                <td>{{ $log->admin_user ?? '—' }}</td>
                                <td><span class="badge badge-info">{{ $log->action }}</span></td>
                                <td>
                                    @if($log->target_type)
                                        {{ $log->target_type }}#{{ $log->target_id }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $log->description ?? '—' }}</td>
                                <td>{{ $log->ip_address ?? '—' }}</td>
                                <td>
                                    <button class="btn btn-sm btn-danger delete-log-btn" data-id="{{ $log->id }}">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No activity logged yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->links() }}
        </div>
    </div>

    <input type="hidden" value="{{ rtrim(config('app.url'), '/') . '/' }}" id="appUrl">
@endsection

@section('header')
    <script src="{{ asset('asset/script/adminActivityLog.js') }}"></script>
@endsection
