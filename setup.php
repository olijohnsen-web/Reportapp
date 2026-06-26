<?php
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
        'logo'                 => '',
    ];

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

        // Handle logo upload
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $ext     = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'];

            if (in_array($ext, $allowed)) {
                $dest = __DIR__ . '/logo.' . $ext;
                foreach (glob(__DIR__ . '/logo.{jpg,jpeg,png,gif,svg,webp}', GLOB_BRACE) as $old) { @unlink($old); }
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
                    $config['logo'] = 'logo.' . $ext;
                }
            } else {
                $error = 'Invalid file type. Please upload a PNG, JPG, GIF, SVG, or WebP image.';
            }
        }

        if (!$error) {
            file_put_contents(__DIR__ . '/config.json', json_encode($config, JSON_PRETTY_PRINT));
            $success = 'Configuration saved! Redirecting to login...';
            header('Refresh: 2; url=login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup — Report System</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>.auth-box { max-width: 520px; }</style>
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-box">
        <h1>Initial Setup</h1>
        <p class="subtitle">Configure your MySQL database connection. This only needs to be done once per site.</p>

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
                <div class="logo-upload-wrap">
                    <label class="logo-upload-btn" for="logo-input">&#128247; Choose Logo</label>
                    <input type="file" id="logo-input" name="logo" accept="image/*"
                           onchange="previewLogo(this)">
                    <span id="logo-filename" class="logo-filename">No file chosen</span>
                </div>
                <div id="logo-preview-wrap" style="display:none;margin-top:10px">
                    <img id="logo-preview" src="" alt="Preview" class="logo-preview-img">
                </div>
            </div>

            <hr class="section-divider">
            <p class="section-label">Server Connection</p>

            <div class="form-row">
                <div class="form-group" style="flex:2">
                    <label>MySQL Host / IP Address</label>
                    <input type="text" name="host"
                           value="<?= htmlspecialchars($_POST['host'] ?? 'localhost') ?>"
                           placeholder="e.g. 192.168.1.100" required>
                </div>
                <div class="form-group" style="flex:1">
                    <label>Port</label>
                    <input type="number" name="port"
                           value="<?= htmlspecialchars($_POST['port'] ?? '3306') ?>"
                           placeholder="3306" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>DB Username</label>
                    <input type="text" name="db_user"
                           value="<?= htmlspecialchars($_POST['db_user'] ?? '') ?>"
                           placeholder="root" required>
                </div>
                <div class="form-group">
                    <label>DB Password</label>
                    <input type="password" name="db_pass" placeholder="Leave blank if none">
                </div>
            </div>

            <hr class="section-divider">
            <p class="section-label">Databases</p>

            <div class="form-row">
                <div class="form-group">
                    <label>Stock File</label>
                    <input type="text" name="db_name"
                           value="<?= htmlspecialchars($_POST['db_name'] ?? '') ?>"
                           placeholder="e.g. stock_file" required>
                </div>
                <div class="form-group">
                    <label>Stock File History</label>
                    <input type="text" name="db_history"
                           value="<?= htmlspecialchars($_POST['db_history'] ?? '') ?>"
                           placeholder="e.g. stock_file_history">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Customer File</label>
                    <input type="text" name="db_customer"
                           value="<?= htmlspecialchars($_POST['db_customer'] ?? '') ?>"
                           placeholder="e.g. customer_file">
                </div>
                <div class="form-group">
                    <label>Customer History</label>
                    <input type="text" name="db_customer_history"
                           value="<?= htmlspecialchars($_POST['db_customer_history'] ?? '') ?>"
                           placeholder="e.g. customer_history">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Supplier File</label>
                    <input type="text" name="db_supplier"
                           value="<?= htmlspecialchars($_POST['db_supplier'] ?? '') ?>"
                           placeholder="e.g. supplier_file">
                </div>
                <div class="form-group">
                    <label>Supplier History</label>
                    <input type="text" name="db_supplier_history"
                           value="<?= htmlspecialchars($_POST['db_supplier_history'] ?? '') ?>"
                           placeholder="e.g. supplier_history">
                </div>
            </div>

            <hr class="section-divider">
            <p class="section-label">Password Format</p>

            <div class="form-group">
                <label>Password Storage Format</label>
                <select name="pass_type">
                    <option value="plain"  <?= ($_POST['pass_type'] ?? 'plain') === 'plain'  ? 'selected' : '' ?>>Plain Text</option>
                    <option value="md5"    <?= ($_POST['pass_type'] ?? '') === 'md5'    ? 'selected' : '' ?>>MD5</option>
                    <option value="sha1"   <?= ($_POST['pass_type'] ?? '') === 'sha1'   ? 'selected' : '' ?>>SHA1</option>
                    <option value="bcrypt" <?= ($_POST['pass_type'] ?? '') === 'bcrypt' ? 'selected' : '' ?>>bcrypt (most secure)</option>
                </select>
            </div>

            <button type="submit" class="btn-primary">Test &amp; Save Configuration</button>
        </form>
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
