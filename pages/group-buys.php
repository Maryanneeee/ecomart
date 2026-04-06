<?php
// pages/group-buys.php — Group buying deals
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

$db     = getDB();
$userId = $_SESSION['user_id'] ?? null;

$deals     = [];
$joinedIds = [];
$dbError   = null;

try {
  /**
   * FIX 1: AUTO-EXPIRY GRACE PERIOD
   * Only flip status to 'expired' if the deadline was MORE than 5 minutes ago.
   * This gives you a testing buffer.
   */
  $db->query("UPDATE group_buys SET status='expired' WHERE expires_at < (NOW() - INTERVAL 5 MINUTE) AND status = 'open'");

  /**
   * FIX 2: VISIBILITY
   * We now fetch 'open' AND 'fulfilled' deals so they don't vanish when the target is hit.
   */
  $stmt = $db->prepare("
        SELECT
            gb.id             AS deal_id,
            gb.product_id,
            gb.min_buyers     AS target_buyers,
            gb.current_buyers,
            gb.discount_price AS deal_price,
            gb.expires_at     AS deadline,
            gb.status,
            gb.created_by     AS seller_id,
            p.name, p.images_json, p.eco_score, p.currency, p.description,
            p.price           AS original_price,
            p.origin_city, p.origin_country,
            u.name AS seller_name, u.is_verified_seller
        FROM group_buys gb
        JOIN products p ON gb.product_id = p.id
        JOIN users u  ON gb.created_by  = u.id
        WHERE gb.status IN ('open', 'fulfilled','expired')
        ORDER BY gb.status DESC, gb.expires_at ASC
    ");
  $stmt->execute();
  $deals = $stmt->fetchAll();

  if ($userId) {
    $jStmt = $db->prepare("SELECT group_buy_id FROM group_buy_participants WHERE user_id = ?");
    $jStmt->execute([$userId]);
    $joinedIds = $jStmt->fetchAll(PDO::FETCH_COLUMN);
  }
} catch (\Exception $e) {
  $dbError = $e->getMessage();
}

$pageTitle = 'Group Buys';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:4rem;">

  <div style="background:linear-gradient(135deg,#E65100,#F57C00,#FF9800); border-radius:var(--radius-lg); padding:2rem; margin-bottom:2rem; color:#fff; display:flex; align-items:center; gap:1.5rem; flex-wrap:wrap;">
    <div style="font-size:3.5rem;">👥</div>
    <div style="flex:1;">
      <h1 style="margin:0; font-size:1.6rem;">Group Buys</h1>
      <p style="margin:.4rem 0 0; opacity:.9; font-size:.9rem;">Buy together, save together. Bigger groups = bigger discounts.</p>
    </div>
  </div>

  <?php if (!empty($dbError)): ?>
    <div style="background:#FFF3E0; padding:1rem; margin-bottom:1.5rem; border-radius:var(--radius);">
      <strong style="color:#E65100;">⚠️ Database error:</strong> <?= e($dbError) ?>
    </div>
  <?php endif; ?>

  <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:1.5rem;">

    <?php foreach ($deals as $deal):
      $images      = json_decode($deal['images_json'] ?? '[]', true);
      $imgSrc      = !empty($images[0]) ? '/ecomart/assets/images/uploads/' . $images[0] : '/ecomart/assets/images/placeholder.jpg';
      $joined      = in_array($deal['deal_id'], $joinedIds);
      $pct         = $deal['target_buyers'] > 0 ? min(100, round($deal['current_buyers'] / $deal['target_buyers'] * 100)) : 0;

      /**
       * FIX 3: THE 5-MINUTE GRACE CALCULATION
       */
      $deadlineTime = strtotime($deal['deadline']);
      $now          = time();
      $graceBuffer  = 300; // 5 minutes in seconds

      $secondsLeft  = ($deadlineTime + $graceBuffer) - $now;
      $hoursLeft    = $secondsLeft / 3600;

      // If it's within the 5 minute grace period after actual deadline
      $isGracePeriod = ($now > $deadlineTime && $now <= ($deadlineTime + $graceBuffer));
      $isEnded       = ($secondsLeft <= 0);

      if ($isEnded) {
        $timeStr = "Ended";
      } elseif ($isGracePeriod || $hoursLeft < 0.1) {
        $timeStr = "Closing soon...";
      } else {
        $timeStr = $hoursLeft < 1 ? round($hoursLeft * 60) . 'm left' : ($hoursLeft < 24 ? round($hoursLeft) . 'h left' : round($hoursLeft / 24) . 'd left');
      }

      $detailUrl = url('pages/group-buy-detail.php?id=' . $deal['deal_id']);
    ?>

      <div style="background:var(--bg); border:1px solid var(--border); border-radius:var(--radius-lg); overflow:hidden; display:flex; flex-direction:column; box-shadow:0 2px 8px rgba(0,0,0,.06);">

        <a href="<?= $detailUrl ?>" style="position:relative; height:180px; display:block; overflow:hidden;">
          <img src="<?= e($imgSrc) ?>" style="width:100%; height:100%; object-fit:cover;">
          <div style="position:absolute; top:10px; right:10px; background:<?= ($isEnded || $isGracePeriod) ? '#B71C1C' : 'rgba(0,0,0,0.7)' ?>; color:#fff; padding:.25rem .6rem; border-radius:99px; font-size:.75rem;">
            ⏱ <?= $timeStr ?>
          </div>
          <?php if ($deal['status'] === 'fulfilled'): ?>
            <div style="position:absolute; top:10px; left:10px; background:#2E7D32; color:#fff; padding:.25rem .6rem; border-radius:99px; font-size:.75rem;">🎯 Target Hit!</div>
          <?php endif; ?>
        </a>

        <div style="padding:1.1rem; flex:1; display:flex; flex-direction:column; gap:0.8rem;">
          <h3 style="margin:0; font-size:1.1rem;"><?= e($deal['name']) ?></h3>

          <div style="font-size:1.2rem; font-weight:800; color:var(--primary);">
            KSh <?= number_format($deal['deal_price'], 0) ?>
          </div>

          <div>
            <div style="display:flex; justify-content:space-between; font-size:.8rem; margin-bottom:5px;">
              <span>👥 <?= $deal['current_buyers'] ?> / <?= $deal['target_buyers'] ?> joined</span>
              <span><?= $pct ?>%</span>
            </div>
            <div style="background:#eee; height:8px; border-radius:10px; overflow:hidden;">
              <div style="width:<?= $pct ?>%; background:<?= $pct >= 100 ? '#2E7D32' : '#F57C00' ?>; height:100%;"></div>
            </div>
          </div>

          <div style="margin-top:auto; display:flex; flex-direction:column; gap:8px;">
            <a href="<?= $detailUrl ?>" class="btn" style="width:100%; text-align:center; padding:.65rem; background:#f1f5f9; color:#475569; border:1px solid #e2e8f0; font-weight:600; text-decoration:none; border-radius:var(--radius);">
              👀 View Details
            </a>

            <?php if (!$isEnded): ?>
              <?php if ($joined): ?>
                <button onclick="leaveGroupBuy(<?= $deal['deal_id'] ?>)" class="btn" style="width:100%; background:#FFEBEE; color:#C62828; border:1px solid #FFCDD2; font-weight:700;">Leave Deal</button>
              <?php else: ?>
                <button onclick="joinGroupBuy(<?= $deal['deal_id'] ?>, this)" class="btn btn--primary" style="width:100%; font-weight:700;">Join This Deal</button>
              <?php endif; ?>
            <?php else: ?>
              <button class="btn" disabled style="width:100%; background:#f5f5f5; color:#999; cursor:not-allowed;">Deal Closed</button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
  const BASE_URL = '<?= rtrim(defined("APP_URL") ? APP_URL : ((isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http") . "://" . $_SERVER["HTTP_HOST"] . "/ecomart"), "/") ?>';

  async function joinGroupBuy(dealId, btn) {
    btn.disabled = true;
    btn.textContent = 'Joining…';
    try {
      const res = await fetch(BASE_URL + '/api/group-buy.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          action: 'join',
          deal_id: dealId
        })
      });
      const data = await res.json();
      if (data.success) {
        window.location.reload();
      } else {
        alert(data.message);
        btn.disabled = false;
        btn.textContent = 'Join This Deal';
      }
    } catch (e) {
      alert('Error connecting to server');
      btn.disabled = false;
    }
  }

  async function leaveGroupBuy(dealId) {
    if (!confirm('Leave this group?')) return;
    try {
      const res = await fetch(BASE_URL + '/api/group-buy.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          action: 'leave',
          deal_id: dealId
        })
      });
      const data = await res.json();
      if (data.success) window.location.reload();
    } catch (e) {
      alert('Error');
    }
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>