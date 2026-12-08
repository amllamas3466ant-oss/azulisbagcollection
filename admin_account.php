<?php
/*
 * ADMIN ACCOUNT - admin only.
 * The page first SHOWS the login details (read only).
 * Editing is a separate step, opened with the "Edit Details" button,
 * so nothing is asked for until you actually want to change something.
 */
require_once __DIR__ . '/require_admin.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['admin_account_csrf'])) {
    $_SESSION['admin_account_csrf'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Azulis | Admin Account';

$adminId = (int) $_SESSION['admin_id'];
$errors = [];

/* ---------- 1. Load the row this admin logged in with ---------- */
$stmt = $conn->prepare('SELECT full_name, email, password FROM admins WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    // The account was removed while this session was open.
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email']);
    header('Location: admin_login.php');
    exit;
}

$savedFullName = (string) $admin['full_name'];
$savedEmail = (string) $admin['email'];
$fullName = $savedFullName;
$email = $savedEmail;

/* ---------- 2. View mode vs. edit mode ---------- */
$editing = isset($_GET['edit']);

/* ---------- 3. Save the form ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editing = true;

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!hash_equals((string) $_SESSION['admin_account_csrf'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Your security token expired. Refresh the page and try again.';
    }

    if (!password_verify($currentPassword, $admin['password'])) {
        $errors[] = 'Your current password is incorrect.';
    }

    if ($fullName === '') {
        $errors[] = 'Full name cannot be empty.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // The email is the username, so it must stay unique.
    if (!$errors) {
        $check = $conn->prepare('SELECT id FROM admins WHERE email = ? AND id <> ? LIMIT 1');
        $check->bind_param('si', $email, $adminId);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $errors[] = 'That email is already used by another admin.';
        }

        $check->close();
    }

    // Changing the password is optional: blank means "keep the current one".
    $changePassword = ($newPassword !== '' || $confirmPassword !== '');

    if ($changePassword) {
        if (strlen($newPassword) < 8) {
            $errors[] = 'The new password must be at least 8 characters long.';
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'The new passwords do not match.';
        }
    }

    if (!$errors) {
        $storedPassword = $changePassword
            ? password_hash($newPassword, PASSWORD_DEFAULT)
            : $admin['password'];

        $stmt = $conn->prepare(
            'UPDATE admins SET full_name = ?, email = ?, password = ? WHERE id = ?'
        );
        $stmt->bind_param('sssi', $fullName, $email, $storedPassword, $adminId);
        $stmt->execute();
        $stmt->close();

        $_SESSION['admin_name']  = $fullName;
        $_SESSION['admin_email'] = $email;
        $_SESSION['admin_account_csrf'] = bin2hex(random_bytes(32));

        set_flash(
            'success',
            $changePassword
                ? 'Login email and password updated. Use the new details next time.'
                : 'Admin details updated. Your password was not changed.'
        );

        // Back to the read-only view.
        header('Location: admin_account.php');
        exit;
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=20261213">
    <link rel="stylesheet" href="admin-account.css?v=20261208-3">
    <link rel="stylesheet" href="admin-portal.css?v=20261208-2">
</head>
<body class="admin-account-page">

    <header class="admin-account-header admin-portal-header">
        <a href="Index.php" class="logo"><img src="Logo.png" alt="Azulis Logo"></a>
        <nav class="admin-portal-nav" aria-label="Admin navigation">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="admin_account.php" class="active">Account</a>
        </nav>
        <div class="admin-portal-actions">
            <span class="admin-portal-name"><?= htmlspecialchars((string) ($_SESSION['admin_name'] ?? $savedFullName), ENT_QUOTES, 'UTF-8') ?></span>
            <a class="admin-portal-store" href="shop.php" target="_blank" rel="noopener noreferrer">
                View Store <span aria-hidden="true">↗</span>
            </a>
            <a href="admin_logout.php" class="admin-portal-logout" title="Log Out" aria-label="Log out">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                <span>Log out</span>
            </a>
        </div>
    </header>

    <main class="admin-account-main">
        <div class="admin-account-content">
        <div class="admin-account-heading">
            <p class="eyebrow">Admin Area</p>
            <h1>Account Settings</h1>
            <p>Manage the login details for your Azulis admin account.</p>
        </div>

        <?php if ($flash): ?>
            <div class="form-alert <?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>"
                 role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
                <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="form-alert error" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <section class="admin-account-card" aria-labelledby="adminAccountCardTitle">
            <div class="admin-account-card-head">
                <div>
                    <div class="admin-account-title-row">
                        <h2 id="adminAccountCardTitle">Login Details</h2>
                        <span class="admin-role-pill">Administrator</span>
                    </div>
                    <p>These details are used to sign in to the admin portal.</p>
                </div>
                <button type="button"
                        class="admin-account-edit-toggle"
                        id="adminAccountEditToggle"
                        aria-controls="adminAccountEdit"
                        aria-expanded="<?= $editing ? 'true' : 'false' ?>">
                    <?= $editing ? 'Close Editor' : 'Edit Details' ?>
                </button>
            </div>

            <div class="admin-account-state admin-account-view<?= $editing ? ' is-collapsed' : '' ?>"
                 id="adminAccountView"
                 aria-hidden="<?= $editing ? 'true' : 'false' ?>"
                 <?= $editing ? 'hidden inert' : '' ?>>
                <dl class="admin-details">
                    <div>
                        <dt>Full Name</dt>
                        <dd><?= htmlspecialchars($savedFullName, ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Login Email (Username)</dt>
                        <dd><?= htmlspecialchars($savedEmail, ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Password</dt>
                        <dd class="admin-password-detail">
                            <span class="admin-password-mask" aria-label="Password hidden">••••••••••••</span>
                            <span class="admin-password-note">Password is encrypted and hidden for security.</span>
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="admin-account-state admin-account-edit<?= $editing ? '' : ' is-collapsed' ?>"
                 id="adminAccountEdit"
                 aria-hidden="<?= $editing ? 'false' : 'true' ?>"
                 <?= $editing ? '' : 'hidden inert' ?>>
                <form class="admin-account-form" method="post" action="admin_account.php"
                      id="adminAccountForm"
                      data-saved-name="<?= htmlspecialchars($savedFullName, ENT_QUOTES, 'UTF-8') ?>"
                      data-saved-email="<?= htmlspecialchars($savedEmail, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token"
                           value="<?= htmlspecialchars((string) $_SESSION['admin_account_csrf'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="admin-account-fields">
                        <div class="admin-account-field">
                            <label for="full_name">Full Name</label>
                            <input type="text" id="full_name" name="full_name"
                                   value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>" autocomplete="name" required>
                        </div>

                        <div class="admin-account-field">
                            <label for="email">Login Email (Username)</label>
                            <input type="email" id="email" name="email"
                                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" autocomplete="email" required>
                        </div>

                        <div class="admin-account-field">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" name="current_password"
                                   placeholder="Confirm it is you" autocomplete="current-password" required>
                            <p class="admin-account-hint">Required to save account changes.</p>
                        </div>

                        <div class="admin-account-field">
                            <label for="new_password">New Password <span>(Optional)</span></label>
                            <input type="password" id="new_password" name="new_password"
                                   placeholder="Leave blank to keep your password" minlength="8" autocomplete="new-password">
                            <p class="admin-account-hint">Use at least 8 characters if you change it.</p>
                        </div>

                        <div class="admin-account-field">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password"
                                   placeholder="Re-enter your new password" minlength="8" autocomplete="new-password">
                        </div>

                        <p class="admin-account-form-note">Leave both new password fields blank to keep your existing password.</p>
                    </div>

                    <div class="admin-account-form-actions">
                        <button type="submit" class="admin-account-save">Save Changes</button>
                        <button type="button" class="admin-account-cancel" id="adminAccountCancel">Cancel</button>
                    </div>
                </form>
            </div>
        </section>
        </div>
    </main>

    <footer class="admin-account-footer">
        <p>&copy; <?= date('Y') ?> Azulis <span aria-hidden="true">&middot;</span> Admin Portal</p>
    </footer>

    <script>
        (() => {
            const toggle = document.getElementById('adminAccountEditToggle');
            const viewPanel = document.getElementById('adminAccountView');
            const editPanel = document.getElementById('adminAccountEdit');
            const form = document.getElementById('adminAccountForm');
            const cancel = document.getElementById('adminAccountCancel');

            if (!toggle || !viewPanel || !editPanel || !form || !cancel) return;

            const showPanel = panel => {
                panel.hidden = false;
                panel.inert = false;
                panel.setAttribute('aria-hidden', 'false');
                window.requestAnimationFrame(() => panel.classList.remove('is-collapsed'));
            };

            const hidePanel = panel => {
                panel.inert = true;
                panel.setAttribute('aria-hidden', 'true');
                panel.classList.add('is-collapsed');
                window.setTimeout(() => {
                    if (panel.classList.contains('is-collapsed')) panel.hidden = true;
                }, 240);
            };

            const setEditing = editing => {
                toggle.setAttribute('aria-expanded', editing ? 'true' : 'false');
                toggle.textContent = editing ? 'Close Editor' : 'Edit Details';
                if (editing) {
                    hidePanel(viewPanel);
                    showPanel(editPanel);
                    document.getElementById('full_name').focus({ preventScroll: true });
                } else {
                    hidePanel(editPanel);
                    showPanel(viewPanel);
                    toggle.focus();
                }
            };

            const resetForm = () => {
                form.reset();
                form.elements.namedItem('full_name').value = form.dataset.savedName;
                form.elements.namedItem('email').value = form.dataset.savedEmail;
            };

            toggle.addEventListener('click', () => {
                const editing = toggle.getAttribute('aria-expanded') === 'true';
                if (editing) resetForm();
                setEditing(!editing);
            });

            cancel.addEventListener('click', () => {
                resetForm();
                setEditing(false);
            });
        })();
    </script>

</body>
</html>
