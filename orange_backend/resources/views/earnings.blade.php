@extends('include.app')
@section('header')
<style>
    /* ---- Earnings admin UI polish ---- */
    .adm-hero {
        background: linear-gradient(135deg, #6777ef 0%, #8862d0 100%);
        border-radius: 8px 8px 0 0;
        padding: 22px 26px;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
    }
    .adm-hero h4 { color: #fff; font-weight: 700; margin: 0; font-size: 20px; }
    .adm-hero p { color: rgba(255,255,255,.82); margin: 2px 0 0; font-size: 13px; }
    .adm-hero .btn-light { background: #fff; border: none; }

    .adm-statstrip {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 14px; padding: 18px 26px 4px;
    }
    .adm-stat {
        background: #fff; border: 1px solid #eef0f5; border-radius: 10px;
        padding: 14px 16px; display: flex; align-items: center; gap: 12px;
        box-shadow: 0 1px 2px rgba(52,58,64,.04);
    }
    .adm-stat .ic {
        width: 42px; height: 42px; border-radius: 10px; display: flex;
        align-items: center; justify-content: center; font-size: 18px; color: #fff; flex-shrink: 0;
    }
    .adm-stat .val { font-size: 18px; font-weight: 700; color: #191d21; line-height: 1.1; }
    .adm-stat .lbl { font-size: 11.5px; color: #98a6ad; margin-top: 3px; text-transform: uppercase; letter-spacing: .4px; }

    .adm-body { padding: 16px 26px 26px; }
    .adm-card {
        background: #fff; border: 1px solid #eef0f5; border-radius: 10px;
        padding: 18px 20px; margin-bottom: 18px; box-shadow: 0 1px 2px rgba(52,58,64,.04);
    }
    .adm-card h5 { font-weight: 700; color: #191d21; font-size: 15px; margin: 0 0 4px; }
    .adm-card h5 i { margin-right: 6px; }
    .hlp { color: #98a6ad; font-size: 12.5px; line-height: 1.55; }
    .adm-form label { font-weight: 600; font-size: 12.5px; color: #6c757d; margin-bottom: 2px; }
    .adm-form .form-control, .adm-form select { border-radius: 6px; border: 1px solid #dde2ec; }
    .adm-form .btn { border-radius: 6px; font-weight: 600; }
    .adm-form-inline { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
    .adm-form-inline .form-group { margin-bottom: 0; min-width: 150px; }

    table.dataTable thead th {
        background: #f8f9fb; color: #6c757d; font-size: 11.5px; font-weight: 700;
        text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #eef0f5 !important;
        padding: 12px 14px;
    }
    table.dataTable tbody td { padding: 12px 14px; vertical-align: middle; color: #34395e; font-size: 13px; }
    table.dataTable tbody tr:hover { background: #f6f8ff; }

    .bdg { display: inline-block; padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
    .bdg-info { background: #eef1ff; color: #6777ef; }
    .bdg-ok { background: #e6f9f4; color: #0c9f80; }
    .bdg-warn { background: #fff5e6; color: #e69500; }
    .bdg-bad { background: #ffe9e7; color: #fc544b; }
    .bdg-mute { background: #f0f2f5; color: #6c757d; }
</style>
@endsection

@section('content')
@php
$applicationsOnly = request()->routeIs('earnings.applications');
$withdrawalBadge = ['requested' => 'bdg-warn', 'approved' => 'bdg-info', 'paid' => 'bdg-ok', 'rejected' => 'bdg-bad'];
$earningBadge    = ['pending_payout' => 'bdg-warn', 'available' => 'bdg-ok', 'reserved' => 'bdg-info'];
$pendingTotal = $withdrawals->where('status', 'requested')->count();
$approvedTotal = $withdrawals->where('status', 'approved')->count();
$releasedTotal = $sales->where('status', 'available')->count() + $giftSales->where('status', 'available')->count();
@endphp
<div class="card" style="border-radius: 10px; box-shadow: 0 4px 18px rgba(52,58,64,.06); border: none;">

    <div class="adm-hero">
        <div>
            <span class="wa-page-eyebrow">EARN APP</span>
            <h4><i class="fas fa-wallet mr-2"></i>{{ $applicationsOnly ? 'Earning applications' : 'Earnings & payouts' }}</h4>
            <p>{{ $applicationsOnly ? 'Review applicants and approve who can earn.' : 'Release eligible earnings and manage withdrawal requests.' }}</p>
            <div class="mt-3"><a class="btn btn-light btn-sm" href="{{ route('earnings.applications') }}">Review applications ({{ $accountCounts->get('pending',0) }})</a> <a class="btn btn-light btn-sm" href="{{ route('earnings.admin') }}#withdrawals">Withdrawals &amp; payout policy</a></div>
        </div>
    </div>

    @if(!$applicationsOnly)
    <div class="adm-statstrip">
        <div class="adm-stat">
            <div class="ic" style="background:#ffa426;"><i class="fas fa-hourglass-half"></i></div>
            <div><div class="val">{{ number_format($pendingTotal) }}</div><div class="lbl">Withdrawal requests (latest 200)</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#6777ef;"><i class="fas fa-money-check-alt"></i></div>
            <div><div class="val">{{ number_format($approvedTotal) }}</div><div class="lbl">Awaiting payment (latest 200)</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#3dc9b3;"><i class="fas fa-coins"></i></div>
            <div><div class="val">{{ number_format($releasedTotal) }}</div><div class="lbl">Released entries (latest 200 per source)</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#fc544b;"><i class="fas fa-user-check"></i></div>
            <div><div class="val">{{ $accountCounts->get('pending', 0) }}</div><div class="lbl">Applications to review</div></div>
        </div>
    </div>

    @endif
    <div class="adm-body">
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(isset($errors) && $errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="adm-card adm-form" id="earning-applications">
            <h5><i class="fas fa-user-check" style="color:#fc544b;"></i>Earning applications</h5>
            <p class="hlp">Users select one or more services in Earn and send their answers. Review each service below. The user receives an update naming the service. Approval does not publish listings, release earnings or send money.</p>
            <div class="mb-3 d-flex flex-wrap" style="gap:8px;">
                @foreach(['pending' => 'Pending review', 'approved' => 'Approved', 'rejected' => 'Declined', 'suspended' => 'Suspended', 'all' => 'All applications'] as $value => $label)
                <a class="btn btn-sm {{ $accountFilter === $value ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route($applicationsOnly ? 'earnings.applications' : 'earnings.admin', array_filter(['account_status' => $value,'category'=>$categoryFilter,'q'=>$applicationSearch])) }}#earning-applications">{{ $label }} ({{ $value === 'all' ? $accountTotal : $accountCounts->get($value, 0) }})</a>
                @endforeach
            </div>
            <form method="get" class="d-flex flex-wrap mb-3" style="gap:10px;"><input type="hidden" name="account_status" value="{{ $accountFilter }}"><label class="sr-only" for="application-category">Service category</label><select id="application-category" name="category" class="form-control" style="max-width:280px;"><option value="">All earning categories</option>@foreach($serviceCategories as $code=>$label)<option value="{{ $code }}" @selected($categoryFilter===$code)>{{ $label }}</option>@endforeach</select><label class="sr-only" for="application-search">Name, username or user ID</label><input id="application-search" class="form-control" style="max-width:260px;" name="q" maxlength="100" placeholder="Name, username or user ID" value="{{ $applicationSearch }}"><button class="btn btn-light">Search applications</button><a class="btn btn-light" href="{{ route('earnings.applications') }}">Clear filters</a></form>
            <p class="hlp">Showing {{ $accounts->total() }} people matching these filters. Each service is reviewed separately, even if another service is already approved.</p>
            @if($legacyLiveCount)<div class="alert alert-info">{{ $legacyLiveCount }} older live application(s) also need review. <a href="{{ route('liveapplication') }}">Open older applications</a>.</div>@endif
            <div class="earning-review-list">
                @forelse($accounts as $a)
                <article class="earning-review-card">
                    <div class="earning-review-person">
                        <span class="aw-kicker">Application #{{ $a->user_id }}</span>
                        <a class="earning-review-name" href="{{ route('viewUserDetails', $a->user_id) }}">{{ $a->fullname ?: ($a->username ?: 'User #'.$a->user_id) }}</a>
                        <div class="hlp">{{ $a->username ? '@'.$a->username : 'User #'.$a->user_id }}</div>
                        <div class="hlp mt-3">Review the service status shown beside each application.</div>
                        <div class="hlp mt-2">{{ (int)$a->is_verified === 2 ? 'Identity verified' : 'Identity not verified' }}</div>
                        @if($a->is_block)<span class="aw-pill bad mt-2">Blocked account</span>@endif
                        @if($a->qa_coin_mode)<span class="aw-pill bad mt-2">Test-coin account</span>@endif
                        <div class="hlp mt-3">Applied {{ $a->created_at ? \Carbon\Carbon::parse($a->created_at, 'UTC')->setTimezone('Africa/Kampala')->format('d M Y, H:i').' EAT' : '—' }}</div>
                        <a class="btn btn-light btn-sm mt-3" href="{{ route('viewUserDetails',$a->user_id) }}">View profile →</a>
                    </div>
                    <div class="earning-review-plan"><h6>What they plan to do</h6><p>{{ $a->note ?: 'No application plan recorded.' }}</p>@if($a->review_note)<h6 class="mt-4">Previous decision note</h6><p class="hlp">{{ $a->review_note }}</p>@endif</div>
                    @if(($services->get($a->user_id) ?? collect())->isNotEmpty())
                    <div>
                    @foreach($services->get($a->user_id) as $service)
                    <form method="post" action="{{ route('earnings.account') }}" class="earning-review-decision mb-3">
                        @csrf<input type="hidden" name="user_id" value="{{ $a->user_id }}"><input type="hidden" name="service_id" value="{{ $service->id }}">
                        <h6>{{ $serviceCategories[$service->category] ?? $service->category }} · {{ ucfirst($service->status) }}</h6>
                        @php($activeRule=$approvalRules->get($service->category))
                        @if($service->status==='pending' && ($service->auto_approve_at??null) && $activeRule?->enabled && (int)$activeRule->generation===(int)$service->auto_generation)
                            <p class="hlp">Automatic check: {{ \Carbon\Carbon::parse($service->auto_approve_at,'UTC')->setTimezone('Africa/Kampala')->format('j M Y, H:i') }} EAT. You can review it now.</p>
                        @elseif($service->status==='pending')<p class="hlp">Waiting for manual review.</p>@endif
                        @if($service->review_source??null)<p class="hlp">Decision: {{ $service->review_source==='automatic'?'Automatic approval':'Administrator review' }} · {{ $service->reviewed_at }}</p>@endif
                        <strong class="hlp">Their plan</strong><p class="hlp" style="white-space:pre-wrap;">{{ $service->plan }}</p>
                        <strong class="hlp">Why approve this provider?</strong><p class="hlp" style="white-space:pre-wrap;">{{ $service->reason }}</p>
                        @if($service->review_note)<p class="hlp">Previous decision: {{ $service->review_note }}</p>@endif
                        <label for="service-note-{{ $service->id }}">Decision note</label><textarea id="service-note-{{ $service->id }}" class="form-control mb-2" name="note" maxlength="500" rows="2" required></textarea>
                        <button class="btn btn-success btn-sm" name="status" value="approved" @disabled($a->is_block || $a->qa_coin_mode)>Approve category</button>
                        <button class="btn btn-outline-danger btn-sm" name="status" value="{{ $service->status==='approved' ? 'suspended' : 'rejected' }}">{{ $service->status==='approved' ? 'Suspend category' : 'Decline category' }}</button>
                    </form>
                    @endforeach
                    </div>
                    @else
                    <form method="post" action="{{ route('earnings.account') }}" class="earning-review-decision">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $a->user_id }}">
                        <label for="review-{{ $a->user_id }}">Your decision note</label>
                        <textarea id="review-{{ $a->user_id }}" class="form-control mb-2" name="note" rows="4" maxlength="500" placeholder="Explain your decision and what the applicant should do next" required></textarea>
                        <p class="hlp">Sent to the user when their approval status changes.</p>
                        <div class="d-flex flex-wrap" style="gap:8px;"><button name="status" value="approved" class="btn btn-success btn-sm" @disabled($a->is_block || $a->qa_coin_mode)>{{ $a->status === 'approved' ? 'Keep approved' : 'Approve earner' }}</button><button name="status" value="suspended" class="btn btn-outline-danger btn-sm">{{ $a->status === 'pending' ? 'Do not approve' : 'Suspend status' }}</button></div>
                    </form>
                    @endif
                </article>
                @empty
                <div class="aw-empty"><strong>No applications match these filters.</strong><p class="mt-2 mb-0">Users apply in the mobile app under Earn. Choose All applications or Clear filters to see other requests.</p></div>
                @endforelse
            </div>
            @if($accounts->hasPages())
            <div class="d-flex justify-content-between align-items-center mt-3">
                @if($accounts->previousPageUrl())<a href="{{ $accounts->previousPageUrl() }}#earning-applications">Previous</a>@else<span></span>@endif
                <span class="hlp">Page {{ $accounts->currentPage() }} of {{ $accounts->lastPage() }}</span>
                @if($accounts->nextPageUrl())<a href="{{ $accounts->nextPageUrl() }}#earning-applications">Next</a>@else<span></span>@endif
            </div>
            @endif
        </div>

        <details class="adm-card adm-form" id="approval-settings"><summary style="cursor:pointer;font-weight:700;">Automatic approval settings</summary>
            <h5><i class="fas fa-clock" style="color:#6777ef;"></i>Automatic service approvals</h5>
            <p class="hlp">Choose which services can be approved automatically and how long to wait. All services start with manual review. Spa and room rentals can be enabled here by an administrator.</p>
            <form method="post" action="{{ route('earnings.approvalRules') }}">
                @csrf
                <div class="table-responsive"><table class="table"><thead><tr><th>Service</th><th>Approval</th><th>Wait (minutes)</th></tr></thead><tbody>
                @foreach($serviceCategories as $code=>$label)
                    @php($rule=$approvalRules->get($code))
                    <tr><td><label for="approval-mode-{{ $code }}">{{ $label }}</label></td>
                        <td><select id="approval-mode-{{ $code }}" class="form-control" name="rules[{{ $code }}][enabled]"><option value="0" @selected(!old("rules.$code.enabled",$rule?->enabled))>Manual review</option><option value="1" @selected(old("rules.$code.enabled",$rule?->enabled))>Automatic approval</option></select></td>
                        <td><label class="sr-only" for="approval-wait-{{ $code }}">Wait in minutes for {{ $label }}</label><input id="approval-wait-{{ $code }}" class="form-control" type="number" min="0" max="43200" required name="rules[{{ $code }}][delay_minutes]" value="{{ old("rules.$code.delay_minutes",$rule?->delay_minutes??60) }}"></td></tr>
                @endforeach
                </tbody></table></div>
                <p class="hlp">60 minutes = 1 hour; 1440 = 1 day. Zero means the next scheduled check, normally within a minute. Checks run on the server even when the app is closed.</p>
                <p class="hlp">Waiting times apply to new applications and resubmissions. Turning a service back to manual stops its queued automatic approvals. Changing only the waiting time preserves existing scheduled times. Blocked and test-coin accounts are never automatically approved. Suspended services need an administrator’s decision. Listing review and payout controls remain separate.</p>
                <button class="btn btn-primary">Save approval settings</button>
            </form>
        </details>

        <div class="adm-card">
            <h5>How earning works</h5>
            <p><strong>1. Review the application.</strong> The user explains their plan. Check their profile and decide whether to approve earning status.</p>
            <p><strong>2. Earning activities.</strong> Users can receive funded gifts or earn from paid content sales. <a href="{{ route('premiumCommerce') }}">Manage paid content</a> for publishing. Free, test and rewarded coins do not produce cash earnings. Paid bookings and hosted event tickets create pending host earnings after wallet payment. Unpaid quotes do not create cash earnings.</p>
            <p><strong>3. Release eligible earnings.</strong> Set creator shares in Earnings & payouts. Settled funding, a seven-day hold, and admin release are required before cash becomes available to request.</p>
            <p class="mb-0"><strong>4. Review a withdrawal.</strong> The approved earner requests their released balance. Approve the withdrawal, pay externally, then record the payment reference. Approving earning status or a withdrawal does not send money. <a href="{{ route('liveapplication') }}">Legacy live applications</a> are retained for reference. Approve the Live hosting service above for the current app; live broadcasting also requires provider setup.</p>
        </div>

        @if(!$applicationsOnly)
        {{-- Payout policy --}}
        <div class="adm-card adm-form" id="payout-policy">
            <h5><i class="fas fa-sliders-h" style="color:#6777ef;"></i>Payout policy</h5>
            <p class="hlp">Shares are basis points: 8000 means the creator receives 80% of funded value. Set shares before releasing earnings. Existing released amounts retain their original share. Disabled withdrawals cannot be requested.</p>
            <form method="post" action="{{ route('earnings.policy') }}">
                @csrf
                <div class="adm-form-inline">
                    <div class="form-group">
                        <label>Gift creator share (bps)</label>
                        <input class="form-control" name="gift_creator_bps" type="number" min="0" max="10000" required value="{{ $policy->gift_creator_bps }}">
                    </div>
                    <div class="form-group">
                        <label>Content creator share (bps)</label>
                        <input class="form-control" name="content_creator_bps" type="number" min="0" max="10000" required value="{{ $policy->content_creator_bps }}">
                    </div>
                    <div class="form-group"><label>Host share (bps)</label><input class="form-control" name="host_creator_bps" type="number" min="0" max="10000" value="{{ $policy->host_creator_bps ?? '' }}" placeholder="Required for host checkout"><small>AirStay, venues, spa and event hosts. 8000 = 80%.</small></div>
                    <div class="form-group">
                        <label>Withdrawals</label>
                        <select class="form-control" name="withdrawals_enabled">
                            <option value="0" @selected(!$policy->withdrawals_enabled)>Disabled pending setup</option>
                            <option value="1" @selected($policy->withdrawals_enabled)>Enabled</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button class="btn btn-primary">Save policy</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Cash sales pending release --}}
        <div class="adm-card" id="earnings-release">
            <h5><i class="fas fa-cash-register" style="color:#ffa426;"></i>Cash sales pending release</h5>
            <p class="hlp">Content and paid booking/ticket host sales require a seven-day hold and admin release. Host services must also have ended. Free/test/rewarded coins and venue quotes are excluded.</p>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>Sale</th><th>Creator</th><th>Gross (minor units)</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    @foreach($sales as $s)
                        <tr>
                            <td>#{{ $s->id }}<small class="d-block">{{ $s->source_kind ?? 'content' }}</small></td>
                            <td>#{{ $s->creator_id }}</td>
                            <td>{{ $s->currency_code }} {{ number_format($s->gross_minor) }}</td>
                            <td><span class="bdg {{ $earningBadge[$s->status] ?? 'bdg-mute' }}">{{ $s->status }}</span></td>
                            <td>
                                @if($s->status === 'pending_payout')
                                <form method="post" action="{{ route('earnings.release') }}">
                                    @csrf
                                    <input type="hidden" name="kind" value="content">
                                    <input type="hidden" name="sale_id" value="{{ $s->id }}">
                                    <button class="btn btn-primary btn-xs">Review &amp; release</button>
                                </form>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Funded gift & paid Star earnings --}}
        <div class="adm-card">
            <h5><i class="fas fa-gift" style="color:#fc5185;"></i>Funded gift & paid Star earnings</h5>
            <p class="hlp">Funded gifts and paid Stars use the configured creator share. Free Stars create no cash earnings. Net is the creator amount after the share is applied on release.</p>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>Gift</th><th>Creator</th><th>Funded (minor units)</th><th>Status</th><th>Net</th><th>Action</th></tr></thead>
                    <tbody>
                    @foreach($giftSales as $s)
                        <tr>
                            <td>{{ ($s->star_transaction_id ?? null) ? 'Star #'.$s->star_transaction_id : 'Gift #'.$s->gift_transaction_id }}</td>
                            <td>#{{ $s->creator_id }}</td>
                            <td>{{ $s->currency_code }} {{ number_format($s->gross_minor) }}</td>
                            <td><span class="bdg {{ $earningBadge[$s->status] ?? 'bdg-mute' }}">{{ $s->status }}</span></td>
                            <td>{{ number_format($s->net_minor) }}</td>
                            <td>
                                @if($s->status === 'pending_payout')
                                <form method="post" action="{{ route('earnings.release') }}">
                                    @csrf
                                    <input type="hidden" name="kind" value="gift">
                                    <input type="hidden" name="sale_id" value="{{ $s->id }}">
                                    <button class="btn btn-primary btn-xs">Review &amp; release earning</button>
                                </form>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Withdrawal requests --}}
        <div class="adm-card" id="withdrawals">
            <h5><i class="fas fa-money-bill-wave" style="color:#3dc9b3;"></i>Withdrawal requests</h5>
            <p class="hlp">Approving a request does not send money: pay externally, then record a unique payment reference. Review funding and any refunds before paying.</p>
            @foreach($withdrawals as $w)
            <div class="border rounded p-3 mb-3" style="border-color:#eef0f5 !important;">
                <div class="d-flex flex-wrap align-items-center" style="gap:10px;">
                    <h6 class="mb-0" style="font-weight:700;color:#34395e;">#{{ $w->id }}</h6>
                    <span class="bdg {{ $withdrawalBadge[$w->status] ?? 'bdg-mute' }}">{{ $w->status }}</span>
                    <span class="text-muted" style="font-size:12.5px;">User #{{ $w->user_id }} · {{ $w->currency_code }} {{ number_format($w->amount_minor) }} minor units · {{ $w->method }}</span>
                    <a href="{{ route('earnings.destination', $w->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-xs ml-auto">View private payout details</a>
                </div>
                <p class="hlp mb-2 mt-2">Reference: {{ $w->payment_reference ?: '—' }} · {{ $w->review_note ?: 'No review note' }}</p>
                @if(in_array($w->status, ['requested', 'approved']))
                <form method="post" action="{{ route('earnings.review') }}" class="adm-form-inline">
                    @csrf
                    <input type="hidden" name="id" value="{{ $w->id }}">
                    <div class="form-group">
                        <label>Action</label>
                        <select class="form-control" name="action">
                            <option value="approve">Approve for external payment</option>
                            <option value="reject">Reject &amp; release balance</option>
                            @if($w->status === 'approved')<option value="paid">Record externally paid</option>@endif
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Review note</label>
                        <input class="form-control" name="note" required maxlength="500" placeholder="Review note">
                    </div>
                    <div class="form-group">
                        <label>Payment reference</label>
                        <input class="form-control" name="payment_reference" maxlength="120" placeholder="Unique payment reference if paid">
                    </div>
                    <div class="form-group">
                        <button class="btn btn-primary">Submit</button>
                    </div>
                </form>
                @endif
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
