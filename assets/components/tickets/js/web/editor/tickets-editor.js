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

    const PROMPT_RE = /\[!\[([\s\S]*?)\]!\]/g;

    /**
     * Collects unique [![label:!:default]!] prompt tokens from
     * markup parts, in order of first appearance.
     * @param {Array} parts - raw markup part values
     * @returns {Array<{token: string, label: string, value: string}>}
     */
    function collectPrompts(parts) {
        const prompts = [];
        const seen = {};
        parts.forEach(function (part) {
            if (!part) {
                return;
            }
            let match;
            PROMPT_RE.lastIndex = 0;
            while ((match = PROMPT_RE.exec(part)) !== null) {
                if (!seen[match[0]]) {
                    seen[match[0]] = true;
                    const split = match[1].split(':!:');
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

    /**
     * Resolves a markup part: function values are invoked with a
     * {textarea} hash, everything else is stringified.
     * @param {*} value - raw part (string|Function|null)
     * @param {Object} editor - editor instance
     * @returns {string}
     */
    function resolvePart(value, editor) {
        if (typeof value === 'function') {
            try {
                value = value({textarea: editor.textarea});
            } catch (error) {
                if (window.console && console.warn) {
                    console.warn('[TicketsEditor] markup callback failed, using empty string.', error);
                }
                return '';
            }
        }
        return value == null ? '' : String(value);
    }

    /**
     * Substitutes prompt answers and ((a|!|b)) Alt variants
     * (markItUp magic markups) in a markup part.
     * @param {*} value
     * @param {Object} answers - token -> entered value map
     * @param {boolean} altKey - whether Alt was held for this action
     * @returns {string}
     */
    function substitutePrompts(value, answers, altKey) {
        if (!value) {
            return '';
        }
        return String(value)
            .replace(/\(\!\(([\s\S]*?)\)\!\)/g, function (x, a) {
                const branches = a.split('|!|');
                if (altKey) {
                    return branches.length > 1 ? branches[1] : branches[0];
                }
                return branches.length > 1 ? branches[0] : '';
            })
            .replace(PROMPT_RE, function (token) {
                return Object.prototype.hasOwnProperty.call(answers, token) ? answers[token] : '';
            });
    }

    /**
     * Inserts text at the textarea caret, replacing the selection.
     * @param {HTMLTextAreaElement} textarea
     * @param {string} text
     */
    function insertAtCaret(textarea, text) {
        const start = textarea.selectionStart || 0;
        const end = textarea.selectionEnd || 0;
        textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(end);
        textarea.focus();
        const caret = start + text.length;
        textarea.selectionStart = caret;
        textarea.selectionEnd = caret;
    }

    /**
     * Shows the inline prompt popover for one token, then chains
     * to the next; Cancel aborts the whole markup action.
     * @param {Object} editor
     * @param {Array} prompts
     * @param {number} index
     * @param {Object} answers - collected token answers (mutated)
     * @param {Function} onDone - called with the completed answers map
     */
    function showPrompt(editor, prompts, index, answers, onDone) {
        const current = prompts[index];
        const popover = editor.popover;
        popover.querySelector('.tickets-editor-prompt-label').textContent = current.label;
        const input = popover.querySelector('.tickets-editor-prompt-input');
        input.value = current.value;
        popover.hidden = false;
        const okButton = popover.querySelector('.tickets-editor-prompt-ok');
        input.focus();
        input.select();

        const finish = function (confirmed) {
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
        const onOk = function () {
            finish(true);
        };
        const onCancel = function () {
            finish(false);
        };
        const cancelButton = popover.querySelector('.tickets-editor-prompt-cancel');
        const onKeydown = function (event) {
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

    /**
     * Applies one markupSet button to the textarea selection:
     * prompt resolution first, then the markItUp build rules
     * (replaceWith, placeHolder, multiline wrap, block wrappers).
     * @param {Object} editor
     * @param {Object} button - markupSet entry
     */
    function applyButton(editor, button) {
        const textarea = editor.textarea;
        const rawParts = [button.openWith, button.closeWith, button.replaceWith, button.placeHolder,
            button.openBlockWith, button.closeBlockWith];
        const prompts = collectPrompts(rawParts);

        const altKey = !!editor.altKey;
        const run = function (answers) {
            const openWith = substitutePrompts(resolvePart(button.openWith, editor), answers, altKey);
            const closeWith = substitutePrompts(resolvePart(button.closeWith, editor), answers, altKey);
            const replaceWith = substitutePrompts(resolvePart(button.replaceWith, editor), answers, altKey);
            const placeHolder = substitutePrompts(resolvePart(button.placeHolder, editor), answers, altKey);
            const openBlockWith = substitutePrompts(resolvePart(button.openBlockWith, editor), answers, altKey);
            const closeBlockWith = substitutePrompts(resolvePart(button.closeBlockWith, editor), answers, altKey);

            const start = textarea.selectionStart || 0;
            const end = textarea.selectionEnd || 0;
            const selection = textarea.value.substring(start, end);

            let block;
            let innerStart = 0;
            let innerLength = 0;
            if (replaceWith !== '') {
                block = openWith + replaceWith + closeWith;
                innerStart = openWith.length;
                innerLength = replaceWith.length;
            } else if (selection === '' && placeHolder !== '') {
                block = openWith + placeHolder + closeWith;
                innerStart = openWith.length;
                innerLength = placeHolder.length;
            } else {
                const lines = button.multiline === true ? selection.split(/\r?\n/) : [selection];
                const blocks = lines.map(function (line) {
                    const trailing = line.match(/ *$/);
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
                const selectionStart = start + openBlockWith.length + innerStart;
                textarea.selectionStart = selectionStart;
                textarea.selectionEnd = selectionStart + Math.max(innerLength, 0);
            } else {
                const caret = start + block.length;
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

    /**
     * Wraps a textarea with a toolbar built from markupSet settings
     * and binds shortcuts/Tab handling. Idempotent per textarea.
     * @param {HTMLTextAreaElement} textarea
     * @param {Object} [settings] - markItUp-compatible settings object
     * @returns {Object|null} editor instance, or null when already initialized
     */
    function init(textarea, settings) {
        if (!textarea || textarea._ticketsEditor) {
            return null;
        }
        settings = settings || {};

        const wrapper = document.createElement('div');
        wrapper.className = 'markItUp';
        const header = document.createElement('div');
        header.className = 'markItUpHeader';
        header.setAttribute('role', 'toolbar');
        header.setAttribute('aria-label', (window.TicketsConfig && TicketsConfig.editorLabels && TicketsConfig.editorLabels.toolbar) || 'Форматирование текста');
        const list = document.createElement('ul');
        header.appendChild(list);
        wrapper.appendChild(header);

        const footer = document.createElement('div');
        footer.className = 'markItUpFooter';

        const parent = textarea.parentNode;
        parent.insertBefore(wrapper, textarea);
        wrapper.appendChild(textarea);
        wrapper.appendChild(footer);

        const labels = (window.TicketsConfig && TicketsConfig.editorLabels) || {};
        const popover = document.createElement('div');
        popover.className = 'tickets-editor-prompt';
        popover.hidden = true;
        const promptInputId = 'tickets-editor-prompt-input-' + Math.floor(Math.random() * 1e9);
        popover.innerHTML = '<label class="tickets-editor-prompt-label" for="' + promptInputId + '"></label> ' +
            '<input type="text" id="' + promptInputId + '" class="tickets-editor-prompt-input"> ' +
            '<button type="button" class="tickets-editor-prompt-ok">' + (labels.ok || 'OK') + '</button> ' +
            '<button type="button" class="tickets-editor-prompt-cancel">' + (labels.cancel || 'Отмена') + '</button>';
        wrapper.appendChild(popover);

        const editor = {
            textarea: textarea,
            settings: settings,
            popover: popover
        };

        const buttons = settings.markupSet || [];
        const shortcutButtons = [];
        buttons.forEach(function (button) {
            const item = document.createElement('li');
            if (button.separator) {
                item.className = 'markItUpSeparator';
                const separator = document.createElement('span');
                separator.innerHTML = '<em>|</em>';
                item.appendChild(separator);
                list.appendChild(item);
                return;
            }
            item.className = 'markItUpButton' + (button.className ? ' ' + button.className : '');
            const toolbarButton = document.createElement('button');
            toolbarButton.type = 'button';
            const label = button.name || '';
            toolbarButton.title = label;
            toolbarButton.setAttribute('aria-label', label);
            if (button.key) {
                toolbarButton.setAttribute('aria-keyshortcuts', 'Control+' + button.key);
                shortcutButtons.push(button);
                toolbarButton.dataset.shortcut = button.key;
                toolbarButton.dataset.buttonIndex = String(shortcutButtons.length - 1);
            }
            toolbarButton.addEventListener('click', function (event) {
                event.preventDefault();
                editor.altKey = !!event.altKey;
                applyButton(editor, button);
            });
            if (button.dropMenu && window.console && console.warn) {
                console.warn('[TicketsEditor] dropMenu buttons are not supported and render as plain buttons: ' + (button.name || ''));
            }
            item.appendChild(toolbarButton);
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
                for (let index = 0; index < shortcutButtons.length; index++) {
                    if (String(shortcutButtons[index].key).toLowerCase() === event.key.toLowerCase()) {
                        event.preventDefault();
                        applyButton(editor, shortcutButtons[index]);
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

    /**
     * Inserts text at the caret (public API for file-insert flows).
     * @param {HTMLTextAreaElement} textarea
     * @param {string} text
     * @returns {boolean} false when no textarea was given
     */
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
