(() => {
    const modal = document.getElementById('productModal');
    const form = document.getElementById('productForm');
    const addButton = document.getElementById('addProductButton');
    const emptyAddButton = document.getElementById('emptyAddButton');
    const closeButton = document.getElementById('closeModalButton');
    const cancelButton = document.getElementById('cancelModalButton');
    const mobileMenu = document.getElementById('mobileMenu');
    const sidebar = document.getElementById('sidebar');

    if (!modal || !form) return;

    const fields = {
        id: document.getElementById('productId'),
        name: document.getElementById('productName'),
        sku: document.getElementById('productSku'),
        category: document.getElementById('productCategory'),
        price: document.getElementById('productPrice'),
        stock: document.getElementById('productStock'),
        status: document.getElementById('productStatus'),
        attributes: document.getElementById('productAttributes'),
        description: document.getElementById('productDescription')
    };

    function openModal(product = null) {
        form.reset();
        fields.id.value = product?.id || product?.product_id || '';
        fields.name.value = product?.name || '';
        fields.sku.value = product?.sku || '';
        fields.category.value = product?.category || '';
        fields.price.value = product?.price ?? '';
        fields.stock.value = product?.stock ?? '0';
        fields.status.value = product?.status || 'Active';
        fields.attributes.value = product?.attributes || '';
        fields.description.value = product?.description || '';
        document.getElementById('modalTitle').textContent = product ? 'Edit product' : 'Add product';
        document.getElementById('saveProductButton').textContent = product ? 'Save changes' : 'Save product';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        window.setTimeout(() => fields.name.focus(), 60);
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
    }

    addButton?.addEventListener('click', () => openModal());
    emptyAddButton?.addEventListener('click', () => openModal());
    closeButton?.addEventListener('click', closeModal);
    cancelButton?.addEventListener('click', closeModal);

    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeModal();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });

    document.querySelectorAll('.edit-product').forEach((button) => {
        button.addEventListener('click', () => {
            try {
                const encoded = button.dataset.product || '';
                const binary = atob(encoded);
                const bytes = Uint8Array.from(binary, character => character.charCodeAt(0));
                const product = JSON.parse(new TextDecoder().decode(bytes));
                openModal(product);
            } catch (error) {
                window.alert('This product could not be opened. Please refresh the page and try again.');
            }
        });
    });

    document.querySelectorAll('[data-demo-link]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            window.alert('This section is planned for a later milestone.');
        });
    });

    document.querySelector('.alert-close')?.addEventListener('click', (event) => {
        event.currentTarget.closest('.alert')?.remove();
    });

    mobileMenu?.addEventListener('click', () => sidebar?.classList.toggle('sidebar-open'));

    if (window.PIM_APP?.openFormOnLoad) {
        openModal(window.PIM_APP.oldInput || null);
    }
})();
