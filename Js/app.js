const cartLabels = window.STORE_CART_LABELS;
const storeCurrency = cartLabels.currency_egp;

const navMenu = document.getElementById('nav-menu');
const navToggle = document.getElementById('nav-toggle');
const navClose = document.getElementById('menu-close');
const navBackdrop = document.getElementById('mobile-nav-backdrop');

if (navMenu && navToggle) {
    function setNavOpen(open, restoreFocus = false) {
        navMenu.classList.toggle('show_menu', open);
        navBackdrop?.classList.toggle('active', open);
        navToggle.setAttribute('aria-expanded', String(open));
        if (open) navClose?.focus();
        if (restoreFocus) navToggle.focus();
    }

    navToggle.addEventListener('click', () => setNavOpen(!navMenu.classList.contains('show_menu')));
    navClose?.addEventListener('click', () => setNavOpen(false, true));
    navBackdrop?.addEventListener('click', () => setNavOpen(false, true));
    navMenu.addEventListener('click', event => {
        if (event.target.closest('a[href], .mob-btn')) setNavOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && navMenu.classList.contains('show_menu')) setNavOpen(false, true);
    });
}

const pendingSubmissions = new Map();
document.addEventListener('submit', event => {
    if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;
    const form = event.target;
    if (pendingSubmissions.has(form)) {
        event.preventDefault();
        return;
    }

    const submitter = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
    const busy = form.getAttribute('aria-busy');
    const disabled = submitter?.disabled;
    const ariaDisabled = submitter?.getAttribute('aria-disabled');
    function restore() {
        if (busy === null) form.removeAttribute('aria-busy');
        else form.setAttribute('aria-busy', busy);
        if (!submitter) return;
        submitter.disabled = disabled;
        if (ariaDisabled === null) submitter.removeAttribute('aria-disabled');
        else submitter.setAttribute('aria-disabled', ariaDisabled);
    }

    const timer = window.setTimeout(() => {
        if (event.defaultPrevented) {
            pendingSubmissions.delete(form);
            return;
        }
        form.setAttribute('aria-busy', 'true');
        if (submitter) {
            submitter.setAttribute('aria-disabled', 'true');
            if (!submitter.name) submitter.disabled = true;
        }
    }, 0);
    pendingSubmissions.set(form, { timer, restore });
});

window.addEventListener('pageshow', () => {
    for (const { timer, restore } of pendingSubmissions.values()) {
        window.clearTimeout(timer);
        restore();
    }
    pendingSubmissions.clear();
});

document.addEventListener("DOMContentLoaded", function() {
    const profileBtn = document.getElementById('profile-btn');
    const profileMenu = document.getElementById('profile-menu');
    const notifBtn = document.getElementById('notif-btn');
    const notifMenu = document.getElementById('notif-menu');

    const setProfileMenuOpen = (open) => {
        profileMenu.style.display = open ? 'block' : 'none';
        profileBtn.setAttribute('aria-expanded', String(open));
    };

    const setNotificationMenuOpen = (open) => {
        if (notifBtn && notifMenu) {
            notifMenu.hidden = !open;
            notifBtn.setAttribute('aria-expanded', String(open));
        }
    };
    
    if(profileBtn && profileMenu) {
        profileBtn.addEventListener('click', function(event) {
            event.stopPropagation();
            setNotificationMenuOpen(false);
            setProfileMenuOpen(profileBtn.getAttribute('aria-expanded') !== 'true');
        });
    }

    document.addEventListener('click', (event) => {
        if (profileMenu && profileBtn && !profileMenu.contains(event.target) && !profileBtn.contains(event.target)) {
            setProfileMenuOpen(false);
        }
        if (notifMenu && notifBtn && !notifMenu.contains(event.target) && !notifBtn.contains(event.target)) {
            setNotificationMenuOpen(false);
        }
    });

    if (!notifBtn || !notifMenu) return;

    const notifBadge = document.getElementById('notif-badge');
    const markAllReadBtn = document.getElementById('mark-all-read-btn');
    const bellIcon = notifBtn.querySelector('.fa-bell');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const updateUnreadCount = (count) => {
        notifBadge.textContent = count > 99 ? '99+' : String(count);
        notifBadge.hidden = count === 0;
        markAllReadBtn.hidden = count === 0;
        bellIcon.classList.toggle('fa-solid', count > 0);
        bellIcon.classList.toggle('fa-regular', count === 0);
    };

    const setItemRead = (item) => {
        item.dataset.isRead = '1';
        item.classList.remove('is-unread');
    };

    const postRead = async (action, body) => {
        try {
            const response = await fetch('/api/notifications/' + action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(body),
                keepalive: true
            });
            if (!response.ok) return null;
            const data = await response.json();
            return data.success && Number.isInteger(data.unread_count) ? data : null;
        } catch {
            return null;
        }
    };

    notifBtn.addEventListener('click', () => setNotificationMenuOpen(notifMenu.hidden));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !notifMenu.hidden) {
            setNotificationMenuOpen(false);
            notifBtn.focus();
        }
    });

    const openNotification = async (event) => {
        const item = event.target.closest('.notif-item');
        if (!item || item.dataset.isRead !== '0' || event.defaultPrevented) return;

        const followInCurrentTab = event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
        if (followInCurrentTab) event.preventDefault();

        const result = await postRead('mark-read', { id: Number(item.dataset.notifId) });
        if (result && item.dataset.isRead === '0') {
            setItemRead(item);
            updateUnreadCount(result.unread_count);
        }
        if (followInCurrentTab && item instanceof HTMLAnchorElement) window.location.assign(item.href);
    };

    notifMenu.addEventListener('click', openNotification);
    notifMenu.addEventListener('auxclick', (event) => {
        if (event.button === 1) openNotification(event);
    });

    markAllReadBtn.addEventListener('click', async () => {
        markAllReadBtn.disabled = true;
        const result = await postRead('mark-all-read', {});
        markAllReadBtn.disabled = false;
        if (result) {
            notifMenu.querySelectorAll('.notif-item.is-unread').forEach(setItemRead);
            updateUnreadCount(result.unread_count);
            notifBtn.focus();
        }
    });
});

const cartTriggers = document.querySelectorAll("[data-cart-open]");
const cartBadges = document.querySelectorAll(".cart_count");
const cart = document.getElementById("cart-drawer");
const cartClose = document.querySelector("#cart-close");
const addCartBtn = document.querySelectorAll(".card_btn");
const cartContent = document.querySelector(".cart_content");
const total = document.querySelector(".total");
const btnBuy = document.querySelector(".btn_buy");
const cartEmpty = document.querySelector(".cart_empty");
const promoSection = document.getElementById("promo-section");
let activeCoupon = null;
let currentCartQuote = null;
let cartQuoteState = 'idle';
let quoteTimer;
let quoteRequest;
try {
    const savedCoupon = JSON.parse(localStorage.getItem('activeCoupon'));
    if (promoSection && typeof savedCoupon?.code === 'string') activeCoupon = savedCoupon;
    if (!promoSection) localStorage.removeItem('activeCoupon');
} catch {
    localStorage.removeItem('activeCoupon');
}

if (cart && cartClose) {
    let cartOpener = null;

    function setCartOpen(open) {
        cart.classList.toggle("showCart", open);
        cart.inert = !open;
        cartTriggers.forEach(trigger => trigger.setAttribute("aria-expanded", String(open)));
        const focusTarget = open ? cartClose : (navMenu?.contains(cartOpener) ? navToggle : cartOpener);
        focusTarget?.focus({ preventScroll: true });
    }

    cartTriggers.forEach(trigger => trigger.addEventListener("click", () => {
        cartOpener = trigger;
        setCartOpen(true);
    }));
    cartClose.addEventListener("click", () => setCartOpen(false));
    cartEmpty?.addEventListener("click", () => setCartOpen(false));
    document.addEventListener("keydown", event => {
        if (event.key === "Escape" && !cart.inert) setCartOpen(false);
    });
}

let arrayOfCards = [];
try {
    const storedCards = JSON.parse(localStorage.getItem("cards"));
    if (Array.isArray(storedCards)) arrayOfCards = storedCards.filter(card => card && typeof card === 'object');
} catch {
    localStorage.removeItem("cards");
}

const cartItemsById = new Map(arrayOfCards.map(card => [cartKey(card.id, card.variant_id), card]));
let stockLimitsChanged = false;
addCartBtn.forEach((btn) => {
    btn.dataset.addToCartLabel = btn.textContent;
    const card = cartItemsById.get(cartButtonKey(btn));
    const maxStock = parseStockLimit(btn.getAttribute('data-stock'));
    if (card && maxStock !== null && card.maxStock !== maxStock) {
        card.maxStock = maxStock;
        stockLimitsChanged = true;
    }
});
if (stockLimitsChanged) addToLocaleStorage(arrayOfCards);

if (cartContent && total && btnBuy && cartEmpty) {
    if (localStorage.getItem("cards")) addToCart();
    if (cartContent.children.length !== 0) {
        total.style.display = "flex";
        btnBuy.style.display = "block";
        cartEmpty.style.display = "none";
        if(promoSection) promoSection.style.display = "block";
    }
    
    cartContent.addEventListener("click", (e) => {
        if (e.target.classList.contains("cart_remove")) {
            const cartBox = e.target.parentElement.parentElement;
            const cardId = cartBox.getAttribute("data-id");
            cartBox.remove();
            deleteCardWith(cardId);
            updateCartButtons(cardId, false);
            if (cartContent.children.length === 0) {
                total.style.display = "none";
                btnBuy.style.display = "none";
                cartEmpty.style.display = "block";
                if(promoSection) promoSection.style.display = "none";
            }
            updateCartCount(arrayOfCards);
            updateTotalPrice();
        }
    });
}

addCartBtn.forEach((btn) => {
    btn.addEventListener("click", (event) => {
        if (btn.disabled) return;
        const maxStock = parseStockLimit(btn.getAttribute('data-stock'));
        if (maxStock !== null && maxStock <= 0) return;

        const cardId = btn.dataset.id;
        const key = cartButtonKey(btn);
        if (btn.classList.contains("done") || cartItemsById.has(key)) return;

        const myCard = event.target.closest(".card") || event.target.closest(".product_details_section");
        const cardImgSrc = myCard.querySelector(".card_image") ? myCard.querySelector(".card_image").src : (myCard.querySelector("#mainProductImage") ? myCard.querySelector("#mainProductImage").src : "");
        const cardTitle = myCard.querySelector(".card_title").textContent;
        addCardToArray(cardImgSrc, cardTitle, cardId, maxStock, btn.dataset.variantId, btn.dataset.variantLabel);
        updateCartButtons(key, true);
        if(total && btnBuy && cartEmpty){
            total.style.display = "flex";
            btnBuy.style.display = "block";
            cartEmpty.style.display = "none";
            if(promoSection) promoSection.style.display = "block";
        }
    });
    if (cartItemsById.has(cartButtonKey(btn))) {
        setCartButtonAdded(btn, true);
    }
});

function cartKey(id, variantId) {
    return String(id) + ':' + (variantId || '0');
}

function cartButtonKey(button) {
    return cartKey(button.dataset.id, button.dataset.variantId);
}

document.querySelectorAll('[data-variant-picker]').forEach(picker => {
    const section = picker.closest('.product_details_section');
    const add = section.querySelector('button.card_btn');
    const stock = picker.querySelector('[data-variant-stock]');
    const price = section.querySelector('[data-variant-price]');
    const original = section.querySelector('[data-variant-original]');
    const chips = section.querySelectorAll('[data-variant-branch]');
    const options = picker.querySelectorAll('[data-variant-option]');
    const variants = JSON.parse(picker.querySelector('script').textContent);
    const selected = {};
    const initialPrice = price.textContent;
    const initialOriginal = original.textContent;
    const initialOriginalHidden = original.hidden;
    const money = cents => window.formatMoneyNumber(cents / 100) + ' ' + picker.dataset.currency;

    function renderSelection() {
        const choices = Object.entries(selected);
        const matches = (variant, ignore = null) => choices.every(([group, value]) => group === ignore || variant.options[group] === value);
        const variant = variants.find(row => Object.keys(row.options).length === choices.length && matches(row));
        options.forEach(option => {
            const { variantGroup: group, variantOption: value } = option.dataset;
            const pressed = selected[group] === value;
            const matching = variants.filter(row => row.options[group] === value && matches(row, group));
            option.disabled = !pressed && !matching.some(row => row.stock > 0);
            if (option.tagName === 'BUTTON') option.setAttribute('aria-pressed', String(pressed));
        });
        price.textContent = variant ? money(variant.price) : initialPrice;
        original.textContent = variant?.original != null ? money(variant.original) : initialOriginal;
        original.hidden = variant ? variant.original == null : initialOriginalHidden;
        const quantity = variant?.stock ?? 0;
        const availability = amount => amount > 0 ? picker.dataset.stockLabel.replace(/%[0-9$]*d/, amount) : picker.dataset.out;
        stock.textContent = variant ? availability(quantity) : picker.dataset.select;
        stock.classList.toggle('stock-badge-in', quantity > 0);
        stock.classList.toggle('stock-badge-out', Boolean(variant) && quantity <= 0);
        chips.forEach(chip => {
            chip.hidden = !variant;
            const amount = variant?.branches[chip.dataset.variantBranch] ?? 0;
            chip.querySelector('span').textContent = availability(amount);
            chip.classList.toggle('stock-badge-in', amount > 0);
            chip.classList.toggle('stock-badge-out', amount <= 0);
        });
        add.disabled = quantity <= 0;
        add.dataset.stock = String(quantity);
        add.classList.remove('done');
        add.textContent = variant ? (quantity > 0 ? picker.dataset.add : picker.dataset.out) : picker.dataset.select;
        if (variant) {
            add.dataset.variantId = variant.id;
            add.dataset.variantLabel = variant.label;
            const existing = cartItemsById.get(cartButtonKey(add));
            if (existing) {
                existing.maxStock = quantity;
                addToLocaleStorage(arrayOfCards);
            }
        } else {
            delete add.dataset.variantId;
            delete add.dataset.variantLabel;
        }
        add.dataset.addToCartLabel = picker.dataset.add;
        setCartButtonAdded(add, cartItemsById.has(cartButtonKey(add)));
    }

    function select(group, value) {
        if (!value) {
            delete selected[group];
        } else {
            selected[group] = value;
        }
        renderSelection();
    }

    picker.querySelectorAll('button[data-variant-option]').forEach(button => button.addEventListener('click', () => {
        const { variantGroup: group, variantOption: value } = button.dataset;
        select(group, selected[group] === value ? '' : value);
    }));
    picker.querySelectorAll('[data-variant-select]').forEach(dropdown => dropdown.addEventListener('change', () => {
        select(dropdown.dataset.variantSelect, dropdown.value);
    }));
    renderSelection();
});

function parseStockLimit(rawStock) {
    const stock = parseInt(rawStock, 10);
    return Number.isNaN(stock) ? null : stock;
}

function setCartButtonAdded(btn, added) {
    if (btn.disabled) return;
    btn.classList.toggle("done", added);
    btn.textContent = added ? cartLabels.cart_added : btn.dataset.addToCartLabel;
}

function updateCartButtons(cardId, added) {
    addCartBtn.forEach((btn) => {
        if (cartButtonKey(btn) === cardId) setCartButtonAdded(btn, added);
    });
}

function addCardToArray(cardImgSrc, cardTitle, cardId, maxStock, variantId, variantLabel) {
    const cardData = {
        id: cardId,
        src: cardImgSrc,
        title: cardTitle,
        maxStock,
        number: 1,
        completed: false,
        ...(variantId ? { variant_id: variantId, variant_label: variantLabel } : {}),
    };
    arrayOfCards.push(cardData);
    cartItemsById.set(cartKey(cardId, variantId), cardData);
    addToCart();
    addToLocaleStorage(arrayOfCards);
}

function addToCart() {
    if(!cartContent) return;
    cartContent.innerHTML = "";
    arrayOfCards.forEach((card) => {
        const maxStock = parseStockLimit(card.maxStock);
        const isAtStockLimit = (quantity) => maxStock !== null && quantity >= maxStock;
        const quantity = positiveProductInteger(card.number, 1);
        const cartBox = document.createElement("div");
        cartBox.className = "cart_box";
        cartBox.setAttribute("data-id", cartKey(card.id, card.variant_id));
        cartBox.innerHTML = `
        <img class="cart_img">
        <div class="cart_detail">
        <p class="cart_product_title"></p>
        <small class="cart-variant-label" hidden></small>
        <span class="cart_price"></span>
        <div class="cart_quantity">
            <button id="increment">+</button>
            <span class="number"></span>
            <button id="decrement">-</button>
        </div>
        <i class="fa-solid fa-trash cart_remove"></i>
        </div>
    `;
        cartBox.querySelector(".cart_price").textContent = "—";
        cartContent.appendChild(cartBox);
        const cartQuantity = cartBox.querySelector(".cart_quantity");
        const numberElement = cartBox.querySelector(".number");
        const incrementBtn = cartBox.querySelector("#increment");
        const decrementBtn = cartBox.querySelector("#decrement");
        cartBox.querySelector(".cart_img").src = safeProductImageUrl(card.src);
        cartBox.querySelector(".cart_product_title").textContent = String(card.title ?? '');
        const variantLabel = cartBox.querySelector('.cart-variant-label');
        variantLabel.hidden = !card.variant_label;
        variantLabel.textContent = card.variant_label ?? '';
        numberElement.textContent = quantity;
        incrementBtn.setAttribute('aria-disabled', String(isAtStockLimit(quantity)));
        decrementBtn.style.color = quantity > 1 ? "#333" : "#999";
        cartQuantity.addEventListener("click", (e) => {
            let quantity = Number(numberElement.textContent);
            
            if (e.target.id === "decrement" && quantity > 1) {
                quantity--;
            } else if (e.target.id === "increment" && !isAtStockLimit(quantity)) {
                quantity++;
            } else {
                return;
            }
            
            numberElement.textContent = quantity;
            incrementBtn.setAttribute('aria-disabled', String(isAtStockLimit(quantity)));
            decrementBtn.style.color = quantity > 1 ? "#333" : "#999";
            card.number = quantity;
            addToLocaleStorage(arrayOfCards);
            updateTotalPrice();
        });
    });
    updateCartCount(arrayOfCards);
    updateTotalPrice();
    arrayOfCards.forEach((e) => {
        if (e.completed === false) {
            e.completed = true;
        }
    });
}

function addToLocaleStorage(arrayOfCards) {
    window.localStorage.setItem("cards", JSON.stringify(arrayOfCards));
}

function deleteCardWith(cardId) {
    arrayOfCards = arrayOfCards.filter(card => cartKey(card.id, card.variant_id) !== cardId);
    cartItemsById.delete(cardId);
    addToLocaleStorage(arrayOfCards);
}

function cartItemsForQuote() {
    return arrayOfCards.map(item => ({
        id: item.id ?? item.productId ?? item.product_id ?? item.Id ?? item.ID,
        quantity: item.number ?? item.quantity ?? item.qty ?? 1,
        ...(item.variant_id ? { variant_id: item.variant_id } : {})
    }));
}

function cartPaymentMethod() {
    return document.querySelector('input[name="payment_method"]:checked')?.value || 'cod';
}

function cartBranchId() {
    return document.getElementById('checkout-branch')?.value || null;
}

function cartShippingZoneId() {
    return document.getElementById('checkout-shipping-zone')?.value || null;
}

function setActiveCoupon(coupon) {
    activeCoupon = coupon;
    if (coupon) {
        localStorage.setItem('activeCoupon', JSON.stringify(coupon));
    } else {
        localStorage.removeItem('activeCoupon');
    }
}

function showCartMessage(text, success = false) {
    const message = document.getElementById('promo_message');
    if (message) {
        message.textContent = text;
        message.style.color = success ? '#10b981' : '#ef4444';
    }
}

function renderCartQuote(quote) {
    currentCartQuote = quote;
    const lines = new Map(quote?.items.map(item => [cartKey(item.id, item.variant_id), item]) ?? []);
    const currency = quote?.currency ?? storeCurrency;
    cartContent?.querySelectorAll('.cart_box').forEach(box => {
        const item = lines.get(box.dataset.id);
        if (item?.variant_id) {
            const locale = document.documentElement.lang === 'ar' ? 'ar' : 'en';
            const label = box.querySelector('.cart-variant-label');
            label.hidden = false;
            label.textContent = item['variant_label_' + locale];
        }
        box.querySelector('.cart_price').textContent = item ? window.formatMoneyNumber(item.line_total) + ' ' + currency : '—';
    });
    const value = quote ? window.formatMoneyNumber(quote.total) + ' ' + currency : '—';
    const totalDisplay = document.querySelector('.total_price');
    if (totalDisplay) {
        totalDisplay.textContent = value;
        if (Number(quote?.discount) > 0) {
            const discountLabel = document.createElement('span');
            discountLabel.className = 'cart-discount-saved';
            discountLabel.textContent = cartLabels.cart_discount_saved.replace(':amount', window.formatMoneyNumber(quote.discount) + ' ' + currency);
            totalDisplay.append(discountLabel);
        }
    }
    if (quote) {
        localStorage.setItem('total_Price', value);
    } else {
        localStorage.removeItem('total_Price');
    }
    window.dispatchEvent(new CustomEvent('cartTotalsUpdated', { detail: quote }));
}

function setCartQuoteState(state) {
    cartQuoteState = state;
    window.dispatchEvent(new Event('cartQuoteStateChanged'));
}

function updateTotalPrice() {
    clearTimeout(quoteTimer);
    quoteRequest?.abort();
    const hasItems = arrayOfCards.length > 0;
    setCartQuoteState(hasItems ? 'loading' : 'idle');
    renderCartQuote(null);
    if (!hasItems) {
        setActiveCoupon(null);
        showCartMessage('');
        return;
    }
    quoteTimer = setTimeout(() => requestCartQuote(), 160);
}

async function requestCartQuote(code = activeCoupon?.code ?? '', showSuccess = false) {
    clearTimeout(quoteTimer);
    quoteRequest?.abort();
    if (arrayOfCards.length === 0) {
        setCartQuoteState('idle');
        showCartMessage(cartLabels.cart_empty_alert);
        return;
    }
    const request = new AbortController();
    quoteRequest = request;
    setCartQuoteState('loading');
    renderCartQuote(null);
    try {
        const response = await fetch(promoSection ? '/api/validate-coupon' : '/api/cart-quote', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            body: JSON.stringify({ code, items: cartItemsForQuote(), payment_method: cartPaymentMethod(), branch_id: cartBranchId(), shipping_zone_id: cartShippingZoneId() }),
            signal: request.signal
        });
        const result = await response.json();
        if (request !== quoteRequest || request.signal.aborted) return;
        const quote = result.quote ?? null;
        if (quote) setActiveCoupon(result.coupon);
        renderCartQuote(quote);
        setCartQuoteState(quote ? 'ready' : 'failed');
        const branchStatus = document.getElementById('checkout-branch-status');
        const zoneStatus = document.getElementById('checkout-shipping-zone-status');
        if (zoneStatus) zoneStatus.textContent = result.reason === 'shipping_zone_invalid' ? result.message : '';
        if (branchStatus) branchStatus.textContent = ['branch_invalid', 'checkout_branch_stock_unavailable'].includes(result.reason) ? result.message : '';
        if (!result.success || showSuccess || !code) {
            showCartMessage(result.message || (result.success ? '' : cartLabels.checkout_unavailable), result.success);
        }
    } catch {
        if (request === quoteRequest && !request.signal.aborted) {
            setCartQuoteState('failed');
            showCartMessage(cartLabels.promo_connection_error);
        }
    }
}

function updateCartCount(arrayOfCards) {
    cartBadges.forEach(badge => {
        badge.textContent = arrayOfCards.length;
        badge.toggleAttribute("data-empty", arrayOfCards.length === 0);
    });
}

const promoButton = document.getElementById('apply_promo_btn');
if (promoButton) {
    const codeInput = document.getElementById('promo_code_input');
    promoButton.addEventListener('click', async () => {
        const code = codeInput.value.trim();
        if (!code) {
            showCartMessage(cartLabels.promo_enter_code);
            return;
        }
        promoButton.disabled = true;
        try {
            await requestCartQuote(code, true);
        } finally {
            promoButton.disabled = false;
        }
    });
}
