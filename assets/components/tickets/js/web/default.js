/**
 * Front-end controller for Tickets (vanilla JS, no jQuery — #258).
 *
 * Public surface kept compatible: Tickets.initialize/ticket/comment/
 * author/forms/utils/Message/Vote/Star/threadId/tpanel and the
 * documented custom events (also re-dispatched through jQuery when
 * the host page happens to load it).
 */
var Tickets = {

    // --- small DOM/http helpers -------------------------------------

    _qs: function (selector, context) {
        return (context || document).querySelector(selector);
    },

    _qsa: function (selector, context) {
        return Array.prototype.slice.call((context || document).querySelectorAll(selector));
    },

    _on: function (types, selector, handler) {
        types.split(' ').forEach(function (type) {
            document.addEventListener(type, function (event) {
                var target = event.target && event.target.closest ? event.target.closest(selector) : null;
                if (target) {
                    handler.call(target, event);
                }
            });
        });
    },

    _trigger: function (name, args) {
        if (window.jQuery) {
            window.jQuery(document).trigger(name, args);
        }
        var event;
        try {
            event = new CustomEvent(name, {bubbles: true, detail: args});
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent(name, true, false, args);
        }
        document.dispatchEvent(event);
    },

    _appendData: function (body, data) {
        Object.keys(data || {}).forEach(function (key) {
            var value = data[key];
            if (value !== null && typeof value === 'object' && !Array.isArray(value)) {
                Object.keys(value).forEach(function (subKey) {
                    body.append(key + '[' + subKey + ']', value[subKey]);
                });
            } else {
                body.append(key, value);
            }
        });
    },

    post: function (data, callback) {
        var body = new URLSearchParams();
        this._appendData(body, data);
        if (TicketsConfig.csrfToken) {
            body.append('csrf_token', TicketsConfig.csrfToken);
        }
        fetch(TicketsConfig.actionUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (response) {
            return response.text();
        }).then(function (text) {
            var parsed;
            try {
                parsed = JSON.parse(text);
            } catch (e) {
                parsed = {success: false, message: ''};
            }
            callback(parsed);
        }).catch(function () {
            callback({success: false, message: ''});
        });
    },

    submitForm: function (form, extraData, beforeSubmit, success) {
        if (beforeSubmit && beforeSubmit() === false) {
            return;
        }
        var body = new FormData(form);
        this._appendData(body, extraData);
        if (TicketsConfig.csrfToken && !body.has('csrf_token')) {
            body.append('csrf_token', TicketsConfig.csrfToken);
        }
        var self = this;
        fetch(TicketsConfig.actionUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (response) {
            return response.text();
        }).then(function (text) {
            var parsed;
            try {
                parsed = JSON.parse(text);
            } catch (e) {
                parsed = {success: false, message: ''};
            }
            success(parsed);
        }).catch(function () {
            success({success: false, message: ''});
        });
    },

    _prettyPrint: function () {
        if (typeof window.prettyPrint === 'function') {
            window.prettyPrint();
        }
    },

    // Draft autosave replacing sisyphus: localStorage per form id.
    autosave: {
        _key: function (form) {
            return 'tickets-draft-' + (form.id || 'form');
        },
        init: function (form) {
            if (!form || !form.id) {
                return;
            }
            var self = this;
            try {
                var saved = window.localStorage.getItem(this._key(form));
                if (saved) {
                    var data = JSON.parse(saved);
                    Object.keys(data).forEach(function (name) {
                        var field = form.elements.namedItem(name);
                        if (field && !field.classList.contains('disable-sisyphus') && 'value' in field) {
                            field.value = data[name];
                        }
                    });
                }
            } catch (e) {}
            form.addEventListener('input', function () {
                var data = {};
                Array.prototype.forEach.call(form.elements, function (field) {
                    if (field.name && field.type !== 'submit' && field.type !== 'button'
                        && !field.classList.contains('disable-sisyphus')) {
                        data[field.name] = field.value;
                    }
                });
                try {
                    window.localStorage.setItem(self._key(form), JSON.stringify(data));
                } catch (e) {}
            });
        },
        release: function (form) {
            if (!form) {
                return;
            }
            try {
                window.localStorage.removeItem(this._key(form));
            } catch (e) {}
        }
    },

    initialize: function () {
        // Optional syntax highlighting, loaded lazily (was $.getScript).
        if (typeof window['prettyPrint'] != 'function') {
            var script = document.createElement('script');
            script.src = TicketsConfig.jsUrl + 'lib/prettify/prettify.js';
            script.onload = function () {
                Tickets._prettyPrint();
            };
            document.head.appendChild(script);
            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.type = 'text/css';
            link.href = TicketsConfig.jsUrl + 'lib/prettify/prettify.css';
            document.head.appendChild(link);
        }

        var on = function (types, selector, handler) {
            Tickets._on(types, selector, handler);
        };

        // Forms listeners
        on('click', '#comment-preview-placeholder a', function (e) {
            e.preventDefault();
            e.stopPropagation();
        });
        on('change', '#comments-subscribe', function () {
            var thread_id = Tickets.threadId(this);
            var threadInput = Tickets._qs(thread_id + ' [name="thread"]');
            Tickets.comment.subscribe(threadInput);
        });
        on('change', '#tickets-subscribe', function () {
            Tickets.ticket.subscribe(this.dataset.id);
        });
        on('change', '#tickets-author-subscribe', function () {
            Tickets.author.subscribe(this.dataset.id);
        });
        on('submit', '#ticketForm', function (e) {
            e.preventDefault();
            e.stopPropagation();
            Tickets.ticket.save(this, this.querySelector('[type="submit"]'));
        });
        on('submit', '#comment-form', function (e) {
            e.preventDefault();
            e.stopPropagation();
            Tickets.comment.save(this, this.querySelector('[type="submit"]'), Tickets.threadId(this));
        });
        // Preview and submit
        on('click', '#ticketForm .preview, #ticketForm .save, #ticketForm .draft, #ticketForm .publish', function (e) {
            if (this.classList.contains('preview')) {
                Tickets.ticket.preview(this.form, this);
            } else {
                Tickets.ticket.save(this.form, this);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        // Delete
        on('click', '#ticketForm .delete, #ticketForm .undelete', function (e) {
            var confirm_text = this.getAttribute('data-confirm');
            var param = this.classList.contains('delete') ? 'delete' : 'undelete';
            if (confirm(confirm_text)) {
                Tickets.ticket.delete(this.form, this, param);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        on('click', '#comment-form .preview, #comment-form .submit', function (e) {
            var thread_id = Tickets.threadId(this);
            if (this.classList.contains('preview')) {
                Tickets.comment.preview(this.form, this, thread_id);
            } else {
                Tickets.comment.save(this.form, this, thread_id);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        // Hotkeys
        on('keydown', '#ticketForm, #comment-form', function (e) {
            if (e.key === 'Enter' || e.keyCode == 13) {
                if (e.shiftKey && (e.ctrlKey || e.metaKey)) {
                    if (this.requestSubmit) {
                        this.requestSubmit();
                    } else {
                        this.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}));
                    }
                } else if ((e.ctrlKey || e.metaKey)) {
                    var previewButton = this.querySelector('input[type="button"].preview');
                    if (previewButton) {
                        previewButton.click();
                    }
                }
            }
        });
        // Show and hide forms
        on('click', '#comment-new-link a, #comment-new-link button', function (e) {
            Tickets.forms.comment(Tickets.threadId(this));
            e.preventDefault();
            e.stopPropagation();
        });
        on('click', '.comment-reply a, .comment-reply button', function (e) {
            var commentEl = this.closest('.ticket-comment');
            var id = commentEl ? commentEl.dataset.id : null;
            if (this.classList.contains('reply')) {
                Tickets.forms.reply(id);
            } else if (this.classList.contains('edit')) {
                Tickets.forms.edit(id);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        // Votes and rating
        on('click', '.ticket-comment-rating.active > .vote', function (e) {
            var holder = this.closest('.ticket-comment');
            var id = holder ? holder.dataset.id : null;
            if (this.classList.contains('plus')) {
                Tickets.Vote.comment.vote(this, id, 1);
            } else if (this.classList.contains('minus')) {
                Tickets.Vote.comment.vote(this, id, -1);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        on('click', '.ticket-rating.active > .vote', function (e) {
            var holder = this.closest('.ticket-meta');
            var id = holder ? holder.dataset.id : null;
            if (this.classList.contains('plus')) {
                Tickets.Vote.ticket.vote(this, id, 1);
            } else if (this.classList.contains('minus')) {
                Tickets.Vote.ticket.vote(this, id, -1);
            } else {
                Tickets.Vote.ticket.vote(this, id, 0);
            }
            e.preventDefault();
            e.stopPropagation();
        });
        // Stars
        on('click', '.ticket-comment-star.active > .star', function (e) {
            var holder = this.closest('.ticket-comment');
            var id = holder ? holder.dataset.id : null;
            Tickets.Star.comment.star(this, id, 0);
            e.preventDefault();
            e.stopPropagation();
        });
        on('click', '.ticket-star.active > .star', function (e) {
            var holder = this.closest('.ticket-meta');
            var id = holder ? holder.dataset.id : null;
            Tickets.Star.ticket.star(this, id, 0);
            e.preventDefault();
            e.stopPropagation();
        });

        var initEditor = function (textarea, settings) {
            if (textarea && window.TicketsEditor) {
                TicketsEditor.init(textarea, settings || {});
            }
        };

        var initDomReady = function () {
            if (TicketsConfig.enable_editor == true) {
                initEditor(document.getElementById('ticket-editor'), TicketsConfig.editor && TicketsConfig.editor.ticket);
                Tickets._qsa('.comments-thread').forEach(function (thread) {
                    var textarea = thread.querySelector('#comment-form textarea');
                    if (textarea) {
                        initEditor(textarea, TicketsConfig.editor && TicketsConfig.editor.comment);
                    }
                });
            }

            Tickets._qsa('.comments-thread').forEach(function (thread) {
                var count = thread.querySelectorAll('.ticket-comment').length;
                Tickets._qsa('#comment-total, .ticket-comments-count', thread).forEach(function (el) {
                    el.textContent = count;
                });
            });

            if (window.location.hash === '#comments' || window.location.hash === '#first_unread') {
                var target = document.getElementById('first_unread');
                if (!target) {
                    target = document.querySelector('.ticket-comment-new');
                }
                if (!target) {
                    target = document.getElementById('comments');
                }
                if (target) {
                    Tickets.utils.goto(target.id || 'comments');
                }
            }

            var ticketForm = document.getElementById('ticketForm');
            if (ticketForm && ticketForm.classList.contains('create')) {
                Tickets.autosave.init(ticketForm);
            }

            // Auto hide new comment button
            Tickets._qsa('.comments-thread').forEach(function (thread) {
                var form = thread.querySelector('#comment-form');
                var link = thread.querySelector('#comment-new-link');
                if (!form || !link) {
                    return;
                }
                var visible = !!(form.offsetWidth || form.offsetHeight || form.getClientRects().length);
                if (visible) {
                    link.style.display = 'none';
                } else {
                    form.style.display = 'none';
                    link.style.display = '';
                }
            });
        };
        // Scripts loaded after DOMContentLoaded (defer/async/host
        // optimizers) must still initialize.
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initDomReady);
        } else {
            initDomReady();
        }

        // Link to parent comment (scoped to current thread)
        on('click', '.comments-thread .ticket-comment-up a', function (e) {
            var thread_id = Tickets.threadId(this);
            var id = this.dataset.id;
            var parent = this.dataset.parent;
            if (parent && id) {
                Tickets.utils.goto('comment-' + parent);
                var down = document.querySelector(thread_id + ' #comment-' + parent + ' .ticket-comment-down');
                if (down) {
                    down.style.display = '';
                    var downLink = down.querySelector('a');
                    if (downLink) {
                        downLink.dataset.child = id;
                    }
                }
            }
            e.preventDefault();
            e.stopPropagation();
        });

        // Link to child comment (scoped to current thread)
        on('click', '.comments-thread .ticket-comment-down a, .comments-thread .ticket-comment-down button', function (e) {
            var child = this.dataset.child;
            if (child) {
                Tickets.utils.goto('comment-' + child);
            }
            this.dataset.child = '';
            if (this.parentElement) {
                this.parentElement.style.display = 'none';
            }
            e.preventDefault();
            e.stopPropagation();
        });
    },

    ticket: {
        preview: function (form, button) {
            Tickets._trigger('tickets_before_ticket_preview', [form, button]);
            Tickets.submitForm(form, {action: 'ticket/preview'}, function () {
                if (button) button.disabled = true;
                return true;
            }, function (response) {
                Tickets._trigger('tickets_ticket_preview', [response]);
                var element = document.getElementById('ticket-preview-placeholder');
                if (element) {
                    if (response.success) {
                        element.innerHTML = response.data.preview;
                        element.style.display = '';
                        Tickets._prettyPrint();
                    } else {
                        element.innerHTML = '';
                        element.style.display = 'none';
                        Tickets.Message.error(response.message);
                    }
                }
                if (button) button.disabled = false;
            });
        },

        delete: function (form, button, action) {
            Tickets.submitForm(form, {action: 'ticket/' + action}, function () {
                if (button) button.disabled = true;
                return true;
            }, function (response) {
                Tickets._trigger('tickets_ticket_' + action, [response]);
                if (response.success) {
                    if (response.message) {
                        Tickets.Message.success(response.message);
                    }
                    if (response.data.redirect) {
                        document.location.href = response.data.redirect;
                    }
                } else {
                    Tickets.Message.error(response.message);
                }
                if (button) button.disabled = false;
            });
        },

        save: function (form, button) {
            Tickets._trigger('tickets_before_ticket_save', [form, button]);
            var action = 'ticket/';
            switch (button ? button.name : '') {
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

            var setButtonsDisabled = function (disabled) {
                Tickets._qsa('input[type="submit"], input[type="button"]', form).forEach(function (input) {
                    input.disabled = disabled;
                });
            };

            Tickets.submitForm(form, {action: action}, function () {
                setButtonsDisabled(true);
                Tickets._qsa('.error', form).forEach(function (el) {
                    el.textContent = '';
                });
                return true;
            }, function (response) {
                Tickets._trigger('tickets_ticket_save', [response]);
                var createForm = document.getElementById('ticketForm');
                if (createForm && createForm.classList.contains('create')) {
                    Tickets.autosave.release(createForm);
                }

                if (response.success) {
                    if (response.message) {
                        Tickets.Message.success(response.message);
                    }
                    if (action == 'ticket/save') {
                        setButtonsDisabled(false);
                        if (response.data && response.data['content']) {
                            var editor = document.getElementById('ticket-editor');
                            if (editor) {
                                editor.value = response.data['content'];
                            }
                        }
                        Tickets._qsa('#ticket-files-list .deleted').forEach(function (el) {
                            el.remove();
                        });
                    } else if (response.data && response.data.redirect) {
                        document.location.href = response.data.redirect;
                    }
                } else {
                    setButtonsDisabled(false);
                    Tickets.Message.error(response.message);
                    if (response.data) {
                        for (var i in response.data) {
                            if (!Object.prototype.hasOwnProperty.call(response.data, i)) {
                                continue;
                            }
                            var field = response.data[i];
                            var input = form.querySelector('[name="' + field.field + '"]');
                            var elem = input ? input.parentElement.querySelector('.error') : null;
                            if (!elem) {
                                elem = document.getElementById(field.field + '-error');
                            }
                            if (elem) {
                                elem.textContent = field.message;
                            }
                        }
                    }
                }
            });
        },

        subscribe: function (section) {
            if (section) {
                Tickets.post({action: 'section/subscribe', section: section}, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    } else {
                        Tickets.Message.error(response.message);
                    }
                });
            }
        }
    },

    comment: {
        preview: function (form, button, thread_id) {
            thread_id = thread_id || Tickets.threadId(form) || '';
            Tickets._trigger('tickets_before_comment_preview', [form, button]);
            Tickets.submitForm(form, {action: 'comment/preview'}, function () {
                if (button) button.disabled = true;
                return true;
            }, function (response) {
                Tickets._trigger('tickets_comment_preview', [response]);
                if (button) button.disabled = false;
                var placeholder = document.querySelector(thread_id + ' #comment-preview-placeholder');
                if (response.success) {
                    if (placeholder) {
                        placeholder.innerHTML = response.data.preview;
                        placeholder.style.display = '';
                    }
                    Tickets._prettyPrint();
                } else {
                    Tickets.Message.error(response.message);
                }
            });
            return false;
        },

        save: function (form, button, thread_id) {
            thread_id = thread_id || Tickets.threadId(form) || '';
            Tickets._trigger('tickets_before_comment_save', [form, button]);
            Tickets.submitForm(form, {action: 'comment/save'}, function () {
                clearInterval(window.timer);
                Tickets._qsa('.error', form).forEach(function (el) {
                    el.textContent = '';
                });
                if (button) button.disabled = true;
                return true;
            }, function (response) {
                if (button) button.disabled = false;
                Tickets._trigger('tickets_comment_save', [response]);
                if (response.success) {
                    Tickets.forms.comment(thread_id, false);
                    var placeholder = document.querySelector(thread_id + ' #comment-preview-placeholder');
                    if (placeholder) {
                        placeholder.innerHTML = '';
                        placeholder.style.display = 'none';
                    }
                    var editor = form.querySelector('#comment-editor');
                    if (editor) {
                        editor.value = '';
                    }
                    Tickets._qsa(thread_id + ' .ticket-comment .comment-reply a, ' + thread_id + ' .ticket-comment .comment-reply button').forEach(function (link) {
                        link.style.display = '';
                    });

                    // autoPublish = 0
                    if (response.data && !response.data.length && !response.data.comment && response.message) {
                        Tickets.Message.info(response.message);
                    } else if (response.data && response.data.comment) {
                        Tickets.comment.insert(thread_id, response.data.comment);
                        var holder = document.createElement('div');
                        holder.innerHTML = response.data.comment;
                        var inserted = holder.querySelector('[id]');
                        Tickets.utils.goto(inserted ? inserted.id : '');
                    }

                    Tickets.comment.getlist(thread_id);
                    Tickets._prettyPrint();
                } else {
                    Tickets.Message.error(response.message);
                    if (response.data) {
                        var errors = [];
                        for (var i in response.data) {
                            if (!Object.prototype.hasOwnProperty.call(response.data, i)) {
                                continue;
                            }
                            var field = response.data[i];
                            var input = form.querySelector('[name="' + field.field + '"]');
                            var elem = input ? input.parentElement.querySelector('.error') : null;
                            if (!elem) {
                                elem = document.getElementById(field.field + '-error');
                            }
                            if (elem) {
                                elem.textContent = field.message;
                            } else if (field.field && field.message) {
                                errors.push(field.field + ': ' + field.message);
                            }
                        }
                        if (errors.length) {
                            Tickets.Message.error(errors.join('<br/>'));
                        }
                    }
                }
                if (response.data && response.data.captcha) {
                    var captchaInput = form.querySelector('input[name="captcha"]');
                    var captchaLabel = document.querySelector(thread_id + ' #comment-captcha');
                    if (captchaInput) {
                        captchaInput.value = '';
                        captchaInput.focus();
                    }
                    if (captchaLabel) {
                        captchaLabel.textContent = response.data.captcha;
                    }
                }
            });
            return false;
        },

        getlist: function (thread_id) {
            thread_id = thread_id || '';
            var form = document.querySelector(thread_id + ' #comment-form');
            var thread = form ? form.querySelector('[name="thread"]') : null;
            if (!thread) {
                return false;
            }
            Tickets.tpanel.start(thread_id);
            var fetchBatch = function () {
                Tickets.post({action: 'comment/getlist', thread: thread.value}, function (response) {
                    var comments = (response.data && response.data.comments) || {};
                    for (var k in comments) {
                        if (Object.prototype.hasOwnProperty.call(comments, k)) {
                            Tickets.comment.insert(thread_id, comments[k], true);
                        }
                    }
                    var root = Tickets.tpanel.root(thread_id);
                    var count = root.querySelectorAll('.ticket-comment').length;
                    Tickets._qsa('#comment-total, .ticket-comments-count', root).forEach(function (el) {
                        el.textContent = count;
                    });

                    // Server bounds each fetch (has_more): keep polling
                    // until the unseen backlog is drained (#255).
                    if (response.data && response.data.has_more && Object.keys(comments).length > 0) {
                        fetchBatch();
                        return;
                    }
                    Tickets.tpanel.stop(thread_id);
                });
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
            var scope = thread_id ? document.querySelector(thread_id) : document;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = String(data).trim();
            var comment = wrapper.firstElementChild;
            if (!comment) {
                return;
            }
            var parent = comment.getAttribute('data-parent');
            var id = comment.getAttribute('id');
            var exists = id ? document.getElementById(id) : null;
            var children = '';

            if (exists) {
                var np = exists.dataset.newparent;
                if (np) {
                    comment.setAttribute('data-newparent', np);
                }
                if (remove) {
                    var list = exists.querySelector('.comments-list');
                    children = list ? list.innerHTML : '';
                    exists.remove();
                } else {
                    exists.outerHTML = comment.outerHTML;
                    return;
                }
            }

            var commentsRoot = scope.querySelector('#comments');
            if (!commentsRoot) {
                return;
            }
            if (!TicketsConfig.thread_tree) {
                if (TicketsConfig.formBefore) {
                    commentsRoot.insertBefore(comment, commentsRoot.firstChild);
                } else {
                    commentsRoot.appendChild(comment);
                }
            } else if (parent == 0 && TicketsConfig.formBefore) {
                commentsRoot.insertBefore(comment, commentsRoot.firstChild);
            } else if (parent == 0) {
                commentsRoot.appendChild(comment);
            } else {
                var pcomm = scope.querySelector('#comment-' + parent);
                if (!pcomm) {
                    commentsRoot.appendChild(comment);
                } else {
                    if (pcomm.dataset.parent != pcomm.dataset.newparent) {
                        parent = pcomm.dataset.newparent;
                        comment.setAttribute('data-newparent', parent);
                    } else if (TicketsConfig.thread_depth) {
                        var level = 0;
                        var ancestor = pcomm.parentElement;
                        while (ancestor) {
                            if (ancestor.classList && ancestor.classList.contains('ticket-comment')) {
                                level++;
                            }
                            ancestor = ancestor.parentElement;
                        }
                        if (level > 0 && level >= (TicketsConfig.thread_depth - 1)) {
                            parent = pcomm.dataset.parent;
                            comment.setAttribute('data-newparent', parent);
                        }
                    }
                    var targetList = scope.querySelector('#comment-' + parent + ' > .comments-list')
                        || scope.querySelector('#comment-' + parent + ' > div > .comments-list');
                    if (targetList) {
                        targetList.appendChild(comment);
                    } else {
                        commentsRoot.appendChild(comment);
                    }
                }
            }

            if (children) {
                var inserted = document.getElementById(id);
                var insertedList = inserted ? inserted.querySelector('.comments-list') : null;
                if (insertedList) {
                    insertedList.innerHTML = children;
                }
            }
        },

        subscribe: function (thread) {
            if (thread) {
                Tickets.post({action: 'comment/subscribe', thread: thread.value}, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    } else {
                        Tickets.Message.error(response.message);
                    }
                });
            }
        }
    },

    author: {
        subscribe: function (author) {
            if (author) {
                Tickets.post({action: 'author/subscribe', author: author}, function (response) {
                    if (response.success) {
                        Tickets.Message.success(response.message);
                    } else {
                        Tickets.Message.error(response.message);
                    }
                });
            }
        }
    },

    forms: {
        reply: function (comment_id) {
            var thread_id = Tickets.threadId('#comment-' + comment_id);
            var newLink = document.querySelector(thread_id + ' #comment-new-link');
            if (newLink) {
                newLink.style.display = '';
            }

            clearInterval(window.timer);
            var form = document.querySelector(thread_id + ' #comment-form');
            if (!form) {
                return false;
            }
            var time = form.querySelector('.time');
            if (time) {
                time.textContent = '';
            }
            Tickets._qsa(thread_id + ' .ticket-comment .comment-reply a, ' + thread_id + ' .ticket-comment .comment-reply button').forEach(function (link) {
                link.style.display = '';
            });

            var placeholder = document.querySelector(thread_id + ' #comment-preview-placeholder');
            if (placeholder) {
                placeholder.style.display = 'none';
            }
            var replyParentInput = form.querySelector('input[name="parent"]');
            var replyIdInput = form.querySelector('input[name="id"]');
            if (replyParentInput) replyParentInput.value = comment_id;
            if (replyIdInput) replyIdInput.value = 0;
            if (!TicketsConfig.thread_tree && !TicketsConfig.enable_editor) {
                var bodyEl = document.querySelector(thread_id + ' #comment-' + comment_id + ' .ticket-comment-body');
                var parentText = bodyEl ? bodyEl.textContent.trim() : '';
                if (parentText) {
                    var encoder = document.createElement('div');
                    encoder.textContent = parentText;
                    var quote = '<blockquote>' + encoder.innerHTML + '</blockquote>\n\n';
                    var editor = form.querySelector('textarea[name="text"]');
                    editor.value = quote + editor.value;
                }
            }
            if (typeof Tickets.StartPlupload != 'undefined') {
                Tickets._qsa(thread_id + ' #ticket-files-list .ticket-file').forEach(function (el) {
                    el.remove();
                });
                if (Tickets.Uploader && Tickets.Uploader.destroy) {
                    Tickets.Uploader.destroy();
                }
                Tickets.StartPlupload();
            }

            var reply = document.querySelector(thread_id + ' #comment-' + comment_id + ' .comment-reply');
            if (reply && form.parentNode) {
                form.parentNode.insertBefore(form, reply.nextSibling);
            }
            form.style.display = '';
            if (reply) {
                Tickets._qsa('a, button', reply).forEach(function (link) {
                    link.style.display = 'none';
                });
            }
            var ancestor = reply ? reply.parentElement : null;
            while (ancestor) {
                if (ancestor.classList && ancestor.classList.contains('ticket-comment')) {
                    ancestor.classList.remove('ticket-comment-new');
                }
                ancestor = ancestor.parentElement;
            }

            var commentEditor = form.querySelector('#comment-editor');
            if (commentEditor) {
                commentEditor.value = '';
                commentEditor.focus();
            }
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

            var newLink = document.querySelector(thread_id + ' #comment-new-link');
            if (newLink) {
                newLink.style.display = 'none';
            }

            var form = document.querySelector(thread_id + ' #comment-form');
            if (!form) {
                return false;
            }
            var time = form.querySelector('.time');
            if (time) {
                time.textContent = '';
            }
            Tickets._qsa(thread_id + ' .ticket-comment .comment-reply a, ' + thread_id + ' .ticket-comment .comment-reply button').forEach(function (link) {
                link.style.display = '';
            });

            var placeholder = document.querySelector(thread_id + ' #comment-preview-placeholder');
            if (placeholder) {
                placeholder.style.display = 'none';
            }
            var parentInput = form.querySelector('input[name="parent"]');
            var idInput = form.querySelector('input[name="id"]');
            if (parentInput) parentInput.value = 0;
            if (idInput) idInput.value = 0;
            if (typeof Tickets.StartPlupload != 'undefined') {
                Tickets._qsa(thread_id + ' #ticket-files-list .ticket-file').forEach(function (el) {
                    el.remove();
                });
                if (Tickets.Uploader && Tickets.Uploader.destroy) {
                    Tickets.Uploader.destroy();
                }
                Tickets.StartPlupload();
            }
            var formPlaceholder = document.querySelector(thread_id + ' #comment-form-placeholder');
            if (formPlaceholder && formPlaceholder.parentNode) {
                formPlaceholder.parentNode.insertBefore(form, formPlaceholder.nextSibling);
            }
            form.style.display = '';

            var commentEditor = form.querySelector('#comment-editor');
            if (commentEditor) {
                commentEditor.value = '';
                if (focus) {
                    commentEditor.focus();
                }
            }
            return false;
        },

        edit: function (comment_id) {
            var thread_id = Tickets.threadId('#comment-' + comment_id);
            var newLink = document.querySelector(thread_id + ' #comment-new-link');
            if (newLink) {
                newLink.style.display = '';
            }

            var threadInput = document.querySelector(thread_id + ' #comment-form [name="thread"]');
            var formKeyInput = document.querySelector(thread_id + ' #comment-form [name="form_key"]');
            var thread = threadInput ? threadInput.value : '';
            var form_key = formKeyInput ? formKeyInput.value : '';
            Tickets.post({action: 'comment/get', id: comment_id, thread: thread, form_key: form_key}, function (response) {
                if (!response.success) {
                    Tickets.Message.error(response.message);
                } else {
                    clearInterval(window.timer);
                    Tickets._qsa(thread_id + ' .ticket-comment .comment-reply a, ' + thread_id + ' .ticket-comment .comment-reply button').forEach(function (link) {
                        link.style.display = '';
                    });
                    var form = document.querySelector(thread_id + ' #comment-form');
                    if (!form) {
                        return;
                    }
                    var placeholder = document.querySelector(thread_id + ' #comment-preview-placeholder');
                    if (placeholder) {
                        placeholder.style.display = 'none';
                    }
                    var editParentInput = form.querySelector('input[name="parent"]');
                    var editIdInput = form.querySelector('input[name="id"]');
                    if (editParentInput) editParentInput.value = 0;
                    if (editIdInput) editIdInput.value = comment_id;
                    if (typeof Tickets.StartPlupload != 'undefined') {
                        var filesBox = document.querySelector(thread_id + ' .comment-form-files');
                        if (filesBox && response.data.files) {
                            filesBox.innerHTML = response.data.files;
                        }
                        if (Tickets.Uploader && Tickets.Uploader.destroy) {
                            Tickets.Uploader.destroy();
                        }
                        Tickets.StartPlupload(comment_id);
                    }

                    var reply = document.querySelector(thread_id + ' #comment-' + comment_id + ' .comment-reply');
                    var timeLeft = form.querySelector('.time');

                    if (timeLeft) {
                        timeLeft.textContent = '';
                    }
                    if (reply && reply.parentNode) {
                        reply.parentNode.insertBefore(form, reply.nextSibling);
                    }
                    form.style.display = '';
                    if (reply) {
                        Tickets._qsa('a, button', reply).forEach(function (link) {
                            link.style.display = 'none';
                        });
                    }

                    var commentEditor = form.querySelector('#comment-editor');
                    if (commentEditor) {
                        commentEditor.value = response.data.raw || '';
                        commentEditor.focus();
                    }
                    var nameInput = form.querySelector('[name="name"]');
                    if (response.data.name && nameInput) {
                        nameInput.value = response.data.name;
                    }
                    var emailInput = form.querySelector('[name="email"]');
                    if (response.data.email && emailInput) {
                        emailInput.value = response.data.email;
                    }

                    var time = response.data.time;
                    window.timer = setInterval(function () {
                        if (time > 0) {
                            time -= 1;
                            if (timeLeft) {
                                timeLeft.textContent = Tickets.utils.timer(time);
                            }
                        } else {
                            clearInterval(window.timer);
                            if (timeLeft) {
                                timeLeft.textContent = '';
                            }
                        }
                    }, 1000);
                }
            });

            return false;
        }
    },

    utils: {
        timer: function (diff) {
            var days = Math.floor(diff / (60 * 60 * 24));
            var hours = Math.floor(diff / (60 * 60));
            var mins = Math.floor(diff / (60));
            var secs = Math.floor(diff);

            var hh = hours - days * 24;
            var mm = mins - hours * 60;
            var ss = secs - mins * 60;

            var result = [];

            if (hh > 0) {
                result.push(hh ? this.addzero(hh) : '00');
            }
            result.push(mm ? this.addzero(mm) : '00');
            result.push(ss ? this.addzero(ss) : '00');

            return result.join(':');
        },

        addzero: function (n) {
            return (n < 10) ? '0' + n : n;
        },

        goto: function (id) {
            var el = id ? document.getElementById(id) : null;
            if (el) {
                el.scrollIntoView({behavior: 'smooth', block: 'start'});
            }
        }
    }
};


Tickets.Message = {
    _container: null,
    _ensure: function () {
        if (!this._container) {
            var container = document.createElement('div');
            container.id = 'tickets-messages';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('role', 'status');
            document.body.appendChild(container);
            this._container = container;
        }
        return this._container;
    },
    _show: function (message, theme) {
        if (!message) {
            return;
        }
        var box = this._ensure();
        var el = document.createElement('div');
        el.className = 'tickets-message ' + theme;
        // Server messages may legitimately contain <br/> (field error
        // lists are joined with it); same trust level as jGrowl had.
        el.innerHTML = message;
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'tickets-message-close';
        close.textContent = '×';
        close.setAttribute('aria-label', TicketsConfig.close_all_message || 'Close');
        close.addEventListener('click', function () {
            el.remove();
            Tickets.Message._syncCloser();
        });
        el.appendChild(close);
        box.appendChild(el);
        setTimeout(function () {
            if (el.parentNode) {
                el.remove();
            }
            Tickets.Message._syncCloser();
        }, 6000);
        this._syncCloser();
    },
    _syncCloser: function () {
        if (!this._container) {
            return;
        }
        var closer = this._container.querySelector('.tickets-messages-close-all');
        var toasts = this._container.querySelectorAll('.tickets-message').length;
        if (toasts > 1 && !closer) {
            closer = document.createElement('button');
            closer.type = 'button';
            closer.className = 'tickets-messages-close-all';
            closer.textContent = TicketsConfig.close_all_message || 'Close all';
            var self = this;
            closer.addEventListener('click', function () {
                self.close();
            });
            this._container.appendChild(closer);
        } else if (toasts <= 1 && closer) {
            closer.remove();
        }
    },
    success: function (message) {
        this._show(message, 'tickets-message-success');
    },
    error: function (message) {
        this._show(message, 'tickets-message-error');
    },
    info: function (message) {
        this._show(message, 'tickets-message-info');
    },
    close: function () {
        if (this._container) {
            this._container.innerHTML = '';
        }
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
            var parent = link.parentElement;
            var options = this.options;
            var rating = parent.querySelector('.' + options.rating);
            if (parent.classList.contains(options.inactive)) {
                return false;
            }

            Tickets.post({action: 'comment/vote', id: id, value: value}, function (response) {
                if (response.success) {
                    link.classList.add(options.voted);
                    parent.classList.remove(options.active);
                    parent.classList.add(options.inactive);
                    if (rating) {
                        rating.textContent = response.data.rating;
                        rating.setAttribute('title', response.data.title);
                        rating.classList.remove(options.positive, options.negative);
                        if (response.data.status == 1) {
                            rating.classList.add(options.positive);
                        } else if (response.data.status == -1) {
                            rating.classList.add(options.negative);
                        }
                    }
                } else {
                    Tickets.Message.error(response.message);
                }
            });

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
            var parent = link.parentElement;
            var options = this.options;
            var rating = parent.querySelector('.' + options.rating);
            if (parent.classList.contains(options.inactive)) {
                return false;
            }

            Tickets.post({action: 'ticket/vote', id: id, value: value}, function (response) {
                if (response.success) {
                    link.classList.add(options.voted);
                    parent.classList.remove(options.active);
                    parent.classList.add(options.inactive);
                    if (rating) {
                        rating.textContent = response.data.rating;
                        rating.setAttribute('title', response.data.title);
                        rating.classList.remove(options.vote);
                        rating.classList.remove(options.positive, options.negative);
                        if (response.data.status == 1) {
                            rating.classList.add(options.positive);
                        } else if (response.data.status == -1) {
                            rating.classList.add(options.negative);
                        }
                    }
                } else {
                    Tickets.Message.error(response.message);
                }
            });

            return true;
        }
    }
};


Tickets.Star = {
    comment: {
        options: {
            stared: 'stared',
            unstared: 'unstared'
        },
        star: function (link, id, value) {
            var options = this.options;

            Tickets.post({action: 'comment/star', id: id}, function (response) {
                if (response.success) {
                    link.classList.toggle(options.stared);
                    link.classList.toggle(options.unstared);
                } else {
                    Tickets.Message.error(response.message);
                }
            });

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
            var options = this.options;
            var count = link.parentElement.querySelector('.' + this.options.count);

            Tickets.post({action: 'ticket/star', id: id}, function (response) {
                if (response.success) {
                    link.classList.toggle(options.stared);
                    link.classList.toggle(options.unstared);
                    if (count) {
                        count.textContent = response.data.stars;
                    }
                } else {
                    Tickets.Message.error(response.message);
                }
            });

            return true;
        }
    }
};



Tickets.threadId = function (el) {
    var holder = el && el.closest ? el.closest('.comments-thread') : null;
    var id = holder ? holder.id : '';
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
        return thread_id ? document.querySelector(thread_id) : document.querySelector('.comments-thread');
    },

    _roots: function (thread_id) {
        if (thread_id) {
            var root = document.querySelector(thread_id);
            return root ? [root] : [];
        }
        return Tickets._qsa('.comments-thread');
    },

    initialize: function () {
        if (TicketsConfig.tpanel) {
            Tickets._qsa(this.wrapper).forEach(function (el) {
                el.style.display = '';
            });
            this.stop('');
        }

        document.addEventListener('click', function (event) {
            var refreshEl = event.target.closest ? event.target.closest('.comments-thread ' + Tickets.tpanel.refresh) : null;
            if (!refreshEl) {
                return;
            }
            var thread_id = Tickets.threadId(refreshEl);
            Tickets._qsa('.' + Tickets.tpanel.class_new, Tickets.tpanel.root(thread_id)).forEach(function (el) {
                el.classList.remove(Tickets.tpanel.class_new);
            });
            Tickets.comment.getlist(thread_id);
        });

        document.addEventListener('click', function (event) {
            var newEl = event.target.closest ? event.target.closest('.comments-thread ' + Tickets.tpanel.new_comments) : null;
            if (!newEl) {
                return;
            }
            var thread_id = Tickets.threadId(newEl);
            var elem = Tickets.tpanel.root(thread_id).querySelector('.' + Tickets.tpanel.class_new);
            if (!elem) {
                return;
            }
            elem.scrollIntoView({behavior: 'smooth', block: 'start'});
            setTimeout(function () {
                elem.classList.remove(Tickets.tpanel.class_new);
            }, 1000);

            var count = parseInt(newEl.textContent, 10);
            if (count > 1) {
                newEl.textContent = count - 1;
            } else {
                newEl.textContent = '';
                newEl.style.display = 'none';
            }
        });
    },

    start: function (thread_id) {
        thread_id = thread_id || '';
        this._roots(thread_id).forEach(function (root) {
            var refresh = root.querySelector(Tickets.tpanel.refresh);
            if (refresh) {
                refresh.classList.add('loading');
            }
        });
    },

    stop: function (thread_id) {
        thread_id = thread_id || '';
        var self = this;
        this._roots(thread_id).forEach(function (root) {
            var count = root.querySelectorAll('.' + self.class_new).length;
            var badge = root.querySelector(self.new_comments);
            if (badge) {
                if (count > 0) {
                    badge.textContent = count;
                    badge.style.display = '';
                } else {
                    badge.style.display = 'none';
                }
            }
            var refresh = root.querySelector(self.refresh);
            if (refresh) {
                refresh.classList.remove('loading');
            }
        });
    }

};
if (typeof TicketsConfig != 'undefined') {
    Tickets.initialize();
    Tickets.tpanel.initialize();
}
