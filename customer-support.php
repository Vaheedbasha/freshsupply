<?php
/**
 * FreshSupply — Customer Support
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
            
            $msg = 'Thank you! Your feedback has been submitted successfully. We will get back to you soon.';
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
  <div style="max-width:720px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:32px;">
      <div style="width:72px;height:72px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:32px;">
        💬
      </div>
      <h1 style="font-size:26px;font-weight:700;color:var(--text-primary);margin-bottom:8px;">Customer Support</h1>
      <p style="font-size:14px;color:var(--text-secondary);">We're here to help! Reach out anytime.</p>
    </div>

    <?php if ($msg): ?>
    <div style="padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;margin-bottom:16px;<?= $msgType === 'success' ? 'background:#E8F5E9;color:#2E7D32;' : 'background:#FEF2F2;color:#E53935;' ?>">
      <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <!-- Quick Contact Options -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:24px;">
      <a href="tel:+<?= fs_phone_e164(SUPPLIER_PHONE) ?>" style="background:var(--card-bg);border-radius:var(--radius-card);padding:20px;box-shadow:var(--shadow-card);text-align:center;text-decoration:none;transition:0.2s;border:1.5px solid transparent;">
        <div style="font-size:36px;margin-bottom:8px;">📞</div>
        <div style="font-size:14px;font-weight:700;color:var(--text-primary);">Call Us</div>
        <div style="font-size:13px;color:var(--text-secondary);margin-top:4px;"><?= SUPPLIER_PHONE ?></div>
      </a>
      <a href="https://wa.me/<?= fs_phone_e164(SUPPLIER_WHATSAPP) ?>" style="background:var(--card-bg);border-radius:var(--radius-card);padding:20px;box-shadow:var(--shadow-card);text-align:center;text-decoration:none;transition:0.2s;border:1.5px solid transparent;">
        <div style="font-size:36px;margin-bottom:8px;">💬</div>
        <div style="font-size:14px;font-weight:700;color:var(--text-primary);">WhatsApp</div>
        <div style="font-size:13px;color:var(--text-secondary);margin-top:4px;">Chat with us</div>
      </a>
    </div>

    <!-- Feedback Form -->
    <div style="background:var(--card-bg);border-radius:var(--radius-card);padding:24px;box-shadow:var(--shadow-card);">
      <h2 style="font-size:16px;font-weight:700;color:var(--text-primary);margin-bottom:4px;">✉️ Send us Feedback</h2>
      <p style="font-size:13px;color:var(--text-secondary);margin-bottom:20px;">We value your feedback and will respond within 24 hours.</p>

      <form method="POST" action="customer-support.php">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="fb_name">Name *</label>
            <input type="text" class="form-control" id="fb_name" name="fb_name" required maxlength="100" placeholder="Your full name">
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="fb_email">Email *</label>
            <input type="email" class="form-control" id="fb_email" name="fb_email" required maxlength="200" placeholder="your@email.com">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="fb_phone">Phone (optional)</label>
          <input type="tel" class="form-control" id="fb_phone" name="fb_phone" maxlength="15" placeholder="10-digit mobile number">
        </div>
        <div class="form-group">
          <label class="form-label" for="fb_subject">Subject</label>
          <select class="form-control" id="fb_subject" name="fb_subject" style="cursor:pointer;">
            <option value="">Select a topic</option>
            <option value="Order Issue">📦 Order Issue</option>
            <option value="Delivery Problem">🚚 Delivery Problem</option>
            <option value="Quality Concern">🥦 Quality Concern</option>
            <option value="Account Issue">👤 Account Issue</option>
            <option value="Suggestion">💡 Suggestion</option>
            <option value="General Inquiry">❓ General Inquiry</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="fb_message">Message *</label>
          <textarea class="form-control" id="fb_message" name="fb_message" required style="height:120px;" placeholder="Describe your issue or feedback in detail..."></textarea>
        </div>
        <button type="submit" name="submit_feedback" class="submit-btn" style="height:48px;font-size:14px;">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/>
          </svg>
          Send Feedback
        </button>
      </form>
    </div>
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