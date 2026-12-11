<?php
require_once __DIR__ . '/../../includes/config.php';
$success = '';
$error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (empty($email)) {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Call API
        $ch = curl_init(API_URL . '/auth/forgot-password');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode(['email' => $email]),
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($response, true);
        $success = 'If that email exists, a password reset link has been sent.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Forgot Password | <?= APP_SHORT ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <style>
    body { background: linear-gradient(135deg, #1b4332, #40916c); min-height: 100vh; font-family: 'Segoe UI', sans-serif; }
    .card { border-radius: 16px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.25); }
    .form-control:focus { border-color: #40916c; box-shadow: 0 0 0 0.2rem rgba(64,145,108,0.2); }
  </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
  <div class="col-12 col-sm-9 col-md-6 col-lg-4 col-xl-4 mx-auto px-3">
    <div class="text-center mb-4">
      <div style="font-size:3rem;">🍃</div>
      <h5 class="text-white fw-bold mt-2 mb-0">Forgot Password</h5>
      <p class="text-white-50 small">We'll send you a reset link</p>
    </div>
    <div class="card">
      <div class="card-body p-4">
        <?php if ($success): ?>
          <div class="alert alert-success small"><i class="bi bi-check-circle me-1"></i><?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
          <div class="alert alert-danger small"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Email Address</label>
            <input type="email" name="email" class="form-control" placeholder="your@email.com" required />
          </div>
          <button type="submit" class="btn w-100 text-white" style="background:#2d6a4f;">
            <i class="bi bi-send me-2"></i>Send Reset Link
          </button>
        </form>
        <p class="text-center small mt-3 mb-0">
          <a href="<?= APP_URL ?>/pages/auth/login.php" class="text-decoration-none" style="color:#2d6a4f;">
            <i class="bi bi-arrow-left me-1"></i>Back to Login
          </a>
        </p>
      </div>
    </div>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
