$(document).ready(function () {
    $(document).on('submit', '.system-control-form', function (event) {
        if (!window.confirm('Apply this operational control and record the reason?')) event.preventDefault();
    });
    // Every mutating request from this page carries the Laravel CSRF header,
    // including the quick-toggle and deep-link forms that do not have a hidden input.
    var csrfToken = document.querySelector('meta[name="csrf-token"]');
    if (csrfToken && csrfToken.content) {
        $.ajaxSetup({headers: {"X-CSRF-TOKEN": csrfToken.content}});
    }

    // Let an operator find a control without scrolling through every section.
    $("#kcc-filter").on("input", function () {
        var query = String($(this).val() || "").toLowerCase().trim();
        $("#v-pills-tab .nav-link").each(function () {
            var matches = !query || $(this).text().toLowerCase().indexOf(query) !== -1;
            $(this).toggle(matches);
        });
        $("#v-pills-tabContent .tab-pane").each(function () {
            var id = $(this).attr("id");
            var tab = $("#v-pills-tab .nav-link[href=\"#" + id + "\"]");
            $(this).toggle(!query || tab.text().toLowerCase().indexOf(query) !== -1);
        });
    });

    function settingChangeReason(label) {
        var reason = window.prompt("Reason for changing " + label + " (at least 5 characters):", "");
        reason = reason ? reason.trim() : "";
        return reason.length >= 5 ? reason : null;
    }

    $(".sideBarli").removeClass("activeLi");
    $(".otherSideA").addClass("activeLi");

    $(document).on("change", "#is_dating", function (event) {
        event.preventDefault();

        if ($(this).prop("checked") == true) {
            var value = 1;
        } else {
            value = 0;
        }
        console.log(value);
        var reason = settingChangeReason("the dating/live experience");
        if (!reason) { $(this).prop("checked", !value); return; }

        var updateEventStatusUrl =
            `${domainUrl}changeFromDatingAppToLivestreamApp` + "/" + value;

        $.ajax({url: updateEventStatusUrl, type: 'POST', data: {reason: reason.trim()}, dataType: 'json'}).done(function (data) {
            if (data.status) {
                iziToast.success({
                    title: "Update Successful..",
                    message: "Settings Updated Successfully !",
                    position: "topRight",
                });
            } else {
                iziToast.error({
                    title: "Failed!",
                    message: "Something went wrong!",
                    position: "topRight",
                });
            }
        });
    });

    $(document).on("change", "#is_social_media", function (event) {
        event.preventDefault();

        if ($(this).prop("checked") == true) {
            var value = 1;
        } else {
            value = 0;
        }

        var reason = settingChangeReason("the social experience");
        if (!reason) { $(this).prop("checked", !value); return; }

        var updateEventStatusUrl =
            `${domainUrl}changeFromSocialMedia` + "/" + value;
        $.ajax({url: updateEventStatusUrl, type: 'POST', data: {reason: reason.trim()}, dataType: 'json'}).done(function (data) {
            if (data.status) {
                iziToast.success({
                    title: "Update Successful..",
                    message: "Settings Updated Successfully !",
                    position: "topRight",
                });
            } else {
                iziToast.error({
                    title: "Failed!",
                    message: "Something went wrong!",
                    position: "topRight",
                });
            }
        });
    });

    $(document).on(
        "change",
        "#include_fake_user_in_matching",
        function (event) {
            event.preventDefault();

            if ($(this).prop("checked") == true) {
                var value = 1;
            } else {
                value = 0;
            }

            var reason = settingChangeReason("test profiles in matching");
            if (!reason) { $(this).prop("checked", !value); return; }

            var updateEventStatusUrl =
                `${domainUrl}includeFakeUserInMatching` + "/" + value;
        $.ajax({url: updateEventStatusUrl, type: 'POST', data: {reason: reason.trim()}, dataType: 'json'}).done(function (data) {
                if (data.status) {
                    iziToast.success({
                        title: "Update Successful..",
                        message: "Settings Updated Successfully !",
                        position: "topRight",
                    });
                } else {
                    iziToast.error({
                        title: "Failed!",
                        message: "Something went wrong!",
                        position: "topRight",
                    });
                }
            });
        }
    );

    $(".appdataForm").on("submit", function (event) {
        event.preventDefault();

        if (user_type == "1") {
            var formdata = new FormData($(this)[0]);
            var reason = window.prompt('Reason for updating app settings');
            if (!reason || reason.trim().length < 5) { $(".loader").hide(); return; }
            formdata.append('reason', reason.trim());

            $.ajax({
                url: `${domainUrl}updateAppdata`,
                type: "POST",
                data: formdata,
                dataType: "json",
                contentType: false,
                cache: false,
                processData: false,
                success: function (response) {
                    console.log(response);

                    if (response.status == true) {
                        // location.reload();
                        iziToast.success({
                            title: `${app.Success}!`,
                            message: `${app.settingUpdatedSuccessfully}`,
                            position: "topRight",
                        });
                    }
                },
                error: function (err) {
                    $(".loader").hide();

                    console.log(err);
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    $("#deepLinkingForm").on("submit", function (event) {
        event.preventDefault();

        if (user_type == "1") {
            var formdata = new FormData($(this)[0]);

            $.ajax({
                url: `${domainUrl}updateAppdata`,
                type: "POST",
                data: formdata,
                dataType: "json",
                contentType: false,
                cache: false,
                processData: false,
                success: function (response) {
                    console.log(response);

                    if (response.status == true) {
                        // location.reload();
                        iziToast.success({
                            title: `${app.Success}!`,
                            message: `${app.settingUpdatedSuccessfully}`,
                            position: "topRight",
                        });
                    }
                },
                error: function (err) {
                    $(".loader").hide();

                    console.log(err);
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    $("#androidDeepLinkingForm").on("submit", function (e) {
        e.preventDefault();
        if (user_type == "1") {
            var url = `${domainUrl}androidDeepLinking`;
            let formData = new FormData($("#androidDeepLinkingForm")[0]);

            let reason = window.prompt('Reason for updating Android links');
            if (!reason || reason.trim().length < 5) return;
            let shaValues = [];
            $(".sha-input").each(function () {
                let val = $(this).val().trim();
                if (val) shaValues.push(val);
            });
            // FormData already contains each sha_256[] input. Do not assign a
            // property on FormData, which silently drops the array in browsers.

            $.ajax({
                type: "POST",
                url: url,
                data: formData,
                contentType: false,
                processData: false,
                success: function (response) {
                    if (response.status == true) {
                        // location.reload();
                        iziToast.success({
                            title: `${app.Success}!`,
                            message: `${app.settingUpdatedSuccessfully}`,
                            position: "topRight",
                        });
                    }
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    $("#iOSDeepLinkingForm").on("submit", function (e) {
        e.preventDefault();
        if (user_type == "1") {
            var url = `${domainUrl}iOSDeepLinking`;
            let formData = new FormData($("#iOSDeepLinkingForm")[0]);
        let reason = window.prompt('Reason for updating iOS links');
        if (!reason || reason.trim().length < 5) return;
        formData.append('reason', reason.trim());

            $.ajax({
                type: "POST",
                url: url,
                data: formData,
                contentType: false,
                processData: false,
                success: function (response) {
                    if (response.status) {
                        iziToast.success({
                            title: `${app.Success}!`,
                            message: `${app.settingUpdatedSuccessfully}`,
                            position: "topRight",
                        });
                    }
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    $(".otherForm").on("submit", function (event) {
        event.preventDefault();
        $(".loader").show();

        if (user_type == "1") {
            var formdata = new FormData($(this)[0]);

            $.ajax({
                url: `${domainUrl}updateOther`,
                type: "POST",
                data: formdata,
                dataType: "json",
                contentType: false,
                cache: false,
                processData: false,
                success: function (response) {
                    console.log(response);

                    if (response.status == true) {
                        location.reload();
                    }
                },
                error: function (err) {
                    $(".loader").hide();

                    console.log(JSON.stringify(err));
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    $("#changePasswordForm").on("submit", function (e) {
        e.preventDefault();
        if (user_type == "1") {
            let formData = new FormData($("#changePasswordForm")[0]);
            $.ajax({
                type: "POST",
                url: `${domainUrl}changePassword`,
                data: formData,
                contentType: false,
                processData: false,
                success: function (response) {
                    if (response.status) {
                        iziToast.success({
                            title: `${app.Success}!`,
                            message: `${app.settingUpdatedSuccessfully}`,
                            position: "topRight",
                        });
                        $("#changePasswordForm")[0].reset();
                    } else if (response.status == false) {
                        iziToast.show({
                            title: "Oops",
                            message: response.message,
                            color: "red",
                            position: "topRight",
                            transitionIn: "fadeInDown",
                            transitionOut: "fadeOutUp",
                            timeout: 3000,
                            animateInside: false,
                            iconUrl: `${domainUrl}assets/img/x.svg`,
                        });
                    }
                },
            });
        } else {
            $(".loader").hide();
            iziToast.error({
                title: `${app.Error}!`,
                message: `${app.tester}`,
                position: "topRight",
            });
        }
    });

    function togglePasswordVisibility(
        eyeSelector,
        eyeOffSelector,
        inputSelector
    ) {
        const eye = document.querySelector(eyeSelector);
        const eyeOff = document.querySelector(eyeOffSelector);
        const passwordField = document.querySelector(inputSelector);

        if (!eye || !eyeOff || !passwordField) return; // safeguard

        eye.addEventListener("click", () => {
            eye.style.display = "none";
            eyeOff.style.display = "block";
            passwordField.type = "text";
        });

        eyeOff.addEventListener("click", () => {
            eyeOff.style.display = "none";
            eye.style.display = "block";
            passwordField.type = "password";
        });
    }

    // Call the function for each password field
    togglePasswordVisibility(
        ".feather-eye",
        ".feather-eye-off",
        "input[type=password]"
    );
    togglePasswordVisibility(".eye", ".eye-off", "input#userPassword");
    togglePasswordVisibility(".eye1", ".eye-off1", "input#newPassword");
});
