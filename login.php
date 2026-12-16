<?php
session_start();
require_once __DIR__ . '/assets/db.php';

function verifyStoredPassword(string $password, string $storedPassword, bool &$needsRehash): bool
{
    $needsRehash = false;

    if (password_verify($password, $storedPassword)) {
        $needsRehash = password_needs_rehash($storedPassword, PASSWORD_DEFAULT);
        return true;
    }

    if (preg_match('/^\$pbkdf2-sha256\$(\d+)\$([a-f0-9]+)\$([a-f0-9]{64})$/i', $storedPassword, $matches)) {
        $iterations = (int)$matches[1];
        if ($iterations < 1 || $iterations > 1000000) {
            return false;
        }

        $derivedHash = hash_pbkdf2('sha256', $password, $matches[2], $iterations, strlen($matches[3]));
        if (!hash_equals(strtolower($matches[3]), strtolower($derivedHash))) {
            return false;
        }

        $needsRehash = true;
        return true;
    }

    if ($storedPassword !== '' && $storedPassword[0] !== '$' && hash_equals($storedPassword, $password)) {
        $needsRehash = true;
        return true;
    }

    return false;
}

$loginError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['login'])) {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $loginError = 'Enter a valid email and password.';
    } elseif (!$con->isConfigured()) {
        error_log('[login] Cloudflare D1 credentials are not configured.');
        $loginError = 'Sign-in is temporarily unavailable. Please try again later.';
    } else {
        $result = $con->query(
            'SELECT id, email, password FROM users WHERE email COLLATE NOCASE = ? LIMIT 1',
            [$email]
        );

        if (!($result instanceof D1Result)) {
            error_log('[login] D1 user lookup failed: ' . $con->error);
            $loginError = 'Sign-in is temporarily unavailable. Please try again later.';
        } else {
            $account = $result->fetch_assoc();
            $needsRehash = false;

            if ($account === null || !verifyStoredPassword($password, (string)($account['password'] ?? ''), $needsRehash)) {
                $loginError = 'Login Error! Try again.';
            } else {
                if ($needsRehash) {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    if ($passwordHash === false || $con->query(
                        'UPDATE users SET password = ? WHERE id = ?',
                        [$passwordHash, (int)$account['id']]
                    ) !== true) {
                        error_log('[login] Failed to upgrade stored password hash: ' . $con->error);
                        $loginError = 'Sign-in is temporarily unavailable. Please try again later.';
                    }
                }

                if ($loginError === '') {
                    session_regenerate_id(true);
                    $_SESSION['userId'] = (int)$account['id'];
                    $_SESSION['bill'] = [];
                    header('Location: index.php');
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
	<title>Login</title>
	<?php require "assets/autoloader.php" ?>
	<style type="text/css">
	<?php include 'css/customStyle.css'; ?>
	
	</style>
</head>
<body style="background: url('photo/login.jpg');background-size: 100%">
	<div class="login-box">
  <div class="well well-sm center" style="width: 25%;margin: auto;padding:4px 11px;margin-top: 111px;text-align: center;">
  	<h3 class="center">Login</h3>
  </div>
  <!-- /.login-logo -->
  <div class="well well-sm" style="width: 25%;margin:auto;padding: 22px;margin-top: 22px;z-index: 6">
    <p class="login-box-msg">Sign in to start your session</p>
    <form action="" method="post">
      <div class="form-group has-feedback">
        <input type="email" name="email" class="form-control" placeholder="Email" required>
        <span class="glyphicon glyphicon-envelope form-control-feedback"></span>
      </div>
      <div class="form-group has-feedback">
        <input type="password" name="password" class="form-control" placeholder="Password" required>
        <span class="glyphicon glyphicon-lock form-control-feedback"></span>
      </div>
    
          <button type="submit" name="login" class="btn btn-primary btn-block btn-flat">Sign In</button>
    </form>
  </div>
  <br>
  <div class="alert alert-danger" id="error" style="width: 25%;margin: auto;<?php echo $loginError === '' ? 'display: none;' : ''; ?>">
    <?php echo htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8'); ?>
  </div>
  <div style="position: fixed;;top:0;background: rgba(0,0,0,0.7); width: 100%;height: 100%;z-index: -1"></div>

  <!-- /.login-box-body -->
</div>
</body>
</html>