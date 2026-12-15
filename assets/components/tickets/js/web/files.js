/**
 * Ticket/comment file uploads (plupload HTML5 runtime only, no
 * Flash/Silverlight — #258). Vanilla DOM; posts go through
 * Tickets.post() from default.js.
 */
Tickets.StartPlupload = function (comment_id = 0) {
    var form = document.getElementById('comment-form');
    if (!form) {
        form = document.getElementById('ticketForm');
    }
    Tickets.Uploader = new plupload.Uploader({
        runtimes: 'html5',

        browse_button: 'ticket-files-select',
        container: 'ticket-files-container',
        filelist: 'ticket-files-list',
        progress: 'ticket-files-progress',
        progress_bar: 'ticket-files-progress-bar',
        progress_count: 'ticket-files-progress-count',
        progress_percent: 'ticket-files-progress-percent',
        form: form,

        multipart_params: {
            action: (document.getElementById('ticket-files-container') || {}).dataset
                ? document.getElementById('ticket-files-container').dataset.action || 'ticket/file/upload'
                : 'ticket/file/upload',
            tid: form ? (form.querySelector('[name="tid"]') || {}).value : undefined,
            form_key: form ? (form.querySelector('[name="form_key"]') || {}).value : undefined,
            csrf_token: TicketsConfig.csrfToken || '',
            ctx: TicketsConfig.ctx || 'web'
        },
        drop_element: 'ticket-files-list',

        url: TicketsConfig.actionUrl,

        filters: {
            max_file_size: TicketsConfig.source.size,
            mime_types: [{
                title: 'Files',
                extensions: TicketsConfig.source.extensions
            }]
        },

        resize: {
            width: TicketsConfig.source.width || 1920,
            height: TicketsConfig.source.height || 1080
        },

        init: {
            Init: function () {
                if (this.runtime == 'html5') {
                    var element = document.getElementById(this.settings.drop_element);
                    if (!element) {
                        return;
                    }
                    element.classList.add('droppable');
                    element.addEventListener('dragover', function () {
                        element.classList.add('dragover');
                    });
                    element.addEventListener('dragleave', function () {
                        element.classList.remove('dragover');
                    });
                    element.addEventListener('drop', function () {
                        element.classList.remove('dragover');
                    });
                }
            },

            PostInit: function (up) {
                var element = document.getElementById(this.settings.filelist);
                var actionUrl = this.settings.url;
                if (typeof window.Sortable === 'function' && !element._ticketsSortable) {
                    element._ticketsSortable = window.Sortable.create(element, {
                        draggable: '.ticket-file',
                        ghostClass: 'ticket-ghost-state-highlight',
                        animation: 150,
                        onUpdate: function () {
                            var rank = {};
                            Array.prototype.forEach.call(element.querySelectorAll('.ticket-file'), function (item, i) {
                                rank[i] = item.dataset.id;
                            });

                            Tickets.post({action: 'ticket/file/sort', rank: rank}, function (response) {
                                if (!response.success) {
                                    Tickets.Message.error(response.message);
                                }
                            });
                        }
                    });
                }
            },

            FilesAdded: function (up) {
                var uploadForm = this.settings.form;
                if (uploadForm) {
                    var submit = uploadForm.querySelector('[type="submit"]');
                    if (submit) {
                        submit.disabled = true;
                    }
                }
                up.start();
            },

            UploadProgress: function (up) {
                var browse = document.getElementById(up.settings.browse_button);
                if (browse) {
                    browse.style.display = 'none';
                }
                var progress = document.getElementById(up.settings.progress);
                var progressCount = document.getElementById(up.settings.progress_count);
                var progressBar = document.getElementById(up.settings.progress_bar);
                if (progress) {
                    progress.style.display = '';
                }
                if (progressCount) {
                    progressCount.textContent = (up.total.uploaded + 1) + ' / ' + up.files.length;
                }
                var progressPercent = document.getElementById(up.settings.progress_percent);
                if (progressPercent) {
                    progressPercent.textContent = up.total.percent + '%';
                }
                if (progressBar) {
                    progressBar.style.width = up.total.percent + '%';
                }
            },

            FileUploaded: function (up, file, response) {
                var parsed;
                try {
                    parsed = JSON.parse(response.response);
                } catch (e) {
                    Tickets.Message.error('');
                    return;
                }
                if (parsed.success) {
                    var files = document.getElementById(up.settings.filelist);
                    var clearfix = files.querySelector('.clearfix');
                    if (clearfix) {
                        clearfix.insertAdjacentHTML('beforebegin', parsed.data);
                    } else {
                        files.insertAdjacentHTML('beforeend', parsed.data);
                    }
                } else {
                    Tickets.Message.error(parsed.message);
                }
            },

            UploadComplete: function (up) {
                var browse = document.getElementById(up.settings.browse_button);
                var progress = document.getElementById(up.settings.progress);
                if (browse) {
                    browse.style.display = '';
                }
                if (progress) {
                    progress.style.display = 'none';
                }
                up.total.reset();
                up.splice();
                var completeForm = this.settings.form;
                if (completeForm) {
                    var submit = completeForm.querySelector('[type="submit"]');
                    if (submit) {
                        submit.disabled = false;
                    }
                }
            },

            Error: function (up, err) {
                Tickets.Message.error(err.message);
            }
        }
    });
    if (comment_id > 0) {
        Tickets.Uploader.settings.multipart_params.tid = comment_id;
    }
    Tickets.Uploader.init();
};

Tickets.StartPlupload();

document.addEventListener('change', function (event) {
    var input = event.target.closest ? event.target.closest('.ticket-file-description') : null;
    if (!input) {
        return;
    }
    var form = input.closest('form');
    var parent = input.closest('.ticket-file');
    var id = parent ? parent.dataset.id : null;
    var formKeyInput = form ? form.querySelector('[name="form_key"]') : null;
    var form_key = formKeyInput ? formKeyInput.value : '';
    var desc = input.value.trim();

    Tickets.post({
        action: 'ticket/file/desc',
        id: id,
        desc: desc,
        form_key: form_key
    }, function (response) {
        if (response.success) {
            if (response.data && response.data.description !== undefined) {
                input.value = response.data.description;
            }
            var title = input.value || (parent.querySelector('.ticket-file-link') || {}).title || '';
            var templateLink = parent.querySelector('.ticket-file-template a');
            if (templateLink) {
                templateLink.title = title;
            }
            parent.querySelectorAll('.ticket-file-template img, .ticket-file-image').forEach(function (img) {
                img.alt = title;
            });
        } else {
            Tickets.Message.error(response.message);
        }
    });
    event.preventDefault();
});

document.addEventListener('click', function (event) {
    var toggle = event.target.closest ? event.target.closest('.ticket-file-delete, .ticket-file-restore') : null;
    if (!toggle) {
        return;
    }
    var deletedClass = 'deleted';
    var form = toggle.closest('form');
    var parent = toggle.closest('.ticket-file');
    var id = parent ? parent.dataset.id : null;
    var formKeyInput = form ? form.querySelector('[name="form_key"]') : null;
    var form_key = formKeyInput ? formKeyInput.value : '';

    Tickets.post({action: 'ticket/file/delete', id: id, form_key: form_key}, function (response) {
        if (response.success) {
            parent.classList.toggle(deletedClass);
        } else {
            Tickets.Message.error(response.message);
        }
    });
    event.preventDefault();
});

document.addEventListener('click', function (event) {
    var toggle = event.target.closest ? event.target.closest('.ticket-file-insert') : null;
    if (!toggle) {
        return;
    }
    var parent = toggle.closest('.ticket-file');
    var text = parent ? parent.querySelector('[name="content"]') : null;
    if (!text) {
        text = document.querySelector('[name="content"]');
    }
    var templateEl = parent ? parent.querySelector('.ticket-file-template') : null;
    var template = templateEl ? templateEl.innerHTML.trim().replace(/^\n/, '').replace(/\t{2}/g, '').replace(/\t$/, '') : '';

    var commentForm = document.getElementById('comment-form');
    if (commentForm) {
        text = commentForm.querySelector('[name="text"]');
    }
    if (!text) {
        return;
    }
    text.focus();
    if (TicketsConfig.enable_editor > 0 && window.TicketsEditor) {
        TicketsEditor.insert(text, template);
    } else if (window.TicketsEditor) {
        TicketsEditor.insertAtCaret(text, template);
    }
    event.preventDefault();
});
