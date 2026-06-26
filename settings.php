<?php
session_start();
require_once 'includes/auth.php';
require_once 'includes/db.php';
requireLogin();

// ── Settings password gate ────────────────────────────────────────────────────
define('SETTINGS_PASSWORD', 'Odyssey5204!!!');

if (empty($_SESSION['settings_unlocked'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['settings_password'])) {
        if ($_POST['settings_password'] === SETTINGS_PASSWORD) {
            $_SESSION['settings_unlocked'] = true;
            header('Location: settings.php');
            exit;
        } else {
            $settingsError = 'Incorrect password.';
        }
    }
    if (empty($_SESSION['settings_unlocked'])) {
        ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings — Report System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-box" style="max-width:360px">
        <h1>Settings Access</h1>
        <p class="subtitle">Enter the settings password to continue.</p>
        <?php if (!empty($settingsError)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($settingsError) ?></div>
        <?php endif; ?>
        <form method="post">
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="settings_password" autofocus required>
            </div>
            <button type="submit" class="btn-primary">Unlock Settings</button>
        </form>
        <p style="margin-top:16px;font-size:0.85rem;text-align:center">
            <a href="dashboard.php" style="color:#8FA8D8">&#8592; Back to Dashboard</a>
        </p>
    </div>
</div>
</body>
</html><?php
        exit;
    }
}

$cfg     = getConfig();
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $config = [
        'host'                 => trim($_POST['host']                 ?? 'localhost'),
        'port'                 => trim($_POST['port']                 ?? '3306'),
        'db_user'              => trim($_POST['db_user']              ?? ''),
        'db_pass'              => $_POST['db_pass']                   ?? '',
        'db_name'              => trim($_POST['db_name']              ?? ''),
        'db_history'           => trim($_POST['db_history']           ?? ''),
        'db_customer'          => trim($_POST['db_customer']          ?? ''),
        'db_customer_history'  => trim($_POST['db_customer_history']  ?? ''),
        'db_supplier'          => trim($_POST['db_supplier']          ?? ''),
        'db_supplier_history'  => trim($_POST['db_supplier_history']  ?? ''),
        'pass_type'            => $_POST['pass_type']                 ?? 'plain',
        'logo'                 => $cfg['logo']                        ?? '',
    ];

    // Remove logo if requested
    if (!empty($_POST['remove_logo'])) {
        foreach (glob(__DIR__ . '/logo.{jpg,jpeg,png,gif,svg,webp}', GLOB_BRACE) as $old) { @unlink($old); }
        $config['logo'] = '';
        $config['logo'] = '';
    }

    // Handle new logo upload
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $ext     = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'];

        if (in_array($ext, $allowed)) {
            $dest = __DIR__ . '/logo.' . $ext;
            foreach (glob(__DIR__ . '/logo.{jpg,jpeg,png,gif,svg,webp}', GLOB_BRACE) as $old) { @unlink($old); }
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
                $config['logo'] = 'logo.' . $ext;
            } else {
                $error = 'Logo upload failed: could not write to ' . __DIR__ . '. Check folder permissions.';
            }
        } else {
            $error = 'Invalid file type. Please upload a PNG, JPG, GIF, SVG, or WebP image.';
        }
    }

    if (!$error) {
        $port = (int)$config['port'];
        $conn = @new mysqli(
            $config['host'],
            $config['db_user'],
            $config['db_pass'],
            $config['db_name'],
            $port
        );

        if ($conn->connect_error) {
            $error = 'Could not connect to MySQL: ' . $conn->connect_error;
        } else {
            $conn->close();
            file_put_contents(__DIR__ . '/config.json', json_encode($config, JSON_PRETTY_PRINT));
            $cfg     = $config;
            $success = 'Settings saved successfully.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings — Report System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-layout">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <?php if (!empty($cfg['logo'])): ?>
            <img src="logo.php" alt="Logo" class="sidebar-logo">
            <?php endif; ?>
            Report System
            <span>Business Intelligence</span>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">&#128202; Reports</a>
            <a href="settings.php" class="active">&#9881; Settings</a>
        </nav>
        <div class="sidebar-footer">
            Signed in as <strong><?= htmlspecialchars($_SESSION['username']) ?></strong><br>
            <a href="logout.php">Sign out</a>
        </div>
    </aside>

    <div class="main-content">
        <div class="topbar">
            <h2>Settings</h2>
            <span class="user-info"><?= htmlspecialchars($_SESSION['username']) ?></span>
        </div>

        <div class="page-body">
            <div class="settings-box" style="max-width:620px">
                <h3>Database Connection</h3>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data" autocomplete="off">

                    <p class="section-label">Branding</p>

                    <div class="form-group">
                        <label>Company Logo <span style="font-weight:400;text-transform:none;letter-spacing:0">(PNG, JPG, SVG — shown in sidebar)</span></label>
                        <?php if (!empty($cfg['logo'])): ?>
                        <div class="logo-current">
                            <img src="logo.php?v=<?= time() ?>" alt="Current logo" class="logo-preview-img">
                            <label class="logo-remove-label">
                                <input type="checkbox" name="remove_logo" value="1"> Remove current logo
                            </label>
                        </div>
                        <?php endif; ?>
                        <div class="logo-upload-wrap" style="margin-top:8px">
                            <label class="logo-upload-btn" for="logo-input">&#128247; <?= !empty($cfg['logo']) ? 'Change Logo' : 'Choose Logo' ?></label>
                            <input type="file" id="logo-input" name="logo" accept="image/*"
                                   onchange="previewLogo(this)">
                            <span id="logo-filename" class="logo-filename">No file chosen</span>
                        </div>
                        <div id="logo-preview-wrap" style="display:none;margin-top:10px">
                            <img id="logo-preview" src="" alt="Preview" class="logo-preview-img">
                        </div>
                    </div>

                    <hr class="section-divider">
                    <p class="section-label">Server</p>

                    <div class="form-row">
                        <div class="form-group" style="flex:2">
                            <label>MySQL Host / IP Address</label>
                            <input type="text" name="host"
                                   value="<?= htmlspecialchars($_POST['host'] ?? $cfg['host'] ?? 'localhost') ?>"
                                   placeholder="e.g. 192.168.1.100" required>
                        </div>
                        <div class="form-group" style="flex:1">
                            <label>Port</label>
                            <input type="number" name="port"
                                   value="<?= htmlspecialchars($_POST['port'] ?? $cfg['port'] ?? '3306') ?>"
                                   required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>DB Username</label>
                            <input type="text" name="db_user"
                                   value="<?= htmlspecialchars($_POST['db_user'] ?? $cfg['db_user'] ?? '') ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label>DB Password</label>
                            <input type="password" name="db_pass"
                                   value="<?= htmlspecialchars($_POST['db_pass'] ?? $cfg['db_pass'] ?? '') ?>">
                        </div>
                    </div>

                    <hr class="section-divider">
                    <p class="section-label">Databases</p>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Stock File</label>
                            <input type="text" name="db_name"
                                   value="<?= htmlspecialchars($_POST['db_name'] ?? $cfg['db_name'] ?? '') ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label>Stock File History</label>
                            <input type="text" name="db_history"
                                   value="<?= htmlspecialchars($_POST['db_history'] ?? $cfg['db_history'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Customer File</label>
                            <input type="text" name="db_customer"
                                   value="<?= htmlspecialchars($_POST['db_customer'] ?? $cfg['db_customer'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Customer History</label>
                            <input type="text" name="db_customer_history"
                                   value="<?= htmlspecialchars($_POST['db_customer_history'] ?? $cfg['db_customer_history'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Supplier File</label>
                            <input type="text" name="db_supplier"
                                   value="<?= htmlspecialchars($_POST['db_supplier'] ?? $cfg['db_supplier'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Supplier History</label>
                            <input type="text" name="db_supplier_history"
                                   value="<?= htmlspecialchars($_POST['db_supplier_history'] ?? $cfg['db_supplier_history'] ?? '') ?>">
                        </div>
                    </div>

                    <hr class="section-divider">
                    <p class="section-label">Password Format</p>

                    <div class="form-group">
                        <label>Password Storage Format</label>
                        <select name="pass_type">
                            <?php
                            $cur = $_POST['pass_type'] ?? $cfg['pass_type'] ?? 'plain';
                            foreach (['plain' => 'Plain Text', 'md5' => 'MD5', 'sha1' => 'SHA1', 'bcrypt' => 'bcrypt (most secure)'] as $val => $label):
                            ?>
                            <option value="<?= $val ?>" <?= $cur === $val ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn-primary">Test &amp; Save Settings</button>
                </form>
            </div>
        </div>
    </div>

</div>
<script>
function previewLogo(input) {
    var file = input.files[0];
    document.getElementById('logo-filename').textContent = file ? file.name : 'No file chosen';
    if (file) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('logo-preview').src = e.target.result;
            document.getElementById('logo-preview-wrap').style.display = '';
        };
        reader.readAsDataURL(file);
    } else {
        document.getElementById('logo-preview-wrap').style.display = 'none';
    }
}
</script>
</body>
</html>
