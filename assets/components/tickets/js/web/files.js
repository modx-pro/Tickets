/**
 * Ticket/comment file uploads (plupload HTML5 runtime only, no
 * Flash/Silverlight — #258). Vanilla DOM; posts go through
 * Tickets.post() from default.js.
 */
/**
 * (Re)initializes the plupload uploader for the visible form.
 * @param {number} [comment_id] - when editing, files attach to this comment
 */
Tickets.StartPlupload = function (comment_id = 0) {
    let form = document.getElementById('comment-form');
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
                    const element = document.getElementById(this.settings.drop_element);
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

            PostInit: function (uploader) {
                const element = document.getElementById(this.settings.filelist);
                const actionUrl = this.settings.url;
                if (typeof window.Sortable === 'function' && !element._ticketsSortable) {
                    element._ticketsSortable = window.Sortable.create(element, {
                        draggable: '.ticket-file',
                        ghostClass: 'ticket-ghost-state-highlight',
                        animation: 150,
                        onUpdate: function () {
                            const rank = {};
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

            FilesAdded: function (uploader) {
                const uploadForm = this.settings.form;
                if (uploadForm) {
                    const submit = uploadForm.querySelector('[type="submit"]');
                    if (submit) {
                        submit.disabled = true;
                    }
                }
                uploader.start();
            },

            UploadProgress: function (uploader) {
                const browse = document.getElementById(uploader.settings.browse_button);
                if (browse) {
                    browse.style.display = 'none';
                }
                const progress = document.getElementById(uploader.settings.progress);
                const progressCount = document.getElementById(uploader.settings.progress_count);
                const progressBar = document.getElementById(uploader.settings.progress_bar);
                if (progress) {
                    progress.style.display = '';
                }
                if (progressCount) {
                    progressCount.textContent = (uploader.total.uploaded + 1) + ' / ' + uploader.files.length;
                }
                const progressPercent = document.getElementById(uploader.settings.progress_percent);
                if (progressPercent) {
                    progressPercent.textContent = uploader.total.percent + '%';
                }
                if (progressBar) {
                    progressBar.style.width = uploader.total.percent + '%';
                }
            },

            FileUploaded: function (up, file, response) {
                let parsed;
                try {
                    parsed = JSON.parse(response.response);
                } catch (e) {
                    Tickets.Message.error('');
                    return;
                }
                if (parsed.success) {
                    const files = document.getElementById(uploader.settings.filelist);
                    const clearfix = files.querySelector('.clearfix');
                    if (clearfix) {
                        clearfix.insertAdjacentHTML('beforebegin', parsed.data);
                    } else {
                        files.insertAdjacentHTML('beforeend', parsed.data);
                    }
                } else {
                    Tickets.Message.error(parsed.message);
                }
            },

            UploadComplete: function (uploader) {
                const browse = document.getElementById(uploader.settings.browse_button);
                const progress = document.getElementById(uploader.settings.progress);
                if (browse) {
                    browse.style.display = '';
                }
                if (progress) {
                    progress.style.display = 'none';
                }
                uploader.total.reset();
                uploader.splice();
                const completeForm = this.settings.form;
                if (completeForm) {
                    const submit = completeForm.querySelector('[type="submit"]');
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

/* Persists an edited file description (ticket/file/desc). */
document.addEventListener('change', function (event) {
    const input = event.target.closest ? event.target.closest('.ticket-file-description') : null;
    if (!input) {
        return;
    }
    let form = input.closest('form');
    const parent = input.closest('.ticket-file');
    const id = parent ? parent.dataset.id : null;
    const formKeyInput = form ? form.querySelector('[name="form_key"]') : null;
    const form_key = formKeyInput ? formKeyInput.value : '';
    const desc = input.value.trim();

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
            const title = input.value || (parent.querySelector('.ticket-file-link') || {}).title || '';
            const templateLink = parent.querySelector('.ticket-file-template a');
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
    /* Toggles the deleted flag of an uploaded file (ticket/file/delete). */
    const toggle = event.target.closest ? event.target.closest('.ticket-file-delete, .ticket-file-restore') : null;
    if (!toggle) {
        return;
    }
    const deletedClass = 'deleted';
    let form = toggle.closest('form');
    const parent = toggle.closest('.ticket-file');
    const id = parent ? parent.dataset.id : null;
    const formKeyInput = form ? form.querySelector('[name="form_key"]') : null;
    const form_key = formKeyInput ? formKeyInput.value : '';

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
    /* Inserts the file template at the caret of the active editor. */
    const toggle = event.target.closest ? event.target.closest('.ticket-file-insert') : null;
    if (!toggle) {
        return;
    }
    const parent = toggle.closest('.ticket-file');
    let text = parent ? parent.querySelector('[name="content"]') : null;
    if (!text) {
        text = document.querySelector('[name="content"]');
    }
    const templateEl = parent ? parent.querySelector('.ticket-file-template') : null;
    const template = templateEl ? templateEl.innerHTML.trim().replace(/^\n/, '').replace(/\t{2}/g, '').replace(/\t$/, '') : '';

    const commentForm = document.getElementById('comment-form');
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
