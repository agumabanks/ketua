@php
    $isMarketing = (int) session('user_type') === 3;
    $workspaceApps=config('admin_apps');
    if ($isMarketing) {
        $workspaceApps=[['id'=>'marketing','name'=>'Marketing','icon'=>'fas fa-bullhorn','color'=>'purple','description'=>'Client growth and new customers','items'=>[
            ['route'=>'marketing.dashboard','label'=>'New clients'],
            ['route'=>'marketing.clients','label'=>'Client list'],
        ]]];
    }
    $navUrl=fn($item)=>route($item['route'],$item['query'] ?? []).(!empty($item['hash']) ? '#'.$item['hash'] : '');
    $matchesPage=function($item) {
        if(!request()->routeIs($item['route']) && !($item['route']==='users' && request()->routeIs('viewUserDetails','editUser')))return false;
        foreach(($item['query'] ?? []) as $key=>$value)if((string)request($key)!==(string)$value)return false;
        return true;
    };
    $currentApp=$workspaceApps[0];$currentPage='Dashboard';
    foreach($workspaceApps as $workspaceApp)foreach($workspaceApp['items'] as $item)if($matchesPage($item) && empty($item['hash'])){$currentApp=$workspaceApp;$currentPage=$item['label'];}
    if(request()->routeIs('viewUserDetails','editUser'))$currentPage='User profile';
@endphp
<nav class="main-navbar admin-topbar wa-header" aria-label="Admin toolbar">
    <div class="wa-brand-area"><button type="button" class="admin-menu-toggle wa-icon-button" aria-label="Toggle navigation" aria-controls="admin-sidebar" aria-expanded="true"><i class="fas fa-bars" aria-hidden="true"></i></button><a class="wa-wordmark" href="{{ $isMarketing ? route('marketing.dashboard') : route('index') }}"><span class="wa-logo">K</span><span>{{ session('app_name','KETUA') }} <small>Workspace</small></span></a></div>
    <div class="wa-search-area"><div class="wa-global-search"><i class="fas fa-search" aria-hidden="true"></i><label class="sr-only" for="workspace-search">Search apps and pages</label><input id="workspace-search" type="search" placeholder="Search apps and pages" autocomplete="off" aria-controls="workspace-search-results" aria-expanded="false"><kbd>/</kbd></div><div class="wa-search-results" id="workspace-search-results" hidden><span class="wa-search-caption">APPS &amp; PAGES</span>@foreach($workspaceApps as $workspaceApp)@foreach($workspaceApp['items'] as $item)<a href="{{ $navUrl($item) }}" data-search-page="{{ mb_strtolower($workspaceApp['name'].' '.$item['label']) }}"><span class="wa-app-icon wa-{{ $workspaceApp['color'] }}"><i class="{{ $workspaceApp['icon'] }}" aria-hidden="true"></i></span><span>{{ $item['label'] }}<small>{{ $workspaceApp['name'] }}</small></span></a>@endforeach @endforeach<p class="wa-search-empty" hidden>No matching pages. Try “AirStay”, “earnings”, or “users”.</p></div></div>
    <div class="wa-header-actions">@if(!$isMarketing)<a class="wa-icon-button wa-notifications" href="{{ route('earnings.applications') }}" aria-label="Earning applications: {{ $adminQueues['applications'] ?? 0 }} pending"><i class="far fa-bell" aria-hidden="true"></i>@if(($adminQueues['applications'] ?? 0)>0)<b>{{ $adminQueues['applications'] }}</b>@endif</a>@endif<button type="button" class="wa-icon-button" id="workspace-launcher-toggle" aria-label="Open app launcher" aria-expanded="false" aria-controls="workspace-launcher"><span class="wa-nine-dots" aria-hidden="true">@foreach(range(1,9) as $dot)<i></i>@endforeach</span></button><button class="wa-account-button" id="workspace-account-toggle" type="button" aria-label="Account menu" aria-expanded="false" aria-controls="workspace-account">{{ mb_strtoupper(mb_substr(session('user_name','A'),0,1)) }}</button></div>
</nav>
<div class="wa-launcher" id="workspace-launcher" hidden role="dialog" aria-label="Workspace apps"><div class="wa-popover-heading"><strong>Your KETUA apps</strong><button type="button" class="wa-icon-button" data-close-workspace-panel aria-label="Close app launcher">×</button></div><div class="wa-launcher-grid">@foreach($workspaceApps as $workspaceApp)<a href="{{ $navUrl($workspaceApp['items'][0]) }}"><span class="wa-app-icon wa-{{ $workspaceApp['color'] }}"><i class="{{ $workspaceApp['icon'] }}" aria-hidden="true"></i></span><span>{{ $workspaceApp['name'] }}</span></a>@endforeach</div><div class="wa-launcher-foot">One workspace. All your operations.</div></div>
<div class="wa-account-menu" id="workspace-account" hidden><span class="wa-account-large">{{ mb_strtoupper(mb_substr(session('user_name','A'),0,1)) }}</span><strong>{{ session('user_name','Administrator') }}</strong><small>{{ $isMarketing ? 'Marketing staff · KETUA Workspace' : 'Administrator · KETUA Workspace' }}</small>@if(!$isMarketing)<a href="{{ route('setting') }}">Workspace settings</a>@endif<form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-link">Sign out</button></form></div>
<button class="admin-nav-overlay" type="button" aria-label="Close navigation" tabindex="-1"></button>
<div class="main-sidebar wa-sidebar" id="admin-sidebar">
    <div class="wa-sidebar-label">CURRENT APP <button class="wa-icon-button" type="button" data-open-workspace-launcher aria-label="Switch app"><i class="fas fa-th" aria-hidden="true"></i></button></div>
    <div class="wa-selected-app"><span class="wa-app-icon wa-{{ $currentApp['color'] }}"><i class="{{ $currentApp['icon'] }}" aria-hidden="true"></i></span><div><strong>{{ $currentApp['name'] }}</strong><small>{{ $currentApp['description'] }}</small></div></div>
    <aside id="sidebar-wrapper" aria-label="{{ $currentApp['name'] }} navigation"><div class="wa-app-list">
        <section class="wa-module wa-module-current" data-workspace-app="{{ $currentApp['id'] }}">
            <ul class="wa-module-items wa-selected-app-items" id="app-items-{{ $currentApp['id'] }}">
                @foreach($currentApp['items'] as $item)
                @php($itemActive=$matchesPage($item) && empty($item['hash']) && ($currentPage===$item['label'] || ($currentPage==='User profile' && $item['route']==='users')))
                <li><a href="{{ $navUrl($item) }}" data-workspace-page @if($itemActive) aria-current="page" @endif><span>{{ $item['label'] }}</span>@if(isset($item['queue']) && ($adminQueues[$item['queue']] ?? 0)>0)<b>{{ $adminQueues[$item['queue']] }}</b>@endif</a></li>
                @endforeach
            </ul>
        </section>
    </div></aside>
    <button class="wa-switch-app" type="button" data-open-workspace-launcher><i class="fas fa-th" aria-hidden="true"></i> Switch app</button>
    <div class="admin-sidebar-footer"><span class="admin-status-dot"></span><span>{{ $isMarketing ? 'Marketing staff' : 'Workspace admin' }}</span><span>EAT · UTC+3</span></div>
</div>
