@extends('include.app')
@section('header')
<style>
    /* ---- Premium commerce admin UI polish ---- */
    .adm-hero {
        background: linear-gradient(135deg, #fc5185 0%, #d63384 100%);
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
    .adm-hero p { color: rgba(255,255,255,.88); margin: 2px 0 0; font-size: 13px; }
    .adm-hero a { color: #fff; font-weight: 600; text-decoration: underline; }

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
    .adm-card h4 { font-weight: 700; color: #191d21; font-size: 14.5px; }
    .hlp { color: #98a6ad; font-size: 12.5px; line-height: 1.55; }
    .adm-form label { font-weight: 600; font-size: 12.5px; color: #6c757d; margin-bottom: 2px; }
    .adm-form .form-control, .adm-form select { border-radius: 6px; border: 1px solid #dde2ec; }
    .adm-form .btn { border-radius: 6px; font-weight: 600; }
    .adm-form-inline { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
    .adm-form-inline .form-group { margin-bottom: 0; min-width: 150px; }
    .adm-form-inline .form-group-wide { flex: 1; min-width: 280px; }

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
<div class="card" style="border-radius: 10px; box-shadow: 0 4px 18px rgba(52,58,64,.06); border: none;">

    <div class="adm-hero">
        <div>
            <span class="wa-page-eyebrow">PREMIUM APP</span>
            <h4><i class="fas fa-star mr-2"></i>{{ __('app.Premium_Content') }}</h4>
            <p>Super Like packs, allowances, sponsored cards and paid content &nbsp;·&nbsp; <a href="{{ route('planCatalog') }}">Plan prices &amp; currencies</a> &nbsp;·&nbsp; <a href="{{ route('experiences.admin') }}">Events and ticket prices</a></p>
        </div>
    </div>

    <div class="adm-statstrip">
        <div class="adm-stat">
            <div class="ic" style="background:#fc5185;"><i class="fas fa-crown"></i></div>
            <div><div class="val">{{ $rules->count() }}</div><div class="lbl">{{ __('app.Plans_With_Allowances') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#ffa426;"><i class="fas fa-gem"></i></div>
            <div><div class="val">{{ $packs->where('enabled', 1)->count() }}</div><div class="lbl">{{ __('app.Active_Packs') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#6777ef;"><i class="fas fa-ad"></i></div>
            <div><div class="val">{{ $ads->where('enabled', 1)->count() }}</div><div class="lbl">{{ __('app.Active_Sponsored_Cards') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#3dc9b3;"><i class="fas fa-photo-video"></i></div>
            <div><div class="val">{{ $content->count() }}</div><div class="lbl">{{ __('app.Paid_Content_Items') }}</div></div>
        </div>
    </div>

    <div class="adm-body">
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(isset($errors) && $errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        {{-- Allowances --}}
        <div class="adm-card" id="plan-allowances">
            <h5><i class="fas fa-sliders-h" style="color:#6777ef;"></i>Allowances</h5>
            <p class="hlp">Blank paid-plan limits mean unlimited. Free sessions reset after 30 minutes without a swipe, or 24 hours. Super Likes reset each Monday. Rewinds reset daily.</p>
            @foreach($rules as $rule)
            <form method="post" action="{{ route('premiumCommerce.rules') }}" class="adm-form adm-form-inline border rounded p-3 mb-3" style="border-color:#eef0f5 !important;">
                @csrf
                <input type="hidden" name="plan_code" value="{{ $rule->plan_code }}">
                <div class="form-group">
                    <label><strong>{{ strtoupper($rule->plan_code) }}</strong></label>
                </div>
                <div class="form-group">
                    <label>Session likes</label>
                    <input class="form-control" type="number" name="session_likes" value="{{ $rule->session_likes }}" min="1">
                </div>
                <div class="form-group">
                    <label>Daily rewinds</label>
                    <input class="form-control" type="number" name="daily_rewinds" value="{{ $rule->daily_rewinds }}" min="0">
                </div>
                <div class="form-group">
                    <label>Weekly Super Likes</label>
                    <input class="form-control" type="number" name="weekly_stars" value="{{ $rule->weekly_stars }}" min="0" required>
                </div>
                @foreach(['hide_ads'=>'Can hide ads','passport'=>'Worldwide discovery'] as $key=>$label)
                <div class="form-group">
                    <label>{{ $label }}</label>
                    <select class="form-control" name="{{ $key }}"><option value="0" @selected(!$rule->$key)>No</option><option value="1" @selected($rule->$key)>Yes</option></select>
                </div>
                @endforeach
                <div class="form-group">
                    <button class="btn btn-primary">Save allowances</button>
                </div>
            </form>
            @endforeach
        </div>

        {{-- Super Like and gift-coin packs --}}
        <div class="adm-card" id="premium-packs">
            <h5><i class="fas fa-gem" style="color:#ffa426;"></i>Super Like and gift-coin packs</h5>
            <p class="hlp">Admin sets the coin price here. Choose Gift coins, enter the number of coins and the total pack price, then enable the pack when ready. No automatic coin exchange rate is applied. To adjust an existing pack, enter its ID and updated values; disable it to stop new purchases.</p>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>#</th><th>Name</th><th>Quantity</th><th>Price</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                    @foreach($packs as $pack)
                        <tr>
                            <td>#{{ $pack->id }}</td>
                            <td>{{ $pack->name }}</td>
                            <td>{{ $pack->quantity }} {{ $pack->reward_type === 'star' ? 'Super Likes' : 'Gift coins' }}</td>
                            <td>{{ $pack->currency_code }} {{ number_format($pack->amount_minor) }}</td>
                            <td>@if($pack->enabled)<span class="bdg bdg-ok">Enabled</span>@else<span class="bdg bdg-mute">Disabled</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <hr>
            <form method="post" action="{{ route('premiumCommerce.pack') }}" class="adm-form adm-form-inline">
                @csrf
                <div class="form-group">
                    <label>ID (blank to create)</label>
                    <input class="form-control" type="number" name="id">
                </div>
                <div class="form-group">
                    <label>Name</label>
                    <input class="form-control" name="name" required maxlength="80">
                </div>
                <div class="form-group">
                    <label>Reward type</label>
                    <select class="form-control" name="reward_type"><option value="star">Super Likes</option><option value="coins">Gift coins</option></select>
                </div>
                <div class="form-group">
                    <label>Quantity</label>
                    <input class="form-control" name="quantity" type="number" min="1" required>
                </div>
                <div class="form-group">
                    <label>Currency</label>
                    <select class="form-control" name="currency_code">@foreach($currencies as $c)<option>{{ $c->code }}</option>@endforeach</select>
                </div>
                <div class="form-group">
                    <label>Total price (smallest units)</label>
                    <input class="form-control" name="amount_minor" type="number" min="1" required>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select class="form-control" name="enabled"><option value="1">Enabled</option><option value="0">Disabled</option></select>
                </div>
                <div class="form-group">
                    <button class="btn btn-primary">Save pack</button>
                </div>
            </form>
        </div>

        {{-- Sponsored swipe and community cards --}}
        <div class="adm-card" id="sponsored-cards">
            <h5><i class="fas fa-ad" style="color:#6777ef;"></i>Sponsored swipe and community cards</h5>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>#</th><th>Title</th><th>Placement</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($ads as $ad)
                        <tr>
                            <td>#{{ $ad->id }}</td>
                            <td>{{ $ad->title }}</td>
                            <td>{{ $ad->placement }}</td>
                            <td>@if($ad->enabled)<span class="bdg bdg-ok">Enabled</span>@else<span class="bdg bdg-mute">Disabled</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <hr>
            <form method="post" action="{{ route('premiumCommerce.ad') }}" class="adm-form adm-form-inline">
                @csrf
                <div class="form-group">
                    <label>ID (blank to create)</label>
                    <input class="form-control" type="number" name="id">
                </div>
                <div class="form-group">
                    <label>Title</label>
                    <input class="form-control" name="title" required maxlength="120">
                </div>
                <div class="form-group form-group-wide">
                    <label>Description</label>
                    <textarea class="form-control" name="description" required></textarea>
                </div>
                <div class="form-group">
                    <label>HTTPS image URL</label>
                    <input class="form-control" type="url" name="image_url" required>
                </div>
                <div class="form-group">
                    <label>HTTPS destination</label>
                    <input class="form-control" type="url" name="target_url" required>
                </div>
                <div class="form-group">
                    <label>Placement</label>
                    <select class="form-control" name="placement"><option>both</option><option>swipe</option><option>feed</option></select>
                </div>
                <div class="form-group">
                    <label>Starts (UTC)</label>
                    <input class="form-control" type="datetime-local" name="starts_at" required>
                </div>
                <div class="form-group">
                    <label>Ends (UTC)</label>
                    <input class="form-control" type="datetime-local" name="ends_at" required>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select class="form-control" name="enabled"><option value="1">Enabled</option><option value="0">Disabled</option></select>
                </div>
                <div class="form-group">
                    <button class="btn btn-primary">Save sponsored card</button>
                </div>
            </form>
        </div>

        {{-- Paid content --}}
        <div class="adm-card" id="paid-content">
            <h5><i class="fas fa-photo-video" style="color:#3dc9b3;"></i>Paid content</h5>
            <p class="hlp">Media stays in private storage. Only its owner or a confirmed purchaser can view it. Creator sales are recorded; cash payouts need reconciliation and approval.</p>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>#</th><th>Title</th><th>Price</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                    @foreach($content as $p)
                        <tr>
                            <td>#{{ $p->id }}</td>
                            <td>{{ $p->title }}<br><small>Creator #{{ $p->creator_id }} · {{ $p->description }}</small></td>
                            <td>{{ $p->currency_code }} {{ number_format($p->amount_minor) }}</td>
                            <td>@if($p->published)<span class="bdg bdg-ok">Published</span>@else<span class="bdg bdg-mute">Draft</span>@endif</td>
                            <td>
                                <a href="{{ route('premiumCommerce.preview',$p->id) }}" target="_blank" rel="noopener">Preview private media</a>
                                <form method="post" action="{{ route('premiumCommerce.review') }}">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $p->id }}">
                                    <input type="hidden" name="published" value="{{ $p->published ? 0 : 1 }}">
                                    <button class="btn btn-sm btn-primary">{{ $p->published ? 'Unpublish' : 'Approve & publish' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <hr>
            <form method="post" enctype="multipart/form-data" action="{{ route('premiumCommerce.content') }}" class="adm-form adm-form-inline">
                @csrf
                <div class="form-group">
                    <label>ID (blank to create)</label>
                    <input class="form-control" type="number" name="id">
                </div>
                <div class="form-group">
                    <label>Creator user ID</label>
                    <input class="form-control" type="number" name="creator_id" required>
                </div>
                <div class="form-group">
                    <label>Title</label>
                    <input class="form-control" name="title" required maxlength="120">
                </div>
                <div class="form-group form-group-wide">
                    <label>Description</label>
                    <textarea class="form-control" name="description" required></textarea>
                </div>
                <div class="form-group">
                    <label>Currency</label>
                    <select class="form-control" name="currency_code">@foreach($currencies as $c)<option>{{ $c->code }}</option>@endforeach</select>
                </div>
                <div class="form-group">
                    <label>Price (smallest units)</label>
                    <input class="form-control" type="number" min="1" name="amount_minor" required>
                </div>
                <div class="form-group">
                    <label>Private image or MP4 (25 MB maximum)</label>
                    <input class="form-control" name="media" type="file" accept="image/jpeg,image/png,image/webp,video/mp4">
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select class="form-control" name="published"><option value="0">Draft</option><option value="1">Published</option></select>
                </div>
                <div class="form-group">
                    <button class="btn btn-primary">Save content</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
