@extends('include.app')
@section('header')
<style>
    .user-details { max-width:1280px; margin:auto; color:#263243; }
    .user-details .ud-hero { background:#fff; border:1px solid #e7ebf0; border-radius:16px; padding:26px; margin-bottom:20px; display:flex; align-items:center; gap:20px; flex-wrap:wrap; }
    .user-details .ud-avatar { width:88px; height:88px; object-fit:cover; border-radius:20px; background:#edf1f7; display:flex; align-items:center; justify-content:center; font-size:32px; font-weight:700; flex-shrink:0; }
    .user-details h1 { font-size:25px; margin:0 0 7px; color:#192538; font-weight:700; }
    .user-details h2 { font-size:17px; font-weight:700; color:#192538; margin:0; }
    .user-details h3 { font-size:14px; font-weight:700; color:#192538; }
    .user-details .ud-muted { color:#697787; font-size:13px; }
    .user-details .ud-actions { display:flex; flex-wrap:wrap; gap:10px; margin-left:auto; }
    .user-details .ud-tags { display:flex; flex-wrap:wrap; gap:7px; margin-top:10px; }
    .user-details .ud-tag { font-size:12px; padding:4px 10px; border-radius:20px; background:#eef2f7; color:#44536a; }
    .user-details .ud-tag.good { background:#e5f5ed; color:#24724e; }
    .user-details .ud-tag.warn { background:#fff1dc; color:#945a13; }
    .user-details .ud-tag.bad { background:#fde9e8; color:#a13a36; }
    .user-details .ud-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; margin-bottom:20px; }
    .user-details .ud-stat { background:white; border:1px solid #e7ebf0; border-radius:12px; padding:18px 20px; }
    .user-details .ud-stat strong { display:block; font-size:23px; color:#192538; }
    .user-details .ud-nav { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:20px; }
    .user-details .ud-nav a { background:white; border:1px solid #dce2eb; border-radius:8px; padding:8px 14px; color:#44536a; }
    .user-details .ud-layout { display:grid; grid-template-columns:minmax(260px,320px) minmax(0,1fr); gap:20px; align-items:start; }
    .user-details .ud-layout > div { min-width:0; }
    .user-details .ud-card { background:#fff; border:1px solid #e7ebf0; border-radius:12px; margin-bottom:20px; overflow:hidden; scroll-margin-top:90px; }
    .user-details .ud-card-head { padding:19px 22px; border-bottom:1px solid #edf0f5; display:flex; justify-content:space-between; gap:10px; align-items:center; flex-wrap:wrap; }
    .user-details .ud-card-body { padding:20px 22px; }
    .user-details dl { margin:0; }
    .user-details .ud-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px 26px; }
    .user-details .ud-fields.single { grid-template-columns:minmax(0,1fr); }
    .user-details dt { font-size:12px; color:#697787; font-weight:500; margin:0 0 4px; }
    .user-details dd { margin:0; font-size:14px; line-height:1.55; overflow-wrap:anywhere; white-space:pre-wrap; }
    .user-details .ud-copy { white-space:pre-wrap; overflow-wrap:anywhere; line-height:1.65; }
    .user-details .ud-phone { font-size:20px; font-weight:600; color:#192538; }
    .user-details .ud-gallery { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr)); gap:12px; }
    .user-details .ud-gallery img { display:block; width:100%; height:200px; min-height:200px; object-fit:cover; border-radius:8px; background:#edf1f7; }
    .user-details .ud-photo-label { display:block; font-size:12px; color:#697787; padding-top:7px; }
    .user-details .ud-empty { border:1px dashed #dce2eb; border-radius:8px; padding:18px; color:#697787; font-size:13px; margin:0; }
    .user-details .ud-table { overflow-x:auto; }
    .user-details table { width:100%; font-size:13px; border-collapse:collapse; }
    .user-details th { text-align:left; background:#f7f9fc; color:#697787; font-weight:600; }
    .user-details th,.user-details td { padding:12px 16px; border-bottom:1px solid #edf0f5; vertical-align:top; }
    .user-details .ud-ref { font-size:11px; overflow-wrap:anywhere; }
    .user-details .ud-content { border-bottom:1px solid #edf0f5; padding:20px 22px; }
    .user-details .ud-content:last-child { border-bottom:0; }
    .user-details .ud-media { display:flex; flex-wrap:wrap; gap:10px; margin-top:12px; }
    .user-details .ud-media img { width:150px; height:150px; min-height:150px; object-fit:cover; border-radius:8px; }
    .user-details .ud-media video { width:100%; max-width:360px; max-height:260px; border-radius:8px; }
    .user-details .ud-content-meta { display:flex; flex-wrap:wrap; align-items:center; gap:12px; justify-content:space-between; margin-bottom:10px; }
    .user-details .ud-danger { border-top:1px solid #edf0f5; padding-top:16px; margin-top:18px; }
    .user-details .ud-status { display:none; margin-bottom:16px; padding:12px 16px; border-radius:8px; background:#fff1dc; color:#945a13; }
    @media(max-width:1100px) { .user-details .ud-layout { grid-template-columns:minmax(0,1fr); } .user-details .ud-fields.single { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:1024px) { .main-content:has(.user-details) { padding-left:16px !important; padding-right:16px !important; margin-left:0 !important; } }
    @media(max-width:600px) { .user-details .ud-stats { grid-template-columns:repeat(2,minmax(0,1fr)); } .user-details .ud-fields,.user-details .ud-fields.single { grid-template-columns:minmax(0,1fr); } .user-details .ud-hero { padding:20px; } .user-details .ud-actions { margin-left:0; } .user-details h1 { font-size:22px; } }
</style>
<script src="{{ asset('asset/script/viewuser.js') }}?v=20261030-details-2" defer></script>
@endsection
@section('content')
@php
    $date = function ($value) { if (!$value) return 'Not recorded'; try { return \Carbon\Carbon::parse($value,'UTC')->setTimezone('Africa/Kampala')->format('d M Y, H:i').' EAT'; } catch (\Throwable $e) { return 'Not recorded'; } };
    $mediaUrl = fn($path) => !$path ? null : (preg_match('~^https?://~i',$path) ? $path : url('public/storage/'.ltrim($path,'/')));
    $money = function ($code, $amount) use ($currencies) { $currency=$currencies->get($code); return $code.' '.($currency ? number_format($amount / (10 ** (int)$currency->decimals), (int)$currency->decimals) : number_format($amount).' minor units'); };
    $text = fn($value) => $value === null || $value === '' ? 'Not provided' : $value;
    $gender = [1=>'Male',2=>'Female'][(int)$data->gender] ?? 'Not provided';
    $preferred = [1=>'Men',2=>'Women',3=>'Everyone'][(int)$data->gender_preferred] ?? 'Not provided';
    $verification = [0=>'Not verified',1=>'Pending review',2=>'Verified'][(int)$data->is_verified] ?? 'Not recorded';
    $liveStatus = [0=>'Not approved',1=>'Pending review',2=>'Approved'][(int)$data->can_go_live] ?? 'Not recorded';
    $emailAlias = str_ends_with((string)$data->email,'.ketua.local') || str_ends_with((string)$data->email,'@ketua.local');
    $phone = $data->phone_number;
    $profileFields = ['Full name'=>$data->fullname,'Username'=>$data->username,'Birthday'=>$data->dob,'Gender'=>$gender,'Country'=>$data->country,'State / region'=>$data->state,'City'=>$data->city];
    $preferenceFields = ['Interested in'=>$preferred,'Minimum preferred age'=>$data->age_preferred_min,'Maximum preferred age'=>$data->age_preferred_max,'Discovery distance (km)'=>$data->distance_preference,'Relationship goal'=>$matchedRelationshipGoal?->title,'Religion'=>$data->religion_key,'Languages'=>$data->language_keys,'App language'=>$data->app_language];
    $privacyFields = ['Anonymous mode'=>$data->anonymous ? 'On' : 'Off','Nearby visibility'=>$data->show_on_map ? 'On' : 'Off','Notifications'=>$data->is_notification ? 'On' : 'Off','Video calls'=>$data->is_video_call ? 'On' : 'Off','Blocked user IDs'=>$data->blocked_users,'Hidden user IDs'=>$data->hidden_user_ids,'Latitude'=>$data->lattitude,'Longitude'=>$data->longitude,'Location accuracy (metres)'=>$data->location_accuracy_m,'Location updated'=>$date($data->location_updated_at)];
@endphp
<div class="user-details" data-user-id="{{ $data->id }}" data-users-url="{{ route('users') }}">
    <div class="ud-hero">
        @if($data->images->isNotEmpty())<img class="ud-avatar" src="{{ $mediaUrl($data->images->first()->image) }}" alt="Main profile photo">@else<div class="ud-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($data->fullname ?: 'U',0,1)) }}</div>@endif
        <div><h1>{{ $data->fullname ?: 'Unnamed user' }}</h1><div class="ud-muted">{{ $data->username ? '@'.$data->username.' · ' : '' }}User #{{ $data->id }} · {{ $gender }}</div><div class="ud-tags"><span class="ud-tag {{ $data->is_block ? 'bad' : 'good' }}">{{ $data->is_block ? 'Blocked' : 'Active' }}</span><span class="ud-tag {{ (int)$data->is_verified === 2 ? 'good' : 'warn' }}">{{ $verification }}</span><span class="ud-tag">{{ $data->is_fake ? 'Demo / fake profile' : 'Real user' }}</span></div></div>
        <div class="ud-actions"><a class="btn btn-primary" href="{{ route('editUser',$data->id) }}">Edit profile &amp; photos</a><a class="btn btn-light" href="{{ route('users') }}">Back to users</a></div>
    </div>
    <div class="ud-status" id="user-action-status" role="status"></div>
    @if (\App\Services\DiscoveryReplay::canManage() && \App\Services\DiscoveryReplay::eligibleViewer($data))
        <section class="ud-card">
            <div class="ud-card-head">
                <h2>Discovery</h2>
                <a class="btn btn-light" href="{{ route('discovery.preview', $data->id) }}">Preview passed profiles reset</a>
            </div>
        </section>
    @endif
    <div class="ud-stats">
        @foreach(['Followers'=>$followersCount,'Following'=>$followingCount,'Posts'=>$posts?->total() ?? 0,'Coin wallet'=>(int)$data->wallet] as $label=>$value)<div class="ud-stat"><strong>{{ number_format($value) }}</strong><span class="ud-muted">{{ $label }}</span></div>@endforeach
    </div>
    <nav class="ud-nav" aria-label="User details sections"><a href="#profile-details">Profile</a><a href="#profile-photos">Photos</a><a href="#preferences">Preferences</a><a href="#account-settings">Account</a><a href="#wallet-activity">Wallet &amp; earnings</a><a href="#user-content">Posts &amp; stories</a></nav>
    <div class="ud-layout">
        <div>
            <section class="ud-card"><div class="ud-card-head"><h2>Contact details</h2></div><div class="ud-card-body">
                <dl class="ud-fields single"><div><dt>Phone number</dt><dd>@if($phone)<a class="ud-phone" href="tel:{{ $phone }}">{{ $phone }}</a>@else<span>Not recorded</span>@endif</dd></div><div><dt>Phone verification</dt><dd>{{ $data->phone_verified_at ? 'SMS verified · '.$date($data->phone_verified_at) : 'Not SMS-verified' }}</dd></div><div><dt>{{ $emailAlias ? 'Generated email alias' : 'Email address' }}</dt><dd>{{ $text($data->email) }}</dd></div></dl>
                @if(!$phone)<p class="ud-muted mt-3 mb-0">{{ (int)$data->login_type === 4 ? 'This older phone account stored only a sign-in hash. Its number will be saved on the next successful phone sign-in, or an admin can enter it in Edit profile.' : 'No contact phone was supplied for this account. An admin can add one in Edit profile.' }}</p>@endif
                @if($emailAlias)<p class="ud-muted mt-3 mb-0">This is an internal account alias, not a contact mailbox.</p>@endif
            </div></section>
            <section class="ud-card" id="account-settings"><div class="ud-card-head"><h2>Account status</h2></div><div class="ud-card-body">
                <dl class="ud-fields single">@foreach(['Access'=>$data->is_block ? 'Blocked' : 'Active','Identity verification'=>$verification,'Live hosting'=>$liveStatus,'Earning account'=>$earningAccount ? ucfirst($earningAccount->status) : 'Not requested','Active mobile sessions'=>$sessionCount,'Created'=>$date($data->created_at)] as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                <div class="ud-danger"><button class="btn {{ $data->is_block ? 'btn-outline-success' : 'btn-outline-danger' }} btn-sm" type="button" data-user-action="{{ $data->is_block ? route('unblockUser') : route('blockUser') }}" data-confirm="{{ $data->is_block ? 'Unblock this account?' : 'Block this account? The user will lose access.' }}">{{ $data->is_block ? 'Unblock account' : 'Block account' }}</button><details class="mt-3"><summary class="ud-muted">Delete account</summary><p class="ud-muted mt-2">Permanently delete this user and schedule account-data cleanup. Financial records are retained.</p><button class="btn btn-outline-danger btn-sm" type="button" data-user-action="{{ route('deleteUserFromAdmin') }}" data-confirm="Permanently delete this user and their profile? This cannot be undone." data-delete-account="1">Delete this account</button></details></div>
            </div></section>
            <section class="ud-card"><div class="ud-card-head"><h2>Admin moderation</h2></div><div class="ud-card-body">@if(session('success'))<p>{{ session('success') }}</p>@endif @if($errors->any())<p class="text-danger">{{ $errors->first() }}</p>@endif<p>Moderation: {{ $data->moderation_status ?? 'active' }}</p><p>{{ $data->moderation_note }}</p><form method="post" action="{{ route('users.moderation') }}">@csrf<input type="hidden" name="user_id" value="{{ $data->id }}"><label for="moderation-reason">Reason</label><textarea class="form-control mb-3" id="moderation-reason" name="note" minlength="5" maxlength="2000" required></textarea><button class="btn btn-outline-danger btn-sm" name="action" value="block">Block</button> <button class="btn btn-danger btn-sm" name="action" value="ban" data-confirm="Ban this account and revoke all mobile sessions?">Ban</button> <button class="btn btn-light btn-sm" name="action" value="restore">Restore access</button></form><small>Blocking or banning revokes sessions and removes this provider’s offers from Explore. Restoring access is an explicit admin decision.</small></div></section>
            <section class="ud-card"><div class="ud-card-head"><h2>Sign-in records</h2></div><div class="ud-card-body"><dl class="ud-fields single">@foreach(['Sign-in method'=>[1=>'Google',2=>'Apple',3=>'Facebook',4=>'Phone / password'][(int)$data->login_type] ?? 'Provider / legacy','Account name'=>$data->name,'Sign-in identity'=>$data->identity,'Firebase UID'=>$data->firebase_uid,'Email verified'=>$date($data->email_verified_at),'Device type'=>$data->device_type,'Test-coin account'=>$data->qa_coin_mode ? 'Yes' : 'No'] as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $text($value) }}</dd></div>@endforeach</dl><p class="ud-muted mt-3 mb-0">Passwords and bearer tokens are never displayed. Use Edit profile to reset a password.</p></div></section>
        </div>
        <div>
            <section class="ud-card" id="profile-photos"><div class="ud-card-head"><h2>Profile photos <span class="ud-muted">({{ $data->images->count() }})</span></h2><a href="{{ route('editUser',$data->id) }}#profile-photos">Manage photos</a></div><div class="ud-card-body"><div class="ud-gallery">@forelse($data->images as $photo)<a href="{{ $mediaUrl($photo->image) }}" target="_blank" rel="noopener"><img src="{{ $mediaUrl($photo->image) }}" alt="Profile photo {{ $loop->iteration }}" loading="lazy"><span class="ud-photo-label">{{ $loop->first ? 'Main photo' : 'Photo '.$loop->iteration }}</span></a>@empty<p class="ud-empty">No profile photos uploaded.</p>@endforelse</div></div></section>
            <section class="ud-card" id="profile-details"><div class="ud-card-head"><h2>Profile details</h2></div><div class="ud-card-body"><dl class="ud-fields">@foreach($profileFields as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $text($value) }}</dd></div>@endforeach</dl><h3 class="mt-4">Bio</h3><p class="ud-copy">{{ $text($data->bio) }}</p><h3 class="mt-3">About</h3><p class="ud-copy mb-0">{{ $text($data->about) }}</p></div></section>
            <section class="ud-card" id="preferences"><div class="ud-card-head"><h2>Preferences &amp; interests</h2></div><div class="ud-card-body"><dl class="ud-fields">@foreach($preferenceFields as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $text($value) }}</dd></div>@endforeach</dl><h3 class="mt-4">Interests</h3><div class="ud-tags">@forelse($interestTitles as $title)<span class="ud-tag">{{ $title }}</span>@empty<span class="ud-muted">Not provided</span>@endforelse</div><h3 class="mt-4">Social profiles</h3><dl class="ud-fields">@foreach(['Instagram'=>$data->instagram,'YouTube'=>$data->youtube,'Facebook'=>$data->facebook] as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $text($value) }}</dd></div>@endforeach</dl></div></section>
            <section class="ud-card"><div class="ud-card-head"><h2>Privacy &amp; location</h2><a href="{{ route('editUser',$data->id) }}">Edit settings</a></div><div class="ud-card-body"><dl class="ud-fields">@foreach($privacyFields as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $text($value) }}</dd></div>@endforeach</dl></div></section>
            <section class="ud-card" id="wallet-activity"><div class="ud-card-head"><h2>Wallet &amp; earnings</h2><a href="{{ route('earnings.admin',['account_status'=>'all']) }}">Earning approvals &amp; payouts</a></div><div class="ud-card-body"><dl class="ud-fields"><div><dt>Coin wallet</dt><dd>{{ number_format((int)$data->wallet) }} coins</dd></div><div><dt>Recorded collected coins</dt><dd>{{ number_format((int)$data->total_collected) }}</dd></div>@foreach($wallets as $wallet)<div><dt>{{ $wallet->currency_code }} cash wallet{{ $wallet->frozen ? ' · Frozen' : '' }}</dt><dd>{{ $money($wallet->currency_code,$wallet->balance_minor) }}</dd></div>@endforeach</dl>
                @if($earningAccount)<h3 class="mt-4">Earning application</h3><p class="ud-copy">{{ $text($earningAccount->note) }}</p><p class="ud-muted">Review: {{ $earningAccount->review_note ?? 'No separate review note recorded.' }}</p>@endif
                @if($earnerServices->isNotEmpty())<h3 class="mt-4">Approved / requested service categories</h3>@foreach($earnerServices as $service)<p>{{ \App\Services\EarnerAccess::CATEGORIES[$service->category] ?? $service->category }} · {{ $service->status }}</p>@endforeach<a href="{{ route('earnings.applications',['user_id'=>$data->id,'account_status'=>'all']) }}">Review this member’s categories</a>@endif
                <h3 class="mt-4">Memberships</h3>@forelse($subscriptions as $subscription)<p class="mb-2">{{ ucfirst($subscription->plan) }} · {{ ucfirst($subscription->status) }} · {{ $subscription->expires_at ? 'Expires '.$date($subscription->expires_at) : 'No expiry recorded' }}</p>@empty<p class="ud-muted mb-0">No memberships recorded.</p>@endforelse
            </div></section>
            <section class="ud-card"><div class="ud-card-head"><h2>Recent payment &amp; purchase activity</h2><span class="ud-muted">Latest 10 orders</span></div>@if($orders->isEmpty())<div class="ud-card-body"><p class="ud-empty">No payment or purchase orders recorded.</p></div>@else<div class="ud-table"><table><thead><tr><th>Order / date</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead><tbody>@foreach($orders as $order)<tr><td><div class="ud-ref">{{ $order->id }}</div><div class="ud-muted">{{ $date($order->created_at) }}</div></td><td>{{ ucfirst($order->kind) }}</td><td>{{ $money($order->currency_code,$order->amount_minor) }}</td><td>{{ ucfirst($order->status) }}</td></tr>@endforeach</tbody></table></div>@endif</section>
            <section class="ud-card"><div class="ud-card-head"><h2>Recent reservations</h2><span class="ud-muted">Latest 5 requests</span></div>@if($reservations->isEmpty())<div class="ud-card-body"><p class="ud-empty">No reservation requests recorded.</p></div>@else<div class="ud-table"><table><thead><tr><th>Reference / date</th><th>Listing</th><th>Quote</th><th>Status</th></tr></thead><tbody>@foreach($reservations as $reservation)<tr><td><div class="ud-ref">{{ $reservation->reference }}</div><div class="ud-muted">{{ $date($reservation->created_at) }}</div></td><td>#{{ $reservation->listing_id }}</td><td>{{ $money($reservation->currency_code,$reservation->total_minor) }}</td><td>{{ ucfirst($reservation->status) }}</td></tr>@endforeach</tbody></table></div>@endif</section>
            <section class="ud-card" id="user-content"><div class="ud-card-head"><h2>Posts <span class="ud-muted">({{ $posts?->total() ?? 0 }})</span></h2></div>
                @forelse($posts ?? [] as $post)<article class="ud-content"><div class="ud-content-meta"><span class="ud-muted">#{{ $post->id }} · {{ $date($post->created_at) }} · {{ (int)$post->likes_count }} likes · {{ (int)$post->comments_count }} comments</span><button class="btn btn-outline-danger btn-sm" type="button" data-content-action="{{ route('deletePostFromUserPostTable') }}" data-content-key="post_id" data-content-id="{{ $post->id }}" data-confirm="Delete this post?">Remove post</button></div><p class="ud-copy mb-0">{{ $post->description ?: 'No description' }}</p><div class="ud-media">@foreach($post->content as $content)@if((int)$content->content_type === 1)<video controls preload="none" src="{{ $mediaUrl($content->content) }}"></video>@else<a href="{{ $mediaUrl($content->content) }}" target="_blank" rel="noopener"><img src="{{ $mediaUrl($content->content) }}" alt="Post attachment" loading="lazy"></a>@endif @endforeach</div></article>@empty<div class="ud-card-body"><p class="ud-empty">No posts shared.</p></div>@endforelse
                @if($posts?->hasPages())<div class="ud-card-body d-flex justify-content-between">@if($posts->previousPageUrl())<a href="{{ $posts->previousPageUrl() }}#user-content">Previous</a>@else<span></span>@endif<span class="ud-muted">Page {{ $posts->currentPage() }} of {{ $posts->lastPage() }}</span>@if($posts->nextPageUrl())<a href="{{ $posts->nextPageUrl() }}#user-content">Next</a>@endif</div>@endif
            </section>
            <section class="ud-card"><div class="ud-card-head"><h2>Active stories</h2><span class="ud-muted">Last 24 hours</span></div>@forelse($stories as $story)<article class="ud-content"><div class="ud-content-meta"><span class="ud-muted">#{{ $story->id }} · {{ $date($story->created_at) }}</span><button class="btn btn-outline-danger btn-sm" type="button" data-content-action="{{ route('deleteStoryFromAdmin') }}" data-content-key="story_id" data-content-id="{{ $story->id }}" data-confirm="Delete this story?">Remove story</button></div><div class="ud-media">@if((int)$story->type === 1)<video controls preload="none" src="{{ $mediaUrl($story->content) }}"></video>@else<a href="{{ $mediaUrl($story->content) }}" target="_blank" rel="noopener"><img src="{{ $mediaUrl($story->content) }}" alt="Story" loading="lazy"></a>@endif</div></article>@empty<div class="ud-card-body"><p class="ud-empty">No active stories.</p></div>@endforelse</section>
        </div>
    </div>
</div>
@endsection
