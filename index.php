<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BNF Medicine Browser</title>
    <link rel="stylesheet" href="../bmsd/bmsd/bmsd/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/bnf.css?v=20260613-08">
</head>
<body>
    <div id="app">
        <header class="top-bar">
            <a class="brand" href="index.php" aria-label="BNF browser home">
                <img class="brand-logo" src="logo.png" alt="BNF Medicine Browser">
            </a>

            <nav class="top-menu" aria-label="Main navigation">
                <button class="menu-trigger is-active" type="button">
                    <i class="fas fa-capsules"></i>
                    Medicine Name
                </button>
                <button class="menu-trigger" type="button" id="expand-all">
                    <i class="fas fa-folder-tree"></i>
                    Expand
                </button>
                <button class="menu-trigger" type="button" id="collapse-all">
                    <i class="fas fa-compress"></i>
                    Collapse
                </button>
            </nav>

            <div class="user-profile">
                <span>
                    <strong>BNF v90</strong>
                    <small id="data-month">Loading</small>
                </span>
                <span class="profile-icon"><i class="fas fa-book-medical"></i></span>
            </div>
        </header>

        <main class="main-content">
            <section class="bnf-module">
                <div class="bnf-toolbar">
                    <div class="bnf-search-container">
                        <i class="fas fa-search"></i>
                        <input type="search" id="bnf-search" placeholder="Search presentation, product, substance, or BNF code" autocomplete="off">
                        <div class="bnf-autocomplete" id="bnf-autocomplete" role="listbox" aria-label="Search suggestions"></div>
                    </div>
                    <div class="bnf-stats" id="bnf-stats" aria-live="polite">
                        <span>Loading catalogue totals...</span>
                    </div>
                    <div class="bnf-toolbar-actions">
                        <button class="bnf-secondary" type="button" id="clear-search" title="Clear search">
                            <i class="fas fa-xmark"></i>
                            Clear
                        </button>
                        <button class="bnf-primary" type="button" id="refresh-data" title="Refresh data">
                            <i class="fas fa-rotate"></i>
                            Refresh
                        </button>
                    </div>
                </div>

                <div class="bnf-message" id="bnf-message"></div>

                <div class="bnf-explorer">
                    <aside class="bnf-sidebar">
                        <div class="bnf-col-header">
                            <span><i class="fas fa-folder-tree"></i> Folders</span>
                            <span id="tree-count"></span>
                        </div>
                        <div class="bnf-tree" id="bnf-tree">
                            <div class="bnf-empty">Loading chapters...</div>
                        </div>
                    </aside>

                    <section class="bnf-main">
                        <div class="bnf-col-header">
                            <span id="bnf-breadcrumb">All BNF presentations</span>
                            <span id="bnf-item-count"></span>
                        </div>

                        <form class="custom-presentation-form" id="custom-presentation-form" autocomplete="off" hidden>
                            <label>
                                <span>Custom presentation</span>
                                <input type="text" id="custom-presentation-name" placeholder="Hydrogen peroxide 7% solution" required>
                            </label>
                            <label>
                                <span>Code suffix</span>
                                <input type="text" id="custom-presentation-suffix" placeholder="LC07" maxlength="4" required>
                            </label>
                            <button class="bnf-primary" type="submit">
                                <i class="fas fa-plus"></i>
                                Add
                            </button>
                        </form>

                        <div class="bnf-main-grid">
                            <div class="bnf-results" id="bnf-results">
                                <div class="bnf-empty">Choose a folder or search the catalogue.</div>
                            </div>

                            <aside class="bnf-detail" id="bnf-detail">
                                <div class="bnf-detail-empty">
                                    <i class="fas fa-circle-info"></i>
                                    <span>Select a presentation to view its full chapter path.</span>
                                </div>
                            </aside>
                        </div>

                        <div class="bnf-pagination">
                            <button class="bnf-secondary" type="button" id="prev-page">
                                <i class="fas fa-chevron-left"></i>
                                Prev
                            </button>
                            <span id="page-label">Page 1</span>
                            <button class="bnf-secondary" type="button" id="next-page">
                                Next
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </section>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/bnf.js?v=20260613-09"></script>
</body>
</html>
