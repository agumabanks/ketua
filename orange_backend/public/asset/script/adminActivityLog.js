// Admin Activity Log page: AJAX delete of individual log entries.
(function () {
    var appUrl = $('#appUrl').val();

    $(document).on('click', '.delete-log-btn', function () {
        var id = $(this).data('id');
        swal({
            title: 'Delete this log entry?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            buttons: true,
            dangerMode: true,
        }).then(function (willDelete) {
            if (!willDelete) return;
            $.ajax({
                url: appUrl + 'admin-activity-log/' + id,
                type: 'DELETE',
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function (res) {
                    if (res && res.status) {
                        $('tr[data-id="' + id + '"]').remove();
                        iziToast.success({ title: 'Deleted', message: res.message, position: 'topRight' });
                    } else {
                        iziToast.error({ title: 'Error', message: (res && res.message) || 'Delete failed.', position: 'topRight' });
                    }
                },
                error: function (xhr) {
                    var msg = 'Delete failed.';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    iziToast.error({ title: 'Error', message: msg, position: 'topRight' });
                }
            });
        });
    });
})();
