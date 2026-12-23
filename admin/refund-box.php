<?php
/** Giving money back on a delivered order: one form, used on the Orders page and on a customer's page. */
if (!defined('BASEPATH')) exit;

/**
 * @param array $o     the order row
 * @param array $given refunds already made on it (fs_order_refunds)
 * @param bool  $may   may this person give money back? Others only see what was already given.
 */
function adminRefundBox(array $o, array $given, bool $may): void {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $refunded = 0.0; foreach ($given as $x) $refunded += (float)$x['amount'];
    $left = round((float)$o['total'] - $refunded, 2);
    if (!$may && !$given) return;
    ?>
      <details class="cd-refund">
        <summary>Refund<?= $refunded > 0 ? ' (&#8377;' . $h(fs_money($refunded)) . ' given back)' : '' ?></summary>
        <?php if ($given): ?><ul class="cd-refund-list"><?php foreach ($given as $x): ?>
          <li><a href="../credit-note.php?id=<?= $h($x['credit_no']) ?>" download><?= $h($x['credit_no']) ?></a> &middot; &#8377;<?= $h(fs_money($x['amount'])) ?> by <?= $h(strtolower(FS_REFUND_METHODS[$x['method']] ?? $x['method'])) ?> &middot; <?= $h($x['reason']) ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
        <?php if ($may && $left > 0): ?>
        <div class="cd-refund-form" data-order="<?= $h($o['order_id']) ?>">
          <label>Amount (up to &#8377;<?= $h(fs_money($left)) ?>)<input type="number" inputmode="decimal" min="1" max="<?= $h($left) ?>" step="0.01" data-f="amount" value="<?= $h($left) ?>"></label>
          <label>Why<select data-f="reason"><?php foreach (FS_REFUND_REASONS as $rs): ?><option><?= $h($rs) ?></option><?php endforeach; ?></select></label>
          <label>Given back by<select data-f="method"><?php foreach (FS_REFUND_METHODS as $k => $lbl): ?><option value="<?= $h($k) ?>"><?= $h($lbl) ?></option><?php endforeach; ?></select></label>
          <label>UPI reference (optional)<input type="text" maxlength="60" data-f="ref" autocomplete="off"></label>
          <button type="button" class="btn-green" data-refund-go>Give refund and make credit note</button>
          <div class="msg" role="status"></div>
        </div>
        <?php elseif ($left <= 0): ?><div class="cd-o-meta">Fully refunded.</div><?php endif; ?>
      </details>
    <?php
}

/** Put once near the end of a page that shows refund forms. */
function adminRefundScript(): void {
    ?>
<script>
document.querySelectorAll('[data-refund-go]').forEach(function (btn) {
  btn.addEventListener('click', async function () {
    var box = btn.closest('.cd-refund-form'), msg = box.querySelector('.msg'), f = function (k) { return box.querySelector('[data-f="' + k + '"]').value; };
    var amount = parseFloat(f('amount'));
    if (!(amount > 0)) { msg.style.color = 'var(--fs-danger)'; msg.textContent = 'Enter the amount.'; return; }
    var yes = await adminConfirm({ title: 'Give back \u20B9' + amount.toFixed(2) + '?', text: 'Order ' + box.dataset.order + '. This makes a credit note and cannot be undone.', ok: 'Give refund', danger: true });
    if (!yes) return;
    btn.disabled = true; msg.style.color = 'var(--fs-ink-2)'; msg.textContent = 'Saving...';
    try {
      var r = await fetch('../api/admin-orders.php?action=refund', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: box.dataset.order, amount: amount, reason: f('reason'), method: f('method'), ref: f('ref') }) });
      var d = await r.json();
      if (d.success) { msg.style.color = 'var(--fs-leaf)'; msg.textContent = 'Done. Credit note ' + d.credit_no + '.'; setTimeout(function () { location.reload(); }, 900); }
      else { msg.style.color = 'var(--fs-danger)'; msg.textContent = d.message || 'Could not save.'; btn.disabled = false; }
    } catch (e) { msg.style.color = 'var(--fs-danger)'; msg.textContent = 'Network problem. Try again.'; btn.disabled = false; }
  });
});
</script>
    <?php
}
