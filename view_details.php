<?php 
session_start(); // Start session for caching

global $mydb;
$red_id = isset($_GET['id']) ? $_GET['id'] : '';

$jobregistration = New JobRegistration();
$jobreg = $jobregistration->single_jobregistration($red_id);

$applicant = new Applicants();
$appl = $applicant->single_applicant($jobreg->APPLICANTID);

$jobvacancy = New Jobs();
$job = $jobvacancy->single_job($jobreg->JOBID);

$company = new Company();
$comp = $company->single_company($jobreg->COMPANYID);

// ============================================================
//  FETCH ALL ATTACHMENT FILES FOR THIS APPLICANT AND JOB
// ============================================================
$sql = "SELECT * FROM `tblattachmentfile` 
        WHERE `USERATTACHMENTID` = '{$appl->APPLICANTID}' 
        AND `JOBID` = '{$jobreg->JOBID}' 
        ORDER BY `FILEID` ASC";
$mydb->setQuery($sql);
$attachments = $mydb->loadResultList();

// ─── Helper: decode MIME headers ─────────────────────────────────
function decodeMimeHeader($header) {
    if (!$header) return '';
    $parts = imap_mime_header_decode($header);
    $decoded = '';
    foreach ($parts as $part) {
        $text = $part->text ?? '';
        $charset = $part->charset ?? 'default';
        if ($charset === 'default' || empty($charset)) {
            $decoded .= $text;
        } else {
            $converted = @mb_convert_encoding($text, 'UTF-8', $charset);
            $decoded .= ($converted !== false) ? $converted : $text;
        }
    }
    return trim($decoded);
}

// ============================================================
//  FETCH INBOX EMAILS VIA IMAP (Yahoo) – CACHED
// ============================================================
$inbox_emails = [];
$imap_error = null;
$cache_key = 'yahoo_inbox_emails';
$cache_time = 300; // 5 minutes

if (isset($_SESSION[$cache_key]) && isset($_SESSION[$cache_key . '_time']) && (time() - $_SESSION[$cache_key . '_time'] < $cache_time)) {
    $inbox_emails = $_SESSION[$cache_key];
} else {
    $host = '{imap.mail.yahoo.com:993/imap/ssl}INBOX';
    $username = 'mpphrmo2018@yahoo.com';
    $password = '';  // ⚠️ REPLACE with new app password

    $inbox = @imap_open($host, $username, $password);
    if (!$inbox) {
        $imap_error = 'IMAP connection failed: ' . imap_last_error();
    } else {
        $criteria = 'SINCE "' . date('d-M-Y', strtotime('-14 days')) . '"';
        $emails = imap_search($inbox, $criteria);
        if (!$emails) {
            $emails = imap_search($inbox, 'ALL');
        }
        if ($emails) {
            rsort($emails);
            $emails = array_slice($emails, 0, 20);
            foreach ($emails as $email_id) {
                $overview = imap_fetch_overview($inbox, $email_id, 0);
                $msg = $overview[0];
                $subject = decodeMimeHeader($msg->subject ?: '(no subject)');
                $from = decodeMimeHeader($msg->from ?: 'Unknown');
                $inbox_emails[] = [
                    'id' => $email_id,
                    'from' => $from,
                    'subject' => $subject,
                    'date' => $msg->date ? date('Y-m-d H:i', strtotime($msg->date)) : 'Unknown',
                    'seen' => $msg->seen
                ];
            }
        }
        imap_close($inbox);
        $_SESSION[$cache_key] = $inbox_emails;
        $_SESSION[$cache_key . '_time'] = time();
    }
}

// ─── Store original applicant values for JavaScript ──────────────
$original_name = trim($appl->LNAME . ', ' . $appl->FNAME . ' ' . $appl->MNAME);
$original_email = $appl->EMAILADDRESS;
$original_job = $job->OCCUPATIONTITLE;
?>
<style type="text/css">
/* ============================================================
   HR APPLICANT COMMUNICATION CENTER — SCOPED REDESIGN
   All new classes are namespaced with `hcc-` so they will not
   collide with the rest of the application. JavaScript-critical
   hooks (IDs, .email-row, .unread) are preserved.
   ============================================================ */

.hcc-scope {
    --hcc-blue:        #1d4ed8;
    --hcc-blue-600:    #2563eb;
    --hcc-blue-700:    #1e40af;
    --hcc-blue-soft:   #eff5ff;
    --hcc-blue-softer: #f6f9ff;
    --hcc-blue-border: #d3e2fb;

    --hcc-green:       #16a34a;
    --hcc-green-700:   #15803d;
    --hcc-green-soft:  #ecfdf3;
    --hcc-green-border:#bbf7d0;

    --hcc-ink:         #0f172a;
    --hcc-muted:       #64748b;
    --hcc-faint:       #94a3b8;
    --hcc-line:        #e5e9f0;
    --hcc-bg:          #f4f6fb;
    --hcc-card:        #ffffff;
    --hcc-danger:      #dc2626;

    --hcc-radius:      12px;
    --hcc-radius-sm:   9px;
    --hcc-shadow:      0 1px 2px rgba(15,23,42,.04), 0 8px 24px rgba(15,23,42,.06);
    --hcc-shadow-sm:   0 1px 2px rgba(15,23,42,.06);

    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    color: var(--hcc-ink);
    box-sizing: border-box;
    line-height: 1.55;
}
.hcc-scope *, .hcc-scope *::before, .hcc-scope *::after { box-sizing: border-box; }

/* ─── Page shell ─────────────────────────────────────────────── */
.hcc-page {
    background: var(--hcc-bg);
    padding: 22px;
    border-radius: 16px;
}

/* ─── Section title ──────────────────────────────────────────── */
.hcc-section-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .09em;
    text-transform: uppercase;
    color: var(--hcc-muted);
    margin: 0 0 14px;
}
.hcc-section-title .hcc-dot {
    width: 8px; height: 8px; border-radius: 50%;
    background: var(--hcc-blue-600);
}

/* ─── Two column detail grid ─────────────────────────────────── */
.hcc-detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
    margin-bottom: 18px;
}
.hcc-card {
    background: var(--hcc-card);
    border: 1px solid var(--hcc-line);
    border-radius: var(--hcc-radius);
    box-shadow: var(--hcc-shadow-sm);
    overflow: hidden;
}
.hcc-card-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 18px;
    border-bottom: 1px solid var(--hcc-line);
    background: linear-gradient(180deg, #ffffff, #fbfcfe);
}
.hcc-card-head .hcc-badge {
    width: 34px; height: 34px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 9px;
    background: var(--hcc-blue-soft);
    color: var(--hcc-blue-700);
    font-size: 15px;
    flex: none;
}
.hcc-card-head .hcc-kicker {
    font-size: 11px; font-weight: 700; letter-spacing: .07em;
    text-transform: uppercase; color: var(--hcc-muted);
}
.hcc-card-head h3 {
    margin: 2px 0 0;
    font-size: 17px;
    font-weight: 700;
    color: var(--hcc-ink);
    line-height: 1.25;
}
.hcc-card-body { padding: 16px 18px; }

/* meta chips row */
.hcc-meta {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px 16px;
    list-style: none;
    margin: 0 0 14px;
    padding: 0;
}
.hcc-meta li {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 9px 12px;
    background: var(--hcc-blue-softer);
    border: 1px solid var(--hcc-blue-border);
    border-radius: var(--hcc-radius-sm);
    font-size: 13px;
}
.hcc-meta li .hcc-label {
    font-size: 10.5px; text-transform: uppercase; letter-spacing: .06em;
    color: var(--hcc-faint); font-weight: 700;
}
.hcc-meta li .hcc-val { font-weight: 600; color: var(--hcc-ink); }

.hcc-field { margin-bottom: 12px; }
.hcc-field:last-child { margin-bottom: 0; }
.hcc-field .hcc-flabel {
    font-size: 11px; font-weight: 700; letter-spacing: .05em;
    text-transform: uppercase; color: var(--hcc-muted);
    margin-bottom: 4px;
}
.hcc-field .hcc-ftext {
    font-size: 13.5px; color: #334155; line-height: 1.6;
}
.hcc-applicant-lines {
    list-style: none; margin: 0 0 14px; padding: 0;
    display: grid; gap: 6px;
}
.hcc-applicant-lines li {
    display: flex; gap: 8px; align-items: baseline;
    font-size: 13.5px; color: #334155;
    padding-bottom: 6px; border-bottom: 1px dashed var(--hcc-line);
}
.hcc-applicant-lines li:last-child { border-bottom: none; padding-bottom: 0; }
.hcc-applicant-lines li .hcc-k {
    min-width: 96px; font-weight: 700; color: var(--hcc-muted);
    font-size: 12px; text-transform: uppercase; letter-spacing: .04em;
}

/* ─── Attachments ────────────────────────────────────────────── */
.hcc-panel {
    background: var(--hcc-card);
    border: 1px solid var(--hcc-line);
    border-radius: var(--hcc-radius);
    box-shadow: var(--hcc-shadow-sm);
    padding: 18px;
    margin-bottom: 18px;
}
.hcc-attach-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 14px;
}
.hcc-attach-card {
    border: 1px solid var(--hcc-line);
    border-radius: var(--hcc-radius-sm);
    overflow: hidden;
    background: var(--hcc-card);
    transition: box-shadow .18s ease, transform .18s ease, border-color .18s ease;
    display: flex;
    flex-direction: column;
}
.hcc-attach-card:hover {
    box-shadow: var(--hcc-shadow);
    transform: translateY(-2px);
    border-color: var(--hcc-blue-border);
}
.hcc-attach-preview {
    position: relative;
    height: 150px;
    background: #f1f5f9;
    display: flex; align-items: center; justify-content: center;
    overflow: hidden;
}
.hcc-attach-preview a { display: block; width: 100%; height: 100%; text-decoration: none; }
.hcc-attach-preview img { width: 100%; height: 100%; object-fit: cover; display: block; }
.hcc-attach-preview embed, .hcc-attach-preview iframe { width: 100%; height: 100%; border: none; }
.hcc-attach-icon {
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    color: var(--hcc-muted); font-size: 34px;
}
.hcc-attach-tag {
    position: absolute; top: 8px; left: 8px;
    font-size: 10px; font-weight: 700; letter-spacing: .05em;
    text-transform: uppercase;
    padding: 3px 8px; border-radius: 999px;
    background: rgba(255,255,255,.92);
    color: var(--hcc-muted);
    border: 1px solid var(--hcc-line);
}
.hcc-attach-tag.is-pdf   { color: #b91c1c; border-color: #fecaca; background: #fff1f1; }
.hcc-attach-tag.is-image { color: var(--hcc-blue-700); border-color: var(--hcc-blue-border); background: var(--hcc-blue-soft); }
.hcc-attach-tag.is-doc   { color: #6d28d9; border-color: #ddd6fe; background: #f5f3ff; }
.hcc-attach-body {
    padding: 11px 12px;
    border-top: 1px solid var(--hcc-line);
    display: flex; align-items: flex-start; gap: 10px;
}
.hcc-attach-body .hcc-file-glyph {
    width: 30px; height: 30px; flex: none;
    display: flex; align-items: center; justify-content: center;
    border-radius: 8px; font-size: 14px;
    background: var(--hcc-blue-soft); color: var(--hcc-blue-700);
}
.hcc-attach-meta { min-width: 0; flex: 1; }
.hcc-attach-meta a {
    display: block;
    font-size: 12.5px; font-weight: 600;
    color: var(--hcc-blue-700); text-decoration: none;
    word-break: break-word; line-height: 1.35;
}
.hcc-attach-meta a:hover { text-decoration: underline; }
.hcc-attach-size { color: var(--hcc-faint); font-size: 11px; margin-top: 3px; }
.hcc-empty {
    padding: 30px; text-align: center; color: var(--hcc-faint);
    font-size: 14px;
}
.hcc-empty i { font-size: 26px; display: block; margin-bottom: 8px; opacity: .6; }

/* ============================================================
   YAHOO MAIL — the centerpiece
   ============================================================ */
.hcc-mail {
    border: 1px solid var(--hcc-blue-border);
    border-radius: 16px;
    background: var(--hcc-card);
    overflow: hidden;
    box-shadow: var(--hcc-shadow);
    margin-bottom: 18px;
}
.hcc-mail-header {
    display: flex; align-items: center; gap: 14px;
    padding: 16px 20px;
    background: linear-gradient(135deg, var(--hcc-blue-700), var(--hcc-blue-600));
    color: #fff;
}
.hcc-mail-header .hcc-mail-logo {
    width: 40px; height: 40px; flex: none;
    display: flex; align-items: center; justify-content: center;
    border-radius: 11px;
    background: rgba(255,255,255,.16);
    font-size: 18px;
}
.hcc-mail-header .hcc-mail-title { font-size: 18px; font-weight: 800; letter-spacing: .02em; }
.hcc-mail-header .hcc-mail-sub { font-size: 12px; opacity: .85; margin-top: 1px; }
.hcc-mail-status {
    margin-left: auto;
    display: inline-flex; align-items: center; gap: 7px;
    font-size: 12px; font-weight: 600;
    background: rgba(255,255,255,.16);
    padding: 6px 12px; border-radius: 999px;
}
.hcc-mail-status .hcc-live {
    width: 8px; height: 8px; border-radius: 50%;
    background: #4ade80;
    box-shadow: 0 0 0 0 rgba(74,222,128,.6);
    animation: hcc-pulse 2s infinite;
}
@keyframes hcc-pulse {
    0%   { box-shadow: 0 0 0 0 rgba(74,222,128,.5); }
    70%  { box-shadow: 0 0 0 7px rgba(74,222,128,0); }
    100% { box-shadow: 0 0 0 0 rgba(74,222,128,0); }
}
.hcc-mail-body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr);
    gap: 0;
}
.hcc-mail-col { padding: 20px; }
.hcc-mail-col + .hcc-mail-col { border-left: 1px solid var(--hcc-line); }

/* ─── Composer ───────────────────────────────────────────────── */
.hcc-composer {
    background: var(--hcc-blue-softer);
    border: 1px solid var(--hcc-blue-border);
    border-radius: var(--hcc-radius);
    padding: 16px;
    transition: border-color .2s ease, background .2s ease, box-shadow .2s ease;
}
.hcc-composer.hcc-reply-active {
    background: var(--hcc-green-soft);
    border-color: var(--hcc-green-border);
    box-shadow: 0 0 0 3px rgba(22,163,74,.08);
}
.hcc-composer-title {
    display: flex; align-items: center; gap: 8px;
    font-size: 14px; font-weight: 700; color: var(--hcc-ink);
    margin: 0 0 14px;
}
.hcc-composer-title i { color: var(--hcc-blue-600); }

.reply-mode-notice {
    display: none;
    align-items: flex-start; gap: 10px;
    margin-bottom: 14px;
    padding: 11px 13px;
    background: #fff;
    border: 1px solid var(--hcc-green-border);
    border-left: 4px solid var(--hcc-green);
    border-radius: var(--hcc-radius-sm);
    color: var(--hcc-green-700);
    font-size: 12.5px; line-height: 1.5;
}
.reply-mode-notice strong { font-weight: 800; }

.hcc-field-row { margin-bottom: 11px; }
.hcc-field-row label,
.hcc-field-row #applicantNameLabel {
    display: block;
    font-size: 11px; font-weight: 700; letter-spacing: .05em;
    text-transform: uppercase; color: var(--hcc-muted);
    margin-bottom: 5px;
}
.field-value {
    display: block; width: 100%;
    font-size: 13.5px; font-weight: 600;
    padding: 9px 12px;
    background: #fff;
    border: 1px solid var(--hcc-blue-border);
    border-radius: var(--hcc-radius-sm);
    color: var(--hcc-ink);
    word-break: break-word;
}
.field-value.disabled { background: #f1f5f9; color: #475569; border-color: var(--hcc-line); }
.hcc-composer.hcc-reply-active .field-value { border-color: var(--hcc-green-border); }

.hcc-composer textarea,
#email_message {
    width: 100%;
    min-height: 128px;
    padding: 11px 13px;
    font-size: 13.5px;
    font-family: inherit;
    border: 1px solid var(--hcc-blue-border);
    border-radius: var(--hcc-radius-sm);
    background: #fff;
    resize: vertical;
    line-height: 1.55;
}
#email_message:focus {
    outline: none;
    border-color: var(--hcc-blue-600);
    box-shadow: 0 0 0 3px rgba(37,99,235,.12);
}
.hcc-composer.hcc-reply-active #email_message:focus {
    border-color: var(--hcc-green);
    box-shadow: 0 0 0 3px rgba(22,163,74,.14);
}

.hcc-send-row {
    display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
    margin-top: 14px;
}
.hcc-btn {
    display: inline-flex; align-items: center; gap: 8px;
    font-size: 13.5px; font-weight: 700;
    padding: 10px 18px;
    border-radius: var(--hcc-radius-sm);
    border: 1px solid transparent;
    cursor: pointer;
    transition: background .15s ease, box-shadow .15s ease, transform .05s ease;
    text-decoration: none;
    line-height: 1;
}
.hcc-btn:active { transform: translateY(1px); }
.hcc-btn-primary {
    background: var(--hcc-blue-600); color: #fff;
    box-shadow: 0 4px 12px rgba(37,99,235,.25);
}
.hcc-btn-primary:hover { background: var(--hcc-blue-700); }
.hcc-btn-primary:disabled { opacity: .65; cursor: default; box-shadow: none; }
.hcc-btn-ghost {
    background: #fff; color: var(--hcc-green-700);
    border-color: var(--hcc-green-border);
}
.hcc-btn-ghost:hover { background: var(--hcc-green-soft); }
.hcc-btn-back {
    background: #fff; color: #475569; border-color: var(--hcc-line);
}
.hcc-btn-back:hover { background: #f1f5f9; }

.result-msg, #emailResult { font-size: 13px; font-weight: 600; }

.reply-mode-actions {
    display: none;
    margin-top: 12px;
}

/* ─── Inbox ──────────────────────────────────────────────────── */
.hcc-inbox { }
.hcc-inbox-title {
    display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap;
    margin: 0 0 12px;
}
.hcc-inbox-title h4 {
    display: flex; align-items: center; gap: 8px;
    margin: 0; font-size: 14px; font-weight: 700; color: var(--hcc-ink);
}
.hcc-inbox-title h4 i { color: var(--hcc-blue-600); }
.hcc-inbox-title .hcc-inbox-sub { font-size: 12px; color: var(--hcc-faint); }

.hcc-alert {
    padding: 12px 14px; border-radius: var(--hcc-radius-sm);
    font-size: 13px; border: 1px solid;
}
.hcc-alert-danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.hcc-alert-info   { background: var(--hcc-blue-soft); border-color: var(--hcc-blue-border); color: var(--hcc-blue-700); }

.hcc-inbox-list {
    border: 1px solid var(--hcc-line);
    border-radius: var(--hcc-radius);
    overflow: hidden;
    background: #fff;
}
.inbox-table { width: 100%; border-collapse: collapse; }
.inbox-table thead th {
    background: #f8fafc;
    padding: 10px 14px;
    text-align: left;
    font-size: 10.5px; font-weight: 700; letter-spacing: .06em;
    text-transform: uppercase; color: var(--hcc-faint);
    border-bottom: 1px solid var(--hcc-line);
}
.inbox-table tbody td {
    padding: 12px 14px;
    border-bottom: 1px solid var(--hcc-line);
    font-size: 13px; color: #334155;
    vertical-align: middle;
}
.inbox-table tbody tr:last-child td { border-bottom: none; }
.email-row { cursor: pointer; transition: background .12s ease; position: relative; }
.email-row:hover td { background: var(--hcc-blue-softer); }
.email-row.unread td { background: #fff; }
.email-row.unread .hcc-from { font-weight: 800; color: var(--hcc-ink); }
.email-row.unread .hcc-subj { font-weight: 700; color: var(--hcc-ink); }
.email-row.unread .hcc-from::before {
    content: ""; display: inline-block;
    width: 8px; height: 8px; border-radius: 50%;
    background: var(--hcc-blue-600); margin-right: 8px;
    vertical-align: middle;
}
.email-row.hcc-selected td { background: var(--hcc-blue-soft); }
.email-row.hcc-selected td:first-child { box-shadow: inset 3px 0 0 var(--hcc-blue-600); }
.hcc-from {
    color: #475569; font-weight: 600;
    max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.hcc-subj {
    color: #475569;
    max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.hcc-date { color: var(--hcc-faint); font-size: 12px; white-space: nowrap; }

/* ─── Email detail reading panel ─────────────────────────────── */
.email-detail-box {
    margin-top: 16px;
    border: 1px solid var(--hcc-line);
    border-radius: var(--hcc-radius);
    background: #fff;
    overflow: hidden;
    display: none;
    box-shadow: var(--hcc-shadow-sm);
}
.email-detail-box .email-header {
    background: var(--hcc-blue-softer);
    padding: 14px 16px;
    border-bottom: 1px solid var(--hcc-line);
}
.email-detail-box .email-header p {
    margin: 0 0 6px; font-size: 13px; color: #334155; line-height: 1.5;
    display: flex; gap: 8px;
}
.email-detail-box .email-header p:last-child { margin-bottom: 0; }
.email-detail-box .email-header strong {
    min-width: 62px; color: var(--hcc-muted);
    font-size: 11px; text-transform: uppercase; letter-spacing: .05em;
    font-weight: 700; padding-top: 2px;
}
.email-detail-box #detailSubject { font-weight: 700; color: var(--hcc-ink); }
.email-detail-box .email-body {
    padding: 16px;
    line-height: 1.7;
    font-size: 14px;
    color: #1e293b;
    max-height: 460px;
    overflow: auto;
}
.email-detail-box .email-body blockquote {
    border-left: 3px solid var(--hcc-blue-border);
    background: var(--hcc-blue-softer);
    padding: 8px 14px;
    margin: 10px 0;
    border-radius: 0 8px 8px 0;
    color: var(--hcc-muted);
}
.hcc-detail-foot {
    padding: 12px 16px;
    border-top: 1px solid var(--hcc-line);
    background: #fbfcfe;
}

/* ─── Footer / back ──────────────────────────────────────────── */
.hcc-footer-bar {
    display: flex; justify-content: flex-end;
    padding-top: 4px;
}

/* ─── Responsive ─────────────────────────────────────────────── */
@media (max-width: 991px) {
    .hcc-detail-grid { grid-template-columns: 1fr; }
    .hcc-mail-body { grid-template-columns: 1fr; }
    .hcc-mail-col + .hcc-mail-col { border-left: none; border-top: 1px solid var(--hcc-line); }
}
@media (max-width: 640px) {
    .hcc-page { padding: 14px; }
    .hcc-mail-col { padding: 15px; }
    .hcc-meta { grid-template-columns: 1fr; }
    .hcc-attach-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
    .hcc-mail-header { flex-wrap: wrap; }
    .hcc-mail-status { margin-left: 0; }
    .hcc-subj { max-width: 160px; }
    .hcc-from { max-width: 110px; }
    .inbox-table thead th:nth-child(3),
    .inbox-table tbody td:nth-child(3) { display: none; }
}
</style>

<div class="hcc-scope">
<form action="controller.php?action=approve" method="POST">
<div class="hcc-page">

    <!-- ===================================================== -->
    <!--  DETAILS: JOB + APPLICANT                             -->
    <!-- ===================================================== -->
    <div class="hcc-section-title"><span class="hcc-dot"></span> View Details</div>

    <input type="hidden" name="JOBREGID" value="<?php echo $jobreg->REGISTRATIONID;?>">
    <input type="hidden" name="APPLICANTID" value="<?php echo $appl->APPLICANTID;?>">

    <div class="hcc-detail-grid">

        <!-- Job card -->
        <div class="hcc-card">
            <div class="hcc-card-head">
                <div class="hcc-badge"><i class="fa fa-briefcase"></i></div>
                <div>
                    <div class="hcc-kicker">Job Details</div>
                    <h3><?php echo $job->OCCUPATIONTITLE; ?></h3>
                </div>
            </div>
            <div class="hcc-card-body">
                <ul class="hcc-meta">
                    <li><span class="hcc-label">Required Employees</span><span class="hcc-val"><?php echo $job->REQ_NO_EMPLOYEES; ?></span></li>
                    <li><span class="hcc-label">Salary</span><span class="hcc-val"><?php echo number_format($job->SALARIES,2); ?></span></li>
                    <li><span class="hcc-label">Employment Duration</span><span class="hcc-val"><?php echo $job->DURATION_EMPLOYEMENT; ?></span></li>
                    <li><span class="hcc-label">Preferred Sex</span><span class="hcc-val"><?php echo $job->PREFEREDSEX; ?></span></li>
                    <li><span class="hcc-label">Sector of Vacancy</span><span class="hcc-val"><?php echo $job->SECTOR_VACANCY; ?></span></li>
                </ul>
                <div class="hcc-field">
                    <div class="hcc-flabel">Job Description</div>
                    <div class="hcc-ftext"><?php echo $job->JOBDESCRIPTION;?></div>
                </div>
                <div class="hcc-field">
                    <div class="hcc-flabel">Qualification / Work Experience</div>
                    <div class="hcc-ftext"><?php echo $job->QUALIFICATION_WORKEXPERIENCE; ?></div>
                </div>
                <div class="hcc-field">
                    <div class="hcc-flabel">Employer</div>
                    <div class="hcc-ftext">
                        <?php echo $comp->COMPANYNAME ; ?><br>
                        <span style="color:#64748b;">@ <?php echo $comp->COMPANYADDRESS ; ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Applicant card -->
        <div class="hcc-card">
            <div class="hcc-card-head">
                <div class="hcc-badge"><i class="fa fa-user"></i></div>
                <div>
                    <div class="hcc-kicker">Applicant Information</div>
                    <h3><?php echo $appl->LNAME. ', ' .$appl->FNAME . ' ' . $appl->MNAME;?></h3>
                </div>
            </div>
            <div class="hcc-card-body">
                <ul class="hcc-applicant-lines">
                    <li><span class="hcc-k">Address</span><span><?php echo $appl->ADDRESS; ?></span></li>
                    <li><span class="hcc-k">Contact No.</span><span><?php echo $appl->CONTACTNO;?></span></li>
                    <li><span class="hcc-k">Email</span><span><?php echo $appl->EMAILADDRESS;?></span></li>
                    <li><span class="hcc-k">Sex</span><span><?php echo $appl->SEX;?></span></li>
                    <li><span class="hcc-k">Age</span><span><?php echo $appl->AGE;?></span></li>
                </ul>
                <div class="hcc-field">
                    <div class="hcc-flabel">Educational Attainment</div>
                    <div class="hcc-ftext"><?php echo $appl->DEGREE;?></div>
                </div>
            </div>
        </div>

    </div>

    <!-- ===================================================== -->
    <!--  ATTACHMENTS                                          -->
    <!-- ===================================================== -->
    <div class="hcc-panel">
        <div class="hcc-section-title" style="margin-bottom:14px;">
            <i class="fa fa-paperclip" style="color:#2563eb;"></i> Attachment Files
        </div>
        <?php if (!empty($attachments)): ?>
            <div class="hcc-attach-grid">
                <?php foreach ($attachments as $file): 
                    $file_path = $file->FILE_LOCATION;
                    $file_name = basename($file_path);
                    $file_name = preg_replace('/^\d{14}_/', '', $file_name);
                    $file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
                    $file_url = web_root . rawurlencode($file_path);
                    $file_size = 0;
                    if (file_exists($file_path)) {
                        $file_size = round(filesize($file_path) / 1024, 2);
                    }
                    $is_image = in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp']);
                    $is_pdf = ($file_ext == 'pdf');
                    if ($is_pdf) { $tag_class = 'is-pdf'; $tag_text = 'PDF'; $glyph = 'fa-file-pdf-o'; }
                    elseif ($is_image) { $tag_class = 'is-image'; $tag_text = 'Image'; $glyph = 'fa-file-image-o'; }
                    else { $tag_class = 'is-doc'; $tag_text = $file_ext ? strtoupper($file_ext) : 'File'; $glyph = 'fa-file-o'; }
                ?>
                    <div class="hcc-attach-card">
                        <div class="hcc-attach-preview">
                            <span class="hcc-attach-tag <?php echo $tag_class; ?>"><?php echo htmlspecialchars($tag_text); ?></span>
                            <?php if ($is_image): ?>
                                <a href="<?php echo $file_url; ?>" target="_blank">
                                    <img src="<?php echo $file_url; ?>" alt="<?php echo htmlspecialchars($file_name); ?>">
                                </a>
                            <?php elseif ($is_pdf): ?>
                                <a href="<?php echo $file_url; ?>" target="_blank">
                                    <embed src="<?php echo $file_url; ?>" type="application/pdf">
                                </a>
                            <?php else: ?>
                                <a href="<?php echo $file_url; ?>" target="_blank">
                                    <span class="hcc-attach-icon"><i class="fa <?php echo $glyph; ?>"></i></span>
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="hcc-attach-body">
                            <span class="hcc-file-glyph"><i class="fa <?php echo $glyph; ?>"></i></span>
                            <div class="hcc-attach-meta">
                                <a href="<?php echo $file_url; ?>" target="_blank"><?php echo htmlspecialchars($file_name); ?></a>
                                <?php if ($file_size > 0): ?>
                                    <div class="hcc-attach-size"><?php echo $file_size; ?> KB</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="hcc-empty">
                <i class="fa fa-folder-open-o"></i>
                No attachments found for this application.
            </div>
        <?php endif; ?>
    </div>

    <!-- ===================================================== -->
    <!--  YAHOO MAIL CONTAINER (Composer + Inbox)              -->
    <!-- ===================================================== -->
    <div class="hcc-mail">
        <div class="hcc-mail-header">
            <div class="hcc-mail-logo"><i class="fa fa-envelope"></i></div>
            <div>
                <div class="hcc-mail-title">Yahoo Mail</div>
                <div class="hcc-mail-sub">Applicant Communication Center</div>
            </div>
            <span class="hcc-mail-status"><span class="hcc-live"></span> Connected</span>
        </div>

        <div class="hcc-mail-body">

            <!-- ─── COMPOSE / REPLY COLUMN ─────────────────── -->
            <div class="hcc-mail-col">
                <div id="hccComposer" class="hcc-composer">
                    <h4 class="hcc-composer-title"><i class="fa fa-pencil"></i> Compose / Reply</h4>

                    <!-- Reply Mode Notice -->
                    <div id="replyModeNotice" class="reply-mode-notice">
                        <i class="fa fa-reply" style="margin-top:2px;"></i>
                        <span><strong>Reply Mode:</strong> You are replying to the sender of the selected Yahoo Mail message.</span>
                    </div>

                    <!-- Hidden inputs -->
                    <input type="hidden" id="email_applicant_name" value="<?php echo htmlspecialchars(trim($original_name)); ?>">
                    <input type="hidden" id="email_applicant_email" value="<?php echo htmlspecialchars($original_email); ?>">
                    <input type="hidden" id="email_job_title" value="<?php echo htmlspecialchars($original_job); ?>">

                    <div class="hcc-field-row">
                        <label id="applicantNameLabel">Applicant Name</label>
                        <span id="displayApplicantName" class="field-value disabled"><?php echo htmlspecialchars(trim($original_name)); ?></span>
                    </div>
                    <div class="hcc-field-row">
                        <label>Email Address</label>
                        <span id="displayApplicantEmail" class="field-value disabled"><?php echo htmlspecialchars($original_email); ?></span>
                    </div>
                    <div class="hcc-field-row">
                        <label>Job Applied For</label>
                        <span id="displayJobTitle" class="field-value disabled"><?php echo htmlspecialchars($original_job); ?></span>
                    </div>
                    <div class="hcc-field-row">
                        <label>Message</label>
                        <textarea id="email_message" placeholder="Type your message here..."></textarea>
                    </div>

                    <div class="hcc-send-row">
                        <button type="button" id="sendEmailBtn" class="hcc-btn hcc-btn-primary">
                            <i class="fa fa-paper-plane"></i> Send Email
                        </button>
                        <span id="emailResult" class="result-msg"></span>
                    </div>

                    <!-- Reply Mode Actions -->
                    <div id="replyModeActions" class="reply-mode-actions">
                        <button type="button" id="cancelReplyBtn" class="hcc-btn hcc-btn-back">
                            <i class="fa fa-arrow-left"></i> Return to Applicant
                        </button>
                    </div>
                </div>
            </div>

            <!-- ─── INBOX COLUMN ───────────────────────────── -->
            <div class="hcc-mail-col">
                <div class="hcc-inbox">
                    <div class="hcc-inbox-title">
                        <h4><i class="fa fa-inbox"></i> Inbox</h4>
                        <span class="hcc-inbox-sub">Showing messages from the last 14 days</span>
                    </div>

                    <?php if ($imap_error): ?>
                        <div class="hcc-alert hcc-alert-danger"><?php echo htmlspecialchars($imap_error); ?></div>
                    <?php elseif (empty($inbox_emails)): ?>
                        <div class="hcc-alert hcc-alert-info">No emails found in the last 14 days.</div>
                    <?php else: ?>
                        <div class="hcc-inbox-list">
                            <table class="inbox-table">
                                <thead>
                                    <tr>
                                        <th style="width:26%;">From</th>
                                        <th style="width:48%;">Subject</th>
                                        <th style="width:26%;">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($inbox_emails as $email): ?>
                                    <tr class="email-row <?php echo $email['seen'] ? '' : 'unread'; ?>" 
                                        data-id="<?php echo $email['id']; ?>"
                                        data-from="<?php echo htmlspecialchars($email['from']); ?>"
                                        data-subject="<?php echo htmlspecialchars($email['subject']); ?>"
                                        data-date="<?php echo htmlspecialchars($email['date']); ?>">
                                        <td><div class="hcc-from"><?php echo htmlspecialchars($email['from']); ?></div></td>
                                        <td><div class="hcc-subj"><?php echo htmlspecialchars($email['subject']); ?></div></td>
                                        <td><span class="hcc-date"><?php echo htmlspecialchars($email['date']); ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Email detail -->
                        <div id="emailDetailBox" class="email-detail-box">
                            <div class="email-header">
                                <p><strong>From</strong> <span id="detailFrom"></span></p>
                                <p><strong>Subject</strong> <span id="detailSubject"></span></p>
                                <p><strong>Date</strong> <span id="detailDate"></span></p>
                            </div>
                            <div class="email-body" id="detailBody">Loading...</div>
                            <div class="hcc-detail-foot">
                                <button type="button" class="hcc-btn hcc-btn-back" onclick="closeEmailDetail()">
                                    <i class="fa fa-times"></i> Close
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- .hcc-mail-body -->
    </div><!-- .hcc-mail -->

    <!-- ===================================================== -->
    <!--  BACK BUTTON                                          -->
    <!-- ===================================================== -->
    <div class="hcc-footer-bar">
        <a href="https://trabaho-montanosa.x10.mx/admin/applicants/" class="hcc-btn hcc-btn-back">
            <i class="fa fa-arrow-left"></i> Back
        </a>
    </div>

</div><!-- .hcc-page -->
</form>
</div><!-- .hcc-scope -->

<!-- ========================================================= -->
<!--  JAVASCRIPT  (logic unchanged — visual class toggles added) -->
<!-- ========================================================= -->
<script>
document.addEventListener('DOMContentLoaded', function() {

    // ─── Store original values ──────────────────────────────────
    var originalName = '<?php echo addslashes($original_name); ?>';
    var originalEmail = '<?php echo addslashes($original_email); ?>';
    var originalJob = '<?php echo addslashes($original_job); ?>';
    var applicantNameLabel = document.getElementById('applicantNameLabel');

    var sendBtn = document.getElementById('sendEmailBtn');
    var resultSpan = document.getElementById('emailResult');
    var cancelBtn = document.getElementById('cancelReplyBtn');
    var replyModeNotice = document.getElementById('replyModeNotice');
    var replyModeActions = document.getElementById('replyModeActions');
    var composerBox = document.getElementById('hccComposer');

    if (!sendBtn) return;

    // ─── Restore original applicant information ────────────────
    function restoreOriginalApplicant() {
        // Restore hidden fields
        document.getElementById('email_applicant_name').value = originalName;
        document.getElementById('email_applicant_email').value = originalEmail;
        document.getElementById('email_job_title').value = originalJob;

        // Restore display fields
        document.getElementById('displayApplicantName').textContent = originalName;
        document.getElementById('displayApplicantEmail').textContent = originalEmail;
        document.getElementById('displayJobTitle').textContent = originalJob;

        // Restore label text
        if (applicantNameLabel) {
            applicantNameLabel.textContent = 'Applicant Name';
        }

        // Hide reply mode UI
        if (replyModeNotice) replyModeNotice.style.display = 'none';
        if (replyModeActions) replyModeActions.style.display = 'none';
        if (composerBox) composerBox.classList.remove('hcc-reply-active');
    }

    // ─── Send Email ──────────────────────────────────────────────
    sendBtn.addEventListener('click', function() {
        var applicantName = document.getElementById('email_applicant_name').value;
        var applicantEmail = document.getElementById('email_applicant_email').value;
        var jobTitle = document.getElementById('email_job_title').value;
        var message = document.getElementById('email_message').value.trim();

        if (!message) {
            resultSpan.innerHTML = '<span style="color: #dc2626;">❌ Please type a message.</span>';
            return;
        }

        sendBtn.disabled = true;
        sendBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Sending...';
        resultSpan.innerHTML = '';

        var formData = new FormData();
        formData.append('ajax', '1');
        formData.append('applicant_name', applicantName);
        formData.append('applicant_email', applicantEmail);
        formData.append('position', jobTitle);
        formData.append('office', '');
        formData.append('suggestion_message', message);

        fetch('../send_mail.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            sendBtn.disabled = false;
            sendBtn.innerHTML = '<i class="fa fa-paper-plane"></i> Send Email';

            if (data.status === 'success') {
                resultSpan.innerHTML = '<span style="color: #16a34a;">✅ ' + data.msg + '</span>';
                document.getElementById('email_message').value = '';

                // Auto-restore
                restoreOriginalApplicant();

            } else {
                resultSpan.innerHTML = '<span style="color: #dc2626;">❌ ' + data.msg + '</span>';
            }
        })
        .catch(error => {
            sendBtn.disabled = false;
            sendBtn.innerHTML = '<i class="fa fa-paper-plane"></i> Send Email';
            resultSpan.innerHTML = '<span style="color: #dc2626;">❌ Connection error – please try again.</span>';
        });
    });

    // ─── Cancel Reply ─────────────────────────────────────────────
    if (cancelBtn) {
        cancelBtn.addEventListener('click', function() {
            restoreOriginalApplicant();
            resultSpan.innerHTML = '';
        });
    }

    // ─── Click email row to load detail ─────────────────────────
    var rows = document.querySelectorAll('.email-row');
    var detailBox = document.getElementById('emailDetailBox');

    rows.forEach(function(row) {
        row.addEventListener('click', function() {
            var id = this.dataset.id;
            var from = this.dataset.from;
            var subject = this.dataset.subject;
            var date = this.dataset.date;

            // Visual selected state
            rows.forEach(function(r) { r.classList.remove('hcc-selected'); });
            this.classList.add('hcc-selected');

            document.getElementById('detailFrom').textContent = from;
            document.getElementById('detailSubject').textContent = subject;
            document.getElementById('detailDate').textContent = date;
            document.getElementById('detailBody').innerHTML = 'Loading...';

            detailBox.style.display = 'block';

            fetch('/admin/view_email_ajax.php?id=' + id)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.text();
                })
                .then(html => {
                    document.getElementById('detailBody').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('detailBody').innerHTML = 'Error loading email: ' + error.message;
                });

            this.classList.remove('unread');
        });
    });

});

// ─── Reply function (called from view_email_ajax.php) ──────────
function replyToEmail(senderEmail) {
    if (!senderEmail) {
        alert('Unable to determine the sender email address.');
        return;
    }

    senderEmail = senderEmail.trim();

    // Update hidden fields
    document.getElementById('email_applicant_name').value = senderEmail;
    document.getElementById('email_applicant_email').value = senderEmail;
    document.getElementById('email_job_title').value = '';  // Clear position

    // Update display fields
    document.getElementById('displayApplicantName').textContent = senderEmail;
    document.getElementById('displayApplicantEmail').textContent = senderEmail;
    document.getElementById('displayJobTitle').textContent = 'Not specified';

    // Change label to "Sender Name:"
    var label = document.getElementById('applicantNameLabel');
    if (label) {
        label.textContent = 'Sender Name';
    }

    // Show reply mode UI
    var notice = document.getElementById('replyModeNotice');
    if (notice) {
        notice.style.display = 'flex';
    }
    var actions = document.getElementById('replyModeActions');
    if (actions) {
        actions.style.display = 'block';
    }

    // Visual reply-active state on composer
    var composerBox = document.getElementById('hccComposer');
    if (composerBox) {
        composerBox.classList.add('hcc-reply-active');
    }

    // Clear any previous result
    document.getElementById('emailResult').innerHTML = '';

    // Focus message box
    var messageBox = document.getElementById('email_message');
    if (messageBox) {
        messageBox.focus();
        messageBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function closeEmailDetail() {
    document.getElementById('emailDetailBox').style.display = 'none';
    document.querySelectorAll('.email-row').forEach(function(r) { r.classList.remove('hcc-selected'); });
}
</script>
