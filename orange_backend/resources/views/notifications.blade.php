@extends('include.app')
@section('header')
<script src="{{ asset('asset/script/notification.js') }}"></script>
<style>
    /* ---- Module shell (Tier A) ---- */
    .tierA-hero { background: linear-gradient(135deg,#6777ef 0%,#3abaf4 100%); border-radius: 8px 8px 0 0; padding: 22px 26px; color:#fff; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
    .tierA-hero h4 { color:#fff; font-weight:700; margin:0; font-size:19px; }
    .tierA-hero p { color:rgba(255,255,255,.82); margin:3px 0 0; font-size:13px; }
    .tierA-hero .btn-light { background:#fff; color:#6777ef; border:none; border-radius:6px; font-weight:600; }
    .tierA-card { border:none; box-shadow:0 4px 18px rgba(52,58,64,.06); border-radius:10px; overflow:hidden; }
    .tierA-body { padding:20px 24px 26px; }
    .tierA-body table.dataTable thead th { background:#f8f9fb; color:#6c757d; font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; border-bottom:1px solid #eef0f5 !important; padding:12px 14px; }
    .tierA-body table.dataTable tbody td { padding:12px 14px; vertical-align:middle; color:#34395e; font-size:13px; }
    .tierA-body table.dataTable tbody tr:hover { background:#f6f8ff; }
    .tierA-body .dataTables_wrapper .dataTables_filter input { border:1px solid #dde2ec; border-radius:6px; padding:4px 10px; min-width:220px; }
    .tierA-body .dataTables_wrapper .dataTables_length select { border:1px solid #dde2ec; border-radius:6px; padding:4px 10px; }
    .tierA-body .btn-xs { padding:3px 9px; font-size:11.5px; border-radius:5px; font-weight:600; }
    .tierA-body img.avatar { width:46px; height:46px; border-radius:50%; object-fit:cover; border:2px solid #fff; box-shadow:0 2px 6px rgba(52,58,64,.15); }
    .tierA-truncate { max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
</style>
@endsection
@section('content')
<div class="card tierA-card">
    <div class="tierA-hero">
        <div>
            <h4>{{ __('app.Notifications') }}</h4>
            <p>Broadcast announcements and alerts to your users</p>
        </div>
        <a class="btn btn-light addModalBtn" data-bs-toggle="modal" data-bs-target="#addNotificationModal" href=""><i class="fas fa-plus mr-1"></i>{{ __('app.Send_notification') }}</a>
    </div>
    <div class="card-body tierA-body">
        <table class="table w-100" id="notificationTable">
            <thead>
                <tr>
                    <th> {{ __('app.Title') }}</th>
                    <th> {{ __('app.Message') }}</th>
                    <th width="200px" style="text-align: right;"> {{ __('app.Action') }}</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<div class="modal fade" id="addNotificationModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">

                <h5>{{ __('app.Send_notification') }}</h5>

                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">

                <form action="" method="post" enctype="multipart/form-data" class="add_category" id="addForm" autocomplete="off">
                    @csrf
                    <div class="form-group">
                        <label> {{ __('app.Title') }}</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>


                    <div class="form-group">
                        <label> {{ __('app.Message') }}</label>
                        <textarea type="text" name="message" class="form-control" required></textarea>
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn-primary mr-1 button1 saveButton btn theme-btn saveButton"> {{ __('app.Send_notification') }} </button>
                        <!-- <input class="btn " type="submit" value=""> -->
                    </div>

                </form>
            </div>

        </div>
    </div>
</div>


<div class="modal fade" id="editNotificationModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalLabel"> {{ __('app.EditPackage') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form action="" method="post" enctype="multipart/form-data" id="editNotificationForm" autocomplete="off">

                    @csrf
                    <input type="hidden" class="form-control" id="notificationID" name="id" value="">

                    <div class="form-group">
                        <label>{{ __('app.Title') }}</label>
                        <input type="text" name="title" id="editNotificationTitle" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label> {{ __('app.Message') }}</label>
                        <textarea type="text" id="editNotificationMessage" name="message" class="form-control" required></textarea>
                    </div>


                    <div class="form-group">
                        <input type="submit" class=" btn btn-primary">
                    </div>

                </form>
            </div>

        </div>
    </div>
</div>
@endsection