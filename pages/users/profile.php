<?php
$pageTitle  = 'My Profile';
$activePage = 'profile';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$userId = $currentUser['id'];
$user   = dbOne("SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id=u.role_id WHERE u.id=?", [$userId]);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'update') {
        $name  = trim($_POST['name']  ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if (!$name || !$email) { $errors['profile'] = 'Name and email required.'; }
        else {
            dbExec("UPDATE users SET name=?,email=?,phone=?,updated_at=NOW() WHERE id=?", [$name,$email,$phone,$userId]);
            $_SESSION['user_name']  = $name;
            $_SESSION['user_email'] = $email;
            flash('success','Profile updated.');
            header('Location: ' . APP_URL . '/pages/users/profile.php'); exit();
        }
    }
    if ($action === 'password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password']     ?? '';
        $cnf = $_POST['confirm_password'] ?? '';
        if (!password_verify($cur, $user['password'])) { $errors['pw'] = 'Current password incorrect.'; }
        elseif (strlen($new) < 8) { $errors['pw'] = 'New password must be at least 8 characters.'; }
        elseif ($new !== $cnf) { $errors['pw'] = 'Passwords do not match.'; }
        else {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost'=>10]);
            dbExec("UPDATE users SET password=?,updated_at=NOW() WHERE id=?", [$hash,$userId]);
            flash('success','Password changed.');
            header('Location: ' . APP_URL . '/pages/users/profile.php'); exit();
        }
    }
}
?>

<div class="page-header"><h4><i class="bi bi-person-circle text-success me-2"></i>My Profile</h4></div>
<?php showFlash(); ?>

<div class="row g-3">
  <div class="col-12 col-md-4">
    <div class="card text-center p-4">
      <div class="avatar-sm bg-success text-white mx-auto mb-3" style="width:80px;height:80px;font-size:2rem;border-radius:50%;"><?= strtoupper(substr($user['name'],0,1)) ?></div>
      <h5 class="mb-1"><?= htmlspecialchars($user['name']) ?></h5>
      <p class="text-muted small mb-2"><?= htmlspecialchars($user['email']) ?></p>
      <span class="badge bg-success"><?= htmlspecialchars($user['role_name'] ?? '—') ?></span>
      <hr><div class="text-muted small">Joined: <?= $user['created_at'] ? date('d M Y', strtotime($user['created_at'])) : '—' ?></div>
    </div>
  </div>
  <div class="col-12 col-md-8">
    <!-- Update Profile -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-person text-success me-2"></i>Update Profile</div>
      <div class="card-body">
        <?php if (isset($errors['profile'])): ?><div class="alert alert-danger small py-2"><?= $errors['profile'] ?></div><?php endif; ?>
        <form method="POST"><input type="hidden" name="action" value="update">
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label fw-semibold">Name *</label><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required></div>
            <div class="col-md-6"><label class="form-label fw-semibold">Email *</label><input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required></div>
            <div class="col-md-6"><label class="form-label fw-semibold">Phone</label><input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone'] ?? '') ?>"></div>
            <div class="col-12"><button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Update</button></div>
          </div>
        </form>
      </div>
    </div>
    <!-- Change Password -->
    <div class="card">
      <div class="card-header"><i class="bi bi-lock text-warning me-2"></i>Change Password</div>
      <div class="card-body">
        <?php if (isset($errors['pw'])): ?><div class="alert alert-danger small py-2"><?= $errors['pw'] ?></div><?php endif; ?>
        <form method="POST"><input type="hidden" name="action" value="password">
          <div class="row g-3">
            <div class="col-12"><label class="form-label fw-semibold">Current Password *</label><input type="password" name="current_password" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label fw-semibold">New Password *</label><input type="password" name="new_password" class="form-control" minlength="8" required></div>
            <div class="col-md-6"><label class="form-label fw-semibold">Confirm New Password *</label><input type="password" name="confirm_password" class="form-control" minlength="8" required></div>
            <div class="col-12"><button type="submit" class="btn btn-warning"><i class="bi bi-lock me-1"></i>Change Password</button></div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
