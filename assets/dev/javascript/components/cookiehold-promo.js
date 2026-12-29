(function () {
    var isWorking = false;
    var activeModal = null;

    function openModal(modal) {
        if (!modal) {
            return;
        }
        // Portal to document.body so #poststuff / .form-table CSS never leaks into modal typography.
        if (modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
        activeModal = modal;
        var errorBox = modal.querySelector('.js-wps-cookiehold-error');
        if (errorBox) {
            errorBox.hidden = true;
        }
        modal.classList.add('wps-modal--open');
    }

    function closeModal(modal) {
        if (!modal || isWorking) {
            return;
        }
        modal.classList.remove('wps-modal--open');
        if (activeModal === modal) {
            activeModal = null;
        }
    }

    function setWorkingState(modal, working) {
        isWorking = working;
        var confirmBtn = modal.querySelector('.js-wps-cookiehold-confirm');
        var closeButtons = modal.querySelectorAll('.js-wps-cookiehold-close-modal');

        if (confirmBtn) {
            confirmBtn.disabled = working;
            if (working) {
                confirmBtn.classList.add('loading');
                confirmBtn.textContent = modal.getAttribute('data-label-working') || confirmBtn.textContent;
            } else {
                confirmBtn.classList.remove('loading');
                confirmBtn.textContent = modal.getAttribute('data-label-default') || confirmBtn.textContent;
            }
        }

        for (var i = 0; i < closeButtons.length; i++) {
            if (closeButtons[i].tagName === 'BUTTON') {
                closeButtons[i].disabled = working;
            }
        }
    }

    function showModalError(modal, message) {
        var errorBox = modal.querySelector('.js-wps-cookiehold-error');
        var errorText = modal.querySelector('.js-wps-cookiehold-error-text');
        if (errorText) {
            errorText.textContent = message;
        }
        if (errorBox) {
            errorBox.hidden = false;
        }
    }

    function handleInstallSuccess(modal, data) {
        var card = document.querySelector('[data-slot="cookiehold-promo-card"]');
        var outcome = data && data.outcome ? data.outcome : '';

        if (outcome === 'connected') {
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem('wp-statistics-settings-active-tab', 'privacy-settings');
            }
            var current = new URL(window.location.href);
            var target = new URL(window.location.href);
            target.searchParams.set('tab', 'privacy-settings');
            target.hash = 'consent_integration';
            if (current.origin === target.origin && current.pathname === target.pathname && current.search === target.search) {
                window.location.hash = 'consent_integration';
                window.location.reload();
            } else {
                window.location.href = target.toString();
            }
            return;
        }

        setWorkingState(modal, false);
        closeModal(modal);

        if (!card) {
            return;
        }

        var resultBox = card.querySelector('.js-wps-cookiehold-result');
        var resultMessage = card.querySelector('.js-wps-cookiehold-result-message');
        var resultLink = card.querySelector('.js-wps-cookiehold-result-link');
        var installedNote = card.querySelector('.js-wps-cookiehold-installed-note');
        var primaryBtn = card.querySelector('.js-wps-cookiehold-primary');

        var actionLabel = outcome === 'ready_to_import'
            ? (card.getAttribute('data-label-open-import') || 'Open CookieHold import')
            : (card.getAttribute('data-label-open-plugins') || 'Open Plugins');

        if (installedNote) {
            installedNote.hidden = true;
        }

        if (resultBox && resultMessage && resultLink) {
            resultMessage.textContent = (data && data.message) ? data.message : '';
            resultLink.textContent = actionLabel;
            resultLink.setAttribute('href', (data && data.setup_url) ? data.setup_url : '#');
            resultBox.hidden = false;
        }

        if (primaryBtn && data && data.setup_url) {
            var link = document.createElement('a');
            link.className = outcome === 'ready_to_import'
                ? 'wps-button wps-button--primary wps-cookiehold-promo__btn js-wps-cookiehold-primary'
                : 'wps-button wps-button--default wps-cookiehold-promo__btn js-wps-cookiehold-primary';
            link.setAttribute('href', data.setup_url);
            link.textContent = actionLabel;
            primaryBtn.parentNode.replaceChild(link, primaryBtn);
        }
    }

    document.addEventListener('click', function (event) {
        var openTrigger = event.target.closest('.js-wps-cookiehold-open-modal');
        if (openTrigger) {
            event.preventDefault();
            var modalId = openTrigger.getAttribute('data-modal-id');
            if (modalId) {
                openModal(document.getElementById(modalId));
            }
            return;
        }

        var closeTrigger = event.target.closest('.js-wps-cookiehold-close-modal');
        if (closeTrigger) {
            event.preventDefault();
            closeModal(closeTrigger.closest('.wps-cookiehold-modal'));
            return;
        }

        var confirmBtn = event.target.closest('.js-wps-cookiehold-confirm');
        if (confirmBtn) {
            event.preventDefault();
            if (isWorking) {
                return;
            }

            var modal = confirmBtn.closest('.wps-cookiehold-modal');
            if (!modal) {
                return;
            }

            var ajaxUrl = modal.getAttribute('data-ajax-url');
            var nonce = modal.getAttribute('data-nonce');
            var genericError = modal.getAttribute('data-label-generic-error') || 'Could not install CookieHold right now.';

            setWorkingState(modal, true);
            var errorBox = modal.querySelector('.js-wps-cookiehold-error');
            if (errorBox) {
                errorBox.hidden = true;
            }

            jQuery.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'wp_statistics_install_cookiehold',
                    wps_nonce: nonce
                },
                timeout: 120000,
                success: function (response) {
                    if (response && response.success && response.data) {
                        handleInstallSuccess(modal, response.data);
                        return;
                    }
                    setWorkingState(modal, false);
                    var msg = (response && response.data && response.data.message) ? response.data.message : genericError;
                    showModalError(modal, msg);
                },
                error: function (xhr) {
                    setWorkingState(modal, false);
                    var msg = genericError;
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        msg = xhr.responseJSON.data.message;
                    }
                    showModalError(modal, msg);
                }
            });
            return;
        }

        var dismissBtn = event.target.closest('.js-wps-cookiehold-dismiss');
        if (dismissBtn) {
            event.preventDefault();
            var card = dismissBtn.closest('.wps-cookiehold-promo');
            if (!card) {
                return;
            }

            var dismissUrl = card.getAttribute('data-ajax-url');
            var dismissNonce = card.getAttribute('data-nonce');
            card.hidden = true;

            if (dismissUrl && dismissNonce) {
                jQuery.ajax({
                    url: dismissUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'wp_statistics_dismiss_cookiehold_promo',
                        wps_nonce: dismissNonce
                    },
                    timeout: 15000
                });
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && activeModal) {
            closeModal(activeModal);
        }
    });
})();
