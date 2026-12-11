<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']       ?? '';

    if (!$email || !$password) {
        $error = 'Please enter your email and password.';
    } else {
        try {
            $user = dbOne(
                "SELECT u.id, u.name, u.email, u.password, r.name AS role,
                        u.is_active
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 WHERE u.email = ? LIMIT 1",
                [$email]
            );

            if (!$user || !$user['is_active']) {
                $error = 'Invalid email or password.';
            } elseif (!password_verify($password, $user['password'])) {
                $error = 'Invalid email or password.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email']= $user['email'];
                $_SESSION['user_role'] = $user['role'];

                // Set factory_id for FactoryAdmin
                if ($user['role'] === 'FactoryAdmin') {
                    $fa = dbOne("SELECT factory_id FROM factory_admins WHERE user_id=? AND is_primary=1 LIMIT 1", [$user['id']]);
                    $_SESSION['factory_id'] = $fa['factory_id'] ?? null;
                }
                // Set owner_id for Owner
                if ($user['role'] === 'Owner') {
                    $ow = dbOne("SELECT id FROM tea_owners WHERE user_id=? LIMIT 1", [$user['id']]);
                    $_SESSION['owner_id'] = $ow['id'] ?? null;
                }

                dbExec("UPDATE users SET last_login=NOW() WHERE id=?", [$user['id']]);
                logAudit('LOGIN', 'auth', $user['id'], 'User logged in');

                header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit();
            }
        } catch (PDOException $e) {
            $error = 'Database connection failed. Please ensure XAMPP MySQL is running.';
            error_log('STPFMS Login: ' . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login | <?= APP_SHORT ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    * { box-sizing: border-box; }

    body {
      margin: 0;
      padding: 0;
      min-height: 100vh;
      font-family: 'Segoe UI', sans-serif;
      position: relative;
    }

    /* ── Background image layer ── */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background-image: url('<?= APP_URL ?>/assets/images/login-bg.jpg');
      background-size: cover;
      background-position: center center;
      background-repeat: no-repeat;
      z-index: -2;
    }

    /* ── Dark green overlay ── */
    body::after {
      content: '';
      position: fixed;
      inset: 0;
      background: linear-gradient(
        135deg,
        rgba(15, 36, 25, 0.78) 0%,
        rgba(27, 67, 50, 0.72) 50%,
        rgba(15, 36, 25, 0.82) 100%
      );
      z-index: -1;
    }

    .login-card {
      border: none;
      border-radius: 20px;
      box-shadow: 0 25px 60px rgba(0,0,0,0.45), 0 0 0 1px rgba(255,255,255,0.08);
      background: rgba(255,255,255,0.97);
      backdrop-filter: blur(12px);
    }

    .login-brand-icon {
      width: 64px;
      height: 64px;
      border-radius: 18px;
      background: linear-gradient(135deg, #1b4332, #2d6a4f);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 28px;
      margin: 0 auto 12px;
      box-shadow: 0 8px 24px rgba(27,67,50,0.4);
    }

    .btn-login {
      background: linear-gradient(135deg, #2d6a4f, #40916c);
      border: none;
      border-radius: 10px;
      font-weight: 600;
      letter-spacing: 0.3px;
      transition: all 0.2s;
    }
    .btn-login:hover {
      background: linear-gradient(135deg, #1b4332, #2d6a4f);
      transform: translateY(-1px);
      box-shadow: 0 4px 15px rgba(27,67,50,0.35);
    }

    .form-control {
      border-radius: 9px;
      font-size: 14px;
      border: 1.5px solid #e2e8f0;
      transition: border-color 0.2s, box-shadow 0.2s;
    }
    .form-control:focus {
      border-color: #40916c;
      box-shadow: 0 0 0 3px rgba(64,145,108,0.15);
    }

    .input-group-text {
      border-radius: 9px 0 0 9px;
      border: 1.5px solid #e2e8f0;
      border-right: none;
      background: #f8faf9;
    }
    .input-group .form-control {
      border-left: none;
      border-radius: 0 9px 9px 0;
    }
    .input-group .form-control:focus {
      border-left: none;
    }

    .quick-login-btn {
      font-size: 11px;
      padding: 3px 10px;
      border-radius: 20px;
      transition: all 0.15s;
    }
    .quick-login-btn:hover {
      transform: translateY(-1px);
    }

    /* Floating particles decoration */
    .leaf-float {
      position: fixed;
      font-size: 1.5rem;
      opacity: 0.12;
      animation: floatLeaf 8s ease-in-out infinite;
      pointer-events: none;
      z-index: 0;
    }
    @keyframes floatLeaf {
      0%,100% { transform: translateY(0) rotate(0deg); }
      50%      { transform: translateY(-20px) rotate(15deg); }
    }
  </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-12 col-sm-9 col-md-6 col-lg-5 col-xl-4">

      <!-- Floating leaf decorations -->
      <div class="leaf-float" style="top:10%;left:5%;animation-delay:0s;">🍃</div>
      <div class="leaf-float" style="top:70%;left:3%;animation-delay:2s;">🌿</div>
      <div class="leaf-float" style="top:20%;right:5%;animation-delay:4s;">🍃</div>
      <div class="leaf-float" style="top:80%;right:4%;animation-delay:1s;">🌿</div>

      <!-- Brand -->
      <div class="text-center mb-4" style="position:relative;z-index:1;">
        <div class="login-brand-icon">🍃</div>
        <h4 class="text-white fw-bold mb-1" style="text-shadow:0 2px 8px rgba(0,0,0,0.4);"><?= APP_SHORT ?></h4>
        <p class="text-white-50 small mb-0">Smart Tea Plantation & Multi-Factory Management</p>
        <p class="text-white-50" style="font-size:11px;">Deniyaya, Sri Lanka</p>
      </div>

      <!-- Login Card -->
      <div class="card login-card" style="position:relative;z-index:1;">
        <div class="card-body p-4">
          <h5 class="fw-bold text-center mb-1" style="color:#1b4332;">Welcome Back</h5>
          <p class="text-muted text-center small mb-4">Sign in to continue</p>

          <?php if ($error): ?>
          <div class="alert alert-danger small py-2 d-flex align-items-center gap-2 rounded-3">
            <i class="bi bi-exclamation-circle-fill"></i>
            <?= htmlspecialchars($error) ?>
          </div>
          <?php endif; ?>

          <form method="POST">
            <!-- Email -->
            <div class="mb-3">
              <label class="form-label small fw-semibold text-dark">Email Address</label>
              <div class="input-group">
                <span class="input-group-text">
                  <i class="bi bi-envelope text-muted"></i>
                </span>
                <input type="email" name="email" class="form-control"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       placeholder="your@email.com"
                       autocomplete="email" required>
              </div>
            </div>

            <!-- Password -->
            <div class="mb-4">
              <label class="form-label small fw-semibold text-dark">Password</label>
              <div class="input-group">
                <span class="input-group-text">
                  <i class="bi bi-lock text-muted"></i>
                </span>
                <input type="password" name="password" id="pwField"
                       class="form-control" placeholder="Enter your password"
                       autocomplete="current-password" required>
                <button type="button" class="btn btn-outline-secondary"
                        style="border-radius:0 9px 9px 0;border:1.5px solid #e2e8f0;border-left:none;"
                        onclick="togglePw()">
                  <i class="bi bi-eye" id="pwEye"></i>
                </button>
              </div>
            </div>

            <!-- Sign In Button -->
            <button type="submit" class="btn btn-login w-100 text-white py-2 mb-3">
              <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
            </button>
          </form>

          

        </div>
      </div>

      <p class="text-center mt-3" style="color:rgba(255,255,255,0.4);font-size:11px;">
        © <?= date('Y') ?> STPFMS · Deniyaya, Sri Lanka · BSc IT Research Project
      </p>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePw(){
  const f=document.getElementById('pwField'),e=document.getElementById('pwEye');
  f.type=f.type==='password'?'text':'password';
  e.className=f.type==='password'?'bi bi-eye':'bi bi-eye-slash';
}
function q(e,p){ document.querySelector('[name=email]').value=e; document.getElementById('pwField').value=p; }
</script>
</body>
</html>
