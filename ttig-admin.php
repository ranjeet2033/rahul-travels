<?php
declare(strict_types=1);

function ttigDeleteDirectory(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir.'/'.$item;
        if (is_dir($path)) {
            ttigDeleteDirectory($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function ttigHandleAdminEarlyActions(string $siteRoot): array
{
    ttigEnsureSession();
    $flash = ['type' => '', 'text' => ''];

    // File download (authenticated)
    if (isset($_GET['download']) && is_string($_GET['download'])) {
        if (!ttigAdminAuthCheck()) {
            http_response_code(403);
            exit('Authentication required.');
        }
        $rel = str_replace('\\', '/', $_GET['download']);
        if (!preg_match('#^TTIG-\d{4}-\d{4}/[a-z0-9_]+\.(pdf|jpg|png|webp)$#', $rel)) {
            http_response_code(400);
            exit('Invalid document path.');
        }
        $fullPath = TTIG_UPLOAD_DIR.'/'.$rel;
        if (!is_file($fullPath)) {
            http_response_code(404);
            exit('Document not found.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($fullPath);
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="'.basename($fullPath).'"');
        header('Content-Length: '.(string) filesize($fullPath));
        readfile($fullPath);
        exit;
    }

    // CSV export (authenticated)
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        if (!ttigAdminAuthCheck()) {
            http_response_code(403);
            exit('Authentication required.');
        }
        $apps = ttigLoadApplications();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ttig-membership-applications-'.date('Ymd').'.csv"');
        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fputcsv($out, [
                'Ref ID', 'Submitted At', 'Firm Name', 'Main Business Line', 'Status of Applicant',
                'PAN', 'GST No', 'Office Area (sq ft)', 'In Business Since', 'Full-Time Staff',
                'Phone', 'Email', 'Rep 1 Name', 'Rep 1 Phone', 'Office Status', 'Membership No', 'Remarks',
            ]);
            foreach ($apps as $app) {
                $r1 = $app['representatives'][0] ?? [];
                $off = $app['office_use'] ?? [];
                fputcsv($out, [
                    $app['ref_id'] ?? '',
                    $app['submitted_at'] ?? '',
                    $app['firm_name'] ?? '',
                    $app['business_line'] ?? '',
                    $app['applicant_status'] ?? '',
                    $app['pan_no'] ?? '',
                    $app['gst_no'] ?? '',
                    $app['office_area'] ?? '',
                    $app['in_business_since'] ?? '',
                    $app['full_time_staff'] ?? '',
                    $app['company_phone'] ?? '',
                    $app['company_email'] ?? '',
                    $r1['name'] ?? '',
                    $r1['contact'] ?? '',
                    $off['status'] ?? 'Submitted',
                    $off['membership_no'] ?? '',
                    $off['remarks'] ?? '',
                ]);
            }
            fclose($out);
        }
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if (isset($_SESSION['ttig_admin_flash']) && is_array($_SESSION['ttig_admin_flash'])) {
            $flash = $_SESSION['ttig_admin_flash'];
            unset($_SESSION['ttig_admin_flash']);
        }
        return $flash;
    }

    $action = (string) ($_POST['admin_action'] ?? '');
    if (!ttigVerifyCsrf($_POST['csrf_token'] ?? null)) {
        return ['type' => 'error', 'text' => 'Session token expired. Please try again.'];
    }

    if ($action === 'login') {
        $user = trim((string) ($_POST['username'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');
        if (ttigAdminVerifyCredentials($user, $pass)) {
            session_regenerate_id(true);
            $_SESSION['ttig_admin_user'] = $user;
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Signed in to TTIG Admin Panel.'];
            header('Location: '.$siteRoot.'?page=admin');
            exit;
        }
        return ['type' => 'error', 'text' => 'Invalid username or password.'];
    }

    if ($action === 'reset_password') {
        $user = trim((string) ($_POST['username'] ?? ''));
        $recoveryKey = (string) ($_POST['recovery_key'] ?? '');
        $next = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!ttigAdminVerifyRecoveryKey($user, $recoveryKey)) {
            return ['type' => 'error', 'text' => 'Invalid username or Admin Recovery Key.'];
        }
        if (strlen($next) < 8) {
            return ['type' => 'error', 'text' => 'New password must be at least 8 characters.'];
        }
        if (!hash_equals($next, $confirm)) {
            return ['type' => 'error', 'text' => 'New password and confirm password do not match.'];
        }
        if (ttigAdminUpdatePassword($next)) {
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Admin password has been reset. You can now sign in with your new password.'];
            header('Location: '.$siteRoot.'?page=admin');
            exit;
        }
        return ['type' => 'error', 'text' => 'Could not save the new password.'];
    }

    if (!ttigAdminAuthCheck()) {
        return ['type' => 'error', 'text' => 'Please sign in first.'];
    }

    if ($action === 'logout') {
        unset($_SESSION['ttig_admin_user']);
        session_regenerate_id(true);
        header('Location: '.$siteRoot.'?page=admin');
        exit;
    }

    if ($action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $next = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $user = (string) $_SESSION['ttig_admin_user'];
        if (!ttigAdminVerifyCredentials($user, $current)) {
            return ['type' => 'error', 'text' => 'Current password is incorrect.'];
        }
        if (strlen($next) < 8) {
            return ['type' => 'error', 'text' => 'New password must be at least 8 characters.'];
        }
        if ($confirm !== '' && !hash_equals($next, $confirm)) {
            return ['type' => 'error', 'text' => 'New password and confirm password do not match.'];
        }
        if (ttigAdminUpdatePassword($next)) {
            return ['type' => 'ok', 'text' => 'Admin password updated successfully.'];
        }
        return ['type' => 'error', 'text' => 'Could not update password file.'];
    }

    if ($action === 'regenerate_recovery_key') {
        $newKey = ttigAdminRegenerateRecoveryKey();
        if ($newKey !== null) {
            return ['type' => 'ok', 'text' => 'New Admin Recovery Key generated (save it safely, shown once): '.$newKey];
        }
        return ['type' => 'error', 'text' => 'Could not update recovery key.'];
    }

    if ($action === 'update_office_use') {
        $refId = trim((string) ($_POST['ref_id'] ?? ''));
        $status = trim((string) ($_POST['status'] ?? 'Submitted'));
        if (!in_array($status, ttigStatuses(), true)) {
            $status = 'Submitted';
        }
        $apps = ttigLoadApplications();
        $updated = false;
        foreach ($apps as &$app) {
            if (($app['ref_id'] ?? '') === $refId) {
                $app['office_use'] = [
                    'status' => $status,
                    'scrutinized_on' => trim((string) ($_POST['scrutinized_on'] ?? '')),
                    'scrutinized_by' => trim((string) ($_POST['scrutinized_by'] ?? '')),
                    'remarks' => trim((string) ($_POST['remarks'] ?? '')),
                    'inspected_by' => trim((string) ($_POST['inspected_by'] ?? '')),
                    'ratified_on' => trim((string) ($_POST['ratified_on'] ?? '')),
                    'membership_no' => trim((string) ($_POST['membership_no'] ?? '')),
                    'certificate_issued_on' => trim((string) ($_POST['certificate_issued_on'] ?? '')),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
                $updated = true;
                break;
            }
        }
        unset($app);
        if ($updated && ttigSaveApplications($apps)) {
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Updated office-use record for '.$refId.'.'];
            header('Location: '.$siteRoot.'?page=admin&view='.rawurlencode($refId));
            exit;
        }
        return ['type' => 'error', 'text' => 'Application not found or could not be saved.'];
    }

    if ($action === 'delete_application') {
        $refId = trim((string) ($_POST['ref_id'] ?? ''));
        $apps = ttigLoadApplications();
        $filtered = array_values(array_filter($apps, static fn (array $a): bool => ($a['ref_id'] ?? '') !== $refId));
        if (count($filtered) < count($apps) && ttigSaveApplications($filtered)) {
            $safeRef = preg_replace('/[^A-Za-z0-9\-]/', '', $refId);
            if ($safeRef !== '') {
                ttigDeleteDirectory(TTIG_UPLOAD_DIR.'/'.$safeRef);
            }
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Deleted application '.$refId.'.'];
            header('Location: '.$siteRoot.'?page=admin');
            exit;
        }
        return ['type' => 'error', 'text' => 'Could not delete application.'];
    }

    return $flash;
}

function ttigRenderAdminPage(string $siteRoot, string $assetBase, array $flash): void
{
    $csrf = ttigCsrfToken();
    $adminUrl = $siteRoot.'?page=admin';
    ?>
    <section class="page-intro admin-banner" style="--banner-img: url('<?= h($assetBase) ?>ttig-conference.jpg')">
        <div class="wrap page-intro-inner">
            <p class="eyebrow">TTIG Secretariat · Internal Portal</p>
            <h1>Membership Admin Panel</h1>
            <p class="page-lead">Review submitted membership applications, record scrutiny &amp; inspection notes, allot membership numbers, and print official sheets.</p>
        </div>
    </section>

    <div class="wrap section">
        <?php if (!empty($flash['text'])): ?>
            <div class="admin-flash is-<?= h($flash['type'] === 'ok' ? 'ok' : 'error') ?>" role="status">
                <?= h($flash['text']) ?>
            </div>
        <?php endif; ?>

        <?php if (!ttigAdminAuthCheck()): ?>
            <?php $isResetMode = isset($_GET['reset']) || (($_POST['admin_action'] ?? '') === 'reset_password'); ?>
            <div class="admin-login-wrap">
                <?php if ($isResetMode): ?>
                    <form class="card admin-login-card" method="post" action="<?= h($adminUrl) ?>&amp;reset=1">
                        <p class="eyebrow">Account Recovery</p>
                        <h2>Reset Admin Password</h2>
                        <p class="muted-copy">Enter your admin username and the Admin Recovery Key to set a new password.</p>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="reset_password">
                        <label>
                            <span>Username</span>
                            <input type="text" name="username" required autocomplete="username" value="<?= h((string) ($_POST['username'] ?? 'admin')) ?>">
                        </label>
                        <label>
                            <span>Admin Recovery Key</span>
                            <input type="text" name="recovery_key" required placeholder="e.g. TTIG-SRN-2013-RESET">
                        </label>
                        <label>
                            <span>New Password (min 8 chars)</span>
                            <input type="password" name="new_password" minlength="8" required autocomplete="new-password" placeholder="Enter new password">
                        </label>
                        <label>
                            <span>Confirm New Password</span>
                            <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password" placeholder="Repeat new password">
                        </label>
                        <button class="button dark-btn" type="submit">Reset Admin Password</button>
                        <div class="admin-login-footer">
                            <a href="<?= h($adminUrl) ?>">← Back to Sign In</a>
                        </div>
                    </form>
                <?php else: ?>
                    <form class="card admin-login-card" method="post" action="<?= h($adminUrl) ?>">
                        <p class="eyebrow">Office Bearer Sign In</p>
                        <h2>Access TTIG Secretariat</h2>
                        <p class="muted-copy">Sign in with your TTIG office credentials to review applications and update Internal Office Use records.</p>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="login">
                        <label>
                            <span>Username</span>
                            <input type="text" name="username" required autocomplete="username" placeholder="admin">
                        </label>
                        <label>
                            <span>Password</span>
                            <input type="password" name="password" required autocomplete="current-password" placeholder="Enter admin password">
                        </label>
                        <button class="button dark-btn" type="submit">Sign In to Admin Panel</button>
                        <div class="admin-login-footer">
                            <a href="<?= h($adminUrl) ?>&amp;reset=1">Forgot / Reset Password?</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
            <?php return; ?>
        <?php endif; ?>

        <?php
        $apps = ttigLoadApplications();
        $viewRef = isset($_GET['view']) && is_string($_GET['view']) ? trim($_GET['view']) : '';
        $viewApp = $viewRef !== '' ? ttigFindApplication($viewRef) : null;

        $counts = [
            'total' => count($apps),
            'submitted' => 0,
            'review' => 0,
            'allotted' => 0,
        ];
        foreach ($apps as $a) {
            $st = (string) ($a['office_use']['status'] ?? 'Submitted');
            if ($st === 'Submitted') {
                $counts['submitted']++;
            } elseif (in_array($st, ['Scrutinized', 'Inspected', 'Ratified'], true)) {
                $counts['review']++;
            } elseif ($st === 'Allotted') {
                $counts['allotted']++;
            }
        }
        ?>

        <div class="admin-topbar">
            <div class="admin-user-meta">
                <strong>Signed in as: <?= h((string) $_SESSION['ttig_admin_user']) ?></strong>
                <span><?= $counts['total'] ?> stored applications</span>
            </div>
            <div class="admin-top-actions">
                <?php if ($viewApp): ?>
                    <a class="button outline-dark" href="<?= h($adminUrl) ?>">← All Applications</a>
                    <button class="button dark-btn" type="button" onclick="window.print()">Print Official Form</button>
                <?php else: ?>
                    <a class="button outline-dark" href="<?= h($siteRoot) ?>?page=apply">+ New Application</a>
                    <a class="button outline-dark" href="<?= h($adminUrl) ?>&amp;export=csv">Export CSV</a>
                <?php endif; ?>
                <form method="post" action="<?= h($adminUrl) ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="admin_action" value="logout">
                    <button class="button outline-dark" type="submit">Log Out</button>
                </form>
            </div>
        </div>

        <?php if ($viewApp): ?>
            <?php $office = $viewApp['office_use'] ?? []; ?>
            <div class="admin-detail-grid">
                <div class="admin-sheet-col">
                    <?php renderOfficialApplicationSheet($viewApp, $assetBase, true, $siteRoot); ?>
                </div>

                <aside class="admin-office-col no-print">
                    <form class="card admin-office-form" method="post" action="<?= h($adminUrl) ?>">
                        <p class="eyebrow">Page 5 · Official Action</p>
                        <h2>For Internal Office Use</h2>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="update_office_use">
                        <input type="hidden" name="ref_id" value="<?= h((string) $viewApp['ref_id']) ?>">

                        <label>
                            <span>Status of Membership</span>
                            <select name="status">
                                <?php foreach (ttigStatuses() as $st): ?>
                                    <option value="<?= h($st) ?>"<?= (($office['status'] ?? 'Submitted') === $st) ? ' selected' : '' ?>><?= h($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>
                            <span>Application Scrutinized On</span>
                            <input type="date" name="scrutinized_on" value="<?= h((string) ($office['scrutinized_on'] ?? '')) ?>">
                        </label>

                        <label>
                            <span>Scrutinized By Members</span>
                            <input type="text" name="scrutinized_by" value="<?= h((string) ($office['scrutinized_by'] ?? '')) ?>" placeholder="Names of scrutiny members">
                        </label>

                        <label>
                            <span>Inspected By</span>
                            <input type="text" name="inspected_by" value="<?= h((string) ($office['inspected_by'] ?? '')) ?>" placeholder="Office inspection committee">
                        </label>

                        <label>
                            <span>Membership Ratified by Meeting On</span>
                            <input type="date" name="ratified_on" value="<?= h((string) ($office['ratified_on'] ?? '')) ?>">
                        </label>

                        <label>
                            <span>Membership Allotted (No.)</span>
                            <input type="text" name="membership_no" value="<?= h((string) ($office['membership_no'] ?? '')) ?>" placeholder="e.g. TTIG/MEM/2026/045">
                        </label>

                        <label>
                            <span>Issued Certificate On</span>
                            <input type="date" name="certificate_issued_on" value="<?= h((string) ($office['certificate_issued_on'] ?? '')) ?>">
                        </label>

                        <label>
                            <span>Remarks</span>
                            <textarea name="remarks" rows="3" placeholder="Committee observations or fee confirmation note"><?= h((string) ($office['remarks'] ?? '')) ?></textarea>
                        </label>

                        <button class="button dark-btn" type="submit">Save Office Update</button>
                    </form>

                    <form class="card spaced-top-sm admin-danger-box" method="post" action="<?= h($adminUrl) ?>" onsubmit="return confirm('Delete application <?= h((string) $viewApp['ref_id']) ?> permanently?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="delete_application">
                        <input type="hidden" name="ref_id" value="<?= h((string) $viewApp['ref_id']) ?>">
                        <p class="muted-copy">Need to remove a test or duplicate submission?</p>
                        <button class="button btn-danger" type="submit">Delete Application</button>
                    </form>
                </aside>
            </div>
        <?php else: ?>
            <?php
            $search = trim((string) ($_GET['q'] ?? ''));
            $filterStatus = trim((string) ($_GET['status'] ?? 'All'));
            $filtered = array_filter($apps, static function (array $app) use ($search, $filterStatus): bool {
                $st = (string) ($app['office_use']['status'] ?? 'Submitted');
                if ($filterStatus !== 'All' && $st !== $filterStatus) {
                    return false;
                }
                if ($search === '') {
                    return true;
                }
                $haystack = strtolower(implode(' ', [
                    (string) ($app['ref_id'] ?? ''),
                    (string) ($app['firm_name'] ?? ''),
                    (string) ($app['pan_no'] ?? ''),
                    (string) ($app['gst_no'] ?? ''),
                    (string) ($app['representatives'][0]['name'] ?? ''),
                    (string) ($app['company_phone'] ?? ''),
                ]));
                return str_contains($haystack, strtolower($search));
            });
            ?>

            <div class="admin-kpi-grid">
                <div class="card kpi-card"><small>Total Applications</small><strong><?= $counts['total'] ?></strong></div>
                <div class="card kpi-card"><small>Pending Scrutiny</small><strong><?= $counts['submitted'] ?></strong></div>
                <div class="card kpi-card"><small>In Review / Ratified</small><strong><?= $counts['review'] ?></strong></div>
                <div class="card kpi-card"><small>Allotted Members</small><strong><?= $counts['allotted'] ?></strong></div>
            </div>

            <div class="card admin-filter-bar spaced-top-sm">
                <form class="admin-search-form" method="get" action="<?= h($siteRoot) ?>">
                    <input type="hidden" name="page" value="admin">
                    <?php if ($filterStatus !== 'All'): ?>
                        <input type="hidden" name="status" value="<?= h($filterStatus) ?>">
                    <?php endif; ?>
                    <input type="search" name="q" value="<?= h($search) ?>" placeholder="Search by Firm Name, Ref ID, PAN, GST, or Rep...">
                    <button class="button dark-btn" type="submit">Search</button>
                </form>
                <div class="status-filter-pills">
                    <?php foreach (array_merge(['All'], ttigStatuses()) as $st): ?>
                        <a class="<?= $filterStatus === $st ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>&amp;status=<?= h(rawurlencode($st)) ?><?= $search !== '' ? '&amp;q='.h(rawurlencode($search)) : '' ?>"><?= h($st) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!$filtered): ?>
                <div class="card spaced-top-sm empty-state">
                    <h3>No membership applications found</h3>
                    <p class="muted-copy">Applications submitted through the online PDF-format form will appear here for scrutiny, inspection, and allotment.</p>
                    <a class="button dark-btn" href="<?= h($siteRoot) ?>?page=apply">Open Application Form</a>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap spaced-top-sm">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Ref ID</th>
                                <th>Firm / Company</th>
                                <th>Rep 01 &amp; Contact</th>
                                <th>Office / Staff</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filtered as $app): ?>
                                <?php
                                $st = (string) ($app['office_use']['status'] ?? 'Submitted');
                                $r1 = $app['representatives'][0] ?? [];
                                ?>
                                <tr>
                                    <td data-label="Ref ID">
                                        <strong><?= h((string) ($app['ref_id'] ?? '')) ?></strong>
                                        <small><?= h(substr((string) ($app['submitted_at'] ?? ''), 0, 10)) ?></small>
                                    </td>
                                    <td data-label="Firm / Company">
                                        <strong><?= h((string) ($app['firm_name'] ?? '')) ?></strong>
                                        <small><?= h((string) ($app['business_line'] ?? '')) ?> · PAN: <?= h((string) ($app['pan_no'] ?? '')) ?></small>
                                    </td>
                                    <td data-label="Rep 01 & Contact">
                                        <strong><?= h((string) ($r1['name'] ?? '—')) ?></strong>
                                        <small><?= h((string) ($app['company_phone'] ?? '')) ?></small>
                                    </td>
                                    <td data-label="Office / Staff">
                                        <span><?= h((string) ($app['office_area'] ?? '')) ?> sq. ft.</span>
                                        <small><?= h((string) ($app['full_time_staff'] ?? '')) ?> dedicated staff</small>
                                    </td>
                                    <td data-label="Status">
                                        <span class="status-pill status-<?= h(strtolower($st)) ?>"><?= h($st) ?></span>
                                        <?php if (!empty($app['office_use']['membership_no'])): ?>
                                            <small><?= h((string) $app['office_use']['membership_no']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Action">
                                        <a class="button dark-btn btn-sm" href="<?= h($adminUrl) ?>&amp;view=<?= h(rawurlencode((string) ($app['ref_id'] ?? ''))) ?>">Review / Print</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <section class="admin-security-grid spaced-top-sm">
                <div class="card">
                    <p class="eyebrow">Security · Password</p>
                    <h3>Change Admin Password</h3>
                    <form class="admin-pw-form" method="post" action="<?= h($adminUrl) ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="change_password">
                        <label>
                            <span>Current Password</span>
                            <input type="password" name="current_password" required autocomplete="current-password">
                        </label>
                        <div class="field-row">
                            <label>
                                <span>New Password (min 8 chars)</span>
                                <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
                            </label>
                            <label>
                                <span>Confirm New Password</span>
                                <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
                            </label>
                        </div>
                        <button class="button dark-btn btn-sm" type="submit">Update Password</button>
                    </form>
                </div>

                <div class="card">
                    <p class="eyebrow">Account Recovery</p>
                    <h3>Admin Recovery Key</h3>
                    <p class="muted-copy">Use the Admin Recovery Key on the sign-in page if you ever forget your password. Regenerate below to invalidate the previous recovery key and create a new one.</p>
                    <form method="post" action="<?= h($adminUrl) ?>" class="spaced-top-sm" onsubmit="return confirm('Generate a new Admin Recovery Key? The previous key will stop working.');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="regenerate_recovery_key">
                        <button class="button outline-dark btn-sm" type="submit">Regenerate Recovery Key</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
    <?php
}
