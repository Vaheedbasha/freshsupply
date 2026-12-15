<?php
/**
 * FreshSupply — Order Success (MD3 Redesign)
 * Confirmation screen shown after placing an order.
 * Expects ?order_id=XXX&total=XXX&payment=XXX in URL.
 * 
 * Features:
 * - Inline order details (no redirect to track order needed)
 * - Itemized list of all ordered vegetables
 * - Copy Order ID to clipboard
 * - Dynamic payment method detection
 * - Status tracker showing current position
 * - Auto-redirect countdown for logged-in users with cancel
 * - Mobile-first responsive design
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$orderId = trim($_GET['order_id'] ?? '');
$total   = trim($_GET['total'] ?? '0');
$payment = trim($_GET['payment'] ?? '');
$from    = trim($_GET['from'] ?? '');

// Detect payment method
$paymentLabel = $payment === 'razorpay' ? 'Paid via Razorpay' : 'Cash on Delivery';
$paymentIcon  = $payment === 'razorpay' ? '' : '';

// Check user login
$isLoggedIn = false;
$userName   = '';
try {
    $isLoggedIn = isPublicLoggedIn();
    if ($isLoggedIn) {
        $u = currentPublicUser();
        $userName = $u['name'] ?? '';
    }
} catch (Exception $e) {}

// Fetch order details from DB if orderId is provided
$orderDetails = null;
if ($orderId) {
    try {
        require_once BASEPATH . '/includes/db.php';
        $stmt = db()->prepare("SELECT * FROM orders WHERE order_id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        $orderData = $stmt->fetch();
        if ($orderData) {
            $orderDetails = $orderData;
            // Parse items
            $items = json_decode($orderData['items'], true) ?: [];
            // Calculate delivery date
            $deliveryDate = date('l, d M Y', strtotime($orderData['delivery_date']));
            // Get delivery address
            $address = $orderData['delivery_address'] ?? '';
        }
    } catch (Exception $e) {}
}

$pageTitle = "Order Placed";
ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1" style="min-height:calc(100vh - var(--header-height));min-height:calc(100dvh - var(--header-height));background:var(--md-surface-dim,var(--fs-surface-2));padding-bottom:80px;">
  <div style="max-width:520px;margin:0 auto;padding:24px 16px;">

    <!-- Success Hero -->
    <div style="text-align:center;padding:32px 0 8px;">
      <!-- Animated checkmark -->
      <div style="width:72px;height:72px;margin:0 auto 16px;background:linear-gradient(135deg,var(--fs-leaf),#3D6B47);border-radius:50%;display:flex;align-items:center;justify-content:center;animation:successPop 0.6s cubic-bezier(0.34,1.56,0.64,1);">
        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20 6L9 17l-5-5"/>
        </svg>
      </div>
      <?php if ($from === 'cod'): ?>
      <h1 style="font-size:22px;font-weight:700;margin:0 0 6px;color:var(--fs-ink);animation:fadeUp 0.4s ease 0.15s both;">Order placed</h1>
      <p style="font-size:14px;color:var(--fs-ink-2);margin:0;animation:fadeUp 0.4s ease 0.2s both;">Your order has been sent to the supplier.</p>
      <?php else: ?>
      <h1 style="font-size:22px;font-weight:700;margin:0 0 6px;color:var(--fs-ink);animation:fadeUp 0.4s ease 0.15s both;">Payment successful</h1>
      <p style="font-size:14px;color:var(--fs-ink-2);margin:0;animation:fadeUp 0.4s ease 0.2s both;">Your order has been confirmed and paid.</p>
      <?php endif; ?>
    </div>

    <!-- Order ID Highlight -->
    <div style="background:var(--md-primary-container,var(--fs-leaf-tint));border-radius:14px;padding:16px;margin-bottom:16px;text-align:center;animation:fadeUp 0.4s ease 0.25s both;border:1px solid rgba(46,125,50,0.15);">
      <div style="font-size:12px;color:var(--fs-ink-2);font-weight:500;margin-bottom:6px;text-transform:uppercase;letter-spacing:0.3px;">Order ID</div>
      <div style="display:flex;align-items:center;justify-content:center;gap:8px;">
        <span id="orderIdDisplay" style="font-size:20px;font-weight:700;color:var(--fs-leaf);font-family:monospace;letter-spacing:0.5px;"><?= htmlspecialchars($orderId) ?></span>
        <button onclick="copyOrderId(event)" style="background:var(--fs-surface);border:1.5px solid var(--fs-line);border-radius:8px;padding:6px 12px;font-size:12px;font-weight:600;cursor:pointer;color:var(--fs-ink-2);transition:0.15s;display:inline-flex;align-items:center;gap:4px;font-family:inherit;" onmouseover="this.style.borderColor='var(--fs-leaf)';this.style.color='var(--fs-leaf)'" onmouseout="this.style.borderColor='var(--fs-line)';this.style.color='var(--fs-ink-2)'">
          Copy
        </button>
      </div>
      <div style="font-size:12px;color:var(--fs-ink-3);margin-top:6px;">Save this ID to track your delivery</div>
    </div>

    <!-- Summary Card -->
    <?php if ($orderDetails): ?>
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:12px;animation:fadeUp 0.4s ease 0.3s both;">
      <h2 style="font-size:15px;font-weight:700;margin:0 0 14px;color:var(--fs-ink);display:flex;align-items:center;gap:6px;">Order Summary</h2>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
          <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;margin-bottom:4px;">Payment</div>
          <div style="font-size:14px;font-weight:600;color:var(--fs-ink);"><?= $paymentLabel ?></div>
        </div>
        <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
          <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;margin-bottom:4px;">Total</div>
          <div style="font-size:18px;font-weight:700;color:var(--fs-leaf);">₹<?= number_format((float)$total, 0) ?></div>
        </div>
        <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;grid-column:1/-1;">
          <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;margin-bottom:4px;">Delivery Date</div>
          <div style="font-size:14px;font-weight:600;color:var(--fs-ink);"><?= htmlspecialchars($deliveryDate ?? date('l, d M Y', strtotime('+1 day'))) ?></div>
        </div>
      </div>
    </div>

    <!-- Ordered Items Card -->
    <?php if (!empty($items)): ?>
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:12px;animation:fadeUp 0.4s ease 0.35s both;">
      <h2 style="font-size:15px;font-weight:700;margin:0 0 14px;color:var(--fs-ink);display:flex;align-items:center;gap:6px;">Items Ordered <span style="font-size:12px;color:var(--fs-ink-3);font-weight:500;">(<?= count($items) ?>)</span></h2>
      <div style="display:flex;flex-direction:column;gap:0;">
        <?php foreach ($items as $item): 
          $name = htmlspecialchars($item['name'] ?? 'Unknown');
          $qty = (float)($item['qty'] ?? 0);
          $unit = htmlspecialchars($item['unit'] ?? 'Kg');
          $price = (float)($item['price'] ?? 0);
          $lineTotal = $qty * $price;
        ?>
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--fs-surface-2);">
          <div style="display:flex;align-items:center;gap:10px;">
            
            <div>
              <div style="font-size:14px;font-weight:600;color:var(--fs-ink);"><?= $name ?></div>
              <div style="font-size:12px;color:var(--fs-ink-2);"><?= $qty ?> <?= $unit ?> × ₹<?= number_format($price, $price == intval($price) ? 0 : 2) ?></div>
            </div>
          </div>
          <div style="font-size:15px;font-weight:700;color:var(--fs-leaf);">₹<?= number_format($lineTotal, $lineTotal == intval($lineTotal) ? 0 : 2) ?></div>
        </div>
        <?php endforeach; ?>
        <?php if ((float)$orderDetails['transport'] > 0): ?>
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--fs-surface-2);">
          <span style="font-size:13px;color:var(--fs-ink-2);">Delivery Fee</span>
          <span style="font-size:14px;font-weight:600;color:var(--fs-ink);">₹<?= number_format($orderDetails['transport'], 0) ?></span>
        </div>
        <?php endif; ?>
        <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0 0;border-top:2px solid var(--fs-leaf);margin-top:4px;">
          <span style="font-size:15px;font-weight:700;color:var(--fs-ink);">Total</span>
          <span style="font-size:20px;font-weight:700;color:var(--fs-leaf);">₹<?= number_format((float)$total, 0) ?></span>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Delivery Address Card -->
    <?php if (!empty($address)): ?>
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:12px;animation:fadeUp 0.4s ease 0.4s both;">
      <h2 style="font-size:15px;font-weight:700;margin:0 0 10px;color:var(--fs-ink);display:flex;align-items:center;gap:6px;">Delivery Address</h2>
      <p style="font-size:14px;color:#4B5563;line-height:1.6;margin:0;"><?= nl2br(htmlspecialchars($address)) ?></p>
    </div>
    <?php endif; ?>

    <!-- Status Tracker -->
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;animation:fadeUp 0.4s ease 0.45s both;">
      <h2 style="font-size:15px;font-weight:700;margin:0 0 16px;color:var(--fs-ink);display:flex;align-items:center;gap:6px;">Order Status</h2>
      <div style="display:flex;align-items:flex-start;gap:0;position:relative;">
        <?php 
        $steps = [
          'confirmed' => ['icon' => '', 'label' => 'Confirmed', 'color' => 'var(--fs-leaf)'],
          'processing' => ['icon' => '', 'label' => 'Processing', 'color' => 'var(--fs-leaf)'],
          'out_for_delivery' => ['icon' => '', 'label' => 'Out for Delivery', 'color' => '#9A4C06'],
          'delivered' => ['icon' => '', 'label' => 'Delivered', 'color' => 'var(--fs-ink-2)'],
        ];
        $currentStatus = $orderDetails['status'] ?? 'pending';
        $currentStepIndex = array_search($currentStatus, array_keys($steps));
        if ($currentStepIndex === false) $currentStepIndex = -1; // Not started (pending)
        if ($currentStatus === 'cancelled' || $currentStatus === 'failed') {
          $currentStepIndex = -2; // Show error state
        }
        $i = 0;
        foreach ($steps as $key => $step):
          $isComplete = $currentStepIndex >= $i;
          $isCurrent = $currentStepIndex === $i;
          $bg = $isComplete ? $step['color'] : 'var(--fs-line)';
          $textColor = $isComplete ? '#fff' : 'var(--fs-ink-3)';
        ?>
        <div style="flex:1;text-align:center;position:relative;">
          <!-- Connector line -->
          <?php if ($i < count($steps) - 1): ?>
          <div style="position:absolute;top:16px;left:50%;right:-50%;height:3px;background:<?= $currentStepIndex > $i ? $step['color'] : 'var(--fs-line)' ?>;z-index:0;"></div>
          <?php endif; ?>
          <!-- Step circle -->
          <div style="width:32px;height:32px;margin:0 auto 6px;background:<?= $bg ?>;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;color:<?= $textColor ?>;position:relative;z-index:1;transition:all 0.3s;">
            <?= $step['icon'] ?>
          </div>
          <div style="font-size:10px;font-weight:600;color:<?= $isComplete ? $step['color'] : 'var(--fs-ink-3)' ?>;transition:color 0.3s;line-height:1.2;"><?= $step['label'] ?></div>
        </div>
        <?php $i++; endforeach; ?>
      </div>
      <?php if ($currentStatus === 'cancelled'): ?>
      <div style="margin-top:14px;padding:10px 14px;background:#FBEAE7;border-radius:10px;color:#A5281B;font-size:13px;font-weight:600;text-align:center;">This order has been cancelled</div>
      <?php elseif ($currentStatus === 'failed'): ?>
      <div style="margin-top:14px;padding:10px 14px;background:#FBEAE7;border-radius:10px;color:#A5281B;font-size:13px;font-weight:500;text-align:center;">Order failed: <?= htmlspecialchars($orderDetails['failure_reason'] ?? 'Unknown reason') ?></div>
      <?php elseif ($currentStatus === 'pending'): ?>
      <div style="margin-top:14px;padding:10px 14px;background:#FBF1E4;border-radius:10px;color:#9A4C06;font-size:13px;font-weight:500;text-align:center;">Awaiting confirmation from supplier</div>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <!-- Minimal summary if no DB data -->
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;animation:fadeUp 0.4s ease 0.3s both;">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
          <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;margin-bottom:4px;">Payment</div>
          <div style="font-size:14px;font-weight:600;color:var(--fs-ink);"><?= $paymentLabel ?></div>
        </div>
        <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
          <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;margin-bottom:4px;">Total</div>
          <div style="font-size:18px;font-weight:700;color:var(--fs-leaf);">₹<?= number_format((float)$total, 0) ?></div>
        </div>
      </div>
    </div>

    <!-- Status placeholder -->
    <div style="background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;text-align:center;animation:fadeUp 0.4s ease 0.35s both;">
      <div style="font-size:14px;color:var(--fs-ink-2);">Your order is being processed</div>
      <p style="font-size:12px;color:var(--fs-ink-3);margin:6px 0 0;">Check back soon for status updates</p>
    </div>
    <?php endif; ?>

    <!-- CTA Buttons -->
    <div style="display:flex;flex-direction:column;gap:10px;animation:fadeUp 0.4s ease 0.5s both;">
      <a href="index.php" style="display:flex;align-items:center;justify-content:center;gap:8px;height:50px;background:linear-gradient(135deg,var(--fs-leaf),#3D6B47);color:#fff;border:none;border-radius:12px;font-family:'Poppins',sans-serif;font-size:15px;font-weight:600;text-decoration:none;cursor:pointer;transition:0.2s;">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
        Place New Order
      </a>
      <?php if ($isLoggedIn): ?>
      <a href="my-account.php" style="display:flex;align-items:center;justify-content:center;gap:8px;height:48px;background:#fff;color:#3A3A32;border:1.5px solid var(--fs-line);border-radius:12px;font-family:'Poppins',sans-serif;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer;transition:0.2s;">
        View My Orders
      </a>
      <?php endif; ?>
      <?php if ($orderId): ?>
      <button onclick="showInlineTrack()" style="display:flex;align-items:center;justify-content:center;gap:8px;height:48px;background:transparent;color:var(--fs-ink-2);border:1.5px solid var(--fs-line);border-radius:12px;font-family:'Poppins',sans-serif;font-size:14px;font-weight:600;cursor:pointer;transition:0.2s;">
        Track This Order
      </button>
      <?php endif; ?>
    </div>

    <!-- Inline Track Result (hidden initially) -->
    <div id="inlineTrackResult" style="display:none;margin-top:16px;background:#fff;border-radius:14px;padding:20px;animation:fadeUp 0.3s ease both;"></div>

    <!-- Auto-redirect for logged-in users -->
    <?php if ($isLoggedIn && $orderId): ?>
    <div id="autoRedirectBar" style="display:flex;align-items:center;justify-content:center;gap:10px;margin-top:20px;padding:14px;background:var(--md-primary-container,var(--fs-leaf-tint));border-radius:12px;animation:fadeUp 0.4s ease 0.6s both;border:1px solid rgba(46,125,50,0.1);">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--fs-leaf)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
      </svg>
      <span style="font-size:13px;color:#3A3A32;">Redirecting to your orders in</span>
      <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;background:var(--fs-leaf);color:#fff;border-radius:50%;font-size:12px;font-weight:700;animation:countPulse 1s ease infinite;" id="redirectCountdown">15</span>
      <span style="font-size:13px;color:#3A3A32;">s</span>
      <button onclick="cancelRedirect()" style="background:transparent;border:none;color:var(--fs-leaf);font-weight:600;font-size:13px;cursor:pointer;font-family:'Poppins',sans-serif;padding:4px 8px;text-decoration:underline;">Stay</button>
    </div>
    <?php endif; ?>

  </div>
</main>

<style>
@keyframes successPop {
  0% { transform: scale(0); opacity: 0; }
  60% { transform: scale(1.15); }
  100% { transform: scale(1); opacity: 1; }
}
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(16px); }
  to { opacity: 1; transform: translateY(0); }
}
@keyframes countPulse {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.1); }
}
</style>

<script>
// ── Copy Order ID ──
function copyOrderId(e) {
  const text = document.getElementById('orderIdDisplay').textContent;
  const btn = e.target.closest('button');
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text).then(() => {
    const orig = btn.innerHTML;
    btn.innerHTML = 'Copied';
    btn.style.color = 'var(--fs-leaf)';
    btn.style.borderColor = 'var(--fs-leaf)';
      setTimeout(() => { btn.innerHTML = orig; btn.style.color = 'var(--fs-ink-2)'; btn.style.borderColor = '#C4BBA6'; }, 2000);
    }).catch(() => {
      // Fallback
      const range = document.createRange();
      range.selectNode(document.getElementById('orderIdDisplay'));
      window.getSelection().removeAllRanges();
      window.getSelection().addRange(range);
    });
  } else {
    // Fallback for older browsers
    const range = document.createRange();
    range.selectNode(document.getElementById('orderIdDisplay'));
    window.getSelection().removeAllRanges();
    window.getSelection().addRange(range);
  }
}

// ── Inline Track Order ──
async function showInlineTrack() {
  const resultDiv = document.getElementById('inlineTrackResult');
  resultDiv.style.display = 'block';
  const escHtml = v => String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  resultDiv.innerHTML = '<div style="text-align:center;padding:10px;color:var(--fs-ink-2);">Loading order status...</div>';

  try {
    const res = await fetch('api/orders.php?action=track&order_id=<?= urlencode($orderId) ?>');
    const data = await res.json();
    if (data.success && data.order) {
      const o = data.order;
      const statusColors = {
        pending: { bg: '#FBF1E4', col: '#9A4C06', label: 'Pending' },
        confirmed: { bg: 'var(--fs-leaf-tint)', col: 'var(--fs-leaf)', label: 'Confirmed' },
        processing: { bg: 'var(--fs-leaf-tint)', col: 'var(--fs-leaf)', label: 'Processing' },
        out_for_delivery: { bg: '#FBF1E4', col: '#9A4C06', label: 'Out for Delivery' },
        delivered: { bg: 'var(--fs-surface-2)', col: 'var(--fs-ink-2)', label: 'Delivered' },
        cancelled: { bg: '#FBEAE7', col: '#A5281B', label: 'Cancelled' },
        failed: { bg: '#FBEAE7', col: '#A5281B', label: 'Failed' }
      };
      const sc = statusColors[o.status] || statusColors.pending;
      resultDiv.innerHTML = `
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
          <h3 style="font-size:15px;font-weight:700;margin:0;color:var(--fs-ink);">Track Order</h3>
          <span style="background:${sc.bg};color:${sc.col};padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600;">${sc.label}</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
            <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;">Customer</div>
            <div style="font-size:13px;font-weight:600;color:var(--fs-ink);margin-top:2px;">${escHtml(o.hotel_name || o.hotel_id) || 'Not given'}</div>
          </div>
          <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
            <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;">Phone</div>
            <div style="font-size:13px;font-weight:600;color:var(--fs-ink);margin-top:2px;">${escHtml(o.contact) || 'Not given'}</div>
          </div>
          <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;grid-column:1/-1;">
            <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;">Delivery Address</div>
            <div style="font-size:13px;font-weight:600;color:var(--fs-ink);margin-top:2px;">${escHtml(o.delivery_address) || 'Not provided'}</div>
          </div>
          <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
            <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;">Delivery</div>
            <div style="font-size:13px;font-weight:600;color:var(--fs-ink);margin-top:2px;">${escHtml(o.delivery_date) || 'Not given'}</div>
          </div>
          <div style="background:var(--fs-surface-2);border-radius:10px;padding:12px;">
            <div style="font-size:10px;font-weight:600;color:var(--fs-ink-3);text-transform:uppercase;letter-spacing:0.3px;">Total</div>
            <div style="font-size:16px;font-weight:700;color:var(--fs-leaf);margin-top:2px;">₹${Number(o.total||0).toLocaleString('en-IN')}</div>
          </div>
        </div>
      `;
    } else {
      resultDiv.innerHTML = '<div style="text-align:center;padding:14px;color:#A5281B;font-weight:500;">Could not look up order. Please try again.</div>';
    }
  } catch(e) {
    resultDiv.innerHTML = '<div style="text-align:center;padding:14px;color:#A5281B;font-weight:500;">Could not load tracking details.</div>';
  }
}

// ── Auto-redirect countdown ──
<?php if ($isLoggedIn && $orderId): ?>
(function() {
  let countdown = 15;
  const el = document.getElementById('redirectCountdown');
  const bar = document.getElementById('autoRedirectBar');
  let cancelled = false;

  window.cancelRedirect = function() {
    cancelled = true;
    if (bar) bar.style.display = 'none';
  };

  const timer = setInterval(function() {
    if (cancelled) { clearInterval(timer); return; }
    countdown--;
    if (el) el.textContent = countdown;
    if (countdown <= 0) {
      clearInterval(timer);
      window.location.href = 'my-account.php?new_order=<?= urlencode($orderId) ?>';
    }
  }, 1000);
})();
<?php endif; ?>
</script>

<?php
$pageBody = ob_get_clean();
include 'components/layout.php';
?>
