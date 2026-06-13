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
        pendingTreeItem: null,
        brandSuggestTimer: null,
        brandSuggestions: [],
        brandSuggestionIndex: -1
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
            return `
                <button class="bnf-suggestion${highlighted}" type="button" role="option" data-suggestion-index="${index}">
                    <span>
                        <strong>${escapeHtml(item.BNF_PRESENTATION)}</strong>
                        <span>${escapeHtml(item.BNF_PRODUCT)} - ${escapeHtml(item.BNF_CHEMICAL_SUBSTANCE)}</span>
                        ${item.BRAND_NAMES ? `<span>Brands: ${escapeHtml(item.BRAND_NAMES)}</span>` : ''}
                        <span>${escapeHtml(item.BNF_CHAPTER)} / ${escapeHtml(item.BNF_SECTION)}</span>
                    </span>
                    <code>${escapeHtml(item.BNF_PRESENTATION_CODE)}</code>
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

        state.selected = null;
        state.query = item.BNF_PRESENTATION;
        state.page = 1;
        state.activePresentationCode = item.BNF_PRESENTATION_CODE;
        els.search.value = item.BNF_PRESENTATION;
        closeAutocomplete();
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
        state.page = 1;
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
            return `
                <button class="bnf-item${isActive}" type="button" data-presentation-code="${escapeAttr(item.BNF_PRESENTATION_CODE)}">
                    <span>
                        <h3>${escapeHtml(item.BNF_PRESENTATION)}</h3>
                        <p>${escapeHtml(item.BNF_PRODUCT)} - ${escapeHtml(item.BNF_CHEMICAL_SUBSTANCE)}</p>
                        ${item.BRAND_NAMES ? `<p class="bnf-brand-line"><i class="fas fa-tags"></i> ${escapeHtml(item.BRAND_NAMES)}</p>` : ''}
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
            bindBrandPanel(item.BNF_PRESENTATION_CODE);
            loadBrandLinks(item.BNF_PRESENTATION_CODE);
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
        const rows = [
            ['chapter', 'Chapter', item.BNF_CHAPTER, item.BNF_CHAPTER_CODE],
            ['section', 'Section', item.BNF_SECTION, item.BNF_SECTION_CODE],
            ['paragraph', 'Paragraph', item.BNF_PARAGRAPH, item.BNF_PARAGRAPH_CODE],
            ['subparagraph', 'Subparagraph', item.BNF_SUBPARAGRAPH, item.BNF_SUBPARAGRAPH_CODE],
            ['substance', 'Chemical Substance', item.BNF_CHEMICAL_SUBSTANCE, item.BNF_CHEMICAL_SUBSTANCE_CODE],
            ['product', 'Product', item.BNF_PRODUCT, item.BNF_PRODUCT_CODE],
            ['', 'Version', item.YEAR_MONTH, '']
        ];

        return `
            <div class="bnf-detail-card">
                <h2>${escapeHtml(item.BNF_PRESENTATION)}</h2>
                <code class="detail-code">${escapeHtml(item.BNF_PRESENTATION_CODE)}</code>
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
                <section class="brand-panel" data-presentation-code="${escapeAttr(item.BNF_PRESENTATION_CODE)}">
                    <div class="brand-panel-header">
                        <h3>Brands</h3>
                        <span id="brand-count">0 linked</span>
                    </div>
                    <div class="brand-list" id="brand-list">
                        <div class="bnf-empty">Loading brands...</div>
                    </div>
                    <form class="brand-form" id="brand-form" autocomplete="off">
                        <input type="hidden" id="brand-link-id" value="">
                        <input type="hidden" id="brand-id" value="">
                        <label class="brand-field brand-name-field">
                            <span>Brand name</span>
                            <input type="text" id="brand-name" placeholder="e.g. Disprin" required>
                            <div class="brand-autocomplete" id="brand-autocomplete"></div>
                        </label>
                        <label class="brand-field">
                            <span>Manufacturer</span>
                            <input type="text" id="brand-manufacturer" placeholder="Company name">
                        </label>
                        <label class="brand-field">
                            <span>Country</span>
                            <input type="text" id="brand-country" placeholder="Country">
                        </label>
                        <label class="brand-field">
                            <span>Pack size</span>
                            <input type="text" id="brand-pack-size" placeholder="e.g. 10 tablets">
                        </label>
                        <label class="brand-field">
                            <span>Registration no.</span>
                            <input type="text" id="brand-registration-no" placeholder="Optional">
                        </label>
                        <label class="brand-field brand-full">
                            <span>Remark</span>
                            <input type="text" id="brand-remark" placeholder="Optional note">
                        </label>
                        <label class="brand-check">
                            <input type="checkbox" id="brand-active" checked>
                            Active
                        </label>
                        <div class="brand-actions">
                            <button class="bnf-secondary" type="button" id="brand-reset">
                                <i class="fas fa-eraser"></i>
                                Reset
                            </button>
                            <button class="bnf-primary" type="submit">
                                <i class="fas fa-floppy-disk"></i>
                                Save Brand
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        `;
    }

    function bindDetailPanel(item) {
        const detailList = els.detail.querySelector('.detail-list');
        if (!detailList) {
            return;
        }

        detailList.addEventListener('click', function (event) {
            const button = event.target.closest('[data-detail-filter]');
            if (!button || !detailList.contains(button)) {
                return;
            }

            selectDetailFilter(button, item);
        });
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

    function bindBrandPanel(presentationCode) {
        const form = els.detail.querySelector('#brand-form');
        const brandName = els.detail.querySelector('#brand-name');
        const resetButton = els.detail.querySelector('#brand-reset');
        const list = els.detail.querySelector('#brand-list');

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            saveBrandLink(presentationCode);
        });

        resetButton.addEventListener('click', resetBrandForm);

        brandName.addEventListener('input', function () {
            els.detail.querySelector('#brand-id').value = '';
            clearTimeout(state.brandSuggestTimer);
            const query = brandName.value.trim();
            if (query.length < 2) {
                closeBrandAutocomplete();
                return;
            }
            state.brandSuggestTimer = setTimeout(function () {
                loadBrandSuggestions(query);
            }, 180);
        });

        brandName.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeBrandAutocomplete();
                return;
            }

            if (event.key === 'ArrowDown') {
                if (state.brandSuggestions.length) {
                    event.preventDefault();
                    state.brandSuggestionIndex = Math.min(state.brandSuggestionIndex + 1, state.brandSuggestions.length - 1);
                    highlightBrandSuggestion();
                }
                return;
            }

            if (event.key === 'ArrowUp') {
                if (state.brandSuggestions.length) {
                    event.preventDefault();
                    state.brandSuggestionIndex = Math.max(state.brandSuggestionIndex - 1, 0);
                    highlightBrandSuggestion();
                }
                return;
            }

            if (event.key === 'Enter' && state.brandSuggestionIndex >= 0) {
                event.preventDefault();
                selectBrandSuggestion(state.brandSuggestionIndex);
            }
        });

        list.addEventListener('click', function (event) {
            const deleteButton = event.target.closest('[data-brand-delete]');
            if (deleteButton) {
                deleteBrandLink(Number(deleteButton.dataset.brandDelete), presentationCode);
                return;
            }

            const editButton = event.target.closest('[data-brand-edit]');
            if (editButton) {
                editBrandLink(editButton);
            }
        });
    }

    async function loadBrandLinks(presentationCode) {
        try {
            const links = await request('brand_links', { code: presentationCode });
            renderBrandLinks(links);
        } catch (error) {
            const list = els.detail.querySelector('#brand-list');
            if (list) {
                list.innerHTML = '<div class="bnf-empty">Could not load brands.</div>';
            }
            showMessage(error.message, true);
        }
    }

    function renderBrandLinks(links) {
        const list = els.detail.querySelector('#brand-list');
        const count = els.detail.querySelector('#brand-count');
        if (!list || !count) {
            return;
        }

        count.textContent = `${formatNumber(links.length)} linked`;
        if (!links.length) {
            list.innerHTML = '<div class="bnf-empty">No brands linked yet.</div>';
            return;
        }

        list.innerHTML = links.map(function (link) {
            return `
                <article class="brand-card">
                    <div>
                        <h4>${escapeHtml(link.brand_name)}</h4>
                        <p>${escapeHtml([link.manufacturer, link.country].filter(Boolean).join(' / ') || 'No manufacturer details')}</p>
                        <p>${escapeHtml([link.pack_size, link.registration_no].filter(Boolean).join(' / ') || 'No pack details')}</p>
                        ${link.remark ? `<p>${escapeHtml(link.remark)}</p>` : ''}
                    </div>
                    <div class="brand-card-actions">
                        <span class="brand-status ${Number(link.is_active) ? 'active' : 'inactive'}">${Number(link.is_active) ? 'Active' : 'Inactive'}</span>
                        <button class="icon-btn" type="button"
                            data-brand-edit
                            data-id="${escapeAttr(link.id)}"
                            data-brand-id="${escapeAttr(link.brand_id)}"
                            data-brand-name="${escapeAttr(link.brand_name)}"
                            data-manufacturer="${escapeAttr(link.manufacturer || '')}"
                            data-country="${escapeAttr(link.country || '')}"
                            data-pack-size="${escapeAttr(link.pack_size || '')}"
                            data-registration-no="${escapeAttr(link.registration_no || '')}"
                            data-remark="${escapeAttr(link.remark || '')}"
                            data-is-active="${escapeAttr(link.is_active)}"
                            title="Edit brand link">
                            <i class="fas fa-pen"></i>
                        </button>
                        <button class="icon-btn danger" type="button" data-brand-delete="${escapeAttr(link.id)}" title="Delete brand link">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </article>
            `;
        }).join('');
    }

    async function saveBrandLink(presentationCode) {
        const payload = {
            id: els.detail.querySelector('#brand-link-id').value,
            brand_id: els.detail.querySelector('#brand-id').value,
            bnf_presentation_code: presentationCode,
            brand_name: els.detail.querySelector('#brand-name').value,
            manufacturer: els.detail.querySelector('#brand-manufacturer').value,
            country: els.detail.querySelector('#brand-country').value,
            pack_size: els.detail.querySelector('#brand-pack-size').value,
            registration_no: els.detail.querySelector('#brand-registration-no').value,
            remark: els.detail.querySelector('#brand-remark').value,
            is_active: els.detail.querySelector('#brand-active').checked ? 1 : 0
        };

        try {
            const data = await jsonRequest('brand_link_save', payload);
            renderBrandLinks(data.links || []);
            resetBrandForm();
            showMessage('Brand link saved.');
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    async function deleteBrandLink(id, presentationCode) {
        if (!id || !window.confirm('Delete this brand link?')) {
            return;
        }

        try {
            const data = await jsonRequest('brand_link_delete', { id });
            renderBrandLinks(data.links || []);
            resetBrandForm();
            showMessage('Brand link deleted.');
            if (presentationCode) {
                state.activePresentationCode = presentationCode;
            }
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function editBrandLink(button) {
        els.detail.querySelector('#brand-link-id').value = button.dataset.id || '';
        els.detail.querySelector('#brand-id').value = button.dataset.brandId || '';
        els.detail.querySelector('#brand-name').value = button.dataset.brandName || '';
        els.detail.querySelector('#brand-manufacturer').value = button.dataset.manufacturer || '';
        els.detail.querySelector('#brand-country').value = button.dataset.country || '';
        els.detail.querySelector('#brand-pack-size').value = button.dataset.packSize || '';
        els.detail.querySelector('#brand-registration-no').value = button.dataset.registrationNo || '';
        els.detail.querySelector('#brand-remark').value = button.dataset.remark || '';
        els.detail.querySelector('#brand-active').checked = Number(button.dataset.isActive) === 1;
        closeBrandAutocomplete();
        els.detail.querySelector('#brand-name').focus();
    }

    function resetBrandForm() {
        const form = els.detail.querySelector('#brand-form');
        if (!form) {
            return;
        }

        form.reset();
        els.detail.querySelector('#brand-link-id').value = '';
        els.detail.querySelector('#brand-id').value = '';
        els.detail.querySelector('#brand-active').checked = true;
        closeBrandAutocomplete();
    }

    async function loadBrandSuggestions(query) {
        try {
            state.brandSuggestions = await request('brand_suggest', { q: query, limit: 8 });
            state.brandSuggestionIndex = state.brandSuggestions.length ? 0 : -1;
            renderBrandSuggestions();
        } catch (error) {
            closeBrandAutocomplete();
        }
    }

    function renderBrandSuggestions() {
        const panel = els.detail.querySelector('#brand-autocomplete');
        if (!panel) {
            return;
        }

        if (!state.brandSuggestions.length) {
            panel.innerHTML = '<div class="brand-suggestion-empty">No existing brands</div>';
            panel.classList.add('show');
            return;
        }

        panel.innerHTML = state.brandSuggestions.map(function (brand, index) {
            const highlighted = index === state.brandSuggestionIndex ? ' highlight' : '';
            return `
                <button class="brand-suggestion${highlighted}" type="button" data-brand-suggestion="${index}">
                    <strong>${escapeHtml(brand.brand_name)}</strong>
                    <span>${escapeHtml([brand.manufacturer, brand.country].filter(Boolean).join(' / ') || 'No details')}</span>
                </button>
            `;
        }).join('');
        panel.classList.add('show');
        panel.querySelectorAll('.brand-suggestion').forEach(function (button) {
            button.addEventListener('mouseenter', function () {
                state.brandSuggestionIndex = Number(this.dataset.brandSuggestion);
                highlightBrandSuggestion();
            });
            button.addEventListener('click', function () {
                selectBrandSuggestion(Number(this.dataset.brandSuggestion));
            });
        });
    }

    function selectBrandSuggestion(index) {
        const brand = state.brandSuggestions[index];
        if (!brand) {
            return;
        }

        els.detail.querySelector('#brand-id').value = brand.id || '';
        els.detail.querySelector('#brand-name').value = brand.brand_name || '';
        els.detail.querySelector('#brand-manufacturer').value = brand.manufacturer || '';
        els.detail.querySelector('#brand-country').value = brand.country || '';
        closeBrandAutocomplete();
    }

    function highlightBrandSuggestion() {
        const panel = els.detail.querySelector('#brand-autocomplete');
        if (!panel) {
            return;
        }

        panel.querySelectorAll('.brand-suggestion').forEach(function (button) {
            button.classList.toggle('highlight', Number(button.dataset.brandSuggestion) === state.brandSuggestionIndex);
        });
    }

    function closeBrandAutocomplete() {
        state.brandSuggestions = [];
        state.brandSuggestionIndex = -1;
        const panel = els.detail.querySelector('#brand-autocomplete');
        if (panel) {
            panel.classList.remove('show');
            panel.innerHTML = '';
        }
    }

    function renderPagination() {
        els.prev.disabled = state.page <= 1;
        els.next.disabled = state.page >= state.pages;
        els.pageLabel.textContent = `Page ${state.page} of ${state.pages}`;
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
})();
