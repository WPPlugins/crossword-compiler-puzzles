(function (blocks, element, blockEditor, components, compose, wpData) {

    var registerBlockType = blocks.registerBlockType;
    var el = element.createElement;
    var Fragment = element.Fragment;
    var useEffect = element.useEffect;
    var useRef = element.useRef;
    var useState = element.useState;
    var useBlockProps = blockEditor.useBlockProps;
    var BlockControls = blockEditor.BlockControls;
    var Button = components.Button;
    var Modal = components.Modal;
    var Notice = components.Notice;
    var Spinner = components.Spinner;
    var ToolbarGroup = components.ToolbarGroup;
    var ToolbarButton = components.ToolbarButton;
    var useRefEffect = compose && compose.useRefEffect ? compose.useRefEffect : null;

    function getContextWindow(rootElement) {
        if (rootElement && rootElement.ownerDocument && rootElement.ownerDocument.defaultView) {
            return rootElement.ownerDocument.defaultView;
        }

        return window;
    }

    function createFormData(rootElement) {
        var contextWindow = getContextWindow(rootElement);

        if (contextWindow.FormData) {
            return new contextWindow.FormData();
        }

        return new FormData();
    }

    function getPostId() {
        var postId = parseInt(ajax_object.post_id, 10);
        var editorStore;

        if (postId > 0) {
            return postId;
        }

        if (wpData && wpData.select) {
            editorStore = wpData.select('core/editor');
            if (editorStore && editorStore.getCurrentPostId) {
                postId = parseInt(editorStore.getCurrentPostId(), 10);
                if (postId > 0) {
                    ajax_object.post_id = postId;
                    return postId;
                }
            }
        }

        return 0;
    }

    // True when the given block is the one most recently inserted into the
    // editor this session (via the inserter / "+" button), as opposed to a
    // block parsed from the post's saved content on load. Used so that adding a
    // fresh block to a post that already has a saved puzzle still prompts for a
    // new upload instead of silently showing the previously-uploaded puzzle.
    function blockWasJustInserted(clientId) {
        var blockEditorStore;
        var insertedIds;

        if (!clientId || !wpData || !wpData.select) {
            return false;
        }

        try {
            blockEditorStore = wpData.select('core/block-editor');
            if (!blockEditorStore) {
                return false;
            }

            if (blockEditorStore.getLastInsertedBlocksClientIds) {
                insertedIds = blockEditorStore.getLastInsertedBlocksClientIds();
                if (insertedIds && insertedIds.indexOf(clientId) !== -1) {
                    return true;
                }
            }

            if (blockEditorStore.wasBlockJustInserted) {
                return !!blockEditorStore.wasBlockJustInserted(clientId);
            }
        } catch (error) {
            return false;
        }

        return false;
    }

    function requestHtml(rootElement, formData) {
        var contextWindow = getContextWindow(rootElement);
        var fetchFn = contextWindow.fetch ? contextWindow.fetch.bind(contextWindow) : window.fetch.bind(window);

        return fetchFn(ajax_object.ajax_url, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.text().then(function (text) {
                if (!response.ok) {
                    throw new Error(text || 'An error occurred while processing the crossword.');
                }

                return text;
            });
        });
    }

    function buildPreviewUrl() {
        return ajax_object.ajax_url
            + '?action=ccpuz_preview_local&id=' + encodeURIComponent(getPostId())
            + '&ccpuz_nonce=' + encodeURIComponent(ajax_object.nonce);
    }

    function measureIframeHeight(iframeElement) {
        if (!iframeElement) {
            return;
        }

        try {
            var iframeDoc = iframeElement.contentDocument || (iframeElement.contentWindow && iframeElement.contentWindow.document);
            var body = iframeDoc && iframeDoc.body;

            if (!body) {
                return;
            }

            var height = Math.max(body.scrollHeight, body.getBoundingClientRect().height);
            iframeElement.style.height = (Math.ceil(height) + 20) + 'px';
        } catch (error) {
            // The WordPress 7.1 isolated editor can forbid direct child-frame
            // access. Its postMessage height relay will handle that case.
        }
    }

    // WordPress 7.1 serves the editor canvas in an isolated iframe. Its child
    // frames can consequently be cross-origin from the canvas's point of
    // view, even when their URLs appear to share the site's origin. Reading a
    // preview's contentDocument is then forbidden. The preview sends its own
    // measurements with postMessage (see ccpuz_preview_local()); use those
    // whenever they arrive, while retaining the direct measurement above for
    // older WordPress versions and browsers where it is permitted.
    function receivePreviewHeight(iframeElement, event) {
        var data;
        var height;

        if (!iframeElement || event.source !== iframeElement.contentWindow) {
            return;
        }

        data = event.data;
        if (!data || data.type !== 'ccpuz-preview-height') {
            return;
        }

        height = data.height;
        if (typeof height !== 'number' || !isFinite(height) || height < 0) {
            return;
        }

        iframeElement.style.height = (Math.ceil(height) + 20) + 'px';
    }

    // The Crossword Compiler applet draws the puzzle (Raphael/SVG) *after* the
    // iframe's load event fires, so the document keeps growing once load has
    // already happened. Measuring only on load therefore captures a too-short
    // intermediate height (the bug seen when adding a fresh puzzle). Observe the
    // iframe's inner content so we re-measure when the applet finishes drawing
    // and whenever it reflows (alignment/width changes), with a few timed
    // fallbacks for browsers without ResizeObserver or a late first paint.
    function observeIframe(rootElement, iframeElement) {
        var contextWindow = getContextWindow(rootElement);
        var iframeWindow = iframeElement.contentWindow;
        var iframeDoc = null;
        var ResizeObserverCtor = contextWindow.ResizeObserver
            || window.ResizeObserver;
        var observeTarget;

        try {
            iframeDoc = iframeElement.contentDocument || (iframeWindow && iframeWindow.document);
        } catch (error) {
            // The 7.1 isolated editor blocks this access; postMessage supplies
            // height updates instead.
        }
        observeTarget = iframeDoc ? (iframeDoc.body || iframeDoc.documentElement) : null;

        if (ResizeObserverCtor && observeTarget && !iframeElement.ccpuzResizeObserver) {
            iframeElement.ccpuzResizeObserver = new ResizeObserverCtor(function () {
                measureIframeHeight(iframeElement);
            });
            // Observing <body> (auto-height = content height) rather than the
            // iframe element avoids a grow→re-measure→grow feedback loop.
            iframeElement.ccpuzResizeObserver.observe(observeTarget);
        }

        // Clear any timers left from a previous observeIframe on this same
        // element, then schedule fresh fallbacks. IDs are stored so
        // teardownIframe can cancel them when the preview is rebuilt/unmounted.
        if (iframeElement.ccpuzTimers) {
            iframeElement.ccpuzTimers.forEach(function (id) {
                contextWindow.clearTimeout(id);
            });
        }
        iframeElement.ccpuzTimers = [150, 400, 800, 1500].map(function (delay) {
            return contextWindow.setTimeout(function () {
                measureIframeHeight(iframeElement);
            }, delay);
        });
    }

    // Stop the ResizeObserver and cancel the fallback timers attached to a
    // preview iframe before it is detached, so neither keeps firing against an
    // orphaned iframe across repeated re-previews / saves, or after the block
    // is removed. Safe to call more than once on the same element.
    function teardownIframe(rootElement, iframeElement) {
        if (!iframeElement) {
            return;
        }
        if (iframeElement.ccpuzResizeObserver) {
            try {
                iframeElement.ccpuzResizeObserver.disconnect();
            } catch (error) {}
            iframeElement.ccpuzResizeObserver = null;
        }
        if (iframeElement.ccpuzTimers) {
            var contextWindow = getContextWindow(rootElement);
            iframeElement.ccpuzTimers.forEach(function (id) {
                contextWindow.clearTimeout(id);
            });
            iframeElement.ccpuzTimers = null;
        }
        if (iframeElement.ccpuzMessageHandler) {
            getContextWindow(rootElement).removeEventListener('message', iframeElement.ccpuzMessageHandler);
            iframeElement.ccpuzMessageHandler = null;
        }
    }

    function loadPreview(rootElement) {
        var previewContainer;
        var iframeElement;

        if (!rootElement) {
            return;
        }

        previewContainer = rootElement.querySelector('.ccpuz_preview_div');
        if (!previewContainer) {
            return;
        }

        previewContainer.style.overflow = 'hidden';
        // Tear down the previous preview's observer/timers before detaching it.
        teardownIframe(rootElement, previewContainer.querySelector('.ccpuz_preview_iframe'));
        previewContainer.innerHTML = '';

        iframeElement = rootElement.ownerDocument.createElement('iframe');
        iframeElement.className = 'ccpuz_preview_iframe';
        iframeElement.src = buildPreviewUrl();
        iframeElement.style.width = '100%';
        iframeElement.setAttribute('frameborder', '0');
        iframeElement.setAttribute('scrolling', 'no');

        iframeElement.ccpuzMessageHandler = function (event) {
            receivePreviewHeight(iframeElement, event);
        };
        getContextWindow(rootElement).addEventListener('message', iframeElement.ccpuzMessageHandler);

        iframeElement.addEventListener('load', function () {
            measureIframeHeight(iframeElement);
            observeIframe(rootElement, iframeElement);
        });

        previewContainer.appendChild(iframeElement);
    }

    function updateMethodFields(modalBody) {
        var methodField;
        var showUrlFields;
        var urlFields;
        var fileFields;
        var index;

        if (!modalBody) {
            return;
        }

        methodField = modalBody.querySelector('#crossword_method');
        showUrlFields = !methodField || methodField.value === 'url';
        urlFields = modalBody.querySelectorAll('.ccpuz_url_class');
        fileFields = modalBody.querySelectorAll('.ccpuz_file_class');

        for (index = 0; index < urlFields.length; index += 1) {
            urlFields[index].style.display = showUrlFields ? '' : 'none';
        }

        for (index = 0; index < fileFields.length; index += 1) {
            fileFields[index].style.display = showUrlFields ? 'none' : '';
        }
    }

    // A grid icon that inherits the surrounding text colour, so it stays
    // visible both in the inserter and on the (light) block toolbar. The old
    // icon filled its cells with #fff, which rendered invisible on white.
    function crosswordIcon() {
        return el('svg',
            {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 0 24 24',
                width: 24,
                height: 24,
                'aria-hidden': 'true',
                focusable: 'false'
            },
            el('path', {
                d: 'M3 3h18v18H3V3Zm1.5 1.5v4.5h4.5V4.5H4.5Zm6 0v4.5H15V4.5h-4.5Zm6 0v4.5h3V4.5h-3Zm-12 6V15h4.5v-4.5H4.5Zm6 0V15H15v-4.5h-4.5Zm6 0V15h3v-4.5h-3Zm-12 6v3h4.5v-3H4.5Zm6 0v3H15v-3h-4.5Zm6 0v3h3v-3h-3Z',
                fill: 'currentColor',
                fillRule: 'evenodd'
            })
        );
    }

    registerBlockType('crossword/crossword-block', {
        apiVersion: 3,
        title: 'Crossword',
        description: 'Interactive Crossword Compiler puzzle',
        icon: crosswordIcon,
        category: 'common',
        supports: {
            align: true,
            alignWide: true,
            customClassName: true,
            html: false
        },
        attributes: {
            align: {
                type: 'string',
                default: ''
            }
        },
        edit: function (props) {
            var rootElementRef = useRef(null);
            var modalBodyRef = useRef(null);
            var autoOpenedRef = useRef(false);
            var _useState = useState(false);
            var isModalOpen = _useState[0];
            var setIsModalOpen = _useState[1];
            var _useState2 = useState('');
            var formHtml = _useState2[0];
            var setFormHtml = _useState2[1];
            var _useState3 = useState('');
            var errorMessage = _useState3[0];
            var setErrorMessage = _useState3[1];
            var _useState4 = useState(false);
            var isLoadingForm = _useState4[0];
            var setIsLoadingForm = _useState4[1];
            var _useState5 = useState(false);
            var isSaving = _useState5[0];
            var setIsSaving = _useState5[1];
            var _useState6 = useState(0);
            var previewVersion = _useState6[0];
            var setPreviewVersion = _useState6[1];
            // A freshly-inserted block prompts for a puzzle even when the post
            // already has one saved in its meta — otherwise adding a block
            // (e.g. after deleting the old one) would silently show the
            // previously-uploaded puzzle and never offer the upload dialog.
            // Blocks parsed from saved content keep showing the saved puzzle.
            var _useState7 = useState(function () {
                return !!ajax_object.has_saved_puzzle && !blockWasJustInserted(props.clientId);
            });
            var hasSavedPuzzle = _useState7[0];
            var setHasSavedPuzzle = _useState7[1];
            var rootRef = useRefEffect ? useRefEffect(function (node) {
                rootElementRef.current = node;
                if (hasSavedPuzzle) {
                    loadPreview(node);
                }

                return function () {
                    if (rootElementRef.current === node) {
                        rootElementRef.current = null;
                    }
                };
            }, []) : function (node) {
                if (node && rootElementRef.current !== node) {
                    rootElementRef.current = node;
                    if (hasSavedPuzzle) {
                        loadPreview(node);
                    }
                }

                if (!node && rootElementRef.current) {
                    rootElementRef.current = null;
                }
            };
            // Pass our ref *into* useBlockProps so it is merged with the ref
            // Gutenberg uses to register the block node (data-block, focus,
            // contextual toolbar, keyboard delete). Overwriting blockProps.ref
            // instead drops that registration entirely.
            var blockProps = useBlockProps({
                className: 'ccpuz_preview_container',
                ref: rootRef
            });

            useEffect(function () {
                var root = rootElementRef.current;
                if (hasSavedPuzzle && root) {
                    loadPreview(root);
                }
                // Tear down the preview iframe's observer/timers when the block
                // unmounts (or before the next re-preview). The captured `root`
                // is used so teardown still works if the node ref is cleared
                // first during unmount.
                return function () {
                    if (root) {
                        teardownIframe(root, root.querySelector('.ccpuz_preview_iframe'));
                    }
                };
            }, [hasSavedPuzzle, previewVersion]);

            useEffect(function () {
                var methodField;
                var handleMethodChange;

                if (!isModalOpen || !modalBodyRef.current) {
                    return undefined;
                }

                updateMethodFields(modalBodyRef.current);
                methodField = modalBodyRef.current.querySelector('#crossword_method');
                if (!methodField) {
                    return undefined;
                }

                handleMethodChange = function () {
                    updateMethodFields(modalBodyRef.current);
                };

                methodField.addEventListener('change', handleMethodChange);

                return function () {
                    methodField.removeEventListener('change', handleMethodChange);
                };
            }, [isModalOpen, formHtml]);

            function openSettingsDialog() {
                var formData;
                var contextElement = rootElementRef.current || null;

                if (isLoadingForm) {
                    return;
                }

                setIsModalOpen(true);
                setIsLoadingForm(true);
                setErrorMessage('');
                setFormHtml('');

                formData = createFormData(contextElement);
                formData.append('action', 'ccpuz_get_crossword_mce_from');
                formData.append('post_id', getPostId());
                formData.append('ccpuz_nonce', ajax_object.nonce);

                requestHtml(contextElement, formData).then(function (response) {
                    setFormHtml(response);
                    setIsLoadingForm(false);
                }, function (error) {
                    setErrorMessage(error.message || 'An error occurred while loading the crossword settings.');
                    setIsLoadingForm(false);
                });
            }

            // Auto-open the settings dialog the first time an empty block is
            // selected. Blocks that already have a saved puzzle are opened on
            // demand from the toolbar button instead.
            useEffect(function () {
                if (
                    props.isSelected
                    && rootElementRef.current
                    && !autoOpenedRef.current
                    && !hasSavedPuzzle
                    && !isLoadingForm
                    && !isModalOpen
                ) {
                    autoOpenedRef.current = true;
                    openSettingsDialog();
                }
            }, [props.isSelected, hasSavedPuzzle, isLoadingForm, isModalOpen]);

            function closeSettingsDialog() {
                if (isSaving) {
                    return;
                }

                setIsModalOpen(false);
                setErrorMessage('');
            }

            function submitSettingsDialog() {
                var modalBody = modalBodyRef.current;
                var methodField;
                var formData;
                var urlField;
                var htmlFileField;
                var jsFileField;

                if (!modalBody || isSaving || isLoadingForm) {
                    return;
                }

                methodField = modalBody.querySelector('#crossword_method');
                urlField = modalBody.querySelector('#ccpuz_url_upload_field');
                htmlFileField = modalBody.querySelector('#ccpuz_html_file');
                jsFileField = modalBody.querySelector('#ccpuz_js_file');
                formData = createFormData(rootElementRef.current || modalBody);

                setIsSaving(true);
                setErrorMessage('');

                formData.append('crossword_method', methodField ? methodField.value : 'url');
                formData.append('action', 'ccpuz_save_crossword_mce_from');
                formData.append('editor', 'gutenberg');
                formData.append('post_id', getPostId());
                formData.append('ccpuz_nonce', ajax_object.nonce);

                if (methodField && methodField.value === 'local') {
                    if (htmlFileField && htmlFileField.files && htmlFileField.files[0]) {
                        formData.append('ccpuz_html_file', htmlFileField.files[0]);
                    }
                    if (jsFileField && jsFileField.files && jsFileField.files[0]) {
                        formData.append('ccpuz_js_file', jsFileField.files[0]);
                    }
                } else {
                    formData.append('ccpuz_url_upload_field', urlField ? urlField.value : '');
                }

                requestHtml(rootElementRef.current || modalBody, formData).then(function (response) {
                    if (response.indexOf('error') !== -1 || response.indexOf('Error') !== -1) {
                        setErrorMessage(response);
                        setIsSaving(false);
                        return;
                    }

                    setIsSaving(false);
                    setIsModalOpen(false);
                    setFormHtml('');
                    setHasSavedPuzzle(true);
                    setPreviewVersion(function (currentVersion) {
                        return currentVersion + 1;
                    });
                }, function (error) {
                    setErrorMessage(error.message || 'An error occurred while processing the crossword.');
                    setIsSaving(false);
                });
            }

            return el(
                Fragment,
                {},
                el(
                    BlockControls,
                    {},
                    el(
                        ToolbarGroup,
                        {},
                        // A gear (distinct from the block-switcher icon, which
                        // is the block's own crossword grid) so the two toolbar
                        // items aren't confused for duplicates.
                        el(ToolbarButton, {
                            icon: 'admin-settings',
                            label: hasSavedPuzzle ? 'Edit crossword puzzle' : 'Add crossword puzzle',
                            onClick: openSettingsDialog,
                            disabled: isLoadingForm || isSaving
                        })
                    )
                ),
                el(
                    'div',
                    blockProps,
                    errorMessage && !isModalOpen ? el(Notice, {
                        status: 'error',
                        isDismissible: false
                    }, errorMessage) : null,
                    el('div', {
                        className: 'ccpuz_preview_div'
                    }, hasSavedPuzzle ? null : 'Select a crossword URL or upload files to load a preview.'),
                    // While the block is not selected, a transparent overlay sits
                    // over the preview iframe so the first click selects (and
                    // focuses) the block — which is what makes Backspace/Delete
                    // remove it. Once selected the overlay is gone, leaving the
                    // iframe fully interactive so the puzzle can be test-played.
                    (!props.isSelected && hasSavedPuzzle) ? el('div', {
                        className: 'ccpuz_block_overlay',
                        'aria-hidden': 'true'
                    }) : null
                ),
                isModalOpen ? el(
                    Modal,
                    {
                        title: 'Crossword settings',
                        onRequestClose: closeSettingsDialog,
                        shouldCloseOnClickOutside: !isSaving,
                        shouldCloseOnEsc: !isSaving
                    },
                    errorMessage ? el(Notice, {
                        status: 'error',
                        isDismissible: false
                    }, errorMessage) : null,
                    isLoadingForm ? el('div', {
                        className: 'ccpuz_modal_loading'
                    }, el(Spinner)) : el('div', {
                        ref: modalBodyRef,
                        className: 'ccpuz_modal_body',
                        dangerouslySetInnerHTML: {
                            __html: formHtml
                        }
                    }),
                    el('div', {
                        className: 'ccpuz_modal_actions'
                    },
                    el(Button, {
                        isSecondary: true,
                        onClick: closeSettingsDialog,
                        disabled: isSaving
                    }, 'Cancel'),
                    el(Button, {
                        isPrimary: true,
                        onClick: submitSettingsDialog,
                        disabled: isLoadingForm || isSaving,
                        isBusy: isSaving
                    }, 'Save'))
                ) : null
            );
        },

        save: function () {
            var blockProps = useBlockProps && useBlockProps.save ? useBlockProps.save() : {};

            return element.createElement('div', blockProps, '[crossword]');
        },

        // Posts created by older plugin versions stored the shortcode in a bare
        // wrapper with no generated class (`<div>[crossword]</div>` or
        // `<p>[crossword]</p>`). apiVersion: 2 is required on these deprecations:
        // without it they default to apiVersion 1, where the block framework
        // auto-adds the `wp-block-crossword-crossword-block` class to the save
        // root — so they'd serialize *with* a class and never match the bare
        // legacy markup, leaving those old posts showing as "invalid block".
        deprecated: [
            {
                apiVersion: 2,
                save: function () {
                    return element.createElement('div', {}, '[crossword]');
                }
            },
            {
                apiVersion: 2,
                save: function () {
                    return element.createElement('p', {}, '[crossword]');
                }
            }
        ]
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.blockEditor,
    window.wp.components,
    window.wp.compose,
    window.wp.data
);
