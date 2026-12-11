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

function ttigHandleAdminEarlyActions(string $siteRoot, array $defaultUpdates = [], array $defaultLeadership = [], array $founders = []): array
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
        $mime = ttigDetectMimeType($fullPath);
        if ($mime === '') {
            $mime = 'application/octet-stream';
        }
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
                    'rental_year' => trim((string) ($_POST['rental_year'] ?? '')),
                    'rental_status' => ttigNormalizeRentalStatus((string) ($_POST['rental_status'] ?? 'Outstanding')),
                    'rental_paid' => ttigCleanAmount((string) ($_POST['rental_paid'] ?? '')),
                    'rental_outstanding' => ttigCleanAmount((string) ($_POST['rental_outstanding'] ?? '')),
                    'rental_last_paid_on' => trim((string) ($_POST['rental_last_paid_on'] ?? '')),
                    'rental_remarks' => trim((string) ($_POST['rental_remarks'] ?? '')),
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

    if ($action === 'save_directory_member') {
        $memberId = trim((string) ($_POST['member_id'] ?? ''));
        $founderNum = trim((string) ($_POST['founder_num'] ?? ''));
        $defaultPhoto = trim((string) ($_POST['default_photo'] ?? ''));
        $firmName = trim((string) ($_POST['firm_name'] ?? ''));
        $category = ttigNormalizeDirectoryCategory((string) ($_POST['category'] ?? ''));
        $representative = trim((string) ($_POST['representative'] ?? ''));
        $membershipNo = trim((string) ($_POST['membership_no'] ?? ''));
        $memberSince = trim((string) ($_POST['member_since'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $website = trim((string) ($_POST['website'] ?? ''));
        $dotApproved = (($_POST['dot_approved'] ?? 'No') === 'Yes') ? 'Yes' : 'No';
        $badge = trim((string) ($_POST['badge'] ?? ''));
        $aboutCompany = trim((string) ($_POST['about_company'] ?? ''));
        $rentalYear = trim((string) ($_POST['rental_year'] ?? ''));
        $rentalStatus = ttigNormalizeRentalStatus((string) ($_POST['rental_status'] ?? 'Paid'));
        $rentalPaid = ttigCleanAmount((string) ($_POST['rental_paid'] ?? ''));
        $rentalOutstanding = ttigCleanAmount((string) ($_POST['rental_outstanding'] ?? ''));
        $rentalLastPaidOn = trim((string) ($_POST['rental_last_paid_on'] ?? ''));
        $rentalRemarks = trim((string) ($_POST['rental_remarks'] ?? ''));

        if ($firmName === '') {
            return ['type' => 'error', 'text' => 'Firm / Company Name is required for directory listing.'];
        }

        $members = ttigLoadDirectoryMembers();
        $existingMember = null;
        if ($memberId !== '') {
            foreach ($members as $mItem) {
                if (($mItem['id'] ?? '') === $memberId) {
                    $existingMember = $mItem;
                    break;
                }
            }
        }
        if ($founderNum === '') {
            $founderNum = ttigMatchFounderNum(['firm_name' => $firmName, 'representative' => $representative], $founders);
        }
        if ($existingMember === null) {
            $firmKey = ttigNormFirmKey($firmName);
            foreach ($members as $mItem) {
                if (($founderNum !== '' && ttigMatchFounderNum($mItem, $founders) === $founderNum)
                    || ($firmKey !== '' && ttigNormFirmKey((string) ($mItem['firm_name'] ?? '')) === $firmKey)) {
                    $existingMember = $mItem;
                    $memberId = (string) ($mItem['id'] ?? '');
                    break;
                }
            }
        }

        $logoPath = (string) ($existingMember['logo'] ?? '');
        $photoPath = (string) ($existingMember['photo'] ?? '');
        if ($photoPath === '' && $defaultPhoto !== '' && str_starts_with($defaultPhoto, 'uploads/leadership/')) {
            $photoPath = $defaultPhoto;
        }

        if (isset($_POST['remove_logo']) && $logoPath !== '') {
            if (str_starts_with($logoPath, 'uploads/members/')) {
                ttigDeletePublicFile($logoPath);
            }
            $logoPath = '';
        }
        if (isset($_POST['remove_photo']) && $photoPath !== '') {
            if (str_starts_with($photoPath, 'uploads/members/')) {
                ttigDeletePublicFile($photoPath);
            }
            $photoPath = '';
        }

        $logoUpload = ttigSavePublicImage($_FILES['company_logo'] ?? null, 'members', 'logo');
        if (is_array($logoUpload) && isset($logoUpload['error'])) {
            return ['type' => 'error', 'text' => $logoUpload['error']];
        }
        if (is_array($logoUpload) && isset($logoUpload['path'])) {
            if ($logoPath !== '' && str_starts_with($logoPath, 'uploads/members/')) {
                ttigDeletePublicFile($logoPath);
            }
            $logoPath = $logoUpload['path'];
        }

        $photoUpload = ttigSavePublicImage($_FILES['member_photo'] ?? null, 'members', 'photo');
        if (is_array($photoUpload) && isset($photoUpload['error'])) {
            return ['type' => 'error', 'text' => $photoUpload['error']];
        }
        if (is_array($photoUpload) && isset($photoUpload['path'])) {
            if ($photoPath !== '' && str_starts_with($photoPath, 'uploads/members/')) {
                ttigDeletePublicFile($photoPath);
            }
            $photoPath = $photoUpload['path'];
        }

        $entry = [
            'id' => $memberId !== '' ? $memberId : ttigGenerateMemberId($members),
            'founder_num' => $founderNum,
            'firm_name' => $firmName,
            'category' => $category,
            'representative' => $representative,
            'membership_no' => $membershipNo,
            'member_since' => $memberSince,
            'location' => $location,
            'phone' => $phone,
            'email' => $email,
            'website' => $website,
            'dot_approved' => $dotApproved,
            'badge' => $badge !== '' ? $badge : 'Guild Member',
            'about_company' => $aboutCompany,
            'logo' => $logoPath,
            'photo' => $photoPath,
            'rental_year' => $rentalYear !== '' ? $rentalYear : (date('Y').'–'.substr((string) ((int) date('Y') + 1), -2)),
            'rental_status' => $rentalStatus,
            'rental_paid' => $rentalPaid,
            'rental_outstanding' => $rentalOutstanding,
            'rental_last_paid_on' => $rentalLastPaidOn,
            'rental_remarks' => $rentalRemarks,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $replaced = false;
        if ($memberId !== '') {
            foreach ($members as &$m) {
                if (($m['id'] ?? '') === $memberId) {
                    $m = $entry;
                    $replaced = true;
                    break;
                }
            }
            unset($m);
        }
        if (!$replaced) {
            array_unshift($members, $entry);
        }

        if (ttigSaveDirectoryMembers($members)) {
            $_SESSION['ttig_admin_flash'] = [
                'type' => 'ok',
                'text' => ($replaced ? 'Updated' : 'Added').' directory listing for '.$firmName.'.',
            ];
            header('Location: '.$siteRoot.'?page=admin&tab=directory');
            exit;
        }
        return ['type' => 'error', 'text' => 'Could not save directory member.'];
    }

    if ($action === 'delete_directory_member') {
        $memberId = trim((string) ($_POST['member_id'] ?? ''));
        $members = ttigLoadDirectoryMembers();
        $removed = null;
        foreach ($members as $mItem) {
            if (($mItem['id'] ?? '') === $memberId) {
                $removed = $mItem;
                break;
            }
        }
        $filtered = array_values(array_filter($members, static fn (array $m): bool => ($m['id'] ?? '') !== $memberId));
        if (count($filtered) < count($members) && ttigSaveDirectoryMembers($filtered)) {
            if (is_array($removed)) {
                $remLogo = (string) ($removed['logo'] ?? '');
                $remPhoto = (string) ($removed['photo'] ?? '');
                if (str_starts_with($remLogo, 'uploads/members/')) {
                    ttigDeletePublicFile($remLogo);
                }
                if (str_starts_with($remPhoto, 'uploads/members/')) {
                    ttigDeletePublicFile($remPhoto);
                }
            }
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Removed directory member '.$memberId.'.'];
            header('Location: '.$siteRoot.'?page=admin&tab=directory');
            exit;
        }
        return ['type' => 'error', 'text' => 'Directory member not found or could not be removed.'];
    }

    if ($action === 'save_update') {
        $updId = trim((string) ($_POST['update_id'] ?? ''));
        $type = ttigNormalizeUpdateType((string) ($_POST['type'] ?? 'Notice'));
        $title = trim((string) ($_POST['title'] ?? ''));
        $dateLabel = trim((string) ($_POST['date_label'] ?? ''));
        $rawEventDate = trim((string) ($_POST['event_date'] ?? ''));
        $eventDate = '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawEventDate, $edm) && checkdate((int) $edm[2], (int) $edm[3], (int) $edm[1])) {
            $eventDate = $rawEventDate;
        } elseif ($type === 'Event' && $dateLabel !== '') {
            $eventDate = ttigResolveEventDate(['date_label' => $dateLabel]);
        }
        if ($dateLabel === '' && $eventDate !== '') {
            $tsLabel = strtotime($eventDate);
            if ($tsLabel !== false) {
                $dateLabel = date('d M Y', $tsLabel);
            }
        }
        $venue = trim((string) ($_POST['venue'] ?? ''));
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $content = trim((string) ($_POST['content'] ?? ''));
        $targetPage = trim((string) ($_POST['target_page'] ?? ''));
        $targetLabel = trim((string) ($_POST['target_label'] ?? ''));
        $pinned = isset($_POST['pinned']);
        $published = (($_POST['published'] ?? '1') === '1');

        if ($title === '' || $summary === '') {
            return ['type' => 'error', 'text' => 'Title and Short Summary are required for a notice, post, news item, or event.'];
        }

        $updates = ttigLoadUpdates($defaultUpdates);
        $existingUpd = null;
        if ($updId !== '') {
            foreach ($updates as $uRow) {
                if (($uRow['id'] ?? '') === $updId) {
                    $existingUpd = $uRow;
                    break;
                }
            }
        }

        $thumbPath = (string) ($existingUpd['thumbnail'] ?? '');
        $thumbUpload = ttigSavePublicImage($_FILES['thumbnail'] ?? null, 'updates', 'thumb');
        if (is_array($thumbUpload) && isset($thumbUpload['error'])) {
            return ['type' => 'error', 'text' => $thumbUpload['error']];
        }
        if (is_array($thumbUpload) && isset($thumbUpload['path'])) {
            if ($thumbPath !== '') {
                ttigDeletePublicFile($thumbPath);
            }
            $thumbPath = $thumbUpload['path'];
        }

        $removePhotos = array_map('strval', (array) ($_POST['remove_photos'] ?? []));
        $keptPhotos = [];
        foreach ((array) ($existingUpd['photos'] ?? []) as $oldPhoto) {
            $oldPhotoStr = (string) $oldPhoto;
            if (in_array($oldPhotoStr, $removePhotos, true)) {
                ttigDeletePublicFile($oldPhotoStr);
            } elseif ($oldPhotoStr !== '') {
                $keptPhotos[] = $oldPhotoStr;
            }
        }

        $batchUpload = ttigSavePublicImageBatch($_FILES['photos'] ?? null, 'updates', 'photo');
        if (!empty($batchUpload['errors'])) {
            return ['type' => 'error', 'text' => $batchUpload['errors'][0]];
        }
        $allPhotos = array_values(array_unique(array_merge($keptPhotos, $batchUpload['paths'])));
        if ($thumbPath === '' && !empty($allPhotos)) {
            $thumbPath = $allPhotos[0];
        }

        $entry = [
            'id' => $updId !== '' ? $updId : ttigGenerateUpdateId($updates),
            'type' => $type,
            'title' => $title,
            'date_label' => $dateLabel !== '' ? $dateLabel : date('d M Y'),
            'event_date' => $eventDate,
            'venue' => $venue,
            'summary' => $summary,
            'content' => $content !== '' ? $content : $summary,
            'thumbnail' => $thumbPath,
            'photos' => $allPhotos,
            'target_page' => $targetPage,
            'target_label' => $targetLabel,
            'pinned' => $pinned,
            'published' => $published,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $replaced = false;
        if ($updId !== '') {
            foreach ($updates as &$item) {
                if (($item['id'] ?? '') === $updId) {
                    $item = $entry;
                    $replaced = true;
                    break;
                }
            }
            unset($item);
        }
        if (!$replaced) {
            array_unshift($updates, $entry);
        }

        if (ttigSaveUpdates($updates)) {
            $_SESSION['ttig_admin_flash'] = [
                'type' => 'ok',
                'text' => ($replaced ? 'Updated ' : 'Published ').strtolower($type).': '.$title.'.',
            ];
            header('Location: '.$siteRoot.'?page=admin&tab=updates');
            exit;
        }
        return ['type' => 'error', 'text' => 'Could not save notice/update.'];
    }

    if ($action === 'delete_update') {
        $updId = trim((string) ($_POST['update_id'] ?? ''));
        $updates = ttigLoadUpdates($defaultUpdates);
        $removedUpd = null;
        foreach ($updates as $uRow) {
            if (($uRow['id'] ?? '') === $updId) {
                $removedUpd = $uRow;
                break;
            }
        }
        $filtered = array_values(array_filter($updates, static fn (array $u): bool => ($u['id'] ?? '') !== $updId));
        if (count($filtered) < count($updates) && ttigSaveUpdates($filtered)) {
            if (is_array($removedUpd)) {
                ttigDeletePublicFile((string) ($removedUpd['thumbnail'] ?? ''));
                foreach ((array) ($removedUpd['photos'] ?? []) as $pPath) {
                    ttigDeletePublicFile((string) $pPath);
                }
            }
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Deleted update '.$updId.'.'];
            header('Location: '.$siteRoot.'?page=admin&tab=updates');
            exit;
        }
        return ['type' => 'error', 'text' => 'Update not found or could not be deleted.'];
    }

    if ($action === 'save_leader') {
        $leaderId = trim((string) ($_POST['leader_id'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $role = trim((string) ($_POST['role'] ?? ''));
        $firm = trim((string) ($_POST['firm'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $rawGroup = trim((string) ($_POST['group'] ?? 'Founding Leadership & Managing Committee'));
        $group = str_contains(strtolower($rawGroup), 'executive')
            ? 'Executive Leadership / Office Bearers'
            : 'Founding Leadership & Managing Committee';
        $initials = trim((string) ($_POST['initials'] ?? ''));
        if ($initials === '' && $name !== '') {
            $parts = preg_split('/\s+/', preg_replace('/^(Mr|Mrs|Ms|Dr)\.?\s+/i', '', $name) ?? $name) ?: [];
            $initials = strtoupper(substr((string) ($parts[0] ?? 'T'), 0, 1).substr((string) ($parts[count($parts) - 1] ?? 'T'), 0, 1));
        }

        if ($name === '' || $role === '') {
            return ['type' => 'error', 'text' => 'Name and Role / Designation are required for a leadership member.'];
        }

        $leaders = ttigLoadLeadershipRows($defaultLeadership);
        $existingLeader = null;
        if ($leaderId !== '') {
            foreach ($leaders as $lItem) {
                if (($lItem['id'] ?? '') === $leaderId) {
                    $existingLeader = $lItem;
                    break;
                }
            }
        }

        $photoPath = (string) ($existingLeader['photo'] ?? '');
        if (isset($_POST['remove_leader_photo']) && $photoPath !== '') {
            ttigDeletePublicFile($photoPath);
            $photoPath = '';
        }

        $photoUpload = ttigSavePublicImage($_FILES['leader_photo'] ?? null, 'leadership', 'leader');
        if (is_array($photoUpload) && isset($photoUpload['error'])) {
            return ['type' => 'error', 'text' => $photoUpload['error']];
        }
        if (is_array($photoUpload) && isset($photoUpload['path'])) {
            if ($photoPath !== '') {
                ttigDeletePublicFile($photoPath);
            }
            $photoPath = $photoUpload['path'];
        }

        $entry = [
            'id' => $leaderId !== '' ? $leaderId : ttigGenerateLeaderId($leaders),
            'group' => $group,
            'name' => $name,
            'role' => $role,
            'firm' => $firm,
            'phone' => $phone,
            'initials' => $initials !== '' ? $initials : 'TT',
            'photo' => $photoPath,
        ];

        $replaced = false;
        if ($leaderId !== '') {
            foreach ($leaders as &$lRow) {
                if (($lRow['id'] ?? '') === $leaderId) {
                    $lRow = $entry;
                    $replaced = true;
                    break;
                }
            }
            unset($lRow);
        }
        if (!$replaced) {
            $leaders[] = $entry;
        }

        if (ttigSaveLeadershipRows($leaders)) {
            $_SESSION['ttig_admin_flash'] = [
                'type' => 'ok',
                'text' => ($replaced ? 'Updated ' : 'Added ').'leadership profile for '.$name.'.',
            ];
            header('Location: '.$siteRoot.'?page=admin&tab=leadership');
            exit;
        }
        return ['type' => 'error', 'text' => 'Could not save leadership profile.'];
    }

    if ($action === 'delete_leader') {
        $leaderId = trim((string) ($_POST['leader_id'] ?? ''));
        $leaders = ttigLoadLeadershipRows($defaultLeadership);
        $removedLeader = null;
        foreach ($leaders as $lRow) {
            if (($lRow['id'] ?? '') === $leaderId) {
                $removedLeader = $lRow;
                break;
            }
        }
        $filtered = array_values(array_filter($leaders, static fn (array $l): bool => ($l['id'] ?? '') !== $leaderId));
        if (count($filtered) < count($leaders) && ttigSaveLeadershipRows($filtered)) {
            if (is_array($removedLeader)) {
                ttigDeletePublicFile((string) ($removedLeader['photo'] ?? ''));
            }
            $_SESSION['ttig_admin_flash'] = ['type' => 'ok', 'text' => 'Removed leadership member '.$leaderId.'.'];
            header('Location: '.$siteRoot.'?page=admin&tab=leadership');
            exit;
        }
        return ['type' => 'error', 'text' => 'Leadership member not found or could not be removed.'];
    }

    return $flash;
}

function ttigRenderAdminPage(string $siteRoot, string $assetBase, array $flash, array $directoryCategories = [], array $defaultUpdates = [], array $updateTypes = [], array $founders = [], array $defaultLeadership = []): void
{
    $csrf = ttigCsrfToken();
    $adminUrl = $siteRoot.'?page=admin';

    if (!ttigAdminAuthCheck()):
        $isResetMode = isset($_GET['reset']) || (($_POST['admin_action'] ?? '') === 'reset_password');
        ?>
        <section class="admin-auth-page">
            <div class="admin-auth-shell">
                <aside class="admin-auth-aside" style="--auth-img: url('<?= h($assetBase) ?>ttig-conference.jpg')">
                    <div class="admin-auth-aside-inner">
                        <a class="admin-brand-pill" href="<?= h($siteRoot) ?>">
                            <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Crest" width="46" height="42">
                            <span>
                                <strong>TTIG Secretariat</strong>
                                <small>Tourist Trade Interest Guild · Est. 2012</small>
                            </span>
                        </a>
                        <div class="admin-auth-copy">
                            <p class="eyebrow">Internal Office Portal</p>
                            <h1>Executive Administration &amp; Scrutiny Desk</h1>
                            <p>Manage membership applications, Page 5 office scrutiny records, the public Member Directory, and official guild circulars.</p>
                        </div>
                        <ul class="admin-auth-highlights">
                            <li>Review &amp; ratify applications with printable PDF sheets</li>
                            <li>Sync allotted firms directly to the Public Directory</li>
                            <li>Publish circulars, news, and industry events</li>
                        </ul>
                        <a class="admin-back-link" href="<?= h($siteRoot) ?>">← Return to Public Website</a>
                    </div>
                </aside>

                <div class="admin-auth-main">
                    <?php if (!empty($flash['text'])): ?>
                        <div class="admin-flash is-<?= h($flash['type'] === 'ok' ? 'ok' : 'error') ?>" role="status">
                            <?= h($flash['text']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($isResetMode): ?>
                        <form class="admin-login-card" method="post" action="<?= h($adminUrl) ?>&amp;reset=1">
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
                                <a href="<?= h($siteRoot) ?>">Public Site ↗</a>
                            </div>
                        </form>
                    <?php else: ?>
                        <form class="admin-login-card" method="post" action="<?= h($adminUrl) ?>">
                            <p class="eyebrow">Office Bearer Sign In</p>
                            <h2>Welcome back</h2>
                            <p class="muted-copy">Sign in with your TTIG Secretariat credentials to continue.</p>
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
                            <button class="button dark-btn" type="submit">Sign In to Portal</button>
                            <div class="admin-login-footer">
                                <a href="<?= h($adminUrl) ?>&amp;reset=1">Forgot / Reset Password?</a>
                                <a href="<?= h($siteRoot) ?>">Public Site ↗</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php return;
    endif;

    $apps = ttigLoadApplications();
    $dirMembers = ttigLoadDirectoryMembers();
    $updatesList = ttigLoadUpdates($defaultUpdates);
    $leaderRows = ttigLoadLeadershipRows($defaultLeadership);
    $rawTab = (string) ($_GET['tab'] ?? '');
    $activeTab = in_array($rawTab, ['directory', 'updates', 'leadership', 'security'], true) ? $rawTab : 'applications';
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

    $workspaceTitle = 'Membership Applications';
    $workspaceSubtitle = 'Review online submissions, verify eligibility, and allot membership numbers.';
    if ($viewApp) {
        $workspaceTitle = 'Application Review · '.(string) ($viewApp['ref_id'] ?? '');
        $workspaceSubtitle = (string) ($viewApp['firm_name'] ?? '').' — Page 5 Internal Office Use & Printable Sheet';
    } elseif ($activeTab === 'directory') {
        $workspaceTitle = 'Membership Directory';
        $workspaceSubtitle = 'Manage existing guild firms synced to the public directory alongside allotted members.';
    } elseif ($activeTab === 'updates') {
        $workspaceTitle = 'Notices, News & Events';
        $workspaceSubtitle = 'Publish circulars, announcements, and industry events to the public website.';
    } elseif ($activeTab === 'leadership') {
        $workspaceTitle = 'Leadership & Photographs';
        $workspaceSubtitle = 'Upload photographs and manage Office Bearers (Chairman, Vice Chairman, General Secretary, Joint Secretary, Treasurer) and Managing Committee.';
    } elseif ($activeTab === 'security') {
        $workspaceTitle = 'Security & Account Recovery';
        $workspaceSubtitle = 'Update your Secretariat password or regenerate the offline Admin Recovery Key.';
    }
    ?>
    <div class="admin-shell">
        <aside class="admin-sidebar no-print" aria-label="Admin Navigation">
            <div class="admin-sidebar-brand">
                <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Crest" width="42" height="38">
                <div>
                    <strong>TTIG Secretariat</strong>
                    <small>Executive Portal</small>
                </div>
            </div>

            <nav class="admin-side-nav">
                <a class="<?= ($activeTab === 'applications' && !$viewApp) || $viewApp ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>">
                    <span>Applications</span>
                    <span class="nav-count"><?= $counts['total'] ?></span>
                </a>
                <a class="<?= $activeTab === 'directory' && !$viewApp ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>&amp;tab=directory">
                    <span>Directory</span>
                    <span class="nav-count"><?= count($dirMembers) ?></span>
                </a>
                <a class="<?= $activeTab === 'updates' && !$viewApp ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>&amp;tab=updates">
                    <span>Notices &amp; Events</span>
                    <span class="nav-count"><?= count($updatesList) ?></span>
                </a>
                <a class="<?= $activeTab === 'leadership' && !$viewApp ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>&amp;tab=leadership">
                    <span>Leadership</span>
                    <span class="nav-count"><?= count($leaderRows) ?></span>
                </a>
                <a class="<?= $activeTab === 'security' && !$viewApp ? 'is-active' : '' ?>" href="<?= h($adminUrl) ?>&amp;tab=security">
                    <span>Security &amp; Reset</span>
                </a>
            </nav>

            <div class="admin-side-links">
                <p class="side-section-label">Public Shortcuts</p>
                <a href="<?= h($siteRoot) ?>?page=apply">+ New Application Form ↗</a>
                <a href="<?= h(pageUrl($siteRoot, 'directory')) ?>">Public Directory ↗</a>
                <a href="<?= h(pageUrl($siteRoot, 'updates')) ?>">Public Updates ↗</a>
                <a href="<?= h($siteRoot) ?>">← Back to Public Site</a>
            </div>

            <div class="admin-sidebar-user">
                <div>
                    <small>Signed in officer</small>
                    <strong><?= h((string) $_SESSION['ttig_admin_user']) ?></strong>
                </div>
                <form method="post" action="<?= h($adminUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="admin_action" value="logout">
                    <button class="admin-logout-btn" type="submit">Log Out</button>
                </form>
            </div>
        </aside>

        <div class="admin-workspace">
            <header class="admin-workspace-head no-print">
                <div>
                    <p class="eyebrow">TTIG Kashmir · Boulevard Road, Srinagar</p>
                    <h1><?= h($workspaceTitle) ?></h1>
                    <p class="muted-copy"><?= h($workspaceSubtitle) ?></p>
                </div>
                <div class="admin-head-actions">
                    <?php if ($viewApp): ?>
                        <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>">← All Applications</a>
                        <button class="button dark-btn btn-sm" type="button" onclick="window.print()">Print Official Sheet</button>
                    <?php elseif ($activeTab === 'directory'): ?>
                        <a class="button dark-btn btn-sm admin-mobile-jump" href="#admin-editor">+ Add / Edit Member ↓</a>
                        <a class="button outline-dark btn-sm" href="<?= h(pageUrl($siteRoot, 'directory')) ?>">View Public Directory ↗</a>
                    <?php elseif ($activeTab === 'updates'): ?>
                        <a class="button dark-btn btn-sm admin-mobile-jump" href="#admin-editor">+ Add / Edit Update ↓</a>
                        <a class="button outline-dark btn-sm" href="<?= h(pageUrl($siteRoot, 'updates')) ?>">View Public Updates ↗</a>
                    <?php elseif ($activeTab === 'leadership'): ?>
                        <a class="button dark-btn btn-sm admin-mobile-jump" href="#admin-editor">+ Add / Edit Leader ↓</a>
                        <a class="button outline-dark btn-sm" href="<?= h(pageUrl($siteRoot, 'leadership')) ?>">View Public Leadership ↗</a>
                    <?php elseif ($activeTab === 'applications'): ?>
                        <a class="button outline-dark btn-sm" href="<?= h($siteRoot) ?>?page=apply">+ New Application</a>
                        <a class="button dark-btn btn-sm" href="<?= h($adminUrl) ?>&amp;export=csv">Export CSV ↓</a>
                    <?php endif; ?>
                </div>
            </header>

            <div class="admin-workspace-body">
                <?php if (!empty($flash['text'])): ?>
                    <div class="admin-flash is-<?= h($flash['type'] === 'ok' ? 'ok' : 'error') ?> no-print" role="status">
                        <?= h($flash['text']) ?>
                    </div>
                <?php endif; ?>

        <?php if ($activeTab === 'updates' && !$viewApp): ?>
            <?php
            $editUpdId = trim((string) ($_GET['edit_update'] ?? ''));
            $editUpd = null;
            if ($editUpdId !== '') {
                foreach ($updatesList as $uItem) {
                    if (($uItem['id'] ?? '') === $editUpdId) {
                        $editUpd = $uItem;
                        break;
                    }
                }
            }
            $typeOptions = $updateTypes ?: ['Notice', 'Post', 'News', 'Event'];
            $linkPages = [
                '' => 'None',
                'apply' => 'Apply Online Form',
                'membership' => 'Membership Page',
                'directory' => 'Membership Directory',
                'activities' => 'Our Work & Roadmap',
                'about' => 'About TTIG',
                'contact' => 'Contact Office',
            ];
            ?>
            <div class="admin-detail-grid">
                <div>
                    <?php if (!$updatesList): ?>
                        <div class="card empty-state">
                            <h3>No notices, posts, news, or events yet</h3>
                            <p class="muted-copy">Publish your first notice, post, news item, or event using the form.</p>
                        </div>
                    <?php else: ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Type &amp; Date</th>
                                        <th>Title &amp; Summary</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($updatesList as $uItem): ?>
                                        <?php $uType = ttigNormalizeUpdateType((string) ($uItem['type'] ?? 'Notice')); ?>
                                        <tr>
                                            <td data-label="Type & Date">
                                                <span class="update-type-pill update-type-<?= h(strtolower($uType)) ?>"><?= h($uType) ?></span>
                                                <small><?= h((string) ($uItem['date_label'] ?? '')) ?></small>
                                                <?php $resolvedCalDate = ttigResolveEventDate($uItem); ?>
                                                <?php if ($resolvedCalDate !== ''): ?>
                                                    <small>Calendar: <?= h($resolvedCalDate) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Title & Summary">
                                                <strong><?= h((string) ($uItem['title'] ?? '')) ?></strong>
                                                <small><?= h(mb_strimwidth((string) ($uItem['summary'] ?? ''), 0, 110, '…')) ?></small>
                                            </td>
                                            <td data-label="Status">
                                                <span class="status-pill <?= (($uItem['published'] ?? true) !== false) ? 'status-allotted' : 'status-rejected' ?>"><?= (($uItem['published'] ?? true) !== false) ? 'Published' : 'Draft' ?></span>
                                                <?php if (!empty($uItem['pinned'])): ?>
                                                    <small>Pinned</small>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Actions">
                                                <div class="admin-row-actions">
                                                    <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>&amp;tab=updates&amp;edit_update=<?= h(rawurlencode((string) ($uItem['id'] ?? ''))) ?>#admin-editor">Edit</a>
                                                    <form method="post" action="<?= h($adminUrl) ?>" class="inline-form" onsubmit="return confirm('Delete this <?= h(strtolower($uType)) ?>?');">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                        <input type="hidden" name="admin_action" value="delete_update">
                                                        <input type="hidden" name="update_id" value="<?= h((string) ($uItem['id'] ?? '')) ?>">
                                                        <button class="button btn-danger btn-sm" type="submit">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <aside id="admin-editor">
                    <form class="card admin-office-form" method="post" action="<?= h($adminUrl) ?>" enctype="multipart/form-data">
                        <p class="eyebrow"><?= $editUpd ? 'Edit Update' : 'Publish Update' ?></p>
                        <h2><?= $editUpd ? 'Update Notice / Event' : 'Add Notice, News or Event' ?></h2>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="save_update">
                        <input type="hidden" name="update_id" value="<?= h((string) ($editUpd['id'] ?? '')) ?>">

                        <div class="field-row">
                            <label>
                                <span>Type *</span>
                                <select name="type" required>
                                    <?php foreach ($typeOptions as $tOpt): ?>
                                        <option value="<?= h($tOpt) ?>"<?= (($editUpd['type'] ?? 'Notice') === $tOpt) ? ' selected' : '' ?>><?= h($tOpt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Date / Label</span>
                                <input type="text" name="date_label" value="<?= h((string) ($editUpd['date_label'] ?? '')) ?>" placeholder="e.g. 15 Dec 2026">
                            </label>
                        </div>

                        <label>
                            <span>Event Calendar Date (Optional — pins to Event Calendar Widget)</span>
                            <input type="date" name="event_date" value="<?= h(is_array($editUpd) ? ttigResolveEventDate($editUpd) : '') ?>">
                        </label>

                        <label>
                            <span>Headline / Title *</span>
                            <input type="text" name="title" required value="<?= h((string) ($editUpd['title'] ?? '')) ?>" placeholder="e.g. Annual General Body Meeting">
                        </label>

                        <label>
                            <span>Venue / Reference (Optional)</span>
                            <input type="text" name="venue" value="<?= h((string) ($editUpd['venue'] ?? '')) ?>" placeholder="e.g. Boulevard Road, Srinagar">
                        </label>

                        <label>
                            <span>Short Summary (Home Slider &amp; Card Excerpt) *</span>
                            <textarea name="summary" rows="3" required placeholder="Brief 1-2 sentence summary shown on Home slider and cards..."><?= h((string) ($editUpd['summary'] ?? '')) ?></textarea>
                        </label>

                        <label>
                            <span>Full Post Content (Displayed on Complete Post Page)</span>
                            <textarea name="content" rows="5" placeholder="Write the complete notice, article, or event report..."><?= h((string) ($editUpd['content'] ?? '')) ?></textarea>
                        </label>

                        <label>
                            <span>Thumbnail Picture (JPG / PNG / WEBP)</span>
                            <input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp">
                        </label>
                        <?php if (!empty($editUpd['thumbnail'])): ?>
                            <div class="admin-thumb-preview">
                                <img src="<?= h($siteRoot.ltrim((string) $editUpd['thumbnail'], '/')) ?>" alt="Current thumbnail">
                                <small>Current thumbnail (upload a new image to replace)</small>
                            </div>
                        <?php endif; ?>

                        <label>
                            <span>Post Photographs Gallery (Multiple JPG / PNG / WEBP)</span>
                            <input type="file" name="photos[]" accept=".jpg,.jpeg,.png,.webp" multiple>
                        </label>
                        <?php if (!empty($editUpd['photos'])): ?>
                            <div class="admin-gallery-manage">
                                <small>Existing photographs (tick to remove):</small>
                                <div class="admin-gallery-thumbs">
                                    <?php foreach ((array) $editUpd['photos'] as $pItem): ?>
                                        <label class="admin-gallery-thumb">
                                            <img src="<?= h($siteRoot.ltrim((string) $pItem, '/')) ?>" alt="Post photograph">
                                            <span><input type="checkbox" name="remove_photos[]" value="<?= h((string) $pItem) ?>"> Remove</span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="field-row">
                            <label>
                                <span>Link to Page (Optional)</span>
                                <select name="target_page">
                                    <?php foreach ($linkPages as $lpKey => $lpLabel): ?>
                                        <option value="<?= h($lpKey) ?>"<?= (($editUpd['target_page'] ?? '') === $lpKey) ? ' selected' : '' ?>><?= h($lpLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Link Label</span>
                                <input type="text" name="target_label" value="<?= h((string) ($editUpd['target_label'] ?? '')) ?>" placeholder="e.g. Read More">
                            </label>
                        </div>

                        <div class="field-row">
                            <label>
                                <span>Visibility</span>
                                <select name="published">
                                    <option value="1"<?= (($editUpd['published'] ?? true) !== false) ? ' selected' : '' ?>>Published</option>
                                    <option value="0"<?= (($editUpd['published'] ?? true) === false) ? ' selected' : '' ?>>Draft (Hidden)</option>
                                </select>
                            </label>
                            <label class="inline-check" style="align-self:end; padding-bottom:.45rem;">
                                <input type="checkbox" name="pinned" value="1"<?= !empty($editUpd['pinned']) ? ' checked' : '' ?>>
                                <span>Pin to top</span>
                            </label>
                        </div>

                        <div class="actions" style="margin-top:.35rem;">
                            <button class="button dark-btn" type="submit"><?= $editUpd ? 'Save Changes' : 'Publish Update' ?></button>
                            <?php if ($editUpd): ?>
                                <a class="button outline-dark" href="<?= h($adminUrl) ?>&amp;tab=updates">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </aside>
            </div>
        <?php elseif ($activeTab === 'directory' && !$viewApp): ?>
            <?php
            $editId = trim((string) ($_GET['edit_member'] ?? ''));
            $editMember = null;
            if ($editId !== '') {
                foreach ($dirMembers as $dm) {
                    if (($dm['id'] ?? '') === $editId) {
                        $editMember = $dm;
                        break;
                    }
                }
            } elseif (isset($_GET['prefill_founder']) && is_numeric($_GET['prefill_founder'])) {
                $fIdx = (int) $_GET['prefill_founder'];
                if (isset($founders[$fIdx])) {
                    $fRow = $founders[$fIdx];
                    $targetFounderNum = (string) ($fRow['num'] ?? '');
                    foreach ($dirMembers as $dm) {
                        if ($targetFounderNum !== '' && ttigMatchFounderNum($dm, $founders) === $targetFounderNum) {
                            $editMember = $dm;
                            break;
                        }
                    }
                    if (!$editMember) {
                        $editMember = [
                            'id' => '',
                            'founder_num' => $targetFounderNum,
                            'firm_name' => (string) ($fRow['firm'] ?? ''),
                            'category' => 'Travel Agents & Tour Operators',
                            'representative' => (string) ($fRow['name'] ?? ''),
                            'membership_no' => '',
                            'member_since' => '2012',
                            'location' => 'Jammu & Kashmir',
                            'phone' => '',
                            'email' => '',
                            'website' => '',
                            'dot_approved' => 'Yes',
                            'badge' => (string) ($fRow['role'] ?? 'Founding Member'),
                            'about_company' => (string) ($fRow['about_company'] ?? ''),
                            'logo' => (string) ($fRow['logo'] ?? ''),
                            'photo' => (string) ($fRow['photo'] ?? ''),
                            'rental_year' => date('Y').'–'.substr((string) ((int) date('Y') + 1), -2),
                            'rental_status' => 'Paid',
                            'rental_paid' => '5000',
                            'rental_outstanding' => '0',
                            'rental_last_paid_on' => '',
                            'rental_remarks' => '',
                        ];
                    }
                }
            }
            $handledFounderNums = [];
            foreach ($dirMembers as $dm) {
                $fMatch = ttigMatchFounderNum($dm, $founders);
                if ($fMatch !== '') {
                    $handledFounderNums[$fMatch] = true;
                }
            }
            $pendingFounders = [];
            foreach ($founders as $fIdx => $fRow) {
                $fNum = trim((string) ($fRow['num'] ?? ''));
                if ($fNum !== '' && !isset($handledFounderNums[$fNum])) {
                    $pendingFounders[$fIdx] = $fRow;
                }
            }
            $catOptions = $directoryCategories ?: [
                'Travel Agents & Tour Operators',
                'Hotels, Houseboats & Resorts',
                'Handicrafts & Dry Fruits',
                'Transport & Aviation',
                'Other Tourism Services',
            ];
            $rentalOptions = ttigRentalStatuses();
            $defaultRentalYear = date('Y').'–'.substr((string) ((int) date('Y') + 1), -2);
            ?>
            <div class="notice" style="margin-bottom:1.35rem;">
                <strong>Public Membership Directory Sync:</strong> The public <a href="<?= h(pageUrl($siteRoot, 'directory')) ?>">Membership Directory</a> automatically lists all 4 Founding Member firms, all online applications marked <strong>Allotted</strong> (<?= $counts['allotted'] ?>), and any members added below.
                <?php if ($pendingFounders): ?>
                    <div class="spaced-top-xs" style="display:flex; flex-wrap:wrap; gap:.45rem; align-items:center;">
                        <small style="font-weight:600; color:var(--ink-soft);">Customize Founding Profile / Yearly Rentals:</small>
                        <?php foreach ($pendingFounders as $fIdx => $fRow): ?>
                            <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>&amp;tab=directory&amp;prefill_founder=<?= (int) $fIdx ?>#admin-editor">Edit <?= h((string) $fRow['firm']) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="admin-detail-grid">
                <div>
                    <?php if (!$dirMembers): ?>
                        <div class="card empty-state">
                            <h3>No custom directory entries yet</h3>
                            <p class="muted-copy">Use the form (or click a Founding Member button above) to upload logos, member photos, company info, and paid / outstanding yearly rentals.</p>
                        </div>
                    <?php else: ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Firm &amp; Category</th>
                                        <th>Representative</th>
                                        <th>Yearly Rental</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dirMembers as $dm): ?>
                                        <?php
                                        $rStatus = ttigNormalizeRentalStatus((string) ($dm['rental_status'] ?? 'Secretariat Ledger'));
                                        $rPaidStr = ttigFormatInr((string) ($dm['rental_paid'] ?? ''));
                                        $rDueStr = ttigFormatInr((string) ($dm['rental_outstanding'] ?? ''));
                                        ?>
                                        <tr>
                                            <td data-label="Firm & Category">
                                                <strong><?= h((string) ($dm['firm_name'] ?? '')) ?></strong>
                                                <small><?= h((string) ($dm['category'] ?? '')) ?><?= !empty($dm['badge']) ? ' · '.h((string) $dm['badge']) : '' ?></small>
                                            </td>
                                            <td data-label="Representative">
                                                <strong><?= h((string) (($dm['representative'] ?? '') ?: '—')) ?></strong>
                                                <small><?= h((string) (($dm['membership_no'] ?? '') ?: (($dm['location'] ?? '') ?: 'Jammu & Kashmir'))) ?></small>
                                            </td>
                                            <td data-label="Yearly Rental">
                                                <span class="rental-pill is-<?= h(strtolower(str_replace(' ', '-', $rStatus))) ?>"><?= h($rStatus) ?></span>
                                                <small>Paid: <?= h($rPaidStr) ?> · Due: <?= h($rDueStr) ?></small>
                                            </td>
                                            <td data-label="Actions">
                                                <div class="admin-row-actions">
                                                    <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>&amp;tab=directory&amp;edit_member=<?= h(rawurlencode((string) $dm['id'])) ?>#admin-editor">Edit</a>
                                                    <form method="post" action="<?= h($adminUrl) ?>" class="inline-form" onsubmit="return confirm('Remove <?= h((string) $dm['firm_name']) ?> from the directory?');">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                        <input type="hidden" name="admin_action" value="delete_directory_member">
                                                        <input type="hidden" name="member_id" value="<?= h((string) $dm['id']) ?>">
                                                        <button class="button btn-danger btn-sm" type="submit">Remove</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <aside id="admin-editor">
                    <form class="card admin-office-form" method="post" action="<?= h($adminUrl) ?>" enctype="multipart/form-data">
                        <p class="eyebrow"><?= !empty($editMember['id']) ? 'Edit Listing' : 'Add / Customize Member' ?></p>
                        <h2><?= !empty($editMember['id']) ? 'Update Directory Entry' : (!empty($editMember) ? 'Customize Founding Profile' : 'Add to Directory') ?></h2>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="save_directory_member">
                        <input type="hidden" name="member_id" value="<?= h((string) ($editMember['id'] ?? '')) ?>">
                        <input type="hidden" name="founder_num" value="<?= h((string) ($editMember['founder_num'] ?? '')) ?>">
                        <input type="hidden" name="default_photo" value="<?= h((string) ($editMember['photo'] ?? '')) ?>">

                        <label>
                            <span>Firm / Company Name *</span>
                            <input type="text" name="firm_name" required value="<?= h((string) ($editMember['firm_name'] ?? '')) ?>" placeholder="M/s ...">
                        </label>

                        <label>
                            <span>Trade Category *</span>
                            <select name="category" required>
                                <?php foreach ($catOptions as $catOpt): ?>
                                    <option value="<?= h($catOpt) ?>"<?= (($editMember['category'] ?? '') === $catOpt) ? ' selected' : '' ?>><?= h($catOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <div class="field-row">
                            <label>
                                <span>Company Logo (JPG / PNG / WEBP)</span>
                                <input type="file" name="company_logo" accept=".jpg,.jpeg,.png,.webp">
                            </label>
                            <label>
                                <span>Member Photo (JPG / PNG / WEBP)</span>
                                <input type="file" name="member_photo" accept=".jpg,.jpeg,.png,.webp">
                            </label>
                        </div>
                        <?php if (!empty($editMember['logo']) || !empty($editMember['photo'])): ?>
                            <div class="admin-thumb-preview">
                                <?php if (!empty($editMember['logo'])): ?>
                                    <label class="admin-thumb-item">
                                        <img src="<?= h($siteRoot.ltrim((string) $editMember['logo'], '/')) ?>" alt="Current logo">
                                        <span><input type="checkbox" name="remove_logo" value="1"> Remove logo</span>
                                    </label>
                                <?php endif; ?>
                                <?php if (!empty($editMember['photo'])): ?>
                                    <label class="admin-thumb-item">
                                        <img src="<?= h($siteRoot.ltrim((string) $editMember['photo'], '/')) ?>" alt="Current member photo" style="border-radius:999px;">
                                        <span><input type="checkbox" name="remove_photo" value="1"> Remove photo</span>
                                    </label>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <label>
                            <span>About Company (Public Profile Description)</span>
                            <textarea name="about_company" rows="3" placeholder="Brief overview of services, specialties, and heritage..."><?= h((string) ($editMember['about_company'] ?? '')) ?></textarea>
                        </label>

                        <label>
                            <span>Authorised Representative</span>
                            <input type="text" name="representative" value="<?= h((string) ($editMember['representative'] ?? '')) ?>" placeholder="Name of proprietor / director">
                        </label>

                        <div class="field-row">
                            <label>
                                <span>Membership No.</span>
                                <input type="text" name="membership_no" value="<?= h((string) ($editMember['membership_no'] ?? '')) ?>" placeholder="e.g. TTIG/MEM/045">
                            </label>
                            <label>
                                <span>Member Since</span>
                                <input type="text" name="member_since" value="<?= h((string) ($editMember['member_since'] ?? '')) ?>" placeholder="e.g. 2015">
                            </label>
                        </div>

                        <label>
                            <span>Office Location / Address</span>
                            <input type="text" name="location" value="<?= h((string) ($editMember['location'] ?? '')) ?>" placeholder="e.g. Boulevard Road, Srinagar">
                        </label>

                        <div class="field-row">
                            <label>
                                <span>Phone</span>
                                <input type="tel" name="phone" value="<?= h((string) ($editMember['phone'] ?? '')) ?>" placeholder="+91 ...">
                            </label>
                            <label>
                                <span>Email</span>
                                <input type="email" name="email" value="<?= h((string) ($editMember['email'] ?? '')) ?>" placeholder="info@firm.com">
                            </label>
                        </div>

                        <div class="field-row">
                            <label>
                                <span>Website</span>
                                <input type="text" name="website" value="<?= h((string) ($editMember['website'] ?? '')) ?>" placeholder="www.firm.com">
                            </label>
                            <label>
                                <span>JK Tourism Approved?</span>
                                <select name="dot_approved">
                                    <option value="No"<?= (($editMember['dot_approved'] ?? 'No') === 'No') ? ' selected' : '' ?>>No</option>
                                    <option value="Yes"<?= (($editMember['dot_approved'] ?? 'No') === 'Yes') ? ' selected' : '' ?>>Yes</option>
                                </select>
                            </label>
                        </div>

                        <label>
                            <span>Directory Badge / Role</span>
                            <input type="text" name="badge" value="<?= h((string) ($editMember['badge'] ?? '')) ?>" placeholder="e.g. Guild Member, Executive Member">
                        </label>

                        <div class="admin-rental-fieldset">
                            <p class="eyebrow" style="margin-bottom:.35rem;">Yearly Rentals (₹5,000 / year)</p>
                            <div class="field-row">
                                <label>
                                    <span>Subscription Year</span>
                                    <input type="text" name="rental_year" value="<?= h((string) (($editMember['rental_year'] ?? '') ?: $defaultRentalYear)) ?>" placeholder="e.g. <?= h($defaultRentalYear) ?>">
                                </label>
                                <label>
                                    <span>Rental Status</span>
                                    <select name="rental_status">
                                        <?php foreach ($rentalOptions as $rOpt): ?>
                                            <option value="<?= h($rOpt) ?>"<?= (($editMember['rental_status'] ?? 'Paid') === $rOpt) ? ' selected' : '' ?>><?= h($rOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <div class="field-row">
                                <label>
                                    <span>Paid Amount (₹)</span>
                                    <input type="number" name="rental_paid" min="0" value="<?= h((string) ($editMember['rental_paid'] ?? '5000')) ?>" placeholder="e.g. 5000">
                                </label>
                                <label>
                                    <span>Outstanding Balance (₹)</span>
                                    <input type="number" name="rental_outstanding" min="0" value="<?= h((string) ($editMember['rental_outstanding'] ?? '0')) ?>" placeholder="e.g. 0">
                                </label>
                            </div>
                            <div class="field-row">
                                <label>
                                    <span>Last Payment Date</span>
                                    <input type="date" name="rental_last_paid_on" value="<?= h((string) ($editMember['rental_last_paid_on'] ?? '')) ?>">
                                </label>
                                <label>
                                    <span>Rental Remarks / History</span>
                                    <input type="text" name="rental_remarks" value="<?= h((string) ($editMember['rental_remarks'] ?? '')) ?>" placeholder="e.g. FY 2025-26 Paid · Receipt #108">
                                </label>
                            </div>
                        </div>

                        <div class="actions" style="margin-top:.35rem;">
                            <button class="button dark-btn" type="submit"><?= !empty($editMember['id']) ? 'Save Changes' : 'Save Member to Directory' ?></button>
                            <?php if ($editMember): ?>
                                <a class="button outline-dark" href="<?= h($adminUrl) ?>&amp;tab=directory">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </aside>
            </div>
        <?php elseif ($viewApp): ?>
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

                        <div class="admin-rental-fieldset">
                            <p class="eyebrow" style="margin-bottom:.35rem;">Yearly Rentals Ledger</p>
                            <div class="field-row">
                                <label>
                                    <span>Subscription Year</span>
                                    <input type="text" name="rental_year" value="<?= h((string) (($office['rental_year'] ?? '') ?: (date('Y').'–'.substr((string) ((int) date('Y') + 1), -2)))) ?>">
                                </label>
                                <label>
                                    <span>Rental Status</span>
                                    <select name="rental_status">
                                        <?php foreach (ttigRentalStatuses() as $rOpt): ?>
                                            <option value="<?= h($rOpt) ?>"<?= (($office['rental_status'] ?? 'Outstanding') === $rOpt) ? ' selected' : '' ?>><?= h($rOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <div class="field-row">
                                <label>
                                    <span>Paid Amount (₹)</span>
                                    <input type="number" name="rental_paid" min="0" value="<?= h((string) ($office['rental_paid'] ?? '0')) ?>">
                                </label>
                                <label>
                                    <span>Outstanding (₹)</span>
                                    <input type="number" name="rental_outstanding" min="0" value="<?= h((string) ($office['rental_outstanding'] ?? '5000')) ?>">
                                </label>
                            </div>
                            <div class="field-row">
                                <label>
                                    <span>Last Paid Date</span>
                                    <input type="date" name="rental_last_paid_on" value="<?= h((string) ($office['rental_last_paid_on'] ?? '')) ?>">
                                </label>
                                <label>
                                    <span>Rental Remarks</span>
                                    <input type="text" name="rental_remarks" value="<?= h((string) ($office['rental_remarks'] ?? '')) ?>" placeholder="Receipt / year details">
                                </label>
                            </div>
                        </div>

                        <label>
                            <span>Remarks</span>
                            <textarea name="remarks" rows="3" placeholder="Committee observations or fee confirmation note"><?= h((string) ($office['remarks'] ?? '')) ?></textarea>
                        </label>

                        <button class="button dark-btn" type="submit">Save Office Update</button>
                    </form>

                    <details class="card spaced-top-sm admin-danger-details">
                        <summary>Danger Zone · Remove Application</summary>
                        <form class="admin-danger-box" method="post" action="<?= h($adminUrl) ?>" onsubmit="return confirm('Delete application <?= h((string) $viewApp['ref_id']) ?> permanently?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="admin_action" value="delete_application">
                            <input type="hidden" name="ref_id" value="<?= h((string) $viewApp['ref_id']) ?>">
                            <p class="muted-copy">Permanently remove this submission and any uploaded files from the Secretariat archive.</p>
                            <button class="button btn-danger btn-sm" type="submit">Delete Application</button>
                        </form>
                    </details>
                </aside>
            </div>
        <?php elseif ($activeTab === 'leadership' && !$viewApp): ?>
            <?php
            $editLdrId = trim((string) ($_GET['edit_leader'] ?? ''));
            $editLdr = null;
            if ($editLdrId !== '') {
                foreach ($leaderRows as $lItem) {
                    if (($lItem['id'] ?? '') === $editLdrId) {
                        $editLdr = $lItem;
                        break;
                    }
                }
            }
            $leaderGroups = ['Founding Leadership & Managing Committee', 'Executive Leadership / Office Bearers'];
            ?>
            <div class="admin-detail-grid">
                <div>
                    <div class="admin-table-wrap">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Photo &amp; Name</th>
                                    <th>Role &amp; Group</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($leaderRows as $lItem): ?>
                                    <tr>
                                        <td data-label="Photo & Name">
                                            <div style="display:flex; align-items:center; gap:.65rem;">
                                                <?php if (!empty($lItem['photo'])): ?>
                                                    <img src="<?= h($siteRoot.ltrim((string) $lItem['photo'], '/')) ?>" alt="<?= h((string) ($lItem['name'] ?? '')) ?>" style="flex:0 0 auto; width:40px; height:40px; object-fit:cover; border-radius:999px; border:1px solid var(--border);">
                                                <?php else: ?>
                                                    <span class="avatar-badge" style="flex:0 0 auto; display:grid; place-items:center; width:40px; height:40px; font-size:.86rem; border-radius:999px;"><?= h((string) ($lItem['initials'] ?? 'TT')) ?></span>
                                                <?php endif; ?>
                                                <div>
                                                    <strong><?= h((string) ($lItem['name'] ?? '')) ?></strong>
                                                    <small><?= !empty($lItem['firm']) ? h((string) $lItem['firm']) : (!empty($lItem['photo']) ? 'Photograph uploaded' : 'Awaiting photograph') ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Role & Group">
                                            <strong><?= h((string) ($lItem['role'] ?? '')) ?></strong>
                                            <small><?= h((string) ($lItem['group'] ?? '')) ?><?= !empty($lItem['phone']) ? ' · '.h((string) $lItem['phone']) : '' ?></small>
                                        </td>
                                        <td data-label="Actions">
                                            <div class="admin-row-actions">
                                                <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>&amp;tab=leadership&amp;edit_leader=<?= h(rawurlencode((string) ($lItem['id'] ?? ''))) ?>#admin-editor">Edit / Photo</a>
                                                <form method="post" action="<?= h($adminUrl) ?>" class="inline-form" onsubmit="return confirm('Remove <?= h((string) ($lItem['name'] ?? '')) ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                    <input type="hidden" name="admin_action" value="delete_leader">
                                                    <input type="hidden" name="leader_id" value="<?= h((string) ($lItem['id'] ?? '')) ?>">
                                                    <button class="button btn-danger btn-sm" type="submit">Remove</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <aside id="admin-editor">
                    <form class="card admin-office-form" method="post" action="<?= h($adminUrl) ?>" enctype="multipart/form-data">
                        <p class="eyebrow"><?= $editLdr ? 'Edit Officer / Member' : 'Add Leadership Member' ?></p>
                        <h2><?= $editLdr ? 'Update Profile & Photograph' : 'Add to Leadership Roster' ?></h2>
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="save_leader">
                        <input type="hidden" name="leader_id" value="<?= h((string) ($editLdr['id'] ?? '')) ?>">

                        <label>
                            <span>Full Name *</span>
                            <input type="text" name="name" required value="<?= h((string) ($editLdr['name'] ?? '')) ?>" placeholder="e.g. Mr. Momin Wani">
                        </label>

                        <label>
                            <span>Designation / Role *</span>
                            <input type="text" name="role" required value="<?= h((string) ($editLdr['role'] ?? '')) ?>" placeholder="e.g. Joint Secretary, Treasurer">
                        </label>

                        <div class="field-row">
                            <label>
                                <span>Enterprise / Firm Name</span>
                                <input type="text" name="firm" value="<?= h((string) ($editLdr['firm'] ?? '')) ?>" placeholder="e.g. M/S: Nature Holidays">
                            </label>
                            <label>
                                <span>Phone / Mobile</span>
                                <input type="tel" name="phone" value="<?= h((string) ($editLdr['phone'] ?? '')) ?>" placeholder="e.g. 9906602945">
                            </label>
                        </div>

                        <div class="field-row">
                            <label>
                                <span>Committee Group *</span>
                                <select name="group" required>
                                    <?php foreach ($leaderGroups as $lGrp): ?>
                                        <option value="<?= h($lGrp) ?>"<?= (($editLdr['group'] ?? 'Founding Leadership & Managing Committee') === $lGrp) ? ' selected' : '' ?>><?= h($lGrp) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Initials (Fallback)</span>
                                <input type="text" name="initials" maxlength="4" value="<?= h((string) ($editLdr['initials'] ?? '')) ?>" placeholder="e.g. MW">
                            </label>
                        </div>

                        <label>
                            <span>Member Photograph (JPG / PNG / WEBP)</span>
                            <input type="file" name="leader_photo" accept=".jpg,.jpeg,.png,.webp">
                        </label>
                        <?php if (!empty($editLdr['photo'])): ?>
                            <div class="admin-thumb-preview">
                                <label class="admin-thumb-item">
                                    <img src="<?= h($siteRoot.ltrim((string) $editLdr['photo'], '/')) ?>" alt="Current photograph" style="border-radius:999px;">
                                    <span><input type="checkbox" name="remove_leader_photo" value="1"> Remove photograph</span>
                                </label>
                            </div>
                        <?php endif; ?>

                        <div class="actions" style="margin-top:.35rem;">
                            <button class="button dark-btn" type="submit"><?= $editLdr ? 'Save Changes' : 'Add Leadership Member' ?></button>
                            <?php if ($editLdr): ?>
                                <a class="button outline-dark" href="<?= h($adminUrl) ?>&amp;tab=leadership">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </aside>
            </div>
        <?php elseif ($activeTab === 'security'): ?>
            <section class="admin-security-grid">
                <div class="card">
                    <p class="eyebrow">Security · Password</p>
                    <h3>Change Admin Password</h3>
                    <p class="muted-copy">Update your current Secretariat login password (minimum 8 characters).</p>
                    <form class="admin-pw-form" method="post" action="<?= h($adminUrl) ?>&amp;tab=security">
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
                    <form method="post" action="<?= h($adminUrl) ?>&amp;tab=security" class="spaced-top-sm" onsubmit="return confirm('Generate a new Admin Recovery Key? The previous key will stop working.');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="admin_action" value="regenerate_recovery_key">
                        <button class="button outline-dark btn-sm" type="submit">Regenerate Recovery Key</button>
                    </form>
                </div>
            </section>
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
                <div class="card kpi-card kpi-total"><small>Total Applications</small><strong><?= $counts['total'] ?></strong><span>All received submissions</span></div>
                <div class="card kpi-card kpi-pending"><small>Pending Scrutiny</small><strong><?= $counts['submitted'] ?></strong><span>Awaiting initial check</span></div>
                <div class="card kpi-card kpi-review"><small>In Review / Ratified</small><strong><?= $counts['review'] ?></strong><span>Scrutiny &amp; inspection</span></div>
                <div class="card kpi-card kpi-allotted"><small>Allotted Members</small><strong><?= $counts['allotted'] ?></strong><span>Synced to public directory</span></div>
            </div>

            <div class="card admin-filter-bar spaced-top-sm">
                <form class="admin-search-form" method="get" action="<?= h($siteRoot) ?>">
                    <input type="hidden" name="page" value="admin">
                    <?php if ($filterStatus !== 'All'): ?>
                        <input type="hidden" name="status" value="<?= h($filterStatus) ?>">
                    <?php endif; ?>
                    <input type="search" name="q" value="<?= h($search) ?>" placeholder="Search by Firm Name, Ref ID, PAN, GST, or Rep...">
                    <button class="button dark-btn btn-sm" type="submit">Search</button>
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
                    <a class="button dark-btn btn-sm" href="<?= h($siteRoot) ?>?page=apply">Open Application Form</a>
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
                                        <a class="button outline-dark btn-sm" href="<?= h($adminUrl) ?>&amp;view=<?= h(rawurlencode((string) ($app['ref_id'] ?? ''))) ?>">Review / Print</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
