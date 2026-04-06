<?php
// pages/admin-verify.php — Admin verification queue
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
requireRole('admin');

$db     = getDB();
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Handle admin actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // Approve / Reject seller
    if (in_array($action, ['approve_seller','reject_seller','suspend_seller'])) {
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $notes        = trim($_POST['admin_notes']   ?? '');
        $reason       = trim($_POST['reject_reason'] ?? '');

        $newStatus = match($action) {
            'approve_seller'  => 'approved',
            'reject_seller'   => 'rejected',
            'suspend_seller'  => 'suspended',
        };

        $db->prepare("
            UPDATE seller_verifications SET
                status=?, reviewed_by=?, reviewed_at=NOW(),
                admin_notes=?, rejection_reason=?
            WHERE user_id=?
        ")->execute([$newStatus, $_SESSION['user_id'], $notes ?: null, $reason ?: null, $targetUserId]);

        if ($action === 'approve_seller') {
            $db->prepare("UPDATE users SET is_verified_seller=1, verified_at=NOW(), verification_badge='verified_seller' WHERE id=?")
               ->execute([$targetUserId]);
        } else {
            $db->prepare("UPDATE users SET is_verified_seller=0, verification_badge=NULL WHERE id=?")->execute([$targetUserId]);
        }

        flashSuccess('Seller ' . str_replace('_seller', '', $action) . 'd successfully.');
    }

    // Override product proof
    if (in_array($action, ['approve_proof','reject_proof'])) {
        $proofId = (int)($_POST['proof_id'] ?? 0);
        $notes   = trim($_POST['admin_notes'] ?? '');
        $override = $action === 'approve_proof' ? 'approved' : 'rejected';

        $db->prepare("
            UPDATE product_proofs SET
                admin_override=?, admin_notes=?, admin_reviewed_by=?
            WHERE id=?
        ")->execute([$override, $notes ?: null, $_SESSION['user_id'], $proofId]);

        // Update product proof_status
        $newProductStatus = $override === 'approved' ? 'verified' : 'suspicious';
        $db->prepare("
            UPDATE products SET proof_status=?
            WHERE proof_id=?
        ")->execute([$newProductStatus, $proofId]);

        flashSuccess('Product proof ' . $override . '.');
    }

    redirect('pages/admin-verify.php');
}

// ── Fetch pending seller applications ─────────────────────────
$pendingSellers = $db->query("
    SELECT sv.*, u.name, u.email, u.phone, u.created_at AS user_since,
           u.is_verified_seller
    FROM seller_verifications sv
    JOIN users u ON sv.user_id = u.id
    ORDER BY FIELD(sv.status,'pending','rejected','approved','suspended'), sv.submitted_at DESC
")->fetchAll();

// ── Fetch product proofs needing review ───────────────────────
$productProofs = $db->query("
    SELECT pp.*, p.name AS product_name, p.price, p.images_json,
           u.name AS seller_name, u.is_verified_seller
    FROM product_proofs pp
    JOIN products p ON pp.product_id = p.id
    JOIN users u ON pp.seller_id = u.id
    ORDER BY FIELD(pp.ai_status,'suspicious','unverifiable','pending','verified'), pp.submitted_at DESC
")->fetchAll();

$pageTitle = 'Admin — Verification Queue';
require_once __DIR__ . '/../includes/header.php';

$verifyDir = url('assets/images/verification/');
?>

<div class="container" style="padding-top:2rem; padding-bottom:4rem;">

  <div class="dash-header" style="margin-bottom:2rem;">
    <div>
      <h1 style="font-size:1.5rem; font-weight:800; color:var(--primary);">🔐 Verification Queue</h1>
      <p style="color:var(--text-muted);">
        <?= count(array_filter($pendingSellers, fn($s) => $s['status']==='pending')) ?> seller applications ·
        <?= count(array_filter($productProofs, fn($p) => $p['admin_override']==='none' && in_array($p['ai_status'],['suspicious','unverifiable']))) ?> product proofs needing review
      </p>
    </div>
    <a href="<?= url('pages/dashboard.php') ?>" class="btn btn--outline-dark">← Dashboard</a>
  </div>

  <!-- ── TABS ── -->
  <div style="display:flex; gap:.5rem; margin-bottom:2rem; border-bottom:1px solid var(--border); padding-bottom:0;">
    <button class="admin-tab-btn active" onclick="adminTab('sellers',this)">
      🏅 Seller Applications
      <?php $pendingCount = count(array_filter($pendingSellers, fn($s)=>$s['status']==='pending')); ?>
      <?php if ($pendingCount): ?><span class="badge" style="position:static; background:var(--danger); margin-left:.35rem;"><?= $pendingCount ?></span><?php endif; ?>
    </button>
    <button class="admin-tab-btn" onclick="adminTab('proofs',this)">
      📄 Product Proofs
      <?php $reviewCount = count(array_filter($productProofs, fn($p)=>$p['admin_override']==='none' && in_array($p['ai_status'],['suspicious','unverifiable']))); ?>
      <?php if ($reviewCount): ?><span class="badge" style="position:static; background:var(--warning); color:#fff; margin-left:.35rem;"><?= $reviewCount ?></span><?php endif; ?>
    </button>
  </div>

  <!-- ══ SELLER APPLICATIONS ══ -->
  <div id="admin-sellers" class="admin-tab">
    <?php if (empty($pendingSellers)): ?>
      <div class="empty-state"><div style="font-size:2rem;">🎉</div><h3>No applications yet</h3></div>
    <?php else: ?>
      <div style="display:flex; flex-direction:column; gap:1.25rem;">
        <?php foreach ($pendingSellers as $sv):
          $statusColors = ['pending'=>['#FFF8E1','#F57F17'],'approved'=>['#E8F5E9','#2E7D32'],'rejected'=>['#FFEBEE','#C62828'],'suspended'=>['#F3E5F5','#7B1FA2']];
          [$sbg,$scol] = $statusColors[$sv['status']] ?? ['#F5F5F5','#616161'];
        ?>
          <div class="card" style="padding:1.5rem;">
            <!-- Header -->
            <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; margin-bottom:1.25rem; flex-wrap:wrap;">
              <div style="display:flex; align-items:center; gap:.85rem;">
                <div style="width:48px;height:48px;background:var(--primary);color:#fff;border-radius:99px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;font-weight:800;flex-shrink:0;">
                  <?= mb_strtoupper(mb_substr($sv['name'], 0, 1)) ?>
                </div>
                <div>
                  <strong style="font-size:1rem; color:var(--primary);"><?= e($sv['name']) ?></strong>
                  <p style="font-size:.8rem; color:var(--text-muted); margin:.1rem 0 0;"><?= e($sv['email']) ?> · <?= e($sv['phone'] ?? '—') ?></p>
                  <p style="font-size:.78rem; color:var(--text-muted);">Member since <?= date('M Y', strtotime($sv['user_since'])) ?></p>
                </div>
              </div>
              <span style="background:<?= $sbg ?>;color:<?= $scol ?>;padding:.35rem 1rem;border-radius:99px;font-size:.8rem;font-weight:700;">
                <?= ucfirst($sv['status']) ?>
              </span>
            </div>

            <!-- Details grid -->
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.85rem;margin-bottom:1.25rem;background:var(--bg);border-radius:var(--radius);padding:1rem;">
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">Business</span><strong style="font-size:.875rem;"><?= e($sv['business_name']) ?></strong></div>
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">Type</span><strong style="font-size:.875rem;"><?= ucfirst(str_replace('_',' ',$sv['business_type'])) ?></strong></div>
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">National ID #</span><strong style="font-size:.875rem;"><?= e($sv['national_id_number']) ?></strong></div>
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">Location</span><strong style="font-size:.875rem;"><?= e($sv['business_location']) ?></strong></div>
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">M-Pesa</span><strong style="font-size:.875rem;"><?= e($sv['mpesa_number'] ?? '—') ?></strong></div>
              <div><span style="font-size:.72rem;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:.04em;">Website</span>
                <?php if ($sv['website_url']): ?>
                  <a href="<?= e($sv['website_url']) ?>" target="_blank" style="font-size:.875rem;color:var(--accent);">View ↗</a>
                <?php else: ?><strong style="font-size:.875rem;">—</strong><?php endif; ?>
              </div>
            </div>

            <!-- Document previews -->
            <div style="display:flex;gap:.85rem;margin-bottom:1.25rem;flex-wrap:wrap;">
              <?php foreach ([
                'doc_national_id'     => '🪪 National ID',
                'doc_business_permit' => '📋 Business Permit',
                'doc_selfie'          => '🤳 Selfie with ID',
              ] as $field => $label): ?>
                <div style="flex:1;min-width:160px;">
                  <p style="font-size:.75rem;font-weight:600;color:var(--text-muted);margin-bottom:.35rem;"><?= $label ?></p>
                  <?php if (!empty($sv[$field])): ?>
                    <?php $ext = strtolower(pathinfo($sv[$field], PATHINFO_EXTENSION)); ?>
                    <?php if ($ext === 'pdf'): ?>
                      <a href="<?= $verifyDir . e($sv[$field]) ?>" target="_blank"
                         style="display:block;padding:.85rem;background:#E3F2FD;border-radius:var(--radius);text-align:center;font-size:.82rem;color:#1565C0;">
                        📄 View PDF
                      </a>
                    <?php else: ?>
                      <a href="<?= $verifyDir . e($sv[$field]) ?>" target="_blank">
                        <img src="<?= $verifyDir . e($sv[$field]) ?>"
                             style="width:100%;height:100px;object-fit:cover;border-radius:var(--radius);border:1px solid var(--border);">
                      </a>
                    <?php endif; ?>
                  <?php else: ?>
                    <div style="height:100px;background:#F5F5F5;border-radius:var(--radius);display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:.8rem;">Not submitted</div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>

            <?php if ($sv['rejection_reason']): ?>
              <div style="background:#FFEBEE;border-radius:var(--radius);padding:.75rem 1rem;margin-bottom:1rem;font-size:.82rem;color:#C62828;">
                <strong>Rejection reason:</strong> <?= e($sv['rejection_reason']) ?>
              </div>
            <?php endif; ?>

            <!-- Action form -->
            <?php if ($sv['status'] !== 'approved'): ?>
              <form method="POST" style="display:flex;flex-direction:column;gap:.75rem;">
                <?= csrfField() ?>
                <input type="hidden" name="user_id" value="<?= $sv['user_id'] ?>">
                <textarea name="reject_reason" class="form-textarea" rows="2"
                          placeholder="Rejection reason (required if rejecting) or notes…"
                          style="font-size:.82rem;"></textarea>
                <input type="hidden" name="admin_notes" value="">
                <div style="display:flex;gap:.65rem;flex-wrap:wrap;">
                  <button name="action" value="approve_seller" class="btn btn--primary" style="background:#2E7D32;border-color:#2E7D32;">
                    ✅ Approve & Verify Seller
                  </button>
                  <button name="action" value="reject_seller" class="btn btn--danger">
                    ❌ Reject Application
                  </button>
                  <?php if ($sv['status'] === 'approved'): ?>
                    <button name="action" value="suspend_seller" class="btn btn--outline-dark">⚠️ Suspend</button>
                  <?php endif; ?>
                </div>
              </form>
            <?php else: ?>
              <form method="POST" style="display:inline;">
                <?= csrfField() ?>
                <input type="hidden" name="user_id"  value="<?= $sv['user_id'] ?>">
                <input type="hidden" name="admin_notes" value="">
                <button name="action" value="suspend_seller" class="btn btn--outline-dark btn--sm">⚠️ Suspend Seller</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ══ PRODUCT PROOFS ══ -->
  <div id="admin-proofs" class="admin-tab" style="display:none;">
    <?php if (empty($productProofs)): ?>
      <div class="empty-state"><div style="font-size:2rem;">📄</div><h3>No product proofs submitted yet</h3></div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:1.25rem;">
        <?php foreach ($productProofs as $pp):
          $aiCfg = ['pending'=>['#F5F5F5','#616161','⏳'],'verified'=>['#E8F5E9','#2E7D32','✅'],'suspicious'=>['#FFEBEE','#C62828','🚨'],'unverifiable'=>['#FFF8E1','#E65100','🔍'],'processing'=>['#E3F2FD','#1565C0','🔄']];
          [$pbg,$pcol,$picon] = $aiCfg[$pp['ai_status']] ?? ['#F5F5F5','#616161','⏳'];
          $overrideCfg = ['none'=>null,'approved'=>['#E8F5E9','#2E7D32','✅ Admin Approved'],'rejected'=>['#FFEBEE','#C62828','❌ Admin Rejected']];
          $overrideDisplay = $overrideCfg[$pp['admin_override']] ?? null;
        ?>
          <div class="card" style="padding:1.5rem;">
            <div style="display:flex;align-items:flex-start;gap:1rem;margin-bottom:1.25rem;flex-wrap:wrap;">
              <!-- Product thumbnail -->
              <?php $imgs = json_decode($pp['images_json'] ?? '[]', true); ?>
              <img src="<?= !empty($imgs[0]) ? e(url('assets/images/uploads/' . $imgs[0])) : e(url('assets/images/placeholder.php')) ?>"
                   style="width:64px;height:64px;object-fit:cover;border-radius:var(--radius);border:1px solid var(--border);flex-shrink:0;">
              <div style="flex:1;">
                <strong style="color:var(--primary);"><?= e($pp['product_name']) ?></strong>
                <p style="font-size:.8rem;color:var(--text-muted);margin:.2rem 0;">
                  Seller: <?= e($pp['seller_name']) ?>
                  <?php if ($pp['is_verified_seller']): ?><span style="color:#2E7D32;font-size:.72rem;margin-left:.4rem;">✅ Verified Seller</span><?php endif; ?>
                  · <?= formatPrice((float)$pp['price']) ?>
                </p>
                <p style="font-size:.78rem;color:var(--text-muted);">
                  Proof type: <?= ucfirst(str_replace('_',' ',$pp['proof_type'])) ?>
                  · Submitted: <?= date('M j, Y', strtotime($pp['submitted_at'])) ?>
                </p>
              </div>
              <div style="display:flex;flex-direction:column;align-items:flex-end;gap:.4rem;">
                <span style="background:<?= $pbg ?>;color:<?= $pcol ?>;padding:.3rem .85rem;border-radius:99px;font-size:.78rem;font-weight:700;">
                  <?= $picon ?> AI: <?= ucfirst($pp['ai_status']) ?> (<?= $pp['ai_confidence'] ?>%)
                </span>
                <?php if ($overrideDisplay): ?>
                  <span style="background:<?= $overrideDisplay[0] ?>;color:<?= $overrideDisplay[1] ?>;padding:.3rem .85rem;border-radius:99px;font-size:.78rem;font-weight:700;">
                    <?= $overrideDisplay[2] ?>
                  </span>
                <?php endif; ?>
              </div>
            </div>

            <!-- AI verdict -->
            <?php if ($pp['ai_verdict_summary']): ?>
              <div style="background:<?= $pbg ?>;border-radius:var(--radius);padding:.85rem 1rem;margin-bottom:1rem;font-size:.82rem;color:<?= $pcol ?>;">
                <strong>🤖 AI Verdict:</strong> <?= e($pp['ai_verdict_summary']) ?>
                <?php $flags = json_decode($pp['ai_flags'] ?? '[]', true); ?>
                <?php if (!empty($flags)): ?>
                  <ul style="margin:.4rem 0 0;padding-left:1.25rem;">
                    <?php foreach ($flags as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Proof document -->
            <div style="margin-bottom:1.25rem;">
              <p style="font-size:.75rem;font-weight:600;color:var(--text-muted);margin-bottom:.5rem;text-transform:uppercase;letter-spacing:.04em;">Submitted Document</p>
              <?php $ext = strtolower(pathinfo($pp['doc_filename'], PATHINFO_EXTENSION)); ?>
              <?php if ($ext === 'pdf'): ?>
                <a href="<?= $verifyDir . e($pp['doc_filename']) ?>" target="_blank" class="btn btn--outline-dark btn--sm">📄 Open PDF</a>
              <?php else: ?>
                <a href="<?= $verifyDir . e($pp['doc_filename']) ?>" target="_blank">
                  <img src="<?= $verifyDir . e($pp['doc_filename']) ?>"
                       style="max-height:160px;border-radius:var(--radius);border:1px solid var(--border);">
                </a>
              <?php endif; ?>
              <?php if ($pp['doc_description']): ?>
                <p style="font-size:.8rem;color:var(--text-muted);margin-top:.5rem;font-style:italic;">"<?= e($pp['doc_description']) ?>"</p>
              <?php endif; ?>
            </div>

            <!-- Admin override form -->
            <form method="POST" style="display:flex;flex-direction:column;gap:.65rem;">
              <?= csrfField() ?>
              <input type="hidden" name="proof_id" value="<?= $pp['id'] ?>">
              <textarea name="admin_notes" class="form-textarea" rows="2"
                        placeholder="Admin notes (optional)…" style="font-size:.82rem;"><?= e($pp['admin_notes'] ?? '') ?></textarea>
              <div style="display:flex;gap:.65rem;flex-wrap:wrap;">
                <button name="action" value="approve_proof" class="btn btn--primary" style="background:#2E7D32;border-color:#2E7D32;">
                  ✅ Approve — Mark as Verified
                </button>
                <button name="action" value="reject_proof"  class="btn btn--danger">
                  ❌ Reject — Mark as Suspicious
                </button>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<style>
.admin-tab-btn {
  padding:.7rem 1.25rem; border-radius:var(--radius) var(--radius) 0 0;
  font-size:.875rem; font-weight:600; color:var(--text-muted);
  border:1px solid transparent; border-bottom:none; cursor:pointer;
  transition:color .2s; background:none; position:relative; bottom:-1px;
}
.admin-tab-btn.active { color:var(--primary); border-color:var(--border); background:#fff; }
.admin-tab { animation:fadeIn .2s ease; }
</style>

<script>
function adminTab(name, btn) {
  document.querySelectorAll('.admin-tab').forEach(t => t.style.display = 'none');
  document.querySelectorAll('.admin-tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('admin-' + name).style.display = 'block';
  btn.classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
