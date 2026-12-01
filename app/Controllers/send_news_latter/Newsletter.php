<?php namespace App\Controllers\send_news_latter;

use App\Controllers\BaseController;
use App\Libraries\send_news_latter\Nl_consent_notify;
use App\Libraries\send_news_latter\Nl_public_guard;
use App\Libraries\send_news_latter\Nl_public_mail;
use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_send_model;

/**
 * Public pages for newsletter recipients (no CRM login):
 *  u/{token}   unsubscribe page. GET shows a confirm button (link scanners in mail systems open links,
 *              so a GET alone never unsubscribes); POST unsubscribes. The email's List-Unsubscribe-Post
 *              header makes Gmail / Yahoo / Apple POST "List-Unsubscribe=One-Click" here → done at once.
 *  v/{token}   "View in browser": the newsletter without any personal data or personal links.
 *  send-cron   background sending, every minute from cPanel (secret token).
 */
class Newsletter extends BaseController
{
    public function unsubscribe($token = null)
    {
        $ids = Nl_campaign_model::readUnsubToken((string) $token);
        $isPost = strtolower((string) $this->request->getMethod()) === 'post';
        if (!$ids) {
            return $this->page('Link not valid', '<p>This unsubscribe link is not valid or is incomplete. Please use the link from the newsletter email, or write to <a href="mailto:'
                . Nl_campaign_model::DEFAULT_REPLY_TO . '">' . Nl_campaign_model::DEFAULT_REPLY_TO . '</a> and we will remove you.</p>', 404);
        }
        [$campaignId, $contactId] = $ids;
        $Contact = new Nl_contact_model();

        if ($isPost) {
            $oneClick = trim((string) $this->request->getPost('List-Unsubscribe')) === 'One-Click';
            $res = $Contact->unsubscribe($contactId, $oneClick ? 'One-click unsubscribe from the email app' : 'Unsubscribe link in newsletter',
                $campaignId ?: null, $oneClick ? 'one_click' : 'email_link');
            Nl_consent_notify::run(5); // client confirmation + team email (once — only a real change is logged)
            if ($oneClick) {
                return $this->response->setContentType('text/plain')->setBody('Unsubscribed');
            }
            return $this->page('You are unsubscribed', '<p>' . ($res === 'not_found'
                    ? 'This address is no longer in our list — you will not receive our newsletters.'
                    : 'You will not receive any more newsletters from ' . esc(Nl_campaign_model::DEFAULT_FROM_NAME) . '. Emails already on their way are stopped as well.')
                . '</p><p style="color:#6b7280;font-size:14px;">Unsubscribed by mistake? Write to <a href="mailto:' . Nl_campaign_model::DEFAULT_REPLY_TO . '">'
                . Nl_campaign_model::DEFAULT_REPLY_TO . '</a>.</p>');
        }

        $c = $Contact->find($contactId);
        if ($c && in_array($c['status'], ['unsubscribed', 'hard_bounced', 'complained'], true)) {
            return $this->page('Already unsubscribed', '<p>You are not on our newsletter list any more — nothing else to do.</p>');
        }
        $email = $c ? $c['email'] : '';
        $masked = $email !== '' ? preg_replace('/^(.).*(@.*)$/', '$1•••$2', $email) : '';
        return $this->page('Unsubscribe', '<p>Do you want to stop receiving newsletters from ' . esc(Nl_campaign_model::DEFAULT_FROM_NAME) . ($masked ? ' at <b>' . esc($masked) . '</b>' : '') . '?</p>'
            . '<form method="post" action=""><button type="submit" style="background:#e23b3b;color:#fff;border:0;border-radius:8px;padding:12px 22px;font-size:16px;font-weight:700;cursor:pointer;">Yes, unsubscribe me</button></form>'
            . '<p style="color:#6b7280;font-size:14px;margin-top:18px;">You can also simply ignore this page — nothing changes until you click the button.</p>');
    }

    public function view($token = null)
    {
        $token = preg_replace('/[^a-f0-9]/', '', (string) $token);
        $c = $token !== '' ? (new Nl_campaign_model())->where('public_token', $token)->first() : null;
        if (!$c || !in_array($c['status'], ['scheduled', 'sending', 'paused', 'sent', 'cancelled'], true)) {
            return $this->page('Not found', '<p>This newsletter is not available.</p>', 404);
        }
        // No personal data: greetings use their fallback ("there"), personal links point nowhere.
        $url = Nl_campaign_model::publicUrl('v/' . $token); // company domain on live (nl.public_url)
        $html = Nl_campaign_model::merge(Nl_campaign_model::withFooter((string) $c['html_body']), [],
            ['unsubscribe_url' => '#', 'preferences_url' => '#', 'view_in_browser_url' => $url]);
        $html = $this->withShare($html, $c, $url);
        return $this->response->setHeader('Content-Security-Policy', "script-src 'none'; form-action 'none'; base-uri 'none'")
            ->setHeader('X-Robots-Tag', 'noindex')->setBody($html);
    }

    /**
     * Point 10: when the "view in browser" link is posted on Facebook, WhatsApp, LinkedIn, X … the preview
     * shows the newsletter's subject (title), preheader (description) and its main picture (Open Graph tags).
     * A slim share bar on top lets readers post it themselves.
     */
    private function withShare(string $html, array $c, string $url): string
    {
        $title = trim(Nl_campaign_model::merge((string) $c['subject'], [], [], false)) ?: (string) $c['name'];
        $desc  = trim(Nl_campaign_model::merge((string) $c['preheader'], [], [], false));
        $img   = trim((string) ($c['share_image'] ?? '')) ?: Nl_campaign_model::shareImage($html); // chosen picture, else automatic
        $a = static function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $meta = '<meta property="og:type" content="article"><meta property="og:url" content="' . $a($url) . '">'
            . '<meta property="og:title" content="' . $a($title) . '"><meta property="og:site_name" content="' . $a(Nl_campaign_model::BUSINESS_NAME) . '">'
            . ($desc !== '' ? '<meta property="og:description" content="' . $a($desc) . '"><meta name="description" content="' . $a($desc) . '">' : '')
            . ($img !== '' ? '<meta property="og:image" content="' . $a($img) . '"><meta name="twitter:image" content="' . $a($img) . '">' : '')
            . '<meta name="twitter:card" content="' . ($img !== '' ? 'summary_large_image' : 'summary') . '">'
            . '<meta name="twitter:title" content="' . $a($title) . '">' . ($desc !== '' ? '<meta name="twitter:description" content="' . $a($desc) . '">' : '');
        // put the newsletter subject in <title> too (browser tab + fallback for apps without og:title)
        // (callbacks, so a "$" or "\" in the subject is never read as a regex back-reference)
        if (preg_match('/<title\b[^>]*>.*?<\/title>/is', $html)) {
            $html = preg_replace_callback('/<title\b[^>]*>.*?<\/title>/is', static fn () => '<title>' . $a($title) . '</title>', $html, 1);
        } else {
            $meta = '<title>' . $a($title) . '</title>' . $meta;
        }
        $html = preg_match('/<head\b[^>]*>/i', $html)
            ? preg_replace_callback('/<head\b[^>]*>/i', static fn ($m) => $m[0] . $meta, $html, 1)
            : '<head>' . $meta . '</head>' . $html;

        $u = rawurlencode($url);
        $t = rawurlencode($title);
        $link = static function ($href, $label, $bg) use ($a) {
            return '<a href="' . $a($href) . '" target="_blank" rel="noopener" style="display:inline-block;background:' . $bg
                . ';color:#ffffff;text-decoration:none;font:700 13px Arial,Helvetica,sans-serif;padding:7px 12px;border-radius:6px;margin:3px;">' . $label . '</a>';
        };
        $bar = '<div style="background:#f4f5f7;border-bottom:1px solid #e6e8eb;padding:8px 10px;text-align:center;font:13px Arial,Helvetica,sans-serif;color:#374151;">'
            . '<span style="margin-right:6px;font-weight:700;">Share this newsletter:</span>'
            . $link('https://www.facebook.com/sharer/sharer.php?u=' . $u, 'Facebook', '#1669D6')
            . $link('https://api.whatsapp.com/send?text=' . rawurlencode($title . ' ' . $url), 'WhatsApp', '#11AD59')
            . $link('https://www.linkedin.com/sharing/share-offsite/?url=' . $u, 'LinkedIn', '#0A66C2')
            . $link('https://twitter.com/intent/tweet?text=' . $t . '&url=' . $u, 'X', '#111111')
            . $link('mailto:?subject=' . $t . '&body=' . rawurlencode($desc . "\n\n" . $url), 'Email', '#6b7280')
            . '</div>';
        return preg_match('/<body\b[^>]*>/i', $html) ? preg_replace_callback('/<body\b[^>]*>/i', static fn ($m) => $m[0] . $bar, $html, 1) : $bar . $html;
    }

    // ── website subscribe / unsubscribe (points 6–9) ─────────────────────────────

    private const SOURCES = ['website_footer' => 'Website footer form', 'website_popup' => 'Website popup', 'subscribe_page' => 'Subscribe page'];
    private const WEBSITE_LIST = 'Website subscribers';

    // Lets siaimmigration.com post the form / read a token from the browser (only the allowed sites).
    private function cors()
    {
        $origin = rtrim((string) $this->request->getHeaderLine('Origin'), '/');
        if ($origin !== '' && in_array($origin, Nl_public_guard::allowedOrigins(), true)) {
            $this->response->setHeader('Access-Control-Allow-Origin', $origin)->setHeader('Vary', 'Origin');
        }
        return $this->response->setHeader('Cache-Control', 'no-store');
    }

    // GET: a fresh form token (+ Turnstile site key) for the website form / popup.
    public function formToken()
    {
        $c = Nl_public_guard::captcha();
        return $this->cors()->setJSON(['t' => Nl_public_guard::formToken(), 'captcha' => $c['type'], 'site_key' => $c['site_key']]);
    }

    // GET: subscribe page (point 7). POST (from the page, footer form or popup): send the confirmation email.
    public function subscribe()
    {
        if (strtolower((string) $this->request->getMethod()) !== 'post') {
            if (trim((string) env('nl.public_url', '')) !== '') { // the subscribe form lives on the website
                return redirect()->to(Nl_campaign_model::publicUrl('subscribe'));
            }
            return $this->page('Subscribe to our newsletter',
                '<p>Canadian immigration news, draw results and tips from ' . esc(Nl_campaign_model::BUSINESS_NAME) . ' — about once a month. Unsubscribe any time.</p>'
                . '<div id="sia-newsletter" data-source="subscribe_page"></div>'
                . '<script src="' . esc(Nl_campaign_model::publicUrl('widget.js')) . '" data-popup="0" async></script>');
        }
        $this->cors();
        $in = (array) $this->request->getPost();
        $ip = Nl_public_guard::clientIp($this->request);
        $err = Nl_public_guard::check($in, 'subscribe', $ip);
        if ($err !== null) {
            return $this->response->setJSON(['ok' => false, 'error' => $err]);
        }
        $email = Nl_contact_model::normalizeEmail((string) ($in['email'] ?? ''));
        if (!Nl_contact_model::isValidEmail($email)) {
            return $this->response->setJSON(['ok' => false, 'error' => 'Please enter a valid email address.']);
        }
        if (empty($in['consent'])) {
            return $this->response->setJSON(['ok' => false, 'error' => 'Please tick the box to agree to receive our newsletter.']);
        }
        $source = isset(self::SOURCES[$in['source'] ?? '']) ? $in['source'] : 'subscribe_page';
        $state = (new Nl_contact_model())->subscribeRequest($email, (string) ($in['first_name'] ?? ''), $source);
        if ($state === 'already') {
            return $this->response->setJSON(['ok' => true, 'message' => 'You are already subscribed — thank you!']);
        }
        if ($state === 'blocked') {
            return $this->response->setJSON(['ok' => false, 'error' => 'We cannot send newsletters to this address. Please write to ' . Nl_campaign_model::DEFAULT_REPLY_TO . '.']);
        }
        // one confirmation email per address per 10 minutes (and 5 a day), so the form cannot be used to flood a mailbox
        if (Nl_public_guard::rate('mail-sub-' . $email, 1, 600) && Nl_public_guard::rate('mail-sub-day-' . $email, 5, 86400)) {
            try {
                Nl_public_mail::confirmSubscribe($email, Nl_campaign_model::publicUrl('confirm/' . Nl_public_guard::linkToken('sub', $email, $source)));
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter subscribe confirmation to ' . $email . ' failed: ' . $e->getMessage());
                return $this->response->setJSON(['ok' => false, 'error' => 'We could not send the confirmation email right now. Please try again later.']);
            }
        }
        return $this->response->setJSON(['ok' => true, 'message' => 'Almost done! Please check your inbox (and spam folder) and click the link to confirm your subscription.']);
    }

    // Link in the confirmation email. GET shows a button (mail scanners open links); POST confirms.
    public function confirm($token = null)
    {
        $d = Nl_public_guard::readLinkToken((string) $token, 'sub');
        if (!$d) {
            return $this->page('Link not valid', '<p>This confirmation link is not valid or has expired (links work for 7 days). Please subscribe again on <a href="'
                . esc(Nl_campaign_model::publicUrl('subscribe')) . '">our subscribe page</a>.</p>', 404);
        }
        [$email, $source] = $d;
        if (strtolower((string) $this->request->getMethod()) !== 'post') {
            return $this->page('Confirm your subscription', '<p>Please confirm that <b>' . esc($email) . '</b> should receive the ' . esc(Nl_campaign_model::BUSINESS_NAME) . ' newsletter.</p>'
                . '<form method="post" action=""><button type="submit" style="background:#79B63C;color:#fff;border:0;border-radius:8px;padding:12px 22px;font-size:16px;font-weight:700;cursor:pointer;">Yes, subscribe me</button></form>');
        }
        $wl = (new \App\Models\send_news_latter\Nl_sync_model())->webList(); // same list as the website subscribe form (default list)
        $groupId = $wl ? (int) $wl['group_id'] : (new Nl_group_model())->findOrCreate(self::WEBSITE_LIST, null);
        $res = (new Nl_contact_model())->confirmSubscription($email, isset(self::SOURCES[$source]) ? $source : 'subscribe_page', $groupId);
        Nl_consent_notify::run(5);
        if ($res === 'blocked') {
            return $this->page('Not possible', '<p>We cannot send newsletters to this address. Please write to <a href="mailto:' . Nl_campaign_model::DEFAULT_REPLY_TO . '">' . Nl_campaign_model::DEFAULT_REPLY_TO . '</a>.</p>');
        }
        return $this->page($res === 'already' ? 'You are already subscribed' : 'You are subscribed!',
            '<p>Thank you! <b>' . esc($email) . '</b> will receive our newsletter. Every email has an unsubscribe link at the bottom.</p>');
    }

    // Unsubscribe from all newsletters by email address (point 9). A confirmation link is emailed first.
    public function optout()
    {
        if (strtolower((string) $this->request->getMethod()) === 'post') {
            $in = (array) $this->request->getPost();
            $err = Nl_public_guard::check($in, 'unsubscribe', Nl_public_guard::clientIp($this->request));
            $email = Nl_contact_model::normalizeEmail((string) ($in['email'] ?? ''));
            if ($err === null && !Nl_contact_model::isValidEmail($email)) {
                $err = 'Please enter a valid email address.';
            }
            if ($err !== null) {
                return $this->optoutForm($err, $email);
            }
            $c = (new Nl_contact_model())->findByEmail($email);
            if ($c && !Nl_contact_model::isBlocked($c['status']) && Nl_public_guard::rate('mail-unsub-' . $email, 1, 600)) {
                try {
                    Nl_public_mail::confirmUnsubscribe($email, Nl_campaign_model::publicUrl('unsubscribe/confirm/' . Nl_public_guard::linkToken('unsub', $email)));
                } catch (\Throwable $e) {
                    log_message('error', 'Newsletter unsubscribe confirmation to ' . $email . ' failed: ' . $e->getMessage());
                }
            }
            // Same answer whether or not the address is on the list (nobody can test which emails we have).
            return $this->page('Check your inbox', '<p>If <b>' . esc($email) . '</b> is on our newsletter list, we have sent it an email with a link to confirm. Click it to stop all newsletters.</p>'
                . '<p style="color:#6b7280;font-size:14px;">No email after a few minutes? Check the spam folder, or write to <a href="mailto:' . Nl_campaign_model::DEFAULT_REPLY_TO . '">' . Nl_campaign_model::DEFAULT_REPLY_TO . '</a>.</p>');
        }
        return $this->optoutForm('', '');
    }

    private function optoutForm(string $error, string $email)
    {
        [$captchaBox, $captchaHead] = Nl_public_guard::captchaHtml();
        return $this->page('Unsubscribe from all newsletters',
            ($error !== '' ? '<p style="background:#fde6e7;color:#d63c45;padding:10px 12px;border-radius:8px;font-size:15px;">' . esc($error) . '</p>' : '')
            . '<p>Enter your email address. We will send you a link to confirm, then you will not receive any more newsletters from ' . esc(Nl_campaign_model::BUSINESS_NAME) . '.</p>'
            . '<form method="post" action="">'
            . '<input type="email" name="email" required maxlength="191" value="' . esc($email) . '" placeholder="you@example.com" style="width:100%;box-sizing:border-box;padding:12px;font-size:16px;border:1px solid #d1d5db;border-radius:8px;margin-bottom:12px;">'
            . '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;" aria-hidden="true">'
            . '<input type="hidden" name="nl_t" value="' . esc(Nl_public_guard::formToken()) . '">'
            . $captchaBox
            . '<button type="submit" style="background:#e23b3b;color:#fff;border:0;border-radius:8px;padding:12px 22px;font-size:16px;font-weight:700;cursor:pointer;">Send me the unsubscribe link</button></form>',
            200, $captchaHead);
    }

    /**
     * POST from the website's own old page siaimmigration.com/Home/unsubscribe (server to server, through
     * the /nl/ forwarder with the secret key): sends the "confirm unsubscribe" email. JSON {ok}.
     * The website keeps its own steps (unsubscribe_email table + mail to the team).
     */
    public function apiUnsubscribeRequest()
    {
        if (!Nl_public_guard::viaProxy($this->request) || strtolower((string) $this->request->getMethod()) !== 'post') {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Forbidden']);
        }
        $email = Nl_contact_model::normalizeEmail((string) $this->request->getPost('email'));
        if (!Nl_contact_model::isValidEmail($email)) {
            return $this->response->setJSON(['ok' => false, 'error' => 'Invalid email']);
        }
        if (!Nl_public_guard::rate('ip-unsubscribe-' . Nl_public_guard::clientIp($this->request), 8, 3600)) {
            return $this->response->setJSON(['ok' => false, 'error' => 'Too many tries']);
        }
        $c = (new Nl_contact_model())->findByEmail($email);
        $sent = false;
        if ($c && !Nl_contact_model::isBlocked($c['status']) && Nl_public_guard::rate('mail-unsub-' . $email, 1, 600)) {
            try {
                Nl_public_mail::confirmUnsubscribe($email, Nl_campaign_model::publicUrl('unsubscribe/confirm/' . Nl_public_guard::linkToken('unsub', $email)));
                $sent = true;
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter unsubscribe confirmation to ' . $email . ' failed: ' . $e->getMessage());
            }
        }
        return $this->response->setJSON(['ok' => true, 'sent' => $sent]); // the website shows the same answer either way
    }

    /**
     * POST from the website (server to server, secret key) right after it saved a subscribe / unsubscribe form
     * row: runs the website-forms sync now and answers that row's result. Same work as the cron, so nothing is
     * lost if this call fails — the next sync picks the row up.  in: form=subscribe|unsubscribe, id=row id
     */
    public function apiWebSync()
    {
        if (!Nl_public_guard::viaProxy($this->request) || strtolower((string) $this->request->getMethod()) !== 'post') {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Forbidden']);
        }
        // JSON body (website sends JSON since 2026-11-24: the GoDaddy firewall blocks server-to-server form posts);
        // plain form fields still work for an older website copy.
        $in = json_decode((string) $this->request->getBody(), true);
        if (!is_array($in)) {
            $in = (array) $this->request->getPost();
        }
        $key = ($in['form'] ?? '') === 'unsubscribe' ? 'website_unsubscribe' : 'website_subscribe';
        $id  = (int) ($in['id'] ?? 0);
        $Sync = new \App\Models\send_news_latter\Nl_sync_model();
        $res = $Sync->runWebsite();
        Nl_consent_notify::run(10); // welcome / "you are unsubscribed" + team email
        // busy, or already done by a run a moment ago → read the saved result
        $result = $res[$key]['rows'][$id] ?? ($Sync->webResult($key, $id) ?? 'queued');
        return $this->response->setJSON(['ok' => true, 'result' => $result]);
    }

    // Page the website shows after its old unsubscribe form (same answer for every address).
    public function optoutSent()
    {
        return $this->page('Check your inbox', '<p>If this address is on our newsletter list, we have sent it an email with a link to confirm. Click it to stop all newsletters.</p>'
            . '<p style="color:#6b7280;font-size:14px;">No email after a few minutes? Check the spam folder, or write to <a href="mailto:' . Nl_campaign_model::DEFAULT_REPLY_TO . '">' . Nl_campaign_model::DEFAULT_REPLY_TO . '</a>.</p>');
    }

    // Link in the "confirm unsubscribe" email. GET shows a button; POST unsubscribes from everything.
    public function optoutConfirm($token = null)
    {
        $d = Nl_public_guard::readLinkToken((string) $token, 'unsub');
        if (!$d) {
            return $this->page('Link not valid', '<p>This link is not valid or has expired (links work for 7 days). Please ask again on <a href="'
                . esc(Nl_campaign_model::unsubscribePageUrl()) . '">the unsubscribe page</a>.</p>', 404);
        }
        [$email] = $d;
        if (strtolower((string) $this->request->getMethod()) !== 'post') {
            return $this->page('Unsubscribe', '<p>Stop all newsletters from ' . esc(Nl_campaign_model::BUSINESS_NAME) . ' to <b>' . esc($email) . '</b>?</p>'
                . '<form method="post" action=""><button type="submit" style="background:#e23b3b;color:#fff;border:0;border-radius:8px;padding:12px 22px;font-size:16px;font-weight:700;cursor:pointer;">Yes, unsubscribe me</button></form>');
        }
        (new Nl_contact_model())->unsubscribeByEmail($email, 'Unsubscribe page (confirmed by email)');
        Nl_consent_notify::run(5);
        return $this->page('You are unsubscribed', '<p><b>' . esc($email) . '</b> will not receive any more newsletters. Emails already on their way are stopped as well.</p>'
            . '<p style="color:#6b7280;font-size:14px;">Changed your mind? You can subscribe again on <a href="' . esc(Nl_campaign_model::publicUrl('subscribe')) . '">our subscribe page</a>.</p>');
    }

    // GET widget.js — the website's footer form + popup (one <script> line on siaimmigration.com).
    public function widget()
    {
        $cfg = json_encode(['api' => Nl_campaign_model::publicUrl(''), 'unsub' => Nl_campaign_model::unsubscribePageUrl()], JSON_UNESCAPED_SLASHES);
        $js = str_replace('__CFG__', $cfg, (string) file_get_contents(APPPATH . 'Views/send_news_latter/widget.js'));
        return $this->response->setContentType('application/javascript', 'UTF-8')->setHeader('Cache-Control', 'public, max-age=600')->setBody($js);
    }

    public function sendCron()
    {
        if (!hash_equals(Campaigns::cronToken(), (string) $this->request->getGet('token'))) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        set_time_limit(90);
        Nl_consent_notify::run(20); // fallback: emails a page could not send
        return $this->response->setJSON((new Nl_send_model())->tick(null, 50.0));
    }

    private function page(string $title, string $body, int $code = 200, string $head = '')
    {
        $logo = '<div style="font-size:20px;font-weight:800;color:#183729;margin-bottom:18px;">' . esc(Nl_campaign_model::DEFAULT_FROM_NAME) . '</div>';
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . esc($title) . ' – ' . esc(Nl_campaign_model::DEFAULT_FROM_NAME) . '</title>' . $head . '</head>'
            . '<body style="margin:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2430;">'
            . '<div style="max-width:520px;margin:48px auto;background:#fff;border-radius:14px;padding:30px 28px;box-shadow:0 2px 12px rgba(0,0,0,.06);font-size:16px;line-height:1.55;">'
            . $logo . '<h1 style="font-size:22px;margin:0 0 12px;">' . esc($title) . '</h1>' . $body
            . '<p style="color:#9aa0aa;font-size:12px;margin-top:26px;">' . esc(Nl_campaign_model::BUSINESS_NAME) . ' · ' . esc(Nl_campaign_model::BUSINESS_ADDRESS) . '</p></div></body></html>';
        return $this->response->setStatusCode($code)->setBody($html);
    }
}
