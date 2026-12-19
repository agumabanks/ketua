@extends('include.app')
@section('header')
    <script src="{{ asset('asset/script/verificationrequests.js') }}"></script>
    <style>
        .tierA-hero { background: linear-gradient(135deg,#3dc9b3 0%,#3abaf4 100%); }
        .tierA-hero .btn-light { color: #3dc9b3; }
    </style>
@endsection
@section('content')
    <div class="card tierA-card">
        <div class="tierA-hero">
            <div>
                <h4>{{ __('app.Verification_requests') }}</h4>
                <p>Identity verification requests — review selfies and documents</p>
            </div>
        </div>
        <div class="card-body tierA-body">
            <table class="table w-100" id="verificationRequestTable">
                <thead>
                    <tr>
                        <th>{{ __('User Image') }}</th>
                        <th>{{ __('Selfie') }}</th>
                        <th>{{ __('Document') }}</th>
                        <th>{{ __('Document Type') }}</th>
                        <th>{{ __('Full Name') }}</th>
                        <th>{{ __('Identity') }}</th>
                        <th width="200px" style="text-align: right;">{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    {{-- Preview Modal --}}
    <div class="modal fade" id="previewItem" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">

                    <h3>{{ __('Image Preview') }}</h3>

                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <img id="img-preview" width="100%" src="" alt="">
                </div>

            </div>
        </div>
    </div>
@endsection
