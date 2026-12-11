<?php
declare(strict_types=1);

require __DIR__.'/ttig-content.php';
require __DIR__.'/ttig-store.php';
require __DIR__.'/ttig-application-form.php';
require __DIR__.'/ttig-admin.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pageUrl(string $siteRoot, string $key): string
{
    return $key === '' ? $siteRoot : $siteRoot.'?page='.rawurlencode($key);
}

function renderList(array $items, string $class = 'detail-list'): void
{
    echo '<ul class="'.h($class).'">';
    foreach ($items as $item) {
        echo '<li>'.h($item).'</li>';
    }
    echo '</ul>';
}

function renderPageBanner(string $eyebrow, string $title, string $lead, string $imageUrl, string $extraHtml = ''): void
{
    echo '<section class="page-intro" style="--banner-img: url(\''.h($imageUrl).'\')">';
    echo '<div class="wrap page-intro-inner">';
    if ($eyebrow !== '') {
        echo '<p class="eyebrow">'.h($eyebrow).'</p>';
    }
    echo '<h1>'.h($title).'</h1>';
    if ($lead !== '') {
        echo '<p class="page-lead">'.h($lead).'</p>';
    }
    echo $extraHtml;
    echo '</div></section>';
}

function ttigPublicMediaUrl(string $siteRoot, string $path): string
{
    if ($path === '') {
        return '';
    }
    if (preg_match('#^(https?://|/)#i', $path)) {
        return $path;
    }
    $rel = ltrim($path, '/');
    $full = __DIR__.'/'.$rel;
    $ver = is_file($full) ? '?v='.(int) @filemtime($full) : '';
    return $siteRoot.$rel.$ver;
}

function ttigFirmInitials(string $firm): string
{
    $cleaned = preg_replace('/\b(m\/s|pvt\.?|ltd\.?|llp|co\.?)\b[:.]?/i', '', $firm);
    $words = preg_split('/\s+/', trim((string) $cleaned)) ?: [];
    $letters = '';
    foreach ($words as $w) {
        if ($w !== '' && preg_match('/[A-Za-z0-9]/', $w)) {
            $letters .= strtoupper(substr($w, 0, 1));
            if (strlen($letters) >= 2) {
                break;
            }
        }
    }
    return $letters !== '' ? $letters : 'TT';
}

function renderLeaderPhotoBadge(array $leader, string $siteRoot, string $class = 'leader-photo-box'): void
{
    $photoUrl = ttigPublicMediaUrl($siteRoot, (string) ($leader['photo'] ?? ''));
    $name = (string) ($leader['name'] ?? '');
    $initials = trim((string) ($leader['initials'] ?? ''));
    if ($initials === '') {
        $initials = ttigFirmInitials($name);
    }
    echo '<div class="'.h($class).($photoUrl === '' ? ' is-placeholder' : '').'">';
    if ($photoUrl !== '') {
        echo '<img src="'.h($photoUrl).'" alt="'.h($name).'" loading="lazy">';
    } else {
        echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>';
        echo '<span class="leader-initials-tag" aria-hidden="true">'.h($initials).'</span>';
    }
    echo '</div>';
}

function renderMemberLogoBox(array $entry, string $siteRoot, bool $large = false): void
{
    $logoSrc = ttigPublicMediaUrl($siteRoot, (string) ($entry['logo'] ?? ''));
    $firm = (string) ($entry['firm_name'] ?? '');
    $cls = 'member-logo-box'.($large ? ' member-logo-lg' : '').($logoSrc !== '' ? ' has-logo-img' : '');
    echo '<div class="'.h($cls).'" title="Company Logo">';
    if ($logoSrc !== '') {
        echo '<img src="'.h($logoSrc).'" alt="'.h($firm).' Company Logo" loading="lazy">';
    } else {
        echo '<span class="logo-initials">'.h(ttigFirmInitials($firm)).'</span>';
        echo '<small class="logo-caption">Logo</small>';
    }
    echo '</div>';
}

function renderMemberPhotoBox(array $entry, string $siteRoot, bool $large = false): void
{
    $photoSrc = ttigPublicMediaUrl($siteRoot, (string) ($entry['photo'] ?? ''));
    $firm = (string) ($entry['firm_name'] ?? '');
    $rep = (string) ($entry['representative'] ?? '');
    $repInitials = ttigFirmInitials($rep !== '' ? $rep : $firm);
    $cls = 'member-avatar-box'.($large ? ' member-avatar-lg' : '').($photoSrc === '' ? ' is-placeholder' : '');
    $title = $photoSrc !== '' ? 'Member Photograph' : 'Authorised Representative';
    echo '<div class="'.h($cls).'" title="'.h($title).'">';
    if ($photoSrc !== '') {
        echo '<img src="'.h($photoSrc).'" alt="'.h($rep !== '' ? $rep : $firm).' Photo" loading="lazy">';
    } else {
        echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>';
        echo '<span class="sr-only">'.h($repInitials).'</span>';
    }
    echo '</div>';
}

function renderUpdateCard(array $item, string $siteRoot, bool $hidden = false, bool $isSlide = false): void
{
    $id = (string) ($item['id'] ?? '');
    $type = ttigNormalizeUpdateType((string) ($item['type'] ?? 'Notice'));
    $typeClass = 'update-type-'.strtolower($type);
    $title = (string) ($item['title'] ?? '');
    $dateLabel = trim((string) ($item['date_label'] ?? ''));
    $venue = trim((string) ($item['venue'] ?? ''));
    $summary = trim((string) ($item['summary'] ?? ''));
    $thumbRaw = trim((string) ($item['thumbnail'] ?? ''));
    if ($thumbRaw === '' && !empty($item['photos'][0])) {
        $thumbRaw = trim((string) $item['photos'][0]);
    }
    $thumbUrl = $thumbRaw !== '' ? ttigPublicMediaUrl($siteRoot, $thumbRaw) : $siteRoot.'assets/ttig-conference.jpg';
    $photosCount = count((array) ($item['photos'] ?? []));
    $postUrl = $siteRoot.'?page=post&id='.rawurlencode($id);
    $searchBlob = strtolower(implode(' ', [$type, $title, $dateLabel, $venue, $summary]));
    $excerpt = mb_strimwidth($summary, 0, $isSlide ? 135 : 175, '…');
    ?>
    <article class="card update-card update-card--<?= h(strtolower($type)) ?><?= $isSlide ? ' slider-card' : '' ?>"<?= $isSlide ? '' : ' data-reveal' ?> data-update-card data-type="<?= h($type) ?>" data-search="<?= h($searchBlob) ?>"<?= $hidden ? ' hidden' : '' ?>>
        <a class="update-thumb" href="<?= h($postUrl) ?>" tabindex="-1" aria-hidden="true">
            <img src="<?= h($thumbUrl) ?>" alt=""<?= $isSlide ? '' : ' loading="lazy"' ?>>
            <?php if ($photosCount > 1): ?>
                <span class="photo-count-badge"><?= $photosCount ?> photos</span>
            <?php endif; ?>
        </a>
        <div class="update-card-body">
            <div class="update-card-top">
                <div class="member-badges">
                    <span class="update-type-pill <?= h($typeClass) ?>"><?= h($type) ?></span>
                    <?php if (!empty($item['pinned'])): ?>
                        <span class="member-role-pill">Pinned</span>
                    <?php endif; ?>
                </div>
                <?php if ($dateLabel !== ''): ?>
                    <span class="update-date"><?= h($dateLabel) ?></span>
                <?php endif; ?>
            </div>
            <h3><a href="<?= h($postUrl) ?>"><?= h($title) ?></a></h3>
            <?php if ($excerpt !== ''): ?>
                <p class="muted-copy update-excerpt"><?= h($excerpt) ?></p>
            <?php endif; ?>
            <div class="update-card-foot">
                <?php if ($venue !== ''): ?>
                    <span class="update-venue"><?= h($venue) ?></span>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
                <a class="text-link update-link" href="<?= h($postUrl) ?>">Read more →</a>
            </div>
        </div>
    </article>
    <?php
}

function renderEventCalendarWidget(
    array $updates,
    string $siteRoot,
    string $heading = 'Guild Event Calendar',
    string $eyebrow = 'Event Calendar Widget · Schedule'
): void {
    $events = ttigBuildCalendarEvents($updates, $siteRoot);
    $todayStr = date('Y-m-d');
    $initYear = (int) date('Y');
    $initMonth = (int) date('n');
    $firstTs = mktime(0, 0, 0, $initMonth, 1, $initYear);
    $daysInMonth = (int) date('t', $firstTs);
    $startWeekday = (int) date('w', $firstTs); // 0 = Sun
    $monthLabel = date('F Y', $firstTs);
    $monthPrefix = sprintf('%04d-%02d-', $initYear, $initMonth);

    $eventsByDate = [];
    foreach ($events as $ev) {
        $d = (string) ($ev['event_date'] ?? '');
        if ($d !== '') {
            $eventsByDate[$d][] = $ev;
        }
    }

    $eventsJson = json_encode($events, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($eventsJson === false) {
        $eventsJson = '[]';
    }
    ?>
    <section class="card ecal-widget" data-event-calendar data-today="<?= h($todayStr) ?>" data-init-year="<?= $initYear ?>" data-init-month="<?= $initMonth ?>" aria-label="<?= h($heading) ?>">
        <script type="application/json" data-ecal-data><?= $eventsJson ?></script>
        <div class="ecal-head">
            <div>
                <p class="eyebrow"><?= h($eyebrow) ?></p>
                <h3><?= h($heading) ?></h3>
            </div>
            <div class="ecal-head-meta">
                <span class="ecal-count-pill" data-ecal-total-pill><?= count($events) ?> Scheduled Event<?= count($events) === 1 ? '' : 's' ?></span>
                <a class="text-link" href="<?= h(pageUrl($siteRoot, 'updates').'&type=Event') ?>">All Events →</a>
            </div>
        </div>

        <div class="ecal-layout">
            <div class="ecal-grid-pane">
                <div class="ecal-nav">
                    <strong class="ecal-month-title" data-ecal-month-title><?= h($monthLabel) ?></strong>
                    <div class="ecal-nav-btns">
                        <button class="ecal-nav-btn" type="button" data-ecal-prev aria-label="Previous month">‹</button>
                        <button class="ecal-today-btn" type="button" data-ecal-today>Today</button>
                        <button class="ecal-nav-btn" type="button" data-ecal-next aria-label="Next month">›</button>
                    </div>
                </div>

                <div class="ecal-weekdays" aria-hidden="true">
                    <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                </div>

                <div class="ecal-days" data-ecal-days role="grid" aria-label="<?= h($monthLabel) ?>">
                    <?php for ($pad = 0; $pad < $startWeekday; $pad++): ?>
                        <span class="ecal-day is-empty" aria-hidden="true"></span>
                    <?php endfor; ?>
                    <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                        <?php
                        $dateKey = $monthPrefix.sprintf('%02d', $day);
                        $dayEvents = $eventsByDate[$dateKey] ?? [];
                        $hasEvents = count($dayEvents) > 0;
                        $isToday = $dateKey === $todayStr;
                        $cls = 'ecal-day'.($hasEvents ? ' has-event' : '').($isToday ? ' is-today' : '');
                        $titleAttr = $hasEvents ? implode(' · ', array_column($dayEvents, 'title')) : date('d M Y', strtotime($dateKey));
                        ?>
                        <button class="<?= h($cls) ?>" type="button" data-ecal-date="<?= h($dateKey) ?>" title="<?= h($titleAttr) ?>" aria-label="<?= h(date('d F Y', strtotime($dateKey)).($hasEvents ? ' — '.count($dayEvents).' event(s)' : '')) ?>">
                            <span><?= $day ?></span>
                            <?php if ($hasEvents): ?>
                                <i class="ecal-dot" aria-hidden="true"></i>
                            <?php endif; ?>
                        </button>
                    <?php endfor; ?>
                </div>

                <div class="ecal-legend">
                    <span><i class="ecal-dot-sample is-event"></i> Scheduled Event</span>
                    <span><i class="ecal-dot-sample is-today"></i> Today</span>
                    <span><i class="ecal-dot-sample is-selected"></i> Selected Date</span>
                </div>
            </div>

            <div class="ecal-agenda-pane">
                <div class="ecal-agenda-head">
                    <div>
                        <strong data-ecal-agenda-title>Upcoming &amp; Scheduled Events</strong>
                        <small data-ecal-agenda-sub>Click any highlighted date on the calendar to filter events.</small>
                    </div>
                    <button class="button outline-dark btn-sm" type="button" data-ecal-show-all hidden>Show All Events</button>
                </div>

                <div class="ecal-agenda-list" data-ecal-agenda>
                    <?php if (!$events): ?>
                        <div class="ecal-empty">
                            <strong>No events scheduled yet</strong>
                            <p>Guild General Body meetings, stakeholder workshops, and trade forums added in the Admin Panel with a calendar date will appear here.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($events as $ev): ?>
                            <article class="ecal-item">
                                <div class="ecal-date-badge">
                                    <strong><?= h(sprintf('%02d', (int) $ev['day'])) ?></strong>
                                    <span><?= h((string) $ev['month_short']) ?></span>
                                </div>
                                <div class="ecal-item-body">
                                    <div class="ecal-item-meta">
                                        <span class="update-type-pill update-type-<?= h(strtolower((string) $ev['type'])) ?>"><?= h((string) $ev['type']) ?></span>
                                        <small><?= h((string) $ev['full_date']) ?></small>
                                    </div>
                                    <h4><a href="<?= h((string) $ev['url']) ?>"><?= h((string) $ev['title']) ?></a></h4>
                                    <?php if ($ev['venue'] !== ''): ?>
                                        <p class="ecal-venue"><?= h((string) $ev['venue']) ?></p>
                                    <?php endif; ?>
                                    <?php if ($ev['summary'] !== ''): ?>
                                        <p class="ecal-summary"><?= h((string) $ev['summary']) ?></p>
                                    <?php endif; ?>
                                    <a class="text-link ecal-link" href="<?= h((string) $ev['url']) ?>">Event Details →</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php
}

$pageTitles = $nav + [
    'apply' => 'Membership Application Form',
    'admin' => 'Admin Panel',
    'member' => 'Member Profile',
    'post' => 'News & Circular',
    'media' => 'Media',
];
$pageTitles['directory'] = 'Membership Directory';
$pageTitles['updates'] = 'Notices, News & Events';

$path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$base = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($base !== '' && ($path === $base || str_starts_with($path, $base.'/'))) {
    $path = ltrim(substr($path, strlen($base)), '/');
}
$route = $_GET['page'] ?? ($path === 'index.php' ? '' : $path);
if (is_string($route)) {
    if (in_array($route, ['membership-directory', 'members'], true)) {
        $route = 'directory';
    } elseif (in_array($route, ['notices', 'news', 'events', 'posts', 'notices-events'], true)) {
        $route = 'updates';
    }
}
$page = is_string($route) && isset($pageTitles[$route]) ? $route : 'missing';
if ($page === 'missing') {
    http_response_code(404);
}
$siteRoot = '/'.($base === '' ? '' : $base.'/');
$assetBase = $siteRoot.'assets/';
$application = $assetBase.'ttig-membership-application.pdf';

if ($page === 'media') {
    $ref = trim((string) ($_GET['ref'] ?? ''));
    $slot = trim((string) ($_GET['slot'] ?? ''));
    if (!in_array($slot, ['doc_company_logo', 'doc_rep1_photo'], true)) {
        http_response_code(400);
        exit('Invalid media slot.');
    }
    $app = $ref !== '' ? ttigFindApplication($ref) : null;
    if (!$app || (($app['office_use']['status'] ?? '') !== 'Allotted')) {
        http_response_code(404);
        exit('Media unavailable.');
    }
    $stored = '';
    foreach ((array) ($app['documents'] ?? []) as $doc) {
        if (($doc['slot'] ?? '') === $slot) {
            $stored = (string) ($doc['stored_path'] ?? '');
            break;
        }
    }
    $stored = str_replace('\\', '/', $stored);
    if (!preg_match('#^TTIG-\d{4}-\d{4}/[a-z0-9_]+\.(jpg|png|webp)$#', $stored)) {
        http_response_code(404);
        exit('Image not found.');
    }
    $fullPath = TTIG_UPLOAD_DIR.'/'.$stored;
    if (!is_file($fullPath)) {
        http_response_code(404);
        exit('File missing.');
    }
    $mime = ttigDetectMimeType($fullPath);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(403);
        exit('Unsupported media.');
    }
    header('Content-Type: '.$mime);
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: '.(string) filesize($fullPath));
    readfile($fullPath);
    exit;
}

$adminFlash = ['type' => '', 'text' => ''];
$applyResult = null;
if ($page === 'admin') {
    $adminFlash = ttigHandleAdminEarlyActions($siteRoot, $defaultUpdates, $leadership, $founders);
} elseif ($page === 'apply') {
    ttigEnsureSession();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $applyResult = ttigProcessApplicationSubmit();
        if (!empty($applyResult['ok']) && !empty($applyResult['application']['ref_id'])) {
            $_SESSION['ttig_submitted_ref'] = $applyResult['application']['ref_id'];
            header('Location: '.$siteRoot.'?page=apply&submitted='.rawurlencode((string) $applyResult['application']['ref_id']));
            exit;
        }
    } elseif (isset($_GET['submitted']) && is_string($_GET['submitted'])) {
        $subRef = trim($_GET['submitted']);
        if ($subRef !== '' && ($_SESSION['ttig_submitted_ref'] ?? '') === $subRef) {
            $submittedApp = ttigFindApplication($subRef);
            if ($submittedApp) {
                $applyResult = ['ok' => true, 'application' => $submittedApp];
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php
    $docTitle = ($pageTitles[$page] ?? 'Page unavailable').' | '.$siteMeta['name'];
    if ($page === 'member') {
        $reqMember = ttigFindPublicMember(ttigBuildPublicDirectory($founders, $siteRoot), trim((string) ($_GET['id'] ?? '')));
        if ($reqMember) {
            $docTitle = (string) ($reqMember['firm_name'] ?? 'Member Profile').' | '.$siteMeta['name'];
        }
    }
    ?>
    <title><?= h($docTitle) ?></title>
    <meta name="description" content="Tourist Trade Interest Guild (TTIG) represents travel agents, tour operators, hotels, houseboats, and tourism stakeholders across Jammu &amp; Kashmir since 2012.">
    <link rel="icon" href="<?= h($assetBase) ?>ttig-logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="<?= h($assetBase) ?>ttig.css?v=<?= (int) @filemtime(__DIR__.'/assets/ttig.css') ?>">
    <script src="<?= h($assetBase) ?>ttig.js?v=<?= (int) @filemtime(__DIR__.'/assets/ttig.js') ?>" defer></script>
</head>
<body<?= $page === 'admin' ? ' class="is-admin"' : '' ?>>
<a class="skip-link" href="#main">Skip to content</a>

<?php if ($page !== 'admin'): ?>
<div class="utility-bar">
    <div class="wrap utility-layout">
        <span>Established <?= h($siteMeta['established']) ?> · Jammu &amp; Kashmir</span>
        <span class="utility-links">
            <a href="tel:+917006655272">+91 70066 55272</a>
            <span aria-hidden="true">·</span>
            <a href="mailto:ttigkashmir@gmail.com">ttigkashmir@gmail.com</a>
        </span>
    </div>
</div>

<header class="site-header">
    <div class="wrap header-layout">
        <a class="brand" href="<?= h($siteRoot) ?>">
            <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Logo" width="54" height="48">
            <span>
                <strong><?= h($siteMeta['name']) ?></strong>
                <small><?= h($siteMeta['fullName']) ?></small>
            </span>
        </a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-nav" data-nav-toggle>
            <span data-nav-label>Menu</span>
            <svg class="icon-menu" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
            <svg class="icon-close" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </button>
        <nav id="primary-nav" aria-label="Main navigation" data-nav-menu>
            <?php foreach ($nav as $key => $label): ?>
                <a href="<?= h(pageUrl($siteRoot, $key)) ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
            <a class="nav-cta" href="<?= h(pageUrl($siteRoot, 'apply')) ?>">Apply Online ↗</a>
            <div class="mobile-nav-meta">
                <a href="<?= h($application) ?>" download>Blank Form PDF</a>
                <a href="tel:+917006655272">Call +91 70066 55272</a>
                <a href="mailto:ttigkashmir@gmail.com">ttigkashmir@gmail.com</a>
            </div>
        </nav>
    </div>
</header>
<?php endif; ?>

<main id="main">
<?php switch ($page): case '': ?>
    <section class="hero">
        <div class="hero-bg" aria-hidden="true"></div>
        <div class="wrap hero-layout">
            <div class="hero-content hero-enter">
                <p class="eyebrow">Jammu &amp; Kashmir · Established <?= h($siteMeta['established']) ?></p>
                <h1>Tourist Trade<br>Interest Guild</h1>
                <p class="hero-copy"><?= h($siteMeta['tagline']) ?></p>
                <div class="actions">
                    <a class="button" href="<?= h(pageUrl($siteRoot, 'membership')) ?>">Explore membership <span aria-hidden="true">↗</span></a>
                    <a class="button secondary" href="<?= h(pageUrl($siteRoot, 'about')) ?>">About the guild</a>
                </div>
            </div>
            <aside class="hero-emblem hero-enter hero-enter-delay" aria-label="Guild credential summary">
                <div class="emblem-head">
                    <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Crest" width="58" height="52">
                    <div>
                        <p class="emblem-kicker">Official Trade Guild</p>
                        <strong><?= h($siteMeta['website']) ?></strong>
                    </div>
                </div>
                <p class="emblem-quote">“<?= h($siteMeta['formMotto']) ?>”</p>
                <div class="emblem-meta">
                    <span>Boulevard Road, Srinagar</span>
                    <a href="<?= h($application) ?>" download>Form PDF ↗</a>
                </div>
            </aside>
        </div>
    </section>

    <section class="tint home-updates-top" data-updates-root>
        <div class="wrap section">
            <?php $homeUpdates = ttigGetPublicUpdates($defaultUpdates); ?>
            <div class="section-head" data-reveal>
                <div>
                    <p class="eyebrow">Secretariat Desk · Latest Announcements</p>
                    <h2>Notices, Posts, News &amp; Events</h2>
                </div>
                <a class="text-link" href="<?= h(pageUrl($siteRoot, 'updates')) ?>">View all notices &amp; events →</a>
            </div>

            <?php if ($homeUpdates): ?>
                <div class="news-marquee" data-marquee aria-label="Latest news and notices ticker">
                    <span class="marquee-badge">Latest Updates</span>
                    <div class="marquee-viewport">
                        <div class="marquee-track">
                            <?php foreach (array_merge($homeUpdates, $homeUpdates) as $mqItem): ?>
                                <a class="marquee-item" href="<?= h($siteRoot) ?>?page=post&amp;id=<?= h(rawurlencode((string) ($mqItem['id'] ?? ''))) ?>">
                                    <span class="marquee-type"><?= h(ttigNormalizeUpdateType((string) ($mqItem['type'] ?? 'Notice'))) ?></span>
                                    <span><?= h((string) ($mqItem['title'] ?? '')) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <button class="marquee-toggle" type="button" data-marquee-toggle aria-pressed="false" aria-label="Pause news ticker">Pause</button>
                </div>
            <?php endif; ?>

            <div class="slider-toolbar">
                <?php $updatePlurals = ['Notice' => 'Notices', 'Post' => 'Posts', 'News' => 'News', 'Event' => 'Events']; ?>
                <div class="status-filter-pills updates-pills" role="navigation" aria-label="Filter updates by type">
                    <?php foreach (array_merge(['All'], $updateTypes) as $uType): ?>
                        <a class="<?= $uType === 'All' ? 'is-active' : '' ?>" href="<?= h(pageUrl($siteRoot, 'updates').($uType !== 'All' ? '&type='.rawurlencode($uType) : '')) ?>" data-update-type="<?= h($uType) ?>"><?= h($uType === 'All' ? 'All Updates' : ($updatePlurals[$uType] ?? $uType)) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($homeUpdates): ?>
                    <div class="slider-controls" aria-label="Slider controls">
                        <button class="slider-btn" type="button" data-slider-prev aria-label="Previous posts">‹</button>
                        <button class="slider-btn" type="button" data-slider-next aria-label="Next posts">›</button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$homeUpdates): ?>
                <div class="card spaced-top-sm empty-state">
                    <h3>No active notices at the moment</h3>
                    <p class="muted-copy">Official guild circulars, news, and upcoming trade events will appear here when published by the Secretariat.</p>
                </div>
            <?php else: ?>
                <div class="updates-slider" data-updates-slider>
                    <div class="updates-slider-track" data-slider-track>
                        <?php foreach ($homeUpdates as $upd): ?>
                            <?php renderUpdateCard($upd, $siteRoot, false, true); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="slider-dots" data-slider-dots aria-label="Slide indicators"></div>
                <div class="card spaced-top-sm empty-state" data-updates-empty hidden>
                    <h3>No updates in this category yet</h3>
                    <p class="muted-copy">Check back soon or view all guild updates.</p>
                    <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, 'updates')) ?>" data-updates-reset>Show All Updates</a>
                </div>
            <?php endif; ?>

            <?php renderEventCalendarWidget($homeUpdates, $siteRoot, 'Guild Event Calendar', 'Event Calendar Widget · Schedule'); ?>
        </div>
    </section>

    <section class="stats-bar" aria-label="Key guild facts">
        <div class="wrap stats-grid">
            <?php foreach ($highlights as $idx => $item): ?>
                <div class="stat-item" data-reveal style="--d:<?= $idx * 60 ?>ms">
                    <strong><?= h($item['value']) ?></strong>
                    <span><?= h($item['label']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="wrap section media-split">
        <figure class="editorial-frame" data-reveal>
            <img src="<?= h($assetBase) ?>ttig-houseboats.jpg" alt="Traditional carved Kashmiri cedarwood houseboats on Dal Lake at morning golden hour" loading="lazy">
            <figcaption>Dal Lake heritage houseboats &amp; Zabarwan hills, Srinagar — heart of Kashmir’s travel trade.</figcaption>
        </figure>
        <div data-reveal style="--d:90ms">
            <p class="eyebrow">Our Purpose</p>
            <h2>A collective voice for the travel trade</h2>
            <p class="lead-p"><?= h($about[0]) ?></p>
            <p><?= h($about[1]) ?></p>
            <p class="charter-badge">Apolitical · Secular · Non-Sectarian · Non-Regional</p>
            <a class="text-link" href="<?= h(pageUrl($siteRoot, 'about')) ?>">Read our full story &amp; history →</a>
        </div>
    </section>

    <section class="tint">
        <div class="wrap section">
            <div class="section-head" data-reveal>
                <div>
                    <p class="eyebrow">Who We Represent</p>
                    <h2>Uniting every pillar of Kashmir’s tourism economy</h2>
                </div>
                <p class="section-intro-copy">TTIG brings together licensed tourism businesses across Jammu &amp; Kashmir onto one collaborative, ethical platform.</p>
            </div>
            <div class="sectors-layout">
                <div class="sector-ledger">
                    <?php foreach ($tradeSectors as $idx => $sector): ?>
                        <article class="sector-row" data-reveal style="--d:<?= $idx * 70 ?>ms">
                            <span class="sector-index">0<?= $idx + 1 ?></span>
                            <div>
                                <p class="eyebrow"><?= h($sector['tag']) ?></p>
                                <h3><?= h($sector['title']) ?></h3>
                                <p><?= h($sector['desc']) ?></p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <figure class="editorial-frame tall-frame" data-reveal style="--d:120ms">
                    <img src="<?= h($assetBase) ?>ttig-hospitality.jpg" alt="Kashmiri walnut wood handicrafts, saffron, dry fruits, and heritage hospitality lounge" loading="lazy">
                    <figcaption>Hospitality, heritage crafts, and destination specialists working in unity.</figcaption>
                </figure>
            </div>
        </div>
    </section>

    <section class="wrap section">
        <div class="section-head" data-reveal>
            <div>
                <p class="eyebrow">What We Do</p>
                <h2>Core objectives &amp; trade advocacy</h2>
            </div>
            <a class="text-link" href="<?= h(pageUrl($siteRoot, 'activities')) ?>">View all 7 objectives &amp; roadmap →</a>
        </div>
        <div class="objective-ledger">
            <?php foreach (array_slice($objectives, 0, 6) as $idx => $obj): ?>
                <article class="objective-item" data-reveal style="--d:<?= $idx * 55 ?>ms">
                    <span class="objective-code"><?= h($obj['code']) ?></span>
                    <h3><?= h($obj['title']) ?></h3>
                    <p><?= h($obj['desc']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="forest-band">
        <div class="wrap section">
            <div class="forest-header" data-reveal>
                <div>
                    <p class="eyebrow">Our Commitment to the Tourism Fraternity</p>
                    <h2>Six principles guiding every guild initiative</h2>
                </div>
                <p>Working across Jammu &amp; Kashmir to preserve natural heritage while empowering tourism professionals.</p>
            </div>
            <div class="pillars-grid">
                <?php foreach ($commitmentPillars as $idx => $item): ?>
                    <article class="pillar-card" data-reveal style="--d:<?= $idx * 55 ?>ms">
                        <span class="pillar-num">0<?= $idx + 1 ?></span>
                        <h3><?= h($item['pillar']) ?></h3>
                        <p><?= h($item['desc']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <figure class="wide-showcase" data-reveal style="--d:100ms">
                <img src="<?= h($assetBase) ?>ttig-valley.jpg" alt="Lush alpine meadow, pine forests, and clear mountain stream in Kashmir valley" loading="lazy">
                <figcaption>Area of Operation: Throughout Jammu &amp; Kashmir — promoting responsible tourism and natural resource conservation.</figcaption>
            </figure>
        </div>
    </section>

    <section class="wrap section">
        <div class="media-split reverse-on-desktop">
            <div data-reveal>
                <p class="eyebrow">People Behind the Guild</p>
                <h2>Leadership &amp; democratic governance</h2>
                <p>Led by elected office bearers and guided by founding members, TTIG’s Managing Committee serves a two-year constitutional term to safeguard industry integrity and representation.</p>
                <a class="text-link spaced-top-sm" style="display:inline-block;" href="<?= h(pageUrl($siteRoot, 'leadership')) ?>">Meet the full Executive &amp; Managing Committee →</a>
            </div>
            <figure class="editorial-frame" data-reveal style="--d:90ms">
                <img src="<?= h($assetBase) ?>ttig-conference.jpg" alt="Tourism industry executives seated in a Srinagar heritage wood-paneled conference hall" loading="lazy">
                <figcaption>Executive leadership &amp; travel trade consultations in Srinagar.</figcaption>
            </figure>
        </div>

        <?php $homeLeaderGroups = ttigBuildLeadershipGroups($leadership); ?>
        <div class="home-leadership-sections spaced-top" data-reveal style="--d:110ms">
            <?php foreach ($homeLeaderGroups as $grpTitle => $grpMembers): ?>
                <div class="home-leadership-group">
                    <h3 class="home-leadership-subhead"><?= h($grpTitle) ?></h3>
                    <div class="home-leadership-grid">
                        <?php foreach ($grpMembers as $leader): ?>
                            <article class="card leader-photo-card">
                                <?php renderLeaderPhotoBadge($leader, $siteRoot); ?>
                                <div class="leader-photo-meta">
                                    <p class="eyebrow"><?= h((string) ($leader['role'] ?? '')) ?></p>
                                    <h3><?= h((string) ($leader['name'] ?? '')) ?></h3>
                                    <?php if (!empty($leader['firm'])): ?>
                                        <p class="leader-firm"><?= h((string) $leader['firm']) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($leader['phone'])): ?>
                                        <a class="leader-phone" href="tel:<?= h((string) preg_replace('/[^+\d]/', '', (string) $leader['phone'])) ?>"><?= h((string) $leader['phone']) ?></a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="join-band" data-reveal>
        <div class="wrap section split">
            <div>
                <p class="eyebrow">Membership</p>
                <h2>Become a guild member</h2>
                <p class="muted-copy">Open to Jammu &amp; Kashmir travel agents, tour operators, and tourism service providers with 2+ years in business.</p>
            </div>
            <div class="join-actions-box">
                <p>Verify your eligibility online, review the supporting document checklist, and download the official 5-page application packet for signature and proposer endorsement.</p>
                <div class="actions">
                    <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, 'apply')) ?>">Fill Online Form →</a>
                    <a class="button outline-dark" href="<?= h(pageUrl($siteRoot, 'membership')) ?>">Eligibility &amp; PDF</a>
                </div>
            </div>
        </div>
    </section>

<?php break; case 'about': ?>
    <?php renderPageBanner(
        'Since 1 April 2012',
        'About the Guild',
        'Promoting, protecting, and strengthening the travel and tourism trade across Jammu & Kashmir through collective representation.',
        $assetBase.'ttig-houseboats.jpg'
    ); ?>

    <div class="wrap section">
        <section class="media-split">
            <figure class="editorial-frame" data-reveal>
                <img src="<?= h($assetBase) ?>ttig-houseboats.jpg" alt="Carved cedarwood houseboats on Dal Lake in Srinagar" loading="lazy">
                <figcaption>Founded in Srinagar on 1 April 2012 to unite Kashmir’s travel and hospitality stakeholders.</figcaption>
            </figure>
            <div data-reveal style="--d:80ms">
                <p class="eyebrow">Section 01 · About TTIG</p>
                <h2>Who we are</h2>
                <?php foreach ($about as $paragraph): ?>
                    <p><?= h($paragraph) ?></p>
                <?php endforeach; ?>
                <div class="tag-row">
                    <span>Apolitical</span>
                    <span>Secular</span>
                    <span>Non-Sectarian</span>
                    <span>Non-Regional</span>
                </div>
            </div>
        </section>

        <section class="section-block spaced-top">
            <div class="section-head" data-reveal>
                <div>
                    <p class="eyebrow">Section 02 · History &amp; Foundation</p>
                    <h2>Founding Members (1 April 2012)</h2>
                </div>
                <p class="section-intro-copy">Recognising the need for a common organisation to protect and advance the interests of the travel trade in Jammu &amp; Kashmir, four industry pioneers established TTIG with a commitment to collective representation and professional integrity.</p>
            </div>
            <div class="sector-ledger sector-ledger--2col">
                <?php foreach ($founders as $idx => $founder): ?>
                    <article class="sector-row" data-reveal style="--d:<?= $idx * 65 ?>ms">
                        <span class="sector-index"><?= h($founder['num']) ?></span>
                        <div>
                            <p class="eyebrow role-tag"><?= h($founder['role']) ?></p>
                            <h3><?= h($founder['name']) ?></h3>
                            <p class="firm-name"><?= h($founder['firm']) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="media-split spaced-top">
            <div data-reveal>
                <p class="eyebrow">Section 03 &amp; 04 · Area of Operation &amp; Vision</p>
                <h2>Throughout Jammu &amp; Kashmir</h2>
                <p>The constitutional area of operation of TTIG extends throughout Jammu &amp; Kashmir, working continuously towards the growth, development, and promotion of the travel and tourism trade across the region.</p>
                <div class="vision-box">
                    <h3>Our Vision</h3>
                    <?php foreach ($vision as $v): ?>
                        <p><?= h($v) ?></p>
                    <?php endforeach; ?>
                </div>
            </div>
            <figure class="editorial-frame" data-reveal style="--d:80ms">
                <img src="<?= h($assetBase) ?>ttig-valley.jpg" alt="Alpine valley, pine forests, and mountain river in Jammu and Kashmir" loading="lazy">
                <figcaption>Sustainable growth across every valley and tourism circuit of Jammu &amp; Kashmir.</figcaption>
            </figure>
        </section>

        <section class="section-block spaced-top">
            <p class="eyebrow" data-reveal>Section 05 · Our Mission</p>
            <h2 data-reveal>Eight-point mandate for trade progress</h2>
            <ol class="numbered-grid">
                <?php foreach ($mission as $idx => $item): ?>
                    <li data-reveal style="--d:<?= ($idx % 4) * 55 ?>ms">
                        <span class="num-badge"><?= h(sprintf('%02d', $idx + 1)) ?></span>
                        <span><?= h($item) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <section class="section-block spaced-top">
            <p class="eyebrow" data-reveal>Section 10 · Our Commitment</p>
            <h2 data-reveal>What TTIG stands for</h2>
            <div class="objective-ledger">
                <?php foreach ($commitmentPillars as $idx => $item): ?>
                    <article class="objective-item" data-reveal style="--d:<?= $idx * 55 ?>ms">
                        <span class="objective-code">0<?= $idx + 1 ?></span>
                        <h3><?= h($item['pillar']) ?></h3>
                        <p><?= h($item['desc']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="message-panel spaced-top" data-reveal>
            <p class="eyebrow">Section 12 · Our Message</p>
            <h2>A collective responsibility for Jammu &amp; Kashmir</h2>
            <div class="message-columns">
                <?php foreach ($guildMessage as $para): ?>
                    <p><?= h($para) ?></p>
                <?php endforeach; ?>
            </div>
            <div class="message-signoff">
                <strong><?= h($siteMeta['fullName']) ?> (TTIG)</strong>
                <span><?= h($siteMeta['tagline']) ?></span>
            </div>
        </section>
    </div>

<?php break; case 'activities': ?>
    <?php renderPageBanner(
        'Across Jammu & Kashmir',
        'Our Work & Future Roadmap',
        'Seven core constitutional objectives, nine active industry programmes, and our long-term strategic roadmap for Kashmir tourism.',
        $assetBase.'ttig-valley.jpg'
    ); ?>

    <div class="wrap section">
        <div class="section-head" data-reveal>
            <div>
                <p class="eyebrow">Section 06 · Constitutional Mandate</p>
                <h2>Core Objectives (A–G)</h2>
            </div>
            <p class="section-intro-copy">Every activity undertaken by TTIG is anchored in seven core objectives defined to protect, represent, and elevate the tourism trade.</p>
        </div>
        <div class="objective-ledger">
            <?php foreach ($objectives as $idx => $obj): ?>
                <article class="objective-item" data-reveal style="--d:<?= ($idx % 3) * 55 ?>ms">
                    <span class="objective-code"><?= h($obj['code']) ?></span>
                    <h3><?= h($obj['title']) ?></h3>
                    <p><?= h($obj['desc']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>

        <section class="section-block spaced-top">
            <div class="media-split">
                <figure class="editorial-frame" data-reveal>
                    <img src="<?= h($assetBase) ?>ttig-conference.jpg" alt="Travel trade leaders in a structured roundtable discussion in Srinagar" loading="lazy">
                    <figcaption>Industry advocacy, B2B networking, and stakeholder dialogue across Kashmir.</figcaption>
                </figure>
                <div data-reveal style="--d:80ms">
                    <p class="eyebrow">Section 07 · In Action</p>
                    <h2>Activities &amp; Initiatives</h2>
                    <p>TTIG translates policy advocacy into tangible programmes for members—from seasonal B2B networking and destination promotion to dispute mediation and digital readiness.</p>
                    <p class="charter-badge">Institutional Cooperation: TASK · TAAK · JKTA · TAAI · TAFI · IATA · IATO · ADTOI</p>
                </div>
            </div>
            <div class="objective-ledger spaced-top-sm">
                <?php foreach ($activities as $idx => $act): ?>
                    <article class="objective-item" data-reveal style="--d:<?= ($idx % 3) * 55 ?>ms">
                        <span class="objective-code">0<?= $idx + 1 ?></span>
                        <h3><?= h($act['title']) ?></h3>
                        <p><?= h($act['desc']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section-block spaced-top">
            <p class="eyebrow" data-reveal>Section 11 · Looking Ahead</p>
            <h2 data-reveal>Our Future Roadmap</h2>
            <p class="section-intro-copy" data-reveal>Nine strategic priorities guiding TTIG’s next phase of organisational growth, digital adoption, and sustainable destination stewardship.</p>
            <ol class="numbered-grid">
                <?php foreach ($roadmap as $idx => $step): ?>
                    <li data-reveal style="--d:<?= ($idx % 4) * 50 ?>ms">
                        <span class="num-badge"><?= h(sprintf('%02d', $idx + 1)) ?></span>
                        <span><?= h($step) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>

<?php break; case 'leadership': ?>
    <?php renderPageBanner(
        'Section 08 & 09 · Office Bearers',
        'Leadership & Governance',
        'The present leadership and Managing Committee are committed to carrying forward the vision of our founding members while strengthening the tourism fraternity.',
        $assetBase.'ttig-conference.jpg'
    ); ?>

    <div class="wrap section">
        <?php foreach (ttigBuildLeadershipGroups($leadership) as $group => $members): ?>
            <section class="leadership-group">
                <p class="eyebrow" data-reveal><?= h(str_contains($group, 'Executive') ? 'Elected Office Bearers · 2024–2026' : 'Founders & Stewardship') ?></p>
                <h2 data-reveal><?= h($group) ?></h2>
                <div class="cards">
                    <?php foreach ($members as $idx => $member): ?>
                        <article class="card person-card" data-reveal style="--d:<?= ($idx % 3) * 60 ?>ms">
                            <?php renderLeaderPhotoBadge($member, $siteRoot, 'leader-photo-box leader-photo-lg'); ?>
                            <div class="leader-photo-meta">
                                <p class="eyebrow"><?= h((string) ($member['role'] ?? '')) ?></p>
                                <h3><?= h((string) ($member['name'] ?? '')) ?></h3>
                                <?php if (!empty($member['firm'])): ?>
                                    <p class="leader-firm"><?= h((string) $member['firm']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($member['phone'])): ?>
                                    <a class="leader-phone" href="tel:<?= h((string) preg_replace('/[^+\d]/', '', (string) $member['phone'])) ?>"><?= h((string) $member['phone']) ?></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>

        <section class="media-split spaced-top">
            <div data-reveal>
                <p class="eyebrow">Organisational Governance</p>
                <h2>Constitutional Structure &amp; Quorum</h2>
                <p>The Managing Committee comprises elected office bearers and committee members dedicated to transparent representation. The constitution provides for a <strong>two-year term</strong> for office bearers and requires a <strong>two-thirds quorum</strong> for Managing Committee and General Body meetings.</p>
                <p>Membership enrolment, verification records, and guild registers are maintained under the custody of the General Secretary.</p>
                <h3 class="subhead-sm">Managing Committee Composition</h3>
                <?php renderList($governanceStructure); ?>
            </div>
            <figure class="editorial-frame" data-reveal style="--d:80ms">
                <img src="<?= h($assetBase) ?>ttig-conference.jpg" alt="Managing Committee council meeting in Srinagar" loading="lazy">
                <figcaption>Democratic two-year term governance and regular Managing Committee reviews.</figcaption>
            </figure>
        </section>
    </div>

<?php break; case 'membership': ?>
    <?php renderPageBanner(
        '“'.$siteMeta['formMotto'].'”',
        'Join TTIG',
        'Membership is open to eligible tourism professionals based in Jammu & Kashmir, subject to application scrutiny, office inspection, and Managing Committee ratification.',
        $assetBase.'ttig-hospitality.jpg',
        '<div class="actions"><a class="button" href="'.h(pageUrl($siteRoot, 'apply')).'">Fill Online Application Form →</a><a class="button secondary" href="'.h($application).'" download>Download Blank PDF</a></div>'
    ); ?>

    <div class="wrap section">
        <section id="eligibility-check" class="split-panel">
            <div data-reveal>
                <p class="eyebrow">Step 01 · Pre-Check</p>
                <h2>Membership Eligibility</h2>
                <p>Use this quick self-check to confirm your business meets all four constitutional requirements before preparing your paperwork.</p>
                <div class="tag-row">
                    <span>Travel Agent / Tour Operator</span>
                    <span>Hotel / Houseboat / Resort</span>
                    <span>Handicrafts / Dry Fruits</span>
                    <span>Transport / Airlines</span>
                </div>
            </div>
            <div class="interactive-card" data-reveal style="--d:80ms">
                <div class="check-list">
                    <?php foreach ($eligibility as $idx => $item): ?>
                        <label class="check-item">
                            <input type="checkbox" data-eligibility-check>
                            <span>
                                <strong><?= h($item['title']) ?></strong>
                                <small><?= h($item['detail']) ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="check-result" data-eligibility-status aria-live="polite">
                    Tick each requirement above to verify your firm’s eligibility before downloading the form.
                </p>
            </div>
        </section>

        <section class="section-block spaced-top">
            <p class="eyebrow">Step 02 · Application Procedure</p>
            <h2>How to apply for membership</h2>
            <ol class="numbered-grid">
                <li>
                    <span class="num-badge">01</span>
                    <span><strong>Complete Application Form:</strong> Download the 5-page PDF and fill in registered company details, business line, legal status (Corporation / Pvt. Ltd. / Partnership / Sole Prop.), and particulars of two Authorised Representatives.</span>
                </li>
                <li>
                    <span class="num-badge">02</span>
                    <span><strong>Print Letterhead Declaration:</strong> Print the 5-clause Applicant Declaration on your official company letterhead and sign it with your firm or company stamp.</span>
                </li>
                <li>
                    <span class="num-badge">03</span>
                    <span><strong>Obtain 2 Member Endorsements:</strong> Secure signatures, stamps, and member details from two existing TTIG members acting as <em>Introducer (Proposer)</em> and <em>Supporter (Seconder)</em>. <a href="<?= h(pageUrl($siteRoot, 'directory')) ?>">Browse the Membership Directory →</a></span>
                </li>
                <li>
                    <span class="num-badge">04</span>
                    <span><strong>Submit &amp; Remit Fee:</strong> Attach all mandatory copies and contact the TTIG Registered Head Office on Boulevard Road, Srinagar to submit your file and remit the ₹10,000 Registration Fee &amp; ₹5,000 Yearly Rental.</span>
                </li>
            </ol>
        </section>

        <section class="split-panel spaced-top">
            <div>
                <p class="eyebrow">Step 03 · Paperwork Checklist</p>
                <h2>Supporting Documents</h2>
                <p>Prepare physical copies of every item below for submission alongside your signed application.</p>
                <p class="doc-progress-pill" data-doc-progress aria-live="polite">0 of <?= count($documents) ?> document items checked</p>
            </div>
            <div class="interactive-card" data-reveal style="--d:80ms">
                <div class="check-list">
                    <?php foreach ($documents as $doc): ?>
                        <label class="check-item compact">
                            <input type="checkbox" data-doc-check>
                            <span><?= h($doc) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="section-block spaced-top">
            <div class="cards cards-2">
                <article class="card">
                    <p class="eyebrow">Declaration by the Applicant</p>
                    <h3>To be printed &amp; signed on letterhead</h3>
                    <ul class="clause-list">
                        <?php foreach ($declarationClauses as $code => $clause): ?>
                            <li><strong><?= h($code) ?>.</strong> <?= h($clause) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </article>
                <article class="card">
                    <p class="eyebrow">Membership Fees &amp; Validity</p>
                    <h3>Constitutional Fee Structure</h3>
                    <div class="fee-grid">
                        <div class="fee-box">
                            <small>Registration Fee (One-Time)</small>
                            <strong>₹10,000</strong>
                            <span>Non-refundable upon admission</span>
                        </div>
                        <div class="fee-box">
                            <small>Yearly Rental (Annual)</small>
                            <strong>₹5,000 / year</strong>
                            <span>Validity: April to March (renewable after March)</span>
                        </div>
                    </div>
                    <p class="notice spaced-top-sm">
                        Membership carries a one-time Registration Fee of <strong>₹10,000</strong> and an annual Yearly Rental of <strong>₹5,000</strong> (April to March term). Please <a href="<?= h(pageUrl($siteRoot, 'contact')) ?>">contact the TTIG office</a> for Secretariat remittance details prior to payment.
                    </p>
                </article>
            </div>
        </section>

        <section class="section-block spaced-top">
            <p class="eyebrow">Internal Office Use · Post-Submission</p>
            <h2>How your application is reviewed</h2>
            <div class="cards cards-4">
                <?php $stepNum = 1; foreach ($officeScrutinySteps as $title => $desc): ?>
                    <article class="card">
                        <span class="code-pill">0<?= $stepNum++ ?></span>
                        <h3><?= h($title) ?></h3>
                        <p><?= h($desc) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

<?php break; case 'directory': ?>
    <?php
    $directoryEntries = ttigBuildPublicDirectory($founders, $siteRoot);
    $dirQuery = trim((string) ($_GET['q'] ?? ''));
    $dirCategory = trim((string) ($_GET['category'] ?? 'All'));
    $dirLetter = strtoupper(trim((string) ($_GET['letter'] ?? 'All')));
    if ($dirCategory !== 'All' && !in_array($dirCategory, $directoryCategories, true)) {
        $dirCategory = 'All';
    }
    if ($dirLetter !== 'ALL' && !preg_match('/^[A-Z#]$/', $dirLetter)) {
        $dirLetter = 'All';
    } elseif ($dirLetter === 'ALL') {
        $dirLetter = 'All';
    }
    $activeCategories = [];
    $activeLetters = [];
    foreach ($directoryEntries as $entry) {
        $activeCategories[$entry['category']] = true;
        $activeLetters[$entry['alpha'] ?? '#'] = true;
    }
    $filteredDirectory = array_values(array_filter($directoryEntries, static function (array $entry) use ($dirQuery, $dirCategory, $dirLetter): bool {
        if ($dirCategory !== 'All' && $entry['category'] !== $dirCategory) {
            return false;
        }
        if ($dirLetter !== 'All' && ($entry['alpha'] ?? '#') !== $dirLetter) {
            return false;
        }
        if ($dirQuery === '') {
            return true;
        }
        $haystack = strtolower(implode(' ', [
            $entry['firm_name'],
            $entry['category'],
            $entry['representative'],
            $entry['membership_no'],
            $entry['location'],
            $entry['badge'],
            $entry['about_company'] ?? '',
        ]));
        return str_contains($haystack, strtolower($dirQuery));
    }));
    ?>
    <?php renderPageBanner(
        'Official Guild Roster · Alphabetical A–Z',
        'Membership Directory',
        'Browse TTIG registered travel agents, tour operators, hotels, houseboats, handicraft emporiums, and transport partners in alphabetical order. Select any firm to view its complete profile.',
        $assetBase.'ttig-boulevard.jpg',
        '<div class="actions"><a class="button" href="'.h(pageUrl($siteRoot, 'apply')).'">Apply for Membership →</a><a class="button secondary" href="'.h(pageUrl($siteRoot, 'membership')).'">Eligibility &amp; Criteria</a></div>'
    ); ?>

    <section class="stats-bar" aria-label="Directory summary">
        <div class="wrap stats-grid">
            <div class="stat-item">
                <strong><?= count($directoryEntries) ?></strong>
                <span>Listed Member Firms</span>
            </div>
            <div class="stat-item">
                <strong><?= count($activeCategories) ?></strong>
                <span>Represented Trade Sectors</span>
            </div>
            <div class="stat-item">
                <strong>A – Z</strong>
                <span>Alphabetical Directory</span>
            </div>
            <div class="stat-item">
                <strong>J&amp;K Wide</strong>
                <span>Verified Guild Network</span>
            </div>
        </div>
    </section>

    <div class="wrap section" data-directory-root>
        <div class="card directory-controls">
            <form class="admin-search-form directory-search-form" method="get" action="<?= h($siteRoot) ?>">
                <input type="hidden" name="page" value="directory">
                <?php if ($dirCategory !== 'All'): ?>
                    <input type="hidden" name="category" value="<?= h($dirCategory) ?>">
                <?php endif; ?>
                <?php if ($dirLetter !== 'All'): ?>
                    <input type="hidden" name="letter" value="<?= h($dirLetter) ?>">
                <?php endif; ?>
                <input type="search" name="q" value="<?= h($dirQuery) ?>" placeholder="Search by firm name, representative, membership no., or city..." aria-label="Search membership directory" data-directory-search>
                <button class="button dark-btn" type="submit">Search Directory</button>
            </form>
            <div class="directory-toolbar-bottom">
                <div class="status-filter-pills directory-pills" role="navigation" aria-label="Filter by trade category">
                    <?php foreach (array_merge(['All'], $directoryCategories) as $cat): ?>
                        <?php
                        $catHref = pageUrl($siteRoot, 'directory')
                            .($cat !== 'All' ? '&category='.rawurlencode($cat) : '')
                            .($dirLetter !== 'All' ? '&letter='.rawurlencode($dirLetter) : '')
                            .($dirQuery !== '' ? '&q='.rawurlencode($dirQuery) : '');
                        ?>
                        <a class="<?= $dirCategory === $cat ? 'is-active' : '' ?>" href="<?= h($catHref) ?>" data-directory-cat="<?= h($cat) ?>"><?= h($cat) ?></a>
                    <?php endforeach; ?>
                </div>
                <p class="directory-count" data-directory-count aria-live="polite">
                    Showing <?= count($filteredDirectory) ?> of <?= count($directoryEntries) ?> member<?= count($directoryEntries) === 1 ? '' : 's' ?>
                </p>
            </div>
            <div class="alpha-filter-bar" role="navigation" aria-label="Filter directory alphabetically">
                <?php
                $allLetterHref = pageUrl($siteRoot, 'directory')
                    .($dirCategory !== 'All' ? '&category='.rawurlencode($dirCategory) : '')
                    .($dirQuery !== '' ? '&q='.rawurlencode($dirQuery) : '');
                ?>
                <a class="alpha-pill<?= $dirLetter === 'All' ? ' is-active' : '' ?>" href="<?= h($allLetterHref) ?>" data-directory-alpha="All">All</a>
                <?php foreach (range('A', 'Z') as $ch): ?>
                    <?php if (isset($activeLetters[$ch])): ?>
                        <?php
                        $chHref = pageUrl($siteRoot, 'directory')
                            .'&letter='.$ch
                            .($dirCategory !== 'All' ? '&category='.rawurlencode($dirCategory) : '')
                            .($dirQuery !== '' ? '&q='.rawurlencode($dirQuery) : '');
                        ?>
                        <a class="alpha-pill<?= $dirLetter === $ch ? ' is-active' : '' ?>" href="<?= h($chHref) ?>" data-directory-alpha="<?= h($ch) ?>"><?= h($ch) ?></a>
                    <?php else: ?>
                        <span class="alpha-pill is-disabled" aria-disabled="true"><?= h($ch) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!$directoryEntries): ?>
            <div class="card spaced-top-sm empty-state">
                <h3>Directory listings are being updated</h3>
                <p class="muted-copy">Verified guild members will appear here once published by the TTIG Secretariat.</p>
                <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, 'apply')) ?>">Apply for Membership</a>
            </div>
        <?php else: ?>
            <div class="directory-summary-grid spaced-top-sm">
                <?php foreach ($directoryEntries as $entry): ?>
                    <?php
                    $alpha = (string) ($entry['alpha'] ?? '#');
                    $matchesServerFilter = ($dirCategory === 'All' || $entry['category'] === $dirCategory)
                        && ($dirLetter === 'All' || $alpha === $dirLetter);
                    $searchBlob = strtolower(implode(' ', [
                        $entry['firm_name'],
                        $entry['category'],
                        $entry['representative'],
                        $entry['membership_no'],
                        $entry['location'],
                        $entry['badge'],
                        $entry['about_company'] ?? '',
                    ]));
                    if ($matchesServerFilter && $dirQuery !== '') {
                        $matchesServerFilter = str_contains($searchBlob, strtolower($dirQuery));
                    }
                    $isFounding = str_contains(strtolower((string) ($entry['badge'] ?? '')), 'founding');
                    $aboutText = trim((string) ($entry['about_company'] ?? ''));
                    $aboutSnippet = $aboutText !== ''
                        ? mb_strimwidth($aboutText, 0, 96, '…')
                        : 'Registered travel & tourism enterprise affiliated with TTIG Jammu & Kashmir.';
                    $profileUrl = $siteRoot.'?page=member&id='.rawurlencode((string) ($entry['profile_id'] ?? ''));
                    ?>
                    <article class="card member-thumb-card<?= $isFounding ? ' is-founding' : '' ?>" data-reveal data-directory-card data-category="<?= h($entry['category']) ?>" data-alpha="<?= h($alpha) ?>" data-search="<?= h($searchBlob) ?>"<?= $matchesServerFilter ? '' : ' hidden' ?>>
                        <a class="member-thumb-stage" href="<?= h($profileUrl) ?>" aria-label="<?= h($entry['firm_name']) ?> — View Full Profile">
                            <?php renderMemberPhotoBox($entry, $siteRoot); ?>
                            <div class="member-stage-top">
                                <span class="member-alpha-tag" title="Alphabetical Index <?= h($alpha) ?>"><?= h($alpha) ?></span>
                                <div class="member-badges">
                                    <span class="member-cat-pill"><?= h($entry['category']) ?></span>
                                    <?php if ($entry['dot_approved'] === 'Yes'): ?>
                                        <span class="member-dot-pill">JK Tourism Approved</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="member-stage-logo">
                                <?php renderMemberLogoBox($entry, $siteRoot); ?>
                            </div>
                        </a>

                        <div class="member-thumb-content">
                            <div class="member-thumb-body">
                                <h3><a href="<?= h($profileUrl) ?>"><?= h($entry['firm_name']) ?></a></h3>
                                <?php if ($entry['representative'] !== '' || $entry['location'] !== ''): ?>
                                    <p class="member-thumb-rep">
                                        <?= h($entry['representative'] !== '' ? $entry['representative'] : 'TTIG Member') ?>
                                        <?= $entry['location'] !== '' ? ' · '.h($entry['location']) : '' ?>
                                    </p>
                                <?php endif; ?>
                                <p class="member-thumb-excerpt"><?= h($aboutSnippet) ?></p>
                            </div>

                            <div class="member-thumb-foot">
                                <span class="member-role-note"><?= h($entry['badge']) ?></span>
                                <a class="text-link member-profile-link" href="<?= h($profileUrl) ?>">Full Profile →</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="card spaced-top-sm empty-state" data-directory-empty<?= $filteredDirectory ? ' hidden' : '' ?>>
                <h3>No matching members found</h3>
                <p class="muted-copy">Try a different search term, letter, or reset the category filter.</p>
                <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, 'directory')) ?>" data-directory-reset>Show All Members</a>
            </div>
        <?php endif; ?>

        <div class="notice spaced-top-sm directory-note">
            <strong>Official Directory &amp; Member Verification:</strong> Founding member firms and applicants whose membership numbers have been allotted by the Managing Committee are listed alphabetically A–Z. Select any member thumbnail to view the complete firm profile.
        </div>
    </div>

<?php break; case 'member': ?>
    <?php
    $directoryEntries = ttigBuildPublicDirectory($founders, $siteRoot);
    $memberId = trim((string) ($_GET['id'] ?? ''));
    $memberIdx = -1;
    $memberEntry = null;
    foreach ($directoryEntries as $i => $mRow) {
        if (($mRow['profile_id'] ?? '') === $memberId) {
            $memberEntry = $mRow;
            $memberIdx = $i;
            break;
        }
    }
    if ($memberEntry) {
        $rawWebsite = trim((string) $memberEntry['website']);
        $websiteHref = '';
        if ($rawWebsite !== '') {
            $websiteHref = preg_match('#^https?://#i', $rawWebsite) ? $rawWebsite : 'https://'.$rawWebsite;
        }
        $prevMember = $memberIdx > 0 ? $directoryEntries[$memberIdx - 1] : null;
        $nextMember = ($memberIdx >= 0 && $memberIdx + 1 < count($directoryEntries)) ? $directoryEntries[$memberIdx + 1] : null;
    }
    ?>
    <?php if (!$memberEntry): ?>
        <?php renderPageBanner(
            'Membership Directory',
            'Member Profile Not Found',
            'The requested member profile may have been updated or moved. Browse the alphabetical Membership Directory below.',
            $assetBase.'ttig-boulevard.jpg',
            '<div class="actions"><a class="button" href="'.h(pageUrl($siteRoot, 'directory')).'">← Back to Membership Directory</a></div>'
        ); ?>
    <?php else: ?>
        <?php renderPageBanner(
            (string) ($memberEntry['category'] ?? 'TTIG Member'),
            (string) ($memberEntry['firm_name'] ?? ''),
            trim((string) ($memberEntry['representative'] ?? '')) !== ''
                ? 'Represented by '.(string) $memberEntry['representative'].' · '.(string) (($memberEntry['location'] ?? '') ?: 'Jammu & Kashmir')
                : 'Registered Member · Tourist Trade Interest Guild (Jammu & Kashmir)',
            $assetBase.'ttig-boulevard.jpg',
            '<div class="actions"><a class="button secondary" href="'.h(pageUrl($siteRoot, 'directory')).'">← All Members (A–Z)</a></div>'
        ); ?>

        <div class="wrap section">
            <article class="card member-full-card<?= str_contains(strtolower((string) ($memberEntry['badge'] ?? '')), 'founding') ? ' is-founding' : '' ?>" data-reveal>
                <div class="member-full-head">
                    <?php renderMemberLogoBox($memberEntry, $siteRoot, true); ?>
                    <?php renderMemberPhotoBox($memberEntry, $siteRoot, true); ?>
                    <div class="member-head-main">
                        <div class="member-badges">
                            <span class="member-cat-pill"><?= h((string) $memberEntry['category']) ?></span>
                            <?php if ($memberEntry['badge'] !== ''): ?>
                                <span class="member-role-pill"><?= h((string) $memberEntry['badge']) ?></span>
                            <?php endif; ?>
                            <?php if ($memberEntry['dot_approved'] === 'Yes'): ?>
                                <span class="member-dot-pill">JK Tourism Approved</span>
                            <?php endif; ?>
                        </div>
                        <h2><?= h((string) $memberEntry['firm_name']) ?></h2>
                        <?php if ($memberEntry['membership_no'] !== '' || $memberEntry['member_since'] !== ''): ?>
                            <p class="member-id-line">
                                <?php if ($memberEntry['membership_no'] !== ''): ?>
                                    <span><strong>Membership No:</strong> <?= h((string) $memberEntry['membership_no']) ?></span>
                                <?php endif; ?>
                                <?php if ($memberEntry['member_since'] !== ''): ?>
                                    <span><strong>Member Since:</strong> <?= h((string) $memberEntry['member_since']) ?></span>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="member-about-block">
                    <span class="member-sub-kicker">About Company</span>
                    <p class="member-about"><?= trim((string) ($memberEntry['about_company'] ?? '')) !== '' ? nl2br(h((string) $memberEntry['about_company'])) : 'Registered travel &amp; tourism enterprise affiliated with the Tourist Trade Interest Guild (TTIG), Jammu &amp; Kashmir.' ?></p>
                </div>

                <div class="member-full-details">
                    <span class="member-sub-kicker">Business &amp; Contact Particulars</span>
                    <dl class="member-meta-list member-meta-grid">
                        <?php if ($memberEntry['representative'] !== ''): ?>
                            <div>
                                <dt>Representative</dt>
                                <dd><?= h((string) $memberEntry['representative']) ?></dd>
                            </div>
                        <?php endif; ?>
                        <div>
                            <dt>Trade Sector</dt>
                            <dd><?= h((string) $memberEntry['category']) ?></dd>
                        </div>
                        <?php if ($memberEntry['location'] !== ''): ?>
                            <div>
                                <dt>Office Location</dt>
                                <dd><?= h((string) $memberEntry['location']) ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($memberEntry['phone'] !== ''): ?>
                            <div>
                                <dt>Phone</dt>
                                <dd><a href="tel:<?= h((string) preg_replace('/[^+\d]/', '', (string) $memberEntry['phone'])) ?>"><?= h((string) $memberEntry['phone']) ?></a></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($memberEntry['email'] !== ''): ?>
                            <div>
                                <dt>Email</dt>
                                <dd><a href="mailto:<?= h((string) $memberEntry['email']) ?>"><?= h((string) $memberEntry['email']) ?></a></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($websiteHref !== ''): ?>
                            <div>
                                <dt>Website</dt>
                                <dd><a href="<?= h($websiteHref) ?>" target="_blank" rel="noopener noreferrer"><?= h($rawWebsite) ?></a></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                </div>
            </article>

            <nav class="member-profile-nav spaced-top-sm" aria-label="Browse neighboring members">
                <div>
                    <?php if ($prevMember): ?>
                        <a class="button outline-dark" href="<?= h($siteRoot.'?page=member&id='.rawurlencode((string) $prevMember['profile_id'])) ?>">← <?= h((string) $prevMember['firm_name']) ?></a>
                    <?php else: ?>
                        <a class="button outline-dark" href="<?= h(pageUrl($siteRoot, 'directory')) ?>">← Directory Index (A–Z)</a>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if ($nextMember): ?>
                        <a class="button dark-btn" href="<?= h($siteRoot.'?page=member&id='.rawurlencode((string) $nextMember['profile_id'])) ?>"><?= h((string) $nextMember['firm_name']) ?> →</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    <?php endif; ?>

<?php break; case 'updates': ?>
    <?php
    $allUpdates = ttigGetPublicUpdates($defaultUpdates);
    $updQuery = trim((string) ($_GET['q'] ?? ''));
    $updType = trim((string) ($_GET['type'] ?? 'All'));
    if ($updType !== 'All' && !in_array($updType, $updateTypes, true)) {
        $updType = 'All';
    }
    $filteredUpdates = array_values(array_filter($allUpdates, static function (array $item) use ($updQuery, $updType): bool {
        if ($updType !== 'All' && ttigNormalizeUpdateType((string) ($item['type'] ?? '')) !== $updType) {
            return false;
        }
        if ($updQuery === '') {
            return true;
        }
        $haystack = strtolower(implode(' ', [
            (string) ($item['type'] ?? ''),
            (string) ($item['title'] ?? ''),
            (string) ($item['date_label'] ?? ''),
            (string) ($item['venue'] ?? ''),
            (string) ($item['summary'] ?? ''),
        ]));
        return str_contains($haystack, strtolower($updQuery));
    }));
    ?>
    <?php renderPageBanner(
        'Secretariat Desk · Announcements',
        'Notices, Posts, News & Events',
        'Official circulars, guild posts, tourism trade news, and upcoming industry events from the Tourist Trade Interest Guild.',
        $assetBase.'ttig-conference.jpg',
        '<div class="actions"><a class="button" href="'.h(pageUrl($siteRoot, 'contact')).'">Contact Secretariat →</a><a class="button secondary" href="'.h(pageUrl($siteRoot, 'directory')).'">Membership Directory</a></div>'
    ); ?>

    <div class="wrap section" data-updates-root>
        <div class="card directory-controls">
            <form class="admin-search-form" method="get" action="<?= h($siteRoot) ?>">
                <input type="hidden" name="page" value="updates">
                <?php if ($updType !== 'All'): ?>
                    <input type="hidden" name="type" value="<?= h($updType) ?>">
                <?php endif; ?>
                <input type="search" name="q" value="<?= h($updQuery) ?>" placeholder="Search notices, circulars, news, or events..." aria-label="Search updates" data-updates-search>
                <button class="button dark-btn" type="submit">Search Updates</button>
            </form>
            <div class="directory-toolbar-bottom">
                <?php $updatePlurals = ['Notice' => 'Notices', 'Post' => 'Posts', 'News' => 'News', 'Event' => 'Events']; ?>
                <div class="status-filter-pills updates-pills" role="navigation" aria-label="Filter updates by type">
                    <?php foreach (array_merge(['All'], $updateTypes) as $uType): ?>
                        <?php
                        $typeHref = pageUrl($siteRoot, 'updates')
                            .($uType !== 'All' ? '&type='.rawurlencode($uType) : '')
                            .($updQuery !== '' ? '&q='.rawurlencode($updQuery) : '');
                        ?>
                        <a class="<?= $updType === $uType ? 'is-active' : '' ?>" href="<?= h($typeHref) ?>" data-update-type="<?= h($uType) ?>"><?= h($uType === 'All' ? 'All' : ($updatePlurals[$uType] ?? $uType)) ?></a>
                    <?php endforeach; ?>
                </div>
                <p class="directory-count" data-updates-count aria-live="polite">
                    Showing <?= count($filteredUpdates) ?> of <?= count($allUpdates) ?> update<?= count($allUpdates) === 1 ? '' : 's' ?>
                </p>
            </div>
        </div>

        <?php renderEventCalendarWidget($allUpdates, $siteRoot, 'Guild Event Calendar', 'Event Calendar Widget · Schedule'); ?>

        <?php if (!$allUpdates): ?>
            <div class="card spaced-top-sm empty-state">
                <h3>No notices or events published yet</h3>
                <p class="muted-copy">Official guild announcements and trade event schedules will appear here once published.</p>
                <a class="button dark-btn" href="<?= h($siteRoot) ?>">Return Home</a>
            </div>
        <?php else: ?>
            <div class="updates-grid spaced-top-sm">
                <?php foreach ($allUpdates as $upd): ?>
                    <?php
                    $itemType = ttigNormalizeUpdateType((string) ($upd['type'] ?? ''));
                    $matchesServer = ($updType === 'All' || $itemType === $updType);
                    if ($matchesServer && $updQuery !== '') {
                        $hay = strtolower(implode(' ', [
                            $itemType,
                            (string) ($upd['title'] ?? ''),
                            (string) ($upd['date_label'] ?? ''),
                            (string) ($upd['venue'] ?? ''),
                            (string) ($upd['summary'] ?? ''),
                        ]));
                        $matchesServer = str_contains($hay, strtolower($updQuery));
                    }
                    renderUpdateCard($upd, $siteRoot, !$matchesServer);
                    ?>
                <?php endforeach; ?>
            </div>
            <div class="card spaced-top-sm empty-state" data-updates-empty<?= $filteredUpdates ? ' hidden' : '' ?>>
                <h3>No matching updates found</h3>
                <p class="muted-copy">Try another keyword or reset the category filter.</p>
                <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, 'updates')) ?>" data-updates-reset>Show All Updates</a>
            </div>
        <?php endif; ?>
    </div>

<?php break; case 'post': ?>
    <?php
    $postId = trim((string) ($_GET['id'] ?? ''));
    $postItem = $postId !== '' ? ttigFindPublicUpdate($postId, $defaultUpdates) : null;
    if (!$postItem):
        http_response_code(404);
        renderPageBanner(
            '404 · Not Found',
            'Post not found',
            'The requested notice, post, or news item is unavailable or has been archived.',
            $assetBase.'ttig-conference.jpg',
            '<div class="actions"><a class="button" href="'.h(pageUrl($siteRoot, 'updates')).'">Browse All Updates</a><a class="button secondary" href="'.h($siteRoot).'">Return Home</a></div>'
        );
    else:
        $postType = ttigNormalizeUpdateType((string) ($postItem['type'] ?? 'Notice'));
        $postThumbRaw = trim((string) ($postItem['thumbnail'] ?? ''));
        $postPhotosRaw = array_values(array_filter(array_map('strval', (array) ($postItem['photos'] ?? []))));
        if ($postThumbRaw === '' && !empty($postPhotosRaw[0])) {
            $postThumbRaw = $postPhotosRaw[0];
        }
        $postThumbUrl = $postThumbRaw !== '' ? ttigPublicMediaUrl($siteRoot, $postThumbRaw) : $assetBase.'ttig-conference.jpg';
        $postBody = trim((string) (($postItem['content'] ?? '') ?: ($postItem['summary'] ?? '')));
        $postTarget = trim((string) ($postItem['target_page'] ?? ''));
        $postTargetLabel = trim((string) ($postItem['target_label'] ?? ''));
        $otherUpdates = array_values(array_filter(
            ttigGetPublicUpdates($defaultUpdates),
            static fn (array $u): bool => ($u['id'] ?? '') !== ($postItem['id'] ?? '')
        ));

        renderPageBanner(
            $postType.(!empty($postItem['date_label']) ? ' · '.(string) $postItem['date_label'] : ''),
            (string) ($postItem['title'] ?? ''),
            (string) ($postItem['venue'] ?? ''),
            $postThumbUrl,
            '<div class="actions"><a class="button secondary" href="'.h(pageUrl($siteRoot, 'updates')).'">← All News &amp; Notices</a></div>'
        );
        ?>
        <div class="wrap section">
            <article class="post-article">
                <figure class="editorial-frame post-hero-frame" data-reveal>
                    <img src="<?= h($postThumbUrl) ?>" alt="<?= h((string) ($postItem['title'] ?? '')) ?>">
                    <?php if (!empty($postItem['venue']) || !empty($postItem['date_label'])): ?>
                        <figcaption><?= h(implode(' · ', array_filter([(string) ($postItem['date_label'] ?? ''), (string) ($postItem['venue'] ?? '')]))) ?></figcaption>
                    <?php endif; ?>
                </figure>

                <div class="post-body" data-reveal style="--d:70ms">
                    <div class="member-badges">
                        <span class="update-type-pill update-type-<?= h(strtolower($postType)) ?>"><?= h($postType) ?></span>
                        <?php if (!empty($postItem['pinned'])): ?>
                            <span class="member-role-pill">Pinned Circular</span>
                        <?php endif; ?>
                    </div>
                    <?php foreach (preg_split('/\R{2,}/', $postBody) ?: [$postBody] as $para): ?>
                        <?php if (trim($para) !== ''): ?>
                            <p><?= nl2br(h(trim($para))) ?></p>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <?php if ($postTarget !== ''): ?>
                        <div class="actions">
                            <a class="button dark-btn" href="<?= h(pageUrl($siteRoot, $postTarget)) ?>"><?= h($postTargetLabel !== '' ? $postTargetLabel : 'Learn More') ?> →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </article>

            <?php if ($postPhotosRaw): ?>
                <section class="section-block spaced-top" data-reveal>
                    <p class="eyebrow">Photo Gallery</p>
                    <h2>Photographs</h2>
                    <div class="post-gallery-grid spaced-top-sm">
                        <?php foreach ($postPhotosRaw as $idx => $rawPhoto): ?>
                            <?php $photoUrl = ttigPublicMediaUrl($siteRoot, $rawPhoto); ?>
                            <a class="post-gallery-item" href="<?= h($photoUrl) ?>" data-lightbox-src="<?= h($photoUrl) ?>" data-lightbox-alt="<?= h((string) ($postItem['title'] ?? '')).' — Photo '.($idx + 1) ?>">
                                <img src="<?= h($photoUrl) ?>" alt="<?= h((string) ($postItem['title'] ?? '')).' — Photo '.($idx + 1) ?>" loading="lazy">
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($otherUpdates): ?>
                <section class="section-block spaced-top">
                    <div class="section-head" data-reveal>
                        <div>
                            <p class="eyebrow">More from TTIG</p>
                            <h2>Recent Notices &amp; Events</h2>
                        </div>
                        <a class="text-link" href="<?= h(pageUrl($siteRoot, 'updates')) ?>">View all →</a>
                    </div>
                    <div class="updates-grid">
                        <?php foreach (array_slice($otherUpdates, 0, 2) as $relUpd): ?>
                            <?php renderUpdateCard($relUpd, $siteRoot); ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <dialog class="post-lightbox" data-lightbox>
            <button class="lightbox-close" type="button" data-lightbox-close aria-label="Close photograph">×</button>
            <img src="" alt="" data-lightbox-img>
        </dialog>
    <?php endif; ?>

<?php break; case 'contact': ?>
    <?php renderPageBanner(
        'Registered Head Office',
        'Contact TTIG',
        'Reach the Tourist Trade Interest Guild secretariat on Boulevard Road, Srinagar for membership submissions, trade enquiries, and guild representation.',
        $assetBase.'ttig-boulevard.jpg'
    ); ?>

    <div class="wrap section">
        <div class="contact-grid">
            <div class="contact-info-col" data-reveal>
                <figure class="editorial-frame">
                    <img src="<?= h($assetBase) ?>ttig-boulevard.jpg" alt="Boulevard Road promenade along Dal Lake in Srinagar with Chinar trees" loading="lazy">
                    <figcaption>Boulevard Road, Srinagar — overlooking Dal Lake near SICOP Building.</figcaption>
                </figure>

                <div class="card contact-card spaced-top-sm">
                    <p class="eyebrow">Head Office Address</p>
                    <h3>Srinagar, Jammu &amp; Kashmir</h3>
                    <address>
                        <?= implode('<br>', array_map('h', $contactDetails['addressLines'])) ?>
                    </address>
                    <div class="contact-rows">
                        <div>
                            <small>Phone Lines</small>
                            <?php foreach ($contactDetails['phones'] as $phone): ?>
                                <a href="<?= h($phone['href']) ?>"><?= h($phone['label']) ?></a>
                            <?php endforeach; ?>
                        </div>
                        <div>
                            <small>Email Desks</small>
                            <?php foreach ($contactDetails['emails'] as $email): ?>
                                <span><?= h($email['label']) ?>: <a href="mailto:<?= h($email['address']) ?>"><?= h($email['address']) ?></a></span>
                            <?php endforeach; ?>
                        </div>
                        <div>
                            <small>Office Hours</small>
                            <span><?= h($contactDetails['hours']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card enquiry-card" data-reveal style="--d:80ms">
                <p class="eyebrow">Direct Secretariat Message</p>
                <h2>Send an enquiry</h2>
                <p class="muted-copy">Prepare your message below to open a pre-addressed email to the right TTIG desk, or copy the formatted text.</p>

                <form class="enquiry-form" data-enquiry-form novalidate>
                    <div class="field-row">
                        <label>
                            <span>Your Name *</span>
                            <input type="text" name="name" required placeholder="e.g. Tariq Ahmad">
                        </label>
                        <label>
                            <span>Firm / Company Name</span>
                            <input type="text" name="company" placeholder="e.g. Valley Travels Pvt. Ltd.">
                        </label>
                    </div>
                    <div class="field-row">
                        <label>
                            <span>Phone Number</span>
                            <input type="tel" name="phone" placeholder="+91 98...">
                        </label>
                        <label>
                            <span>Enquiry Topic</span>
                            <select name="topic">
                                <option value="Membership Application">Membership &amp; Fee Confirmation</option>
                                <option value="General Enquiry">General Guild Enquiry</option>
                                <option value="Trade Representation">Trade Representation / Grievance</option>
                                <option value="B2B & Events">B2B Networking &amp; Events</option>
                            </select>
                        </label>
                    </div>
                    <label>
                        <span>Message *</span>
                        <textarea name="message" rows="5" required placeholder="Share your enquiry, firm location, or membership question..."></textarea>
                    </label>
                    <div class="actions">
                        <button class="button dark-btn" type="submit">Open in Email Client ↗</button>
                        <button class="button outline-dark" type="button" data-copy-enquiry>Copy Formatted Message</button>
                    </div>
                    <p class="form-feedback" data-form-feedback aria-live="polite"></p>
                </form>
            </div>
        </div>
    </div>

<?php break; case 'apply': ?>
    <?php renderPageBanner(
        '“'.$siteMeta['formMotto'].'”',
        'Membership Application Form',
        'Official online application matching the TTIG 5-page Membership Application Form. Complete fields 1–18, accept the Declaration, and submit for Managing Committee scrutiny.',
        $assetBase.'ttig-hospitality.jpg',
        '<div class="actions"><a class="button secondary" href="'.h($application).'" download>Download Blank PDF Version</a><a class="button secondary" href="'.h(pageUrl($siteRoot, 'membership')).'">Eligibility &amp; Checklist</a></div>'
    ); ?>

    <div class="wrap section">
        <?php if (is_array($applyResult) && !empty($applyResult['ok']) && !empty($applyResult['application'])): ?>
            <div class="admin-flash is-ok no-print" role="status">
                <strong>Application Submitted Successfully!</strong> Your Reference ID is <strong><?= h((string) $applyResult['application']['ref_id']) ?></strong>. Print or save this official sheet and attach physical stamped copies when visiting the TTIG Registered Head Office.
            </div>
            <div class="actions no-print" style="margin-bottom: 1.5rem;">
                <button class="button dark-btn" type="button" onclick="window.print()">Print / Save Official Application Sheet</button>
                <a class="button outline-dark" href="<?= h(pageUrl($siteRoot, 'apply')) ?>">Submit Another Application</a>
            </div>
            <?php renderOfficialApplicationSheet($applyResult['application'], $assetBase, false, $siteRoot); ?>
        <?php else: ?>
            <?php if (is_array($applyResult) && !empty($applyResult['errors'])): ?>
                <div class="admin-flash is-error" role="alert">
                    <strong>Please review the following items:</strong>
                    <ul class="detail-list" style="margin-top:.45rem;">
                        <?php foreach ($applyResult['errors'] as $err): ?>
                            <li><?= h($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php
            $csrf = ttigCsrfToken();
            $old = static fn (string $k, string $def = ''): string => h((string) ($_POST[$k] ?? $def));
            $oldAssoc = array_map('strval', (array) ($_POST['associations'] ?? []));
            $businessLines = [
                'TRAVEL AGENT / TOUR OPERATOR',
                'HOTEL / HOUSEBOAT / RESORT / CAMP',
                'HANDICRAFTS / DRY FRUITS',
                'TRANSPORT / AIRLINES',
                'OTHERS',
            ];
            $statuses = ['CORPORATION', 'PUBLIC LTD.', 'PVT. LTD.', 'PARTNERSHIP', 'SOLE PROP.', 'OTHERS'];
            $associationsList = ['TASK', 'TAAK', 'JKTA', 'TAAJ', 'KHAROA', 'KHBOA', 'KTC', 'MEGA', 'KHF', 'KCCI', 'Any other'];
            ?>

            <form class="pdf-form-card" method="post" action="<?= h(pageUrl($siteRoot, 'apply')) ?>" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="pdf-form-banner">
                    <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Logo" width="60" height="54">
                    <div>
                        <p class="eyebrow" style="margin-bottom:.2rem;">APPLICATION FORM FOR TTIG</p>
                        <h2>Tourist Trade Interest Guild</h2>
                        <small>www.ttigkashmir.com · contact@ttigkashmir.com</small>
                    </div>
                </div>

                <div class="pdf-form-section">
                    <div class="pdf-field">
                        <label for="firm_name"><span class="field-num">1.</span> Name of Firm / Company <em>(As per Registered Name / Trade Name if any) *</em></label>
                        <input id="firm_name" type="text" name="firm_name" required value="<?= $old('firm_name') ?>" placeholder="M/s ...">
                    </div>

                    <fieldset class="pdf-fieldset">
                        <legend><span class="field-num">2.</span> Main Line of Business <em>(Please tick one) *</em></legend>
                        <div class="radio-card-grid radio-card-grid--wide">
                            <?php foreach ($businessLines as $bl): ?>
                                <label class="radio-pill">
                                    <input type="radio" name="business_line" value="<?= h($bl) ?>"<?= (($_POST['business_line'] ?? '') === $bl) ? ' checked' : '' ?> required>
                                    <span><?= h($bl) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <input class="spaced-top-xs" type="text" name="business_line_other" value="<?= $old('business_line_other') ?>" placeholder="If Others, specify line of business">
                    </fieldset>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="registered_address"><span class="field-num">3.</span> Registered Office Address *</label>
                            <textarea id="registered_address" name="registered_address" rows="3" required placeholder="Full registered office address in Jammu &amp; Kashmir"><?= $old('registered_address') ?></textarea>
                        </div>
                        <div class="pdf-field">
                            <label for="correspondence_address"><span class="field-num">4.</span> Correspondence Office Address <em>(If different from above)</em></label>
                            <textarea id="correspondence_address" name="correspondence_address" rows="3" placeholder="Leave blank or tick below if same as registered address"><?= $old('correspondence_address') ?></textarea>
                            <label class="inline-check">
                                <input type="checkbox" name="corr_same" value="1"<?= isset($_POST['corr_same']) ? ' checked' : '' ?>>
                                <span>Same as Registered Office Address</span>
                            </label>
                        </div>
                    </div>

                    <div class="pdf-field">
                        <span class="field-label-head"><span class="field-num">5.</span> Name of Your Two Authorised Representatives <em>(Please attach passport photograph each)</em></span>
                        <div class="rep-grid">
                            <?php foreach ([1 => true, 2 => false] as $repNum => $isReq): ?>
                                <?php $pfx = 'rep'.$repNum.'_'; ?>
                                <div class="rep-card">
                                    <div class="rep-card-head">Representative 0<?= $repNum ?></div>
                                    <div class="rep-card-body">
                                        <label>
                                            <span>Name<?= $isReq ? ' *' : '' ?></span>
                                            <input type="text" name="<?= $pfx ?>name"<?= $isReq ? ' required' : '' ?> value="<?= $old($pfx.'name') ?>" placeholder="Full name">
                                        </label>
                                        <div class="rep-pair">
                                            <label>
                                                <span>Date of Birth</span>
                                                <input type="date" name="<?= $pfx ?>dob" value="<?= $old($pfx.'dob') ?>">
                                            </label>
                                            <label>
                                                <span>Anniversary</span>
                                                <input type="date" name="<?= $pfx ?>anniversary" value="<?= $old($pfx.'anniversary') ?>">
                                            </label>
                                        </div>
                                        <div class="rep-pair">
                                            <label>
                                                <span>Blood Group</span>
                                                <input type="text" name="<?= $pfx ?>blood_group" value="<?= $old($pfx.'blood_group') ?>" placeholder="e.g. O+">
                                            </label>
                                            <label>
                                                <span>Contact No<?= $isReq ? ' *' : '' ?></span>
                                                <input type="tel" name="<?= $pfx ?>contact"<?= $isReq ? ' required' : '' ?> value="<?= $old($pfx.'contact') ?>" placeholder="+91 ...">
                                            </label>
                                        </div>
                                        <label>
                                            <span>Email ID</span>
                                            <input type="email" name="<?= $pfx ?>email" value="<?= $old($pfx.'email') ?>" placeholder="rep<?= $repNum ?>@company.com">
                                        </label>
                                        <label>
                                            <span>Photograph (Optional)</span>
                                            <input type="file" name="doc_rep<?= $repNum ?>_photo" accept=".jpg,.jpeg,.png,.webp">
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="company_phone"><span class="field-num">6.</span> Company Contact Phone No. *</label>
                            <input id="company_phone" type="tel" name="company_phone" required value="<?= $old('company_phone') ?>" placeholder="0194-... / +91 ...">
                        </div>
                        <div class="pdf-field">
                            <label for="company_fax"><span class="field-num">7.</span> Company Contact Fax No.</label>
                            <input id="company_fax" type="text" name="company_fax" value="<?= $old('company_fax') ?>" placeholder="Optional">
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="company_email"><span class="field-num">8.</span> Company E-Mail ID *</label>
                            <input id="company_email" type="email" name="company_email" required value="<?= $old('company_email') ?>" placeholder="info@company.com">
                        </div>
                        <div class="pdf-field">
                            <label for="company_website">Website</label>
                            <input id="company_website" type="text" name="company_website" value="<?= $old('company_website') ?>" placeholder="www.company.com">
                        </div>
                    </div>

                    <div class="pdf-field">
                        <label for="emergency_contact"><span class="field-num">9.</span> Emergency Contact No. <em>(Mobile or Residence) *</em></label>
                        <input id="emergency_contact" type="tel" name="emergency_contact" required value="<?= $old('emergency_contact') ?>" placeholder="+91 ...">
                    </div>

                    <fieldset class="pdf-fieldset">
                        <legend><span class="field-num">10.</span> Status of Applicant <em>(Tick one · Attach MOA / Partnership Deed if applicable) *</em></legend>
                        <div class="radio-card-grid radio-card-grid--compact">
                            <?php foreach ($statuses as $st): ?>
                                <label class="radio-pill">
                                    <input type="radio" name="applicant_status" value="<?= h($st) ?>"<?= (($_POST['applicant_status'] ?? '') === $st) ? ' checked' : '' ?> required>
                                    <span><?= h($st) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="pan_no"><span class="field-num">11.</span> (PAN) Permanent Account No. *</label>
                            <input id="pan_no" type="text" name="pan_no" required value="<?= $old('pan_no') ?>" placeholder="ABCDE1234F" maxlength="15">
                        </div>
                        <div class="pdf-field">
                            <label for="office_area"><span class="field-num">12.</span> Approx Office Area (in sq. ft.) <em>(Min. 150 sq. ft.) *</em></label>
                            <input id="office_area" type="number" name="office_area" min="150" required value="<?= $old('office_area') ?>" placeholder="e.g. 250">
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="in_business_since"><span class="field-num">13.</span> In Business Since When <em>(Min. 2 years) *</em></label>
                            <input id="in_business_since" type="text" name="in_business_since" required value="<?= $old('in_business_since') ?>" placeholder="e.g. April 2019">
                        </div>
                        <div class="pdf-field">
                            <label for="gst_no"><span class="field-num">14.</span> GST Registration No. *</label>
                            <input id="gst_no" type="text" name="gst_no" required value="<?= $old('gst_no') ?>" placeholder="01AAAAA0000A1Z5">
                        </div>
                    </div>

                    <fieldset class="pdf-fieldset">
                        <legend><span class="field-num">15.</span> Member of any other Association</legend>
                        <div class="radio-card-grid radio-card-grid--compact">
                            <?php foreach ($associationsList as $assoc): ?>
                                <label class="radio-pill">
                                    <input type="checkbox" name="associations[]" value="<?= h($assoc) ?>"<?= in_array($assoc, $oldAssoc, true) ? ' checked' : '' ?>>
                                    <span><?= h($assoc) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <input class="spaced-top-xs" type="text" name="association_other" value="<?= $old('association_other') ?>" placeholder="If 'Any other' is selected, specify association name">
                    </fieldset>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="dot_approved"><span class="field-num">16.</span> JK Tourism Approved?</label>
                            <select id="dot_approved" name="dot_approved">
                                <option value="No"<?= (($_POST['dot_approved'] ?? '') === 'No') ? ' selected' : '' ?>>No</option>
                                <option value="Yes"<?= (($_POST['dot_approved'] ?? '') === 'Yes') ? ' selected' : '' ?>>Yes</option>
                            </select>
                        </div>
                        <div class="pdf-field">
                            <label for="dot_reg_no">If Yes, Registration No.</label>
                            <input id="dot_reg_no" type="text" name="dot_reg_no" value="<?= $old('dot_reg_no') ?>" placeholder="JK Tourism Reg. No.">
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="pdf-field">
                            <label for="contribution"><span class="field-num">17.</span> In what ways you can contribute in the growth of TTIG</label>
                            <textarea id="contribution" name="contribution" rows="3" placeholder="Share how your firm can support TTIG initiatives"><?= $old('contribution') ?></textarea>
                        </div>
                        <div class="pdf-field">
                            <label for="full_time_staff"><span class="field-num">18.</span> Total Full-Time Staff Dedicated Solely to Travel Business <em>(Min. 1 Member) *</em></label>
                            <input id="full_time_staff" type="number" name="full_time_staff" min="1" required value="<?= $old('full_time_staff') ?>" placeholder="e.g. 1">
                        </div>
                    </div>

                    <div class="pdf-field">
                        <label for="about_company"><span class="field-num">·</span> About Company <em>(Short Business Profile for TTIG Membership Directory)</em></label>
                        <textarea id="about_company" name="about_company" rows="3" placeholder="Brief description of your travel services, destinations, or heritage craft"><?= $old('about_company') ?></textarea>
                    </div>

                    <div class="pdf-upload-box">
                        <h3>Supporting Document &amp; Profile Uploads (Optional Online · PDF / JPG / PNG, max 5 MB each)</h3>
                        <div class="field-row">
                            <label><span>Company Logo (JPG / PNG / WEBP)</span><input type="file" name="doc_company_logo" accept=".jpg,.jpeg,.png,.webp"></label>
                            <label><span>PAN Card Copy</span><input type="file" name="doc_pan" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                            <label><span>GST Registration Certificate</span><input type="file" name="doc_gst" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                            <label><span>Company Registration / MOA / Partnership Deed</span><input type="file" name="doc_registration" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                            <label><span>Business Vintage Proof (Bank / Utility Bill)</span><input type="file" name="doc_business_proof" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                        </div>
                    </div>

                    <div class="pdf-declaration-box">
                        <h3>Declaration by the Applicant <em>(To be printed &amp; signed on Company Letterhead)</em></h3>
                        <ul class="clause-list">
                            <?php foreach ($declarationClauses as $code => $clause): ?>
                                <li><strong><?= h($code) ?>.</strong> <?= h($clause) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <label class="inline-check spaced-top-sm">
                            <input type="checkbox" name="declaration_accept" value="1"<?= isset($_POST['declaration_accept']) ? ' checked' : '' ?> required>
                            <span><strong>I / We agree to all Declaration Clauses (A–E) above and confirm all furnished particulars are true. *</strong></span>
                        </label>
                        <div class="field-row spaced-top-xs">
                            <label><span>Authorised Signatory Name &amp; Designation *</span><input type="text" name="applicant_sign_name" required value="<?= $old('applicant_sign_name') ?>" placeholder="e.g. Tariq Ahmad, Managing Director"></label>
                            <label><span>Date</span><input type="date" name="applicant_sign_date" value="<?= $old('applicant_sign_date', date('Y-m-d')) ?>"></label>
                        </div>
                    </div>

                    <div class="pdf-declaration-box">
                        <h3>Introduction by 2 TTIG Members</h3>
                        <p class="muted-copy">If already endorsed, enter proposer &amp; seconder details below (physical seal &amp; signature are verified at submission).</p>
                        <div class="field-row">
                            <div class="endorser-col">
                                <strong>Introduced By (Proposer)</strong>
                                <input type="text" name="intro_company" value="<?= $old('intro_company') ?>" placeholder="Company Name">
                                <input type="text" name="intro_since" value="<?= $old('intro_since') ?>" placeholder="TTIG Member Since (Year)">
                                <input type="text" name="intro_rep" value="<?= $old('intro_rep') ?>" placeholder="Representative Name">
                                <input type="date" name="intro_date" value="<?= $old('intro_date') ?>">
                            </div>
                            <div class="endorser-col">
                                <strong>Supported By (Seconder)</strong>
                                <input type="text" name="supp_company" value="<?= $old('supp_company') ?>" placeholder="Company Name">
                                <input type="text" name="supp_since" value="<?= $old('supp_since') ?>" placeholder="TTIG Member Since (Year)">
                                <input type="text" name="supp_rep" value="<?= $old('supp_rep') ?>" placeholder="Representative Name">
                                <input type="date" name="supp_date" value="<?= $old('supp_date') ?>">
                            </div>
                        </div>
                    </div>

                    <div class="actions">
                        <button class="button dark-btn" type="submit">Submit Membership Application →</button>
                        <a class="button outline-dark" href="<?= h($application) ?>" download>Download Blank PDF</a>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

<?php break; case 'admin': ?>
    <?php ttigRenderAdminPage($siteRoot, $assetBase, $adminFlash, $directoryCategories, $defaultUpdates, $updateTypes, $founders, $leadership); ?>

<?php break; default: ?>
    <?php renderPageBanner(
        '404 · Not Found',
        'Page unavailable',
        'The requested page could not be found. Return to the TTIG home page or explore membership details.',
        $assetBase.'ttig-valley.jpg',
        '<div class="actions"><a class="button" href="'.h($siteRoot).'">Return home</a><a class="button secondary" href="'.h(pageUrl($siteRoot, 'contact')).'">Contact office</a></div>'
    ); ?>
<?php endswitch; ?>
</main>

<?php if ($page !== 'admin'): ?>
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div class="footer-brand">
            <div class="brand-lockup">
                <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="" width="44" height="40">
                <div>
                    <strong><?= h($siteMeta['fullName']) ?></strong>
                    <small>Established <?= h($siteMeta['established']) ?></small>
                </div>
            </div>
            <p><?= h($siteMeta['footerLine']) ?></p>
        </div>

        <div>
            <p class="footer-heading">Explore</p>
            <ul class="footer-links">
                <?php foreach ($nav as $key => $label): ?>
                    <li><a href="<?= h(pageUrl($siteRoot, $key)) ?>"><?= h($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div>
            <p class="footer-heading">Registered Head Office</p>
            <p>Opposite Hotel Senorita, Near SICOP Building<br>Boulevard Road, Srinagar, Jammu &amp; Kashmir</p>
            <p class="footer-contact-links">
                <a href="tel:+917006655272">+91 70066 55272</a> · <a href="tel:+911942474044">0194-2474044</a><br>
                <a href="mailto:ttigkashmir@gmail.com">ttigkashmir@gmail.com</a> · <a href="mailto:contact@ttigkashmir.com">contact@ttigkashmir.com</a>
            </p>
        </div>
    </div>
    <div class="wrap footer-bottom">
        <div class="footer-bottom-row">
            <span><?= h($siteMeta['tagline']) ?></span>
            <span>
                <a href="<?= h(pageUrl($siteRoot, 'apply')) ?>">Apply Online</a> ·
                <a href="<?= h($application) ?>" download>Application PDF</a> ·
                <a href="<?= h(pageUrl($siteRoot, 'admin')) ?>">Admin Panel</a>
            </span>
        </div>
        <p class="footer-credit">Design Developed &amp; maintained by <strong>JUST Software Solutions</strong></p>
    </div>
</footer>
<?php endif; ?>
</body>
</html>
