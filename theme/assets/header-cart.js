(function () {
    // Classic cart fragments handle ordinary AJAX changes and restored sessions.
    for (const name of ['wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart']) {
        document.addEventListener(name, () => window.jQuery?.(document.body).trigger('wc_fragment_refresh'));
    }
    // Blocks quantity changes update their shared cart store without a page reload.
    function watchBlocks() {
        const key = window.wc?.wcBlocksData?.CART_STORE_KEY;
        if (!key || !window.wp?.data) return;
        let previous;
        const update = () => {
            const cart = window.wp.data.select(key)?.getCartData?.();
            const count = cart?.itemsCount;
            if (!Number.isInteger(count) || count < 0 || count === previous) return;
            previous = count;
            document.querySelectorAll('.sscn-cart-count').forEach(el => { el.textContent = `${count} 双`; });
        };
        window.wp.data.subscribe(update, key);
        update();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchBlocks);
    else watchBlocks();
}());
(function () {
    document.addEventListener('click', event => {
        document.querySelectorAll('.sscn-account-dropdown[open]').forEach(menu => {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        document.querySelectorAll('.sscn-account-dropdown[open]').forEach(menu => {
            const inside = menu.contains(document.activeElement);
            menu.open = false;
            if (inside) menu.querySelector('summary').focus();
        });
    });
    // Back from a payment app must show fresh order status, not a saved page.
    window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });
}());
