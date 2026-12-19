@extends('include.app')
@section('header')
<style>
    /* ---- Experiences admin UI polish ---- */
    .adm-hero {
        background: linear-gradient(135deg, #ffa426 0%, #f6762c 100%);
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
    .adm-hero p { color: rgba(255,255,255,.88); margin: 2px 0 0; font-size: 13px; max-width: 760px; }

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
    .adm-card h4 { font-weight: 700; color: #191d21; font-size: 15.5px; }
    .hlp { color: #98a6ad; font-size: 12.5px; line-height: 1.55; }
    .adm-form label { font-weight: 600; font-size: 12.5px; color: #6c757d; margin-bottom: 2px; }
    .adm-form .form-control, .adm-form select { border-radius: 6px; border: 1px solid #dde2ec; }
    .adm-form .btn { border-radius: 6px; font-weight: 600; }
    .adm-form-inline { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
    .adm-form-inline .form-group { margin-bottom: 0; min-width: 150px; }
    .adm-form-inline .form-check { min-width: 0; padding-bottom: 6px; }
    .adm-form-inline .form-group-wide { flex: 1; min-width: 300px; }

    .bdg { display: inline-block; padding: 2px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
    .bdg-info { background: #eef1ff; color: #6777ef; }
    .bdg-ok { background: #e6f9f4; color: #0c9f80; }
    .bdg-warn { background: #fff5e6; color: #e69500; }
    .bdg-mute { background: #f0f2f5; color: #6c757d; }
</style>
@endsection

@section('content')
@php
$now = time();
$upcoming = $experiences->filter(function ($e) use ($now) { return $e->ends_at && strtotime($e->ends_at) > $now; })->count();
@endphp
<div class="card" style="border-radius: 10px; box-shadow: 0 4px 18px rgba(52,58,64,.06); border: none;">

    <div class="adm-hero">
        <div>
            <h4><i class="fas fa-calendar-alt mr-2"></i>{{ __('app.Experiences') }}</h4>
            <p>Events, parties &amp; live events. Times use UTC. Prices use minor currency units: UGX 37000 = UGX 37,000; USD 1000 = USD 10.00. Paid tickets use the KETUA wallet. Assign an approved organizer and configure host revenue share for payouts. Preview events cannot issue tickets.</p>
        </div>
    </div>

    <nav class="d-flex flex-wrap p-3" style="gap:10px;"><a class="btn btn-light" href="{{ route('experiences.admin') }}">All</a><a class="btn btn-light" href="{{ route('experiences.admin',['category'=>'party']) }}">Parties</a><a class="btn btn-light" href="{{ route('experiences.admin',['category'=>'event']) }}">Events</a><a class="btn btn-light" href="{{ route('experiences.admin',['category'=>'live']) }}">Live events</a><a class="btn btn-primary" href="{{ route('experiences.tickets') }}">Tickets &amp; attendees</a></nav>
    <div class="adm-statstrip">
        <div class="adm-stat">
            <div class="ic" style="background:#ffa426;"><i class="fas fa-calendar-alt"></i></div>
            <div><div class="val">{{ $experiences->count() }}</div><div class="lbl">{{ __('app.Total_Experiences') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#3dc9b3;"><i class="fas fa-bullhorn"></i></div>
            <div><div class="val">{{ $experiences->where('published', 1)->count() }}</div><div class="lbl">Published</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#6777ef;"><i class="fas fa-hourglass-half"></i></div>
            <div><div class="val">{{ $upcoming }}</div><div class="lbl">{{ __('app.Upcoming') }}</div></div>
        </div>
        <div class="adm-stat">
            <div class="ic" style="background:#fc544b;"><i class="fas fa-eye"></i></div>
            <div><div class="val">{{ $experiences->where('is_demo', 1)->count() }}</div><div class="lbl">{{ __('app.Preview_Only') }}</div></div>
        </div>
    </div>

    <div class="adm-body">
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(isset($errors) && $errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @foreach(collect([null])->concat($experiences) as $event)
        <div class="adm-card adm-form">
            <div class="d-flex flex-wrap align-items-center" style="gap:10px;">
                <h4 class="mb-0">{{ $event ? 'Edit: ' . $event->title : 'Create experience' }}</h4>
                @if($event)
                    @if($event->is_demo)<span class="bdg bdg-warn">Preview only</span>@endif
                    @if($event->published)<span class="bdg bdg-ok">Published</span>@else<span class="bdg bdg-mute">Draft</span>@endif
                @endif
            </div>
            <form method="post" action="{{ route('experiences.save') }}">
                @csrf
                @if($event)<input type="hidden" name="id" value="{{ $event->id }}">@endif
                <div class="adm-form-inline mt-2">
                    <div class="form-group"><label>Organizer user ID (blank = platform)</label><input class="form-control" type="number" name="owner_id" value="{{ $event->owner_id ?? '' }}" min="1"></div>
                    <div class="form-group"><label>Audience</label><select name="private" class="form-control"><option value="0" @selected(!($event->private ?? false))>Public</option><option value="1" @selected($event->private ?? false)>VIP · paid entry</option></select></div>
                    <div class="form-group"><label>Review status</label><select class="form-control" name="review_status">@foreach(['pending','approved','rejected'] as $status)<option @selected(($event->review_status ?? 'approved')===$status)>{{ $status }}</option>@endforeach</select></div>
                    <div class="form-group"><label>Review note</label><input class="form-control" name="review_note" value="{{ $event->review_note ?? '' }}" maxlength="2000"></div>
                    <div class="form-group form-group-wide">
                        <label>Title</label>
                        <input class="form-control" name="title" maxlength="120" value="{{ $event->title ?? '' }}" required>
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <select name="category" class="form-control">@foreach(['event','party','live'] as $category)<option value="{{ $category }}" @selected(($event->category ?? $categoryFilter ?? '') === $category)>{{ ucfirst($category) }}</option>@endforeach</select>
                    </div>
                    <div class="form-group form-group-wide">
                        <label>Description</label>
                        <textarea name="description" class="form-control" required>{{ $event->description ?? '' }}</textarea>
                    </div>
                    <div class="form-group form-group-wide">
                        <label>Venue</label>
                        <input name="venue" class="form-control" value="{{ $event->venue ?? '' }}" required>
                    </div>
                    <div class="form-group">
                        <label>Starts UTC</label>
                        <input type="datetime-local" name="starts_at" class="form-control" value="{{ $event ? date('Y-m-d\TH:i', strtotime($event->starts_at)) : '' }}" required>
                    </div>
                    <div class="form-group">
                        <label>Ends UTC</label>
                        <input type="datetime-local" name="ends_at" class="form-control" value="{{ $event ? date('Y-m-d\TH:i', strtotime($event->ends_at)) : '' }}" required>
                    </div>
                    <div class="form-group">
                        <label>Currency</label>
                        <select name="currency_code" class="form-control">@foreach($currencies as $currency)<option value="{{ $currency->code }}" @selected(($event->currency_code ?? 'UGX') === $currency->code)>{{ $currency->code }}</option>@endforeach</select>
                    </div>
                    <div class="form-group">
                        <label>Price in minor units</label>
                        <input type="number" name="amount_minor" min="0" class="form-control" value="{{ $event->amount_minor ?? 0 }}" required>
                    </div>
                    <div class="form-group">
                        <label>Capacity</label>
                        <input type="number" name="capacity" min="1" class="form-control" value="{{ $event->capacity ?? 100 }}" required>
                    </div>
                    <div class="form-group">
                        <input type="hidden" name="published" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="published" value="1" @checked($event->published ?? false) id="published-{{ $event ? $event->id : 'new' }}">
                            <label class="form-check-label" for="published-{{ $event ? $event->id : 'new' }}">Published</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <input type="hidden" name="is_demo" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_demo" value="1" @checked($event->is_demo ?? false) id="is_demo-{{ $event ? $event->id : 'new' }}">
                            <label class="form-check-label" for="is_demo-{{ $event ? $event->id : 'new' }}">Preview only</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <button class="btn btn-primary">Save experience</button>
                    </div>
                </div>
            </form>
            @if($event && $event->cover_path)
            <div class="mt-3"><a href="{{ route('covers.admin.preview',['kind'=>'event','id'=>$event->id]) }}" target="_blank" rel="noopener">Preview cover</a> · {{ $event->cover_status }}
              <form method="post" action="{{ route('covers.admin.review') }}">@csrf<input type="hidden" name="kind" value="event"><input type="hidden" name="id" value="{{ $event->id }}"><input type="hidden" name="revision" value="{{ hash('sha256',$event->cover_path) }}"><select name="status"><option value="approved">Approve cover</option><option value="rejected">Reject cover</option></select><button class="btn btn-sm btn-light">Save cover review</button></form>
            </div>
            @endif
        </div>
        @endforeach
    </div>
</div>
@endsection
