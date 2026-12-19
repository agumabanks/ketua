@extends('include.app')
@section('header')
<script src="{{ asset('asset/script/language.js') }}"></script>
@endsection
@section('content')
<div class="card tierA-card">
    <div class="tierA-hero">
        <div>
            <h4>{{ __('app.Languages') }}</h4>
            <p>Language options shown in user profiles</p>
        </div>
        <a class="btn btn-light addModalBtn" data-bs-toggle="modal" data-bs-target="#addLanguageModal"
            href=""><i class="fas fa-plus mr-1"></i>{{ __('app.AddLanguage') }}
        </a>
    </div>
    <div class="card-body tierA-body">
        <table class="table w-100" id="languageTable">
            <thead>
                <tr>
                    <th class="w-100"> {{ __('app.Title') }}</th>
                    <th width="200px" style="text-align: right;"> {{ __('app.Action') }}</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<div class="modal fade" id="addLanguageModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5>{{ __('app.AddLanguage') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form action="" method="post" enctype="multipart/form-data" id="addLanguageForm" autocomplete="off">
                    @csrf
                    <div class="form-group">
                        <label> {{ __('app.Title') }}</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="form-group text-right m-0">
                        <input class="btn btn-primary mr-1" type="submit" value="{{ __('app.Save') }}">
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editLanguageModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalLabel"> {{ __('app.EditLanguage') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form action="" method="post" enctype="multipart/form-data" id="editLanguageForm" autocomplete="off">
                    @csrf
                    <input type="hidden" id="editLanguageId">
                    <div class="form-group">
                        <label> {{ __('app.Title') }}</label>
                        <input type="text" name="title" id="edit_title" class="form-control" required>
                    </div>
                    <div class="form-group text-right m-0">
                        <input class="btn btn-primary mr-1" type="submit" value="{{ __('app.Save') }}">
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection