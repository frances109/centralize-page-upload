/**
 * Magellan Hub — Admin JS
 * Single clean file — no duplicate handlers.
 */
(function ($) {
    'use strict';

    /* ════════════════════════════════════════════════
       RADIO CARD GROUPS
       One .mhub-radio-group can contain many cards.
       Clicking a card selects it within that group only.
    ════════════════════════════════════════════════ */
    function selectRadioCard( $card ) {
        var $group = $card.closest('.mhub-radio-group');
        $group.find('.mhub-radio-option').removeClass('mhub-radio-selected');
        $card.addClass('mhub-radio-selected');
        $card.find('input[type="radio"]').prop('checked', true).trigger('change');
    }

    $(document).on('click', '.mhub-radio-option', function () {
        selectRadioCard($(this));
    });

    /* ════════════════════════════════════════════════
       PROJECT TYPE  ->  show / hide redirect slug
    ════════════════════════════════════════════════ */
    function applyProjectType( type ) {
        if ( type === 'dynamic' ) {
            $('#mhub-redirect-slug-field').slideDown(150);
            $('#mhub-page-slug-label').text('Main Page Slug');
        } else {
            $('#mhub-redirect-slug-field').slideUp(150);
            $('#mhub-page-slug-label').text('Page Slug');
        }
    }

    $(document).on('change', 'input[name="mhub_project_type"]', function () {
        applyProjectType($(this).val());
    });

    /* ════════════════════════════════════════════════
       COPY SHORTCODE
    ════════════════════════════════════════════════ */
    $(document).on('click', '.mhub-copy-btn', function () {
        var text = $(this).data('copy');
        if (!text) return;
        var $btn = $(this), orig = $btn.html();

        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function () {
                $btn.html('&#10003; Copied!');
                setTimeout(function () { $btn.html(orig); }, 2000);
            });
        } else {
            var $tmp = $('<textarea>').val(text).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            $btn.html('&#10003; Copied!');
            setTimeout(function () { $btn.html(orig); }, 2000);
        }
    });

    /* ════════════════════════════════════════════════
       FILE UPLOAD AREA
    ════════════════════════════════════════════════ */
    $(function () {
        var $uploadArea = $('#mhub-upload-area');
        var $fileInput  = $('#mhub_zip');
        var $selected   = $('#mhub-upload-selected');
        var $filename   = $('#mhub-upload-filename');
        var $prompt     = $uploadArea.find('.mhub-upload-prompt');

        $fileInput.on('change', function () {
            if (this.files && this.files.length) {
                $filename.text(this.files[0].name);
                $prompt.hide();
                $selected.show();
            }
        });

        $('#mhub-upload-clear').on('click', function (e) {
            e.stopPropagation();
            $fileInput.val('');
            $selected.hide();
            $prompt.show();
        });

        $uploadArea.on('dragover dragenter', function (e) {
            e.preventDefault();
            $(this).addClass('dragover');
        }).on('dragleave dragend drop', function () {
            $(this).removeClass('dragover');
        }).on('drop', function (e) {
            e.preventDefault();
            var files = e.originalEvent.dataTransfer.files;
            if (files.length) {
                $fileInput[0].files = files;
                $filename.text(files[0].name);
                $prompt.hide();
                $selected.show();
            }
        });
    });

    /* ════════════════════════════════════════════════
       AUTO-GENERATE SLUG FROM TITLE
    ════════════════════════════════════════════════ */
    $('#mhub_title').on('input', function () {
        if ($('#mhub_slug').prop('readonly')) return;
        var slug = $(this).val()
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');
        $('#mhub_slug').val(slug);
    });

    /* ════════════════════════════════════════════════
       GUIDE TABS
    ════════════════════════════════════════════════ */
    $(document).on('click', '.mhub-tab', function () {
        var tab  = $(this).data('tab');
        var $box = $(this).closest('.mhub-upload-guide, .mhub-card');
        $box.find('.mhub-tab').removeClass('active');
        $(this).addClass('active');
        $box.find('.mhub-tab-content').removeClass('active');
        $box.find('#mhub-tab-' + tab).addClass('active');
    });

    /* ════════════════════════════════════════════════
       GUIDE ANCHOR SCROLL
    ════════════════════════════════════════════════ */
    $(document).on('click', '.mhub-guide-link', function (e) {
        e.preventDefault();
        var target = $($(this).attr('href'));
        if (target.length) {
            $('html,body').animate({ scrollTop: target.offset().top - 40 }, 400);
        }
    });

    /* ════════════════════════════════════════════════
       DELETE (AJAX)
    ════════════════════════════════════════════════ */
    $(document).on('click', '.mhub-delete-btn', function (e) {
        e.preventDefault();
        if (!confirm('Delete this project and all its files? This cannot be undone.')) return;
        var $btn = $(this), $row = $btn.closest('tr'), pid = $row.data('project-id');
        $.post(ajaxurl, { action: 'mhub_delete_project', nonce: mhubAdmin.nonce, project_id: pid },
            function (res) {
                if (res.success) $row.fadeOut(300, function () { $(this).remove(); });
                else alert('Delete failed: ' + (res.data || 'Unknown error'));
            }
        );
    });

    /* ════════════════════════════════════════════════
       INIT ON PAGE LOAD
    ════════════════════════════════════════════════ */
    $(function () {
        // 1. Mark already-checked radios as selected (page load / edit mode)
        $('input[type="radio"]:checked').each(function () {
            $(this).closest('.mhub-radio-option').addClass('mhub-radio-selected');
        });

        // 2. Apply project type visibility on load
        var type = $('input[name="mhub_project_type"]:checked').val() || 'single';
        applyProjectType(type);
    });

})(jQuery);
