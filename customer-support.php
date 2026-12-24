<?php
/**
 * FreshSupply, Customer Support
 * Call, WhatsApp, and Feedback form (sends to email + Google Sheets)
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';
require_once BASEPATH . '/includes/order_events.php';

$pageTitle = "Customer Support";
$msg = '';
$msgType = '';
$old = ['fb_name' => '', 'fb_email' => '', 'fb_phone' => '', 'fb_subject' => '', 'fb_message' => ''];

// Handle feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_feedback'])) {
    $name = trim($_POST['fb_name'] ?? '');
    $email = trim($_POST['fb_email'] ?? '');
    $phone = trim($_POST['fb_phone'] ?? '');
    $subject = trim($_POST['fb_subject'] ?? '');
    $message = trim($_POST['fb_message'] ?? '');
    $old = ['fb_name' => $name, 'fb_email' => $email, 'fb_phone' => $phone, 'fb_subject' => $subject, 'fb_message' => $message];
    
    if (!$name || !$email || !$message) {
        $msg = 'Please fill in Name, Email, and Message.';
        $msgType = 'error';
    } else {
        try {
            // Save to database
            $stmt = db()->prepare("INSERT INTO feedback (name, email, phone, subject, message, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$name, $email, $phone, $subject, $message]);
            
            // Send email via SMTP
            try {
                require_once BASEPATH . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';
                require_once BASEPATH . '/vendor/phpmailer/phpmailer/src/SMTP.php';
                require_once BASEPATH . '/vendor/phpmailer/phpmailer/src/Exception.php';
                
                $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USER;
                $mail->Password = SMTP_PASS;
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = SMTP_PORT;
                $mail->setFrom(SMTP_FROM ?: SMTP_USER, APP_NAME);
                $mail->Timeout = 10;
                foreach (fs_order_notify_recipients() ?: [SMTP_USER] as $owner) $mail->addAddress($owner);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($email, $name);   // Reply goes to the customer
                $mail->Subject = "Feedback: " . ($subject ?: "General Inquiry");
                require_once BASEPATH . '/includes/mailer.php';
                $mail->isHTML(true);
                $mail->CharSet = 'UTF-8';
                $mail->Body = fs_email_html('New message from a customer', mb_substr($message, 0, 90), [
                    ['rows' => array_values(array_filter([
                        ['Name', $name], ['Email', $email, filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $email : ''],
                        $phone !== '' ? ['Phone', $phone, 'tel:' . preg_replace('/[^0-9+]/', '', $phone)] : null,
                        $subject !== '' ? ['Subject', $subject] : null,
                    ]))],
                    ['title' => 'Message', 'text' => $message],
                ], filter_var($email, FILTER_VALIDATE_EMAIL) ? ['Reply to ' . (explode(' ', trim($name))[0] ?: 'customer'), 'mailto:' . $email . '?subject=' . rawurlencode('Re: ' . ($subject ?: 'Your message to ' . APP_NAME))] : null,
                'Sent from the Customer support form. Replying to this email goes to the customer.');
                $mail->AltBody = "Name: $name\nEmail: $email\nPhone: $phone\nSubject: $subject\n\nMessage:\n$message";
                $mail->send();
            } catch (Exception $e) {
                // Email failed silently - feedback is still saved
            }
            
            // The sheet gets it on its own "Messages" tab, after the customer has their answer
            // a public form: one sender cannot make the staff's phones ring more than a few times
            $alert = fs_rate_limit('contact_alert', fs_client_ip(), 3, 900);
            fs_after_response(function () use ($name, $email, $phone, $subject, $message, $alert) {
                if ($alert) { require_once BASEPATH . '/includes/staff_push.php'; fs_push_staff_contact($name, $subject, $message); }
                fs_push_message(['name' => $name, 'email' => $email, 'phone' => $phone, 'subject' => $subject, 'message' => $message, 'source' => 'customer_support']);
            });
            
            $msg = 'Thank you. Your message has been received.';
            $msgType = 'success';
            $old = array_map(fn($v) => '', $old);   // sent: the form comes back empty
        } catch (Exception $e) {
            $msg = 'Could not submit feedback. Please try again or contact us directly.';
            $msgType = 'error';
        }
    }

    // The page sends the form in the background: answer with the result only, so nothing reloads
    if (fs_wants_json()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => $msgType === 'success', 'message' => $msg]);
        exit;
    }
}

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div class="info-page">
    <header class="info-head">
      <h1>Customer support</h1>
      <p>Call, message us on WhatsApp, or send a note below.</p>
    </header>

    <div class="contact-grid">
      <a class="contact-tile" href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>">
        <span class="contact-tile-title">Call</span>
        <span class="contact-tile-sub"><?= htmlspecialchars(SUPPLIER_PHONE) ?></span>
      </a>
      <a class="contact-tile" href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" target="_blank" rel="noopener">
        <span class="contact-tile-title">WhatsApp</span>
        <span class="contact-tile-sub">Chat with us</span>
      </a>
    </div>

    <section class="info-card">
      <h2>Send a message</h2>
      <p class="info-sub">Tell us what happened and include your Order ID if you have one.</p>

      <form method="POST" action="customer-support.php#supportResult" class="support-form">
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="fb_name">Name *</label>
            <input type="text" class="form-control" id="fb_name" name="fb_name" required maxlength="100" autocomplete="name" placeholder="Your full name" value="<?= htmlspecialchars($old['fb_name']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="fb_email">Email *</label>
            <input type="email" class="form-control" id="fb_email" name="fb_email" required maxlength="200" autocomplete="email" placeholder="your@email.com" value="<?= htmlspecialchars($old['fb_email']) ?>">
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="fb_phone">Phone (optional)</label>
            <input type="tel" class="form-control" id="fb_phone" name="fb_phone" maxlength="15" autocomplete="tel" inputmode="numeric" placeholder="10-digit mobile number" value="<?= htmlspecialchars($old['fb_phone']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="fb_subject">Topic</label>
            <select class="form-control" id="fb_subject" name="fb_subject">
              <option value="">Select a topic</option>
              <option value="Order Issue"<?= $old['fb_subject'] === 'Order Issue' ? ' selected' : '' ?>>Order issue</option>
              <option value="Delivery Problem"<?= $old['fb_subject'] === 'Delivery Problem' ? ' selected' : '' ?>>Delivery problem</option>
              <option value="Quality Concern"<?= $old['fb_subject'] === 'Quality Concern' ? ' selected' : '' ?>>Quality concern</option>
              <option value="Account Issue"<?= $old['fb_subject'] === 'Account Issue' ? ' selected' : '' ?>>Account issue</option>
              <option value="Suggestion"<?= $old['fb_subject'] === 'Suggestion' ? ' selected' : '' ?>>Suggestion</option>
              <option value="General Inquiry"<?= $old['fb_subject'] === 'General Inquiry' ? ' selected' : '' ?>>General question</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="fb_message">Message *</label>
          <textarea class="form-control" id="fb_message" name="fb_message" required rows="4" placeholder="What can we help with?"><?= htmlspecialchars($old['fb_message']) ?></textarea>
        </div>
        <button type="submit" name="submit_feedback" class="btn-fill btn-block"><span class="support-send">Send message</span><span class="support-sending" hidden>Sending&hellip;</span></button>
        <div class="support-result" id="supportResult" role="status" aria-live="polite" tabindex="-1">
          <?php if ($msg): ?><div class="info-notice <?= $msgType === 'success' ? 'is-ok' : 'is-error' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        </div>
      </form>
      <script>
      (function () {
        var form = document.querySelector('.support-form');
        if (!form || !window.fetch || !window.FormData) return;
        var box = document.getElementById('supportResult'), btn = form.querySelector('button[type="submit"]');
        var send = btn.querySelector('.support-send'), busy = btn.querySelector('.support-sending');
        var FAIL = 'Could not submit feedback. Please try again or contact us directly.';
        function show(ok, text) {
          box.textContent = '';
          var d = document.createElement('div');
          d.className = 'info-notice ' + (ok ? 'is-ok' : 'is-error');
          d.textContent = text;
          box.appendChild(d);
          d.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        function working(on) { btn.disabled = on; send.hidden = on; busy.hidden = !on; btn.setAttribute('aria-busy', on ? 'true' : 'false'); }
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          if (btn.disabled) return;
          if (!form.checkValidity()) { form.reportValidity(); return; }
          working(true);
          box.textContent = '';
          var fd = new FormData(form);
          fd.append('submit_feedback', '1');
          fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().catch(function () { return null; }); })
            .then(function (j) {
              if (j && j.success) { form.reset(); show(true, j.message); }
              else show(false, (j && j.message) || FAIL);   // what was typed stays, so it can be fixed and sent again
            })
            .catch(function () { show(false, FAIL); })
            .then(function () { working(false); });
        });
      })();
      </script>
    </section>
  </div>
</main>

<?php
// Create feedback table if not exists (auto-migration)
try {
    db()->exec("CREATE TABLE IF NOT EXISTS feedback (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(200) NOT NULL,
        phone VARCHAR(15) DEFAULT '',
        subject VARCHAR(100) DEFAULT '',
        message TEXT NOT NULL,
        status ENUM('new','read','replied') DEFAULT 'new',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Exception $e) {}

$pageBody = ob_get_clean();
include 'components/layout.php';
?>