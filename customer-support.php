<?php
/**
 * FreshSupply, Customer Support
 * Call, WhatsApp, and Feedback form (sends to email + Google Sheets)
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once BASEPATH . '/includes/auth.php';
require_once BASEPATH . '/includes/store.php';

$pageTitle = "Customer Support";
$msg = '';
$msgType = '';

// Handle feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_feedback'])) {
    $name = trim($_POST['fb_name'] ?? '');
    $email = trim($_POST['fb_email'] ?? '');
    $phone = trim($_POST['fb_phone'] ?? '');
    $subject = trim($_POST['fb_subject'] ?? '');
    $message = trim($_POST['fb_message'] ?? '');
    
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
                $mail->addAddress(SMTP_USER);
                $mail->Subject = "Feedback: " . ($subject ?: "General Inquiry");
                $mail->Body = "Name: $name\nEmail: $email\nPhone: $phone\nSubject: $subject\n\nMessage:\n$message";
                $mail->send();
            } catch (Exception $e) {
                // Email failed silently - feedback is still saved
            }
            
            // Push to Google Sheets
            pushToFeedbackSheets([
                'timestamp' => date('Y-m-d H:i:s'),
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'subject' => $subject,
                'message' => $message,
                'source' => 'customer_support',
            ]);
            
            $msg = 'Thank you. Your message has been received.';
            $msgType = 'success';
        } catch (Exception $e) {
            $msg = 'Could not submit feedback. Please try again or contact us directly.';
            $msgType = 'error';
        }
    }
}

function pushToFeedbackSheets(array $payload): void {
    if (strpos(GOOGLE_SCRIPT_URL, 'YOUR_SCRIPT_ID') !== false) return;
    if (!function_exists('curl_init')) return;
    $ch = curl_init(GOOGLE_SCRIPT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    curl_close($ch);
}

ob_start();
?>
<main class="page-wrapper" id="main-content" tabindex="-1">
  <div class="info-page">
    <header class="info-head">
      <h1>Customer support</h1>
      <p>Call, message us on WhatsApp, or send a note below.</p>
    </header>

    <?php if ($msg): ?>
    <div class="info-notice <?= $msgType === 'success' ? 'is-ok' : 'is-error' ?>" role="status">
      <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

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

      <form method="POST" action="customer-support.php" class="support-form">
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="fb_name">Name *</label>
            <input type="text" class="form-control" id="fb_name" name="fb_name" required maxlength="100" autocomplete="name" placeholder="Your full name">
          </div>
          <div class="form-group">
            <label class="form-label" for="fb_email">Email *</label>
            <input type="email" class="form-control" id="fb_email" name="fb_email" required maxlength="200" autocomplete="email" placeholder="your@email.com">
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="fb_phone">Phone (optional)</label>
            <input type="tel" class="form-control" id="fb_phone" name="fb_phone" maxlength="15" autocomplete="tel" inputmode="numeric" placeholder="10-digit mobile number">
          </div>
          <div class="form-group">
            <label class="form-label" for="fb_subject">Topic</label>
            <select class="form-control" id="fb_subject" name="fb_subject">
              <option value="">Select a topic</option>
              <option value="Order Issue">Order issue</option>
              <option value="Delivery Problem">Delivery problem</option>
              <option value="Quality Concern">Quality concern</option>
              <option value="Account Issue">Account issue</option>
              <option value="Suggestion">Suggestion</option>
              <option value="General Inquiry">General question</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="fb_message">Message *</label>
          <textarea class="form-control" id="fb_message" name="fb_message" required rows="4" placeholder="What can we help with?"></textarea>
        </div>
        <button type="submit" name="submit_feedback" class="btn-fill btn-block">Send message</button>
      </form>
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