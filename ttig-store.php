<?php
declare(strict_types=1);

const TTIG_APP_FILE = __DIR__.'/data/applications.json';
const TTIG_MEMBERS_FILE = __DIR__.'/data/members.json';
const TTIG_UPDATES_FILE = __DIR__.'/data/updates.json';
const TTIG_LEADERSHIP_FILE = __DIR__.'/data/leadership.json';
const TTIG_UPLOAD_DIR = __DIR__.'/data/uploads';
const TTIG_PUBLIC_UPLOAD_DIR = __DIR__.'/uploads';
const TTIG_ADMIN_CONFIG = __DIR__.'/data/admin-config.php';

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);
        return strlen($haystack) >= $len && substr($haystack, -$len) === $needle;
    }
}

/**
 * Detect a file's MIME type safely even if the PHP fileinfo extension is disabled.
 */
function ttigDetectMimeType(string $filePath): string
{
    if (!is_file($filePath)) {
        return '';
    }
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($filePath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }
    if (function_exists('mime_content_type')) {
        $mime = @mime_content_type($filePath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }
    $fp = @fopen($filePath, 'rb');
    if ($fp !== false) {
        $head = (string) @fread($fp, 12);
        fclose($fp);
        if (strncmp($head, '%PDF-', 5) === 0) {
            return 'application/pdf';
        }
        if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) {
            return 'image/jpeg';
        }
        if (strncmp($head, "\x89PNG\r\n\x1A\n", 8) === 0) {
            return 'image/png';
        }
        if (strlen($head) >= 12 && strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
    }
    if (function_exists('getimagesize')) {
        $info = @getimagesize($filePath);
        if (is_array($info) && !empty($info['mime'])) {
            return (string) $info['mime'];
        }
    }
    return '';
}

function ttigEnsureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function ttigCsrfToken(): string
{
    ttigEnsureSession();
    if (empty($_SESSION['ttig_csrf'])) {
        $_SESSION['ttig_csrf'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['ttig_csrf'];
}

function ttigVerifyCsrf(?string $token): bool
{
    ttigEnsureSession();
    return is_string($token)
        && isset($_SESSION['ttig_csrf'])
        && hash_equals((string) $_SESSION['ttig_csrf'], $token);
}

function ttigStatuses(): array
{
    return ['Submitted', 'Scrutinized', 'Inspected', 'Ratified', 'Allotted', 'Rejected'];
}

function ttigLoadJsonFile(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $fp = fopen($file, 'rb');
    if ($fp === false) {
        return [];
    }
    try {
        flock($fp, LOCK_SH);
        $raw = stream_get_contents($fp);
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : [];
}

function ttigSaveJsonFile(string $file, array $records): bool
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $json = json_encode(array_values($records), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmp = $file.'.tmp.'.bin2hex(random_bytes(4));
    $fp = fopen($tmp, 'wb');
    if ($fp === false) {
        return false;
    }
    $ok = false;
    if (flock($fp, LOCK_EX)) {
        $ok = fwrite($fp, $json) !== false;
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    return rename($tmp, $file);
}

function ttigLoadApplications(): array
{
    return ttigLoadJsonFile(TTIG_APP_FILE);
}

function ttigSaveApplications(array $apps): bool
{
    return ttigSaveJsonFile(TTIG_APP_FILE, $apps);
}

function ttigLoadDirectoryMembers(): array
{
    return ttigLoadJsonFile(TTIG_MEMBERS_FILE);
}

function ttigSaveDirectoryMembers(array $members): bool
{
    return ttigSaveJsonFile(TTIG_MEMBERS_FILE, $members);
}

function ttigLoadUpdates(array $defaults = []): array
{
    if (!is_file(TTIG_UPDATES_FILE)) {
        return $defaults;
    }
    return ttigLoadJsonFile(TTIG_UPDATES_FILE);
}

function ttigSaveUpdates(array $updates): bool
{
    return ttigSaveJsonFile(TTIG_UPDATES_FILE, $updates);
}

function ttigDefaultLeadershipRows(array $defaults = []): array
{
    $rows = [];
    $idx = 1;
    foreach ($defaults as $group => $members) {
        if (!is_array($members)) {
            continue;
        }
        foreach ($members as $m) {
            $name = trim((string) ($m['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $rows[] = [
                'id' => trim((string) ($m['id'] ?? '')) ?: sprintf('LDR-%04d', $idx),
                'group' => (string) $group,
                'name' => $name,
                'role' => trim((string) ($m['role'] ?? '')),
                'firm' => trim((string) ($m['firm'] ?? '')),
                'phone' => trim((string) ($m['phone'] ?? '')),
                'initials' => trim((string) ($m['initials'] ?? '')),
                'photo' => trim((string) ($m['photo'] ?? '')),
            ];
            $idx++;
        }
    }
    return $rows;
}

function ttigLoadLeadershipRows(array $defaults = []): array
{
    if (!is_file(TTIG_LEADERSHIP_FILE)) {
        return ttigDefaultLeadershipRows($defaults);
    }
    $rows = ttigLoadJsonFile(TTIG_LEADERSHIP_FILE);
    return $rows ?: ttigDefaultLeadershipRows($defaults);
}

function ttigSaveLeadershipRows(array $rows): bool
{
    return ttigSaveJsonFile(TTIG_LEADERSHIP_FILE, $rows);
}

function ttigGenerateLeaderId(array $existing): string
{
    $max = 0;
    foreach ($existing as $item) {
        $id = (string) ($item['id'] ?? '');
        if (preg_match('/^LDR-(\d+)$/', $id, $matches)) {
            $num = (int) $matches[1];
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return sprintf('LDR-%04d', $max + 1);
}

function ttigBuildLeadershipGroups(array $defaults = []): array
{
    $grouped = [
        'Founding Leadership & Managing Committee' => [],
        'Executive Leadership / Office Bearers' => [],
    ];
    foreach (ttigLoadLeadershipRows($defaults) as $row) {
        $rawGrp = trim((string) ($row['group'] ?? ''));
        $grp = str_contains(strtolower($rawGrp), 'executive')
            ? 'Executive Leadership / Office Bearers'
            : 'Founding Leadership & Managing Committee';
        $grouped[$grp][] = $row;
    }
    return array_filter($grouped, static fn (array $items): bool => count($items) > 0);
}

function ttigGenerateUpdateId(array $existing): string
{
    $max = 0;
    foreach ($existing as $item) {
        $id = (string) ($item['id'] ?? '');
        if (preg_match('/^UPD-(\d+)$/', $id, $matches)) {
            $num = (int) $matches[1];
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return sprintf('UPD-%04d', $max + 1);
}

function ttigNormalizeUpdateType(string $raw): string
{
    $val = ucfirst(strtolower(trim($raw)));
    return in_array($val, ['Notice', 'Post', 'News', 'Event'], true) ? $val : 'Notice';
}

function ttigGetPublicUpdates(array $defaults = []): array
{
    $items = array_values(array_filter(
        ttigLoadUpdates($defaults),
        static fn (array $item): bool => ($item['published'] ?? true) !== false && trim((string) ($item['title'] ?? '')) !== ''
    ));
    usort($items, static function (array $a, array $b): int {
        $pinA = !empty($a['pinned']) ? 1 : 0;
        $pinB = !empty($b['pinned']) ? 1 : 0;
        if ($pinA !== $pinB) {
            return $pinB <=> $pinA;
        }
        return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
    });
    return $items;
}

function ttigFindPublicUpdate(string $id, array $defaults = []): ?array
{
    foreach (ttigGetPublicUpdates($defaults) as $item) {
        if (($item['id'] ?? '') === $id) {
            return $item;
        }
    }
    return null;
}

/**
 * Resolve a valid YYYY-MM-DD calendar date from an update's explicit event_date or dated label.
 */
function ttigResolveEventDate(array $item): string
{
    $explicit = trim((string) ($item['event_date'] ?? ''));
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $explicit, $m)) {
        if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $explicit;
        }
    }
    $label = trim((string) ($item['date_label'] ?? ''));
    if ($label !== '' && preg_match('/\b\d{4}\b/', $label) && preg_match('/\b\d{1,2}\b/', $label)) {
        $ts = strtotime($label);
        if ($ts !== false) {
            return date('Y-m-d', $ts);
        }
    }
    return '';
}

/**
 * Build normalized chronological calendar event entries from published updates.
 */
function ttigBuildCalendarEvents(array $updates, string $siteRoot = '/'): array
{
    $events = [];
    foreach ($updates as $item) {
        if (($item['published'] ?? true) === false) {
            continue;
        }
        $eventDate = ttigResolveEventDate($item);
        if ($eventDate === '') {
            continue;
        }
        $ts = strtotime($eventDate);
        if ($ts === false) {
            continue;
        }
        $id = trim((string) ($item['id'] ?? ''));
        $type = ttigNormalizeUpdateType((string) ($item['type'] ?? 'Event'));
        $events[] = [
            'id' => $id,
            'type' => $type,
            'title' => trim((string) ($item['title'] ?? '')),
            'event_date' => $eventDate,
            'date_label' => trim((string) ($item['date_label'] ?? '')) ?: date('d M Y', $ts),
            'venue' => trim((string) ($item['venue'] ?? '')),
            'summary' => mb_strimwidth(trim((string) ($item['summary'] ?? '')), 0, 145, '…'),
            'url' => $siteRoot.'?page=post&id='.rawurlencode($id),
            'day' => (int) date('j', $ts),
            'month_short' => date('M', $ts),
            'month_year' => date('F Y', $ts),
            'full_date' => date('D, d M Y', $ts),
        ];
    }
    usort($events, static fn (array $a, array $b): int => strcmp($a['event_date'], $b['event_date']));
    return $events;
}

function ttigSavePublicImage(?array $file, string $folder, string $prefix): ?array
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        return ['error' => 'Image upload failed for '.$prefix.'. Please try again.'];
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['error' => $prefix.' exceeds the 5 MB image limit.'];
    }
    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = ttigDetectMimeType((string) $file['tmp_name']);
    if (!isset($allowedMime[$mime])) {
        return ['error' => $prefix.' must be a JPG, PNG, or WEBP image.'];
    }
    $safeFolder = in_array($folder, ['members', 'updates', 'leadership'], true) ? $folder : 'misc';
    $safePrefix = preg_replace('/[^a-z0-9_]/', '', strtolower($prefix));
    $targetDir = TTIG_PUBLIC_UPLOAD_DIR.'/'.$safeFolder;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $storedName = $safePrefix.'_'.bin2hex(random_bytes(6)).'.'.$allowedMime[$mime];
    $dest = $targetDir.'/'.$storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return ['error' => 'Could not store uploaded image for '.$prefix.'.'];
    }
    return ['path' => 'uploads/'.$safeFolder.'/'.$storedName];
}

function ttigSavePublicImageBatch(?array $files, string $folder, string $prefix): array
{
    $paths = [];
    $errors = [];
    if (!$files || !isset($files['name']) || !is_array($files['name'])) {
        return ['paths' => $paths, 'errors' => $errors];
    }
    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $single = [
            'name' => $files['name'][$i] ?? '',
            'type' => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$i] ?? 0,
        ];
        $res = ttigSavePublicImage($single, $folder, $prefix.'_'.($i + 1));
        if (is_array($res) && isset($res['error'])) {
            $errors[] = $res['error'];
        } elseif (is_array($res) && isset($res['path'])) {
            $paths[] = $res['path'];
        }
    }
    return ['paths' => $paths, 'errors' => $errors];
}

function ttigDeletePublicFile(?string $relPath): void
{
    $rel = ltrim(str_replace('\\', '/', (string) $relPath), '/');
    if (!preg_match('#^uploads/(members|updates|leadership)/[a-z0-9_]+\.(jpg|png|webp)$#', $rel)) {
        return;
    }
    $full = __DIR__.'/'.$rel;
    if (is_file($full)) {
        @unlink($full);
    }
}

function ttigGenerateMemberId(array $existing): string
{
    $max = 0;
    foreach ($existing as $m) {
        $id = (string) ($m['id'] ?? '');
        if (preg_match('/^MEM-(\d+)$/', $id, $matches)) {
            $num = (int) $matches[1];
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return sprintf('MEM-%04d', $max + 1);
}

function ttigNormalizeDirectoryCategory(string $raw): string
{
    $val = strtolower(trim($raw));
    if ($val === '') {
        return 'Other Tourism Services';
    }
    if (str_contains($val, 'travel') || str_contains($val, 'tour')) {
        return 'Travel Agents & Tour Operators';
    }
    if (str_contains($val, 'hotel') || str_contains($val, 'houseboat') || str_contains($val, 'resort') || str_contains($val, 'camp')) {
        return 'Hotels, Houseboats & Resorts';
    }
    if (str_contains($val, 'handicraft') || str_contains($val, 'dry fruit') || str_contains($val, 'craft')) {
        return 'Handicrafts & Dry Fruits';
    }
    if (str_contains($val, 'transport') || str_contains($val, 'airline') || str_contains($val, 'aviation')) {
        return 'Transport & Aviation';
    }
    return 'Other Tourism Services';
}

function ttigRentalStatuses(): array
{
    return ['Paid', 'Outstanding', 'Partial', 'Secretariat Ledger'];
}

function ttigNormalizeRentalStatus(string $raw): string
{
    $val = trim($raw);
    return in_array($val, ttigRentalStatuses(), true) ? $val : 'Secretariat Ledger';
}

function ttigCleanAmount(string $raw): string
{
    $digits = preg_replace('/[^\d]/', '', $raw);
    return $digits === null ? '' : $digits;
}

function ttigFormatInr(string $raw): string
{
    $digits = ttigCleanAmount($raw);
    if ($digits === '') {
        return '—';
    }
    return '₹'.number_format((int) $digits);
}

function ttigDirectoryAlphaMeta(string $firmName): array
{
    $clean = trim((string) preg_replace('/^(m\/s[:.]?\s*)/i', '', trim($firmName)));
    if ($clean === '') {
        $clean = trim($firmName);
    }
    $first = strtoupper(substr($clean, 0, 1));
    $alpha = ctype_alpha($first) ? $first : '#';
    return ['sort_name' => $clean, 'alpha' => $alpha];
}

function ttigFindPublicMember(array $entries, string $profileId): ?array
{
    foreach ($entries as $entry) {
        if (($entry['profile_id'] ?? '') === $profileId) {
            return $entry;
        }
    }
    return null;
}

function ttigNormFirmKey(string $firm): string
{
    $clean = strtolower(trim($firm));
    $clean = (string) preg_replace('/^(m\/s[:.]?\s*)/i', '', $clean);
    $clean = (string) preg_replace('/\s+/', ' ', $clean);
    return trim($clean);
}

function ttigNormPersonKey(string $name): string
{
    $clean = strtolower(trim($name));
    $clean = (string) preg_replace('/\b(lt|late|mr|mrs|ms|dr)\.?\b/i', ' ', $clean);
    $clean = (string) preg_replace('/\s+/', ' ', $clean);
    return trim($clean);
}

function ttigMatchFounderNum(array $record, array $founders): string
{
    $explicitNum = trim((string) ($record['founder_num'] ?? ''));
    $recFirmKey = ttigNormFirmKey((string) ($record['firm_name'] ?? ''));
    $recRepKey = ttigNormPersonKey((string) ($record['representative'] ?? ''));

    foreach ($founders as $f) {
        $fNum = trim((string) ($f['num'] ?? ''));
        if ($explicitNum !== '' && $fNum !== '' && $explicitNum === $fNum) {
            return $fNum;
        }
        $fFirmKey = ttigNormFirmKey((string) ($f['firm'] ?? ''));
        if ($recFirmKey !== '' && $fFirmKey !== '' && $recFirmKey === $fFirmKey) {
            return $fNum;
        }
        $fRepKey = ttigNormPersonKey((string) ($f['name'] ?? ''));
        if ($recRepKey !== '' && $fRepKey !== '' && $recRepKey === $fRepKey) {
            return $fNum;
        }
    }
    return '';
}

function ttigBuildPublicDirectory(array $founders, string $siteRoot = '/'): array
{
    $entries = [];
    $seenFirms = [];
    $handledFounders = [];

    foreach (ttigLoadDirectoryMembers() as $m) {
        $firm = trim((string) ($m['firm_name'] ?? ''));
        if ($firm === '') {
            continue;
        }
        $firmKey = ttigNormFirmKey($firm);
        if (isset($seenFirms[$firmKey])) {
            continue;
        }
        $seenFirms[$firmKey] = true;
        $matchedFounder = ttigMatchFounderNum($m, $founders);
        if ($matchedFounder !== '') {
            $handledFounders[$matchedFounder] = true;
        }
        $meta = ttigDirectoryAlphaMeta($firm);
        $rawId = trim((string) ($m['id'] ?? ''));
        $entries[] = [
            'profile_id' => $rawId !== '' ? 'dir-'.$rawId : 'dir-'.substr(md5($firm), 0, 8),
            'firm_name' => $firm,
            'sort_name' => $meta['sort_name'],
            'alpha' => $meta['alpha'],
            'category' => ttigNormalizeDirectoryCategory((string) ($m['category'] ?? '')),
            'representative' => trim((string) ($m['representative'] ?? '')),
            'membership_no' => trim((string) ($m['membership_no'] ?? '')),
            'member_since' => trim((string) ($m['member_since'] ?? '')),
            'location' => trim((string) ($m['location'] ?? '')),
            'phone' => trim((string) ($m['phone'] ?? '')),
            'email' => trim((string) ($m['email'] ?? '')),
            'website' => trim((string) ($m['website'] ?? '')),
            'dot_approved' => trim((string) ($m['dot_approved'] ?? '')),
            'badge' => trim((string) ($m['badge'] ?? '')) ?: 'Guild Member',
            'about_company' => trim((string) ($m['about_company'] ?? '')),
            'logo' => trim((string) ($m['logo'] ?? '')),
            'photo' => trim((string) ($m['photo'] ?? '')),
            'source' => 'directory',
        ];
    }

    foreach (ttigLoadApplications() as $app) {
        $office = $app['office_use'] ?? [];
        if (($office['status'] ?? '') !== 'Allotted') {
            continue;
        }
        $firm = trim((string) ($app['firm_name'] ?? ''));
        $firmKey = ttigNormFirmKey($firm);
        if ($firm === '' || isset($seenFirms[$firmKey])) {
            continue;
        }
        $seenFirms[$firmKey] = true;
        $reps = [];
        foreach ((array) ($app['representatives'] ?? []) as $rep) {
            $rName = trim((string) ($rep['name'] ?? ''));
            if ($rName !== '') {
                $reps[] = $rName;
            }
        }
        $ratifiedYear = '';
        if (!empty($office['ratified_on']) && preg_match('/^(\d{4})/', (string) $office['ratified_on'], $ym)) {
            $ratifiedYear = $ym[1];
        } elseif (!empty($app['submitted_at']) && preg_match('/^(\d{4})/', (string) $app['submitted_at'], $ym)) {
            $ratifiedYear = $ym[1];
        }
        $logoUrl = '';
        $photoUrl = '';
        $refId = (string) ($app['ref_id'] ?? '');
        foreach ((array) ($app['documents'] ?? []) as $doc) {
            $slot = (string) ($doc['slot'] ?? '');
            if ($slot === 'doc_company_logo' && $refId !== '') {
                $logoUrl = $siteRoot.'?page=media&ref='.rawurlencode($refId).'&slot=doc_company_logo';
            } elseif ($slot === 'doc_rep1_photo' && $refId !== '') {
                $photoUrl = $siteRoot.'?page=media&ref='.rawurlencode($refId).'&slot=doc_rep1_photo';
            }
        }
        $meta = ttigDirectoryAlphaMeta($firm);
        $entries[] = [
            'profile_id' => $refId !== '' ? 'app-'.$refId : 'app-'.substr(md5($firm), 0, 8),
            'firm_name' => $firm,
            'sort_name' => $meta['sort_name'],
            'alpha' => $meta['alpha'],
            'category' => ttigNormalizeDirectoryCategory((string) ($app['business_line'] ?? '')),
            'representative' => implode(', ', $reps),
            'membership_no' => trim((string) ($office['membership_no'] ?? '')),
            'member_since' => $ratifiedYear,
            'location' => trim((string) ($app['registered_address'] ?? '')),
            'phone' => trim((string) ($app['company_phone'] ?? '')),
            'email' => trim((string) ($app['company_email'] ?? '')),
            'website' => trim((string) ($app['company_website'] ?? '')),
            'dot_approved' => trim((string) ($app['dot_approved'] ?? '')),
            'badge' => 'Allotted Member',
            'about_company' => trim((string) (($app['about_company'] ?? '') ?: ($app['contribution'] ?? ''))),
            'logo' => $logoUrl,
            'photo' => $photoUrl,
            'source' => 'application',
        ];
    }

    foreach ($founders as $founder) {
        $firm = trim((string) ($founder['firm'] ?? ''));
        $fNum = trim((string) ($founder['num'] ?? ''));
        $firmKey = ttigNormFirmKey($firm);
        if ($firm === '' || isset($seenFirms[$firmKey]) || ($fNum !== '' && isset($handledFounders[$fNum]))) {
            continue;
        }
        $seenFirms[$firmKey] = true;
        $meta = ttigDirectoryAlphaMeta($firm);
        $entries[] = [
            'profile_id' => $fNum !== '' ? 'founder-'.$fNum : 'founder-'.substr(md5($firm), 0, 8),
            'firm_name' => $firm,
            'sort_name' => $meta['sort_name'],
            'alpha' => $meta['alpha'],
            'category' => 'Travel Agents & Tour Operators',
            'representative' => trim((string) ($founder['name'] ?? '')),
            'membership_no' => '',
            'member_since' => '2012',
            'location' => 'Jammu & Kashmir',
            'phone' => '',
            'email' => '',
            'website' => '',
            'dot_approved' => '',
            'badge' => trim((string) ($founder['role'] ?? 'Founding Member')),
            'about_company' => trim((string) ($founder['about_company'] ?? '')),
            'logo' => trim((string) ($founder['logo'] ?? '')),
            'photo' => trim((string) ($founder['photo'] ?? '')),
            'source' => 'founder',
        ];
    }

    usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a['sort_name'], $b['sort_name']));

    return $entries;
}

function ttigFindApplication(string $refId): ?array
{
    foreach (ttigLoadApplications() as $app) {
        if (($app['ref_id'] ?? '') === $refId) {
            return $app;
        }
    }
    return null;
}

function ttigGenerateRefId(array $existing): string
{
    $year = date('Y');
    $max = 0;
    $prefix = 'TTIG-'.$year.'-';
    foreach ($existing as $app) {
        $id = (string) ($app['ref_id'] ?? '');
        if (str_starts_with($id, $prefix)) {
            $num = (int) substr($id, strlen($prefix));
            if ($num > $max) {
                $max = $num;
            }
        }
    }
    return sprintf('%s%04d', $prefix, $max + 1);
}

function ttigSaveUploadedDoc(?array $file, string $refId, string $slot): ?array
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        return ['error' => 'Upload failed for '.$slot.'. Please try again.'];
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['error' => $slot.' exceeds the 5 MB limit.'];
    }

    $allowedMime = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = ttigDetectMimeType((string) $file['tmp_name']);
    if (!isset($allowedMime[$mime])) {
        return ['error' => $slot.' must be a PDF, JPG, PNG, or WEBP file.'];
    }

    $safeRef = preg_replace('/[^A-Za-z0-9\-]/', '', $refId);
    $safeSlot = preg_replace('/[^a-z0-9_]/', '', strtolower($slot));
    $targetDir = TTIG_UPLOAD_DIR.'/'.$safeRef;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $ext = $allowedMime[$mime];
    $storedName = $safeSlot.'_'.bin2hex(random_bytes(5)).'.'.$ext;
    $dest = $targetDir.'/'.$storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return ['error' => 'Could not store '.$slot.'.'];
    }

    return [
        'slot' => $slot,
        'original_name' => basename((string) ($file['name'] ?? $storedName)),
        'stored_path' => $safeRef.'/'.$storedName,
        'mime' => $mime,
    ];
}

function ttigAdminAuthCheck(): bool
{
    ttigEnsureSession();
    return !empty($_SESSION['ttig_admin_user']);
}

function ttigAdminLoadConfig(): ?array
{
    $cfg = is_file(TTIG_ADMIN_CONFIG) ? require TTIG_ADMIN_CONFIG : null;
    return is_array($cfg) ? $cfg : null;
}

function ttigAdminSaveConfig(array $cfg): bool
{
    $php = "<?php\ndeclare(strict_types=1);\n\nreturn ".var_export($cfg, true).";\n";
    return file_put_contents(TTIG_ADMIN_CONFIG, $php, LOCK_EX) !== false;
}

function ttigAdminVerifyCredentials(string $username, string $password): bool
{
    $cfg = ttigAdminLoadConfig();
    if (!$cfg || empty($cfg['username']) || empty($cfg['password_hash'])) {
        return false;
    }
    return hash_equals((string) $cfg['username'], $username)
        && password_verify($password, (string) $cfg['password_hash']);
}

function ttigAdminVerifyRecoveryKey(string $username, string $recoveryKey): bool
{
    $cfg = ttigAdminLoadConfig();
    if (!$cfg || empty($cfg['username']) || empty($cfg['recovery_key_hash'])) {
        return false;
    }
    return hash_equals((string) $cfg['username'], $username)
        && password_verify(trim($recoveryKey), (string) $cfg['recovery_key_hash']);
}

function ttigAdminUpdatePassword(string $newPassword): bool
{
    $cfg = ttigAdminLoadConfig() ?? ['username' => 'admin'];
    $cfg['username'] = !empty($cfg['username']) ? (string) $cfg['username'] : 'admin';
    $cfg['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
    return ttigAdminSaveConfig($cfg);
}

function ttigAdminRegenerateRecoveryKey(): ?string
{
    $cfg = ttigAdminLoadConfig() ?? ['username' => 'admin'];
    $plainKey = 'TTIG-'.strtoupper(bin2hex(random_bytes(2))).'-'.strtoupper(bin2hex(random_bytes(2))).'-'.strtoupper(bin2hex(random_bytes(2)));
    $cfg['recovery_key_hash'] = password_hash($plainKey, PASSWORD_DEFAULT);
    return ttigAdminSaveConfig($cfg) ? $plainKey : null;
}
