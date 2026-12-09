<?php
declare(strict_types=1);

function ttigPostStr(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function ttigProcessApplicationSubmit(): array
{
    $errors = [];
    if (!ttigVerifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please reload the page and submit again.';
    }

    $firmName = ttigPostStr('firm_name');
    $businessLine = ttigPostStr('business_line');
    $businessLineOther = ttigPostStr('business_line_other');
    $regAddress = ttigPostStr('registered_address');
    $corrSame = isset($_POST['corr_same']);
    $corrAddress = $corrSame ? $regAddress : ttigPostStr('correspondence_address');
    $phone = ttigPostStr('company_phone');
    $fax = ttigPostStr('company_fax');
    $email = ttigPostStr('company_email');
    $website = ttigPostStr('company_website');
    $emergency = ttigPostStr('emergency_contact');
    $applicantStatus = ttigPostStr('applicant_status');
    $panNo = strtoupper(ttigPostStr('pan_no'));
    $officeArea = (int) ttigPostStr('office_area');
    $inBusinessSince = ttigPostStr('in_business_since');
    $gstNo = strtoupper(ttigPostStr('gst_no'));

    $associations = array_values(array_filter(array_map('strval', (array) ($_POST['associations'] ?? []))));
    $associationOther = ttigPostStr('association_other');
    $dotApproved = ttigPostStr('dot_approved');
    $dotRegNo = ttigPostStr('dot_reg_no');
    $contribution = ttigPostStr('contribution');
    $aboutCompany = ttigPostStr('about_company');
    $fullTimeStaff = (int) ttigPostStr('full_time_staff');

    $rep1 = [
        'name' => ttigPostStr('rep1_name'),
        'dob' => ttigPostStr('rep1_dob'),
        'anniversary' => ttigPostStr('rep1_anniversary'),
        'blood_group' => ttigPostStr('rep1_blood_group'),
        'contact' => ttigPostStr('rep1_contact'),
        'email' => ttigPostStr('rep1_email'),
    ];
    $rep2 = [
        'name' => ttigPostStr('rep2_name'),
        'dob' => ttigPostStr('rep2_dob'),
        'anniversary' => ttigPostStr('rep2_anniversary'),
        'blood_group' => ttigPostStr('rep2_blood_group'),
        'contact' => ttigPostStr('rep2_contact'),
        'email' => ttigPostStr('rep2_email'),
    ];

    $declarationAccepted = isset($_POST['declaration_accept']);
    $applicantSignName = ttigPostStr('applicant_sign_name');
    $applicantSignDate = ttigPostStr('applicant_sign_date');

    $introducedBy = [
        'company' => ttigPostStr('intro_company'),
        'member_since' => ttigPostStr('intro_since'),
        'representative' => ttigPostStr('intro_rep'),
        'date' => ttigPostStr('intro_date'),
    ];
    $supportedBy = [
        'company' => ttigPostStr('supp_company'),
        'member_since' => ttigPostStr('supp_since'),
        'representative' => ttigPostStr('supp_rep'),
        'date' => ttigPostStr('supp_date'),
    ];

    if ($firmName === '') {
        $errors[] = 'Field 1: Name of Firm / Company is required.';
    }
    if ($businessLine === '') {
        $errors[] = 'Field 2: Please select Main Line of Business.';
    }
    if ($regAddress === '') {
        $errors[] = 'Field 3: Registered Office Address is required.';
    }
    if ($rep1['name'] === '' || $rep1['contact'] === '') {
        $errors[] = 'Field 5: Representative 01 Name and Contact No. are required.';
    }
    if ($phone === '') {
        $errors[] = 'Field 6: Company Contact Phone No. is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Field 8: Please enter a valid Company E-mail ID.';
    }
    if ($emergency === '') {
        $errors[] = 'Field 9: Emergency Contact No. is required.';
    }
    if ($applicantStatus === '') {
        $errors[] = 'Field 10: Please select Status of Applicant.';
    }
    if ($panNo === '') {
        $errors[] = 'Field 11: Permanent Account No. (PAN) is required.';
    }
    if ($officeArea < 150) {
        $errors[] = 'Field 12: Constitutional eligibility requires a dedicated office area of at least 150 sq. ft.';
    }
    if ($inBusinessSince === '') {
        $errors[] = 'Field 13: "In Business Since When" is required.';
    }
    if ($gstNo === '') {
        $errors[] = 'Field 14: GST Registration No. is required.';
    }
    if ($fullTimeStaff < 1) {
        $errors[] = 'Field 18: Eligibility requires at least 1 full-time member dedicated solely to the travel business.';
    }
    if (!$declarationAccepted || $applicantSignName === '') {
        $errors[] = 'Declaration: Please accept clauses A–E and enter Name & Designation.';
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }

    $apps = ttigLoadApplications();
    $refId = ttigGenerateRefId($apps);

    $docSlots = [
        'doc_pan' => 'PAN Card Copy',
        'doc_gst' => 'GST Certificate',
        'doc_registration' => 'Company Registration / MOA',
        'doc_business_proof' => 'Business Vintage Proof',
        'doc_rep1_photo' => 'Representative 01 Photo',
        'doc_rep2_photo' => 'Representative 02 Photo',
        'doc_company_logo' => 'Company Logo',
    ];
    $uploadedDocs = [];
    foreach ($docSlots as $inputKey => $label) {
        $res = ttigSaveUploadedDoc($_FILES[$inputKey] ?? null, $refId, $inputKey);
        if (is_array($res) && isset($res['error'])) {
            $errors[] = $res['error'];
        } elseif (is_array($res)) {
            $res['label'] = $label;
            $uploadedDocs[] = $res;
        }
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }

    $record = [
        'ref_id' => $refId,
        'submitted_at' => date('Y-m-d H:i:s'),
        'firm_name' => $firmName,
        'business_line' => $businessLine === 'OTHERS' && $businessLineOther !== '' ? 'Others: '.$businessLineOther : $businessLine,
        'registered_address' => $regAddress,
        'correspondence_address' => $corrAddress !== '' ? $corrAddress : $regAddress,
        'representatives' => [$rep1, $rep2],
        'company_phone' => $phone,
        'company_fax' => $fax,
        'company_email' => $email,
        'company_website' => $website,
        'emergency_contact' => $emergency,
        'applicant_status' => $applicantStatus,
        'pan_no' => $panNo,
        'office_area' => $officeArea,
        'in_business_since' => $inBusinessSince,
        'gst_no' => $gstNo,
        'associations' => $associations,
        'association_other' => $associationOther,
        'dot_approved' => $dotApproved,
        'dot_reg_no' => $dotRegNo,
        'contribution' => $contribution,
        'about_company' => $aboutCompany,
        'full_time_staff' => $fullTimeStaff,
        'declaration' => [
            'accepted' => true,
            'name_designation' => $applicantSignName,
            'date' => $applicantSignDate !== '' ? $applicantSignDate : date('Y-m-d'),
        ],
        'introduced_by' => $introducedBy,
        'supported_by' => $supportedBy,
        'documents' => $uploadedDocs,
        'office_use' => [
            'status' => 'Submitted',
            'scrutinized_on' => '',
            'scrutinized_by' => '',
            'remarks' => '',
            'inspected_by' => '',
            'ratified_on' => '',
            'membership_no' => '',
            'certificate_issued_on' => '',
            'rental_year' => date('Y').'–'.substr((string) ((int) date('Y') + 1), -2),
            'rental_status' => 'Outstanding',
            'rental_paid' => '0',
            'rental_outstanding' => '5000',
            'rental_last_paid_on' => '',
            'rental_remarks' => '',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
    ];

    array_unshift($apps, $record);
    if (!ttigSaveApplications($apps)) {
        return ['ok' => false, 'errors' => ['Unable to save your application right now. Please try again.']];
    }

    return ['ok' => true, 'application' => $record];
}

function renderOfficialApplicationSheet(array $app, string $assetBase, bool $allowDocLinks = false, string $siteRoot = '/'): void
{
    $office = $app['office_use'] ?? [];
    $reps = $app['representatives'] ?? [[], []];
    $r1 = $reps[0] ?? [];
    $r2 = $reps[1] ?? [];
    $intro = $app['introduced_by'] ?? [];
    $supp = $app['supported_by'] ?? [];
    $assocList = $app['associations'] ?? [];
    if (!empty($app['association_other'])) {
        $assocList = array_values(array_filter($assocList, static fn ($a): bool => $a !== 'Any other'));
        $assocList[] = 'Any other: '.$app['association_other'];
    }
    ?>
    <article class="pdf-sheet" id="printable-sheet">
        <div class="pdf-sheet-head">
            <img src="<?= h($assetBase) ?>ttig-logo.jpg" alt="TTIG Crest" width="66" height="60">
            <div>
                <p class="pdf-sheet-kicker">MEMBERSHIP APPLICATION FORM · TOURIST TRADE INTEREST GUILD</p>
                <h2>Application Form for TTIG</h2>
                <p class="pdf-sheet-sub">“One Guild, One Vision, Stronger Tourism Industry” · www.ttigkashmir.com · contact@ttigkashmir.com</p>
            </div>
            <div class="pdf-ref-box">
                <small>Reference ID</small>
                <strong><?= h((string) ($app['ref_id'] ?? '')) ?></strong>
                <span class="status-pill status-<?= h(strtolower((string) ($office['status'] ?? 'Submitted'))) ?>"><?= h((string) ($office['status'] ?? 'Submitted')) ?></span>
            </div>
        </div>

        <div class="pdf-section-grid">
            <div class="pdf-row"><span class="pdf-num">1.</span><div><strong>Name of Firm / Company:</strong> <?= h((string) ($app['firm_name'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">2.</span><div><strong>Main Line of Business:</strong> <?= h((string) ($app['business_line'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">3.</span><div><strong>Registered Office Address:</strong> <?= nl2br(h((string) ($app['registered_address'] ?? ''))) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">4.</span><div><strong>Correspondence Address:</strong> <?= nl2br(h((string) ($app['correspondence_address'] ?? ''))) ?></div></div>

            <div class="pdf-row pdf-row-block">
                <span class="pdf-num">5.</span>
                <div class="pdf-table-wrap">
                    <strong>Authorised Representatives (2):</strong>
                    <table class="pdf-rep-table">
                        <thead>
                            <tr>
                                <th>Particulars</th>
                                <th>Representative 01</th>
                                <th>Representative 02</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td>Name</td><td><?= h((string) ($r1['name'] ?? '—')) ?></td><td><?= h((string) ($r2['name'] ?? '—')) ?></td></tr>
                            <tr><td>Date of Birth</td><td><?= h((string) ($r1['dob'] ?: '—')) ?></td><td><?= h((string) ($r2['dob'] ?: '—')) ?></td></tr>
                            <tr><td>Anniversary</td><td><?= h((string) ($r1['anniversary'] ?: '—')) ?></td><td><?= h((string) ($r2['anniversary'] ?: '—')) ?></td></tr>
                            <tr><td>Blood Group</td><td><?= h((string) ($r1['blood_group'] ?: '—')) ?></td><td><?= h((string) ($r2['blood_group'] ?: '—')) ?></td></tr>
                            <tr><td>Contact No</td><td><?= h((string) ($r1['contact'] ?: '—')) ?></td><td><?= h((string) ($r2['contact'] ?: '—')) ?></td></tr>
                            <tr><td>Email ID</td><td><?= h((string) ($r1['email'] ?: '—')) ?></td><td><?= h((string) ($r2['email'] ?: '—')) ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="pdf-row"><span class="pdf-num">6.</span><div><strong>Company Contact Phone No.:</strong> <?= h((string) ($app['company_phone'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">7.</span><div><strong>Company Contact Fax No.:</strong> <?= h((string) (($app['company_fax'] ?? '') ?: '—')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">8.</span><div><strong>Company E-mail ID:</strong> <?= h((string) ($app['company_email'] ?? '')) ?> &nbsp;|&nbsp; <strong>Website:</strong> <?= h((string) (($app['company_website'] ?? '') ?: '—')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">9.</span><div><strong>Emergency Contact No.:</strong> <?= h((string) ($app['emergency_contact'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">10.</span><div><strong>Status of Applicant:</strong> <?= h((string) ($app['applicant_status'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">11.</span><div><strong>(PAN) Permanent Account No.:</strong> <?= h((string) ($app['pan_no'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">12.</span><div><strong>Approx Office Area (sq. ft.):</strong> <?= h((string) ($app['office_area'] ?? '')) ?> sq. ft.</div></div>
            <div class="pdf-row"><span class="pdf-num">13.</span><div><strong>In Business Since When:</strong> <?= h((string) ($app['in_business_since'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">14.</span><div><strong>GST Registration No.:</strong> <?= h((string) ($app['gst_no'] ?? '')) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">15.</span><div><strong>Member of Other Association(s):</strong> <?= h($assocList ? implode(', ', $assocList) : 'None declared') ?></div></div>
            <div class="pdf-row"><span class="pdf-num">16.</span><div><strong>Dept. of Tourism Approved:</strong> <?= h((string) (($app['dot_approved'] ?? '') ?: 'No')) ?><?= !empty($app['dot_reg_no']) ? ' · Reg. No: '.h((string) $app['dot_reg_no']) : '' ?></div></div>
            <div class="pdf-row"><span class="pdf-num">17.</span><div><strong>Contribution to Growth of TTIG:</strong> <?= nl2br(h((string) (($app['contribution'] ?? '') ?: '—'))) ?></div></div>
            <div class="pdf-row"><span class="pdf-num">18.</span><div><strong>Total Full-Time Dedicated Travel Staff:</strong> <?= h((string) ($app['full_time_staff'] ?? '')) ?></div></div>
            <?php if (!empty($app['about_company'])): ?>
                <div class="pdf-row"><span class="pdf-num">·</span><div><strong>About Company (Directory Profile):</strong> <?= nl2br(h((string) $app['about_company'])) ?></div></div>
            <?php endif; ?>
        </div>

        <div class="pdf-subblock">
            <h3>Declaration by the Applicant (To Be Printed &amp; Signed on Letterhead)</h3>
            <p>Accepted Clauses A–E · <strong>Name &amp; Designation:</strong> <?= h((string) ($app['declaration']['name_designation'] ?? '')) ?> · <strong>Date:</strong> <?= h((string) ($app['declaration']['date'] ?? '')) ?></p>
        </div>

        <div class="pdf-subblock">
            <h3>Introduction by 2 TTIG Members</h3>
            <div class="pdf-endorsers">
                <div>
                    <strong>Introduced By (Proposer)</strong>
                    <p>Company: <?= h((string) (($intro['company'] ?? '') ?: 'To be signed physically')) ?><br>
                    TTIG Member Since: <?= h((string) (($intro['member_since'] ?? '') ?: '—')) ?> · Representative: <?= h((string) (($intro['representative'] ?? '') ?: '—')) ?><?= !empty($intro['date']) ? ' · Date: '.h((string) $intro['date']) : '' ?></p>
                </div>
                <div>
                    <strong>Supported By (Seconder)</strong>
                    <p>Company: <?= h((string) (($supp['company'] ?? '') ?: 'To be signed physically')) ?><br>
                    TTIG Member Since: <?= h((string) (($supp['member_since'] ?? '') ?: '—')) ?> · Representative: <?= h((string) (($supp['representative'] ?? '') ?: '—')) ?><?= !empty($supp['date']) ? ' · Date: '.h((string) $supp['date']) : '' ?></p>
                </div>
            </div>
        </div>

        <?php if (!empty($app['documents'])): ?>
            <div class="pdf-subblock">
                <h3>Uploaded Supporting Documents (<?= count($app['documents']) ?>)</h3>
                <ul class="pdf-doc-list">
                    <?php foreach ($app['documents'] as $doc): ?>
                        <li>
                            <strong><?= h((string) ($doc['label'] ?? $doc['slot'])) ?>:</strong>
                            <?= h((string) ($doc['original_name'] ?? '')) ?>
                            <?php if ($allowDocLinks && !empty($doc['stored_path'])): ?>
                                — <a href="<?= h($siteRoot) ?>?page=admin&amp;download=<?= h(rawurlencode((string) $doc['stored_path'])) ?>">Download</a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="pdf-subblock pdf-office-box">
            <h3>For Internal Office Use (Page 5)</h3>
            <div class="pdf-office-grid">
                <div><small>Application scrutinized on</small><span><?= h((string) (($office['scrutinized_on'] ?? '') ?: '________________')) ?></span></div>
                <div><small>By Members</small><span><?= h((string) (($office['scrutinized_by'] ?? '') ?: '________________')) ?></span></div>
                <div><small>Status of Membership</small><span><?= h((string) (($office['status'] ?? '') ?: 'Submitted')) ?></span></div>
                <div><small>Inspected By</small><span><?= h((string) (($office['inspected_by'] ?? '') ?: '________________')) ?></span></div>
                <div><small>Membership Ratified by Meeting on</small><span><?= h((string) (($office['ratified_on'] ?? '') ?: '________________')) ?></span></div>
                <div><small>Membership Allotted</small><span><?= h((string) (($office['membership_no'] ?? '') ?: '________________')) ?></span></div>
                <div><small>Issued Certificate On</small><span><?= h((string) (($office['certificate_issued_on'] ?? '') ?: '________________')) ?></span></div>
                <div><small>Remarks</small><span><?= h((string) (($office['remarks'] ?? '') ?: '—')) ?></span></div>
            </div>
        </div>
    </article>
    <?php
}
