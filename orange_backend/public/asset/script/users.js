$(document).ready(function () {
    $(".sideBarli").removeClass("activeLi");
    $(".usersSideA").addClass("activeLi");

    // ---- K26: bulk moderation selection state (per table) ----
    var bulkSelected = { UsersTable: {}, StreamersTable: {}, FakeUsersTable: {} };

    function bulkToolbar(tableId) {
        return (
            '<div class="d-flex align-items-center mb-2 bulk-bar" data-table="' + tableId + '">' +
            '<label class="mb-0 mr-3" style="font-weight:600;">' +
            '<input type="checkbox" class="bulk-select-all mr-1"> Select all (this page)</label>' +
            '<select class="form-control form-control-sm mr-2 bulk-action" style="width:auto;">' +
            '<option value="">Choose action…</option>' +
            '<option value="block">Block</option>' +
            '<option value="unblock">Unblock</option>' +
            '<option value="delete">Delete</option>' +
            '</select>' +
            '<button class="btn btn-sm btn-primary bulk-apply">Apply</button>' +
            '<span class="ml-2 text-muted bulk-count"></span>' +
            '</div>'
        );
    }

    function refreshBulkCount(tableId) {
        var n = Object.keys(bulkSelected[tableId]).length;
        $('.bulk-bar[data-table="' + tableId + '"] .bulk-count').text(n ? n + " selected" : "");
    }

    function bulkApply(tableId) {
        var ids = Object.keys(bulkSelected[tableId]);
        if (!ids.length) { iziToast.error({ title: "Error!", message: "No users selected.", position: "topRight" }); return; }
        var action = $('.bulk-bar[data-table="' + tableId + '"] .bulk-action').val();
        if (!action) { iziToast.error({ title: "Error!", message: "Choose an action first.", position: "topRight" }); return; }
        if (user_type != 1) { iziToast.error({ title: "Error!", message: app.tester, position: "topRight" }); return; }

        var doSend = function () {
            $.ajax({
                url: `${domainUrl}users/bulk`,
                type: "POST",
                dataType: "json",
                data: { _token: $('meta[name="csrf-token"]').attr("content"), action: action, ids: ids },
                success: function (resp) {
                    if (resp.status) {
                        iziToast.success({ title: "Success!", message: resp.message, position: "topRight" });
                        bulkSelected[tableId] = {};
                        $("#UsersTable").DataTable().ajax.reload(null, false);
                        $("#FakeUsersTable").DataTable().ajax.reload(null, false);
                        $("#StreamersTable").DataTable().ajax.reload(null, false);
                    } else {
                        iziToast.error({ title: "Error!", message: resp.message, position: "topRight" });
                    }
                },
                error: function () { iziToast.error({ title: "Error!", message: "Request failed.", position: "topRight" }); }
            });
        };

        if (action === "delete") {
            swal({ title: app.sure, text: "Permanently delete " + ids.length + " user(s)?", icon: "error", buttons: true, dangerMode: true, buttons: ["Cancel", "Yes"] })
                .then(function (ok) { if (ok) doSend(); });
        } else {
            doSend();
        }
    }

    // Wire toolbar + per-row checkboxes for a given DataTable.
    function initBulk(tableId) {
        var $t = $("#" + tableId);
        $t.closest(".dataTables_wrapper").find(".dataTables_length, .dataTables_filter").first().before(bulkToolbar(tableId));

        // Inject a checkbox into the first cell of each row on every draw.
        $t.on("draw.dt", function () {
            $(".bulk-bar").off("click", ".bulk-apply").on("click", ".bulk-apply", function () {
                bulkApply($(this).closest(".bulk-bar").data("table"));
            });
            $(".bulk-bar").off("change", ".bulk-action").on("change", ".bulk-action", function () {});
        });

        // Delegate row checkbox clicks (checkbox injected into first cell).
        $t.on("change", ".bulk-row-cb", function () {
            var id = $(this).data("id");
            var tid = $(this).closest("table").attr("id");
            if (this.checked) bulkSelected[tid][id] = true; else delete bulkSelected[tid][id];
            refreshBulkCount(tid);
        });

        // Select-all (this page): after each draw, mark visible rows per the header box.
        $t.on("draw.dt", function () {
            var tid = tableId;
            $(document).off("change", '.bulk-bar[data-table="' + tid + '"] .bulk-select-all')
                .on("change", '.bulk-bar[data-table="' + tid + '"] .bulk-select-all', function () {
                    var checked = this.checked;
                    $("#" + tid + " tbody .bulk-row-cb").each(function () {
                        this.checked = checked;
                        var id = $(this).data("id");
                        if (checked) bulkSelected[tid][id] = true; else delete bulkSelected[tid][id];
                    });
                    refreshBulkCount(tid);
                });
        });
    }

    $("#UsersTable").dataTable({
        processing: true,
        serverSide: true,
        serverMethod: "post",
        aaSorting: [[0, "desc"]],
        createdRow: function (row, data) {
            // K26: prepend a selection checkbox to the first cell (image cell).
            var id = (data[1] || "").toString(); // identity is not the id; use rel from action col fallback
            var $cb = $('<input type="checkbox" class="bulk-row-cb mr-2">');
            // The user id is embedded in the block/unblock anchor (rel) in the last columns.
            var $row = $(row);
            var rel = $row.find("a.block, a.unblock").first().attr("rel");
            if (rel) $cb.attr("data-id", rel);
            $row.find("td").first().prepend($cb);
        },
        columnDefs: [
            {
                targets: [0, 1, 2, 3, 4, 5, 6],
                orderable: false,
            },
        ],
        ajax: {
            url: `${domainUrl}fetchAllUsers`,
            data: function (data) {},
            error: (error) => {
                console.log(error);
            },
        },
    });
    initBulk("UsersTable");

    $("#UsersTable").on("click", ".addCoins", function (e) {
        e.preventDefault();

        var user_id = $(this).attr("data-id");
        $("#userId").val(user_id);
        $("#addCoinsModal").modal("show");
    });

    $(document).on("submit", "#addCoinsForm", function (e) {
        e.preventDefault();

        var formdata = new FormData($("#addCoinsForm")[0]);
        $(".loader").show();

        $.ajax({
            url: `${domainUrl}addCoinsToUserWalletFromAdmin`,
            type: "POST",
            data: formdata,
            dataType: "json",
            contentType: false,
            cache: false,
            processData: false,
            success: function (data) {
                $(".loader").hide();
                $("#addCoinsModal").modal("hide");
                if (data.success == 1) {
                    $("#addCoinsForm")[0].reset();
                    $("#UsersTable").DataTable().ajax.reload(null, false);
                    iziToast.success({
                        title: "Success!",
                        message: "Changes applied successfully!",
                        position: "topRight",
                    });
                } else {
                    iziToast.error({
                        title: "Error!",
                        message: data.message,
                        position: "topRight",
                    });
                }
            },
            error: function (jqXHR, textStatus, errorThrown) {
                alert(errorThrown);
            },
        });
    });

    $("#StreamersTable").dataTable({
        processing: true,
        serverSide: true,
        serverMethod: "post",
        aaSorting: [[0, "desc"]],
        createdRow: function (row, data) {
            var $row = $(row);
            var rel = $row.find("a.block, a.unblock").first().attr("rel");
            var $cb = $('<input type="checkbox" class="bulk-row-cb mr-2">');
            if (rel) $cb.attr("data-id", rel);
            $row.find("td").first().prepend($cb);
        },
        columnDefs: [
            {
                targets: [0, 1, 2, 3, 4, 5, 6, 7],
                orderable: false,
            },
        ],
        ajax: {
            url: `${domainUrl}fetchStreamerUsers`,
            data: function (data) {},
            error: (error) => {
                console.log(error);
            },
        },
    });
    initBulk("StreamersTable");

    $("#FakeUsersTable").dataTable({
        processing: true,
        serverSide: true,
        serverMethod: "post",
        aaSorting: [[0, "desc"]],
        createdRow: function (row, data) {
            var $row = $(row);
            var rel = $row.find("a.block, a.unblock").first().attr("rel");
            var $cb = $('<input type="checkbox" class="bulk-row-cb mr-2">');
            if (rel) $cb.attr("data-id", rel);
            $row.find("td").first().prepend($cb);
        },
        columnDefs: [
            {
                targets: [0, 1, 2, 3, 4, 5, 6, 7],
                orderable: false,
            },
        ],
        ajax: {
            url: `${domainUrl}fetchFakeUsers`,
            data: function (data) {},
            error: (error) => {
                console.log(error);
            },
        },
    });
    initBulk("FakeUsersTable");

    // K28: delete a user (row action) → reuse the full deleteUserFromAdmin cascade.
    $(document).on("click", ".deleteUser", function (e) {
        e.preventDefault();
        if (user_type != 1) { iziToast.error({ title: app.Error, message: app.tester, position: app.toastPosition }); return; }
        var id = $(this).attr("rel");
        swal({
            title: app.sure,
            text: "This will permanently delete the user and all their data (posts, images, gifts, etc).",
            icon: "error",
            buttons: ["Cancel", "Yes"],
            dangerMode: true,
        }).then(function (ok) {
            if (!ok) return;
            $.ajax({
                type: "POST",
                url: `${domainUrl}deleteUserFromAdmin`,
                dataType: "json",
                data: { user_id: id },
                success: function (response) {
                    if (response.status == false) {
                        iziToast.error({ title: app.Error, message: response.message, position: app.toastPosition });
                    } else {
                        iziToast.show({
                            title: app.Success,
                            message: response.message || "User deleted successfully.",
                            color: app.greenToast,
                            position: app.toastPosition,
                            transitionIn: app.fadeInAction,
                            transitionOut: app.fadeOutAction,
                            timeout: app.timeout,
                            animateInside: false,
                            iconUrl: app.checkCircleIcon,
                        });
                        $("#UsersTable").DataTable().ajax.reload(null, false);
                        $("#FakeUsersTable").DataTable().ajax.reload(null, false);
                        $("#StreamersTable").DataTable().ajax.reload(null, false);
                    }
                },
                error: function () { iziToast.error({ title: app.Error, message: "Request failed.", position: app.toastPosition }); }
            });
        });
    });

    $(document).on("click", ".block", function (e) {
        e.preventDefault();
        if (user_type == 1) {
            var id = $(this).attr("rel");
            swal({
                title: app.sure,
                icon: "error",
                buttons: true,
                dangerMode: true,
                buttons: ["Cancel", "Yes"],
            }).then((deleteValue) => {
                if (deleteValue) {
                    if (deleteValue == true) {
                        console.log(true);
                        $.ajax({
                            type: "POST",
                            url: `${domainUrl}blockUser`,
                            dataType: "json",
                            data: {
                                user_id: id,
                            },
                            success: function (response) {
                                if (response.status == false) {
                                    console.log(response.message);
                                } else if (response.status == true) {
                                    iziToast.show({
                                        title: app.Success,
                                        message: app.thisUserHasBeenBlocked,
                                        color: app.greenToast,
                                        position: app.toastPosition,
                                        transitionIn: app.fadeInAction,
                                        transitionOut: app.fadeOutAction,
                                        timeout: app.timeout,
                                        animateInside: false,
                                        iconUrl: app.checkCircleIcon,
                                    });
                                    $("#UsersTable").DataTable().ajax.reload(null, false);
                                    $("#FakeUsersTable").DataTable().ajax.reload(null, false);
                                    $("#StreamersTable").DataTable().ajax.reload(null, false);
                                }
                            },
                        });
                    }
                }
            });
        } else {
            iziToast.show({
                title: `${app.Error}!`,
                message: app.tester,
                color: app.redToast,
                position: app.toastPosition,
                transitionIn: app.transitionInAction,
                transitionOut: app.transitionOutAction,
                timeout: app.timeout,
                animateInside: false,
                iconUrl: app.cancleIcon,
            });
        }
    });

    $(document).on("click", ".unblock", function (e) {
        e.preventDefault();
        if (user_type == 1) {
            var id = $(this).attr("rel");
            swal({
                title: app.sure,
                icon: "error",
                buttons: true,
                dangerMode: true,
                buttons: ["Cancel", "Yes"],
            }).then((deleteValue) => {
                if (deleteValue) {
                    if (deleteValue == true) {
                        console.log(true);
                        $.ajax({
                            type: "POST",
                            url: `${domainUrl}unblockUser`,
                            dataType: "json",
                            data: {
                                user_id: id,
                            },
                            success: function (response) {
                                if (response.status == false) {
                                    console.log(response.message);
                                } else if (response.status == true) {
                                    iziToast.show({
                                        title: app.Success,
                                        message: app.thisUserHasBeenUnblocked,
                                        color: app.greenToast,
                                        position: app.toastPosition,
                                        transitionIn: app.fadeInAction,
                                        transitionOut: app.fadeOutAction,
                                        timeout: app.timeout,
                                        animateInside: false,
                                        iconUrl: app.checkCircleIcon,
                                    });
                                    $("#UsersTable").DataTable().ajax.reload(null, false);
                                    $("#FakeUsersTable").DataTable().ajax.reload(null, false);
                                    $("#StreamersTable").DataTable().ajax.reload(null, false);
                                }
                            },
                        });
                    }
                }
            });
        } else {
            iziToast.show({
                title: `${app.Error}!`,
                message: app.tester,
                color: app.redToast,
                position: app.toastPosition,
                transitionIn: app.transitionInAction,
                transitionOut: app.transitionOutAction,
                timeout: app.timeout,
                animateInside: false,
                iconUrl: app.cancleIcon,
            });
        }
    });

});
