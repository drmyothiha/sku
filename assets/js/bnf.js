(function () {
    'use strict';

    const state = {
        tree: [],
        selected: null,
        page: 1,
        limit: 40,
        pages: 1,
        total: 0,
        query: '',
        activePresentationCode: '',
        currentDetailItem: null,
        searchTimer: null,
        suggestTimer: null,
        suggestRequestId: 0,
        suggestions: [],
        suggestionIndex: -1,
        pendingTreeItem: null
    };

    const els = {};

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        bindElements();
        bindEvents();
        loadStats();
        loadTree();
        loadItems();
    }

    function bindElements() {
        els.month = document.querySelector('#data-month');
        els.stats = document.querySelector('#bnf-stats');
        els.message = document.querySelector('#bnf-message');
        els.tree = document.querySelector('#bnf-tree');
        els.treeCount = document.querySelector('#tree-count');
        els.search = document.querySelector('#bnf-search');
        els.autocomplete = document.querySelector('#bnf-autocomplete');
        els.results = document.querySelector('#bnf-results');
        els.detail = document.querySelector('#bnf-detail');
        els.breadcrumb = document.querySelector('#bnf-breadcrumb');
        els.itemCount = document.querySelector('#bnf-item-count');
        els.customForm = document.querySelector('#custom-presentation-form');
        els.customName = document.querySelector('#custom-presentation-name');
        els.customSuffix = document.querySelector('#custom-presentation-suffix');
        els.prev = document.querySelector('#prev-page');
        els.next = document.querySelector('#next-page');
        els.pageLabel = document.querySelector('#page-label');
    }

    function bindEvents() {
        document.querySelector('#refresh-data').addEventListener('click', function () {
            loadStats();
            loadTree();
            loadItems();
        });

        document.querySelector('#clear-search').addEventListener('click', function () {
            state.query = '';
            state.page = 1;
            els.search.value = '';
            closeAutocomplete();
            loadItems();
        });

        document.querySelector('#expand-all').addEventListener('click', function () {
            els.tree.querySelectorAll('.tree-node').forEach(function (node) {
                node.classList.add('expanded');
            });
        });

        document.querySelector('#collapse-all').addEventListener('click', function () {
            els.tree.querySelectorAll('.tree-node').forEach(function (node) {
                node.classList.remove('expanded');
            });
        });

        els.search.addEventListener('input', function () {
            clearTimeout(state.searchTimer);
            clearTimeout(state.suggestTimer);
            const query = els.search.value.trim();
            state.searchTimer = setTimeout(function () {
                state.query = query;
                state.page = 1;
                loadItems();
            }, 300);

            if (query.length < 2) {
                closeAutocomplete();
                return;
            }

            state.suggestTimer = setTimeout(function () {
                loadSuggestions(query);
            }, 180);
        });

        els.search.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                state.query = '';
                state.page = 1;
                els.search.value = '';
                closeAutocomplete();
                loadItems();
                event.preventDefault();
                return;
            }

            if (event.key === 'ArrowDown') {
                if (state.suggestions.length) {
                    event.preventDefault();
                    state.suggestionIndex = Math.min(state.suggestionIndex + 1, state.suggestions.length - 1);
                    highlightSuggestion();
                }
                return;
            }

            if (event.key === 'ArrowUp') {
                if (state.suggestions.length) {
                    event.preventDefault();
                    state.suggestionIndex = Math.max(state.suggestionIndex - 1, 0);
                    highlightSuggestion();
                }
                return;
            }

            if (event.key === 'Enter') {
                if (state.suggestionIndex >= 0 && state.suggestionIndex < state.suggestions.length) {
                    event.preventDefault();
                    selectSuggestion(state.suggestionIndex);
                    return;
                }

                state.query = els.search.value.trim();
                state.page = 1;
                closeAutocomplete();
                loadItems();
            }
        });

        els.search.addEventListener('focus', function () {
            const query = els.search.value.trim();
            if (query.length >= 2) {
                loadSuggestions(query);
            }
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('.bnf-search-container')) {
                closeAutocomplete();
            }
        });

        els.prev.addEventListener('click', function () {
            if (state.page > 1) {
                state.page -= 1;
                loadItems();
            }
        });

        els.next.addEventListener('click', function () {
            if (state.page < state.pages) {
                state.page += 1;
                loadItems();
            }
        });

        els.customForm.addEventListener('submit', function (event) {
            event.preventDefault();
            saveCustomPresentation();
        });
    }

    async function loadStats() {
        try {
            const data = await request('stats');
            els.month.textContent = data.latest_month || 'Current';
            els.stats.innerHTML = statsSummary(data);
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    async function loadTree() {
        try {
            els.tree.innerHTML = '<div class="bnf-empty">Loading chapters...</div>';
            state.tree = await request('tree');
            els.treeCount.textContent = `${state.tree.length} chapters`;
            els.tree.innerHTML = `<div class="tree-group">${state.tree.map(renderTreeNode).join('')}</div>`;
            if (state.pendingTreeItem) {
                syncTreeToItem(state.pendingTreeItem);
            }
        } catch (error) {
            els.tree.innerHTML = '<div class="bnf-empty">Could not load BNF tree.</div>';
            showMessage(error.message, true);
        }
    }

    async function loadItems() {
        try {
            showMessage('Loading presentations...');
            const params = {
                page: state.page,
                limit: state.limit,
                q: state.query
            };

            if (state.selected) {
                params.type = state.selected.type;
                params.code = state.selected.code;
            }

            const data = await request('items', params);
            state.total = data.total;
            state.pages = Math.max(1, data.pages || 1);
            state.page = data.page;
            renderItems(data.items);
            renderPagination();
            renderBreadcrumb();
            renderCustomForm();
            showMessage('');
        } catch (error) {
            els.results.innerHTML = '<div class="bnf-empty">Could not load presentations.</div>';
            showMessage(error.message, true);
        }
    }

    async function loadSuggestions(query) {
        const requestId = ++state.suggestRequestId;

        try {
            const suggestions = await request('suggest', { q: query, limit: 12 });
            if (requestId !== state.suggestRequestId || els.search.value.trim() !== query) {
                return;
            }
            state.suggestions = suggestions;
            state.suggestionIndex = suggestions.length ? 0 : -1;
            renderSuggestions();
        } catch (error) {
            closeAutocomplete();
        }
    }

    function renderSuggestions() {
        if (!state.suggestions.length) {
            els.autocomplete.innerHTML = '<div class="bnf-empty">No matches found.</div>';
            els.autocomplete.classList.add('show');
            return;
        }

        els.autocomplete.innerHTML = state.suggestions.map(function (item, index) {
            const highlighted = index === state.suggestionIndex ? ' highlight' : '';
            const type = item.suggestion_type || 'presentation';
            const summary = suggestionSummary(item);
            return `
                <button class="bnf-suggestion${highlighted}" type="button" role="option" data-suggestion-index="${index}">
                    <span>
                        <strong>${escapeHtml(item.suggestion_label || item.BNF_PRESENTATION)}</strong>
                        <span><b>${escapeHtml(labelForType(type))}</b> ${escapeHtml(summary)}</span>
                        <span>${escapeHtml(item.BNF_CHAPTER)} / ${escapeHtml(item.BNF_SECTION)}</span>
                    </span>
                    <code>${escapeHtml(item.suggestion_code || item.BNF_PRESENTATION_CODE)}</code>
                </button>
            `;
        }).join('');

        els.autocomplete.classList.add('show');
        els.autocomplete.querySelectorAll('.bnf-suggestion').forEach(function (button) {
            button.addEventListener('mouseenter', function () {
                state.suggestionIndex = Number(this.dataset.suggestionIndex);
                highlightSuggestion();
            });
            button.addEventListener('click', function () {
                selectSuggestion(Number(this.dataset.suggestionIndex));
            });
        });
    }

    function highlightSuggestion() {
        els.autocomplete.querySelectorAll('.bnf-suggestion').forEach(function (button) {
            button.classList.toggle('highlight', Number(button.dataset.suggestionIndex) === state.suggestionIndex);
        });
    }

    function selectSuggestion(index) {
        const item = state.suggestions[index];
        if (!item) {
            return;
        }

        state.page = 1;
        closeAutocomplete();

        if (item.suggestion_type === 'substance' || item.suggestion_type === 'product') {
            state.selected = {
                type: item.suggestion_type,
                code: item.suggestion_code,
                name: item.suggestion_label
            };
            state.query = '';
            state.activePresentationCode = '';
            els.search.value = item.suggestion_label;
            activateTreeForDetailFilter(item.suggestion_type, item.suggestion_code, item);
            loadItems();
            return;
        }

        state.selected = null;
        state.query = item.BNF_PRESENTATION;
        state.activePresentationCode = item.BNF_PRESENTATION_CODE;
        els.search.value = item.BNF_PRESENTATION;
        loadItems();
        loadDetail(item.BNF_PRESENTATION_CODE);
    }

    function closeAutocomplete() {
        state.suggestions = [];
        state.suggestionIndex = -1;
        if (els.autocomplete) {
            els.autocomplete.classList.remove('show');
            els.autocomplete.innerHTML = '';
        }
    }

    function renderTreeNode(node) {
        const hasChildren = node.children && node.children.length;
        const icon = hasChildren ? 'fa-folder' : 'fa-vial';
        const children = hasChildren
            ? `<div class="tree-children">${node.children.map(renderTreeNode).join('')}</div>`
            : '';

        return `
            <div class="tree-node" data-type="${escapeAttr(node.type)}" data-code="${escapeAttr(node.code)}" data-name="${escapeAttr(node.name)}">
                <button class="tree-row" type="button" data-tree-select>
                    <span class="tree-toggle"><i class="fas ${icon}"></i></span>
                    <span class="tree-title">
                        <strong>${escapeHtml(node.name)}</strong>
                        <span>${labelForType(node.type)} ${escapeHtml(node.code)}</span>
                    </span>
                    <span class="tree-count">${formatNumber(node.count)}</span>
                </button>
                ${children}
            </div>
        `;
    }

    elsProxyTreeClick();

    function elsProxyTreeClick() {
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-tree-select]');
            if (!button || !els.tree || !els.tree.contains(button)) {
                return;
            }

            const nodeEl = button.closest('.tree-node');
            if (!nodeEl) {
                return;
            }

            selectTreeNode(nodeEl);
        });
    }

    function selectTreeNode(nodeEl) {
        const wasExpanded = nodeEl.classList.contains('expanded');
        const hasChildren = !!nodeEl.querySelector(':scope > .tree-children');

        if (hasChildren) {
            nodeEl.classList.toggle('expanded', !wasExpanded);
        }

        els.tree.querySelectorAll('.tree-row.active').forEach(function (row) {
            row.classList.remove('active');
        });
        nodeEl.querySelector(':scope > .tree-row').classList.add('active');

        state.selected = {
            type: nodeEl.dataset.type,
            code: nodeEl.dataset.code,
            name: nodeEl.dataset.name
        };
        state.query = '';
        state.page = 1;
        els.search.value = '';
        closeAutocomplete();
        loadItems();
    }

    function renderItems(items) {
        els.itemCount.textContent = `${formatNumber(state.total)} items`;

        if (!items.length) {
            els.results.innerHTML = '<div class="bnf-empty">No presentations found.</div>';
            return;
        }

        els.results.innerHTML = items.map(function (item) {
            const isActive = state.activePresentationCode === item.BNF_PRESENTATION_CODE ? ' active' : '';
            const sourceBadge = item.SOURCE_LABEL && item.SOURCE_LABEL !== 'Official'
                ? `<span class="source-badge">${escapeHtml(item.SOURCE_LABEL)}</span>`
                : '';
            return `
                <button class="bnf-item${isActive}" type="button" data-presentation-code="${escapeAttr(item.BNF_PRESENTATION_CODE)}">
                    <span>
                        <h3>${escapeHtml(item.BNF_PRESENTATION)} ${sourceBadge}</h3>
                        <p>${escapeHtml(item.BNF_PRODUCT)} - ${escapeHtml(item.BNF_CHEMICAL_SUBSTANCE)}</p>
                        <div class="bnf-path">${escapeHtml(item.BNF_CHAPTER)} / ${escapeHtml(item.BNF_SECTION)}</div>
                    </span>
                    <code class="code-badge">${escapeHtml(item.BNF_PRESENTATION_CODE)}</code>
                </button>
            `;
        }).join('');

        els.results.querySelectorAll('.bnf-item').forEach(function (button) {
            button.addEventListener('click', function () {
                state.activePresentationCode = this.dataset.presentationCode;
                els.results.querySelectorAll('.bnf-item.active').forEach(function (item) {
                    item.classList.remove('active');
                });
                this.classList.add('active');
                loadDetail(state.activePresentationCode);
            });
        });
    }

    async function loadDetail(code) {
        try {
            const item = await request('detail', { code });
            if (!item) {
                els.detail.innerHTML = '<div class="bnf-detail-empty">Presentation not found.</div>';
                return;
            }
            state.currentDetailItem = item;
            els.detail.innerHTML = renderDetail(item);
            syncTreeToItem(item);
            bindDetailPanel(item);
        } catch (error) {
            els.detail.innerHTML = '<div class="bnf-detail-empty">Could not load detail.</div>';
            showMessage(error.message, true);
        }
    }

    function syncTreeToItem(item) {
        const path = [
            ['chapter', item.BNF_CHAPTER_CODE],
            ['section', item.BNF_SECTION_CODE],
            ['paragraph', item.BNF_PARAGRAPH_CODE],
            ['subparagraph', item.BNF_SUBPARAGRAPH_CODE],
            ['substance', item.BNF_CHEMICAL_SUBSTANCE_CODE]
        ].filter(function (part) {
            return part[1];
        });

        if (!path.length || !els.tree.querySelector('.tree-node')) {
            state.pendingTreeItem = item;
            return;
        }

        state.pendingTreeItem = item;
        let activeNode = null;
        path.forEach(function ([type, code]) {
            const node = findTreeNode(type, code);
            if (node) {
                node.classList.add('expanded');
                activeNode = node;
            }
        });

        if (!activeNode) {
            return;
        }

        els.tree.querySelectorAll('.tree-row.active').forEach(function (row) {
            row.classList.remove('active');
        });

        const activeRow = activeNode.querySelector(':scope > .tree-row');
        if (activeRow) {
            activeRow.classList.add('active');
            activeRow.scrollIntoView({ block: 'center', inline: 'nearest' });
        }
    }

    function findTreeNode(type, code) {
        return Array.from(els.tree.querySelectorAll('.tree-node')).find(function (node) {
            return node.dataset.type === type && node.dataset.code === code;
        }) || null;
    }

    function renderDetail(item) {
        const isCustom = item.SOURCE_LABEL && item.SOURCE_LABEL !== 'Official';
        const rows = [
            ['chapter', 'Chapter', item.BNF_CHAPTER, item.BNF_CHAPTER_CODE],
            ['section', 'Section', item.BNF_SECTION, item.BNF_SECTION_CODE],
            ['paragraph', 'Paragraph', item.BNF_PARAGRAPH, item.BNF_PARAGRAPH_CODE],
            ['subparagraph', 'Subparagraph', item.BNF_SUBPARAGRAPH, item.BNF_SUBPARAGRAPH_CODE],
            ['substance', 'Chemical Substance', item.BNF_CHEMICAL_SUBSTANCE, item.BNF_CHEMICAL_SUBSTANCE_CODE],
            ['product', 'Product', item.BNF_PRODUCT, item.BNF_PRODUCT_CODE],
            ['', 'BNF_PRESENTATION', item.BNF_PRESENTATION, ''],
            ['', 'Manufacturer', item.Manufacturer, ''],
            ['', 'Country', item.Country, ''],
            ['', 'Version', item.YEAR_MONTH, '']
        ];

        return `
            <div class="bnf-detail-card">
                <h2>${escapeHtml(item.BNF_PRESENTATION)}</h2>
                <code class="detail-code">${escapeHtml(item.BNF_PRESENTATION_CODE)}</code>
                ${item.SOURCE_LABEL && item.SOURCE_LABEL !== 'Official' ? `<span class="source-badge detail-source">${escapeHtml(item.SOURCE_LABEL)}</span>` : ''}
                ${isCustom ? renderCustomDetailEditor(item) : ''}
                <div class="detail-list">
                    ${rows.map(function (row) {
                        const clickable = row[0] && row[3];
                        const attrs = clickable
                            ? `type="button" data-detail-filter data-type="${escapeAttr(row[0])}" data-code="${escapeAttr(row[3])}" data-name="${escapeAttr(row[2])}"`
                            : '';
                        const tag = clickable ? 'button' : 'div';
                        return `
                            <${tag} class="detail-row${clickable ? ' detail-row-action' : ''}" ${attrs}>
                                <span>${escapeHtml(row[1])}</span>
                                <strong>${escapeHtml(row[2])}</strong>
                                ${row[3] ? `<code>${escapeHtml(row[3])}</code>` : ''}
                            </${tag}>
                        `;
                    }).join('')}
                </div>
            </div>
        `;
    }

    function renderCustomDetailEditor(item) {
        const fields = customEditableFields();
        return `
            <form class="custom-detail-editor" data-custom-editor hidden>
                ${fields.map(function (field) {
                    return `
                        <label>
                            <span>${escapeHtml(field)}</span>
                            <input type="text" name="${escapeAttr(field)}" value="${escapeAttr(customEditValue(item, field))}" required>
                        </label>
                    `;
                }).join('')}
                <div class="custom-detail-actions">
                    <button class="bnf-primary" type="submit"><i class="fas fa-save"></i> Save</button>
                    <button class="bnf-secondary" type="button" data-custom-cancel><i class="fas fa-times"></i> Cancel</button>
                </div>
            </form>
            <div class="custom-detail-tools" data-custom-tools>
                <button class="bnf-secondary" type="button" data-custom-edit><i class="fas fa-pen"></i> Edit</button>
                <button class="bnf-secondary danger" type="button" data-custom-delete><i class="fas fa-trash"></i> Delete</button>
            </div>
            <div class="custom-delete-confirm" data-custom-delete-confirm hidden>
                <span>Delete this custom presentation?</span>
                <button class="bnf-secondary danger" type="button" data-custom-delete-confirmed>Delete</button>
                <button class="bnf-secondary" type="button" data-custom-delete-cancel>Cancel</button>
            </div>
        `;
    }

    function bindDetailPanel(item) {
        const detailList = els.detail.querySelector('.detail-list');
        if (detailList) {
            detailList.addEventListener('click', function (event) {
                const button = event.target.closest('[data-detail-filter]');
                if (!button || !detailList.contains(button)) {
                    return;
                }

                selectDetailFilter(button, item);
            });
        }

        bindCustomDetailEditor(item);
    }

    function bindCustomDetailEditor(item) {
        if (!item.SOURCE_LABEL || item.SOURCE_LABEL === 'Official') {
            return;
        }

        const editor = els.detail.querySelector('[data-custom-editor]');
        const tools = els.detail.querySelector('[data-custom-tools]');
        const confirmBox = els.detail.querySelector('[data-custom-delete-confirm]');
        const editButton = els.detail.querySelector('[data-custom-edit]');
        const cancelButton = els.detail.querySelector('[data-custom-cancel]');
        const deleteButton = els.detail.querySelector('[data-custom-delete]');
        const confirmDeleteButton = els.detail.querySelector('[data-custom-delete-confirmed]');
        const cancelDeleteButton = els.detail.querySelector('[data-custom-delete-cancel]');

        if (!editor || !tools) {
            return;
        }

        editButton?.addEventListener('click', function () {
            editor.hidden = false;
            tools.hidden = true;
            if (confirmBox) {
                confirmBox.hidden = true;
            }
            const input = editor.querySelector('input[name="BNF_PRESENTATION"]');
            if (input) {
                input.focus();
                input.select();
            }
        });

        cancelButton?.addEventListener('click', function () {
            editor.hidden = true;
            tools.hidden = false;
            editor.reset();
        });

        editor.addEventListener('submit', function (event) {
            event.preventDefault();
            updateCustomPresentation(item, editor);
        });

        deleteButton?.addEventListener('click', function () {
            if (confirmBox) {
                confirmBox.hidden = false;
            }
        });

        cancelDeleteButton?.addEventListener('click', function () {
            if (confirmBox) {
                confirmBox.hidden = true;
            }
        });

        confirmDeleteButton?.addEventListener('click', function () {
            deleteCustomPresentation(item);
        });
    }

    async function updateCustomPresentation(item, editor) {
        const payload = { code: item.BNF_PRESENTATION_CODE };
        let missingField = '';
        customEditableFields().forEach(function (field) {
            const input = editor.querySelector(`[name="${cssEscape(field)}"]`);
            const value = input ? input.value.trim() : '';
            if (!value && !customNullableFields().includes(field) && !missingField) {
                missingField = field;
            }
            payload[field] = value;
        });

        if (missingField) {
            showMessage(`${missingField} is required.`, true);
            return;
        }

        try {
            const data = await jsonRequest('custom_presentation_update', payload);
            state.activePresentationCode = data.item.BNF_PRESENTATION_CODE;
            await loadItems();
            await loadDetail(data.item.BNF_PRESENTATION_CODE);
            loadTree();
            showMessage('Custom presentation updated.');
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function customEditableFields() {
        return [
            'YEAR_MONTH',
            'BNF_CHAPTER',
            'BNF_CHAPTER_CODE',
            'BNF_SECTION',
            'BNF_SECTION_CODE',
            'BNF_PARAGRAPH',
            'BNF_PARAGRAPH_CODE',
            'BNF_SUBPARAGRAPH',
            'BNF_SUBPARAGRAPH_CODE',
            'BNF_CHEMICAL_SUBSTANCE',
            'BNF_CHEMICAL_SUBSTANCE_CODE',
            'BNF_PRODUCT',
            'BNF_PRODUCT_CODE',
            'BNF_PRESENTATION',
            'BNF_PRESENTATION_CODE',
            'Manufacturer',
            'Country',
            'source_label'
        ];
    }

    function customEditValue(item, field) {
        if (field === 'source_label') {
            return item.SOURCE_LABEL || 'ခဆလ(၁)';
        }

        return item[field] || '';
    }

    function customNullableFields() {
        return [
            'Manufacturer',
            'Country',
            'source_label'
        ];
    }

    async function deleteCustomPresentation(item) {
        try {
            await jsonRequest('custom_presentation_delete', {
                code: item.BNF_PRESENTATION_CODE
            });
            state.activePresentationCode = '';
            state.currentDetailItem = null;
            els.detail.innerHTML = '<div class="bnf-detail-empty">Custom presentation deleted.</div>';
            await loadItems();
            loadStats();
            loadTree();
            showMessage('Custom presentation deleted.');
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function selectDetailFilter(button, item) {
        state.selected = {
            type: button.dataset.type,
            code: button.dataset.code,
            name: button.dataset.name
        };
        state.query = '';
        state.page = 1;
        els.search.value = '';
        closeAutocomplete();
        activateTreeForDetailFilter(button.dataset.type, button.dataset.code, item);
        loadItems();
    }

    function activateTreeForDetailFilter(type, code, item) {
        if (type !== 'product') {
            activateTreeNode(type, code);
            return;
        }

        if (item && item.BNF_CHEMICAL_SUBSTANCE_CODE) {
            activateTreeNode('substance', item.BNF_CHEMICAL_SUBSTANCE_CODE);
        }
    }

    function activateTreeNode(type, code) {
        const node = findTreeNode(type, code);
        if (!node) {
            return;
        }

        node.classList.add('expanded');
        let parent = node.parentElement ? node.parentElement.closest('.tree-node') : null;
        while (parent) {
            parent.classList.add('expanded');
            parent = parent.parentElement ? parent.parentElement.closest('.tree-node') : null;
        }

        els.tree.querySelectorAll('.tree-row.active').forEach(function (row) {
            row.classList.remove('active');
        });

        const row = node.querySelector(':scope > .tree-row');
        if (row) {
            row.classList.add('active');
            row.scrollIntoView({ block: 'center', inline: 'nearest' });
        }
    }

    async function saveCustomPresentation() {
        if (!state.selected || !['substance', 'product'].includes(state.selected.type)) {
            showMessage('Select a substance or product before adding a custom presentation.', true);
            return;
        }

        const presentation = els.customName.value.trim();
        const suffix = els.customSuffix.value.trim().toUpperCase();
        if (!presentation || !suffix) {
            showMessage('Custom presentation and code suffix are required.', true);
            return;
        }

        try {
            const data = await jsonRequest('custom_presentation_save', {
                type: state.selected.type,
                code: state.selected.code,
                presentation,
                suffix
            });
            els.customName.value = '';
            els.customSuffix.value = '';
            state.activePresentationCode = data.item.BNF_PRESENTATION_CODE;
            await loadItems();
            await loadDetail(data.item.BNF_PRESENTATION_CODE);
            loadStats();
            loadTree();
            showMessage('Custom presentation added.');
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function renderCustomForm() {
        const canAdd = state.selected && ['substance', 'product'].includes(state.selected.type);
        els.customForm.hidden = !canAdd;
        if (!canAdd) {
            return;
        }

        const name = state.selected.name || '';
        if (!els.customName.value && state.selected.type === 'substance') {
            els.customName.placeholder = `${name} 7% solution`;
        }
        if (!els.customSuffix.value) {
            els.customSuffix.placeholder = 'LC07';
        }
    }

    function renderPagination() {
        els.prev.disabled = state.page <= 1;
        els.next.disabled = state.page >= state.pages;
        els.pageLabel.textContent = `Page ${state.page} of ${state.pages}`;
    }

    function suggestionSummary(item) {
        if (item.suggestion_type === 'substance') {
            return `${item.BNF_PRODUCT || ''} / ${item.BNF_PRESENTATION || ''}`.replace(/^ \/ | \/ $/g, '');
        }

        if (item.suggestion_type === 'product') {
            return `${item.BNF_CHEMICAL_SUBSTANCE || ''} / ${item.BNF_PRESENTATION || ''}`.replace(/^ \/ | \/ $/g, '');
        }

        return `${item.BNF_PRODUCT || ''} / ${item.BNF_CHEMICAL_SUBSTANCE || ''}`.replace(/^ \/ | \/ $/g, '');
    }

    function renderBreadcrumb() {
        const bits = [];
        if (state.selected) {
            bits.push(`${labelForType(state.selected.type)}: ${state.selected.name}`);
        } else {
            bits.push('All BNF presentations');
        }
        if (state.query) {
            bits.push(`Search: ${state.query}`);
        }
        els.breadcrumb.textContent = bits.join(' / ');
    }

    async function request(action, params) {
        const url = new URL('api/bnf.php', window.location.href);
        url.searchParams.set('action', action);

        Object.entries(params || {}).forEach(function ([key, value]) {
            if (value !== undefined && value !== null && value !== '') {
                url.searchParams.set(key, value);
            }
        });

        const response = await fetch(url.toString(), { headers: { Accept: 'application/json' } });
        const result = await response.json();

        if (!response.ok || result.status === false) {
            throw new Error(result.message || 'Request failed');
        }

        return result.data;
    }

    async function jsonRequest(action, payload) {
        const url = new URL('api/bnf.php', window.location.href);
        url.searchParams.set('action', action);

        const response = await fetch(url.toString(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload || {})
        });
        const result = await response.json();

        if (!response.ok || result.status === false) {
            throw new Error(result.message || 'Request failed');
        }

        return result.data;
    }

    function statsSummary(data) {
        return [
            statPart(data.chapters, 'chapters'),
            statPart(data.substances, 'substances'),
            statPart(data.products, 'products'),
            statPart(data.presentations, 'presentations')
        ].join('<span class="stat-separator"> / </span>');
    }

    function statPart(value, label) {
        return `<span><strong>${formatNumber(value || 0)}</strong> ${escapeHtml(label)}</span>`;
    }

    function showMessage(message, isError) {
        els.message.textContent = message || '';
        els.message.classList.toggle('error', !!isError);
    }

    function labelForType(type) {
        const labels = {
            chapter: 'Chapter',
            section: 'Section',
            paragraph: 'Paragraph',
            subparagraph: 'Subchapter',
            substance: 'Substance',
            product: 'Product'
        };
        return labels[type] || 'Folder';
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString();
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function escapeAttr(value) {
        return escapeHtml(value).replace(/`/g, '&#096;');
    }

    function cssEscape(value) {
        if (window.CSS && typeof window.CSS.escape === 'function') {
            return window.CSS.escape(value);
        }

        return String(value).replace(/["\\]/g, '\\$&');
    }
})();
