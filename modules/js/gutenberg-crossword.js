(function (blocks, element, blockEditor, components, compose, wpData) {

    var registerBlockType = blocks.registerBlockType;
    var el = element.createElement;
    var Fragment = element.Fragment;
    var useEffect = element.useEffect;
    var useRef = element.useRef;
    var useState = element.useState;
    var useBlockProps = blockEditor.useBlockProps;
    var Button = components.Button;
    var Modal = components.Modal;
    var Notice = components.Notice;
    var Spinner = components.Spinner;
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

    function resizePreviewIframe(iframeElement) {
        if (!iframeElement) {
            return;
        }

        iframeElement.addEventListener('load', function () {
            try {
                var iframeDoc = iframeElement.contentDocument || (iframeElement.contentWindow && iframeElement.contentWindow.document);
                var height = 0;

                if (!iframeDoc) {
                    return;
                }

                if (iframeDoc.body && iframeDoc.body.scrollHeight) {
                    height = iframeDoc.body.scrollHeight;
                }

                if (!height && iframeDoc.documentElement && iframeDoc.documentElement.scrollHeight) {
                    height = iframeDoc.documentElement.scrollHeight;
                }

                if (!height && iframeDoc.body && iframeDoc.body.getBoundingClientRect) {
                    height = iframeDoc.body.getBoundingClientRect().height;
                }

                if (height) {
                    iframeElement.style.height = (height + 20) + 'px';
                }
            } catch (error) {
                console.error('Error resizing iframe:', error);
            }
        }, { once: true });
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
        previewContainer.innerHTML = '';

        iframeElement = rootElement.ownerDocument.createElement('iframe');
        iframeElement.className = 'ccpuz_preview_iframe';
        iframeElement.src = buildPreviewUrl();
        iframeElement.style.width = '100%';
        iframeElement.setAttribute('frameborder', '0');

        resizePreviewIframe(iframeElement);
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

    function crosswordIcon() {
        return el('svg',
            {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 0 512 512'
            },
            el('path', {
                d: 'M.35.78h510.22V511H.35z',
                stroke: '#221f20',
                strokeLinejoin: 'round',
                strokeWidth: '1.78'
            }),
            el('path', {
                d: 'M23.87,20.55h99.79V118H23.87Zm242.36,0h99.69V118H266.23Zm121.13,0h99.7V118h-99.7ZM23.87,144.94h99.79v97.52H23.87Zm121.23,0h99.69v97.52H145.1Zm242.26,0h99.7v97.52h-99.7ZM145.1,269.43h99.69v97.42H145.1Zm121.13,0h99.69v97.42H266.23ZM23.87,393.83h99.79v97.42H23.87Zm242.36,0h99.69v97.42H266.23Zm121.13,0h99.7v97.42h-99.7Z',
                fill: '#fff',
                fillRule: 'evenodd'
            })
        );
    }

    function widthIcon() {
        return el('svg',
            {
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 0 24 24'
            },
            el('path', {
                d: 'M4 6.75h16v1.5H4v-1.5Zm0 4.5h16v1.5H4v-1.5Zm0 4.5h16v1.5H4v-1.5Z'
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
            var blockProps = useBlockProps({
                className: 'ccpuz_preview_container'
            });
            var rootElementRef = useRef(null);
            var modalBodyRef = useRef(null);
            var autoOpenedRef = useRef(false);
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
            var _useState7 = useState(!!ajax_object.has_saved_puzzle);
            var hasSavedPuzzle = _useState7[0];
            var setHasSavedPuzzle = _useState7[1];
            var _useState8 = useState(false);
            var isWidthMenuOpen = _useState8[0];
            var setIsWidthMenuOpen = _useState8[1];

            blockProps.ref = rootRef;

            useEffect(function () {
                if (hasSavedPuzzle && rootElementRef.current) {
                    loadPreview(rootElementRef.current);
                }
            }, [hasSavedPuzzle, previewVersion]);

            useEffect(function () {
                if (!props.isSelected && isWidthMenuOpen) {
                    setIsWidthMenuOpen(false);
                }
            }, [props.isSelected, isWidthMenuOpen]);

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

            function openSettingsDialog(triggerElement) {
                var formData;
                var contextElement = rootElementRef.current || triggerElement || null;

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

            function handleSettingsTrigger(event) {
                if (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    if (!rootElementRef.current && event.currentTarget && event.currentTarget.closest) {
                        rootElementRef.current = event.currentTarget.closest('.ccpuz_preview_container');
                    }
                }

                openSettingsDialog(event ? event.currentTarget : null);
            }

            function selectCurrentBlock(event) {
                var blockEditorStore;

                if (event) {
                    if (!rootElementRef.current && event.currentTarget && event.currentTarget.closest) {
                        rootElementRef.current = event.currentTarget.closest('.ccpuz_preview_container');
                    }
                }

                if (wpData && wpData.dispatch && props.clientId) {
                    blockEditorStore = wpData.dispatch('core/block-editor');
                    if (blockEditorStore && blockEditorStore.selectBlock) {
                        blockEditorStore.selectBlock(props.clientId);
                    }
                }
            }

            function updateWidth(nextAlign) {
                props.setAttributes({
                    align: nextAlign || ''
                });
            }

            function chooseWidth(event, nextAlign) {
                event.preventDefault();
                event.stopPropagation();
                updateWidth(nextAlign);
                setIsWidthMenuOpen(false);
            }

            function renderWidthOption(value, label) {
                var isActive = props.attributes.align === value || (!props.attributes.align && value === '');

                return el('button', {
                    type: 'button',
                    className: 'ccpuz_width_option' + (isActive ? ' is-active' : ''),
                    role: 'menuitemradio',
                    'aria-checked': isActive ? 'true' : 'false',
                    onClick: function (event) {
                        chooseWidth(event, value);
                    }
                }, label);
            }

            blockProps.onClick = function (event) {
                if (event.target && event.target.closest && event.target.closest('.ccpuz_editor_chrome')) {
                    return;
                }

                selectCurrentBlock(event);
            };

            return el(
                Fragment,
                {},
                el(
                    'div',
                    blockProps,
                    errorMessage && !isModalOpen ? el(Notice, {
                        status: 'error',
                        isDismissible: false
                    }, errorMessage) : null,
                    el('div', {
                        className: 'ccpuz_editor_chrome',
                        onMouseDown: function (event) {
                            event.stopPropagation();
                        },
                        onClick: function (event) {
                            event.stopPropagation();
                        }
                    },
                    el('button', {
                        type: 'button',
                        className: 'ccpuz_preview_button',
                        'aria-label': 'Select crossword block',
                        title: 'Select crossword block',
                        onClick: function (event) {
                            event.preventDefault();
                            event.stopPropagation();
                            selectCurrentBlock(event);
                        }
                    }, el('img', {
                        className: 'ccpuz_preview_img',
                        src: ajax_object.plugin_url + 'modules/images/logo.svg',
                        alt: ''
                    })),
                    props.isSelected ? el('div', {
                        className: 'ccpuz_inline_toolbar'
                    },
                    el('div', {
                        className: 'ccpuz_width_menu_wrap'
                    },
                    el('button', {
                        type: 'button',
                        className: 'ccpuz_inline_button',
                        'aria-expanded': isWidthMenuOpen ? 'true' : 'false',
                        'aria-haspopup': 'menu',
                        'aria-label': 'Width',
                        title: 'Width',
                        onClick: function (event) {
                            event.preventDefault();
                            event.stopPropagation();
                            setIsWidthMenuOpen(!isWidthMenuOpen);
                        }
                    }, widthIcon()),
                    isWidthMenuOpen ? el('div', {
                        className: 'ccpuz_width_menu',
                        role: 'menu'
                    },
                    renderWidthOption('', 'Default width'),
                    renderWidthOption('wide', 'Wide width'),
                    renderWidthOption('full', 'Full width')) : null),
                    el('button', {
                        type: 'button',
                        className: 'ccpuz_inline_button',
                        'aria-label': 'Crossword settings',
                        title: 'Crossword settings',
                        disabled: isLoadingForm || isSaving,
                        onClick: handleSettingsTrigger
                    }, crosswordIcon())) : null),
                    el('div', {
                        className: 'ccpuz_preview_div'
                    }, hasSavedPuzzle ? null : 'Select a crossword URL or upload files to load a preview.')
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

        deprecated: [
            {
                save: function () {
                    return element.createElement('div', {}, '[crossword]');
                }
            },
            {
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
