<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, shrink-to-fit=no" name="viewport">
    <title>KETUA — Admin sign-in</title>
    <link rel='shortcut icon' type='image/x-icon' href="{{ asset('asset/img/favicon.png') }}" style="width: 2px !important;" />

    <link rel="stylesheet" href="{{ asset('asset/css/bootstrap.min.css') }}" type="text/css" />
    <link rel="stylesheet" href="{{ asset('asset/cdncss/iziToast.css') }}" type="text/css" />
    <link rel="stylesheet" href="{{ asset('asset/css/style.css') }}">
</head>

<body>
    <div class="login-page">
        <div class="container">
            <div class="row align-items-center justify-content-center mt-5">
                <div class="col-lg-5 col-md-5 col-sm-12">
                    <div class="login-box">
                        <div class="mb-3"><a href="{{ url('/') }}" style="color:#9a97a8;font-size:14px">&larr; Back to KETUA home</a></div>
                        <div class="text-center mb-4">
                            <h3> {{ Session::get('app_name') }} <small style="font-size:14px;color:#9a97a8">Admin Panel</small></h3>
                        </div>
                        <div class="card login-card">
                            <div class="card-header">
                                <h4>{{ __('Log In')}}</h4>
                            </div>
                            <div class="card-body">
                                <form id="loginForm" method="post" action="{{ route('loginForm') }}">
                                    @csrf
                                    <div class="mb-3">
                                        <label for="user_name" class="form-label">{{ __('Username')}}</label>
                                        <input class="form-control" type="text" id="user_name" name="user_name" required="" placeholder="Enter your username" autocomplete="username">
                                    </div>
                                    <div class="mb-3">
                                        <label for="user_password" class="form-label">{{ __('Password')}}</label>
                                        <div class="position-relative">
                                            <input type="password" id="user_password" name="user_password" class="form-control" placeholder="Enter your password" autocomplete="current-password">
                                            <div class="password-icon">
                                                <i data-feather="eye" class="eye1"></i>
                                                <i data-feather="eye-off" class="eye-off1"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-0 text-center">
                                        <button class="btn btn-primary w-100 shadow-none" type="submit"> {{ __('Log In')}} </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <small style="color:#9a97a8">
                                <a href="{{ route('privacypolicy') }}" style="color:#9a97a8">Privacy Policy</a> &middot;
                                <a href="{{ route('termsOfUse') }}" style="color:#9a97a8">Terms</a> &middot;
                                <a href="{{ route('csae') }}" style="color:#9a97a8">Child Safety (CSAE)</a> &middot;
                                <a href="{{ route('dataDeletion.create') }}" style="color:#9a97a8">Request Data Deletion</a>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- scripts -->
    <input type="hidden" value="{{ config('app.url') }}" id="appUrl">
    <script src="{{ asset('asset/js/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('asset/cdnjs/iziToast.min.js') }}"></script>
    <script src="{{ asset('asset/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('asset/js/app.min.js') }}"></script>
    <script src="{{ asset('asset/js/custom.js') }}"></script>
    <script src="{{ asset('asset/js/scripts.js') }}"></script>
    <script src="{{ asset('asset/script/app.js') }}?v=20261203-security"></script>

    <script src="{{ asset('asset/script/env.js') . '?v=20261009-1' }}"></script>
    <script src="{{ asset('asset/script/login.js') }}?v=20261203-security"></script>

</body>

</html>