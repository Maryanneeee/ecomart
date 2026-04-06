<?php
// pages/group-buy-detail.php — Group buy confirmation & detail page
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

// FIX 1: Removed requireLogin() so guests can see shared links!
$db     = getDB();
$userId = $_SESSION['user_id'] ?? null; // Can be null for guests
$dealId = (int)($_GET['id'] ?? 0);

if (!$dealId) {
  redirect(url('pages/group-buys.php'));
}

// Fetch deal with product + seller info
$stmt = $db->prepare("
    SELECT
        gb.id            AS deal_id,
        gb.product_id,
        gb.min_buyers    AS target_buyers,
        gb.current_buyers,
        gb.discount_price AS deal_price,
        gb.expires_at    AS deadline,
        gb.status,
        gb.created_by    AS seller_id,
        gb.created_at,
        p.name, p.images_json, p.eco_score, p.currency, p.description,
        p.price          AS original_price,
        p.origin_city, p.origin_country, p.carbon_footprint, p.is_local,
        p.ethical_sourcing, p.blockchain_cert,
        u.name AS seller_name, u.is_verified_seller, u.region AS seller_region
    FROM group_buys gb
    JOIN products p ON gb.product_id = p.id
    JOIN users u    ON gb.created_by  = u.id
    WHERE gb.id = ?
");
$stmt->execute([$dealId]);
$deal = $stmt->fetch();

if (!$deal) {
  redirect(url('pages/group-buys.php'));
}

// Check if this user has joined (Only if they are logged in)
$joined = false;
$participation = null;
if ($userId) {
  $jStmt = $db->prepare("SELECT id, joined_at FROM group_buy_participants WHERE group_buy_id = ? AND user_id = ?");
  $jStmt->execute([$dealId, $userId]);
  $participation = $jStmt->fetch();
  $joined = (bool)$participation;
}

// Get recent participants
$pStmt = $db->prepare("
    SELECT u.name, gbp.joined_at
    FROM group_buy_participants gbp
    JOIN users u ON gbp.user_id = u.id
    WHERE gbp.group_buy_id = ?
    ORDER BY gbp.joined_at DESC
    LIMIT 8
");
$pStmt->execute([$dealId]);
$participants = $pStmt->fetchAll();

// Calculate stats & FIX TIMERS
$images    = json_decode($deal['images_json'] ?? '[]', true);
$imgSrc    = !empty($images[0])
  ? '/ecomart/assets/images/uploads/' . $images[0]
  : '/ecomart/assets/images/placeholder.jpg';

$pct       = $deal['target_buyers'] > 0
  ? min(100, round($deal['current_buyers'] / $deal['target_buyers'] * 100))
  : 0;
$remaining = max(0, $deal['target_buyers'] - $deal['current_buyers']);

// The Time Fix: Prevent negatives
$deadline  = strtotime($deal['deadline']);
$now       = time();
$secondsLeft = max(0, $deadline - $now); // Stops at 0
$hoursLeft = $secondsLeft / 3600;

// Determine if deal is actually dead
$isEnded = ($secondsLeft <= 0 || $deal['status'] === 'expired');

if ($isEnded) {
  $timeStr = "Ended";
  $urgent = false;
} else {
  $urgent    = $hoursLeft < 24;
  $timeStr   = $hoursLeft < 1
    ? round($hoursLeft * 60) . ' minutes'
    : ($hoursLeft < 24 ? round($hoursLeft) . ' hours' : round($hoursLeft / 24) . ' days');
}

$origPrice  = !empty($deal['original_price']) && $deal['original_price'] > $deal['deal_price']
  ? $deal['original_price'] : $deal['deal_price'] * 1.25;
$discount_pct = round((1 - $deal['deal_price'] / $origPrice) * 100);
$savings   = $origPrice - $deal['deal_price'];
$isNew     = isset($_GET['confirmed']);

$pageTitle = 'Group Buy — ' . $deal['name'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width:860px; padding-top:1.5rem; padding-bottom:4rem;">

  <a href="<?= url('pages/group-buys.php') ?>" style="font-size:.85rem; color:var(--text-muted); text-decoration:none; display:inline-flex; align-items:center; gap:.3rem; margin-bottom:1.25rem;">
    ← Back to Group Buys
  </a>

  <?php if ($isNew && $joined): ?>
    <div style="background:linear-gradient(135deg,#1B5E20,#2E7D32); color:#fff; border-radius:var(--radius-lg); padding:1.5rem 2rem; margin-bottom:1.5rem; display:flex; align-items:center; gap:1.25rem; flex-wrap:wrap;">
      <div style="font-size:3rem;">🎉</div>
      <div style="flex:1;">
        <h2 style="margin:0 0 .3rem; font-size:1.2rem;">You're in the group buy!</h2>
        <p style="margin:0; opacity:.9; font-size:.88rem;">
          You'll be notified by email when the target of <strong><?= $deal['target_buyers'] ?> buyers</strong> is reached
          and your order is confirmed. Only <strong><?= $remaining ?></strong> more <?= $remaining === 1 ? 'buyer' : 'buyers' ?> needed!
        </p>
      </div>
      <div style="background:rgba(255,255,255,.15); padding:.75rem 1.25rem; border-radius:var(--radius); text-align:center; white-space:nowrap;">
        <strong style="font-size:1.3rem;">KSh <?= number_format($savings, 0) ?></strong>
        <span style="display:block; font-size:.75rem; opacity:.85;">you're saving</span>
      </div>
    </div>
  <?php endif; ?>

  <div style="display:grid; grid-template-columns:1fr 340px; gap:1.5rem; align-items:start;">

    <div style="display:flex; flex-direction:column; gap:1.25rem;">

      <div style="border-radius:var(--radius-lg); overflow:hidden; aspect-ratio:16/9; background:#f5f5f5; position:relative;">
        <img src="<?= e($imgSrc) ?>" alt="<?= e($deal['name']) ?>"
          style="width:100%; height:100%; object-fit:cover; pointer-events:none; user-select:none; <?= $isEnded ? 'filter: grayscale(100%); opacity: 0.8;' : '' ?>">
        <div style="position:absolute; top:12px; left:12px; background:<?= $isEnded ? '#616161' : '#E53935' ?>; color:#fff; padding:.3rem .7rem; border-radius:99px; font-size:.82rem; font-weight:700;">
          <?= $isEnded ? 'ENDED' : "-{$discount_pct}% GROUP DEAL" ?>
        </div>
        <?php if ($deal['blockchain_cert']): ?>
          <div style="position:absolute; top:12px; right:12px; background:rgba(0,0,0,.7); color:#fff; padding:.3rem .7rem; border-radius:99px; font-size:.75rem;">
            ⛓ Verified
          </div>
        <?php endif; ?>
      </div>

      <div style="background:var(--bg); border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.5rem;">
        <h1 style="margin:0 0 .3rem; font-size:1.3rem; font-weight:800;"><?= e($deal['name']) ?></h1>
        <p style="margin:0 0 1rem; font-size:.85rem; color:var(--text-muted);">
          Sold by <strong><?= e($deal['seller_name']) ?></strong>
          <?= $deal['is_verified_seller'] ? '<span style="color:#1565C0; font-size:.78rem;">✓ Verified Seller</span>' : '' ?>
          · <?= e($deal['origin_city'] ?? '') ?><?= $deal['origin_country'] ? ', ' . e($deal['origin_country']) : '' ?>
        </p>
        <?php if ($deal['description']): ?>
          <p style="font-size:.88rem; color:var(--text-secondary); line-height:1.6; margin:0;">
            <?= e(mb_substr($deal['description'], 0, 280)) ?><?= mb_strlen($deal['description']) > 280 ? '…' : '' ?>
          </p>
        <?php endif; ?>

        <div style="display:flex; flex-wrap:wrap; gap:.5rem; margin-top:1rem;">
          <?php if ($deal['eco_score'] >= 80): ?>
            <span style="background:#E8F5E9; color:#2E7D32; padding:.2rem .6rem; border-radius:99px; font-size:.75rem; font-weight:600;">🌿 Eco Score <?= $deal['eco_score'] ?>/100</span>
          <?php endif; ?>
          <?php if ($deal['is_local']): ?>
            <span style="background:#E3F2FD; color:#1565C0; padding:.2rem .6rem; border-radius:99px; font-size:.75rem;">📍 Locally Made</span>
          <?php endif; ?>
          <?php if ($deal['ethical_sourcing']): ?>
            <span style="background:#F3E5F5; color:#6A1B9A; padding:.2rem .6rem; border-radius:99px; font-size:.75rem;">✊ Ethical Sourcing</span>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!empty($participants)): ?>
        <div style="background:var(--bg); border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.25rem;">
          <h3 style="margin:0 0 1rem; font-size:.95rem; font-weight:700;">👥 Recent Joiners</h3>
          <div style="display:flex; flex-direction:column; gap:.6rem;">
            <?php foreach ($participants as $p):
              $parts     = explode(' ', trim($p['name']));
              $firstName = $parts[0];
              $lastInit  = isset($parts[1]) ? strtoupper($parts[1][0]) . '.' : '';
              $anonName  = $firstName . ($lastInit ? ' ' . $lastInit : '');
              $joinedAgo = human_time_diff(strtotime($p['joined_at']));
            ?>
              <div style="display:flex; align-items:center; gap:.75rem; font-size:.85rem;">
                <div style="width:32px; height:32px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:.8rem; flex-shrink:0;">
                  <?= strtoupper($firstName[0]) ?>
                </div>
                <span style="flex:1; color:var(--text-secondary);"><?= e($anonName) ?></span>
                <span style="color:var(--text-muted); font-size:.75rem;"><?= $joinedAgo ?> ago</span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

    </div>

    <div style="position:sticky; top:80px; display:flex; flex-direction:column; gap:1rem;">

      <div style="background:var(--bg); border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.5rem;">

        <div style="margin-bottom:1rem;">
          <div style="display:flex; align-items:baseline; gap:.5rem; margin-bottom:.2rem;">
            <span style="font-size:1.8rem; font-weight:800; color:<?= $isEnded ? 'var(--text-muted)' : 'var(--primary)' ?>;">KSh <?= number_format($deal['deal_price'], 0) ?></span>
            <span style="font-size:.9rem; color:var(--text-muted); text-decoration:line-through;">KSh <?= number_format($origPrice, 0) ?></span>
          </div>
          <?php if (!$isEnded): ?>
            <span style="background:#FFF3E0; color:#E65100; padding:.2rem .6rem; border-radius:99px; font-size:.78rem; font-weight:700;">
              Save KSh <?= number_format($savings, 0) ?> (<?= $discount_pct ?>% off)
            </span>
          <?php endif; ?>
        </div>

        <div style="margin-bottom:1.25rem;">
          <div style="display:flex; justify-content:space-between; font-size:.82rem; color:var(--text-muted); margin-bottom:.4rem;">
            <span>👥 <?= $deal['current_buyers'] ?> of <?= $deal['target_buyers'] ?> buyers</span>
            <span><?= $pct ?>%</span>
          </div>
          <div style="background:#E0E0E0; border-radius:99px; height:10px; overflow:hidden; margin-bottom:.4rem;">
            <div style="width:<?= $pct ?>%; background:<?= $isEnded ? '#9E9E9E' : ($pct >= 80 ? '#2E7D32' : ($pct >= 50 ? '#F57C00' : '#1565C0')) ?>; height:100%; border-radius:99px; transition:width .5s;"></div>
          </div>
          <p style="margin:0; font-size:.78rem; color:<?= $urgent ? '#B71C1C' : 'var(--text-muted)' ?>; font-weight:<?= $urgent ? '600' : '400' ?>;">
            <?php if ($isEnded && $deal['status'] !== 'fulfilled'): ?>
              🚫 This deal has closed
            <?php elseif ($deal['status'] === 'fulfilled'): ?>
              🎯 Target Hit! Deal Fulfilled!
            <?php else: ?>
              <?= $urgent ? '⚡' : '⏱' ?> <?= $timeStr ?> remaining · <?= $remaining ?> more <?= $remaining === 1 ? 'buyer' : 'buyers' ?> needed
            <?php endif; ?>
          </p>
        </div>

        <div style="font-size:.82rem; color:var(--text-muted); margin-bottom:1.25rem; padding:.6rem .85rem; background:var(--bg-alt,#F9F9F9); border-radius:var(--radius);">
          🗓 Deal <?= $isEnded ? 'closed' : 'closes' ?>: <strong><?= date('D, d M Y \a\t g:ia', $deadline) ?></strong>
        </div>

        <?php if (!$userId): ?>
          <a href="<?= url('pages/login.php') ?>" class="btn btn--primary" style="width:100%; font-size:1rem; padding:.85rem; text-align:center; text-decoration:none;">
            Sign in to Join Deal
          </a>

        <?php elseif ($deal['status'] === 'fulfilled' && $joined): ?>
          <div style="background:#E8F5E9; border:1.5px solid #A5D6A7; border-radius:var(--radius); padding:1rem; text-align:center; margin-bottom:.75rem;">
            <div style="font-size:1.5rem; margin-bottom:.3rem;">🎯</div>
            <strong style="display:block; color:#1B5E20; font-size:.95rem;">Group Target Hit!</strong>
            <p style="font-size:.78rem; color:#388E3C; margin:.3rem 0 0;">Your discount is unlocked.</p>
          </div>

          <a href="<?= url('pages/checkout-deal.php?id=' . $deal['deal_id']) ?>" class="btn btn--primary" style="width:100%; font-size:1rem; padding:.85rem; text-align:center; text-decoration:none; background:#00A651; border-color:#00A651;">
            💳 Pay & Claim Deal
          </a>

        <?php elseif ($deal['status'] === 'fulfilled' && !$joined): ?>
          <div style="text-align:center; padding:1rem; background:#FAFAFA; border-radius:var(--radius); color:var(--text-muted); font-size:.88rem;">
            This deal successfully closed before you could join.
          </div>

        <?php elseif ($isEnded): ?>
          <div style="text-align:center; padding:1rem; background:#FAFAFA; border-radius:var(--radius); color:var(--text-muted); font-size:.88rem;">
            This deal ended without hitting the target.
          </div>

        <?php elseif ($joined): ?>
          <div style="background:#E8F5E9; border:1.5px solid #A5D6A7; border-radius:var(--radius); padding:1rem; text-align:center; margin-bottom:.75rem;">
            <div style="font-size:1.5rem; margin-bottom:.3rem;">✅</div>
            <strong style="display:block; color:#1B5E20; font-size:.95rem;">You're in!</strong>
            <p style="font-size:.78rem; color:#388E3C; margin:.3rem 0 0;">Joined <?= date('d M Y', strtotime($participation['joined_at'])) ?></p>
          </div>
          <button onclick="leaveGroupBuy(<?= $deal['deal_id'] ?>)"
            style="width:100%; background:none; border:1px solid var(--border); border-radius:var(--radius); padding:.6rem; font-size:.8rem; color:var(--text-muted); cursor:pointer;">
            Leave this deal
          </button>

        <?php else: ?>
          <button onclick="joinGroupBuy(<?= $deal['deal_id'] ?>, this)" class="btn btn--primary" style="width:100%; font-size:1rem; padding:.85rem;">
            👥 Join This Deal
          </button>
          <p style="font-size:.75rem; color:var(--text-muted); text-align:center; margin:.6rem 0 0;">
            No payment now — you'll be charged only when the group target is reached.
          </p>
        <?php endif; ?>

      </div>

      <div style="background:linear-gradient(135deg,#E8F5E9,#F1F8E9); border:1.5px solid #A5D6A7; border-radius:var(--radius-lg); padding:1.5rem; text-align:center;">
        <div style="font-size:1.8rem; margin-bottom:.5rem;">📣</div>
        <p style="margin:0 0 .25rem; font-size:.95rem; font-weight:700; color:#1B5E20;">Help fill this deal faster</p>
        <p style="margin:0 0 1rem; font-size:.78rem; color:#388E3C;">Share with friends and unlock the discount sooner</p>
        <button onclick="shareDeal()" class="btn btn--primary" style="width:100%; font-size:.88rem;">
          🔗 Share this deal
        </button>
      </div>

    </div>
  </div>
</div>

<script>
  // Dynamic BASE_URL using APP_URL so it properly uses Ngrok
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
        window.location.href = BASE_URL + '/pages/group-buy-detail.php?id=' + dealId + '&confirmed=1';
      } else {
        showToast(data.message || 'Could not join — try again', 'error');
        btn.disabled = false;
        btn.textContent = '👥 Join This Deal';
      }
    } catch (e) {
      showToast('Connection error — try again', 'error');
      btn.disabled = false;
      btn.textContent = '👥 Join This Deal';
    }
  }

  async function leaveGroupBuy(dealId) {
    if (!confirm('Leave this group buy? You will lose your spot.')) return;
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
      if (data.success) {
        window.location.href = BASE_URL + '/pages/group-buys.php';
      } else {
        showToast(data.message || 'Could not leave', 'error');
      }
    } catch (e) {
      showToast('Connection error', 'error');
    }
  }

  function shareDeal() {
    const url = window.location.href.split('?')[0] + '?id=<?= $deal['deal_id'] ?>';
    if (navigator.share) {
      navigator.share({
        title: '<?= e($deal['name']) ?> — Group Buy on EcoMart',
        text: 'Join this group buy and save <?= $discount_pct ?>% on <?= e($deal['name']) ?>!',
        url: url
      });
    } else {
      navigator.clipboard.writeText(url).then(() => showToast('Link copied!', 'success'));
    }
  }
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';

// Helper: human readable time difference
function human_time_diff(int $from): string
{
  $diff = time() - $from;
  if ($diff < 60)   return $diff . 's';
  if ($diff < 3600) return round($diff / 60) . 'm';
  if ($diff < 86400) return round($diff / 3600) . 'h';
  return round($diff / 86400) . 'd';
}
?>