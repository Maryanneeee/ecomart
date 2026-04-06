<?php
// pages/group-order.php — Create or manage a group order
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db     = getDB();
$userId = (int)$_SESSION['user_id'];
$code   = strtoupper(trim($_GET['code'] ?? ''));

// ── Load existing group order by code ─────────────────────────
$go = null;
$members = [];
$myItems = [];
$allItems = [];
$isOrganiser = false;
$myMemberId = null;

if ($code) {
  $stmt = $db->prepare("SELECT go.*, u.name AS organiser_name FROM group_orders go JOIN users u ON go.organiser_id = u.id WHERE go.invite_code = ?");
  $stmt->execute([$code]);
  $go = $stmt->fetch();

  if ($go) {
    $isOrganiser = ($go['organiser_id'] == $userId);

    // Auto-join if not already a member
    $memberCheck = $db->prepare("SELECT id FROM group_order_members WHERE group_order_id = ? AND user_id = ?");
    $memberCheck->execute([$go['id'], $userId]);
    $memberRow = $memberCheck->fetch();
    if (!$memberRow && $go['status'] === 'open') {
      $db->prepare("INSERT IGNORE INTO group_order_members (group_order_id, user_id) VALUES (?,?)")->execute([$go['id'], $userId]);
      $memberCheck->execute([$go['id'], $userId]);
      $memberRow = $memberCheck->fetch();
    }
    if ($memberRow) $myMemberId = $memberRow['id'];

    // Load all members
    $stmt2 = $db->prepare("SELECT gom.id, gom.user_id, gom.guest_name, gom.joined_at, u.name AS user_name FROM group_order_members gom LEFT JOIN users u ON gom.user_id = u.id WHERE gom.group_order_id = ? ORDER BY gom.joined_at");
    $stmt2->execute([$go['id']]);
    $members = $stmt2->fetchAll();

    // Load all items grouped by member
    $stmt3 = $db->prepare("
            SELECT goi.id AS item_id, goi.product_id, goi.quantity, goi.member_id,
                   p.name AS product_name, p.price, p.images_json,
                   u.name AS member_name
            FROM group_order_items goi
            JOIN products p ON goi.product_id = p.id
            JOIN group_order_members gom ON goi.member_id = gom.id
            LEFT JOIN users u ON gom.user_id = u.id
            WHERE goi.group_order_id = ?
            ORDER BY gom.joined_at, goi.added_at
        ");
    $stmt3->execute([$go['id']]);
    $allItems = $stmt3->fetchAll();

    // My items
    $myItems = array_filter($allItems, fn($i) => $i['member_id'] == $myMemberId);
  }
}

// ── Products for adding to order ──────────────────────────────
$products = $db->query("SELECT p.id, p.name, p.price, p.images_json, u.name AS seller_name FROM products p JOIN users u ON p.seller_id = u.id WHERE p.status = 'active' ORDER BY p.name LIMIT 100")->fetchAll();

// Totals
$myTotal  = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $myItems));
$allTotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $allItems));

$pageTitle = $go ? e($go['title']) : 'New Group Order';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
  .go-layout {
    display: grid;
    grid-template-columns: 1fr 340px;
    gap: 1.5rem;
    align-items: start
  }

  .go-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 1.25rem;
    margin-bottom: 1rem
  }

  .go-card h3 {
    font-size: .95rem;
    font-weight: 700;
    margin: 0 0 1rem;
    padding-bottom: .6rem;
    border-bottom: 1px solid var(--border)
  }

  .member-row {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .6rem 0;
    border-bottom: 1px solid var(--border)
  }

  .member-row:last-child {
    border-bottom: none
  }

  .member-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--primary);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: .85rem;
    flex-shrink: 0
  }

  .item-row {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .5rem 0;
    border-bottom: 1px solid var(--border)
  }

  .item-row:last-child {
    border-bottom: none
  }

  .item-img {
    width: 42px;
    height: 42px;
    border-radius: var(--radius);
    object-fit: cover;
    background: var(--bg);
    flex-shrink: 0
  }

  .setting-row {
    display: flex;
    flex-direction: column;
    gap: .35rem;
    padding: .75rem 0;
    border-bottom: 1px solid var(--border)
  }

  .setting-row:last-child {
    border-bottom: none
  }

  .setting-label {
    font-size: .82rem;
    font-weight: 600;
    color: var(--text)
  }

  .toggle-group {
    display: flex;
    border: 1.5px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden
  }

  .toggle-btn {
    flex: 1;
    padding: .5rem;
    border: none;
    background: #fff;
    font-size: .8rem;
    cursor: pointer;
    transition: .15s
  }

  .toggle-btn.active {
    background: var(--primary);
    color: #fff;
    font-weight: 600
  }

  @media(max-width:768px) {
    .go-layout {
      grid-template-columns: 1fr
    }
  }
</style>

<div class="container" style="padding-top:1.5rem;padding-bottom:4rem;max-width:1000px">

  <?php if (!$go): ?>
    <!-- ═══════════════════════════════════════════════════════════ -->
    <!-- CREATE SCREEN                                               -->
    <!-- ═══════════════════════════════════════════════════════════ -->
    <div style="max-width:560px;margin:0 auto">
      <div style="text-align:center;margin-bottom:2rem">
        <div style="font-size:3rem;margin-bottom:.5rem">👥</div>
        <h1 style="font-size:1.5rem;font-weight:800;margin:0">Start a Group Order</h1>
        <p style="color:var(--text-muted);font-size:.9rem;margin:.5rem 0 0">Invite friends — everyone adds their items, you checkout together.</p>
      </div>

      <div class="go-card">
        <!-- Order name -->
        <div class="setting-row" style="border:none;padding-top:0">
          <label class="setting-label">📝 Order Name</label>
          <input type="text" id="c_title" value="<?= e($_SESSION['user_name'] ?? '') ?>'s Group Order" maxlength="100"
            style="padding:.65rem .85rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.9rem;width:100%;box-sizing:border-box">
        </div>

        <!-- Deadline -->
        <div class="setting-row">
          <label class="setting-label">⏰ Deadline</label>
          <div class="toggle-group" style="margin-bottom:.5rem">
            <button class="toggle-btn active" id="noDeadlineBtn" onclick="setDeadline(false)">No deadline</button>
            <button class="toggle-btn" id="hasDeadlineBtn" onclick="setDeadline(true)">Set a deadline</button>
          </div>
          <div id="deadlineFields" style="display:none;gap:.75rem;flex-direction:column">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
              <div>
                <label style="font-size:.75rem;color:var(--text-muted);display:block;margin-bottom:.25rem">Date</label>
                <input type="date" id="c_date" style="width:100%;padding:.6rem .75rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.875rem;box-sizing:border-box"
                  value="<?= date('Y-m-d') ?>">
              </div>
              <div>
                <label style="font-size:.75rem;color:var(--text-muted);display:block;margin-bottom:.25rem">Time</label>
                <input type="time" id="c_time" style="width:100%;padding:.6rem .75rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.875rem;box-sizing:border-box"
                  value="<?= date('H:i', strtotime('+2 hours')) ?>">
              </div>
            </div>
            <div class="toggle-group">
              <button class="toggle-btn active" id="remindBtn" onclick="setReminder('remind')">
                🔔 Remind me to place
              </button>
              <button class="toggle-btn" id="autoBtn" onclick="setReminder('auto')">
                ⚡ Auto-place at deadline
              </button>
            </div>
            <p id="reminderHint" style="font-size:.75rem;color:var(--text-muted);margin:0">
              We'll remind you to place the order when the deadline arrives.
            </p>
          </div>
        </div>

        <!-- Payment -->
        <div class="setting-row">
          <label class="setting-label">💳 Who pays?</label>
          <div class="toggle-group" style="margin-bottom:.5rem">
            <button class="toggle-btn active" id="payIndividualBtn" onclick="setPayment('individual')">Everyone pays for themselves</button>
            <button class="toggle-btn" id="payOrgBtn" onclick="setPayment('organiser')">I pay for everyone</button>
          </div>
          <div id="orgLimitField" style="display:none">
            <label style="font-size:.75rem;color:var(--text-muted);display:block;margin-bottom:.25rem">Spending limit (KSh) — leave blank for no limit</label>
            <input type="number" id="c_limit" min="0" step="50" placeholder="e.g. 5000"
              style="width:100%;padding:.6rem .75rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.875rem;box-sizing:border-box">
          </div>
          <p id="payHint" style="font-size:.75rem;color:var(--text-muted);margin:.35rem 0 0">Each person will be charged separately when the order is placed.</p>
        </div>

        <!-- Max members -->
        <div class="setting-row">
          <label class="setting-label">👥 Max members</label>
          <input type="number" id="c_max" min="2" max="50" value="20"
            style="width:120px;padding:.6rem .75rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.875rem">
        </div>

        <button onclick="createGroupOrder()" class="btn btn--primary btn--full btn--lg" style="margin-top:.5rem">
          🚀 Create & Get Invite Link
        </button>
      </div>

      <!-- Join existing -->
      <div class="go-card">
        <h3>🔗 Join an Existing Group Order</h3>
        <div style="display:flex;gap:.75rem">
          <input type="text" id="joinCode" placeholder="Enter invite code e.g. AB3X9K2M" maxlength="8"
            style="flex:1;padding:.65rem .85rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.9rem;text-transform:uppercase"
            oninput="this.value=this.value.toUpperCase()">
          <button onclick="joinByCode()" class="btn btn--primary">Join</button>
        </div>
      </div>
    </div>

  <?php else: ?>
    <!-- ═══════════════════════════════════════════════════════════ -->
    <!-- ORDER SCREEN                                                -->
    <!-- ═══════════════════════════════════════════════════════════ -->

    <!-- Header bar -->
    <div style="display:flex;align-items:center;gap:1rem;margin-bottom:1.5rem;flex-wrap:wrap">
      <div style="flex:1">
        <?php if ($isOrganiser && $go['status'] === 'open'): ?>
          <input type="text" id="editTitle" value="<?= e($go['title']) ?>" maxlength="100"
            style="font-size:1.25rem;font-weight:800;border:none;border-bottom:2px solid var(--primary);padding:.2rem .4rem;background:transparent;width:100%;max-width:400px"
            onblur="saveTitle(this.value)">
        <?php else: ?>
          <h1 style="font-size:1.25rem;font-weight:800;margin:0"><?= e($go['title']) ?></h1>
        <?php endif ?>
        <div style="display:flex;align-items:center;gap:.75rem;margin-top:.4rem;flex-wrap:wrap">
          <span style="font-size:.8rem;color:var(--text-muted)">👤 Organised by <?= e($go['organiser_name']) ?></span>
          <span style="font-size:.8rem;background:<?= $go['status'] === 'open' ? '#E8F5E9' : '#FFF3E0' ?>;color:<?= $go['status'] === 'open' ? 'var(--primary)' : '#E65100' ?>;padding:.15rem .6rem;border-radius:99px;font-weight:600">
            <?= $go['status'] === 'open' ? '🟢 Open' : '🔴 ' . ucfirst($go['status']) ?>
          </span>
          <?php if ($go['has_deadline'] && $go['deadline_at']): ?>
            <span style="font-size:.8rem;color:var(--text-muted)">⏰ Deadline: <?= date('D, d M · H:i', strtotime($go['deadline_at'])) ?></span>
          <?php endif ?>
        </div>
      </div>
      <?php if ($go['status'] === 'open'): ?>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap">
          <!-- Invite link -->
          <button onclick="copyInvite()" class="btn btn--outline btn--sm" id="copyBtn">🔗 Copy Invite Link</button>
          <?php if ($isOrganiser): ?>
            <button onclick="placeGroupOrder()" class="btn btn--primary btn--sm">🛒 Place Order</button>
          <?php endif ?>
        </div>
      <?php endif ?>
    </div>

    <div class="go-layout">
      <!-- LEFT: Items -->
      <div>

        <?php if ($go['status'] === 'open'): ?>
          <!-- Add items -->
          <div class="go-card">
            <h3>➕ Add Items to Your Order</h3>
            <div style="margin-bottom:.75rem">
              <input type="text" id="productSearch" placeholder="🔍 Search products…"
                oninput="filterProducts(this.value)"
                style="width:100%;padding:.65rem .85rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.875rem;box-sizing:border-box">
            </div>
            <div id="productList" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:.75rem;max-height:360px;overflow-y:auto">
              <?php foreach ($products as $prod):
                $imgs = json_decode($prod['images_json'] ?? '[]', true);
                $img  = !empty($imgs) ? url('assets/images/uploads/' . $imgs[0]) : '';
              ?>
                <div class="prod-pick" data-name="<?= strtolower(e($prod['name'])) ?>"
                  style="border:1.5px solid var(--border);border-radius:var(--radius);overflow:hidden;cursor:pointer;transition:.15s"
                  onmouseover="this.style.borderColor='var(--primary)'"
                  onmouseout="this.style.borderColor='var(--border)'"
                  onclick="addItem(<?= $prod['id'] ?>, '<?= e(addslashes($prod['name'])) ?>', this)">
                  <?php if ($img): ?>
                    <img src="<?= e($img) ?>" style="width:100%;height:100px;object-fit:cover">
                  <?php else: ?>
                    <div style="width:100%;height:100px;background:var(--bg);display:flex;align-items:center;justify-content:center;font-size:2rem">🛍️</div>
                  <?php endif ?>
                  <div style="padding:.5rem">
                    <div style="font-size:.78rem;font-weight:600;line-height:1.3;margin-bottom:.2rem"><?= e($prod['name']) ?></div>
                    <div style="font-size:.75rem;color:var(--primary);font-weight:700"><?= formatPrice($prod['price']) ?></div>
                  </div>
                </div>
              <?php endforeach ?>
            </div>
          </div>
        <?php endif ?>

        <!-- My items -->
        <div class="go-card">
          <h3>🛍️ My Items <span style="color:var(--text-muted);font-weight:400;font-size:.8rem">(<?= count($myItems) ?> item<?= count($myItems) != 1 ? 's' : '' ?>)</span></h3>
          <?php if (empty($myItems)): ?>
            <p style="color:var(--text-muted);font-size:.875rem;text-align:center;padding:1rem 0">No items yet — pick something above!</p>
          <?php else: ?>
            <div id="myItemsList">
              <?php foreach ($myItems as $item): ?>
                <div class="item-row" id="item-<?= $item['item_id'] ?>">
                  <?php
                  $imgs = json_decode($item['images_json'] ?? '[]', true);
                  $img  = !empty($imgs) ? url('assets/images/uploads/' . $imgs[0]) : '';
                  ?>
                  <?php if ($img): ?><img src="<?= e($img) ?>" class="item-img"><?php else: ?><div class="item-img" style="display:flex;align-items:center;justify-content:center;font-size:1.25rem">🛍️</div><?php endif ?>
                  <div style="flex:1;min-width:0">
                    <div style="font-size:.85rem;font-weight:600"><?= e($item['product_name']) ?></div>
                    <div style="font-size:.78rem;color:var(--text-muted)">Qty: <?= $item['quantity'] ?> · <?= formatPrice($item['price'] * $item['quantity']) ?></div>
                  </div>
                  <?php if ($go['status'] === 'open'): ?>
                    <button onclick="removeItem(<?= $item['item_id'] ?>)" style="background:none;border:none;cursor:pointer;color:var(--danger);font-size:1.1rem;padding:.25rem" title="Remove">🗑️</button>
                  <?php endif ?>
                </div>
              <?php endforeach ?>
            </div>
            <div style="margin-top:.75rem;padding-top:.75rem;border-top:1px solid var(--border);display:flex;justify-content:space-between;font-size:.875rem">
              <span style="color:var(--text-muted)">My subtotal</span>
              <strong id="myTotal"><?= formatPrice($myTotal) ?></strong>
            </div>
          <?php endif ?>
        </div>

        <!-- All members' items (organiser sees all) -->
        <?php if ($isOrganiser && !empty($allItems)): ?>
          <div class="go-card">
            <h3>📋 Full Order Summary</h3>
            <?php
            $byMember = [];
            foreach ($allItems as $i) $byMember[$i['member_id']][] = $i;
            foreach ($byMember as $mid => $items):
              $memberName = $items[0]['member_name'] ?? 'Guest';
              $memberTotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
            ?>
              <div style="margin-bottom:1rem">
                <div style="font-size:.82rem;font-weight:700;color:var(--text-muted);margin-bottom:.5rem;text-transform:uppercase;letter-spacing:.04em">
                  👤 <?= e($memberName) ?>
                </div>
                <?php foreach ($items as $item): ?>
                  <div class="item-row">
                    <div style="flex:1;font-size:.84rem"><?= e($item['product_name']) ?> × <?= $item['quantity'] ?></div>
                    <span style="font-size:.84rem;font-weight:600"><?= formatPrice($item['price'] * $item['quantity']) ?></span>
                  </div>
                <?php endforeach ?>
                <div style="text-align:right;font-size:.8rem;color:var(--text-muted);margin-top:.35rem">Subtotal: <?= formatPrice($memberTotal) ?></div>
              </div>
            <?php endforeach ?>
            <div style="padding-top:.75rem;border-top:2px solid var(--border);display:flex;justify-content:space-between;font-size:.95rem;font-weight:700">
              <span>Group Total</span>
              <span style="color:var(--primary)"><?= formatPrice($allTotal) ?></span>
            </div>
          </div>
        <?php endif ?>
      </div>

      <!-- RIGHT: Sidebar -->
      <div>
        <!-- Invite -->
        <div class="go-card">
          <h3>🔗 Invite Link</h3>
          <div style="background:var(--bg);border-radius:var(--radius);padding:.75rem;font-family:monospace;font-size:.85rem;word-break:break-all;margin-bottom:.75rem" id="inviteUrl">
            <?= url('pages/group-order.php?code=' . $go['invite_code']) ?>
          </div>
          <button onclick="copyInvite()" class="btn btn--outline btn--full btn--sm" id="copyBtn2">📋 Copy Link</button>
          <div style="margin-top:.6rem;text-align:center">
            <span style="font-size:.78rem;color:var(--text-muted)">Code: </span>
            <strong style="font-size:.9rem;letter-spacing:.1em;color:var(--primary)"><?= $go['invite_code'] ?></strong>
          </div>
        </div>

        <!-- Members -->
        <div class="go-card">
          <h3>👥 Members (<?= count($members) ?>/<?= $go['max_members'] ?>)</h3>
          <?php foreach ($members as $m): ?>
            <div class="member-row">
              <div class="member-avatar"><?= strtoupper(substr($m['user_name'] ?? $m['guest_name'] ?? '?', 0, 1)) ?></div>
              <div style="flex:1;min-width:0">
                <div style="font-size:.875rem;font-weight:600"><?= e($m['user_name'] ?? $m['guest_name'] ?? 'Guest') ?></div>
                <div style="font-size:.75rem;color:var(--text-muted)"><?= $m['user_id'] == $go['organiser_id'] ? '👑 Organiser' : 'Member' ?></div>
              </div>
            </div>
          <?php endforeach ?>
        </div>

        <!-- Settings (organiser only) -->
        <?php if ($isOrganiser && $go['status'] === 'open'): ?>
          <div class="go-card">
            <h3>⚙️ Settings</h3>

            <!-- Deadline -->
            <div class="setting-row">
              <label class="setting-label">⏰ Deadline</label>
              <div class="toggle-group" style="margin-bottom:.5rem">
                <button class="toggle-btn <?= !$go['has_deadline'] ? 'active' : '' ?>" onclick="setDeadlineEdit(false)" id="noDeadlineEdit">No deadline</button>
                <button class="toggle-btn <?= $go['has_deadline'] ? 'active' : '' ?>" onclick="setDeadlineEdit(true)" id="hasDeadlineEdit">Set deadline</button>
              </div>
              <div id="deadlineEditFields" style="display:<?= $go['has_deadline'] ? 'flex' : 'none' ?>;gap:.5rem;flex-direction:column">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem">
                  <input type="date" id="e_date" value="<?= $go['deadline_at'] ? date('Y-m-d', strtotime($go['deadline_at'])) : date('Y-m-d') ?>"
                    style="padding:.5rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.8rem">
                  <input type="time" id="e_time" value="<?= $go['deadline_at'] ? date('H:i', strtotime($go['deadline_at'])) : date('H:i', strtotime('+2 hours')) ?>"
                    style="padding:.5rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.8rem">
                </div>
                <div class="toggle-group">
                  <button class="toggle-btn <?= $go['reminder_type'] !== 'auto' ? 'active' : '' ?>" onclick="setReminderEdit('remind')" id="remindEdit">🔔 Remind me</button>
                  <button class="toggle-btn <?= $go['reminder_type'] === 'auto' ? 'active' : '' ?>" onclick="setReminderEdit('auto')" id="autoEdit">⚡ Auto-place</button>
                </div>
              </div>
            </div>

            <!-- Payment -->
            <div class="setting-row">
              <label class="setting-label">💳 Who pays?</label>
              <div class="toggle-group" style="margin-bottom:.5rem">
                <button class="toggle-btn <?= $go['payment_type'] === 'individual' ? 'active' : '' ?>" onclick="setPaymentEdit('individual')" id="payIndEdit">Everyone</button>
                <button class="toggle-btn <?= $go['payment_type'] === 'organiser' ? 'active' : '' ?>" onclick="setPaymentEdit('organiser')" id="payOrgEdit">I pay</button>
              </div>
              <div id="orgLimitEdit" style="display:<?= $go['payment_type'] === 'organiser' ? 'block' : 'none' ?>">
                <input type="number" id="e_limit" value="<?= $go['organiser_limit'] ?? '' ?>" placeholder="No limit" min="0" step="50"
                  style="width:100%;padding:.5rem;border:1.5px solid var(--border);border-radius:var(--radius);font-size:.8rem;box-sizing:border-box">
              </div>
            </div>

            <button onclick="saveSettings()" class="btn btn--primary btn--full btn--sm" style="margin-top:.5rem">💾 Save Settings</button>
            <button onclick="cancelOrder()" class="btn btn--outline btn--full btn--sm" style="margin-top:.5rem;color:var(--danger);border-color:var(--danger)">🗑️ Cancel Order</button>
          </div>
        <?php endif ?>

        <!-- Place order (organiser) -->
        <?php if ($isOrganiser && $go['status'] === 'open' && !empty($allItems)): ?>
          <button onclick="placeGroupOrder()" class="btn btn--primary btn--full btn--lg">
            🛒 Place Group Order · <?= formatPrice($allTotal) ?>
          </button>
        <?php endif ?>
      </div>
    </div>
  <?php endif ?>
</div>

<script>
  const GO_URL = '<?= url('api/group-order.php') ?>';
  const GO_ID = <?= $go ? $go['id'] : 'null' ?>;
  const GO_CODE = '<?= $go ? $go['invite_code'] : '' ?>';
  const INVITE_URL = '<?= $go ? url('pages/group-order.php?code=' . $go['invite_code']) : '' ?>';

  // ── Create ────────────────────────────────────────────────────
  let _hasDeadline = false,
    _reminderType = 'remind',
    _paymentType = 'individual';

  function setDeadline(val) {
    _hasDeadline = val;
    document.getElementById('noDeadlineBtn').classList.toggle('active', !val);
    document.getElementById('hasDeadlineBtn').classList.toggle('active', val);
    document.getElementById('deadlineFields').style.display = val ? 'flex' : 'none';
  }

  function setReminder(type) {
    _reminderType = type;
    document.getElementById('remindBtn').classList.toggle('active', type === 'remind');
    document.getElementById('autoBtn').classList.toggle('active', type === 'auto');
    document.getElementById('reminderHint').textContent = type === 'auto' ?
      "We'll automatically move all items to cart and checkout at the deadline." :
      "We'll remind you to place the order when the deadline arrives.";
  }

  function setPayment(type) {
    _paymentType = type;
    document.getElementById('payIndividualBtn').classList.toggle('active', type === 'individual');
    document.getElementById('payOrgBtn').classList.toggle('active', type === 'organiser');
    document.getElementById('orgLimitField').style.display = type === 'organiser' ? 'block' : 'none';
    document.getElementById('payHint').textContent = type === 'organiser' ?
      "You will be charged for the entire group order." :
      "Each person will be charged separately when the order is placed.";
  }

  async function createGroupOrder() {
    const title = document.getElementById('c_title')?.value?.trim();
    const dateVal = document.getElementById('c_date')?.value;
    const timeVal = document.getElementById('c_time')?.value;
    const limit = document.getElementById('c_limit')?.value;
    const maxM = document.getElementById('c_max')?.value;
    const deadlineAt = _hasDeadline ? `${dateVal} ${timeVal}:00` : null;

    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'create',
        title,
        has_deadline: _hasDeadline,
        deadline_at: deadlineAt,
        reminder_type: _reminderType,
        payment_type: _paymentType,
        organiser_limit: limit || null,
        max_members: maxM
      })
    });
    const data = await res.json();
    if (data.success) {
      showToast(data.message, 'success');
      setTimeout(() => window.location.href = data.redirect, 800);
    } else {
      showToast(data.message || 'Error creating order.', 'error');
      if (data.redirect) window.location.href = data.redirect;
    }
  }

  async function joinByCode() {
    const code = document.getElementById('joinCode')?.value?.trim();
    if (!code) {
      showToast('Please enter an invite code.', 'error');
      return;
    }
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'join',
        code
      })
    });
    const data = await res.json();
    if (data.success) {
      showToast(data.message, 'success');
      setTimeout(() => window.location.href = data.redirect, 800);
    } else showToast(data.message || 'Could not join.', 'error');
  }

  // ── Within order ──────────────────────────────────────────────
  async function addItem(productId, name, el) {
    if (!GO_ID) return;
    el.style.opacity = '.5';
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'add_item',
        group_order_id: GO_ID,
        product_id: productId,
        quantity: 1
      })
    });
    const data = await res.json();
    el.style.opacity = '1';
    if (data.success) {
      showToast(data.message, 'success');
      setTimeout(() => location.reload(), 800);
    } else showToast(data.message || 'Could not add item.', 'error');
  }

  async function removeItem(itemId) {
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'remove_item',
        item_id: itemId
      })
    });
    const data = await res.json();
    if (data.success) {
      document.getElementById('item-' + itemId)?.remove();
      showToast('Removed', 'info');
    }
  }

  async function placeGroupOrder() {
    if (!confirm('Place the group order? All items will be moved to your cart.')) return;
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'place',
        group_order_id: GO_ID
      })
    });
    const data = await res.json();
    if (data.success) {
      showToast(data.message, 'success');
      updateCartBadge(data.cart_count);
      setTimeout(() => window.location.href = data.redirect, 1000);
    } else showToast(data.message || 'Error placing order.', 'error');
  }

  async function cancelOrder() {
    if (!confirm('Cancel this group order? This cannot be undone.')) return;
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'cancel',
        group_order_id: GO_ID
      })
    });
    const data = await res.json();
    if (data.success) {
      showToast(data.message, 'info');
      setTimeout(() => window.location.href = data.redirect, 1000);
    }
  }

  async function saveTitle(val) {
    if (!val.trim()) return;
    await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'update',
        group_order_id: GO_ID,
        title: val,
        has_deadline: document.getElementById('hasDeadlineEdit')?.classList.contains('active'),
        payment_type: document.getElementById('payOrgEdit')?.classList.contains('active') ? 'organiser' : 'individual'
      })
    });
  }

  // ── Settings (edit mode) ──────────────────────────────────────
  let _editDeadline = <?= $go && $go['has_deadline'] ? 'true' : 'false' ?>,
    _editReminder = '<?= $go ? $go['reminder_type'] : 'remind' ?>',
    _editPayment = '<?= $go ? $go['payment_type'] : 'individual' ?>';

  function setDeadlineEdit(val) {
    _editDeadline = val;
    document.getElementById('noDeadlineEdit').classList.toggle('active', !val);
    document.getElementById('hasDeadlineEdit').classList.toggle('active', val);
    document.getElementById('deadlineEditFields').style.display = val ? 'flex' : 'none';
  }

  function setReminderEdit(type) {
    _editReminder = type;
    document.getElementById('remindEdit').classList.toggle('active', type === 'remind');
    document.getElementById('autoEdit').classList.toggle('active', type === 'auto');
  }

  function setPaymentEdit(type) {
    _editPayment = type;
    document.getElementById('payIndEdit').classList.toggle('active', type === 'individual');
    document.getElementById('payOrgEdit').classList.toggle('active', type === 'organiser');
    document.getElementById('orgLimitEdit').style.display = type === 'organiser' ? 'block' : 'none';
  }
  async function saveSettings() {
    const dateVal = document.getElementById('e_date')?.value;
    const timeVal = document.getElementById('e_time')?.value;
    const limit = document.getElementById('e_limit')?.value;
    const title = document.getElementById('editTitle')?.value?.trim() || '<?= e($go['title'] ?? '') ?>';
    const deadlineAt = _editDeadline ? `${dateVal} ${timeVal}:00` : null;
    const res = await fetch(GO_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        action: 'update',
        group_order_id: GO_ID,
        title,
        has_deadline: _editDeadline,
        deadline_at: deadlineAt,
        reminder_type: _editReminder,
        payment_type: _editPayment,
        organiser_limit: limit || null
      })
    });
    const data = await res.json();
    showToast(data.message || (data.success ? 'Saved!' : 'Error'), data.success ? 'success' : 'error');
  }

  // ── Invite ────────────────────────────────────────────────────
  function copyInvite() {
    const url = INVITE_URL || document.getElementById('inviteUrl')?.textContent?.trim();
    if (!url) return;
    navigator.clipboard.writeText(url).then(() => {
      showToast('✅ Invite link copied!', 'success');
      ['copyBtn', 'copyBtn2'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
          el.textContent = '✅ Copied!';
          setTimeout(() => el.textContent = id === 'copyBtn' ? '🔗 Copy Invite Link' : '📋 Copy Link', 2000);
        }
      });
    });
  }

  // ── Product search ────────────────────────────────────────────
  function filterProducts(q) {
    q = q.toLowerCase();
    document.querySelectorAll('.prod-pick').forEach(el => {
      el.style.display = el.dataset.name.includes(q) ? '' : 'none';
    });
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>