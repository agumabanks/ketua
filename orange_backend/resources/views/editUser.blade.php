@extends('include.app')
@section('header')
<link rel="stylesheet" href="{{ asset('asset/css/admin-profile-editor.css') }}?v={{ filemtime(public_path('asset/css/admin-profile-editor.css')) }}">
<script src="{{ asset('asset/script/admin-profile-editor.js') }}?v={{ filemtime(public_path('asset/script/admin-profile-editor.js')) }}" defer></script>
@endsection
@section('content')
@php
    $mainPhoto=$data->images->first();
    $mainPhotoUrl=$mainPhoto ? (preg_match('~^https?://~i',$mainPhoto->image) ? $mainPhoto->image : url('public/storage/'.ltrim($mainPhoto->image,'/'))) : null;
    $editorSections=['profile'=>['Profile','far fa-user'],'photos'=>['Photos','far fa-images'],'preferences'=>['Preferences','fas fa-sliders-h'],'location'=>['Location & socials','fas fa-map-marker-alt'],'privacy'=>['Account & privacy','fas fa-shield-alt'],'security'=>['Sign-in & security','fas fa-key']];
@endphp
<div class="profile-editor" data-profile-errors='@json($errors->keys())'>
    <header class="pe-page-header"><div><a class="pe-back" href="{{ route('viewUserDetails',$data->id) }}">← Back to user profile</a><h1>Edit profile</h1><p>Keep {{ $data->fullname ?: 'this member' }}’s information accurate and up to date.</p></div><div class="pe-header-actions"><span class="pe-change-status" data-profile-status role="status">All changes saved</span><button type="submit" form="profile-editor-form" class="btn btn-primary pe-save-button">Save changes</button></div></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Changes were not saved.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@if($errors->has('profile_revision'))<a href="{{ route('editUser',$data->id) }}">Reload the latest profile</a>@endif<p class="mb-0 mt-2">Select any upload files again before saving.</p></div>@endif
    <div class="pe-member-banner"><div class="pe-member-identity">@if($mainPhotoUrl)<img class="pe-member-avatar" src="{{ $mainPhotoUrl }}" alt="Current profile photo">@else<span class="pe-member-avatar pe-avatar-fallback">{{ mb_strtoupper(mb_substr($data->fullname ?: 'U',0,1)) }}</span>@endif<div><h2>{{ $data->fullname ?: 'Unnamed member' }}</h2><p>{{ $data->username ? '@'.$data->username.' · ' : '' }}Member #{{ $data->id }}</p></div></div><div class="pe-member-badges"><span class="pe-badge {{ $data->is_block ? 'pe-badge-red' : 'pe-badge-green' }}">{{ $data->is_block ? 'Blocked account' : 'Active account' }}</span><span class="pe-badge">{{ (int)$data->is_verified===2 ? 'Identity verified' : 'Identity not verified' }}</span><a href="{{ route('viewUserDetails',$data->id) }}">View profile ↗</a></div></div>
    <nav class="pe-tabs" role="tablist" aria-label="Profile sections">@foreach($editorSections as $key=>$section)<button type="button" role="tab" id="pe-tab-{{ $key }}" aria-controls="pe-panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-profile-tab="{{ $key }}"><i class="{{ $section[1] }}" aria-hidden="true"></i>{{ $section[0] }}@if($key==='photos')<span>{{ $data->images->count() }}</span>@endif</button>@endforeach</nav>
    <div class="pe-editor-layout"><div class="pe-editor-main">
    <form action="{{ route('admin.users.update', $data->id) }}" method="POST" enctype="multipart/form-data" autocomplete="off" id="profile-editor-form">
        @csrf
        <input type="hidden" name="profile_revision" value="{{ old('profile_revision', $revision) }}">
        <div class="card pe-panel" id="pe-panel-profile" data-profile-panel="profile" role="tabpanel" aria-labelledby="pe-tab-profile"><div class="card-header"><div><h4>Personal information</h4><p>Your name, birthday, and the story behind the profile.</p></div></div><div class="card-body"><div class="row">
            @foreach(['fullname'=>'Full name', 'username'=>'Username'] as $field=>$label)
            <div class="col-md-6 form-group"><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" class="form-control" name="{{ $field }}" maxlength="{{ $field === 'fullname' ? 100 : 50 }}" value="{{ old($field, $data->$field) }}" @required($field === 'fullname')></div>
            @endforeach
            <div class="col-md-6 form-group"><label for="dob">Birthday</label><input id="dob" type="date" class="form-control" name="dob" value="{{ old('dob', $data->dob) }}" max="{{ now()->subYearsNoOverflow(18)->format('Y-m-d') }}"><small>Social profiles must be 18 or older. Clearing this requires profile setup before social use.</small></div>
            <div class="col-md-6 form-group"><label for="gender">Gender</label><select id="gender" class="form-control" name="gender">@foreach([''=>'Not set',1=>'Male',2=>'Female'] as $value=>$label)<option value="{{ $value }}" @selected((string)old('gender', $data->gender) === (string)$value)>{{ $label }}</option>@endforeach</select></div>
            @foreach(['bio'=>['Bio',1000,2], 'about'=>['About',5000,4]] as $field=>$options)
            <div class="col-12 form-group"><label for="{{ $field }}">{{ $options[0] }}</label><textarea id="{{ $field }}" class="form-control" name="{{ $field }}" maxlength="{{ $options[1] }}" rows="{{ $options[2] }}">{{ old($field, $data->$field) }}</textarea></div>
            @endforeach
        </div></div></div>

        <div class="card pe-panel" id="pe-panel-photos" data-profile-panel="photos" role="tabpanel" aria-labelledby="pe-tab-photos"><div class="card-header"><div><h4>Profile photos</h4><p>Choose the photos members see. The first retained photo is the main photo.</p></div></div><div class="card-body">
            <p class="section-help">Up to six photos, JPG, PNG or WebP, 10 MB each and 25 megapixels maximum. Upload up to 45 MB per save. The first photo is the main profile photo. Use Earlier / Later to change the order. You can remove all photos for moderation; the user will need photos for discovery.</p>
            <div class="photo-grid" id="profile-photo-grid" data-old-order='@json(old("photo_order", []))'>
                @forelse($data->images as $photo)
                <div class="photo-card" data-photo-id="{{ $photo->id }}">
                    <input type="hidden" name="photo_order[]" value="{{ $photo->id }}">
                    @php($photoUrl = preg_match('~^https?://~i', $photo->image) ? $photo->image : url('public/storage/'.ltrim($photo->image, '/')))
                    <a href="{{ $photoUrl }}" target="_blank" rel="noopener"><img src="{{ $photoUrl }}" alt="Profile photo {{ $loop->iteration }}" loading="lazy"></a>
                    <div class="my-2"><strong class="photo-position">{{ $loop->first ? 'Main photo' : 'Photo '.$loop->iteration }}</strong> <small>#{{ $photo->id }}</small></div>
                    <div class="d-flex mb-3" style="gap:8px;"><button type="button" class="btn btn-light btn-sm move-photo" data-direction="earlier">Earlier</button><button type="button" class="btn btn-light btn-sm move-photo" data-direction="later">Later</button></div>
                    <label class="pe-replace-photo" for="replace-{{ $photo->id }}"><i class="fas fa-exchange-alt" aria-hidden="true"></i> Replace photo</label>
                    <input class="pe-file-input" type="file" id="replace-{{ $photo->id }}" name="replace_photos[{{ $photo->id }}]" accept="image/jpeg,image/png,image/webp">
                    <label class="mt-3 pe-remove-label"><input type="checkbox" name="delete_photos[]" value="{{ $photo->id }}" class="remove-photo" @checked(in_array($photo->id, old('delete_photos', [])))> Remove on save</label>
                </div>
                @empty
                <p class="text-muted">This user has no profile photos. Add photos below.</p>
                @endforelse
            </div>
            <div class="form-group mt-4 pe-upload-area"><i class="fas fa-cloud-upload-alt" aria-hidden="true"></i><label for="new-photos">Add profile photos</label><input class="form-control-file" type="file" id="new-photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"><small>New photos are added after the retained photos, in file selection order.</small><div id="new-photo-previews" class="d-flex flex-wrap mt-2" style="gap:8px;"></div></div>
        </div></div>

        <div class="card pe-panel" id="pe-panel-preferences" data-profile-panel="preferences" role="tabpanel" aria-labelledby="pe-tab-preferences"><div class="card-header"><div><h4>A little more about them</h4><p>Manage discovery preferences, interests, and languages.</p></div></div><div class="card-body"><div class="row">
            <div class="col-md-6 form-group"><label for="gender_preferred">Interested in</label><select id="gender_preferred" class="form-control" name="gender_preferred">@foreach([''=>'Not set',1=>'Men',2=>'Women',3=>'Everyone'] as $value=>$label)<option value="{{ $value }}" @selected((string)old('gender_preferred',$data->gender_preferred) === (string)$value)>{{ $label }}</option>@endforeach</select></div>
            @foreach(['age_preferred_min'=>['Minimum preferred age',18,100], 'age_preferred_max'=>['Maximum preferred age',18,100], 'distance_preference'=>['Discovery distance (km)',1,20000]] as $field=>$options)
            <div class="col-md-6 form-group"><label for="{{ $field }}">{{ $options[0] }}</label><input type="number" class="form-control" id="{{ $field }}" name="{{ $field }}" min="{{ $options[1] }}" max="{{ $options[2] }}" value="{{ old($field, $data->$field) }}"></div>
            @endforeach
            <div class="col-md-6 form-group"><label for="relationship_goal_id">Relationship goal</label><select id="relationship_goal_id" class="form-control" name="relationship_goal_id"><option value="">Not set</option>@foreach($goals as $goal)<option value="{{ $goal->id }}" @selected((string)old('relationship_goal_id',$data->relationship_goal_id) === (string)$goal->id)>{{ $goal->title }}</option>@endforeach</select></div>
            <div class="col-md-6 form-group"><label for="religion_key">Religion</label><input id="religion_key" class="form-control" name="religion_key" list="religion-options" value="{{ old('religion_key', $data->religion_key) }}" maxlength="255"><datalist id="religion-options">@foreach($religions as $religion)<option value="{{ $religion->title }}">@endforeach</datalist></div>
            <div class="col-12 form-group"><label>Interests</label><input type="hidden" name="interests" value=""><div class="pe-choice-grid">@foreach($interests as $interest)<label><input type="checkbox" name="interest_ids[]" value="{{ $interest->id }}" @checked(in_array((string)$interest->id, array_map('strval', old('interest_ids', old('interests') !== null ? explode(',', old('interests')) : explode(',', (string)$data->interests)))))> {{ $interest->title }}</label>@endforeach</div></div>
            <div class="col-12 form-group"><label>Languages</label><input type="hidden" name="language_keys" value=""><div class="pe-choice-grid">@foreach($languages as $language)<label><input type="checkbox" name="languages_selected[]" value="{{ $language->title }}" @checked(in_array($language->title, old('languages_selected', old('language_keys') !== null ? explode(',', old('language_keys')) : explode(',', (string)$data->language_keys))))> {{ $language->title }}</label>@endforeach</div></div>
            <div class="col-md-6 form-group"><label for="app_language">App language</label><select id="app_language" class="form-control" name="app_language">@foreach([''=>'Not set','en'=>'English','fr'=>'French','sw'=>'Swahili'] as $value=>$label)<option value="{{ $value }}" @selected((string)old('app_language', $data->app_language) === (string)$value)>{{ $label }}</option>@endforeach</select></div>
        </div></div></div>

        <div class="card pe-panel" id="pe-panel-location" data-profile-panel="location" role="tabpanel" aria-labelledby="pe-tab-location"><div class="card-header"><div><h4>Location & social profiles</h4><p>Keep location details and social handles in one place.</p></div></div><div class="card-body"><div class="row">
            @foreach(['country'=>'Country','state'=>'State / region','city'=>'City','instagram'=>'Instagram','youtube'=>'YouTube','facebook'=>'Facebook'] as $field=>$label)
            <div class="col-md-4 form-group"><label for="{{ $field }}">{{ $label }}</label><input class="form-control" id="{{ $field }}" name="{{ $field }}" maxlength="{{ in_array($field,['country','state','city']) ? 100 : 255 }}" value="{{ old($field, $data->$field) }}"></div>
            @endforeach
            @foreach(['lattitude'=>['Latitude',-90,90], 'longitude'=>['Longitude',-180,180], 'location_accuracy_m'=>['Location accuracy (metres)',0,10000]] as $field=>$options)
            <div class="col-md-4 form-group"><label for="{{ $field }}">{{ $options[0] }}</label><input type="number" step="any" class="form-control" id="{{ $field }}" name="{{ $field }}" min="{{ $options[1] }}" max="{{ $options[2] }}" value="{{ old($field, $data->$field) }}"></div>
            @endforeach
        </div></div></div>

        <div class="card pe-panel" id="pe-panel-privacy" data-profile-panel="privacy" role="tabpanel" aria-labelledby="pe-tab-privacy"><div class="card-header"><div><h4>Account & privacy</h4><p>Control visibility, permissions, and account access.</p></div></div><div class="card-body"><div class="row">
            @foreach(['is_block'=>['Account access',[0=>'Active',1=>'Blocked']], 'is_fake'=>['Account type',[0=>'Real user',1=>'Demo / fake profile']], 'is_verified'=>['Identity verification',[0=>'Not verified',1=>'Pending review',2=>'Verified']], 'can_go_live'=>['Live hosting',[0=>'Not approved',1=>'Pending review',2=>'Approved']], 'is_notification'=>['Notifications',[0=>'Off',1=>'On']], 'is_video_call'=>['Video calls',[0=>'Off',1=>'On']], 'show_on_map'=>['Nearby visibility',[0=>'Off',1=>'On']], 'anonymous'=>['Anonymous mode',[0=>'Off',1=>'On']]] as $field=>$options)
            <div class="col-md-4 form-group"><label for="{{ $field }}">{{ $options[0] }}</label><select id="{{ $field }}" class="form-control" name="{{ $field }}">@foreach($options[1] as $value=>$label)<option value="{{ $value }}" @selected((int)old($field, $data->$field) === $value)>{{ $label }}</option>@endforeach</select></div>
            @endforeach
            @foreach(['blocked_users'=>'Blocked user IDs', 'hidden_user_ids'=>'Hidden user IDs'] as $field=>$label)
            <div class="col-md-6 form-group"><label for="{{ $field }}">{{ $label }}</label><textarea class="form-control" id="{{ $field }}" name="{{ $field }}" rows="2" maxlength="12000">{{ old($field, $data->$field) }}</textarea><small>Comma-separated IDs, or blank to clear.</small></div>
            @endforeach
        </div><p class="section-help mb-0">Live approval still requires broadcasting provider setup. Blocking an account signs out its mobile sessions.</p></div></div>

        <div class="card pe-panel" id="pe-panel-security" data-profile-panel="security" role="tabpanel" aria-labelledby="pe-tab-security"><div class="card-header"><div><h4>Sign-in & security</h4><p>Manage contact details, sign-in identity, and password recovery.</p></div></div><div class="card-body">
            <p class="section-help">Changing the sign-in identity or resetting the password signs out this user’s existing sessions. An identity change also unlinks the saved provider identity and phone verification. Changing an email clears its email verification. Provider-managed identifiers are shown below for reference.</p>
            <div class="row">
                @foreach(['name'=>'Account name', 'email'=>'Account email', 'identity'=>'Sign-in identity'] as $field=>$label)
                <div class="col-md-6 form-group"><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" class="form-control" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ old($field, $data->$field) }}" maxlength="255" required></div>
                @endforeach
                @if((int)$data->login_type === 4)
                <div class="col-md-6 form-group"><label for="new_phone">Phone number (sign-in)</label><input id="new_phone" class="form-control" name="new_phone" value="{{ old('new_phone', $data->phone_number) }}" placeholder="+256…"><small>Leave blank to keep the current sign-in. Changing the number updates the sign-in identity and clears its previous SMS verification.</small></div>
                @else
                <div class="col-md-6 form-group"><label for="phone_number">Contact phone number</label><input id="phone_number" class="form-control" name="phone_number" value="{{ old('phone_number', $data->phone_number) }}" placeholder="+256…"><small>Include the country code. Stored privately; editing a contact number does not change provider sign-in.</small></div>
                @endif
                <div class="col-md-6 form-group"><label for="password">New password</label><input id="password" class="form-control" type="password" name="password" minlength="12" maxlength="128" autocomplete="new-password"><small>Leave blank to keep the current password. Minimum 12 characters.</small></div>
                <div class="col-md-6 form-group"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password"></div>
            </div>
            <details class="pe-advanced"><summary>Provider and account records</summary><dl class="row mt-3"><dt class="col-sm-4">Firebase UID</dt><dd class="col-sm-8">{{ $data->firebase_uid ?: 'Not linked' }}</dd><dt class="col-sm-4">Phone verified at</dt><dd class="col-sm-8">{{ $data->phone_verified_at ?: 'Not verified' }}</dd><dt class="col-sm-4">Coin wallet</dt><dd class="col-sm-8">{{ $data->wallet ?? 0 }} coins — <a href="{{ route('viewUserDetails', $data->id) }}">Open wallet controls and user activity</a></dd><dt class="col-sm-4">Earning account / cash payouts</dt><dd class="col-sm-8"><a href="{{ route('earnings.admin', ['account_status'=>'all']) }}">Manage earning approval and payouts</a></dd></dl></details>
        </div></div>
        <div class="save-bar"><button type="submit" class="btn btn-primary pe-save-button" id="save-profile">Save profile and photos</button><a class="btn btn-light" href="{{ route('editUser', $data->id) }}">Discard changes</a><span id="save-status" role="status" class="text-muted"></span><span class="pe-save-help">Profile and photo changes save together.</span></div>
    </form>
    </div><aside class="pe-editor-aside"><div class="pe-side-card"><span class="pe-side-icon"><i class="far fa-edit" aria-hidden="true"></i></span><h3>A thoughtful profile</h3><p>Edit one section at a time. Your changes stay in the form as you switch tabs.</p><div class="pe-side-divider"></div><strong>Before you save</strong><ul><li>Review the member’s information.</li><li>Check the main photo and order.</li><li>Save all changes together.</li></ul><small>Members see updates when the app next refreshes their profile.</small></div><a class="pe-help-link" href="{{ route('viewUserDetails',$data->id) }}">View member activity <span>↗</span></a><a class="pe-help-link" href="{{ route('users') }}">Back to user directory <span>↗</span></a></aside></div>
</div>
@endsection
