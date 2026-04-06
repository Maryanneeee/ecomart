<?php
// pages/orders.php — Buyer order history
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

// ── HANDLE RETURN REQUEST SUBMISSION ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_return') {
  verifyCsrf();
  $orderId = (int)$_POST['order_id'];
  $reason = trim($_POST['reason']);

  // Security check: Does this order belong to this user?
  $check = $db->prepare("SELECT id FROM orders WHERE id=? AND user_id=?");
  $check->execute([$orderId, $userId]);

  if ($check->fetch()) {
    $ins = $db->prepare("INSERT INTO return_requests (order_id, user_id, reason, status) VALUES (?, ?, ?, 'pending')");
    $ins->execute([$orderId, $userId, $reason]);
    flashSuccess('Return requested successfully. The seller will review it shortly.');
    redirect('pages/orders.php');
  }
}

// ── Filters ───────────────────────────────────────────────────
$filterStatus = $_GET['status'] ?? 'all';
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 8;
$offset       = ($page - 1) * $perPage;

$validStatuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'failed', 'paid'];

// ── Fetch ALL orders first ────────────────────────────────────
// We added the return_status subquery here!
$allOrders = $db->query("
    SELECT o.*,
           (SELECT status FROM return_requests rr WHERE rr.order_id = o.id LIMIT 1) AS return_status,
           COUNT(oi.id)        AS item_count,
           GROUP_CONCAT(p.name ORDER BY oi.id SEPARATOR '|||') AS product_names,
           GROUP_CONCAT(p.images_json ORDER BY oi.id SEPARATOR '|||') AS product_images
    FROM orders o
    LEFT JOIN order_items oi ON oi.order_id = o.id
    LEFT JOIN products p     ON oi.product_id = p.id
    WHERE o.user_id = {$userId}
    GROUP BY o.id
    ORDER BY o.created_at DESC
")->fetchAll();

$filteredOrders = [];

// Calculate Smart Status and Filter
foreach ($allOrders as $order) {
  $actualStatus = strtolower($order['status']);
  $timelineOrder = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];

  $createdTs = strtotime($order['created_at']);
  $estDate = $order['estimated_delivery_date'] ?? null;
  if ($estDate) {
    $estTs = strtotime($estDate);
    if (date('H:i:s', $estTs) === '00:00:00') {
      $estTs += 86399;
    }
  } else {
    $estTs = $createdTs + (3 * 86400); // 3 days default
  }

  $now = time();
  $totalTime = max(1, $estTs - $createdTs);
  $elapsedTime = max(0, $now - $createdTs);
  $percentComplete = $elapsedTime / $totalTime;

  $autoStatus = 'pending';
  if ($percentComplete >= 1.0) {
    $autoStatus = 'delivered';
  } elseif ($percentComplete >= 0.70) {
    $autoStatus = 'shipped';
  } elseif ($percentComplete >= 0.30) {
    $autoStatus = 'processing';
  } elseif ($percentComplete >= 0.05) {
    $autoStatus = 'confirmed';
  }

  $dbStatusNormalized = in_array($actualStatus, ['paid', 'confirmed']) ? 'confirmed' : $actualStatus;
  $actualIdx = array_search($dbStatusNormalized, $timelineOrder);
  if ($actualIdx === false) $actualIdx = 0;

  $autoIdx = array_search($autoStatus, $timelineOrder);
  $finalIdx = max($actualIdx, $autoIdx);

  if (in_array($actualStatus, ['cancelled', 'failed'])) {
    $displayStatus = $actualStatus;
  } else {
    $displayStatus = $timelineOrder[$finalIdx];
  }

  $order['display_status'] = $displayStatus;

  if ($filterStatus === 'all' || $displayStatus === $filterStatus) {
    $filteredOrders[] = $order;
  }
}

$total = count($filteredOrders);
$totalPages = ceil($total / $perPage) ?: 1;
$orders = array_slice($filteredOrders, $offset, $perPage);

$pageTitle = 'My Orders';
require_once __DIR__ . '/../includes/header.php';

// Status config
$statusCfg = [
  'pending'    => ['bg' => '#FFF8E1', 'color' => '#E65100', 'icon' => '⏳', 'label' => 'pending'],
  'confirmed'  => ['bg' => '#E3F2FD', 'color' => '#1565C0', 'icon' => '✅', 'label' => 'confirmed'],
  'processing' => ['bg' => '#EDE7F6', 'color' => '#4527A0', 'icon' => '⚙️', 'label' => 'processing'],
  'shipped'    => ['bg' => '#E8F5E9', 'color' => '#2E7D32', 'icon' => '🚚', 'label' => 'shipped'],
  'delivered'  => ['bg' => '#E8F5E9', 'color' => '#1B5E20', 'icon' => '📦', 'label' => 'delivered'],
  'cancelled'  => ['bg' => '#F5F5F5', 'color' => '#616161', 'icon' => '❌', 'label' => 'cancelled'],
  'failed'     => ['bg' => '#FFEBEE', 'color' => '#C62828', 'icon' => '⚠️', 'label' => 'failed'],
  'paid'       => ['bg' => '#E8F5E9', 'color' => '#1B5E20', 'icon' => '💚', 'label' => 'paid'],
];
?>

<div class="container" style="padding-top:2rem; padding-bottom:4rem;">

  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <h1 style="font-size:1.5rem; font-weight:800; color:var(--primary);">📋 My Orders</h1>
      <p style="color:var(--text-muted); font-size:.875rem; margin-top:.2rem;">
        <?= $total ?> Orders Total
      </p>
    </div>
    <a href="<?= url('pages/search.php') ?>" class="btn btn--primary">🛍️ Continue Shopping</a>
  </div>

  <div style="display:flex; gap:.4rem; flex-wrap:wrap; margin-bottom:2rem; padding-bottom:1rem; border-bottom:1px solid var(--border);">
    <?php
    $tabs = ['all' => 'All Orders'] + array_map(fn($s) => $s['label'], $statusCfg);
    foreach ($tabs as $val => $lbl):
      $isActive = $filterStatus === $val;
    ?>
      <a href="?status=<?= $val ?>"
        style="padding:.4rem .9rem; border-radius:99px; font-size:.8rem; font-weight:600; text-decoration:none; border:1.5px solid <?= $isActive ? 'var(--primary)' : 'var(--border)' ?>; background:<?= $isActive ? 'var(--primary)' : '#fff' ?>; color:<?= $isActive ? '#fff' : 'var(--text-muted)' ?>; transition:.2s;">
        <?= ucfirst($lbl) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($orders)): ?>
    <div style="text-align:center; padding:5rem 2rem; background:#fff; border-radius:var(--radius-lg); border:1px solid var(--border);">
      <div style="font-size:4rem; margin-bottom:1rem;">📭</div>
      <h2 style="font-size:1.3rem; font-weight:700; color:var(--primary); margin-bottom:.5rem;">
        <?= $filterStatus === 'all' ? 'No orders yet' : 'No products found' ?>
      </h2>
      <a href="<?= url('pages/search.php') ?>" class="btn btn--primary btn--lg">🛍️ Shop</a>
    </div>
  <?php else: ?>
    <div style="display:flex; flex-direction:column; gap:1.25rem;">
      <?php foreach ($orders as $order):
        $displayStatus = $order['display_status'];
        $sc       = $statusCfg[$displayStatus] ?? $statusCfg['pending'];
        $delivery = json_decode($order['delivery_info'] ?? '{}', true) ?: [];
        $pm       = $order['payment_method'] ?? '';
        $names    = array_slice(explode('|||', $order['product_names'] ?? ''), 0, 3);
        $images   = explode('|||', $order['product_images'] ?? '');
      ?>
        <div class="order-card">

          <div class="order-card__header">
            <div style="display:flex; align-items:center; gap:.85rem; flex-wrap:wrap; flex:1;">
              <div>
                <span style="font-size:.72rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:.05em; display:block; margin-bottom:.15rem;">Order</span>
                <strong style="font-size:1rem; color:var(--primary);">#<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?></strong>
              </div>
              <div style="width:1px; height:28px; background:var(--border);"></div>
              <div>
                <span style="font-size:.72rem; color:var(--text-muted); display:block; margin-bottom:.15rem;">Date</span>
                <strong style="font-size:.875rem;"><?= date('M j, Y', strtotime($order['created_at'])) ?></strong>
              </div>
              <div style="width:1px; height:28px; background:var(--border);"></div>

              <div style="display:flex; flex-direction:column;">
                <span style="font-size:.72rem; color:var(--text-muted); display:block; margin-bottom:.15rem;">Payment Method</span>
                <strong style="font-size:.875rem;">
                  <?php
                  $pmIcons = ['mpesa' => '📱 M-Pesa', 'airtel' => '📱 Airtel Money', 'card' => '💳 Card', 'paypal' => '🅿️ PayPal', 'cod' => '💵 COD'];
                  echo !empty($pm) ? ($pmIcons[$pm] ?? ucfirst($pm)) : '—';
                  ?>
                </strong>
                <?php if (!empty($order['mpesa_ref'])): ?>
                  <span style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">Ref: <?= e($order['mpesa_ref']) ?></span>
                <?php endif; ?>
              </div>
            </div>

            <span style="background:<?= $sc['bg'] ?>; color:<?= $sc['color'] ?>; padding:.35rem 1rem; border-radius:99px; font-size:.8rem; font-weight:700; white-space:nowrap; flex-shrink:0;">
              <?= $sc['icon'] ?> <?= ucfirst($sc['label']) ?>
            </span>
          </div>

          <div class="order-card__body">
            <div style="display:flex; gap:.6rem; align-items:center; flex-wrap:wrap; flex:1;">
              <?php
              $shown = 0;
              foreach ($images as $i => $imgJson):
                if ($shown >= 4) break;
                $imgs = json_decode($imgJson, true);
                $src  = !empty($imgs[0]) ? url('assets/images/uploads/' . $imgs[0]) : url('assets/images/placeholder.php');
              ?>
                <img src="<?= e($src) ?>" style="width:48px; height:48px; border-radius:var(--radius); object-fit:cover; border:1px solid var(--border); flex-shrink:0;">
              <?php $shown++;
              endforeach; ?>

              <div style="min-width:0; flex:1;">
                <?php foreach (array_slice($names, 0, 2) as $name): ?>
                  <p style="font-size:.82rem; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:.15rem;">
                    <?= e(trim($name)) ?>
                  </p>
                <?php endforeach; ?>
                <?php if (count($names) > 2 || $order['item_count'] > 2): ?>
                  <p style="font-size:.75rem; color:var(--text-muted);">
                    +<?= $order['item_count'] - 2 ?> items
                  </p>
                <?php endif; ?>
              </div>
            </div>

            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:.5rem; flex-shrink:0;">
              <div style="text-align:right;">
                <p style="font-size:.72rem; color:var(--text-muted); margin-bottom:.15rem;"><?= $order['item_count'] ?> Quantity</p>
                <strong style="font-size:1.1rem; color:var(--primary);"><?= formatPrice((float)($order['total'] ?? 0)) ?></strong>
              </div>
              <div style="display:flex; gap:.5rem;">
                <a href="<?= url('pages/order-confirmation.php?id=' . $order['id']) ?>" class="btn btn--outline-dark btn--sm">View Details</a>

                <?php if (in_array($displayStatus, ['pending', 'confirmed'])): ?>
                  <form method="POST" action="<?= url('api/cancel-order.php') ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                    <button type="submit" class="btn btn--sm" style="background:#FFF5F5; color:var(--danger); border:1px solid #FFCDD2;" onclick="return confirm('Cancel order?')">Cancel</button>
                  </form>
                <?php elseif ($displayStatus === 'delivered' && empty($order['return_status'])): ?>
                  <button type="button" class="btn btn--sm" style="background:#FFF3E0; color:#E65100; border:1px solid #FFE0B2;" onclick="openReturnModal(<?= $order['id'] ?>)">
                    ↩️ Return Item
                  </button>
                <?php elseif (!empty($order['return_status'])): ?>
                  <span style="font-size:.75rem; padding:.3rem .6rem; border-radius:4px; background:#F5F5F5; color:#616161; border:1px solid #E0E0E0; font-weight:600;">
                    Return: <?= ucfirst($order['return_status']) ?>
                  </span>
                <?php endif; ?>

              </div>
            </div>
          </div>

          <?php if (!in_array($displayStatus, ['cancelled', 'failed'])): ?>
            <div style="padding:1rem 1.25rem; border-top:1px solid var(--border);">
              <div class="order-timeline">
                <?php
                $timelineOrder = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
                $finalIdx = array_search($displayStatus, $timelineOrder);
                $steps = [
                  'pending'    => ['icon' => '⏳', 'label' => 'Ordered'],
                  'confirmed'  => ['icon' => '✅', 'label' => 'Confirmed'],
                  'processing' => ['icon' => '⚙️', 'label' => 'Processing'],
                  'shipped'    => ['icon' => '🚚', 'label' => 'Shipped'],
                  'delivered'  => ['icon' => '📦', 'label' => 'Delivered'],
                ];

                foreach ($steps as $stepKey => $step):
                  $stepIdx  = array_search($stepKey, $timelineOrder);
                  $isDone   = $finalIdx !== false && $finalIdx >= $stepIdx;
                  $isActive = $displayStatus === $stepKey;
                ?>
                  <div class="timeline-step <?= $isDone ? 'done' : '' ?> <?= $isActive ? 'active' : '' ?>">
                    <div class="timeline-dot"><?= $isDone ? '✓' : $step['icon'] ?></div>
                    <span><?= ($step['label']) ?></span>
                  </div>
                  <?php if ($stepKey !== 'delivered'): ?>
                    <div class="timeline-line <?= $isDone ? 'done' : '' ?>"></div>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
      <div style="display:flex; justify-content:center; gap:.5rem; margin-top:2rem; flex-wrap:wrap;">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a href="?status=<?= $filterStatus ?>&page=<?= $p ?>"
            style="width:36px; height:36px; border-radius:var(--radius); display:flex; align-items:center; justify-content:center; font-size:.875rem; font-weight:600; border:1.5px solid <?= $p === $page ? 'var(--primary)' : 'var(--border)' ?>; background:<?= $p === $page ? 'var(--primary)' : '#fff' ?>; color:<?= $p === $page ? '#fff' : 'var(--text-muted)' ?>; text-decoration:none;">
            <?= $p ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<div id="returnModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center; padding:1rem;">
  <div style="background:#fff; border-radius:var(--radius-lg); padding:2rem; max-width:420px; width:100%;">
    <h3 style="font-size:1.1rem; font-weight:700; color:var(--primary); margin-bottom:.75rem;">📦 Request Return</h3>
    <p style="font-size:.875rem; color:var(--text-muted); margin-bottom:1.25rem;">
      Please let us know why you are returning this order.
    </p>
    <form method="POST" action="">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="request_return">
      <input type="hidden" name="order_id" id="returnOrderId" value="">
      <div class="form-group">
        <select name="reason" class="form-select" required>
          <option value="">— Select Reason —</option>
          <option value="Defective or damaged">Defective or damaged</option>
          <option value="Wrong item received">Wrong item received</option>
          <option value="Item not as described">Item not as described</option>
          <option value="Missing parts or accessories">Missing parts</option>
          <option value="Changed my mind">Changed my mind</option>
        </select>
      </div>
      <div style="display:flex; gap:.75rem; justify-content:flex-end; margin-top:1.5rem;">
        <button type="button" class="btn btn--outline-dark" onclick="document.getElementById('returnModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn--primary">Submit Request</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openReturnModal(id) {
    document.getElementById('returnOrderId').value = id;
    document.getElementById('returnModal').style.display = 'flex';
  }
</script>

<style>
  .order-card {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    overflow: hidden;
    transition: box-shadow var(--transition);
  }

  .order-card:hover {
    box-shadow: var(--shadow);
  }

  .order-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--border);
    gap: 1rem;
    flex-wrap: wrap;
    background: var(--bg);
  }

  .order-card__body {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.25rem;
    gap: 1rem;
    flex-wrap: wrap;
  }

  .order-timeline {
    display: flex;
    align-items: center;
    gap: 0;
  }

  .timeline-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: .3rem;
    flex-shrink: 0;
  }

  .timeline-step span {
    font-size: .68rem;
    color: var(--text-muted);
    font-weight: 500;
    white-space: nowrap;
  }

  .timeline-step.done span,
  .timeline-step.active span {
    color: var(--accent);
    font-weight: 700;
  }

  .timeline-dot {
    width: 28px;
    height: 28px;
    border-radius: 99px;
    border: 2px solid var(--border);
    background: #fff;
    font-size: .7rem;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--text-muted);
    transition: all 0.3s ease;
  }

  .timeline-step.done .timeline-dot {
    border-color: var(--accent);
    background: var(--accent);
    color: #fff;
  }

  .timeline-step.active .timeline-dot {
    border-color: var(--primary);
    background: var(--primary);
    color: #fff;
  }

  .timeline-line {
    flex: 1;
    height: 2px;
    background: var(--border);
    margin-bottom: 1.3rem;
    min-width: 20px;
    transition: background 0.3s ease;
  }

  .timeline-line.done {
    background: var(--accent);
  }

  @media (max-width: 640px) {
    .order-card__header {
      flex-direction: column;
      align-items: flex-start;
    }

    .order-timeline {
      overflow-x: auto;
      padding-bottom: .5rem;
    }
  }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>