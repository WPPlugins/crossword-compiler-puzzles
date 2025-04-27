(function (element) {

    var registerBlockType = wp.blocks.registerBlockType;

    var el = wp.element.createElement;

    // Define the SVG icon as a function that returns an element
    var crosswordIcon = function () {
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
    };

    registerBlockType('crossword/crossword-block', {
        title: 'Crossword',
        description: 'Interactive Crossword Compiler puzzle',
        icon: crosswordIcon,
        category: 'common', // The category of the block.
        supports: {
            align: true,         // Enables alignment options (left, center, right, wide, full)
            alignWide: true,     // Enables wide and full-width options
            customClassName: true,
            html: false
        },
        attributes: {
            align: {
                type: "string",
                default: ""
            },
        },
        edit: function (attributes) {

            var el0 = element.createElement('img', {
                className: 'ccpuz_preview_img',
                src: ajax_object.plugin_url + "modules/images/logo.svg"
            });
            var el1 = element.createElement('div', {
                className: 'ccpuz_preview_div',

            }, ['Loading...']);

            var el2 = element.createElement('div', {
                className: 'ccpuz_preview_container'
            }, [el0, el1]);


            if (attributes.isSelected && (jQuery(".ccpuz_preview_img").length <= 0)) {
                ccpuz_show_settings_dialog();
            }

            if (jQuery("iframe.ccpuz_preview_iframe").length <= 0) {
                setTimeout(function () {

                    ccpuz_load_preview();
                    jQuery(".ccpuz_preview_img").on("click", function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        ccpuz_show_settings_dialog();
                    });
                }, 100);
            }

            return el2;
        },

        save() {
            return element.createElement('div', {}, '[crossword]');
        },

        deprecated: [
            {
                save({ attributes }) {
                    return element.createElement('p', {}, '[crossword]');
                },
            },
        ],


    });
})(
    window.wp.element,
);


var CCPUZ_LAST_SHOW = 0;
var CCPUZ_LAST_PREVIEW = 0;

function ccpuz_resizeIframe() {
    // Wait for iframe to load
    let iframe = jQuery(".ccpuz_preview_iframe");
    iframe.on('load', function () {
        try {
            // Get the iframe's document
            var height, iframeDoc = iframe[0].contentDocument || iframe[0].contentWindow.document;

            // Different approaches to get the most accurate height
            if (iframeDoc.body.scrollHeight) {
                // Option 1: Use scrollHeight (most reliable in many cases)
                height = iframeDoc.body.scrollHeight;
            } else {
                // Option 2: Use jQuery to get the height of all content
                height = jQuery(iframeDoc).find('body').outerHeight(true);
            }

            // Add a small buffer to prevent scrollbars (optional)
            height += 20;

            // Set the iframe height
            iframe.height(height);
        } catch (e) {
            console.error("Error resizing iframe:", e);
        }
    });
}

function ccpuz_load_preview() {
    if (new Date().getTime() - CCPUZ_LAST_PREVIEW <= 1500) {
        return;
    }
    CCPUZ_LAST_PREVIEW = new Date().getTime();
    jQuery(".ccpuz_preview_div").css({ "overflow": "hidden" })
        .html('<iframe class="ccpuz_preview_iframe" src = "' + ajax_object.ajax_url 
            + "?action=ccpuz_preview_local&id=" + ccpuz_post_id + "&ccpuz_nonce=" + ajax_object.nonce + '"/>');
    ccpuz_resizeIframe()
}

function ccpuz_show_settings_dialog() {
    if (new Date().getTime() - CCPUZ_LAST_SHOW <= 1500) {
        return;
    }
    CCPUZ_LAST_SHOW = new Date().getTime();
    jQuery.ajax({
        url: ajax_object.ajax_url,
        type: 'POST',
        dataType: 'HTML',  // Keep original dataType as HTML
        data: {
            action: 'ccpuz_get_crossword_mce_from',
            post_id: ccpuz_post_id,
            ccpuz_nonce: ajax_object.nonce
        }
    }).done(function(response) {
        var e = jQuery(response);
        vex.dialog.open({
            message: '',
            input: [
                e.html()
            ].join(''),
            afterOpen: function() {
                var e = jQuery('.vex-dialog-input');
                e.find('#crossword_method').on('change', function() {
                    if (jQuery(this).val() == 'url') {
                        e.find('.ccpuz_file_class').hide();
                        e.find('.ccpuz_url_class').show();
                    }
                    if (jQuery(this).val() == 'local') {
                        e.find('.ccpuz_url_class').hide();
                        e.find('.ccpuz_file_class').show();
                    }
                });
                e.find('#crossword_method').change();
            },
            onSubmit: function(event) {
                var dialog = this;
                event.preventDefault();
                var e = jQuery('.vex-dialog-input');
                jQuery('.vex-dialog-button').attr('disabled', 'disabled');

                var formData = new FormData();
                formData.append('crossword_method', e.find('#crossword_method').val());
                formData.append('action', 'ccpuz_save_crossword_mce_from');
                formData.append('editor', 'gutenberg');
                formData.append('post_id', ccpuz_post_id);
                formData.append('ccpuz_nonce', ajax_object.nonce);
                if (e.find('#crossword_method').val() == 'url') {
                    formData.append('ccpuz_url_upload_field', e.find('#ccpuz_url_upload_field').val())
                } else if (e.find('#crossword_method').val() == 'local') {
                    formData.append('ccpuz_html_file', e.find('#ccpuz_html_file')[0].files[0]);
                    formData.append('ccpuz_js_file', e.find('#ccpuz_js_file')[0].files[0]);
                }
                
                jQuery.ajax({
                    url: ajax_object.ajax_url,
                    data: formData,
                    type: 'POST',
                    dataType: 'html',
                    contentType: false,
                    processData: false
                }).done(function (response) {
                    if (response.indexOf('error') !== -1 || response.indexOf('Error') !== -1) {
                        // Re-enable the buttons
                        jQuery('.vex-dialog-button').removeAttr('disabled');
                        vex.dialog.alert({
                            message: response
                        });
                        return;
                    }
                    ccpuz_load_preview();
                    dialog.close();
                }).fail(function(xhr, status, error) {
                    // Re-enable the buttons
                    jQuery('.vex-dialog-button').removeAttr('disabled');
                    
                    let errorMessage = xhr.responseText || 'An error occurred while processing the crossword.';
                    vex.dialog.alert({
                        message: errorMessage,
                        callback: function() {
                            // Optional: Add any cleanup code here
                        }
                    });
                });
                return false;
            }
        });
    }).fail(function(xhr, status, error) {
        let errorMessage = 'An error occurred while processing the crossword.';
        try {
            // Try to parse error response if it's JSON
            const response = JSON.parse(xhr.responseText);
            if (response.message) {
                errorMessage = response.message;
            }
        } catch(e) {
            // If not JSON, use the raw response text if available
            if (xhr.responseText) {
                errorMessage = xhr.responseText;
            }
        }
        vex.dialog.alert({
            message: errorMessage
        });
    });
}
