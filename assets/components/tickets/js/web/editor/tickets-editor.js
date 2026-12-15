/**
 * Vanilla textarea toolbar editor replacing jquery.markitup.js (#259).
 *
 * Interprets the existing `tickets.editor_config.ticket` /
 * `tickets.editor_config.comment` settings format unchanged:
 * markupSet entries with openWith/closeWith, multiline lists,
 * openBlockWith/closeBlockWith, replaceWith, placeHolder, keyboard
 * shortcuts (`key`) and prompt tokens `[![label:!:default]!]`
 * (shown as an inline popover instead of window.prompt()).
 * Alt-key variants `((a|!|b))` resolve to the first branch.
 * `dropMenu` submenus are not supported (no shipped config uses them).
 */
(function (window, document) {
    'use strict';

    var PROMPT_RE = /\[!\[([\s\S]*?)\]!\]/g;

    function collectPrompts(parts) {
        var prompts = [];
        var seen = {};
        parts.forEach(function (part) {
            if (!part) {
                return;
            }
            var match;
            PROMPT_RE.lastIndex = 0;
            while ((match = PROMPT_RE.exec(part)) !== null) {
                if (!seen[match[0]]) {
                    seen[match[0]] = true;
                    var split = match[1].split(':!:');
                    prompts.push({
                        token: match[0],
                        label: split[0],
                        value: split.length > 1 ? split[1] : ''
                    });
                }
            }
        });
        return prompts;
    }

    function resolvePart(value, editor) {
        if (typeof value === 'function') {
            try {
                value = value({textarea: editor.textarea});
            } catch (e) {
                if (window.console && console.warn) {
                    console.warn('[TicketsEditor] markup callback failed, using empty string.', e);
                }
                return '';
            }
        }
        return value == null ? '' : String(value);
    }

    function substitutePrompts(value, answers, altKey) {
        if (!value) {
            return '';
        }
        return String(value)
            .replace(/\(\!\(([\s\S]*?)\)\!\)/g, function (x, a) {
                var branches = a.split('|!|');
                if (altKey) {
                    return branches.length > 1 ? branches[1] : branches[0];
                }
                return branches.length > 1 ? branches[0] : '';
            })
            .replace(PROMPT_RE, function (token) {
                return Object.prototype.hasOwnProperty.call(answers, token) ? answers[token] : '';
            });
    }

    function insertAtCaret(textarea, text) {
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(end);
        textarea.focus();
        var caret = start + text.length;
        textarea.selectionStart = caret;
        textarea.selectionEnd = caret;
    }

    function showPrompt(editor, prompts, index, answers, onDone) {
        var current = prompts[index];
        var popover = editor.popover;
        popover.querySelector('.tickets-editor-prompt-label').textContent = current.label;
        var input = popover.querySelector('.tickets-editor-prompt-input');
        input.value = current.value;
        popover.hidden = false;
        var okButton = popover.querySelector('.tickets-editor-prompt-ok');
        input.focus();
        input.select();

        var finish = function (confirmed) {
            popover.hidden = true;
            okButton.removeEventListener('click', onOk);
            cancelButton.removeEventListener('click', onCancel);
            input.removeEventListener('keydown', onKeydown);
            if (!confirmed) {
                editor.textarea.focus();
                return;
            }
            answers[current.token] = input.value;
            if (index + 1 < prompts.length) {
                showPrompt(editor, prompts, index + 1, answers, onDone);
            } else {
                onDone(answers);
            }
        };
        var onOk = function () {
            finish(true);
        };
        var onCancel = function () {
            finish(false);
        };
        var cancelButton = popover.querySelector('.tickets-editor-prompt-cancel');
        var onKeydown = function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                finish(true);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                finish(false);
            }
        };
        okButton.addEventListener('click', onOk);
        cancelButton.addEventListener('click', onCancel);
        input.addEventListener('keydown', onKeydown);
    }

    function applyButton(editor, button) {
        var textarea = editor.textarea;
        var rawParts = [button.openWith, button.closeWith, button.replaceWith, button.placeHolder,
            button.openBlockWith, button.closeBlockWith];
        var prompts = collectPrompts(rawParts);

        var altKey = !!editor.altKey;
        var run = function (answers) {
            var openWith = substitutePrompts(resolvePart(button.openWith, editor), answers, altKey);
            var closeWith = substitutePrompts(resolvePart(button.closeWith, editor), answers, altKey);
            var replaceWith = substitutePrompts(resolvePart(button.replaceWith, editor), answers, altKey);
            var placeHolder = substitutePrompts(resolvePart(button.placeHolder, editor), answers, altKey);
            var openBlockWith = substitutePrompts(resolvePart(button.openBlockWith, editor), answers, altKey);
            var closeBlockWith = substitutePrompts(resolvePart(button.closeBlockWith, editor), answers, altKey);

            var start = textarea.selectionStart || 0;
            var end = textarea.selectionEnd || 0;
            var selection = textarea.value.substring(start, end);

            var block;
            var innerStart = 0;
            var innerLength = 0;
            if (replaceWith !== '') {
                block = openWith + replaceWith + closeWith;
                innerStart = openWith.length;
                innerLength = replaceWith.length;
            } else if (selection === '' && placeHolder !== '') {
                block = openWith + placeHolder + closeWith;
                innerStart = openWith.length;
                innerLength = placeHolder.length;
            } else {
                var lines = button.multiline === true ? selection.split(/\r?\n/) : [selection];
                var blocks = lines.map(function (line) {
                    var trailing = line.match(/ *$/);
                    if (trailing) {
                        return openWith + line.replace(/ *$/g, '') + closeWith + trailing[0];
                    }
                    return openWith + line + closeWith;
                });
                block = blocks.join('\n');
                innerStart = openWith.length;
                innerLength = block.length - openWith.length - closeWith.length;
            }
            block = openBlockWith + block + closeBlockWith;

            textarea.value = textarea.value.substring(0, start) + block + textarea.value.substring(end);
            textarea.focus();
            if (selection === '' && replaceWith === '') {
                var selectionStart = start + openBlockWith.length + innerStart;
                textarea.selectionStart = selectionStart;
                textarea.selectionEnd = selectionStart + Math.max(innerLength, 0);
            } else {
                var caret = start + block.length;
                textarea.selectionStart = caret;
                textarea.selectionEnd = caret;
            }
        };

        if (prompts.length) {
            showPrompt(editor, prompts, 0, {}, run);
        } else {
            run({});
        }
    }

    function init(textarea, settings) {
        if (!textarea || textarea._ticketsEditor) {
            return null;
        }
        settings = settings || {};

        var wrapper = document.createElement('div');
        wrapper.className = 'markItUp';
        var header = document.createElement('div');
        header.className = 'markItUpHeader';
        header.setAttribute('role', 'toolbar');
        header.setAttribute('aria-label', (window.TicketsConfig && TicketsConfig.editorLabels && TicketsConfig.editorLabels.toolbar) || 'Форматирование текста');
        var list = document.createElement('ul');
        header.appendChild(list);
        wrapper.appendChild(header);

        var footer = document.createElement('div');
        footer.className = 'markItUpFooter';

        var parent = textarea.parentNode;
        parent.insertBefore(wrapper, textarea);
        wrapper.appendChild(textarea);
        wrapper.appendChild(footer);

        var labels = (window.TicketsConfig && TicketsConfig.editorLabels) || {};
        var popover = document.createElement('div');
        popover.className = 'tickets-editor-prompt';
        popover.hidden = true;
        var promptInputId = 'tickets-editor-prompt-input-' + Math.floor(Math.random() * 1e9);
        popover.innerHTML = '<label class="tickets-editor-prompt-label" for="' + promptInputId + '"></label> ' +
            '<input type="text" id="' + promptInputId + '" class="tickets-editor-prompt-input"> ' +
            '<button type="button" class="tickets-editor-prompt-ok">' + (labels.ok || 'OK') + '</button> ' +
            '<button type="button" class="tickets-editor-prompt-cancel">' + (labels.cancel || 'Отмена') + '</button>';
        wrapper.appendChild(popover);

        var editor = {
            textarea: textarea,
            settings: settings,
            popover: popover
        };

        var buttons = settings.markupSet || [];
        var shortcutButtons = [];
        buttons.forEach(function (button) {
            var item = document.createElement('li');
            if (button.separator) {
                item.className = 'markItUpSeparator';
                var sep = document.createElement('span');
                sep.innerHTML = '<em>|</em>';
                item.appendChild(sep);
                list.appendChild(item);
                return;
            }
            item.className = 'markItUpButton' + (button.className ? ' ' + button.className : '');
            var btn = document.createElement('button');
            btn.type = 'button';
            var label = button.name || '';
            btn.title = label;
            btn.setAttribute('aria-label', label);
            if (button.key) {
                btn.setAttribute('aria-keyshortcuts', 'Control+' + button.key);
                shortcutButtons.push(button);
                btn.dataset.shortcut = button.key;
                btn.dataset.buttonIndex = String(shortcutButtons.length - 1);
            }
            btn.addEventListener('click', function (event) {
                event.preventDefault();
                editor.altKey = !!event.altKey;
                applyButton(editor, button);
            });
            if (button.dropMenu && window.console && console.warn) {
                console.warn('[TicketsEditor] dropMenu buttons are not supported and render as plain buttons: ' + (button.name || ''));
            }
            item.appendChild(btn);
            list.appendChild(item);
        });

        textarea.addEventListener('keydown', function (event) {
            editor.altKey = !!event.altKey;
            if (event.key === 'Tab' && settings.onTab && settings.onTab.keepDefault === false) {
                event.preventDefault();
                insertAtCaret(textarea, settings.onTab.replaceWith || '\t');
                return;
            }
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key && event.key.length === 1) {
                for (var i = 0; i < shortcutButtons.length; i++) {
                    if (String(shortcutButtons[i].key).toLowerCase() === event.key.toLowerCase()) {
                        event.preventDefault();
                        applyButton(editor, shortcutButtons[i]);
                        return;
                    }
                }
            }
        });

        textarea.addEventListener('keyup', function (event) {
            editor.altKey = !!event.altKey;
        });
        textarea.addEventListener('blur', function () {
            editor.altKey = false;
        });

        textarea._ticketsEditor = editor;
        return editor;
    }

    function insert(textarea, text) {
        if (!textarea) {
            return false;
        }
        insertAtCaret(textarea, text);
        return true;
    }

    window.TicketsEditor = {
        init: init,
        insert: insert,
        insertAtCaret: insertAtCaret
    };
})(window, document);
