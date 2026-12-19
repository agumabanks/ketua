@extends('include.app')
@section('header')
<style>
    /* ---- Plan catalog admin UI polish ---- */
    .adm-hero {
        background: linear-gradient(135deg, #6777ef 0%, #3abaf4 100%);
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
    .adm-hero a { color: rgba(255,255,255,.9); font-weight: 600; font-size: 13px; text-decoration: underline; }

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
    .adm-form-inline .form-check { min-width: 0; padding-bottom: 6px; }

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
    .bdg-mute { background: #f0f2f5; color: #6c757d; }
</style>
@endsection

@section('content')
@php
$defaultCurrency = $currencies->firstWhere('is_default', 1);
$configuredPrices = $prices->whereNotNull('amount_minor')->count();
@endphp
<div class="card" style="border-radius: 10px; box-shadow: 0 4px 18px rgba(52,58,64,.06); border: none;">

    <div class="adm-hero">
        <div>
            <h4><i class="fas fa-credit-card mr-2"></i>{{ __('app.Plans_Currencies') }}</h4>
            <p>Membership plans, plan prices and supported currencies &nbsp;·&nbsp; <a href="{{ route('premiumCommerce') }}">Premium commerce</a></p>
        </div>
    </div>

    <div class="adm-statstrip">
        <div class="adm-stat">
            <div class="ic" style="background:#6777ef;"><i class="fas fa-coins"></i></div>
            <div><div class="val">{{ $currencies->count() }}</div><div class="lbl">Currencies</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#3abaf4;"><i class="fas fa-crown"></i></div>
            <div><div class="val">{{ $plans->count() }}</div><div class="lbl">{{ __('app.Membership_Plans') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#ffa426;"><i class="fas fa-tags"></i></div>
            <div><div class="val">{{ $configuredPrices }}</div><div class="lbl">{{ __('app.Configured_Prices') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#3dc9b3;"><i class="fas fa-star"></i></div>
            <div><div class="val">{{ $defaultCurrency ? $defaultCurrency->code : '—' }}</div><div class="lbl">{{ __('app.Default_Currency') }}</div></div>
        </div>
    </div>

    <div class="adm-body">
        @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
        @if(isset($errors) && $errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

        <div class="adm-card">
            <h5><i class="fas fa-coins" style="color:#6777ef;"></i>Currencies</h5>
            <p class="hlp">UGX is the default. Amounts use each currency’s smallest unit: UGX 39000 = 39,000 shillings; USD 999 = $9.99. Store checkout uses the actual localized store price. Adding a currency does not convert balances or existing prices.</p>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>Code</th><th>Name</th><th>Decimal places</th><th>Default</th></tr></thead>
                    <tbody>
                    @foreach($currencies as $currency)
                        <tr>
                            <td><strong>{{ $currency->code }}</strong></td>
                            <td>{{ $currency->name }}</td>
                            <td>{{ $currency->decimals }}</td>
                            <td>@if($currency->is_default)<span class="bdg bdg-info">Default</span>@else <span class="bdg bdg-mute">—</span> @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <hr>
            <form method="post" action="{{ route('planCatalog.currency') }}" class="adm-form adm-form-inline">
                @csrf
                <div class="form-group">
                    <label>Currency code</label>
                    <input class="form-control" name="code" maxlength="3" required placeholder="UGX">
                </div>
                <div class="form-group">
                    <label>Name</label>
                    <input class="form-control" name="name" maxlength="80" required>
                </div>
                <div class="form-group">
                    <label>Decimal places</label>
                    <input class="form-control" name="decimals" type="number" min="0" max="4" required value="0">
                </div>
                <div class="form-group form-check">
                    <div class="form-check">
                        <input class="form-check-input" name="is_default" type="checkbox" value="1" id="is_default">
                        <label class="form-check-label" for="is_default">Make default currency</label>
                    </div>
                </div>
                <div class="form-group">
                    <button class="btn btn-primary">Save currency</button>
                </div>
            </form>
        </div>

        <div class="adm-card">
            <h5><i class="fas fa-tags" style="color:#ffa426;"></i>Plan prices</h5>
            <div class="table-responsive">
                <table class="table dataTable w-100">
                    <thead><tr><th>Plan</th><th>Currency</th><th>Smallest-unit amount</th><th>Days</th></tr></thead>
                    <tbody>
                    @foreach($prices as $price)
                        <tr>
                            <td><strong>{{ $price->plan_code }}</strong></td>
                            <td>{{ $price->currency_code }}</td>
                            <td>{{ $price->amount_minor === null ? 'Not configured' : $price->amount_minor }}</td>
                            <td>{{ $price->period_days }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <hr>
            <form method="post" action="{{ route('planCatalog.price') }}" class="adm-form adm-form-inline">
                @csrf
                <div class="form-group">
                    <label>Plan</label>
                    <select name="plan_code" class="form-control">@foreach($plans as $plan)<option value="{{ $plan->code }}">{{ $plan->name }}</option>@endforeach</select>
                </div>
                <div class="form-group">
                    <label>Currency</label>
                    <select name="currency_code" class="form-control">@foreach($currencies as $currency)<option>{{ $currency->code }}</option>@endforeach</select>
                </div>
                <div class="form-group">
                    <label>Amount in smallest units</label>
                    <input name="amount_minor" class="form-control" type="number" min="0" step="1" required>
                </div>
                <div class="form-group">
                    <label>Duration in days</label>
                    <input name="period_days" class="form-control" type="number" min="1" max="366" required value="30">
                </div>
                <div class="form-group">
                    <label>Store product ID</label>
                    <input name="store_product_id" class="form-control" maxlength="150">
                </div>
                <div class="form-group">
                    <button class="btn btn-primary">Save plan price</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
