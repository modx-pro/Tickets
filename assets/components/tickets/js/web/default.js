var Tickets = {
    initialize: function () {
        if (typeof window['prettyPrint'] != 'function') {
            $.getScript(TicketsConfig.jsUrl + 'lib/prettify/prettify.js', function () {
                prettyPrint();
            });
            $('<link/>', {
                rel: 'stylesheet',
                type: 'text/css',
                href: TicketsConfig.jsUrl + 'lib/prettify/prettify.css'
            }).appendTo('head');
        }
        if (typeof window['Sortable'] != 'function') {
            document.write('<script src="' + TicketsConfig.jsUrl + 'lib/sortable/Sortable.min.js"><\/script>');
            document.write('<script src="' + TicketsConfig.jsUrl + 'lib/sortable/jquery.binding.js"><\/script>');
        }
        if (!jQuery().ajaxForm) {
            document.write('<script src="' + TicketsConfig.jsUrl + 'lib/jquery.form.min.js"><\/script>');
        }
        if (!jQuery().jGrowl) {
            document.write('<script src="' + TicketsConfig.jsUrl + 'lib/jquery.jgrowl.min.js"><\/script>');
        }
        if (!jQuery().sisyphus) {
            document.write('<script src="' + TicketsConfig.jsUrl + 'lib/jquery.sisyphus.min.js"><\/script>');
        }

        // Forms listeners
        $(document).on('click', '#comment-preview-placeholder a', function () {
            return false;
        });
        $(document).on('change', '#comments-subscribe', function () {
            var thread_id = Tickets.threadId(this);
            Tickets.comment.subscribe($(thread_id + ' [name="thread"]'));
        });
        $(document).on('change', '#tickets-subscribe', function () {
            Tickets.ticket.subscribe($(this).data('id'));
        });
        $(document).on('change', '#tickets-author-subscribe', function () {
            Tickets.author.subscribe($(this).data('id'));
        });
        $(document).on('submit', '#ticketForm', function (e) {
            Tickets.ticket.save(this, $(this).find('[type="submit"]')[0]);
            e.preventDefault();
            return false;
        });
        $(document).on('submit', '#comment-form', function (e) {
            Tickets.comment.save(this, $(this).find('[type="submit"]')[0], Tickets.threadId(this));
            e.preventDefault();
            return false;
        });
        // Preview and submit
        $(document).on('click touchend', '#ticketForm .preview, #ticketForm .save, #ticketForm .draft, #ticketForm .publish', function (e) {
            if ($(this).hasClass('preview')) {
                Tickets.ticket.preview(this.form, this);
            }
            else {
                Tickets.ticket.save(this.form, this);
            }
            e.preventDefault();
            return false;
        });
        // Delete
        $(document).on('click touchend', '#ticketForm .delete, #ticketForm .undelete', function (e) {
            var confirm_text = $(this).attr('data-confirm');
            var param = $(this).hasClass('delete')?'delete':'undelete';
            if (confirm(confirm_text)) {
                Tickets.ticket.delete(this.form, this, param);
            }
            e.preventDefault();
            return false;
        });
        $(document).on('click touchend', '#comment-form .preview, #comment-form .submit', function (e) {
            var thread_id = Tickets.threadId(this);
            if ($(this).hasClass('preview')) {
                Tickets.comment.preview(this.form, this, thread_id);
            }
            else {
                Tickets.comment.save(this.form, this, thread_id);
            }
            e.preventDefault();
            return false;
        });
        // Hotkeys
        $(document).on('keydown', '#ticketForm, #comment-form', function (e) {
            if (e.keyCode == 13) {
                if (e.shiftKey && (e.ctrlKey || e.metaKey)) {
                    $(this).submit();
                }
                else if ((e.ctrlKey || e.metaKey)) {
                    $(this).find('input[type="button"].preview').click();
                }
            }
        });
        // Show and hide forms
        $(document).on('click touchend', '#comment-new-link a', function (e) {
            Tickets.forms.comment(Tickets.threadId(this));
            e.preventDefault();
            return false;
        });
        $(document).on('click touchend', '.comment-reply a', function (e) {
            var id = $(this).parents('.ticket-comment').data('id');
            if ($(this).hasClass('reply')) {
                Tickets.forms.reply(id);
            }
            else if ($(this).hasClass('edit')) {
                Tickets.forms.edit(id);
            }
            e.preventDefault();
            return false;
        });
        // Votes and rating
        $(document).on('click touchend', '.ticket-comment-rating.active > .vote', function (e) {
            var id = $(this).parents('.ticket-comment').data('id');
            if ($(this).hasClass('plus')) {
                Tickets.Vote.comment.vote(this, id, 1);
            }
            else if ($(this).hasClass('minus')) {
                Tickets.Vote.comment.vote(this, id, -1);
            }
            e.preventDefault();
            return false;
        });
        $(document).on('click touchend', '.ticket-rating.active > .vote', function (e) {
            var id = $(this).parents('.ticket-meta').data('id');
            if ($(this).hasClass('plus')) {
                Tickets.Vote.ticket.vote(this, id, 1);
            }
            else if ($(this).hasClass('minus')) {
                Tickets.Vote.ticket.vote(this, id, -1);
            }
            else {
                Tickets.Vote.ticket.vote(this, id, 0);
            }
            e.preventDefault();
            return false;
        });
        // --
        // Stars
        $(document).on('click touchend', '.ticket-comment-star.active > .star', function (e) {
            var id = $(this).parents('.ticket-comment').data('id');
            Tickets.Star.comment.star(this, id, 0);
            e.preventDefault();
            return false;
        });
        $(document).on('click touchend', '.ticket-star.active > .star', function (e) {
            var id = $(this).parents('.ticket-meta').data('id');
            Tickets.Star.ticket.star(this, id, 0);
            e.preventDefault();
            return false;
        });

        $(document).ready(function () {
            if (TicketsConfig.enable_editor == true) {
                $('#ticket-editor').markItUp(TicketsConfig.editor.ticket);
            }
            if (TicketsConfig.enable_editor == true) {
                $('.comments-thread').each(function () {
                    $(this).find('#comment-editor').markItUp(TicketsConfig.editor.comment);
                });
            }

            // Attach the per-session CSRF token to every action.php
            // request (submitted forms and standalone posts alike).
            $.ajaxPrefilter(function (options) {
                if (TicketsConfig.csrfToken && options.url && options.url.indexOf(TicketsConfig.actionUrl) === 0) {
                    if (window.FormData && options.data instanceof FormData) {
                        if (!options.data.has('csrf_token')) {
                            options.data.append('csrf_token', TicketsConfig.csrfToken);
                        }
                    } else if (typeof options.data === 'string') {
                        options.data += (options.data ? '&' : '') + 'csrf_token=' + encodeURIComponent(TicketsConfig.csrfToken);
                    } else if (options.data && typeof options.data === 'object') {
                        options.data.csrf_token = TicketsConfig.csrfToken;
                    } else {
                        options.data = {csrf_token: TicketsConfig.csrfToken};
                    }
                }
            });

            $.jGrowl.defaults.closerTemplate = '<div>[ ' + TicketsConfig.close_all_message + ' ]</div>';

            $('.comments-thread').each(function () {
                var count = $(this).find('.ticket-comment').length;
                $(this).find('#comment-total, .ticket-comments-count').text(count);
            });

            if (window.location.hash === '#comments' || window.location.hash === '#first_unread') {
                var target = $('#first_unread');
                if (!target.length) {
                    target = $('.ticket-comment-new:first');
                }
                if (!target.length) {
                    target = $('#comments');
                }
                if (target.length) {
                    Tickets.utils.goto(target.attr('id') || 'comments');
                }
            }

            $("#ticketForm.create").sisyphus({
                excludeFields: $('#ticketForm .disable-sisyphus')
            });

            // Auto hide new comment button
            $('.comments-thread').each(function () {
                if ($(this).find('#comment-form').is(':visible')) {
                    $(this).find('#comment-new-link').hide();
                } else {
                    $(this).find('#comment-form').hide();
                    $(this).find('#comment-new-link').show();
                }
            });
        });

        // Link to parent comment (scoped to current thread)
        $(document).on('click touchend', '.comments-thread .ticket-comment-up a', function () {
            var thread_id = Tickets.threadId(this);
            var id = $(this).data('id');
            var parent = $(this).data('parent');
            if (parent && id) {
                Tickets.utils.goto('comment-' + parent);
                $(thread_id + ' #comment-' + parent + ' .ticket-comment-down:lt(1)').show().find('a').attr('data-child', id);
            }
            return false;
        });

        // Link to child comment (scoped to current thread)
        $(document).on('click touchend', '.comments-thread .ticket-comment-down a', function () {
            var child = $(this).data('child');
            if (child) {
                Tickets.utils.goto('comment-' + child);
            }
            $(this).attr('data-child', '').parent().hide();
            return false;
        });
    },

    ticket: {
        preview: function (form, button) {
            $(document).trigger('tickets_before_ticket_preview', form, button);
            $(form).ajaxSubmit({
                data: {action: 'ticket/preview'},
                url: TicketsConfig.actionUrl,
                form: form,
                button: button,
                dataType: 'json',
                beforeSubmit: function () {
                    $(button).attr('disabled', 'disabled');
                    return true;
                },
                success: function (response) {
                    $(document).trigger('tickets_ticket_preview', response);
                    var element = $('#ticket-preview-placeholder');
                    if (response.success) {
                        element.html(response.data.preview).show();
                        prettyPrint();
                    }
                    else {
                        element.html('').hide();
                        Tickets.Message.error(response.message);
                    }
                    $(button).removeAttr('disabled');
                }
            });
        },

        delete: function (form, button, action) {
            $(form).ajaxSubmit({
                data: {action: 'ticket/'+action},
                url: TicketsConfig.actionUrl,
                form: form,
                button: button,
                dataType: 'json',
                beforeSubmit: function () {
                    $(button).attr('disabled', 'disabled');
                    return true;
                },
                success: function (response) {
                    $(document).trigger('tickets_ticket_'+action, response);
                    if (response.success) {
                        if (response.message) {
                            Tickets.Message.success(response.message);
                        }
                        if (response.data.redirect) {
                            document.location.href = response.data.redirect;
                        }
                    }
                    else {
                        Tickets.Message.error(response.message);
                    }
                    $(button).removeAttr('disabled');
                }
            });
        },

        save: function (form, button) {
            $(document).trigger('tickets_before_ticket_save', form, button);
            var action = 'ticket/';
            switch ($(button).prop('name')) {
                case 'draft':
                    action += 'draft';
                    break;
                case 'save':
                    action += 'save';
                    break;
                default:
                    action += 'publish';
                    break;
            }

            $(form).ajaxSubmit({
                data: {action: action},
                url: TicketsConfig.actionUrl,
                form: form,
                button: button,
                dataType: 'json',
                beforeSubmit: function () {
                    $(form).find('input[type="submit"], input[type="button"]').attr('disabled', 'disabled');
                    $('.error', form).text('');
                    return true;
                },
                success: function (response) {
                    $(document).trigger('tickets_ticket_save', response);
                    $('#ticketForm.create').sisyphus().manuallyReleaseData();

                    if (response.success) {
                        if (response.message) {
                            Tickets.Message.success(response.message);
                        }
                        if (action == 'ticket/save') {
                            $(form).find('input[type="submit"], input[type="button"]').removeAttr('disabled');
                            if (response.data['content']) {
                                $('#ticket-editor').val(response.data['content']);
                            }
                            $('#ticket-files-list').find('.deleted').each(function() {
                                $(this).remove();
                            })
                        }
                        else if (response.data.redirect) {
                            document.location.href = response.data.redirect;
                        }
                    }
                    else {
                        $(form).find('input[type="submit"], input[type="button"]').removeAttr('disabled');
                        Tickets.Message.error(response.message);
                        if (response.data) {
                            var i, field;
                            for (i in response.data) {
                                field = response.data[i];
                                $(form).find('[name="' + field.field + '"]').parent().find('.error').text(field.message)
                                var elem = $(form).find('[name="' + field.field + '"]').parent().find('.error');
                                if (!elem.length) {
                                    elem = $(form).find('#' + field.field + '-error');
                                }
                                if (elem.length) {
                                    elem.text(field.message)
                                }
                            }
                        }
                    }
                }
            });
        },

        subscribe: function (section) {
            if (section) {
                $.post(TicketsConfig.actionUrl, {action: "section/subscribe", section: section}, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    }
                    else {
                        Tickets.Message.error(response.message);
                    }
                }, 'json');
            }
        }
    },

    comment: {
        preview: function (form, button, thread_id) {
            thread_id = thread_id || Tickets.threadId(form) || '';
            $(document).trigger('tickets_before_comment_preview', form, button);
            $(form).ajaxSubmit({
                data: {action: 'comment/preview'},
                url: TicketsConfig.actionUrl,
                form: form,
                button: button,
                dataType: 'json',
                beforeSubmit: function () {
                    $(button).attr('disabled', 'disabled');
                    return true;
                },
                success: function (response) {
                    $(document).trigger('tickets_comment_preview', response);
                    $(button).removeAttr('disabled');
                    if (response.success) {
                        $(thread_id + ' #comment-preview-placeholder').html(response.data.preview).show();
                        prettyPrint();
                    }
                    else {
                        Tickets.Message.error(response.message);
                    }
                }
            });
            return false;
        },

        save: function (form, button, thread_id) {
            thread_id = thread_id || Tickets.threadId(form) || '';
            $(document).trigger('tickets_before_comment_save', form, button);
            $(form).ajaxSubmit({
                data: {action: 'comment/save'},
                url: TicketsConfig.actionUrl,
                form: form,
                button: button,
                dataType: 'json',
                beforeSubmit: function () {
                    clearInterval(window.timer);
                    $('.error', form).text('');
                    $(button).attr('disabled', 'disabled');
                    return true;
                },
                success: function (response) {
                    $(button).removeAttr('disabled');
                    $(document).trigger('tickets_comment_save', response);
                    if (response.success) {
                        Tickets.forms.comment(thread_id, false);
                        $(thread_id + ' #comment-preview-placeholder').html('').hide();
                        $(thread_id + ' #comment-editor', form).val('');
                        $(thread_id + ' .ticket-comment .comment-reply a').show();

                        // autoPublish = 0
                        if (!response.data.length && response.message) {
                            Tickets.Message.info(response.message);
                        }
                        else {
                            Tickets.comment.insert(thread_id, response.data.comment);
                            Tickets.utils.goto($(response.data.comment).attr('id'));
                        }

                        Tickets.comment.getlist(thread_id);
                        prettyPrint();
                    }
                    else {
                        Tickets.Message.error(response.message);
                        if (response.data) {
                            var errors = [];
                            var i, field;
                            for (i in response.data) {
                                field = response.data[i];
                                var elem = $(form).find('[name="' + field.field + '"]').parent().find('.error');
                                if (!elem.length) {
                                    elem = $(form).find('#' + field.field + '-error');
                                }
                                if (elem.length) {
                                    elem.text(field.message)
                                }
                                else if (field.field && field.message) {
                                    errors.push(field.field + ': ' + field.message);
                                }
                            }
                            if (errors.length) {
                                Tickets.Message.error(errors.join('<br/>'));
                            }
                        }
                    }
                    if (response.data && response.data.captcha) {
                        $(thread_id + ' input[name="captcha"]', form).val('').focus();
                        $(thread_id + ' #comment-captcha', form).text(response.data.captcha);
                    }
                }
            });
            return false;
        },

        getlist: function (thread_id) {
            thread_id = thread_id || '';
            var form = $(thread_id + ' #comment-form');
            var thread = $('[name="thread"]', form);
            if (!thread.length) {
                return false;
            }
            Tickets.tpanel.start(thread_id);
            var fetchBatch = function () {
                $.post(TicketsConfig.actionUrl, {action: 'comment/getlist', thread: thread.val()}, function (response) {
                    var comments = (response.data && response.data.comments) || {};
                    for (var k in comments) {
                        if (comments.hasOwnProperty(k)) {
                            Tickets.comment.insert(thread_id, comments[k], true);
                        }
                    }
                    var count = $(thread_id + ' .ticket-comment').length;
                    $(thread_id + ' #comment-total, ' + thread_id + ' .ticket-comments-count').text(count);

                    // Server bounds each fetch (has_more): keep polling
                    // until the unseen backlog is drained (#255).
                    if (response.data && response.data.has_more && Object.keys(comments).length > 0) {
                        fetchBatch();
                        return;
                    }
                    Tickets.tpanel.stop(thread_id);
                }, 'json');
            };
            fetchBatch();
            return true;
        },

        insert: function (thread_id, data, remove) {
            if (typeof thread_id === 'object' || (typeof thread_id === 'string' && thread_id.indexOf('<') === 0)) {
                remove = data;
                data = thread_id;
                thread_id = '';
            }
            thread_id = thread_id || '';
            var comment = $(data);
            var parent = $(comment).attr('data-parent');
            var id = $(comment).attr('id');
            var exists = $('#' + id);
            var children = '';

            if (exists.length > 0) {
                var np = exists.data('newparent');
                comment.attr('data-newparent', np);
                data = comment[0].outerHTML;
                if (remove) {
                    children = exists.find('.comments-list').html();
                    exists.remove();
                }
                else {
                    exists.replaceWith(data);
                    return;
                }
            }

            if (!TicketsConfig.thread_tree) {
                if (TicketsConfig.formBefore) {
                    $(thread_id + ' #comments').prepend(data);
                } else {
                    $(thread_id + ' #comments').append(data);
                }
            }
            else if (parent == 0 && TicketsConfig.formBefore) {
                $(thread_id + ' #comments').prepend(data)
            }
            else if (parent == 0) {
                $(thread_id + ' #comments').append(data)
            }
            else {
                var pcomm = $(thread_id + ' #comment-' + parent);
                if (pcomm.data('parent') != pcomm.data('newparent')) {
                    parent = pcomm.data('newparent');
                    comment.attr('data-newparent', parent);
                    data = comment[0].outerHTML;
                }
                else if (TicketsConfig.thread_depth) {
                    var level = pcomm.parents('.ticket-comment').length;
                    if (level > 0 && level >= (TicketsConfig.thread_depth - 1)) {
                        parent = pcomm.data('parent');
                        comment.attr('data-newparent', parent);
                        data = comment[0].outerHTML;
                    }
                }
                $(thread_id + ' #comment-' + parent + ' > .comments-list, ' + thread_id + ' #comment-' + parent + ' > div > .comments-list').append(data);
            }

            if (children.length > 0) {
                $('#' + id).find('.comments-list').html(children);
            }
        },

        subscribe: function (thread) {
            if (thread.length) {
                $.post(TicketsConfig.actionUrl, {
                    action: "comment/subscribe",
                    thread: thread.val()
                }, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    }
                    else {
                        Tickets.Message.error(response.message);
                    }
                }, 'json');
            }
        }
    },

    author: {
        subscribe: function (author) {
            if (author) {
                $.post(TicketsConfig.actionUrl, {action: "author/subscribe", author: author}, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    }
                    else {
                        Tickets.Message.error(response.message);
                    }
                }, 'json');
            }
        }
    },

    forms: {
        reply: function (comment_id) {
            var thread_id = Tickets.threadId('#comment-' + comment_id);
            $(thread_id + ' #comment-new-link').show();

            clearInterval(window.timer);
            var form = $(thread_id + ' #comment-form');
            $('.time', form).text('');
            $(thread_id + ' .ticket-comment .comment-reply a').show();

            $(thread_id + ' #comment-preview-placeholder').hide();
            $('input[name="parent"]', form).val(comment_id);
            $('input[name="id"]', form).val(0);
            if (!TicketsConfig.thread_tree && !TicketsConfig.enable_editor) {
                var parentText = $.trim($(thread_id + ' #comment-' + comment_id + ' .ticket-comment-body:first').text());
                if (parentText) {
                    var editor = $('textarea[name="text"]', form);
                    var quote = '<blockquote>' + $('<div>').text(parentText).html() + '</blockquote>\n\n';
                    editor.val(quote + editor.val());
                }
            }
            if (typeof Tickets.StartPlupload != 'undefined') {
                $(thread_id + ' #ticket-files-list .ticket-file').remove();
                Tickets.Uploader.destroy();
                Tickets.StartPlupload();
            }

            var reply = $(thread_id + ' #comment-' + comment_id).find('.comment-reply').first();
            form.insertAfter(reply).show();
            $('a', reply).hide();
            reply.parents('.ticket-comment').removeClass('ticket-comment-new');

            $('#comment-editor', form).val('').focus();
            return false;
        },

        comment: function (thread_id, focus) {
            if (typeof thread_id === 'boolean' || thread_id === undefined) {
                focus = thread_id;
                thread_id = '';
            }
            thread_id = thread_id || '';
            if (focus !== false) {
                focus = true;
            }
            clearInterval(window.timer);

            $(thread_id + ' #comment-new-link').hide();

            var form = $(thread_id + ' #comment-form');
            $('.time', form).text('');
            $(thread_id + ' .ticket-comment .comment-reply a:hidden').show();

            $(thread_id + ' #comment-preview-placeholder').hide();
            $('input[name="parent"]', form).val(0);
            $('input[name="id"]', form).val(0);
            if (typeof Tickets.StartPlupload != 'undefined') {
                $(thread_id + ' #ticket-files-list .ticket-file').remove();
                Tickets.Uploader.destroy();
                Tickets.StartPlupload();
            }
            $(form).insertAfter(thread_id + ' #comment-form-placeholder').show();

            $('#comment-editor', form).val('');
            if (focus) {
                $('#comment-editor', form).focus();
            }
            return false;
        },

        edit: function (comment_id) {
            var thread_id = Tickets.threadId('#comment-' + comment_id);
            $(thread_id + ' #comment-new-link').show();

            var thread = $(thread_id + ' #comment-form [name="thread"]').val();
            var form_key = $(thread_id + ' #comment-form [name="form_key"]').val();
            $.post(TicketsConfig.actionUrl, {
                action: "comment/get",
                id: comment_id,
                thread: thread,
                form_key: form_key
            }, function (response) {
                if (!response.success) {
                    Tickets.Message.error(response.message);
                }
                else {
                    clearInterval(window.timer);
                    $(thread_id + ' .ticket-comment .comment-reply a:hidden').show();
                    var form = $(thread_id + ' #comment-form');
                    $(thread_id + ' #comment-preview-placeholder').hide();
                    $('input[name="parent"]', form).val(0);
                    $('input[name="id"]', form).val(comment_id);
                    if (typeof Tickets.StartPlupload != 'undefined') {
                        if ($(thread_id + ' .comment-form-files').length && response.data.files) {
                            $(thread_id + ' .comment-form-files').html(response.data.files);
                        }
                        Tickets.Uploader.destroy();
                        Tickets.StartPlupload(comment_id);
                    }

                    var reply = $(thread_id + ' #comment-' + comment_id).find('.comment-reply').first();
                    var time_left = $('.time', form);

                    time_left.text('');
                    form.insertAfter(reply).show();
                    $('a', reply).hide();

                    $('#comment-editor', form).val(response.data.raw).focus();
                    if (response.data.name) {
                        $('[name="name"]', form).val(response.data.name);
                    }
                    if (response.data.email) {
                        $('[name="email"]', form).val(response.data.email);
                    }

                    var time = response.data.time;
                    window.timer = setInterval(function () {
                        if (time > 0) {
                            time -= 1;
                            time_left.text(Tickets.utils.timer(time));
                        }
                        else {
                            clearInterval(window.timer);
                            time_left.text('');
                            //Tickets.forms.comment();
                        }
                    }, 1000);
                }
            }, 'json');

            return false;
        }
    },

    utils: {
        timer: function (diff) {
            days = Math.floor(diff / (60 * 60 * 24));
            hours = Math.floor(diff / (60 * 60));
            mins = Math.floor(diff / (60));
            secs = Math.floor(diff);

            dd = days;
            hh = hours - days * 24;
            mm = mins - hours * 60;
            ss = secs - mins * 60;

            var result = [];

            if (hh > 0) result.push(hh ? this.addzero(hh) : '00');
            result.push(mm ? this.addzero(mm) : '00');
            result.push(ss ? this.addzero(ss) : '00');

            return result.join(':');
        },

        addzero: function (n) {
            return (n < 10) ? '0' + n : n;
        },

        goto: function (id) {
            $('html, body').animate({
                scrollTop: $('#' + id).offset().top
            }, 1000);
        }
    }
};


Tickets.Message = {
    success: function (message) {
        if (message) {
            $.jGrowl(message, {theme: 'tickets-message-success'});
        }
    },
    error: function (message) {
        if (message) {
            $.jGrowl(message, {theme: 'tickets-message-error'/*, sticky: true*/});
        }
    },
    info: function (message) {
        if (message) {
            $.jGrowl(message, {theme: 'tickets-message-info'});
        }
    },
    close: function () {
        $.jGrowl('close');
    }
};


Tickets.Vote = {

    comment: {
        options: {
            active: 'active',
            inactive: 'inactive',
            voted: 'voted',
            vote: 'vote',
            rating: 'rating',
            positive: 'positive',
            negative: 'negative'
        },
        vote: function (link, id, value) {
            link = $(link);
            var parent = link.parent();
            var options = this.options;
            var rating = parent.find('.' + options.rating);
            if (parent.hasClass(options.inactive)) {
                return false;
            }

            $.post(TicketsConfig.actionUrl, {action: 'comment/vote', id: id, value: value}, function (response) {
                if (response.success) {
                    link.addClass(options.voted);
                    parent.removeClass(options.active).addClass(options.inactive);
                    parent.find('.' + options.vote);
                    rating.text(response.data.rating).attr('title', response.data.title);

                    rating.removeClass(options.positive + ' ' + options.negative);
                    if (response.data.status == 1) {
                        rating.addClass(options.positive);
                    }
                    else if (response.data.status == -1) {
                        rating.addClass(options.negative);
                    }
                }
                else {
                    Tickets.Message.error(response.message);
                }
            }, 'json');

            return true;
        }
    },
    ticket: {
        options: {
            active: 'active',
            inactive: 'inactive',
            voted: 'voted',
            vote: 'vote',
            rating: 'rating',
            positive: 'positive',
            negative: 'negative'
        },
        vote: function (link, id, value) {
            link = $(link);
            var parent = link.parent();
            var options = this.options;
            var rating = parent.find('.' + options.rating);
            if (parent.hasClass(options.inactive)) {
                return false;
            }

            $.post(TicketsConfig.actionUrl, {action: 'ticket/vote', id: id, value: value}, function (response) {
                if (response.success) {
                    link.addClass(options.voted);
                    parent.removeClass(options.active).addClass(options.inactive);
                    parent.find('.' + options.vote);
                    rating.text(response.data.rating).attr('title', response.data.title).removeClass(options.vote);

                    rating.removeClass(options.positive + ' ' + options.negative);
                    if (response.data.status == 1) {
                        rating.addClass(options.positive);
                    }
                    else if (response.data.status == -1) {
                        rating.addClass(options.negative);
                    }
                }
                else {
                    Tickets.Message.error(response.message);
                }
            }, 'json');

            return true;
        }
    }
};


Tickets.Star = {
    comment: {
        options: {
            stared: 'stared',
            unstared: 'unstared'
            //,count: 'ticket-comment-star-count'
        },
        star: function (link, id, value) {
            link = $(link);
            var options = this.options;
            var parent = link.parent();

            $.post(TicketsConfig.actionUrl, {action: 'comment/star', id: id}, function (response) {
                if (response.success) {
                    link.toggleClass(options.stared).toggleClass(options.unstared);
                }
                else {
                    Tickets.Message.error(response.message);
                }
            }, 'json');

            return true;
        }
    },
    ticket: {
        options: {
            stared: 'stared',
            unstared: 'unstared',
            count: 'ticket-star-count'
        },
        star: function (link, id, value) {
            link = $(link);
            var options = this.options;
            var count = link.parent().find('.' + this.options.count);

            $.post(TicketsConfig.actionUrl, {action: 'ticket/star', id: id}, function (response) {
                if (response.success) {
                    link.toggleClass(options.stared).toggleClass(options.unstared);
                    count.text(response.data.stars);
                }
                else {
                    Tickets.Message.error(response.message);
                }
            }, 'json');

            return true;
        }
    }
};



Tickets.threadId = function (el) {
    var id = $(el).closest('.comments-thread').attr('id');
    if (!id) {
        return '';
    }
    return '#' + String(id).replace(/^#/, '');
};

Tickets.tpanel = {
    wrapper: '.comments-tpanel',
    refresh: '.tpanel-refresh',
    new_comments: '.tpanel-new',
    class_new: 'ticket-comment-new',

    root: function (thread_id) {
        return thread_id ? $(thread_id) : $('.comments-thread');
    },

    initialize: function () {
        if (TicketsConfig.tpanel) {
            this.root('').find(this.wrapper).show();
            this.stop('');
        }

        $(document).on('click', '.comments-thread ' + this.refresh, function () {
            var thread_id = Tickets.threadId(this);
            Tickets.tpanel.root(thread_id).find('.' + Tickets.tpanel.class_new).removeClass(Tickets.tpanel.class_new);
            Tickets.comment.getlist(thread_id);
        });

        $(document).on('click', '.comments-thread ' + this.new_comments, function () {
            var thread_id = Tickets.threadId(this);
            var elem = Tickets.tpanel.root(thread_id).find('.' + Tickets.tpanel.class_new + ':first');
            if (!elem.length) {
                return;
            }
            $('html, body').animate({
                scrollTop: elem.offset().top
            }, 1000, 'linear', function () {
                elem.removeClass(Tickets.tpanel.class_new);
            });

            var count = parseInt($(this).text(), 10);
            if (count > 1) {
                $(this).text(count - 1);
            }
            else {
                $(this).text('').hide();
            }
        });
    },

    start: function (thread_id) {
        thread_id = thread_id || '';
        this.root(thread_id).find(this.refresh).addClass('loading');
    },

    stop: function (thread_id) {
        thread_id = thread_id || '';
        var root = this.root(thread_id);
        var count = root.find('.' + this.class_new).length;
        if (count > 0) {
            root.find(this.new_comments).text(count).show();
        }
        else {
            root.find(this.new_comments).hide();
        }
        root.find(this.refresh).removeClass('loading');
    }

};
if (typeof TicketsConfig != 'undefined') {
    Tickets.initialize();
    Tickets.tpanel.initialize();
}
