<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Failsafe function added directly to the page to prevent undefined errors
if (!function_exists('getCartItems')) {
  function getCartItems($userId)
  {
    $db = getDB();
    $stmt = $db->prepare("
            SELECT c.quantity, p.price, p.name, p.currency, p.images_json, p.origin_city, p.origin_country, u.name AS seller_name, u.region AS seller_region
            FROM cart_items c 
            JOIN products p ON c.product_id = p.id 
            LEFT JOIN users u ON p.seller_id = u.id
            WHERE c.user_id = ?
        ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}

// FORCE-FETCH user data so Flutterwave never fails
$stmt = $db->prepare("SELECT name, email, phone FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$cartItems = getCartItems($userId);
$subtotal = 0; 
$preferredPayment = ''; 
$itemCount = 0;

foreach ($cartItems as $item) {
  $itemTotal = $item['price'] * $item['quantity'];
  $subtotal += $itemTotal; 
  $itemCount += $item['quantity'];
}

$buyerCity = $_SESSION['user_region'] ?? ($user['region'] ?? '');
$buyerCountry = $user['country_code'] ?? 'KE';
$initialEstimate = getCartDeliveryEstimate($cartItems, $buyerCity, $subtotal, $buyerCountry);
$deliveryFee = $buyerCity ? $initialEstimate['fee'] : 0;
$total = $subtotal + $deliveryFee;

$pageTitle = 'Checkout';
require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/css/intlTelInput.css">
<style>
  .iti {
    width: 100%;
    display: block;
  }
</style>

<div class="container" style="max-width:900px; padding-top:2rem; padding-bottom:4rem;">

  <div class="checkout-progress">
    <div class="checkout-step done">
      <div class="step-dot">✓</div>
      <span>Cart</span>
    </div>
    <div class="checkout-line done"></div>
    <div class="checkout-step active">
      <div class="step-dot">2</div>
      <span>Checkout</span>
    </div>
    <div class="checkout-line"></div>
    <div class="checkout-step">
      <div class="step-dot">3</div>
      <span>Confirmation</span>
    </div>
  </div>

  <div class="checkout-layout">
    <div>
      <div class="checkout-card">
        <h2 class="checkout-section-title">📍 Delivery Details</h2>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Full Name *</label>
            <input type="text" id="delivery_name" class="form-input"
              value="<?= e($user['name'] ?? '') ?>" placeholder="Your full name" required>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Phone Number *</label>
            <input type="tel" id="delivery_phone" class="form-input"
              value="<?= e($user['phone'] ?? '') ?>" required>
          </div>
        </div>

        <div class="form-group" style="margin-top:1rem; margin-bottom:0;">
          <label class="form-label">Delivery Address *</label>
          <input type="text" id="delivery_address" class="form-input"
            placeholder="Street, Estate, Building name" required>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-top:1rem;">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">City / Town *</label>
            <select id="delivery_city" class="form-select" required onchange="updateDeliveryEstimate()" style="width: 100%; padding: .6rem .85rem; border: 1.5px solid var(--border); border-radius: var(--radius); font-size: .875rem;">
              <option value="">— Select Delivery City —</option>
              <?php
              $kenyanTowns = ['Nairobi', 'Mombasa', 'Nakuru', 'Kisumu', 'Eldoret', 'Thika', 'Kakamega', 'Nyeri', 'Machakos', 'Malindi', 'Naivasha', 'Kitale', 'Garissa', 'Meru', 'Embu', 'Nanyuki', 'Kiambu'];
              sort($kenyanTowns);
              $userCity = $_SESSION['user_region'] ?? ($user['region'] ?? '');

              foreach ($kenyanTowns as $town):
                $selected = (strcasecmp($userCity, $town) === 0) ? 'selected' : '';
              ?>
                <option value="<?= $town ?>" <?= $selected ?>><?= $town ?></option>
              <?php endforeach; ?>
              <option value="Other">🌍 Other / International</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Country *</label>
            <select id="delivery_country" class="form-input" onchange="updateDeliveryEstimate()" style="width: 100%; padding: .6rem .85rem; border: 1.5px solid var(--border); border-radius: var(--radius); font-size: .875rem;">
              <option value="KE" <?= ($user['country_code'] ?? 'KE') === 'KE' ? 'selected' : '' ?>>🇰🇪 Kenya</option>
              <option value="UG" <?= ($user['country_code'] ?? '') === 'UG' ? 'selected' : '' ?>>🇺🇬 Uganda</option>
              <option value="TZ" <?= ($user['country_code'] ?? '') === 'TZ' ? 'selected' : '' ?>>🇹🇿 Tanzania</option>
              <option value="RW" <?= ($user['country_code'] ?? '') === 'RW' ? 'selected' : '' ?>>🇷🇼 Rwanda</option>
              <option value="NG" <?= ($user['country_code'] ?? '') === 'NG' ? 'selected' : '' ?>>🇳🇬 Nigeria</option>
              <option value="GH" <?= ($user['country_code'] ?? '') === 'GH' ? 'selected' : '' ?>>🇬🇭 Ghana</option>
              <option value="ZA" <?= ($user['country_code'] ?? '') === 'ZA' ? 'selected' : '' ?>>🇿🇦 South Africa</option>
              <option value="ET" <?= ($user['country_code'] ?? '') === 'ET' ? 'selected' : '' ?>>🇪🇹 Ethiopia</option>
              <option value="EG" <?= ($user['country_code'] ?? '') === 'EG' ? 'selected' : '' ?>>🇪🇬 Egypt</option>
              <option value="OTHER">🌍 Other</option>
            </select>
          </div>
        </div>
        <div class="form-group" style="margin-top:1rem; margin-bottom:0;">
          <label class="form-label">Notes <span class="text-muted">(optional)</span></label>
          <input type="text" id="delivery_notes" class="form-input"
            placeholder="Landmark, instructions…">
        </div>

        <div id="deliveryEstimateBox" style="margin-top:1rem; padding:.85rem 1rem; background:#F1F8E9; border-radius:var(--radius); border:1px solid #C8E6C9; display:<?= !empty($user['region']) ? 'block' : 'none' ?>;">
          <div style="display:flex; align-items:center; gap:.75rem;">
            <span id="estIcon" style="font-size:1.4rem;">🚚</span>
            <div>
              <strong id="estLabel" style="color:#1B5E20; display:block; font-size:.9rem;">Calculating...</strong>
              <span id="estDates" style="font-size:.8rem; color:#388E3C;"></span>
            </div>
            <div style="margin-left:auto; text-align:right;">
              <strong id="estFee" style="color:#1B5E20; font-size:.95rem;"></strong>
              <span style="font-size:.72rem; color:#388E3C; display:block;">delivery fee</span>
            </div>
          </div>
        </div>
      </div>

      <div class="checkout-card">
        <h2 class="checkout-section-title">💳 Payment Method</h2>

        <?php
        $methods = [
          ['value' => 'mpesa',  'label' => 'M-Pesa',           'icon' => 'M',     'bg' => '#00A651', 'desc' => 'STK Push to your phone — enter PIN to pay', 'tags' => ['KE']],
          ['value' => 'airtel', 'label' => 'Airtel Money',      'icon' => 'AIRTEL', 'bg' => '#FF0000', 'desc' => 'Pay from your Airtel Money wallet',          'tags' => ['KE'], 'small' => true],
          ['value' => 'card',   'label' => 'Visa / Mastercard', 'icon' => 'VISA',  'bg' => '#1A1F71', 'desc' => 'Pay securely with your debit or credit card', 'tags' => ['INTL', 'KE'], 'small' => true],
        ];
        ?>
        <div id="intlPaymentHint" style="display:none; background:#E3F2FD; border:1px solid #90CAF9; border-radius:var(--radius); padding:.75rem 1rem; margin-bottom:.75rem; font-size:.82rem; color:#0D47A1;">
          🌍 <strong>International order detected.</strong> We recommend <strong>Visa/Mastercard</strong> for international payments.
        </div>

        <div style="display:flex; flex-direction:column; gap:.75rem;" id="paymentMethodsList">
          <?php foreach ($methods as $m):
            $isSel = $preferredPayment === $m['value'];
          ?>
            <label class="payment-option <?= $isSel ? 'payment-option--selected' : '' ?>" id="opt-<?= $m['value'] ?>"
              data-tags="<?= implode(',', $m['tags']) ?>">
              <input type="radio" name="payment_method" value="<?= $m['value'] ?>"
                <?= $isSel ? 'checked' : '' ?> onchange="selectPayment('<?= $m['value'] ?>')">
              <div class="payment-option__icon" style="background:<?= $m['bg'] ?>;color:#fff;<?= !empty($m['small']) ? 'font-size:.6rem;' : '' ?>font-weight:800;">
                <?= $m['icon'] ?>
              </div>
              <div style="flex:1;">
                <strong style="display:block;font-size:.95rem;"><?= $m['label'] ?></strong>
                <span style="font-size:.78rem;color:var(--text-muted);"><?= $m['desc'] ?></span>
              </div>
            </label>
          <?php endforeach ?>
        </div>

      </div>

      <button id="placeOrderBtn" onclick="placeOrder()"
        class="btn btn--primary btn--full btn--lg"
        style="font-size:1.05rem; padding:1rem; margin-top:.5rem;">
        💳 Secure Checkout <?= formatPrice($total) ?>
      </button>

      <p style="text-align:center; font-size:.78rem; color:var(--text-muted); margin-top:.75rem;">
        🔒 Processed securely by Flutterwave
      </p>
    </div>

    <div>
      <div class="checkout-card" style="position:sticky; top:calc(var(--nav-h) + var(--cat-h) + 1rem);">
        <h2 class="checkout-section-title">🧾 Order Summary</h2>

        <div style="display:flex; flex-direction:column; gap:.85rem; margin-bottom:1.25rem; max-height:280px; overflow-y:auto;">
          <?php foreach ($cartItems as $item): ?>
            <div style="display:flex; gap:.75rem; align-items:center;">
              <div style="position:relative; flex-shrink:0;">
                <img src="<?= e(getProductImage($item)) ?>"
                  style="width:48px; height:48px; border-radius:var(--radius); object-fit:cover; border:1px solid var(--border);">
                <span style="position:absolute; top:-6px; right:-6px; background:var(--primary); color:#fff; width:18px; height:18px; border-radius:99px; font-size:.65rem; font-weight:700; display:flex; align-items:center; justify-content:center;">
                  <?= $item['quantity'] ?>
                </span>
              </div>
              <div style="flex:1; min-width:0;">
                <p style="font-size:.82rem; font-weight:500; color:var(--primary); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                  <?= e($item['name']) ?>
                </p>
                <p style="font-size:.73rem; color:var(--text-muted);"><?= e($item['seller_name']) ?></p>
              </div>
              <span style="font-size:.875rem; font-weight:700; color:var(--primary); white-space:nowrap;">
                <?= formatPrice($item['price'] * $item['quantity'], $item['currency']) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>

        <div style="border-top:1px solid var(--border); padding-top:1rem;">
          <div style="display:flex; justify-content:space-between; font-size:.875rem; margin-bottom:.6rem;">
            <span style="color:var(--text-muted);">Subtotal (<?= $itemCount ?> items)</span>
            <span><?= formatPrice($subtotal) ?></span>
          </div>
          <div style="display:flex; justify-content:space-between; font-size:.875rem; margin-bottom:.75rem;">
            <span style="color:var(--text-muted);">Delivery</span>
            <span id="summaryDeliveryFee" style="color:var(--text-muted);font-size:.82rem;"><?= $buyerCity ? ($deliveryFee == 0 ? '<span style="color:#2E7D32;font-weight:600;">Free</span>' : formatPrice($deliveryFee)) : 'Enter city above' ?></span>
          </div>
          <div style="display:flex; justify-content:space-between; font-size:1.05rem; font-weight:800; color:var(--primary); padding-top:.75rem; border-top:1.5px solid var(--border);">
            <span>Total</span>
            <span id="summaryTotal"><?= formatPrice($total) ?></span>
          </div>
        </div>

        <a href="<?= url('pages/cart.php') ?>"
          style="display:block; text-align:center; font-size:.8rem; color:var(--text-muted); margin-top:1rem;">
          ← Edit Cart
        </a>
      </div>
    </div>
  </div>
</div>

<style>
  .checkout-layout {
    display: grid;
    grid-template-columns: 1fr 340px;
    gap: 2rem;
    align-items: start;
  }

  .checkout-card {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    padding: 1.5rem;
    margin-bottom: 1.25rem;
  }

  .checkout-section-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 1.25rem;
    padding-bottom: .65rem;
    border-bottom: 1px solid var(--border);
  }

  .checkout-progress {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0;
    margin-bottom: 2.5rem;
  }

  .checkout-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: .4rem;
  }

  .checkout-step span {
    font-size: .75rem;
    color: var(--text-muted);
    font-weight: 500;
  }

  .checkout-step.active span {
    color: var(--primary);
    font-weight: 700;
  }

  .checkout-step.done span {
    color: var(--accent);
  }

  .step-dot {
    width: 34px;
    height: 34px;
    border-radius: 99px;
    border: 2px solid var(--border);
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: .82rem;
    font-weight: 700;
    color: var(--text-muted);
  }

  .checkout-step.active .step-dot {
    border-color: var(--primary);
    background: var(--primary);
    color: #fff;
  }

  .checkout-step.done .step-dot {
    border-color: var(--accent);
    background: var(--accent);
    color: #fff;
  }

  .checkout-line {
    flex: 1;
    height: 2px;
    background: var(--border);
    min-width: 60px;
    margin-bottom: 1.2rem;
  }

  .checkout-line.done {
    background: var(--accent);
  }

  .payment-option {
    display: flex;
    align-items: center;
    gap: .85rem;
    padding: .85rem 1rem;
    border-radius: var(--radius);
    border: 1.5px solid var(--border);
    cursor: pointer;
    transition: border-color var(--transition), background var(--transition);
  }

  .payment-option input {
    display: none;
  }

  .payment-option:hover {
    border-color: var(--primary);
  }

  .payment-option--selected {
    border-color: #00A651;
    background: #F1F8E9;
  }

  .payment-option__icon {
    width: 40px;
    height: 40px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
  }

  @media (max-width: 768px) {
    .checkout-layout {
      grid-template-columns: 1fr;
    }
  }
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/intlTelInput.min.js"></script>
<script src="https://checkout.flutterwave.com/v3.js"></script>

<script>
  const TOTAL = <?= $total ?>;
  const BASE_URL = '<?= rtrim(defined("APP_URL") ? APP_URL : ((isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http") . "://" . $_SERVER["HTTP_HOST"] . "/ecomart"), "/") ?>';
  let currentOrderId = null;
  let currentEstimate = null;
  let estimateTimer = null;
  let deliveryPhoneIti;

  async function updateDeliveryEstimate() {
    const city = document.getElementById('delivery_city').value.trim();
    if (!city || city.length < 3) return;

    clearTimeout(estimateTimer);
    estimateTimer = setTimeout(async () => {
      try {
        const countryEl = document.getElementById('delivery_country');
        const buyerCountry = countryEl ? countryEl.value : 'KE';
        const res = await fetch(`${BASE_URL}/api/delivery-estimate.php?buyer_city=${encodeURIComponent(city)}&buyer_country=${encodeURIComponent(buyerCountry)}&subtotal=<?= $subtotal ?>`);
        const data = await res.json();
        if (!data.success) return;

        currentEstimate = data.estimate;
        const isIntl = buyerCountry !== 'KE';

        const hint = document.getElementById('intlPaymentHint');
        if (hint) hint.style.display = isIntl ? 'block' : 'none';

        document.querySelectorAll('#paymentMethodsList .payment-option').forEach(opt => {
          const tags = opt.dataset.tags || '';
          if (isIntl) {
            opt.style.opacity = tags.includes('INTL') ? '1' : '0.4';
            opt.style.pointerEvents = tags.includes('INTL') ? '' : 'none';
          } else {
            opt.style.opacity = '1';
            opt.style.pointerEvents = '';
          }
        });

        if (isIntl) {
          selectPayment('card');
        }

        const box = document.getElementById('deliveryEstimateBox');
        box.style.display = 'block';

        document.getElementById('estIcon').textContent = data.estimate.icon;
        document.getElementById('estLabel').textContent = data.estimate.label;
        document.getElementById('estDates').textContent =
          data.estimate.date_min === data.estimate.date_max ?
          `Arrives by ${data.estimate.date_max}` :
          `Arrives ${data.estimate.date_min} – ${data.estimate.date_max}`;

        const fee = data.estimate.fee;
        const estSub = <?= $subtotal ?>;
        const currencyLabel = isIntl ? 'USD' : 'KSh';
        const rate = 130;
        const displayFee = isIntl && fee > 0 ? (fee / rate) : fee;
        const displayTotal = isIntl ? ((estSub + fee) / rate) : (estSub + fee);

        const fmt = (n) => Number(n).toLocaleString('en-KE', {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
        });

        document.getElementById('estFee').textContent = fee === 0 ? 'Free' : `${currencyLabel} ${fmt(displayFee)}`;

        const method2 = document.querySelector('input[name="payment_method"]:checked')?.value || 'mpesa';
        document.getElementById('placeOrderBtn').innerHTML = `💳 Secure Checkout — ${currencyLabel} ${fmt(displayTotal)}`;

        const summaryFee = document.getElementById('summaryDeliveryFee');
        const summaryTotal = document.getElementById('summaryTotal');
        if (summaryFee) summaryFee.innerHTML = fee === 0 ? '<span style="color:#2E7D32;font-weight:600;">Free</span>' : `${currencyLabel} ${fmt(displayFee)}`;
        if (summaryTotal) summaryTotal.textContent = `${currencyLabel} ${fmt(displayTotal)}`;

      } catch (e) {}
    }, 600);
  }

  window.addEventListener('load', () => {
    if (document.getElementById('delivery_city').value.trim()) updateDeliveryEstimate();

    // Initialize intlTelInput
    const phoneInput = document.querySelector("#delivery_phone");
    deliveryPhoneIti = window.intlTelInput(phoneInput, {
      initialCountry: "ke",
      preferredCountries: ["ke", "ug", "tz", "rw", "ng", "gh", "za", "et", "eg"],
      separateDialCode: true,
      utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/utils.js"
    });
  });

  function selectPayment(method) {
    const radioInput = document.querySelector(`input[name="payment_method"][value="${method}"]`);
    if (radioInput) radioInput.checked = true;

    ['mpesa', 'airtel', 'card'].forEach(m => {
      document.getElementById('opt-' + m)?.classList.toggle('payment-option--selected', m === method);
    });

    const countryEl = document.getElementById('delivery_country');
    const isIntl = countryEl ? countryEl.value !== 'KE' : false;
    const currencyLabel = isIntl ? 'USD' : 'KSh';
    const rate = 130;

    const _sub = <?= $subtotal ?>;
    const _fee = currentEstimate?.fee ?? <?= $deliveryFee ?>;
    let displayTotal = _sub + _fee;

    if (isIntl) displayTotal = displayTotal / rate;
    const fmt = (n) => Number(n).toLocaleString('en-KE', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
    document.getElementById('placeOrderBtn').innerHTML = `💳 Secure Checkout — ${currencyLabel} ${fmt(displayTotal)}`;
  }

  function validateForm() {
    const fields = ['delivery_name', 'delivery_address', 'delivery_city'];
    for (const f of fields) {
      const el = document.getElementById(f);
      if (!el.value.trim()) {
        el.classList.add('error');
        el.focus();
        showToast(`Please complete all delivery details`, 'error');
        return false;
      }
      el.classList.remove('error');
    }

    // Validate intlTelInput
    if (!deliveryPhoneIti.isValidNumber()) {
      document.getElementById('delivery_phone').classList.add('error');
      document.getElementById('delivery_phone').focus();
      showToast('Please enter a valid phone number for your country', 'error');
      return false;
    }

    return true;
  }

  async function placeOrder() {
    if (!validateForm()) return;

    const btn = document.getElementById('placeOrderBtn');
    btn.disabled = true;
    btn.textContent = '⏳ Initializing Secure Checkout...';

    const method = document.querySelector('input[name="payment_method"]:checked').value;
    const payload = {
      delivery_name: document.getElementById('delivery_name').value.trim(),
      delivery_phone: deliveryPhoneIti.getNumber(), // MAGIC HANDOFF: Formats the number perfectly
      delivery_address: document.getElementById('delivery_address').value.trim(),
      delivery_city: document.getElementById('delivery_city').value.trim(),
      delivery_notes: document.getElementById('delivery_notes').value.trim(),
      payment_method: method,
      csrf_token: '<?= csrfToken() ?>',
    };

    try {
      const res = await fetch(BASE_URL + '/api/checkout.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify(payload)
      });
      const data = await res.json();

      if (!data.success) {
        showToast('❌ ' + (data.message || 'Could not place order'), 'error');
        btn.disabled = false;
        btn.textContent = '💳 Secure Checkout';
        return;
      }

      currentOrderId = data.order_id;

      const countryEl = document.getElementById('delivery_country');
      const isIntl = countryEl ? countryEl.value !== 'KE' : false;
      const finalCurrency = isIntl ? 'USD' : 'KES';

      const _sub = <?= $subtotal ?>;
      const _fee = currentEstimate?.fee ?? 0;
      let finalAmount = _sub + _fee;
      if (isIntl) finalAmount = finalAmount / 130;

      FlutterwaveCheckout({
        public_key: "FLWPUBK_TEST-715ac5fb4ca9a4e42de1d2bcb3088956-X", // Put your test key here!
        tx_ref: "ECO-" + Math.floor((Math.random() * 1000000000) + 1),
        amount: finalAmount,
        currency: finalCurrency,
        payment_options: "card, mobilemoneykenya", // This fixes the M-Pesa tab issue
        redirect_url: BASE_URL + '/pages/order-confirmation.php?id=' + currentOrderId,
        customer: {
          email: "<?= $user['email'] ?? 'customer@ecomart.com' ?>",
          phone_number: "<?= $user['phone'] ?? '' ?>",
          name: "<?= $user['name'] ?? 'Guest' ?>",
        },
        customizations: {
          title: "EcoMart Checkout"
        },
        callback: function(data) {
          console.log("Payment successful!", data);
          window.location.href = BASE_URL + '/pages/order-confirmation.php?id=' + currentOrderId;
        },
        onclose: function() {
          btn.disabled = false;
          btn.textContent = '💳 Try Payment Again';
          showToast('Payment window closed. You can try again.', 'error');
        }
      });

    } catch (err) {
      showToast('❌ Network error. Please try again.', 'error');
      btn.disabled = false;
      btn.textContent = '💳 Secure Checkout';
    }
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>