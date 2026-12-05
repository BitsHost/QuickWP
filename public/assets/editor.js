/**
 * QuickWP v2.4 - Editorial HTML Toolbar, Live Preview & Media Picker Modal
 * Zero external dependencies.
 */
(function (window, document) {
    'use strict';

    var siteKey = '';
    var labels = {
        write: 'Write',
        split: 'Split',
        preview: 'Preview',
        words: 'words',
        chars: 'chars',
        min_read: 'min read',
        ctrl_s: 'Ctrl+S to save',
        select_media: 'Select Media',
        search_media: 'Search media library...',
        loading_media: 'Loading media...',
        no_media: 'No media items found.',
        prev: 'Prev',
        next: 'Next',
        search: 'Search'
    };
    var modalEl = null;
    var activeCallback = null;
    var currentPage = 1;
    var totalPages = 1;

    function buildProxyUrl(params) {
        var qs = new URLSearchParams(params);
        if (siteKey) {
            qs.set('site', siteKey);
        }
        return 'media-proxy.php?' + qs.toString();
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function sanitizePreviewHtml(html) {
        return String(html)
            .replace(/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '')
            .replace(/\son\w+="[^"]*"/gi, '')
            .replace(/\son\w+='[^']*'/gi, '');
    }

    function wrapSelection(textarea, before, after, placeholder) {
        var start = textarea.selectionStart;
        var end = textarea.selectionEnd;
        var selected = textarea.value.substring(start, end) || placeholder || '';
        var replacement = before + selected + after;

        textarea.focus();
        textarea.value = textarea.value.substring(0, start) + replacement + textarea.value.substring(end);
        textarea.selectionStart = start + before.length;
        textarea.selectionEnd = start + before.length + selected.length;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function insertAtCursor(textarea, text) {
        var start = textarea.selectionStart;
        var end = textarea.selectionEnd;
        textarea.focus();
        textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(end);
        var pos = start + text.length;
        textarea.selectionStart = pos;
        textarea.selectionEnd = pos;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function initEditor(textarea) {
        var wrap = document.createElement('div');
        wrap.className = 'qwp-editor-wrap';
        textarea.parentNode.insertBefore(wrap, textarea);

        var toolbar = document.createElement('div');
        toolbar.className = 'qwp-toolbar';

        var actions = [
            { label: 'B', title: 'Bold (Ctrl+B)', style: 'font-weight:700', fn: function () { wrapSelection(textarea, '<strong>', '</strong>', 'bold text'); } },
            { label: 'I', title: 'Italic (Ctrl+I)', style: 'font-style:italic', fn: function () { wrapSelection(textarea, '<em>', '</em>', 'italic text'); } },
            { label: 'H2', title: 'Heading 2', fn: function () { wrapSelection(textarea, '<h2>', '</h2>\n', 'Heading'); } },
            { label: 'H3', title: 'Heading 3', fn: function () { wrapSelection(textarea, '<h3>', '</h3>\n', 'Subheading'); } },
            { label: 'P', title: 'Paragraph', fn: function () { wrapSelection(textarea, '<p>', '</p>\n', 'Paragraph text'); } },
            { label: 'Link', title: 'Insert Link (Ctrl+K)', fn: function () {
                var url = window.prompt('Enter URL:', 'https://');
                if (url) {
                    wrapSelection(textarea, '<a href="' + escapeHtml(url) + '">', '</a>', 'link text');
                }
            } },
            { label: 'UL', title: 'Bullet List', fn: function () { wrapSelection(textarea, '<ul>\n  <li>', '</li>\n</ul>\n', 'List item'); } },
            { label: 'OL', title: 'Numbered List', fn: function () { wrapSelection(textarea, '<ol>\n  <li>', '</li>\n</ol>\n', 'List item'); } },
            { label: 'Quote', title: 'Blockquote', fn: function () { wrapSelection(textarea, '<blockquote>\n  <p>', '</p>\n</blockquote>\n', 'Quote'); } },
            { label: 'Code', title: 'Code Block', fn: function () { wrapSelection(textarea, '<pre><code>', '</code></pre>\n', 'code'); } },
            { label: 'Image', title: 'Insert Image from Media Library', fn: function () {
                openMediaPicker(function (item) {
                    var alt = escapeHtml(item.alt || item.title || '');
                    var html = '\n<figure><img src="' + escapeHtml(item.url) + '" alt="' + alt + '" /></figure>\n';
                    insertAtCursor(textarea, html);
                });
            } }
        ];

        var leftGroup = document.createElement('div');
        leftGroup.className = 'qwp-toolbar-group';
        actions.forEach(function (act) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'qwp-tool-btn';
            btn.textContent = act.label;
            btn.title = act.title;
            if (act.style) btn.setAttribute('style', act.style);
            btn.addEventListener('click', act.fn);
            leftGroup.appendChild(btn);
        });

        var modeGroup = document.createElement('div');
        modeGroup.className = 'qwp-mode-group';
        var modes = [
            { id: 'write', label: labels.write },
            { id: 'split', label: labels.split },
            { id: 'preview', label: labels.preview }
        ];

        var bodyArea = document.createElement('div');
        bodyArea.className = 'qwp-editor-body mode-write';

        var previewPane = document.createElement('div');
        previewPane.className = 'qwp-preview';

        var statusBar = document.createElement('div');
        statusBar.className = 'qwp-editor-status';

        function updateStatsAndPreview() {
            var raw = textarea.value || '';
            var textOnly = raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
            var words = textOnly ? textOnly.split(' ').length : 0;
            var mins = Math.max(1, Math.ceil(words / 200));
            statusBar.textContent = words + ' ' + labels.words + ' · ' + raw.length + ' ' + labels.chars + ' · ~' + mins + ' ' + labels.min_read + ' · ' + labels.ctrl_s;
            if (!bodyArea.classList.contains('mode-write')) {
                previewPane.innerHTML = sanitizePreviewHtml(raw) || '<p class="qwp-preview-empty">Nothing to preview yet...</p>';
            }
        }

        modes.forEach(function (m) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'qwp-mode-btn' + (m.id === 'write' ? ' active' : '');
            btn.textContent = m.label;
            btn.addEventListener('click', function () {
                modeGroup.querySelectorAll('.qwp-mode-btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                bodyArea.className = 'qwp-editor-body mode-' + m.id;
                updateStatsAndPreview();
            });
            modeGroup.appendChild(btn);
        });

        toolbar.appendChild(leftGroup);
        toolbar.appendChild(modeGroup);
        wrap.appendChild(toolbar);
        bodyArea.appendChild(textarea);
        bodyArea.appendChild(previewPane);
        wrap.appendChild(bodyArea);
        wrap.appendChild(statusBar);

        textarea.addEventListener('input', updateStatsAndPreview);
        textarea.addEventListener('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey)) return;
            var key = e.key.toLowerCase();
            if (key === 'b') {
                e.preventDefault();
                wrapSelection(textarea, '<strong>', '</strong>', 'bold text');
            } else if (key === 'i') {
                e.preventDefault();
                wrapSelection(textarea, '<em>', '</em>', 'italic text');
            } else if (key === 'k') {
                e.preventDefault();
                var url = window.prompt('Enter URL:', 'https://');
                if (url) {
                    wrapSelection(textarea, '<a href="' + escapeHtml(url) + '">', '</a>', 'link text');
                }
            } else if (key === 's') {
                e.preventDefault();
                var form = textarea.closest('form');
                if (form) form.submit();
            }
        });

        updateStatsAndPreview();
    }

    function ensureModal() {
        if (modalEl) return modalEl;

        modalEl = document.createElement('div');
        modalEl.className = 'qwp-modal-backdrop';
        modalEl.innerHTML =
            '<div class="qwp-modal">' +
                '<div class="qwp-modal-header">' +
                    '<strong>' + escapeHtml(labels.select_media) + '</strong>' +
                    '<button type="button" class="qwp-modal-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="qwp-modal-search">' +
                    '<input type="search" class="qwp-modal-search-input" placeholder="' + escapeHtml(labels.search_media) + '">' +
                    '<button type="button" class="qwp-modal-search-btn">' + escapeHtml(labels.search) + '</button>' +
                '</div>' +
                '<div class="qwp-modal-grid"></div>' +
                '<div class="qwp-modal-footer">' +
                    '<button type="button" class="qwp-modal-prev">' + escapeHtml(labels.prev) + '</button>' +
                    '<span class="qwp-modal-page"></span>' +
                    '<button type="button" class="qwp-modal-next">' + escapeHtml(labels.next) + '</button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(modalEl);

        modalEl.addEventListener('click', function (e) {
            if (e.target === modalEl) closeMediaPicker();
        });
        modalEl.querySelector('.qwp-modal-close').addEventListener('click', closeMediaPicker);

        var searchInput = modalEl.querySelector('.qwp-modal-search-input');
        modalEl.querySelector('.qwp-modal-search-btn').addEventListener('click', function () {
            currentPage = 1;
            loadMediaPage(searchInput.value.trim(), 1);
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                currentPage = 1;
                loadMediaPage(searchInput.value.trim(), 1);
            }
        });

        modalEl.querySelector('.qwp-modal-prev').addEventListener('click', function () {
            if (currentPage > 1) loadMediaPage(searchInput.value.trim(), currentPage - 1);
        });
        modalEl.querySelector('.qwp-modal-next').addEventListener('click', function () {
            if (currentPage < totalPages) loadMediaPage(searchInput.value.trim(), currentPage + 1);
        });

        return modalEl;
    }

    function loadMediaPage(search, page) {
        var grid = modalEl.querySelector('.qwp-modal-grid');
        var pageLabel = modalEl.querySelector('.qwp-modal-page');
        grid.innerHTML = '<div class="qwp-modal-msg">Loading media...</div>';

        fetch(buildProxyUrl({ action: 'list', search: search, page: String(page) }))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) {
                    grid.innerHTML = '<div class="qwp-modal-msg">Error: ' + escapeHtml(data.error || 'Could not load media') + '</div>';
                    return;
                }
                currentPage = data.page || 1;
                totalPages = data.totalPages || 1;
                pageLabel.textContent = 'Page ' + currentPage + ' / ' + totalPages;
                modalEl.querySelector('.qwp-modal-prev').disabled = currentPage <= 1;
                modalEl.querySelector('.qwp-modal-next').disabled = currentPage >= totalPages;

                if (!data.items || !data.items.length) {
                    grid.innerHTML = '<div class="qwp-modal-msg">No media items found.</div>';
                    return;
                }

                grid.innerHTML = '';
                data.items.forEach(function (item) {
                    var card = document.createElement('button');
                    card.type = 'button';
                    card.className = 'qwp-modal-item';
                    var isImg = (item.mime_type || '').indexOf('image/') === 0;
                    card.innerHTML =
                        (isImg && item.thumb
                            ? '<img src="' + escapeHtml(item.thumb) + '" alt="' + escapeHtml(item.alt || item.title) + '">'
                            : '<div class="qwp-modal-file">FILE</div>') +
                        '<div class="qwp-modal-item-title">#' + item.id + ' ' + escapeHtml(item.title) + '</div>';
                    card.addEventListener('click', function () {
                        if (typeof activeCallback === 'function') {
                            activeCallback(item);
                        }
                        closeMediaPicker();
                    });
                    grid.appendChild(card);
                });
            })
            .catch(function (err) {
                grid.innerHTML = '<div class="qwp-modal-msg">Request failed: ' + escapeHtml(err.message) + '</div>';
            });
    }

    function openMediaPicker(callback) {
        activeCallback = callback;
        ensureModal();
        modalEl.classList.add('open');
        currentPage = 1;
        loadMediaPage(modalEl.querySelector('.qwp-modal-search-input').value.trim(), 1);
    }

    function closeMediaPicker() {
        if (modalEl) modalEl.classList.remove('open');
        activeCallback = null;
    }

    function initFeaturedPicker(container) {
        var inputId = container.getAttribute('data-featured-picker');
        var input = document.getElementById(inputId);
        if (!input) return;

        var previewBox = container.querySelector('.featured-preview-box');
        var chooseBtn = container.querySelector('.featured-choose-btn');
        var removeBtn = container.querySelector('.featured-remove-btn');

        function renderPreview(item) {
            if (!previewBox) return;
            if (!item) {
                previewBox.innerHTML = '';
                previewBox.style.display = 'none';
                if (removeBtn) removeBtn.style.display = 'none';
                return;
            }
            previewBox.style.display = 'block';
            previewBox.innerHTML =
                '<img src="' + escapeHtml(item.thumb || item.url) + '" alt="' + escapeHtml(item.alt || item.title) + '">' +
                '<div class="hint">#' + item.id + ' · ' + escapeHtml(item.title) + '</div>';
            if (removeBtn) removeBtn.style.display = 'inline-block';
        }

        if (chooseBtn) {
            chooseBtn.addEventListener('click', function () {
                openMediaPicker(function (item) {
                    input.value = String(item.id);
                    renderPreview(item);
                });
            });
        }

        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                input.value = '0';
                renderPreview(null);
            });
        }

        // Load preview if an initial ID is already set
        var initialId = parseInt(input.value, 10);
        if (initialId > 0) {
            fetch(buildProxyUrl({ action: 'get', id: String(initialId) }))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.ok && data.item) renderPreview(data.item);
                })
                .catch(function () {});
        }
    }

    window.QuickWPEditor = {
        init: function (options) {
            options = options || {};
            siteKey = options.siteKey || '';
            if (options.labels && typeof options.labels === 'object') {
                Object.keys(options.labels).forEach(function (k) {
                    if (options.labels[k]) labels[k] = options.labels[k];
                });
            }
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('textarea[data-quickwp-editor]').forEach(initEditor);
                document.querySelectorAll('[data-featured-picker]').forEach(initFeaturedPicker);
            });
        },
        openMediaPicker: openMediaPicker
    };
})(window, document);
