// assets/js/main.js
// EcoMart — Global JavaScript

// ── Cart Badge Update (called after add-to-cart) ──────────────

function updateCartBadge(count) {
  let badge = document.getElementById('cartBadge');
  if (count > 0) {
    if (!badge) {
      badge = document.createElement('span');
      badge.id = 'cartBadge';
      badge.className = 'badge';
      document.querySelector('.cart-btn')?.appendChild(badge);
    }
    badge.textContent = count;
    badge.style.animation = 'none';
    requestAnimationFrame(() => { badge.style.animation = 'popIn .3s ease'; });
  } else if (badge) {
    badge.remove();
  }
}

// ── Add to Cart ───────────────────────────────────────────────

async function addToCart(productId, quantity = 1) {
  const btn = document.querySelector(`[data-cart-id="${productId}"]`);
  if (btn) {
    btn.disabled = true;
    btn.textContent = '⏳ Adding…';
  }

  try {
    const res  = await fetch('/ecomart/api/cart.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'add', product_id: productId, quantity })
    });
    const data = await res.json();

    if (data.success) {
      updateCartBadge(data.cart_count);
      showToast('✅ Added to cart!', 'success');
      if (btn) { btn.textContent = '✅ Added!'; setTimeout(() => { btn.textContent = '🛒 Add to Cart'; btn.disabled = false; }, 2000); }
    } else {
      showToast(data.message || 'Could not add to cart', 'error');
      if (btn) { btn.textContent = '🛒 Add to Cart'; btn.disabled = false; }
    }
  } catch (e) {
    showToast('Network error. Please try again.', 'error');
    if (btn) { btn.textContent = '🛒 Add to Cart'; btn.disabled = false; }
  }
}

// ── Toggle Wishlist ───────────────────────────────────────────

async function toggleWishlist(productId, btn) {
  try {
    const res  = await fetch('/ecomart/api/wishlist.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ product_id: productId })
    });
    const data = await res.json();
    if (data.success) {
      btn.textContent  = data.wishlisted ? '❤️' : '🤍';
      btn.title        = data.wishlisted ? 'Remove from wishlist' : 'Add to wishlist';
      showToast(data.wishlisted ? '❤️ Wishlisted!' : 'Removed from wishlist', 'info');
    } else if (data.redirect) {
      window.location.href = data.redirect;
    }
  } catch (e) {
    showToast('Please sign in to use wishlist', 'info');
  }
}

// ── Toast Notifications ───────────────────────────────────────

function showToast(message, type = 'info') {
  const container = document.getElementById('flashContainer');
  if (!container) return;

  const toast = document.createElement('div');
  toast.className = `flash flash--${type}`;
  toast.innerHTML = `<span>${message}</span><button onclick="this.parentElement.remove()">×</button>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transform = 'translateX(100%)';
    toast.style.transition = '.3s ease';
    setTimeout(() => toast.remove(), 300);
  }, 3500);
}

// ── Eco Score Filter (Product Listing Page) ───────────────────

function initEcoFilter() {
  const slider   = document.getElementById('ecoMin');
  const valueEl  = document.getElementById('ecoValue');
  if (!slider) return;

  slider.addEventListener('input', () => {
    const min = parseInt(slider.value);
    valueEl.textContent = min;

    document.querySelectorAll('.product-card').forEach(card => {
      const score = parseInt(card.dataset.ecoScore ?? '0');
      card.closest('.product-card-wrap').style.display = score >= min ? '' : 'none';
    });
  });
}

// ── Image Preview on File Input ────────────────────────────────

function initImagePreview(inputId, previewId) {
  const input   = document.getElementById(inputId);
  const preview = document.getElementById(previewId);
  if (!input || !preview) return;

  input.addEventListener('change', () => {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
      preview.src     = e.target.result;
      preview.style.display = 'block';
    };
    reader.readAsDataURL(file);
  });
}

// ── Mobile Nav ────────────────────────────────────────────────

function initMobileNav() {
  const btn     = document.getElementById('mobileMenuBtn');
  const actions = document.querySelector('.navbar__actions');
  const search  = document.querySelector('.navbar__search');
  if (!btn) return;

  btn.addEventListener('click', () => {
    [actions, search].forEach(el => {
      if (!el) return;
      el.style.display = el.style.display === 'flex' ? '' : 'flex';
    });
  });
}

// ── Auto-dismiss flashes after 5s ─────────────────────────────

function initFlashAutoDismiss() {
  document.querySelectorAll('.flash').forEach(el => {
    setTimeout(() => {
      el.style.opacity   = '0';
      el.style.transform = 'translateX(100%)';
      el.style.transition = '.3s ease';
      setTimeout(() => el.remove(), 300);
    }, 5000);
  });
}

// ── Quantity Controls ─────────────────────────────────────────

function initQtyControls() {
  document.querySelectorAll('.qty-control').forEach(ctrl => {
    const input = ctrl.querySelector('.qty-input');
    ctrl.querySelector('.qty-minus')?.addEventListener('click', () => {
      if (input.value > 1) input.value--;
    });
    ctrl.querySelector('.qty-plus')?.addEventListener('click', () => {
      input.value++;
    });
  });
}


// ── Dropdown Menus (click to open, click outside to close) ────

function initDropdowns() {
  const dropdowns = [
    { btn: 'userMenuBtn',  menu: 'userDropdown'  },
    { btn: 'langBtn',      menu: 'langDropdown'  },
  ];

  dropdowns.forEach(({ btn, menu }) => {
    const btnEl  = document.getElementById(btn);
    const menuEl = document.getElementById(menu);
    if (!btnEl || !menuEl) return;

    // Click button to toggle
    btnEl.addEventListener('click', (e) => {
      e.stopPropagation();
      const isOpen = menuEl.classList.contains('open');

      // Close all other dropdowns first
      document.querySelectorAll('.user-dropdown, .lang-dropdown').forEach(d => {
        d.classList.remove('open');
      });

      if (!isOpen) menuEl.classList.add('open');
    });

    // Keep open when clicking inside menu
    menuEl.addEventListener('click', (e) => e.stopPropagation());
  });

  // Click anywhere outside to close all
  document.addEventListener('click', () => {
    document.querySelectorAll('.user-dropdown, .lang-dropdown').forEach(d => {
      d.classList.remove('open');
    });
  });

  // Keyboard: close on Escape
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      document.querySelectorAll('.user-dropdown, .lang-dropdown').forEach(d => {
        d.classList.remove('open');
      });
    }
  });
}

// ── Init ──────────────────────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
  initEcoFilter();
  initMobileNav();
  initFlashAutoDismiss();
  initQtyControls();
  initDropdowns();
});