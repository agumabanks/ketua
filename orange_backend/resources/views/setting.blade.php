@extends('include.app')
@section('header')
<script src="{{ asset('asset/script/setting.js') }}?v=20261203-security"></script>
<style nonce="{{ $cspNonce ?? '' }}">
    .ketua-control-center{border:1px solid rgba(17,24,39,.08);border-radius:1rem;background:linear-gradient(135deg,#101827 0%,#1f3a5f 100%);color:#fff;box-shadow:0 12px 32px rgba(15,23,42,.16)}
    .ketua-control-center .kcc-muted{color:rgba(255,255,255,.72)}
    .kcc-status{display:inline-flex;align-items:center;gap:.45rem;padding:.3rem .65rem;border-radius:999px;background:rgba(34,197,94,.16);color:#bbf7d0;font-size:.78rem;font-weight:600}
    .kcc-status:before{content:"";width:.45rem;height:.45rem;border-radius:50%;background:#4ade80;box-shadow:0 0 0 .2rem rgba(74,222,128,.15)}
    .kcc-metric{height:100%;border:1px solid rgba(255,255,255,.12);border-radius:.8rem;background:rgba(255,255,255,.08);padding:.8rem}
    .kcc-metric strong{display:block;font-size:1.15rem;color:#fff}.kcc-metric small{color:rgba(255,255,255,.68)}
    .kcc-action{display:flex;align-items:center;gap:.55rem;min-height:44px;padding:.65rem .8rem;border:1px solid rgba(255,255,255,.16);border-radius:.65rem;color:#fff;text-decoration:none;background:rgba(255,255,255,.06);transition:.15s ease}
    .kcc-action:hover{color:#fff;background:rgba(255,255,255,.16);transform:translateY(-1px)}
    .kcc-action small{display:block;color:rgba(255,255,255,.63)}
    .kcc-filter{max-width:320px;border-radius:999px;border:1px solid rgba(255,255,255,.22);background:rgba(255,255,255,.1);color:#fff}
    .kcc-filter::placeholder{color:rgba(255,255,255,.65)}
    .kcc-risk{border-left:4px solid #f59e0b;background:#fffbeb;color:#78350f}
</style>
@endsection

@section('content')
<a class="btn btn-primary mb-3" href="{{ route('planCatalog') }}">Plans and currencies</a>
<a class="btn btn-dark mb-3 ms-2" href="{{ route('setting.control') }}">Open system control center</a>

<section class="ketua-control-center p-3 p-lg-4 mb-4" aria-labelledby="control-center-title">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <span class="kcc-status">Protected administrator session</span>
            <h1 id="control-center-title" class="h3 mt-2 mb-1 text-white">KETUA system control center</h1>
            <p class="kcc-muted mb-0">Manage product rules, safety, payments, release links and the app economy from one place.</p>
        </div>
        <div class="text-lg-end">
            <label class="visually-hidden" for="kcc-filter">Find a setting</label>
            <input id="kcc-filter" class="form-control kcc-filter" type="search" placeholder="Find a setting…" autocomplete="off">
            <small class="kcc-muted d-block mt-2">Changes are recorded in the administrator activity log.</small>
        </div>
    </div>
    <div class="row g-2 mb-4">
        <div class="col-6 col-lg-3"><div class="kcc-metric"><small>App mode</small><strong>{{ ($appdata->is_dating ?? 0) ? 'Dating' : 'Live / social' }}</strong><small>Primary experience</small></div></div>
        <div class="col-6 col-lg-3"><div class="kcc-metric"><small>SMS registration</small><strong>{{ ($appdata->sms_otp_enabled ?? true) ? 'Protected' : 'Password only' }}</strong><small>Phone verification</small></div></div>
        <div class="col-6 col-lg-3"><div class="kcc-metric"><small>Live streaming</small><strong>{{ config('ketua.live_enabled') ? 'Configured' : 'Standby' }}</strong><small>Provider credentials</small></div></div>
        <div class="col-6 col-lg-3"><div class="kcc-metric"><small>Discovery replay</small><strong>{{ config('discovery.replay_enabled') ? 'Pilot on' : 'Off' }}</strong><small>Admin reset safety gate</small></div></div>
    </div>
    <div class="row g-2">
        @php
            $kccActions = [
                ['label'=>'System controls','help'=>'Health, switches and audit trail','href'=>Route::has('setting.control') ? route('setting.control') : route('setting'),'icon'=>'⚙️'],
                ['label'=>'Payment operations','help'=>'Provider routing and reconciliation','href'=>Route::has('payments.admin') ? route('payments.admin') : url('/payment-operations'),'icon'=>'💳'],
                ['label'=>'User accounts','help'=>'Access, reports and profile controls','href'=>Route::has('users') ? route('users') : url('/users'),'icon'=>'👥'],
                ['label'=>'Plans and currencies','help'=>'Catalog, prices and supported money','href'=>route('planCatalog'),'icon'=>'◈'],
                ['label'=>'Gifts and rewards','help'=>'Manage virtual economy items','href'=>route('gifts'),'icon'=>'🎁'],
                ['label'=>'Activity audit','help'=>'Review who changed what and when','href'=>Route::has('adminActivityLog.index') ? route('adminActivityLog.index') : route('setting'),'icon'=>'🧾'],
            ];
        @endphp
        @foreach($kccActions as $action)
            <div class="col-12 col-md-6 col-xl-3"><a class="kcc-action" href="{{ $action['href'] }}"><span aria-hidden="true">{{ $action['icon'] }}</span><span><strong>{{ $action['label'] }}</strong><small>{{ $action['help'] }}</small></span></a></div>
        @endforeach
    </div>
</section>

<div class="kcc-risk rounded p-3 mb-3" role="note">
    <strong>High-impact controls</strong>
    <span class="d-block small">Payment routing, discovery replay, fake-user visibility, pricing and live access affect users immediately. Use a reason, check the audit trail and verify on a test account before enabling a production change.</span>
</div>

<section class="card mb-4" aria-labelledby="system-control-heading">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><h2 id="system-control-heading" class="h5 mb-0">Operational controls</h2><small class="text-muted">Emergency switches are stored server-side and every change is audited.</small></div>
        <span class="badge {{ ($controlHealth['database'] ?? false) ? 'text-bg-success' : 'text-bg-danger' }}">{{ ($controlHealth['database'] ?? false) ? 'Database healthy' : 'Database unavailable' }}</span>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @foreach($controlDefinitions as $controlKey => $controlDefinition)
                <div class="col-12 col-md-6">
                    <form method="post" action="{{ route('setting.control-center.update') }}" class="border rounded p-3 h-100 system-control-form">
                        @csrf
                        <input type="hidden" name="key" value="{{ $controlKey }}">
                        <div class="d-flex justify-content-between gap-2"><strong>{{ $controlDefinition['label'] }}</strong><span class="small text-muted">{{ ($controlDefinition['type'] ?? 'string') === 'boolean' ? (($systemControls[$controlKey] ?? false) ? 'ON' : 'OFF') : 'Text' }}</span></div>
                        @if(($controlDefinition['type'] ?? 'string') === 'boolean')
                            <input type="hidden" name="value" value="{{ ($systemControls[$controlKey] ?? false) ? 'false' : 'true' }}">
                            <p class="small text-muted mb-2">{{ $controlKey === 'maintenance_mode' ? 'Pause new activity while preserving existing status and support access.' : 'Apply this control to new requests only where the service supports it.' }}</p>
                            <button class="btn btn-sm {{ ($systemControls[$controlKey] ?? false) ? 'btn-outline-danger' : 'btn-outline-success' }}" name="confirmed" value="1" type="submit">{{ ($systemControls[$controlKey] ?? false) ? 'Disable' : 'Enable' }}</button>
                        @else
                            <input class="form-control form-control-sm my-2" name="value" maxlength="500" value="{{ $systemControls[$controlKey] ?? '' }}" placeholder="Optional message">
                            <button class="btn btn-sm btn-outline-primary" name="confirmed" value="1" type="submit">Save message</button>
                        @endif
                        <input class="form-control form-control-sm mt-2" name="reason" minlength="5" maxlength="255" required placeholder="Reason for this change">
                    </form>
                </div>
            @endforeach
        </div>
        <div class="small text-muted mt-3">PHP {{ $controlHealth['php_version'] ?? PHP_VERSION }} · {{ $controlHealth['app_environment'] ?? 'unknown' }} · Disk {{ $controlHealth['disk_used_percent'] ?? 'unknown' }}%</div>
    </div>
</section>

<form autocomplete="off" class="appdataForm mb-3" action="{{ route('updateAppdata') }}" method="post">
    @csrf

    <div class="row">
        <div class="col-lg-2 mb-2 mb-sm-0">
            <div class="card">
                <div class="card-body p-2">
                    <div class="nav flex-column nav-pills" id="v-pills-tab" role="tablist" aria-orientation="vertical">
                        <a class="main-nav-link fw-normal nav-link active" id="v-pills-general-settings-tab" data-bs-toggle="pill" href="#v-pills-general-settings" role="tab" aria-controls="v-pills-general-settings" aria-selected="true">
                            {{ __('General Settings')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-live-streaming-tab" data-bs-toggle="pill" href="#v-pills-live-streaming" role="tab" aria-controls="v-pills-live-streaming" aria-selected="true">
                            {{ __('Live Streaming')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-pricing-tab" data-bs-toggle="pill" href="#v-pills-pricing" role="tab" aria-controls="v-pills-pricing" aria-selected="true">
                            {{ __('Pricing')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-feature-toggles-tab" data-bs-toggle="pill" href="#v-pills-feature-toggles" role="tab" aria-controls="v-pills-feature-toggles" aria-selected="true">
                            {{ __('Feature Toggles')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-commission-tab" data-bs-toggle="pill" href="#v-pills-commission" role="tab" aria-controls="v-pills-commission" aria-selected="true">
                            {{ __('Commission')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-post-setting-tab" data-bs-toggle="pill" href="#v-pills-post-setting" role="tab" aria-controls="v-pills-post-setting" aria-selected="true">
                            {{ __('Post Setting')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-deep-link-tab" data-bs-toggle="pill" href="#v-pills-deep-link" role="tab" aria-controls="v-pills-deep-link" aria-selected="true">
                            {{ __('Deep Linking')}}
                        </a>
                        <a class="main-nav-link fw-normal nav-link" id="v-pills-change-password-tab" data-bs-toggle="pill" href="#v-pills-change-password" role="tab" aria-controls="v-pills-change-password" aria-selected="true">
                            {{ __('Change Password')}}
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-10">
            <div class="tab-content" id="v-pills-tabContent">
                <div class="tab-pane fade active show" id="v-pills-general-settings" role="tabpanel" aria-labelledby="v-pills-general-settings-tab">
                    <!-- General Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">General Settings</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-3 m-0">
                                    <label>{{ __('app.App_name') }}</label>
                                    <input type="text" class="form-control" name="app_name" id="app_name" value="{{ $appdata->app_name }}" required>
                                </div>
                                <div class="form-group col-md-3 m-0">
                                    <label>{{ __('app.Currency') }}</label>
                                    <input type="text" class="form-control" name="currency" value="{{ $appdata->currency }}" required>
                                </div>
                                <div class="form-group col-md-3 m-0">
                                    <label>{{ __('app.Minimum_Threshold') }}</label>
                                    <input type="text" class="form-control" name="min_threshold" value="{{ $appdata->min_threshold }}" required>
                                </div>
                                <div class="form-group col-md-3 m-0">
                                    <label>{{ __('app.Coin_Rate') }}</label>
                                    <input type="number" step="0.000001" class="form-control" name="coin_rate" value="{{ $appdata->coin_rate }}" required>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-live-streaming" role="tabpanel" aria-labelledby="v-pills-live-streaming-tab">
                    <!-- Live Streaming Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Live Streaming Settings</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-6 m-0">
                                    <label>{{ __('app.Minimum_users_needed') }}</label>
                                    <input type="text" class="form-control" name="min_user_live" value="{{ $appdata->min_user_live }}" required>
                                </div>
                                <div class="form-group col-md-6 m-0">
                                    <label>{{ __('app.Maximum_minutes_for_live') }}</label>
                                    <input type="text" class="form-control" name="max_minute_live" value="{{ $appdata->max_minute_live }}" required>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-pricing" role="tabpanel" aria-labelledby="v-pills-pricing-tab">
                    <!-- Pricing Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Pricing Settings</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label>{{ __('app.Message_price') }}</label>
                                    <input type="number" class="form-control" name="message_price" value="{{ $appdata->message_price }}" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>{{ __('app.Reverse_swipe_price') }}</label>
                                    <input type="number" class="form-control" name="reverse_swipe_price" value="{{ $appdata->reverse_swipe_price }}" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>{{ __('app.Live_watching_price') }}</label>
                                    <input type="number" class="form-control" name="live_watching_price" value="{{ $appdata->live_watching_price }}" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>{{ __('app.new_user_free_coins') }}</label>
                                    <input type="number" class="form-control" name="new_user_free_coins" value="{{ $appdata->new_user_free_coins }}" required>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-feature-toggles" role="tabpanel" aria-labelledby="v-pills-feature-toggles-tab">
                    <!-- Feature Toggles -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Feature Toggles</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="sms_otp_enabled">SMS OTP for phone registration</label>
                                <select class="form-control" name="sms_otp_enabled" id="sms_otp_enabled">
                                    <option value="0" {{ !($appdata->sms_otp_enabled ?? true) ? 'selected' : '' }}>Off</option>
                                    <option value="1" {{ ($appdata->sms_otp_enabled ?? true) ? 'selected' : '' }}>On</option>
                                </select>
                                <p class="small text-muted mt-2">On requires an SMS code for new phone accounts. Off lets people register with their number and password.</p>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-4 m-0">
                                    <label class="d-block">{{ __('app.Dating_or_livestream') }}</label>
                                    <label class="switch ml-1">
                                        <input type="checkbox" name="is_dating" id="is_dating" {{ $appdata->is_dating == 1 ? 'checked' : '' }}>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                                <div class="form-group col-md-4 m-0">
                                    <label class="d-block">{{ __('app.socialMedia') }}</label>
                                    <label class="switch ml-1">
                                        <input type="checkbox" name="is_social_media" id="is_social_media" {{ $appdata->is_social_media == 1 ? 'checked' : '' }}>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                                <div class="form-group col-md-4 m-0">
                                    <label class="d-block">{{ __('app.includeFakeUserInMatching') }}</label>
                                    <label class="switch ml-1">
                                        <input type="checkbox" name="include_fake_user_in_matching" id="include_fake_user_in_matching" {{ $appdata->include_fake_user_in_matching == 1 ? 'checked' : '' }}>
                                        <span class="slider round"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-commission" role="tabpanel" aria-labelledby="v-pills-commission-tab">
                    <!-- Commission Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Commission Settings</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="m-0">{{ __('app.streamAndGiftCommission') }} (%)</label>
                                <p class="small text-muted m-0">
                                    The % of commission will be deducted from total collection while livestreaming by streamer, before crediting to their account.
                                </p>
                                <p class="small text-muted m-0">
                                    Eg. If commission is 10%, then 10% of total collection will be deducted from streamer's
                                    account and remaining 90% will be credited to their account.
                                </p>
                                <input type="number" class="form-control w-auto" name="stream_and_gift_commission" value="{{ $appdata->stream_and_gift_commission }}" required>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-post-setting" role="tabpanel" aria-labelledby="v-pills-post-setting-tab">
                    <!-- Post Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Post Settings</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-3">
                                    <label>{{ __('app.postDescriptionLimit') }}</label>
                                    <input type="text" class="form-control" name="post_description_limit" value="{{ $appdata->post_description_limit }}">
                                </div>
                                <div class="form-group col-md-3">
                                    <label>{{ __('app.postUploadImageLimit') }}</label>
                                    <input type="text" class="form-control" name="post_upload_image_limit" value="{{ $appdata->post_upload_image_limit }}">
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Save Button -->
                    <div class="text-left">
                        <button class="btn btn-primary" type="submit">{{ __('app.Save') }}</button>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-deep-link" role="tabpanel" aria-labelledby="v-pills-deep-link-tab">
                    <!-- Deep Linking Settings -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="m-0">{{ __('Deep Linking')}}</h5>
                        </div>
                        <div class="card-body px-4">
                            <form id="deepLinkingForm" method="post" enctype="multipart/form-data" class="form-border" autocomplete="off">
                                @csrf
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="uri_scheme" class="form-label">{{ __('URI Scheme')}}
                                                <button type="button" class="btn btn-secondary text-dark p-0 tooltip-icon" data-bs-trigger="focus" data-bs-toggle="popover" data-bs-title="How to make a Scheme" data-bs-content="Use your app name in lowercase with no spaces or special characters (e.g., shortzz, cinereel, myapp2025).">
                                                    ?
                                                </button>
                                            </label>
                                            <input type="text" class="form-control" id="uri_scheme" name="uri_scheme" value="{{ $appdata->uri_scheme }}">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="play_store_download_link" class="form-label">{{ __('Play Store Download Link')}}</label>
                                            <input type="text" class="form-control" id="play_store_download_link" name="play_store_download_link" value="{{$appdata->play_store_download_link}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="app_store_download_link" class="form-label">{{ __('App Store Download Link')}}</label>
                                            <input type="text" class="form-control" id="app_store_download_link" name="app_store_download_link" value="{{$appdata->app_store_download_link}}">
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    {{ __('Save')}}
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="m-0">{{ __('Android')}}</h5>
                                </div>
                                <div class="card-body px-4">
                                    <form id="androidDeepLinkingForm" method="POST">
                                        @csrf
                                        <div class="row">
                                            <div class="mb-3">
                                                <label for="package_name" class="form-label">
                                                    {{ __('Package Name')}}
                                                    <a href="https://docs.retrytech.com/find_package_name_android" target="_blank" type="button" class="btn btn-secondary text-dark p-0 tooltip-icon">
                                                        ?
                                                    </a>
                                                </label>
                                                <input type="text" class="form-control" id="package_name" name="package_name" value="{{ $packageName }}">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">{{ __('SHA 256 Keys') }}
                                                    <a href="https://docs.retrytech.com/how_to_get_sha1_key" target="_blank" type="button" class="btn btn-secondary text-dark p-0 tooltip-icon">
                                                        ?
                                                    </a>
                                                </label>
                                                <div id="shaContainer">
                                                    @if(!empty($sha256))
                                                    @foreach(explode(',', $sha256) as $sha)
                                                    <div class="input-group mb-2 sha-field">
                                                        <input type="text" class="form-control sha-input" name="sha_256[]" value="{{ trim($sha) }}">
                                                        <button type="button" class="btn btn-danger remove-sha">-</button>
                                                    </div>
                                                    @endforeach
                                                    @else
                                                    <div class="input-group mb-2 sha-field">
                                                        <input type="text" class="form-control sha-input" name="sha_256[]" placeholder="Enter SHA 256">
                                                        <button type="button" class="btn btn-danger remove-sha">-</button>
                                                    </div>
                                                    @endif
                                                </div>
                                                <button type="button" class="btn btn-sm btn-success mt-1" id="addSha">+ Add SHA</button>
                                            </div>
                                        </div>
                                        <hr>
                                        <button type="submit" class="btn btn-primary">
                                            {{ __('Save')}}
                                        </button>
                                        <button type="button" id="checkValidationOfAndroid" class="btn btn-success">
                                            {{ __('Check Validation') }}
                                        </button>

                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="m-0">{{ __('iOS')}}</h5>
                                </div>
                                <div class="card-body px-4">
                                    <form id="iOSDeepLinkingForm" method="POST">
                                        @csrf
                                        <div class="row">
                                            <div class="mb-3">
                                                <label for="package_name_ios" class="form-label">{{ __('Bundle Id / Package Name')}}
                                                    <a href="https://docs.retrytech.com/find_bundle_id_ios" target="_blank" type="button" class="btn btn-secondary text-dark p-0 tooltip-icon">
                                                        ?
                                                    </a>
                                                </label>
                                                <input type="text" class="form-control" id="package_name_ios" name="package_name" value="{{ $iosPackageName }}" required>
                                            </div>
                                            <div class="mb-3">
                                                <label for="team_id" class="form-label">{{ __('Team Id')}}
                                                    <a href="https://docs.retrytech.com/find_team_id" target="_blank" type="button" class="btn btn-secondary text-dark p-0 tooltip-icon">
                                                        ?
                                                    </a>
                                                </label>
                                                <input type="text" class="form-control" id="team_id" name="team_id" value="{{ $iosTeamId }}" required>
                                            </div>
                                        </div>
                                        <hr>
                                        <button type="submit" class="btn btn-primary">
                                            {{ __('Save')}}
                                        </button>
                                        <button type="button" id="checkValidationOfApple" class="btn btn-success">
                                            {{ __('Check Validation') }}
                                        </button>
                                        <hr>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tab-pane fade" id="v-pills-change-password" role="tabpanel" aria-labelledby="v-pills-change-password-tab">
                    <!-- Change Password Settings -->
                    <div class="card">
                        <div class="card-header">
                            <div class="page-title w-100">
                                <div class="d-flex align-items-center justify-content-between">
                                    <h4 class="mb-0 fw-semibold">{{ __('Change Password') }}</h4>
                                </div>
                            </div>
                        </div>
                        <div class="card-body px-4">
                            <form id="changePasswordForm" method="post" enctype="multipart/form-data" autocomplete="off">
                                <div class="row">
                                    <div class="col-lg-6 col-md-6 col-sm-12">
                                        <div class="form-group">
                                            <label for="appName" class="form-label">{{ __('Old Password') }}</label>
                                            <div class="position-relative">
                                                <input type="password" class="form-control" name="user_password" id="userPassword" required="">
                                                <div class="password-icon">
                                                    <i data-feather="eye"></i>
                                                    <i data-feather="eye-off"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-lg-6 col-md-6 col-sm-12 position-relative">
                                        <div class="form-group">
                                            <label for="appName" class="form-label">{{ __('New Password') }}</label>
                                            <div class="position-relative">
                                                <input type="password" class="form-control" name="new_password" id="newPassword" required="">
                                                <div class="password-icon">
                                                    <i data-feather="eye" class="eye1"></i>
                                                    <i data-feather="eye-off" class="eye-off1"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    {{ __('Change Password')}}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

</form>

<script nonce="{{ $cspNonce ?? '' }}">
    // Add new SHA field
    $("#addSha").on("click", function() {
        let field = `
            <div class="input-group mb-2 sha-field">
                <input type="text" class="form-control sha-input" name="sha_256[]" placeholder="Enter SHA 256">
                <button type="button" class="btn btn-danger remove-sha">-</button>
            </div>`;
        $("#shaContainer").append(field);
    });

    // Remove SHA field
    $(document).on("click", ".remove-sha", function() {
        $(this).closest(".sha-field").remove();
    });

    $(document).ready(function() {
        $("#checkValidationOfApple").on("click", function() {
            let baseUrl = "https://app-site-association.cdn-apple.com/a/v1/baseUrl";

            let appUrl = "{{ config('app.url') }}"; // Example: https://cinereel.retrytech.site/
            // Remove trailing slash
            let domainOnly = appUrl.replace(/^https?:\/\//, '').replace(/\/$/, '');

            let newUrl = baseUrl.replace("baseUrl", domainOnly);

            window.open(newUrl, "_blank");
        });

        $("#checkValidationOfAndroid").on("click", function() {
            let baseUrl = "https://digitalassetlinks.googleapis.com/v1/statements:list?source.web.site=baseUrl&relation=delegate_permission/common.handle_all_urls";

            let appUrl = "{{ config('app.url') }}"; // Example: https://cinereel.retrytech.site/
            // Remove trailing slash
            let cleanUrl = appUrl.replace(/\/$/, '');

            let newUrl = baseUrl.replace("baseUrl", cleanUrl);

            window.open(newUrl, "_blank");
        });
    });
</script>
@endsection
