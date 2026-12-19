@extends('include.app')
@section('header')
    <script src="{{ asset('asset/script/liveApplication.js') }}"></script>
@endsection
@section('content')
<div class="alert alert-info">Current Earn applications, including live hosting, are reviewed in <a href="{{ route('earnings.applications') }}">Earning applications</a>. This page contains older live requests.</div>


<div class="card tierA-card">
    <div class="tierA-hero">
        <div>
            <h4>{{ __('app.Live_applications') }}</h4>
            <p>Users applying to go live — approve or reject requests</p>
        </div>
    </div>
    <div class="card-body tierA-body">
        <table class="table w-100" id="liveApplicationTable">
            <thead>
                <tr>
                    <th> {{ __('app.User_Image') }}</th>
                    <th> {{ __('app.User') }}</th>
                    <th> {{ __('app.Languages') }}</th>
                    <th width="200px" style="text-align: right"> {{ __('app.Action') }}</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

@endsection