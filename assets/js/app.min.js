/**
 * D3IEM PWA - Interactividad Frontend, Modales, Popovers y Registro de Service Worker
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Ocultar Splash Screen suavemente tras carga completa de la aplicación
    const splash = document.getElementById('harmony-splash');
    if (splash) {
        const dismissSplash = () => {
            if (!splash.classList.contains('splash-hidden')) {
                setTimeout(() => {
                    splash.classList.add('splash-hidden');
                }, 350);
            }
        };

        if (document.readyState === 'complete') {
            dismissSplash();
        } else {
            window.addEventListener('load', dismissSplash);
            // Fallback en caso de que una imagen o recurso externo demore
            setTimeout(dismissSplash, 2800);
        }
    }

    // 2. Toggle del Sidebar en dispositivos móviles
    const btnSidebar = document.getElementById('btnSidebarToggle');
    const sidebar = document.getElementById('harmonySidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (btnSidebar && sidebar && backdrop) {
        btnSidebar.addEventListener('click', () => {
            sidebar.classList.toggle('sidebar-open');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', () => {
            sidebar.classList.remove('sidebar-open');
            backdrop.classList.remove('show');
        });
    }

    // 3. Cerrar popovers de Pedidos y Stock al hacer clic fuera
    document.addEventListener('click', (e) => {
        const datePop = document.getElementById('datePopover');
        const statusPop = document.getElementById('statusPopover');
        const stockCatPop = document.getElementById('stockCategoryPopover');

        if (datePop && !datePop.classList.contains('d-none')) {
            if (!datePop.contains(e.target) && !e.target.closest('#btnFilterDate')) {
                datePop.classList.add('d-none');
            }
        }
        if (statusPop && !statusPop.classList.contains('d-none')) {
            if (!statusPop.contains(e.target) && !e.target.closest('#btnFilterStatus')) {
                statusPop.classList.add('d-none');
            }
        }
        if (stockCatPop && !stockCatPop.classList.contains('d-none')) {
            if (!stockCatPop.contains(e.target) && !e.target.closest('.stock-cat-trigger')) {
                stockCatPop.classList.add('d-none');
            }
        }
    });

    // 3b. Listener de scroll y redimensión para modal de detalles de producto
    const prodDetailModalEl = document.getElementById('productDetailModal');
    if (prodDetailModalEl) {
        prodDetailModalEl.addEventListener('shown.bs.modal', () => {
            const bodyEl = document.getElementById('detailModalBody');
            if (bodyEl) updateDetailScrollArrows(bodyEl);
        });
    }
    window.addEventListener('resize', () => {
        const bodyEl = document.getElementById('detailModalBody');
        if (bodyEl) updateDetailScrollArrows(bodyEl);
    });

    // 4. Registrar Service Worker de la PWA sin caché HTTP de sw.js
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('sw.js', { updateViaCache: 'none' })
                .then((reg) => {
                    reg.update().catch(() => {});
                })
                .catch(() => {});
        });
    }

    // 5. Pre-carga inteligente de imágenes de productos (IntersectionObserver + Hover/Touch)
    initSmartEcommerceEnhancements();
});

const _harmonyImageCache = new Map();
const _harmonyPreloadQueue = [];
const _harmonyQueuedSet = new Set();
let _harmonyActivePreloads = 0;
const HARMONY_MAX_BG_CONCURRENCY = 2;

function _loadAndDecodeImage(url, highPriority = false) {
    if (!url || typeof url !== 'string' || _harmonyImageCache.has(url)) return;

    const img = new Image();
    img.decoding = 'async';
    try { img.fetchPriority = highPriority ? 'high' : 'low'; } catch (_) {}

    const entry = { img, ready: false };
    _harmonyImageCache.set(url, entry);

    const finalize = () => {
        entry.ready = true;
        if (!highPriority && _harmonyActivePreloads > 0) {
            _harmonyActivePreloads--;
            _drainPreloadQueue();
        }
    };

    img.onload = () => {
        if (typeof img.decode === 'function') {
            img.decode().catch(() => {}).finally(finalize);
        } else {
            finalize();
        }
    };
    img.onerror = finalize;
    img.src = url;
}

function _drainPreloadQueue() {
    while (_harmonyActivePreloads < HARMONY_MAX_BG_CONCURRENCY && _harmonyPreloadQueue.length > 0) {
        const nextUrl = _harmonyPreloadQueue.shift();
        _harmonyQueuedSet.delete(nextUrl);
        if (_harmonyImageCache.has(nextUrl)) continue;
        _harmonyActivePreloads++;
        _loadAndDecodeImage(nextUrl, false);
    }
}

function preloadImageUrls(urls, highPriority = false) {
    if (!Array.isArray(urls)) return;
    urls.forEach((u) => {
        if (!u || typeof u !== 'string') return;
        if (_harmonyImageCache.has(u)) {
            const cached = _harmonyImageCache.get(u);
            if (highPriority && cached && !cached.ready && cached.img) {
                try { cached.img.fetchPriority = 'high'; } catch (_) {}
            }
            return;
        }
        if (highPriority) {
            _harmonyQueuedSet.delete(u);
            _loadAndDecodeImage(u, true);
        } else if (!_harmonyQueuedSet.has(u)) {
            _harmonyQueuedSet.add(u);
            _harmonyPreloadQueue.push(u);
        }
    });
    if (!highPriority) {
        _drainPreloadQueue();
    }
}

function showEcommerceToast(message) {
    let toast = document.getElementById('harmonyEcomToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'harmonyEcomToast';
        toast.className = 'harmony-ecom-toast';
        document.body.appendChild(toast);
    }
    toast.textContent = '';
    const checkSpan = document.createElement('span');
    checkSpan.className = 'ecom-toast-check';
    checkSpan.textContent = '✓';
    const msgSpan = document.createElement('span');
    msgSpan.textContent = String(message ?? '');
    toast.appendChild(checkSpan);
    toast.appendChild(msgSpan);
    toast.classList.add('show');
    clearTimeout(toast._hideTimer);
    toast._hideTimer = setTimeout(() => {
        toast.classList.remove('show');
    }, 2400);
}

function initSmartEcommerceEnhancements() {
    // Pre-cargar galería con alta prioridad al pasar cursor o tocar tarjeta
    const imgBoxes = document.querySelectorAll('[data-images]');
    imgBoxes.forEach((box) => {
        const triggerPreload = () => {
            try {
                const imgs = JSON.parse(box.getAttribute('data-images') || '[]');
                preloadImageUrls(imgs, true);
            } catch (e) {}
        };
        box.addEventListener('pointerenter', triggerPreload, { once: true, passive: true });
        box.addEventListener('mouseenter', triggerPreload, { once: true, passive: true });
        box.addEventListener('touchstart', triggerPreload, { once: true, passive: true });
    });

    // Encolar imágenes secundarias visibles en el viewport sin saturar conexiones HTTP
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries, obs) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    const box = entry.target;
                    try {
                        const imgs = JSON.parse(box.getAttribute('data-images') || '[]');
                        if (Array.isArray(imgs) && imgs.length > 1) {
                            preloadImageUrls(imgs.slice(1), false);
                        }
                    } catch (e) {}
                    obs.unobserve(box);
                }
            });
        }, { rootMargin: '200px 0px' });
        imgBoxes.forEach((b) => io.observe(b));
    }

    // Interceptar formulario "Agregar al Pedido" del modal Detalles sin redireccionar a carrito.php
    const addOrderForm = document.querySelector('.detail-add-order-bar');
    if (addOrderForm && !addOrderForm.dataset.boundEcom) {
        addOrderForm.dataset.boundEcom = '1';
        addOrderForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const btn = addOrderForm.querySelector('.btn-detail-add-order');
            const origText = btn ? btn.textContent : 'Agregar al Pedido';
            if (btn) {
                btn.disabled = true;
                btn.textContent = '¡Agregado al Pedido! ✓';
                btn.style.transform = 'scale(0.98)';
            }

            const formData = new FormData(addOrderForm);
            fetch('catalogo.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then((r) => r.json())
            .then((data) => {
                if (data && data.ok) {
                    updateTopbarCartVisualState(Number(data.cart_count || 1) > 0);
                    showEcommerceToast('Producto agregado al pedido');
                }
                setTimeout(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = origText;
                        btn.style.transform = '';
                    }
                    const modalEl = document.getElementById('productDetailModal');
                    if (modalEl && window.bootstrap) {
                        const inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst) inst.hide();
                    }
                }, 650);
            })
            .catch(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = origText;
                    btn.style.transform = '';
                }
            });
        });
    }
}

/**
 * Actualiza visualmente el icono de carrito del Topbar entre Carrito off.svg y carrito on.svg
 */
function updateTopbarCartVisualState(hasItems) {
    const active = !!hasItems;
    const iconSrc = active ? 'icons/carrito on.svg' : 'icons/Carrito off.svg';
    document.querySelectorAll('.topbar-cart-svg-img, #topbarCartIconImg').forEach((imgEl) => {
        imgEl.src = iconSrc;
    });
    ['guestTopCartBtn', 'userTopCartBtn'].forEach((btnId) => {
        const cartBtn = document.getElementById(btnId);
        if (cartBtn) {
            cartBtn.classList.toggle('has-items', active);
            if (active) {
                cartBtn.classList.remove('is-popping');
                void cartBtn.offsetWidth;
                cartBtn.classList.add('is-popping');
            }
        }
    });
}

/**
 * Abre el modal de Detalles de Producto (Productos - Detalle del Producto.png / Inicio Catalogo - Detalle de producto.png)
 * Soporta carrusel de imágenes dentro del modal de detalles.
 */
function openProductDetailModal(prod, cardBoxEl) {
    if (!prod) return;
    const imgBoxEl = document.getElementById('detailModalImageBox');
    const imgEl = document.getElementById('detailModalImg');
    const nameEl = document.getElementById('detailModalName');
    const ratingEl = document.getElementById('detailModalRating');
    const reviewsEl = document.getElementById('detailModalReviews');
    const skuEl = document.getElementById('detailModalSku');
    const priceEl = document.getElementById('detailModalPrice');
    const descEl = document.getElementById('detailModalDesc');
    const b1El = document.getElementById('detailBullet1');
    const b2El = document.getElementById('detailBullet2');
    const b3El = document.getElementById('detailBullet3');
    const extraDescEl = document.getElementById('detailModalDescExtra');
    const editLink = document.getElementById('detailModalEditLink');
    const prodIdInput = document.getElementById('detailModalProductId');

    const imgsList = (Array.isArray(prod.images) && prod.images.length > 0)
        ? prod.images
        : [prod.image || 'assets/img/products/abductor-parado.webp'];
    preloadImageUrls(imgsList, true);

    const srcImgBox = (cardBoxEl && cardBoxEl.hasAttribute('data-idx'))
        ? cardBoxEl
        : (cardBoxEl ? cardBoxEl.closest('.client-catalog-card')?.querySelector('.client-card-img-box') : null);
    let startIdx = 0;
    if (srcImgBox && srcImgBox.hasAttribute('data-idx')) {
        const parsedIdx = parseInt(srcImgBox.getAttribute('data-idx') || '0', 10);
        if (!isNaN(parsedIdx) && parsedIdx >= 0 && parsedIdx < imgsList.length) {
            startIdx = parsedIdx;
        }
    }

    if (imgBoxEl) {
        imgBoxEl.setAttribute('data-images', JSON.stringify(imgsList));
        imgBoxEl.setAttribute('data-idx', String(startIdx));
    }
    if (imgEl) {
        imgEl.loading = 'eager';
        imgEl.decoding = 'sync';
        imgEl.src = imgsList[startIdx] || prod.image;
    }
    if (nameEl) nameEl.textContent = prod.name;
    if (ratingEl) ratingEl.textContent = prod.rating + '/5';
    if (reviewsEl) reviewsEl.textContent = '(' + prod.reviews + ' reviews)';
    if (skuEl) skuEl.textContent = prod.sku;
    if (priceEl) priceEl.textContent = prod.price;
    let mainDesc = (prod.description || '').trim();
    if (descEl) descEl.textContent = mainDesc;

    // Manejo de la lista con dots (bullets) como parte del detalle del producto
    const bulletsUl = document.getElementById('detailModalBullets');
    if (bulletsUl) {
        bulletsUl.innerHTML = '';
        let bulletsList = [];
        if (Array.isArray(prod.bullets) && prod.bullets.length > 0) {
            bulletsList = prod.bullets.map(b => String(b).trim()).filter(Boolean);
        } else {
            [prod.bullet_1, prod.bullet_2, prod.bullet_3].forEach(b => {
                if (b && typeof b === 'string' && b.trim() !== '') {
                    bulletsList.push(b.trim());
                }
            });
        }

        // Si no se definieron viñetas en columnas dedicadas, pero el detalle del producto contiene viñetas (•, -, *, o 1.),
        // extraerlas dinámicamente para mostrarlas en la lista con dots
        if (bulletsList.length === 0 && mainDesc) {
            const lines = mainDesc.split('\n');
            const cleanedLines = [];
            lines.forEach(line => {
                const trimmed = line.trim();
                const match = trimmed.match(/^[\•\-\*]\s*(.+)$/) || trimmed.match(/^\d+[\.\)]\s*(.+)$/);
                if (match && match[1]) {
                    bulletsList.push(match[1].trim());
                } else {
                    cleanedLines.push(line);
                }
            });
            if (bulletsList.length > 0) {
                mainDesc = cleanedLines.join('\n').trim();
                if (descEl) descEl.textContent = mainDesc;
            }
        }

        if (bulletsList.length > 0) {
            bulletsList.forEach(b => {
                const li = document.createElement('li');
                li.textContent = b;
                bulletsUl.appendChild(li);
            });
            bulletsUl.classList.remove('d-none');
        } else {
            bulletsUl.classList.add('d-none');
        }
    }

    // Manejo de descripciones largas o párrafos extra
    if (extraDescEl) {
        if (prod.description_extra && prod.description_extra.trim().length > 0) {
            extraDescEl.textContent = prod.description_extra;
            extraDescEl.classList.remove('d-none');
        } else {
            extraDescEl.textContent = '';
            extraDescEl.classList.add('d-none');
        }
    }

    if (editLink) editLink.href = 'productos.php?action=edit&id=' + prod.id;
    if (prodIdInput) prodIdInput.value = prod.id;

    const favBtn = document.getElementById('detailModalFavBtn');
    if (favBtn) {
        const cardFavBtn = document.querySelector(`.client-card-fav-btn[data-product-id="${prod.id}"], .btn-fav-circle[data-product-id="${prod.id}"]`);
        const isFav = cardFavBtn
            ? cardFavBtn.classList.contains('active')
            : (parseInt(prod.is_favorite || 0, 10) === 1);
        favBtn.setAttribute('data-product-id', String(prod.id));
        favBtn.classList.toggle('active', isFav);
        const favImg = favBtn.querySelector('.fav-heart-img') || document.getElementById('detailModalFavImg');
        if (favImg) {
            favImg.src = isFav ? 'icons/activity-heart-on.svg' : 'icons/activity-heart-off.svg';
        }
        favBtn.onclick = () => toggleFavoriteProduct(prod.id, favBtn);
    }

    const srcCardEl = cardBoxEl ? cardBoxEl.closest('.client-catalog-card') : null;
    const cardQtyEl = srcCardEl ? srcCardEl.querySelector('.client-card-qty-num') : null;
    const initQty = cardQtyEl ? Math.max(1, parseInt(cardQtyEl.getAttribute('data-qty') || cardQtyEl.textContent || '1', 10) || 1) : 1;
    const qtyInp = document.getElementById('detailModalQtyInput');
    const qtyDisp = document.getElementById('detailModalQtyDisplay');
    if (qtyInp) qtyInp.value = String(initQty);
    if (qtyDisp) qtyDisp.textContent = String(initQty);

    const bodyEl = document.getElementById('detailModalBody');
    if (bodyEl) {
        bodyEl.scrollTop = 0;
    }

    const modalEl = document.getElementById('productDetailModal');
    if (modalEl && window.bootstrap) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        setTimeout(() => {
            if (bodyEl) updateDetailScrollArrows(bodyEl);
        }, 120);
    }
}

/**
 * Desplaza suavemente el modal de detalles hacia arriba (-1) o abajo (1)
 */
function scrollDetailModal(dir) {
    const body = document.getElementById('detailModalBody');
    if (!body) return;
    const scrollAmount = 180;
    body.scrollBy({
        top: (dir || 1) * scrollAmount,
        behavior: 'smooth'
    });
}

/**
 * Actualiza el estado visual de las flechas de scroll en el modal de detalles
 */
function updateDetailScrollArrows(container) {
    const upBtn = document.getElementById('detailScrollUpBtn');
    const downBtn = document.getElementById('detailScrollDownBtn');
    if (!container) {
        container = document.getElementById('detailModalBody');
    }
    if (!container) return;

    const scrollTop = Math.ceil(container.scrollTop);
    const scrollHeight = container.scrollHeight;
    const clientHeight = container.clientHeight;
    const maxScroll = Math.max(0, scrollHeight - clientHeight);

    if (maxScroll <= 4) {
        if (upBtn) upBtn.classList.add('is-disabled');
        if (downBtn) downBtn.classList.add('is-disabled');
        return;
    }

    if (upBtn) {
        if (scrollTop <= 4) {
            upBtn.classList.add('is-disabled');
        } else {
            upBtn.classList.remove('is-disabled');
        }
    }

    if (downBtn) {
        if (scrollTop >= maxScroll - 6) {
            downBtn.classList.add('is-disabled');
        } else {
            downBtn.classList.remove('is-disabled');
        }
    }
}

/**
 * Alterna favorito de un producto y sincroniza card + modal con SVGs activity-heart-on/off
 */
function toggleFavoriteProduct(productId, btn) {
    if (!btn) return;
    const isFav = !btn.classList.contains('active');
    const heartSrc = isFav ? 'icons/activity-heart-on.svg' : 'icons/activity-heart-off.svg';

    const syncTargets = new Set([btn]);
    document.querySelectorAll(`.client-card-fav-btn[data-product-id="${productId}"], .btn-fav-circle[data-product-id="${productId}"]`).forEach((el) => {
        syncTargets.add(el);
    });
    const detailFavBtn = document.getElementById('detailModalFavBtn');
    if (detailFavBtn && detailFavBtn.getAttribute('data-product-id') === String(productId)) {
        syncTargets.add(detailFavBtn);
    }

    syncTargets.forEach((el) => {
        el.classList.toggle('active', isFav);
        const img = el.querySelector('.fav-heart-img');
        if (img) {
            img.src = heartSrc;
        }
    });

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'toggle_fav');
    formData.append('product_id', productId);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    const endpoint = window.location.pathname.indexOf('productos.php') !== -1 ? 'productos.php' : 'catalogo.php';
    fetch(endpoint, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(() => {});
}

/**
 * Previsualiza imagen en los 4 slots de Agregar/Editar Producto y genera respaldo comprimido
 */
function previewUploadSlot(input, idx) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const reader = new FileReader();
    reader.onload = (e) => {
        const dataUrl = e.target.result;
        const container = document.getElementById('slotPreview' + idx);
        if (container) {
            container.innerHTML = `<img src="${dataUrl}" alt="Imagen ${idx}" class="slot-thumb-preview"><span class="upload-slot-label">Imagen ${idx}</span>`;
        }

        const rmFlag = document.getElementById('removeImgInput_' + idx);
        if (rmFlag) rmFlag.value = '0';

        const rmBtn = document.getElementById('btnRemoveSlotImg' + idx);
        if (rmBtn) rmBtn.classList.remove('d-none');

        const b64Input = document.getElementById('imagenB64_' + idx);
        if (!b64Input) return;

        if (file.type === 'image/svg+xml' || dataUrl.length < 350000) {
            b64Input.value = dataUrl;
            return;
        }

        const img = new Image();
        img.onload = () => {
            const maxDim = 1200;
            let w = img.width;
            let h = img.height;
            if (w > maxDim || h > maxDim) {
                if (w > h) {
                    h = Math.round((h * maxDim) / w);
                    w = maxDim;
                } else {
                    w = Math.round((w * maxDim) / h);
                    h = maxDim;
                }
            }
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.drawImage(img, 0, 0, w, h);
                b64Input.value = canvas.toDataURL('image/webp', 0.85);
            } else {
                b64Input.value = dataUrl;
            }
        };
        img.src = dataUrl;
    };
    reader.readAsDataURL(file);
}

function removeUploadSlotImage(idx, ev) {
    if (ev) {
        ev.preventDefault();
        ev.stopPropagation();
    }

    const fileInput = document.getElementById('fileImg' + idx);
    if (fileInput) fileInput.value = '';

    const existInput = document.getElementById('existingImgInput_' + idx);
    if (existInput) existInput.value = '';

    const b64Input = document.getElementById('imagenB64_' + idx);
    if (b64Input) b64Input.value = '';

    const rmFlag = document.getElementById('removeImgInput_' + idx);
    if (rmFlag) rmFlag.value = '1';

    const container = document.getElementById('slotPreview' + idx);
    if (container) {
        container.innerHTML = `<svg width="26" height="26" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5.33301 22.6666L10.5893 17.9359C11.3799 17.2244 12.5892 17.2562 13.3414 18.0083L15.333 19.9999L20.5855 14.7475C21.3665 13.9664 22.6328 13.9664 23.4139 14.7475L26.6663 17.9999M14.6663 11.9999C14.6663 12.7363 14.0694 13.3333 13.333 13.3333C12.5966 13.3333 11.9997 12.7363 11.9997 11.9999C11.9997 11.2635 12.5966 10.6666 13.333 10.6666C14.0694 10.6666 14.6663 11.2635 14.6663 11.9999ZM7.33301 26.6666H24.6663C25.7709 26.6666 26.6663 25.7712 26.6663 24.6666V7.33325C26.6663 6.22868 25.7709 5.33325 24.6663 5.33325H7.33301C6.22844 5.33325 5.33301 6.22869 5.33301 7.33325V24.6666C5.33301 25.7712 6.22844 26.6666 7.33301 26.6666Z" stroke="#B7131E" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="upload-slot-label">Imagen ${idx}</span>`;
    }

    const rmBtn = document.getElementById('btnRemoveSlotImg' + idx);
    if (rmBtn) rmBtn.classList.add('d-none');
}

/**
 * Abre el modal para Cargar o Editar Cliente
 */
function openClientModal(client = null) {
    const titleEl = document.getElementById('clientModalTitle');
    const idEl = document.getElementById('clientId');
    const nameEl = document.getElementById('clientName');
    const emailEl = document.getElementById('clientEmail');
    const phoneEl = document.getElementById('clientPhone');
    const ordersEl = document.getElementById('clientOrders');
    const avatarEl = document.getElementById('clientAvatar');

    if (client) {
        if (titleEl) titleEl.textContent = 'Editar Cliente';
        if (idEl) idEl.value = client.id;
        if (nameEl) nameEl.value = client.name;
        if (emailEl) emailEl.value = client.email;
        if (phoneEl) phoneEl.value = client.phone;
        if (ordersEl) ordersEl.value = client.orders_count;
        if (avatarEl) avatarEl.value = client.avatar;
    } else {
        if (titleEl) titleEl.textContent = 'Cargar Cliente';
        if (idEl) idEl.value = '0';
        if (nameEl) nameEl.value = '';
        if (emailEl) emailEl.value = 'info@correo.com';
        if (phoneEl) phoneEl.value = '+54 9 351 787 8832';
        if (ordersEl) ordersEl.value = '63';
    }

    const modalEl = document.getElementById('clientModal');
    if (modalEl && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

/**
 * Alterna estrella de mensaje en Mensajes.php
 */
function toggleMessageStar(msgId, btn) {
    if (!btn) return;
    const isStarred = btn.classList.toggle('starred');
    btn.innerHTML = isStarred
        ? '<svg width="17" height="16" viewBox="0 0 17 16" fill="#FFD56D" stroke="#FFD56D" stroke-width="1.2"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>'
        : '<svg width="17" height="16" viewBox="0 0 17 16" fill="none" stroke="#B5B5B5" stroke-width="1.3"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>';

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'toggle_star');
    formData.append('msg_id', msgId);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('mensajes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(() => {});
}

/**
 * Filtra en tiempo real las filas de Mensajes
 */
function filterInboxRows(query) {
    const q = (query || '').toLowerCase().trim();
    document.querySelectorAll('#inboxRowsContainer .inbox-row').forEach((row) => {
        const hay = row.getAttribute('data-search') || '';
        row.style.display = hay.includes(q) ? '' : 'none';
    });
}

/**
 * Popovers de Fecha y Estado en Pedidos.php
 */
function toggleOrderPopover(popoverId) {
    const target = document.getElementById(popoverId);
    const otherId = popoverId === 'datePopover' ? 'statusPopover' : 'datePopover';
    const other = document.getElementById(otherId);

    if (other) other.classList.add('d-none');
    if (target) target.classList.toggle('d-none');
}

function toggleCalDay(btn) {
    btn.classList.toggle('selected');
}

function applyDatePopover() {
    const selected = Array.from(document.querySelectorAll('#datePopover .cal-day.selected')).map(el => el.textContent.trim());
    const day = selected.length > 0 ? selected[0] : '14';
    window.location.href = 'pedidos.php?filtrar=1&fecha=' + encodeURIComponent(day + ' Feb 2026');
}

function applyStatusPopover() {
    const selected = Array.from(document.querySelectorAll('#statusPopover .status-filter-pill.selected')).map(el => el.getAttribute('data-status'));
    window.location.href = 'pedidos.php?filtrar=1&estado=' + encodeURIComponent(selected.join(','));
}

/**
 * Gestión de Stock: Incrementar/Decrementar cantidad y Popover de Categoría
 */
function changeStockQty(productId, delta) {
    const qtySpan = document.getElementById('stockQty-' + productId);
    let prevVal = 0;
    if (qtySpan) {
        prevVal = parseInt(qtySpan.textContent || '0', 10);
        const nextVal = Math.max(0, prevVal + delta);
        qtySpan.textContent = nextVal;
        qtySpan.style.transition = 'transform 0.15s ease, color 0.15s ease';
        qtySpan.style.transform = 'scale(1.25)';
        qtySpan.style.color = delta > 0 ? '#107C41' : '#B7131E';
        setTimeout(() => {
            qtySpan.style.transform = 'scale(1)';
            qtySpan.style.color = '';
        }, 180);
    }

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'update_qty');
    formData.append('product_id', productId);
    formData.append('delta', delta);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('stock.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data && typeof data.stock !== 'undefined' && qtySpan) {
            qtySpan.textContent = data.stock;
        }
    })
    .catch((err) => {
        console.warn('Error actualizando stock:', err);
        if (qtySpan) qtySpan.textContent = prevVal;
    });
}

function openCategoryPopover(productId, currentCat, triggerBtn) {
    const pop = document.getElementById('stockCategoryPopover');
    const hid = document.getElementById('activeStockProductId');
    if (!pop || !hid) return;

    hid.value = productId;
    pop.classList.remove('d-none');
}

function selectStockCategoryPill(btn) {
    document.querySelectorAll('#stockCategoryPopover .stock-cat-pill').forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
}

function applyStockCategoryPopover() {
    const pid = document.getElementById('activeStockProductId')?.value || '0';
    const selBtn = document.querySelector('#stockCategoryPopover .stock-cat-pill.selected');
    const chosenCat = selBtn ? selBtn.getAttribute('data-cat-value') : 'Materiales de Construcción';

    const labelSpan = document.getElementById('catText-' + pid);
    if (labelSpan) {
        labelSpan.textContent = chosenCat;
        const row = labelSpan.closest('.stock-row');
        if (row) {
            row.setAttribute('data-category', chosenCat);
            row.setAttribute('data-line', chosenCat);
        }
    }

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'update_category');
    formData.append('product_id', pid);
    formData.append('category', chosenCat);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('stock.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).finally(() => {
        document.getElementById('stockCategoryPopover')?.classList.add('d-none');
        if (document.getElementById('stockTable')) {
            filterStockTable();
        }
    });
}

let activeStockFilterCat = 'All';

function selectStockFilterCategory(btn, catName) {
    activeStockFilterCat = catName || 'All';
    activeClientCategory = activeStockFilterCat;
    document.querySelectorAll('#stockCategoriesFilterNav .client-cat-pill').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    syncMobileDrawerUI();
    filterStockTable();
}

/**
 * Normaliza cadenas de búsqueda: convierte a minúsculas, elimina diacríticos/acentos
 * para que coincida perfectamente tanto en lowercase, uppercase o mixto (ej. BANCO = banco = Banco = BAnCo).
 */
function normalizeSearchText(str) {
    if (!str && str !== 0) return '';
    return str
        .toString()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim();
}

function matchesCatalogFilterItem(el, terms, catNorm, subNorm, musNorm, skipTextCheck = false) {
    let matchSearch = true;
    if (!skipTextCheck && terms.length > 0) {
        const rawHay = (el.getAttribute('data-search') || '') + ' ' +
                       (el.getAttribute('data-name') || '') + ' ' +
                       (el.getAttribute('data-category') || '') + ' ' +
                       (el.getAttribute('data-subcategory') || '') + ' ' +
                       (el.getAttribute('data-line') || '') + ' ' +
                       (el.getAttribute('data-subline') || '') + ' ' +
                       (el.getAttribute('data-muscles') || '') + ' ' +
                       (el.getAttribute('data-description') || '');
        const hay = normalizeSearchText(rawHay);
        matchSearch = terms.every(term => hay.includes(term));
    }

    const cardLineNorm   = normalizeSearchText(el.getAttribute('data-line') || el.getAttribute('data-category') || '');
    const cardCatNorm    = normalizeSearchText(el.getAttribute('data-category') || '');
    const cardSubNorm    = normalizeSearchText(el.getAttribute('data-subline') || '');
    const cardSubcatNorm = normalizeSearchText(el.getAttribute('data-subcategory') || '');
    const cardMuscles    = normalizeSearchText(el.getAttribute('data-muscles') || '');

    const matchCat = (catNorm === 'all' || catNorm === '' || cardLineNorm === catNorm || cardCatNorm === catNorm);
    const matchSub = (subNorm === 'all' || subNorm === '' || cardSubNorm === subNorm || cardSubcatNorm === subNorm);
    const matchMus = (musNorm === 'all' || musNorm === '' || cardMuscles.split('|').some(m => m.trim() === musNorm));

    return (matchSearch && matchCat && matchSub && matchMus);
}

function updateMobileFilterResultsCount(visibleCount) {
    const applyBtn = document.getElementById('mobileFilterApplyBtn');
    if (applyBtn) {
        applyBtn.textContent = `Ver resultados (${visibleCount})`;
    }
}

function applyActiveCatalogFilters(customQuery) {
    activeAdminCategory = activeClientCategory || 'All';
    activeStockFilterCat = activeClientCategory || 'All';

    if (document.getElementById('clientCatalogGrid')) {
        filterClientCatalog(customQuery);
    }
    if (document.getElementById('adminProductsGrid')) {
        filterAdminProducts(customQuery);
    }
    if (document.getElementById('stockTable')) {
        filterStockTable(customQuery);
    }
}

function filterStockTable(query) {
    const stockInp = document.getElementById('stockSearchInput');
    const topbarInp = document.getElementById('topbarSearchInput');
    const qInput = (typeof query === 'string')
        ? query
        : (stockInp ? stockInp.value : (topbarInp ? topbarInp.value : ''));
    const qNorm = normalizeSearchText(qInput);
    const effCat = (typeof activeClientCategory !== 'undefined' && activeClientCategory !== 'All')
        ? activeClientCategory
        : (activeStockFilterCat || 'All');
    const catNorm = normalizeSearchText(effCat);
    const subNorm = normalizeSearchText(typeof activeClientSubline !== 'undefined' ? activeClientSubline : 'All');
    const musNorm = normalizeSearchText(typeof activeClientMuscle !== 'undefined' ? activeClientMuscle : 'All');
    const terms = qNorm.split(/\s+/).filter(Boolean);

    const rows = document.querySelectorAll('#stockTable .stock-row');
    let visibleCount = 0;

    rows.forEach((row) => {
        if (matchesCatalogFilterItem(row, terms, catNorm, subNorm, musNorm)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    updateMobileFilterResultsCount(visibleCount);

    const noResEl = document.getElementById('stockNoResults');
    if (noResEl) {
        noResEl.classList.toggle('d-none', !(visibleCount === 0 && rows.length > 0));
    }
}

function clearStockFilters() {
    const stockInp = document.getElementById('stockSearchInput');
    const topbarInp = document.getElementById('topbarSearchInput');
    if (stockInp) stockInp.value = '';
    if (topbarInp) topbarInp.value = '';
    resetMobileCatalogFilters();
}

let activeAdminCategory = 'All';

function selectAdminProductCategory(btn, catName) {
    activeAdminCategory = catName || 'All';
    activeClientCategory = activeAdminCategory;
    document.querySelectorAll('#adminCategoriesNav .client-cat-pill').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    syncMobileDrawerUI();
    const adminInp = document.getElementById('adminProductSearchInput');
    filterAdminProducts(adminInp ? adminInp.value : '');
}

let adminSearchAjaxTimer = null;

/**
 * Controlador de búsqueda AJAX reactiva en tiempo real para Admin / Productos
 */
function handleAdminProductSearch(val) {
    // 1. Filtrado instantáneo local en DOM (0 ms de latencia)
    filterAdminProducts(val);

    // 2. Consulta debounced AJAX contra el backend para sincronizar base de datos
    clearTimeout(adminSearchAjaxTimer);
    const queryTrimmed = (typeof val === 'string' ? val : '').trim();
    if (queryTrimmed.length < 2) return;

    adminSearchAjaxTimer = setTimeout(async () => {
        const data = await searchProductsAjax(queryTrimmed, 'productos.php');
        if (data && data.ok && Array.isArray(data.products)) {
            const returnedIds = new Set(data.products.map(p => String(p.id)));
            const effCat = (typeof activeClientCategory !== 'undefined' && activeClientCategory !== 'All')
                ? activeClientCategory
                : (activeAdminCategory || 'All');
            const catNorm = normalizeSearchText(effCat);
            const subNorm = normalizeSearchText(typeof activeClientSubline !== 'undefined' ? activeClientSubline : 'All');
            const musNorm = normalizeSearchText(typeof activeClientMuscle !== 'undefined' ? activeClientMuscle : 'All');
            const cols = document.querySelectorAll('#adminProductsGrid .admin-prod-col');
            let visibleCount = 0;

            cols.forEach((col) => {
                const prodId = col.getAttribute('data-id') || '';
                const matchHierarchy = matchesCatalogFilterItem(col, [], catNorm, subNorm, musNorm, true);

                if (returnedIds.has(prodId) && matchHierarchy) {
                    col.style.display = '';
                    visibleCount++;
                } else if (!returnedIds.has(prodId) || !matchHierarchy) {
                    col.style.display = 'none';
                }
            });

            updateMobileFilterResultsCount(visibleCount);

            const noResEl = document.getElementById('adminProductsNoResults');
            if (noResEl) {
                noResEl.classList.toggle('d-none', visibleCount !== 0 || cols.length === 0);
            }
        }
    }, 250);
}

function filterAdminProducts(customQuery) {
    const adminInp = document.getElementById('adminProductSearchInput');
    const topbarInp = document.getElementById('topbarSearchInput');
    const rawVal = (typeof customQuery === 'string')
        ? customQuery
        : (adminInp ? adminInp.value : (topbarInp ? topbarInp.value : ''));
    const qNorm = normalizeSearchText(rawVal);
    const effCat = (typeof activeClientCategory !== 'undefined' && activeClientCategory !== 'All')
        ? activeClientCategory
        : (activeAdminCategory || 'All');
    const catNorm = normalizeSearchText(effCat);
    const subNorm = normalizeSearchText(typeof activeClientSubline !== 'undefined' ? activeClientSubline : 'All');
    const musNorm = normalizeSearchText(typeof activeClientMuscle !== 'undefined' ? activeClientMuscle : 'All');
    const terms = qNorm.split(/\s+/).filter(Boolean);

    const cols = document.querySelectorAll('#adminProductsGrid .admin-prod-col');
    let visibleCount = 0;

    cols.forEach((col) => {
        if (matchesCatalogFilterItem(col, terms, catNorm, subNorm, musNorm)) {
            col.style.display = '';
            visibleCount++;
        } else {
            col.style.display = 'none';
        }
    });

    updateMobileFilterResultsCount(visibleCount);

    const noResEl = document.getElementById('adminProductsNoResults');
    if (noResEl) {
        noResEl.classList.toggle('d-none', !(visibleCount === 0 && cols.length > 0));
    }
}

function combinedHayIncludes(hay, term) {
    return hay.includes(term);
}

function clearAdminSearch() {
    const adminInp = document.getElementById('adminProductSearchInput');
    const topbarInp = document.getElementById('topbarSearchInput');
    if (adminInp) adminInp.value = '';
    if (topbarInp) topbarInp.value = '';
    resetMobileCatalogFilters();
}

/**
 * Configuración: Cambio de pestañas (Cuenta, Seguridad, Notificaciones), mostrar/ocultar password y editar contacto
 */
function switchSettingsTab(tabName, btn) {
    document.querySelectorAll('.settings-tab-pane').forEach(el => el.classList.add('d-none'));
    document.querySelectorAll('.settings-tab-btn').forEach(el => el.classList.remove('active'));

    const target = document.getElementById('tabPane-' + tabName);
    if (target) target.classList.remove('d-none');
    if (btn) btn.classList.add('active');
}

function togglePassVisibility(inputId, btn) {
    const inp = document.getElementById(inputId);
    if (!inp) return;
    inp.type = (inp.type === 'password') ? 'text' : 'password';
}

function enableContactInputs() {
    document.querySelectorAll('.settings-input-readonly').forEach((inp) => {
        inp.removeAttribute('readonly');
        inp.classList.remove('settings-input-readonly');
    });
    const first = document.querySelector('input[name="phone"]');
    if (first) first.focus();
}

function previewProfileAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const previewUrl = e.target.result;
        const img = document.getElementById('settingsAvatarPreview');
        if (img) img.src = previewUrl;

        // Actualizar de inmediato la imagen del perfil en la barra superior (Topbar)
        const topbarImg = document.getElementById('topbarAvatarImg');
        const fallback = document.getElementById('topbarAvatarFallback');
        if (topbarImg) {
            topbarImg.src = previewUrl;
            topbarImg.classList.remove('d-none');
            topbarImg.style.display = 'block';
        }
        if (fallback) {
            fallback.classList.add('d-none');
            fallback.style.display = 'none';
        }
    };
    reader.readAsDataURL(input.files[0]);
}


/**
 * Tarjetas Flotantes del Topbar: Notificaciones y Configuración
 */
function toggleTopbarCard(cardId, btnId, event) {
    if (event) event.stopPropagation();

    const notifCard = document.getElementById('topbarNotifCard');
    const configCard = document.getElementById('topbarConfigCard');
    const notifBtn = document.getElementById('btnTopbarNotif');
    const configBtn = document.getElementById('btnTopbarConfig');

    const targetCard = document.getElementById(cardId);
    const targetBtn = document.getElementById(btnId);
    if (!targetCard || !targetBtn) return;

    const isOpening = targetCard.classList.contains('d-none');

    if (notifCard) notifCard.classList.add('d-none');
    if (configCard) configCard.classList.add('d-none');
    if (notifBtn) notifBtn.classList.remove('active');
    if (configBtn) configBtn.classList.remove('active');

    if (isOpening) {
        targetCard.classList.remove('d-none');
        targetBtn.classList.add('active');
    }
}

document.addEventListener('click', (e) => {
    const notifCard = document.getElementById('topbarNotifCard');
    const configCard = document.getElementById('topbarConfigCard');
    const notifBtn = document.getElementById('btnTopbarNotif');
    const configBtn = document.getElementById('btnTopbarConfig');

    if (notifCard && !notifCard.classList.contains('d-none')) {
        if (!notifCard.contains(e.target) && (!notifBtn || !notifBtn.contains(e.target))) {
            notifCard.classList.add('d-none');
            if (notifBtn) notifBtn.classList.remove('active');
        }
    }
    if (configCard && !configCard.classList.contains('d-none')) {
        if (!configCard.contains(e.target) && (!configBtn || !configBtn.contains(e.target))) {
            configCard.classList.add('d-none');
            if (configBtn) configBtn.classList.remove('active');
        }
    }
});

function syncTopbarNotifications() {
    const pushVal = document.getElementById('topSwitchPush')?.checked ? 1 : 0;
    const msgVal  = document.getElementById('topSwitchMessages')?.checked ? 1 : 0;

    // Sincronizar también si estamos en configuracion.php?tab=notificaciones
    const pagePush = document.querySelector('input[name="notify_all"]');
    const pageMsg  = document.querySelector('input[name="notify_messages"]');

    if (pagePush) pagePush.checked = !!pushVal;
    if (pageMsg)  pageMsg.checked  = !!msgVal;

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('form_type', 'save_notifications');
    if (pushVal) formData.append('notify_all', '1');
    if (msgVal)  formData.append('notify_messages', '1');
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('configuracion.php?tab=notificaciones', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(() => {});
}


/**
 * Funciones actualizadas para Mensajes/Chat, Campanita de Notificaciones y Pantallas de Clientes
 */
function updateMessageCountersUI(counts) {
    if (!counts) return;
    const folders = ['Principal', 'Favoritos', 'Enviados', 'Borrador', 'Importante', 'Papelera'];
    folders.forEach((f) => {
        const el = document.getElementById('countFolder-' + f);
        if (el && typeof counts[f] !== 'undefined') {
            el.textContent = counts[f];
        }
    });

    // Actualizar estado de la campanita del Topbar según mensajes sin leer
    const bellBtn = document.getElementById('btnTopbarNotif');
    const bellBadge = document.getElementById('topbarUnreadBadge');
    const alertBadge = document.getElementById('topbarNotifAlertText');
    const unreadBanner = document.getElementById('topbarUnreadBanner');
    const unreadCount = parseInt(counts.unread || 0, 10);

    if (bellBtn) {
        if (unreadCount > 0) {
            bellBtn.classList.add('has-unread', 'active');
            bellBtn.title = unreadCount + ' mensaje(s) nuevo(s)';
        } else {
            bellBtn.classList.remove('has-unread');
            if (document.getElementById('topbarNotifCard')?.classList.contains('d-none')) {
                bellBtn.classList.remove('active');
            }
            bellBtn.title = 'Notificaciones';
        }
    }
    if (bellBadge) {
        bellBadge.textContent = unreadCount;
        bellBadge.classList.toggle('d-none', unreadCount <= 0);
    }
    if (alertBadge) {
        alertBadge.textContent = unreadCount + ' nuevo(s)';
        alertBadge.classList.toggle('d-none', unreadCount <= 0);
    }
    if (unreadBanner) {
        unreadBanner.classList.toggle('d-none', unreadCount <= 0);
    }
}

function toggleMessageStar(msgId, btn, currentFolder) {
    if (!btn) return;
    const isStarred = btn.classList.toggle('starred');
    btn.innerHTML = isStarred
        ? '<svg width="17" height="16" viewBox="0 0 17 16" fill="#FFD56D" stroke="#FFD56D" stroke-width="1.2"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>'
        : '<svg width="17" height="16" viewBox="0 0 17 16" fill="none" stroke="#B5B5B5" stroke-width="1.3"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>';

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'toggle_star');
    formData.append('msg_id', msgId);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('mensajes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.counts) {
            updateMessageCountersUI(data.counts);
        }
        // Si estamos dentro de la carpeta Favoritos y se quita la estrella, el mensaje cambia de lugar inmediatamente
        const navFolder = currentFolder || document.getElementById('msgFoldersNav')?.getAttribute('data-current-folder') || '';
        if (navFolder === 'Favoritos' && !isStarred) {
            const row = document.getElementById('msgRow-' + msgId);
            if (row) row.remove();
        }
    })
    .catch(() => {});
}

function escapeHtmlChat(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/\n/g, '<br>');
}

function renderChatBubblesList(bubbles) {
    const container = document.getElementById('openChatBubbles');
    if (!container) return;
    const isClientMode = container.getAttribute('data-client-mode') === '1';
    const list = Array.isArray(bubbles) ? bubbles : [];
    container.innerHTML = list.map((b) => {
        const isOut = (b.role === 'outgoing');
        const textHtml = escapeHtmlChat(b.text || '');
        const timeStr  = escapeHtmlChat(b.time || (isOut ? '6.34 pm' : '6.30 pm'));
        if (!isOut) {
            const avatarHtml = isClientMode
                ? `<div class="chat-avatar-circle"><span class="brand-d3iem-mini">D3</span></div>`
                : `<div class="chat-avatar-circle admin-client-avatar"></div>`;
            return `
                <div class="chat-bubble-row incoming">
                    ${avatarHtml}
                    <div class="chat-bubble incoming-bubble">
                        <div class="chat-bubble-text">${textHtml}</div>
                        <div class="chat-bubble-meta">
                            <span>${timeStr}</span>
                            <span class="chat-dots-icon">⋮</span>
                        </div>
                    </div>
                </div>
            `;
        } else {
            return `
                <div class="chat-bubble-row outgoing">
                    <div class="chat-bubble outgoing-bubble">
                        <div class="chat-bubble-text">${textHtml}</div>
                        <div class="chat-bubble-meta">
                            <span>${timeStr}</span>
                            <span class="chat-dots-icon">⋮</span>
                        </div>
                    </div>
                </div>
            `;
        }
    }).join('');
    container.scrollTop = container.scrollHeight;
}

function getBadgeClassByLabel(lbl) {
    if (lbl === 'Nuevo Cliente') return 'msg-badge-teal';
    if (lbl === 'Interno') return 'msg-badge-orange';
    if (lbl === 'Importante') return 'msg-badge-purple';
    return 'msg-badge-blue';
}

function openChatConversation(msg) {
    if (!msg) return;
    const listView  = document.getElementById('inboxListView');
    const openView  = document.getElementById('openMessageView');
    const senderEl  = document.getElementById('openChatSender');
    const badgeEl   = document.getElementById('openChatBadge');
    const idInput   = document.getElementById('chatActiveMsgId');

    if (senderEl) senderEl.textContent = msg.sender || 'Emanuel Cordova';
    if (badgeEl) {
        const lbl = msg.label || 'Cliente';
        badgeEl.textContent = lbl;
        badgeEl.className = 'msg-label-badge ' + getBadgeClassByLabel(lbl);
    }
    if (idInput) idInput.value = msg.id;

    const bubbles = Array.isArray(msg.bubbles) && msg.bubbles.length > 0
        ? msg.bubbles
        : [{ role: 'incoming', text: msg.body || msg.subject || '', time: (msg.time || '6.30 pm').toLowerCase() }];
    renderChatBubblesList(bubbles);

    if (listView) listView.classList.add('d-none');
    if (openView) openView.classList.remove('d-none');

    // Marcar como leído en la fila y en la base de datos
    const row = document.getElementById('msgRow-' + msg.id);
    if (row) {
        row.classList.remove('row-unread');
        row.querySelector('.unread-dot-indicator')?.remove();
    }

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'mark_read');
    formData.append('msg_id', msg.id);
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('mensajes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.counts) updateMessageCountersUI(data.counts);
    })
    .catch(() => {});

    const replyInp = document.getElementById('chatReplyInput');
    if (replyInp) replyInp.focus();
}

function closeOpenChatView() {
    const listView = document.getElementById('inboxListView');
    const openView = document.getElementById('openMessageView');
    if (openView) openView.classList.add('d-none');
    if (listView) listView.classList.remove('d-none');

    // Limpiar parámetro msg_id u order_code de la URL sin recargar
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.delete('msg_id');
        url.searchParams.delete('order_code');
        window.history.replaceState({}, '', url.toString());
    }
}

function sendChatReply(e) {
    if (e) e.preventDefault();
    const mid   = document.getElementById('chatActiveMsgId')?.value || '0';
    const input = document.getElementById('chatReplyInput');
    if (!input || !input.value.trim()) return false;

    const replyText = input.value.trim();
    input.value = '';

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData  = new FormData();
    formData.append('post_action', 'reply_chat');
    formData.append('msg_id', mid);
    formData.append('reply_text', replyText);
    formData.append('bubble_role', 'outgoing');
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('mensajes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.ok) {
            if (data.bubbles) renderChatBubblesList(data.bubbles);
            if (data.counts) updateMessageCountersUI(data.counts);
        }
    })
    .catch(() => {});

    return false;
}

function toggleOpenChatStar() {
    const mid = document.getElementById('chatActiveMsgId')?.value || '0';
    if (!mid || mid === '0') return;
    const rowStarBtn = document.querySelector('#msgRow-' + mid + ' .inbox-star-btn');
    if (rowStarBtn) {
        toggleMessageStar(mid, rowStarBtn);
    } else {
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const formData = new FormData();
        formData.append('post_action', 'toggle_star');
        formData.append('msg_id', mid);
        if (csrfInput) formData.append('csrf_token', csrfInput.value);
        fetch('mensajes.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data && data.counts) updateMessageCountersUI(data.counts);
        })
        .catch(() => {});
    }
}

function deleteOpenChatMessage() {
    const mid = document.getElementById('chatActiveMsgId')?.value || '0';
    if (!mid || mid === '0') return;
    deleteSingleMessage(mid);
}

/**
 * Filtros interactivos de Catálogo Cliente (Desktop Pills + Mobile Slide-Over Drawer)
 */
let activeClientCategory = 'All';
let activeClientSubline  = 'All';
let activeClientMuscle   = 'All';

function selectClientCategory(btn, catName) {
    activeClientCategory = catName || 'All';
    activeClientSubline  = 'All';
    document.querySelectorAll('#clientCategoriesNav .client-cat-pill').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    syncMobileDrawerUI();
    filterClientCatalog();
}

function openMobileFilterDrawer() {
    const drawer = document.getElementById('mobileCatalogFilterDrawer');
    const backdrop = document.getElementById('mobileCatalogFilterBackdrop');
    if (!drawer || !backdrop) return;
    syncMobileDrawerUI();
    backdrop.classList.add('open');
    drawer.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function closeMobileFilterDrawer() {
    const drawer = document.getElementById('mobileCatalogFilterDrawer');
    const backdrop = document.getElementById('mobileCatalogFilterBackdrop');
    if (!drawer || !backdrop) return;
    backdrop.classList.remove('open');
    drawer.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

function selectMobileFilterLine(catName, btn) {
    activeClientCategory = catName || 'All';
    activeClientSubline = 'All';

    // Sincronizar pastillas desktop si existen
    document.querySelectorAll('#clientCategoriesNav .client-cat-pill').forEach(b => {
        const isMatch = normalizeSearchText(b.getAttribute('data-cat') || '') === normalizeSearchText(activeClientCategory);
        b.classList.toggle('active', isMatch);
    });

    syncMobileDrawerUI();
    applyActiveCatalogFilters();
}

function selectMobileFilterSubcat(subline, btn) {
    activeClientSubline = subline || 'All';
    syncMobileDrawerUI();
    applyActiveCatalogFilters();
}

function selectMobileFilterMuscle(muscle, btn) {
    if (activeClientMuscle === muscle) {
        activeClientMuscle = 'All';
    } else {
        activeClientMuscle = muscle || 'All';
    }
    syncMobileDrawerUI();
    applyActiveCatalogFilters();
}

function resetMobileCatalogFilters() {
    activeClientCategory = 'All';
    activeClientSubline  = 'All';
    activeClientMuscle   = 'All';
    document.querySelectorAll('#clientCategoriesNav .client-cat-pill').forEach(b => {
        b.classList.toggle('active', (b.getAttribute('data-cat') || '') === 'All');
    });
    syncMobileDrawerUI();
    applyActiveCatalogFilters();
}

function syncMobileDrawerUI() {
    const catNorm = normalizeSearchText(activeClientCategory || 'All');
    const subNorm = normalizeSearchText(activeClientSubline || 'All');
    const musNorm = normalizeSearchText(activeClientMuscle || 'All');

    // Líneas (Drawer Móvil + Sidebar Desktop/Tablet)
    document.querySelectorAll('#drawerLinesList .mobile-filter-row, #desktopLinesList .mobile-filter-row').forEach(row => {
        const rCat = normalizeSearchText(row.getAttribute('data-line-cat') || 'All');
        row.classList.toggle('active', rCat === catNorm);
    });

    // Subcategorías (filtrar visibles según la línea seleccionada en ambos)
    document.querySelectorAll('#drawerSubcatsList li[data-parent-cat], #desktopSubcatsList li[data-parent-cat]').forEach(li => {
        const pCat = normalizeSearchText(li.getAttribute('data-parent-cat') || '');
        li.style.display = (catNorm === 'all' || pCat === catNorm) ? '' : 'none';
    });

    document.querySelectorAll('#drawerSubcatsList .mobile-filter-row, #desktopSubcatsList .mobile-filter-row').forEach(row => {
        const rSub = normalizeSearchText(row.getAttribute('data-subline') || 'All');
        row.classList.toggle('active', rSub === subNorm);
    });

    // Grupos musculares (ambos)
    document.querySelectorAll('#drawerMusclesGrid .mobile-muscle-item, #desktopMusclesGrid .mobile-muscle-item').forEach(btn => {
        const bMus = normalizeSearchText(btn.getAttribute('data-muscle') || '');
        btn.classList.toggle('active', musNorm !== 'all' && bMus === musNorm);
    });

    // Botón Limpiar en Sidebar Desktop/Tablet
    const desktopResetBtn = document.getElementById('desktopFilterResetBtn');
    if (desktopResetBtn) {
        const hasAnyFilter = (activeClientCategory !== 'All' || activeClientSubline !== 'All' || activeClientMuscle !== 'All');
        desktopResetBtn.classList.toggle('d-none', !hasAnyFilter);
    }

    // Badge y chips activos debajo del botón Filtrar Catálogo
    const activeChips = [];
    if (activeClientCategory !== 'All') {
        const activeLineEl = document.querySelector('#drawerLinesList .mobile-filter-row.active');
        activeChips.push({
            type: 'line',
            label: activeLineEl ? activeLineEl.textContent.trim() : activeClientCategory
        });
    }
    if (activeClientSubline !== 'All') {
        activeChips.push({ type: 'sub', label: activeClientSubline });
    }
    if (activeClientMuscle !== 'All') {
        activeChips.push({ type: 'muscle', label: activeClientMuscle });
    }

    const badge = document.getElementById('mobileFilterActiveBadge');
    if (badge) {
        if (activeChips.length > 0) {
            badge.textContent = String(activeChips.length);
            badge.classList.remove('d-none');
        } else {
            badge.classList.add('d-none');
        }
    }

    const summaryEl = document.getElementById('mobileActiveFiltersSummary');
    if (summaryEl) {
        if (activeChips.length === 0) {
            summaryEl.innerHTML = '';
            summaryEl.classList.add('d-none');
        } else {
            summaryEl.innerHTML = activeChips.map(c => {
                const safeLabel = String(c.label ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
                const safeType = String(c.type ?? '').replace(/[^a-z]/gi, '');
                return `<span class="mobile-active-filter-chip">${safeLabel} <button type="button" onclick="clearSingleMobileFilter('${safeType}')" aria-label="Quitar filtro">×</button></span>`;
            }).join('');
            summaryEl.classList.remove('d-none');
        }
    }
}

function clearSingleMobileFilter(type) {
    if (type === 'line') {
        activeClientCategory = 'All';
        activeClientSubline = 'All';
    } else if (type === 'sub') {
        activeClientSubline = 'All';
    } else if (type === 'muscle') {
        activeClientMuscle = 'All';
    }
    syncMobileDrawerUI();
    applyActiveCatalogFilters();
}

function startCatalogVoiceSearch() {
    const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
    const input = document.getElementById('clientCatalogSearch');
    const micBtn = document.getElementById('btnCatalogVoiceSearch');
    if (!SpeechRec) {
        if (input) input.focus();
        return;
    }
    try {
        const rec = new SpeechRec();
        rec.lang = 'es-AR';
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        if (micBtn) micBtn.classList.add('listening');
        rec.onresult = function (e) {
            const transcript = (e.results && e.results[0] && e.results[0][0]) ? e.results[0][0].transcript : '';
            if (input && transcript) {
                input.value = transcript;
                filterClientCatalog(transcript);
            }
        };
        rec.onend = function () {
            if (micBtn) micBtn.classList.remove('listening');
        };
        rec.onerror = function () {
            if (micBtn) micBtn.classList.remove('listening');
        };
        rec.start();
    } catch (_) {
        if (micBtn) micBtn.classList.remove('listening');
        if (input) input.focus();
    }
}

function filterClientCatalog(customQuery) {
    const searchInput = document.getElementById('clientCatalogSearch');
    const rawVal = (typeof customQuery === 'string')
        ? customQuery
        : (searchInput ? searchInput.value : '');
    const qNorm = normalizeSearchText(rawVal);
    const catNorm = normalizeSearchText(activeClientCategory || 'All');
    const subNorm = normalizeSearchText(activeClientSubline || 'All');
    const musNorm = normalizeSearchText(activeClientMuscle || 'All');

    // Sincronizar topbar search si el foco está en el input del catálogo
    const topbarInp = document.getElementById('topbarSearchInput');
    if (topbarInp && document.activeElement === searchInput) {
        topbarInp.value = rawVal;
    }

    const terms = qNorm.split(/\s+/).filter(Boolean);
    const cards = document.querySelectorAll('#clientCatalogGrid .client-catalog-card');
    let visibleCount = 0;

    cards.forEach((card) => {
        if (matchesCatalogFilterItem(card, terms, catNorm, subNorm, musNorm)) {
            card.style.display = '';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    updateMobileFilterResultsCount(visibleCount);

    const noResEl = document.getElementById('catalogNoResults');
    if (noResEl) {
        if (visibleCount === 0 && cards.length > 0) {
            noResEl.classList.remove('d-none');
        } else {
            noResEl.classList.add('d-none');
        }
    }
}

function clearCatalogSearch() {
    const s1 = document.getElementById('clientCatalogSearch');
    const s2 = document.getElementById('topbarSearchInput');
    if (s1) s1.value = '';
    if (s2) s2.value = '';
    activeClientCategory = 'All';
    activeClientSubline  = 'All';
    activeClientMuscle   = 'All';
    document.querySelectorAll('#clientCategoriesNav .client-cat-pill').forEach(b => {
        b.classList.toggle('active', (b.getAttribute('data-cat') || '') === 'All');
    });
    syncMobileDrawerUI();
    filterClientCatalog('');
}

/**
 * Controlador de búsqueda unificada en tiempo real para la barra superior (Topbar)
 */
function handleTopbarSearchInput(val) {
    const clientSearch = document.getElementById('clientCatalogSearch');
    if (clientSearch && document.activeElement !== clientSearch) {
        clientSearch.value = val;
    }

    if (document.getElementById('clientCatalogGrid')) {
        filterClientCatalog(val);
        return;
    }

    if (document.getElementById('adminProductsGrid')) {
        filterAdminProducts(val);
        return;
    }

    if (document.getElementById('stockTable')) {
        const stockInp = document.getElementById('stockSearchInput');
        if (stockInp && document.activeElement !== stockInp) {
            stockInp.value = val;
        }
        filterStockTable(val);
        return;
    }

    if (document.getElementById('inboxSearchInput')) {
        const inboxInp = document.getElementById('inboxSearchInput');
        if (inboxInp && document.activeElement !== inboxInp) {
            inboxInp.value = val;
        }
        filterInboxRows(val);
        return;
    }
}

function handleTopbarSearchSubmit(e, form) {
    if (document.getElementById('clientCatalogGrid') ||
        document.getElementById('adminProductsGrid') ||
        document.getElementById('stockTable') ||
        document.getElementById('inboxSearchInput')) {
        if (e) e.preventDefault();
        return false;
    }
    return true;
}

/**
 * Buscador AJAX que realiza petición HTTP al servidor para filtrar productos en la base de datos
 * reconociendo Título, Detalle, Categoría y Subcategoría (lowercase, uppercase o mixto)
 */
async function searchProductsAjax(query, endpoint) {
    const targetUrl = endpoint || (document.getElementById('clientCatalogGrid') ? 'catalogo.php' : 'productos.php');
    try {
        const res = await fetch(`${targetUrl}?ajax_search=1&q=${encodeURIComponent(query || '')}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) return null;
        return await res.json();
    } catch (err) {
        console.warn('Error en búsqueda AJAX:', err);
        return null;
    }
}

function markAllMessagesRead() {
    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'mark_read');
    formData.append('msg_id', '0');
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    fetch('mensajes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        document.querySelectorAll('.inbox-row.row-unread').forEach(r => r.classList.remove('row-unread'));
        document.querySelectorAll('.unread-dot-indicator').forEach(d => d.remove());
        if (data && data.counts) updateMessageCountersUI(data.counts);
    })
    .catch(() => {});
}

function submitBulkMessages(actionName) {
    const form = document.getElementById('inboxBulkForm');
    const actInput = document.getElementById('inboxBulkAction');
    if (!form || !actInput) return;
    actInput.value = actionName;
    form.submit();
}

function deleteSingleMessage(msgId) {
    const row = document.getElementById('msgRow-' + msgId);
    if (row) {
        const cb = row.querySelector('.inbox-checkbox');
        if (cb) cb.checked = true;
    }
    submitBulkMessages('delete_selected');
}

function switchClientEditTab(tabName, btn) {
    document.querySelectorAll('.client-edit-pane').forEach(el => el.classList.add('d-none'));
    document.querySelectorAll('.settings-tabs-two .settings-tab-btn').forEach(el => el.classList.remove('active'));

    const target = document.getElementById('clientTabPane-' + tabName);
    if (target) target.classList.remove('d-none');
    if (btn) btn.classList.add('active');
}

function previewImgTarget(input, imgId) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = document.getElementById(imgId);
        if (img) img.src = e.target.result;
    };
    reader.readAsDataURL(input.files[0]);
}


/**
 * 1. Estado Online / Offline en Topbar (mockups/Top Bar Online.png & Top Bar Offline.png)
 */
function applyTopbarConnectionUI(isOnline) {
    const dot = document.getElementById('topbarConnectionDot');
    if (!dot) return;
    if (isOnline) {
        dot.classList.remove('is-offline');
        dot.classList.add('is-online');
        dot.title = 'Estado: Online (Conectado)';
    } else {
        dot.classList.remove('is-online');
        dot.classList.add('is-offline');
        dot.title = 'Estado: Offline (Sin conexión)';
    }
}

function toggleOnlineOfflineState() {
    const dot = document.getElementById('topbarConnectionDot');
    if (!dot) return;
    const currentlyOnline = dot.classList.contains('is-online');
    applyTopbarConnectionUI(!currentlyOnline);
}

window.addEventListener('online', () => applyTopbarConnectionUI(true));
window.addEventListener('offline', () => applyTopbarConnectionUI(false));
document.addEventListener('DOMContentLoaded', () => {
    if (typeof navigator.onLine === 'boolean') {
        applyTopbarConnectionUI(navigator.onLine);
    }
});

/**
 * 2. Carrusel de imágenes instantáneo (0ms) en tarjetas de Productos, Catálogo y Modal de Detalle (< >)
 */
function cycleSliderBox(box, imgEl, dir) {
    if (!box || !imgEl) return;
    let imgs = [];
    try {
        imgs = JSON.parse(box.getAttribute('data-images') || '[]');
    } catch (e) {
        imgs = [];
    }
    if (!Array.isArray(imgs) || imgs.length <= 1) return;

    let currentIdx = parseInt(box.getAttribute('data-idx') || '0', 10);
    if (isNaN(currentIdx)) currentIdx = 0;
    const nextIdx = (currentIdx + dir + imgs.length) % imgs.length;

    box.setAttribute('data-idx', String(nextIdx));
    preloadImageUrls(imgs, true);

    const nextUrl = imgs[nextIdx];
    if (nextUrl) {
        imgEl.loading = 'eager';
        imgEl.decoding = 'sync';
        try { imgEl.fetchPriority = 'high'; } catch (_) {}
        imgEl.style.opacity = '1';
        if (imgEl.getAttribute('src') !== nextUrl) {
            imgEl.src = nextUrl;
        }
    }
}

function cycleProductCardImage(arrowEl, dir) {
    const box = arrowEl ? arrowEl.closest('[data-images]') : null;
    if (!box) return;
    cycleSliderBox(box, box.querySelector('img'), dir);
}

function cycleDetailModalImage(dir) {
    cycleSliderBox(
        document.getElementById('detailModalImageBox'),
        document.getElementById('detailModalImg'),
        dir
    );
}

/**
 * 3. Selector de cantidad [- 1 +] en Modal Detalles del Catálogo Cliente (mockups/Inicio Catalogo - Detalle de producto.png)
 */
function changeDetailModalQty(delta) {
    const inp = document.getElementById('detailModalQtyInput');
    const disp = document.getElementById('detailModalQtyDisplay');
    if (!inp || !disp) return;

    const current = parseInt(inp.value || '1', 10);
    const nextVal = Math.max(1, current + delta);
    inp.value = String(nextVal);
    disp.textContent = String(nextVal);
    disp.classList.remove('ecom-pop');
    void disp.offsetWidth;
    disp.classList.add('ecom-pop');
    setTimeout(() => disp.classList.remove('ecom-pop'), 260);
}

/**
 * Cambia el contador de unidades [- 1 +] directamente en la tarjeta de producto del catálogo
 */
function changeCardQty(btn, delta) {
    const stepper = btn ? btn.closest('.client-card-qty-stepper') : null;
    const numEl = stepper ? stepper.querySelector('.client-card-qty-num') : null;
    if (!numEl) return;

    const current = parseInt(numEl.getAttribute('data-qty') || numEl.textContent || '1', 10) || 1;
    const nextVal = Math.max(1, current + delta);
    numEl.setAttribute('data-qty', String(nextVal));
    numEl.textContent = String(nextVal);
    numEl.classList.remove('ecom-pop');
    void numEl.offsetWidth;
    numEl.classList.add('ecom-pop');
    setTimeout(() => numEl.classList.remove('ecom-pop'), 260);
}

/**
 * Agrega un producto al pedido directamente desde la tarjeta de catálogo sin salir de catalogo.php
 */
function addCardProductToOrder(productId, btn) {
    if (!btn) return;
    const card = btn.closest('.client-catalog-card');
    const numEl = card ? card.querySelector('.client-card-qty-num') : null;
    const qty = numEl ? Math.max(1, parseInt(numEl.getAttribute('data-qty') || numEl.textContent || '1', 10) || 1) : 1;

    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const formData = new FormData();
    formData.append('post_action', 'add_to_cart');
    formData.append('product_id', String(productId));
    formData.append('quantity', String(qty));
    if (csrfInput) formData.append('csrf_token', csrfInput.value);

    const origText = btn.textContent;
    btn.disabled = true;
    btn.textContent = '¡Agregado! ✓';

    fetch('catalogo.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then((r) => r.json())
    .then((data) => {
        if (data && data.ok) {
            updateTopbarCartVisualState(Number(data.cart_count || 1) > 0);
            showEcommerceToast('Producto agregado al pedido');
        }
        setTimeout(() => {
            btn.disabled = false;
            btn.textContent = origText;
            if (numEl) {
                numEl.setAttribute('data-qty', '1');
                numEl.textContent = '1';
            }
        }, 650);
    })
    .catch(() => {
        btn.disabled = false;
        btn.textContent = origText;
    });
}

/**
 * 4. Funciones Reactivas Instantáneas (0ms) del Carrito de Pedido Cliente
 */
function formatArsCurrencyApp(num, withSpace) {
    const rounded = Math.round(Number(num) || 0);
    const formatted = rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (withSpace ? '$ ' : '$') + formatted;
}

function pulseCartEl(el, cls) {
    if (!el) return;
    el.classList.remove(cls);
    void el.offsetWidth;
    el.classList.add(cls);
    setTimeout(() => el.classList.remove(cls), 360);
}

function recalculateCartDOM() {
    const rows = document.querySelectorAll('#cartItemsContainer .cart-item-row:not(.removing)');
    let subtotal = 0;

    rows.forEach((r) => {
        const uPrice = parseFloat(r.getAttribute('data-unit-price') || '0');
        let qty = parseInt(r.getAttribute('data-qty') || '1', 10);
        if (isNaN(qty) || qty < 1) qty = 1;
        subtotal += (uPrice * qty);
    });

    const shipping = rows.length > 0 ? 3000 : 0;
    const total = subtotal + shipping;

    const subEl = document.getElementById('cartSummarySubtotal');
    const ivaEl = document.getElementById('cartSummaryIva');
    const shpEl = document.getElementById('cartSummaryShipping');
    const totEl = document.getElementById('cartSummaryTotal');

    if (subEl) {
        subEl.textContent = formatArsCurrencyApp(subtotal, true);
        pulseCartEl(subEl, 'ecom-price-pulse');
    }
    if (ivaEl) ivaEl.textContent = '$ 0.00';
    if (shpEl) shpEl.textContent = formatArsCurrencyApp(shipping, true);
    if (totEl) {
        totEl.textContent = formatArsCurrencyApp(total, true);
        pulseCartEl(totEl, 'ecom-price-pulse');
    }
    updateTopbarCartVisualState(rows.length > 0);
}

function updateCartSummaryUI(summary) {
    if (!summary) return;
    const subEl = document.getElementById('cartSummarySubtotal');
    const ivaEl = document.getElementById('cartSummaryIva');
    const shpEl = document.getElementById('cartSummaryShipping');
    const totEl = document.getElementById('cartSummaryTotal');

    if (subEl && summary.subtotal_formatted) subEl.textContent = summary.subtotal_formatted;
    if (ivaEl && summary.iva_formatted)      ivaEl.textContent = summary.iva_formatted;
    if (shpEl && summary.shipping_formatted) shpEl.textContent = summary.shipping_formatted;
    if (totEl && summary.total_formatted)    totEl.textContent = summary.total_formatted;
}

function updateCartItemQty(cartId, delta) {
    const row = document.getElementById('cartRow-' + cartId);
    let newQty = 1;
    if (row) {
        const uPrice = parseFloat(row.getAttribute('data-unit-price') || '0');
        let curQty = parseInt(row.getAttribute('data-qty') || '1', 10);
        if (isNaN(curQty) || curQty < 1) curQty = 1;
        newQty = Math.max(1, curQty + Number(delta));
        row.setAttribute('data-qty', String(newQty));

        const stepEl = document.getElementById('cartRowStepNum-' + cartId);
        const padEl  = document.getElementById('cartRowQtyPad-' + cartId);
        const totEl  = document.getElementById('cartRowTotal-' + cartId);

        if (stepEl) {
            stepEl.textContent = String(newQty);
            pulseCartEl(stepEl, 'ecom-pop');
        }
        if (padEl) {
            padEl.textContent = newQty < 10 ? ('0' + newQty) : String(newQty);
        }
        if (totEl) {
            totEl.textContent = formatArsCurrencyApp(uPrice * newQty, false);
            pulseCartEl(totEl, 'ecom-price-pulse');
        }
        recalculateCartDOM();
    }

    const csrf = document.getElementById('cartPageCsrfToken')?.value ||
                 document.querySelector('input[name="csrf_token"]')?.value || '';
    const formData = new FormData();
    formData.append('post_action', 'update_cart_qty');
    formData.append('cart_id', String(cartId));
    formData.append('delta', String(delta));
    formData.append('new_qty', String(newQty));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.ok && data.summary) {
            updateCartSummaryUI(data.summary);
        }
    })
    .catch(() => {});
}

function toggleCartItemConfirm(cartId, btn) {
    if (!btn) return;
    const row = document.getElementById('cartRow-' + cartId);
    const curConf = row ? (row.getAttribute('data-confirmed') === '1') : false;
    const nextConf = !curConf;
    if (row) row.setAttribute('data-confirmed', nextConf ? '1' : '0');

    const img = btn.querySelector('img');
    if (img) {
        img.src = nextConf ? 'icons/confirm.Icon.svg' : 'icons/Delete Todo.svg';
        pulseCartEl(btn, 'ecom-pop');
    }
    btn.title = nextConf ? 'Confirmado' : 'Marcar como confirmado';

    const csrf = document.getElementById('cartPageCsrfToken')?.value ||
                 document.querySelector('input[name="csrf_token"]')?.value || '';
    const formData = new FormData();
    formData.append('post_action', 'toggle_cart_confirm');
    formData.append('cart_id', String(cartId));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(() => {});
}

function removeCartItem(cartId) {
    const row = document.getElementById('cartRow-' + cartId);
    if (row) {
        row.classList.add('removing');
        recalculateCartDOM();
        setTimeout(() => {
            row.remove();
            const remaining = document.querySelectorAll('#cartItemsContainer .cart-item-row');
            if (remaining.length === 0) {
                const container = document.getElementById('cartItemsContainer');
                if (container) {
                    container.innerHTML = `
                        <div class="text-center py-5 px-3" id="emptyCartBox">
                            <p class="text-secondary mb-3">Tu carrito de pedido está vacío actualmente.</p>
                            <a href="catalogo.php" class="btn-harmony-red text-decoration-none px-4 py-2">+ Ir al Catálogo de Productos</a>
                        </div>
                    `;
                }
                const btnSol = document.getElementById('btnCartSolicitar') || document.querySelector('.btn-cart-solicitar');
                if (btnSol) {
                    btnSol.disabled = true;
                    btnSol.style.opacity = '0.6';
                }
                const noticeBox = document.getElementById('guestCartNoticeBox');
                if (noticeBox) noticeBox.classList.add('d-none');
            }
        }, 250);
    }

    const csrf = document.getElementById('cartPageCsrfToken')?.value ||
                 document.querySelector('input[name="csrf_token"]')?.value || '';
    const formData = new FormData();
    formData.append('post_action', 'remove_cart_item');
    formData.append('cart_id', String(cartId));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.ok && data.summary) {
            updateCartSummaryUI(data.summary);
        }
    })
    .catch(() => {});
}
