document.addEventListener("DOMContentLoaded", () => {
    const orderBtn = document.querySelector(".order_btn");
    if (!orderBtn) return;
    const quoteStatus = document.getElementById('checkout-quote-status');
    const loadingLabel = orderBtn.textContent;
    const confirmLabel = orderBtn.dataset.confirmLabel;
    let submitting = false;

    function renderOrderButton() {
        const loading = cartQuoteState === 'loading';
        orderBtn.disabled = loading || submitting;
        orderBtn.setAttribute('aria-busy', String(orderBtn.disabled));
        orderBtn.textContent = submitting ? cartLabels.processing_btn : loading ? loadingLabel : confirmLabel;
        const message = cartQuoteState === 'failed' ? quoteStatus.dataset.retryMessage : '';
        if (quoteStatus.textContent !== message) quoteStatus.textContent = message;
    }

    function restoreOrderButton() {
        submitting = false;
        renderOrderButton();
    }

    window.addEventListener('cartQuoteStateChanged', renderOrderButton);
    renderOrderButton();

    const branchPicker = document.getElementById('checkout-branch');
    const zonePicker = document.getElementById('checkout-shipping-zone');
    const guestAddress = document.getElementById('checkout-guest-address');
    const renderBranchDetails = () => {
        const option = branchPicker.selectedOptions[0];
        document.getElementById('checkout-branch-details').textContent = [option.dataset.address, option.dataset.phone].filter(Boolean).join(' · ');
        document.getElementById('checkout-branch-status').textContent = '';
    };
    if (branchPicker) {
        renderBranchDetails();
        branchPicker.addEventListener('change', () => {
            renderBranchDetails();
            updateTotalPrice();
        });
    }
    const modal = document.getElementById('modal-add-address');
    const layer = document.querySelector(".layer");
    let errorRedirectUrl = null;
    const errorModal = document.getElementById('modal-error');
    const closeErrorBtn = document.getElementById('btn-close-checkout-error');
    if (closeErrorBtn && errorModal) {
        closeErrorBtn.addEventListener('click', () => {
            errorModal.classList.remove('modal_active');
            if (layer) layer.classList.remove('layer_active');
            if (errorRedirectUrl) {
                window.location.href = errorRedirectUrl;
            }
        });
    }
    function showCheckoutError(msg, redirectUrl = null) {
        errorRedirectUrl = redirectUrl;
        const errText = document.getElementById('checkout-error-text');
        if (errText) errText.textContent = msg;
        if (errorModal) errorModal.classList.add('modal_active');
        if (layer) layer.classList.add('layer_active');
    }
    const addressDiv = document.querySelector('.item_payment.address');
    const editModal = document.getElementById('modal-edit-address');
    const fields = {
        full_name: 'input_user', phone: 'input_tel', address_line1: 'input_address_street',
        address_line2: 'input_address_unit', city: 'input_address_city',
        governorate: 'input_address_boycott', zip_code: 'input_address_postal'
    };
    let address = null;
    try {
        address = JSON.parse(document.getElementById('checkout-saved-address')?.textContent || 'null');
        if (!address || typeof address.full_name !== 'string' || !address.full_name) address = null;
    } catch {
        address = null;
    }

    const validatedAddressModals = new WeakSet();

    function zoneGovernorate() {
        const zone = zonePicker?.selectedOptions[0];
        return zone ? (document.documentElement.lang === 'en' ? zone.dataset.governorateEn : zone.dataset.governorateAr) : null;
    }

    function syncZoneAddress() {
        const governorate = zoneGovernorate();
        if (governorate !== null) {
            if (address) address.governorate = governorate;
            renderAddress();
        }
    }

    if (zonePicker) {
        const savedZone = [...zonePicker.options].find(zone => address && [zone.dataset.governorateAr, zone.dataset.governorateEn].includes(address.governorate));
        if (savedZone) zonePicker.value = savedZone.value;
        syncZoneAddress();
        updateTotalPrice();
        zonePicker.addEventListener('change', () => {
            syncZoneAddress();
            document.getElementById('checkout-shipping-zone-status').textContent = '';
            updateTotalPrice();
        });
    }

    function addressInputs(target, editing) {
        return Object.entries(fields).map(([key, css]) => [key, target.querySelector('.' + css + (editing ? '_change' : ''))]);
    }

    function updateAddressField(input, showError) {
        const missing = showError && input.required && input.value.trim() === '';
        if (missing) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
        return missing;
    }

    function openAddressModal(editing) {
        const target = editing ? editModal : modal;
        validatedAddressModals.delete(target);
        for (const [key, input] of addressInputs(target, editing)) {
            input.value = address?.[key] ?? '';
            if (key === 'governorate' && zonePicker) {
                input.value = zoneGovernorate() ?? '';
                input.readOnly = true;
            }
            updateAddressField(input, false);
        }
        target.classList.add('modal_active');
        layer.classList.add('layer_active');
    }

    function renderAddress() {
        const template = document.getElementById(address ? 'checkout-address-filled' : 'checkout-address-empty');
        if (!addressDiv || !template) return;
        const fragment = template.content.cloneNode(true);
        for (const node of fragment.querySelectorAll('[data-address]')) {
            node.textContent = String(address?.[node.dataset.address] ?? '');
        }
        fragment.querySelector('[data-edit-address]').addEventListener('click', () => openAddressModal(Boolean(address)));
        addressDiv.replaceChildren(fragment);
    }

    function bindAddressSave(buttonId, target, editing) {
        const inputs = addressInputs(target, editing);
        for (const [, input] of inputs) {
            input.addEventListener('input', () => updateAddressField(input, validatedAddressModals.has(target)));
        }
        document.getElementById(buttonId)?.addEventListener('click', event => {
            event.preventDefault();
            validatedAddressModals.add(target);
            const next = {};
            let valid = true;
            for (const [key, input] of inputs) {
                next[key] = input.value.trim();
                if (updateAddressField(input, true)) valid = false;
            }
            if (!valid) return;
            address = next;
            target.classList.remove('modal_active');
            layer.classList.remove('layer_active');
            renderAddress();
        });
    }

    if (!guestAddress) {
        bindAddressSave('btn-save-address', modal, false);
        bindAddressSave('btn-update-address', editModal, true);
    }
    document.getElementById('btn-cancel-edit')?.addEventListener('click', () => {
        editModal.classList.remove('modal_active');
        layer.classList.remove('layer_active');
    });
    document.querySelectorAll('.close_modal').forEach(button => {
        button.addEventListener('click', () => {
            button.closest('.container_modal')?.classList.remove('modal_active');
            layer?.classList.remove('layer_active');
        });
    });
    renderAddress();

    const submitOrder = event => {
            event.preventDefault();
            if (orderBtn.disabled) return;
            
            if (!guestAddress && !address) {
                openAddressModal(false);
                return;
            }

            const cartItems = cartItemsForQuote();
            if (cartItems.length === 0) {
                showCheckoutError(cartLabels.cart_empty_alert, "/products");
                return;
            }
            const selectedPaymentMethod = cartPaymentMethod();
            const branchId = cartBranchId();
            const shippingZoneId = cartShippingZoneId();
            if (!currentCartQuote || currentCartQuote.payment_method !== selectedPaymentMethod || (branchId && Number(branchId) !== currentCartQuote.branch_id)
                || (shippingZoneId && Number(shippingZoneId) !== currentCartQuote.shipping_zone_id)) {
                requestCartQuote();
                return;
            }

            submitting = true;
            renderOrderButton();

            const formData = guestAddress ? new FormData(guestAddress) : new FormData();
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            formData.append("csrf_token", csrfToken);
            formData.append("ajax_checkout", "1");
            if (!guestAddress) {
                for (const key of Object.keys(fields)) formData.append(key, address[key] ?? '');
            }
            formData.append("payment_method", selectedPaymentMethod);
            if (branchId) formData.append("branch_id", branchId);
            if (shippingZoneId) formData.append("shipping_zone_id", shippingZoneId);
            formData.append("quoted_total", currentCartQuote.total);
            if (activeCoupon) {
                formData.append("applied_promo_code", activeCoupon.code);
            }

            formData.append("products", JSON.stringify(cartItems));

            fetch("/checkout/process", {
                method: "POST",
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: formData
            })
                .then(async res => {
                    const text = await res.text();
                    try {
                        const data = JSON.parse(text);
                        if (data.success) {
                            if (Number.isSafeInteger(data.payment_order_id) && data.payment_order_id > 0) {
                                const paymentForm = document.createElement('form');
                                paymentForm.method = 'POST';
                                paymentForm.action = '/payment/pay';
                                for (const [name, value] of Object.entries({ order_id: data.payment_order_id, csrf_token: csrfToken })) {
                                    const field = document.createElement('input');
                                    field.type = 'hidden';
                                    field.name = name;
                                    field.value = value;
                                    paymentForm.append(field);
                                }
                                document.body.append(paymentForm);
                                paymentForm.submit();
                            } else {
                                localStorage.removeItem("cards");
                                localStorage.removeItem("total_Price");
                                localStorage.removeItem("activeCoupon");

                                window.location.assign(data.redirect);
                            }
                        } else {
                            showCheckoutError((data.error || data.message || cartLabels.checkout_unavailable) + (data.reference ? ' (' + data.reference + ')' : ''));
                            if (res.status === 422) requestCartQuote();
                            restoreOrderButton();
                        }
                    } catch (e) {
                        console.error("Invalid checkout response");
                        showCheckoutError(cartLabels.checkout_unavailable);
                        restoreOrderButton();
                    }
                })
                .catch(() => {
                    showCheckoutError(cartLabels.promo_connection_error);
                    restoreOrderButton();
                });
    };
    if (guestAddress) {
        guestAddress.addEventListener('submit', submitOrder);
    } else {
        orderBtn.addEventListener('click', submitOrder);
    }
});
