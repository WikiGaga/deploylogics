// Class definition
/*
    jv
 */
var KTFormWidgets = function() {
    // Private functions
    var validator;
    var formId = $("#voucher_form");
    var ingredientForm = $("#ingredient_usage_form");
    var ingredientFeedback = $("#ingredient_usage_feedback");
    var hasValidator = typeof $.validator !== "undefined" && typeof $.validator.addMethod === "function";

    if (hasValidator) {
        $.validator.addMethod("valueNotEquals", function(value, element, arg){
            return arg !== value;
        }, "This field is required");
    } else {
        console.warn('[IngredientUsage] jQuery validation plugin not found; skipping voucher form validation setup.');
    }
    var initValidation = function() {
        if (!hasValidator || !formId.length) {
            return;
        }

        validator = formId.validate({
            // define validation rules

            rules: {
                'pos_branch_ids[]': {
                    required: true,
                    valueNotEquals: "0"
                },
            },

            //display error alert on form submit
            invalidHandler: function(event, validator) {
                var alert = $('#kt_form_1_msg');
                alert.removeClass('kt--hide').show();
                KTUtil.scrollTo('m_form_1_msg', -200);
            },
            beforeSend: function(form) {

            },
            submitHandler: function (form) {
                $("form").find(":submit").prop('disabled', true);
                //form[0].submit(); // submit the form
                var formData = new FormData(form);
                $.ajax({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    url         : form.action,
                    type        : form.method,
                    dataType	: 'json',
                    data        : formData,
                    cache       : false,
                    contentType : false,
                    processData : false,
                    success: function(response,status) {
                        if(response.status == 'success'){
                            swal.fire({
                                title: 'Success',
                                text: response.message,
                                type: 'success',
                                showCancelButton: false,
                                confirmButtonText: 'Ok'
                            }).then(function(result) {
                                if (result.value) {
                                    location.reload();
                                }
                            });
                            /*toastr.success(response.message);
                            setTimeout(function () {
                                $("form").find(":submit").prop('disabled', false);
                            }, 2000);
                            if(response.data.form == 'edit'){
                                window.location.href = response.data.redirect;
                            }else{
                                location.reload();
                            }*/
                        }else{
                            toastr.error(response.message);
                            setTimeout(function () {
                                $("form").find(":submit").prop('disabled', false);
                            }, 2000);
                        }
                    },
                    error: function(response,status) {
                        // console.log(response.responseJSON);
                        toastr.error(response.responseJSON.message);
                        setTimeout(function () {
                            $("form").find(":submit").prop('disabled', false);
                        }, 2000);
                    },
                });
            }
        });
    }

    var formatDateToYMD = function (value) {
        if (!value) {
            return "";
        }
        var parts = value.split("-");
        if (parts.length !== 3) {
            return "";
        }
        return parts[2] + "-" + parts[1] + "-" + parts[0];
    };

    var bindIngredientSync = function () {
        var triggerButton = $("#ingredient_usage_sync_btn");
        var branchSelect = $("#ingredient_branch_id");

        if (!triggerButton.length || !ingredientForm.length) {
            console.warn('[IngredientUsage] Required elements not found; skipping sync binding.');
            return;
        }

        console.log('[IngredientUsage] bindIngredientSync initialized');

        if (branchSelect.length && $.fn.select2) {
            branchSelect.select2({
                placeholder: branchSelect.data('placeholder') || 'Select branch',
                width: '100%'
            });
        }

        triggerButton.off("click").on("click", function () {
            console.log('[IngredientUsage] Sync button clicked');
            var dateFromRaw = ingredientForm.find('[name="ingredient_date_from"]').val();
            var dateToRaw = ingredientForm.find('[name="ingredient_date_to"]').val();
            var branchId = ingredientForm.find('#ingredient_branch_id').val();

            if (!dateFromRaw || !dateToRaw) {
                toastr.error('Please choose both dates before syncing ingredient usage.');
                return;
            }

            if (!branchId) {
                toastr.error('Please choose a branch before syncing ingredient usage.');
                return;
            }

            var dateFrom = formatDateToYMD(dateFromRaw);
            var dateTo = formatDateToYMD(dateToRaw);

            if (!dateFrom || !dateTo) {
                toastr.error('Invalid date format. Please use the date picker to select valid dates.');
                return;
            }

            triggerButton.prop('disabled', true).addClass('kt-spinner kt-spinner--sm kt-spinner--light');
            ingredientFeedback
                .removeClass()
                .html('<div class="alert alert-info mb-0">Sync in progress...</div>');

            $.ajax({
                url: '/pos-voucher/ingredient-usage',
                type: 'POST',
                dataType: 'json',
                contentType: 'application/json',
                processData: false,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: JSON.stringify({
                    branch_id: branchId,
                    date_from: dateFrom,
                    date_to: dateTo
                }),
                success: function (response) {
                    triggerButton.prop('disabled', false).removeClass('kt-spinner kt-spinner--sm kt-spinner--light');

                    if (response.success) {
                        var unmatched = response.unmatched || {};
                        var unmatchedTotal = (unmatched.no_variation || 0)
                            + (unmatched.no_option_ids || 0)
                            + (unmatched.no_recipe || 0)
                            + (unmatched.no_addon_recipe || 0)
                            + (unmatched.recipe_not_effective || 0)
                            + (unmatched.empty_recipe || 0)
                            + (unmatched.invalid_product || 0);
                        var message = response.inserted_rows > 0
                            ? 'Ingredient usage synced successfully. Rows: ' + response.inserted_rows + '.'
                            : (response.message || 'No ingredient usage records were generated.');
                        if (unmatchedTotal > 0) {
                            message += ' Unmatched lines: ' + unmatchedTotal
                                + ' (no variation: ' + (unmatched.no_variation || 0)
                                + ', no option: ' + (unmatched.no_option_ids || 0)
                                + ', skipped unconfigured recipes: ' + (unmatched.no_recipe || 0)
                                + ', skipped unconfigured add-on selections: ' + (unmatched.no_addon_recipe || 0)
                                + ', skipped recipe targets effective after order date: ' + (unmatched.recipe_not_effective || 0)
                                + ', empty recipe: ' + (unmatched.empty_recipe || 0)
                                + ', invalid product ID: ' + (unmatched.invalid_product || 0) + ').';
                        }
                        if ((unmatched.recipe_not_effective_ids || []).length > 0) {
                            message += ' Recipe option IDs with a later recipe date: '
                                + unmatched.recipe_not_effective_ids.join(', ') + '.';
                        }
                        if ((unmatched.option_list_ids || []).length > 0) {
                            message += ' Option IDs without a matching recipe: '
                                + unmatched.option_list_ids.join(', ') + '.';
                        }
                        if (response.inserted_rows > 0 && unmatchedTotal === 0) {
                            toastr.success(message);
                        } else if (response.inserted_rows > 0) {
                            toastr.warning(message);
                        } else {
                            toastr.warning(message);
                        }
                        ingredientFeedback.empty().removeClass().addClass('mt-3')
                            .append($('<div>', {'class': 'alert mb-0 ' + (unmatchedTotal > 0 || !response.inserted_rows ? 'alert-warning' : 'alert-success')}).text(message));
                    } else {
                        ingredientFeedback
                            .removeClass()
                            .addClass('mt-3')
                            .html('<div class="alert alert-danger mb-0">' + (response.message || 'Failed to sync ingredient usage.') + '</div>');
                        toastr.error(response.message || 'Failed to sync ingredient usage.');
                    }
                },
                error: function (xhr) {
                    triggerButton.prop('disabled', false).removeClass('kt-spinner kt-spinner--sm kt-spinner--light');

                    var message = 'Failed to sync ingredient usage.';

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    var details = (xhr.responseJSON && xhr.responseJSON.resolution_errors) || [];
                    if (details.length) {
                        message += ' ' + details.slice(0, 10).map(function (item) {
                            return 'Order detail ' + item.order_detail_id + ', add-on ' + item.addon_id + ': ' + item.reason;
                        }).join('; ');
                    }
                    if (xhr.responseJSON && xhr.responseJSON.unmatched) {
                        var missing = xhr.responseJSON.unmatched;
                        message += ' Missing recipes: ' + (missing.no_recipe || 0)
                            + ', empty recipes: ' + (missing.empty_recipe || 0)
                            + ', invalid ingredients: ' + (missing.invalid_product || 0)
                            + ', missing options: ' + ((missing.no_variation || 0) + (missing.no_option_ids || 0))
                            + ', recipes after order date: ' + (missing.recipe_not_effective || 0) + '.';
                    }
                    ingredientFeedback.empty().removeClass().addClass('mt-3')
                        .append($('<div>', {'class': 'alert alert-danger mb-0'}).text(message));

                    toastr.error(message);
                }
            });
        });
    };

    return {
        // public functions
        init: function() {
            initValidation();
            bindIngredientSync();
        }
    };
}();

jQuery(document).ready(function() {
    KTFormWidgets.init();
});
