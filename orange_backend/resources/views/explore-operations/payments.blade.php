@extends('include.app')
@section('content')
<div class="aw-heading"><div><span class="aw-kicker">Earn / payment operations</span><h1>Payments &amp; refunds</h1><p>Wallet orders for top-ups, bookings, tickets and purchases. Refunds are recorded against the original order.</p></div></div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if($routing)
@include('explore-operations.provider-controls')
@else
<div class="alert alert-info">Pesapal is the current provider. Provider switching requires the payment migration.</div>
@endif
<section class="aw-panel"><form method="get" class="aw-filter"><div class="aw-search"><label>Order ID / guest</label><input class="form-control" name="q" value="{{ request('q') }}" maxlength="120"></div><div><label>Purchase</label><select name="kind" class="form-control"><option value="">All</option>@foreach(['topup','reservation','ticket','content','plan','pack'] as $kind)<option @selected(request('kind')===$kind)>{{ $kind }}</option>@endforeach</select></div><div><label>Status</label><select name="status" class="form-control"><option value="">All</option>@foreach(['pending','settled','failed','reversed','refunded'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select></div><label><input type="checkbox" name="review" value="1" @checked(request()->boolean('review'))> Needs review</label><button class="btn btn-primary">Filter</button></form><div class="aw-table-wrap"><table class="aw-table"><thead><tr><th>Order</th><th>Guest</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead><tbody>@forelse($orders as $order)<tr><td style="overflow-wrap:anywhere;max-width:240px;">{{ $order->id }}<small class="d-block">{{ $order->created_at }} UTC</small></td><td><a href="{{ route('viewUserDetails',$order->user_id) }}">{{ $order->fullname ?: 'User #'.$order->user_id }}</a></td><td>{{ $order->kind }} #{{ $order->item_id }}</td><td>{{ $order->currency_code }} {{ number_format($order->amount_minor/(10**(int)$currencies->get($order->currency_code,0)),(int)$currencies->get($order->currency_code,0)) }}</td><td>{{ $order->status }}@if($order->kind==='topup')
<small class="d-block">{{ $order->payment_provider ?? 'Provider unknown' }}</small>
@if($order->payment_review)<span class="badge text-bg-warning">{{ str_replace('_',' ', $order->payment_review) }}</span>@endif
@if($order->tracking_id && $order->payment_provider && $order->payment_review !== 'deleted_account')
<form method="post" action="{{ route('payments.reconcile') }}">@csrf<input type="hidden" name="id" value="{{ $order->id }}"><button class="btn btn-light btn-sm mt-2">Check status</button></form>@endif @endif</td></tr>@empty<tr><td colspan="5" class="aw-empty">No matching payments.</td></tr>@endforelse</tbody></table></div>@include('explore-operations.pagination',['page'=>$orders])</section>
@endsection
