<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>KETUA — Admin verification</title>
    <link rel="stylesheet" href="{{ asset('asset/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('asset/css/style.css') }}">
</head>
<body>
<main class="container py-5"><div class="row justify-content-center"><div class="col-lg-6">
    <div class="card"><div class="card-body p-4">
        <p>KETUA Admin</p>
        @if($recoveryCodes)
            <h1 class="h3">Save your recovery codes</h1>
            <p>Your authenticator is connected. Store these codes in your password manager. Each code works once, if you lose access to your authenticator. They will only be shown here.</p>
            <ul>@foreach($recoveryCodes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
            <a class="btn btn-primary" href="{{ route((session('user_type') == 3) ? 'marketing.dashboard' : 'index') }}">I have saved my codes</a>
        @else
            <h1 class="h3">{{ $setup ? 'Set up your authenticator' : 'Verify your sign-in' }}</h1>
            @if($setup)
                <p>Add an account in your authenticator app, choose “Enter a setup key”, and enter:</p>
                <dl><dt>Account</dt><dd>KETUA Admin</dd><dt>Setup key</dt><dd class="text-break"><code>{{ $secret }}</code></dd><dt>Type</dt><dd>Time based · 6 digits · 30 seconds</dd></dl>
                <p>Enter the six-digit code from your authenticator to finish setup.</p>
            @else
                <p>Enter the current code from your authenticator, or an unused recovery code.</p>
            @endif
            @if($errors->any())<p class="text-danger" role="alert">{{ $errors->first() }}</p>@endif
            <form method="post" action="{{ route('admin.mfa.verify') }}">
                @csrf
                <label for="code">{{ $setup ? 'Authenticator code' : 'Authenticator or recovery code' }}</label>
                <input class="form-control mb-3" id="code" name="code" type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="64" required autofocus>
                <button class="btn btn-primary" type="submit">{{ $setup ? 'Enable and continue' : 'Verify and continue' }}</button>
            </form>
            <p class="mt-3"><a href="{{ route('admin.login') }}">Start sign-in again</a></p>
        @endif
    </div></div>
</div></div></main>
</body>
</html>
