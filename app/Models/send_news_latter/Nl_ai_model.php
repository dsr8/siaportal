<?php
namespace App\Models\send_news_latter;

use App\Libraries\send_news_latter\Nl_image_store;
use App\Libraries\send_news_latter\Nl_openai;
use App\Libraries\send_news_latter\Nl_zip_import;
use CodeIgniter\Model;

/**
 * AI assistant for the newsletter writer (spec point 7).
 *  create — writes a full newsletter (subject, preheader, HTML) from the team's notes, optionally
 *           in the design of a previous newsletter (its HTML is sent as the style reference).
 *  revise — changes the current HTML as asked and keeps everything else.
 * The result is only shown for review; it is applied to the newsletter when the user clicks "Apply".
 * Every request is logged in tbl_nl_ai_log (tokens) so the API cost is visible.
 */
class Nl_ai_model extends Model
{
    protected $table      = 'tbl_nl_ai_log';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    private const MAX_INPUT_HTML = 150000; // characters of HTML sent along (reference / current)

    private static function rules(): string
    {
        return <<<TXT
You write HTML email newsletters for Sia Immigration Solutions Inc., a Canadian immigration consultancy in British Columbia (Regulated Canadian Immigration Consultant: Manpreet Joshi, RCIC).

BRAND
- Always write the brand as "Sia Immigration" (or "Sia Immigration Solutions Inc."). NEVER "SIA Immigration".
- Sender is "Manpreet Joshi RCIC" <connect@siaimmigration.com>; replies go to consult@siaimmigration.com.
- Canadian English. Clear, warm, professional. Short paragraphs, scannable sections, clear buttons.

FACTS
- Use ONLY facts, numbers, dates, program names and links that the user gives or that are already in the provided HTML.
- Never invent draw results, CRS scores, dates, fees or URLs. If something needed is missing, put a visible placeholder like [ADD LINK] or [ADD DATE] and list it in "notes".
- Immigration information is general; keep the disclaimer line in the footer.

EMAIL HTML RULES (must work in Gmail, Outlook, Apple Mail, Yahoo)
- Full document: <!doctype html><html><head> with meta charset utf-8, meta viewport, <title>, then <body>.
- Layout with nested tables (role="presentation"), centered, max width 600–620px. Inline CSS on elements. A <style> block in <head> is allowed only for @media mobile rules.
- No JavaScript, no forms, no iframes, no video/audio, no SVG, no external stylesheets, no CSS flex/grid/position, no important content in background images.
- Images: absolute https URLs only, always with alt text and width. Never invent image URLs: reuse the image URLs already in the provided HTML; for a new image use https://UPLOAD-YOUR-PUBLIC-IMAGE-URL-HERE/<short-name>.jpg and say so in "notes".
- Mobile: columns stack under 620px, buttons at least 44px tall, body text at least 15px.
- Keep the whole HTML under 90 KB (Gmail cuts longer emails).
- Outlook-only code (VML buttons etc.) must use exactly this syntax, or every other app hides the content:
  Outlook only:      <!--[if mso]> … <![endif]-->
  Everything else:   <!--[if !mso]><!--> … <!--<![endif]-->
  Never put the email body, <body> or <style> inside a conditional comment.
- Dark-mode CSS must keep the email readable: whenever you set a light text colour, set a dark background on the same element too. Light mode must look exactly as before.
- When asked to support dark mode, add ALL of: <meta name="color-scheme" content="light dark">, <meta name="supported-color-schemes" content="light dark">,
  :root{color-scheme:light dark} in <style>, an @media (prefers-color-scheme: dark){…} block and matching [data-ogsc] (text) / [data-ogsb] (background)
  rules for Outlook.com, using classes on the main containers, text and buttons.
- Rounded corners: keep border-radius (Outlook for Windows simply shows square corners — that is fine); use VML <v:roundrect> only for buttons.
- When given a list of problems to fix, fix EVERY item completely; in "notes" list each item and what you changed for it.
- Every section appears ONCE. Never repeat a section, heading, card, paragraph, consultant / contact block, office addresses, social row or footer. When changing a newsletter, change the existing section instead of adding a second copy; if the HTML already contains a repeated section, keep only one.

PERSONALIZATION AND LINKS (this system's tags — do NOT use Brevo tags like {{ mirror }}, {{ unsubscribe }} or {{ contact.FIRSTNAME }})
- Greeting with fallback: {{first_name|there}}
- View in browser link: {{view_in_browser_url}}
- Unsubscribe link: {{unsubscribe_url}}  (must appear in the footer)
- Preferences link (optional): {{preferences_url}}
- Footer must include the company name, the office addresses (if present in the provided HTML), "View in Browser" and "Unsubscribe".

OUTPUT
Return ONLY a JSON object:
{"subject": "...", "preheader": "...", "html": "<!doctype html>...", "notes": "short list of what you did and anything the team must still check or fill in"}
- subject: max 70 characters, may start with one emoji (e.g. 🇨🇦).
- preheader: max 110 characters, complements the subject (does not repeat it).
TXT;
    }

    /**
     * @param string $mode       create | revise
     * @param array  $c          current form values: subject, preheader, html_body
     * @param string $styleHtml  create: HTML of a previous newsletter to copy the design from ('' = none)
     * @return array{subject:string, preheader:string, html:string, notes:string, tokens_in:int, tokens_out:int, seconds:float, model:string}
     */
    public const MAX_AI_IMAGES = 12;
    private const IMG_PLACEHOLDER = 'https://UPLOAD-YOUR-PUBLIC-IMAGE-URL-HERE/';

    // Added to the request when "Create images with AI" is ticked.
    private static function imageRules(): string
    {
        return "\n\nAI IMAGES (ticked by the team): pictures are made by an image AI after you answer.\n"
            . "- Logos, and any image link given in the notes or already in the HTML, are used exactly as they are.\n"
            . "- Every OTHER picture the design needs (feature image, article / provincial / draw cards, section icons, share and social icons when no link is given) gets src=\"" . self::IMG_PLACEHOLDER . "<file>\" with a unique short file name (e.g. 01-rural-pr.jpg, icon-study.png) and one entry in a JSON array \"images\": {\"file\": \"<file>\", \"prompt\": \"…\", \"shape\": \"landscape\"|\"square\"|\"portrait\"}.\n"
            . "- Prompts: describe one professional, modern newsletter graphic that fits the section (editorial photo style or clean flat illustration), Canadian context, using the brand colours green #79B63C, yellow #F5B51B, coral #F15B62 where natural, bright and clean on white. NEVER any words, letters, numbers, logos, flags with text or watermarks in the image (the email text carries the words). Icons: \"simple flat icon of … , single colour shape on a white background\", shape square, .png file.\n"
            . '- At most ' . self::MAX_AI_IMAGES . ' images. Reuse one file for repeated icons. In revise mode make images only for new or requested pictures.' . "\n"
            . "- Add \"images\" to the JSON answer next to subject, preheader, html, notes.\n"
            . "- The system makes, stores and links these images by itself right after your answer: do NOT tell the team in \"notes\" to upload or replace them.";
    }

    public function generate(string $mode, string $instruction, array $c, string $styleHtml, ?int $campaignId, ?int $by, bool $makeImages = false): array
    {
        $ai = new Nl_openai();
        if (!$ai->isConfigured()) {
            throw new \RuntimeException('The AI assistant is not connected (nl.openai.key missing in .env).');
        }
        $instruction = trim(mb_scrub($instruction, 'UTF-8'));
        $styleHtml = mb_scrub($styleHtml, 'UTF-8');
        foreach (['subject', 'preheader', 'html_body'] as $f) {
            $c[$f] = mb_scrub((string) ($c[$f] ?? ''), 'UTF-8');
        }
        if ($instruction === '') {
            throw new \RuntimeException('Tell the assistant what to write or change.');
        }

        $user = '';
        if ($mode === 'revise') {
            $html = (string) ($c['html_body'] ?? '');
            if (trim($html) === '') {
                throw new \RuntimeException('There is no newsletter HTML to change yet. Use "Write a new newsletter" first.');
            }
            $user .= "TASK: Change the newsletter below as requested. Keep everything that was not mentioned exactly as it is (design, images, links, footer). Return the complete updated HTML.\n\n";
            $user .= "REQUESTED CHANGES:\n" . $instruction . "\n\n";
            $user .= 'CURRENT SUBJECT: ' . ($c['subject'] ?? '') . "\nCURRENT PREHEADER: " . ($c['preheader'] ?? '') . "\n\n";
            $user .= "CURRENT HTML:\n" . mb_substr($html, 0, self::MAX_INPUT_HTML);
        } else {
            $user .= "TASK: Write a complete new newsletter from the notes below.\n\n";
            $user .= "NOTES / CONTENT FROM THE TEAM:\n" . $instruction . "\n\n";
            if (trim($styleHtml) !== '') {
                $user .= "STYLE REFERENCE: copy the design of this previous newsletter — same colours, fonts, header with logos, section and card styles, buttons and footer (offices, social links, disclaimer). Replace the content with the new notes. Reuse its logo and icon image URLs.\n\n";
                $user .= mb_substr($styleHtml, 0, self::MAX_INPUT_HTML);
            } else {
                $user .= 'No style reference: use a clean, bright design — white background and white cards on a light #F0F4EF page, green #79B63C, yellow #F5B51B and coral #F15B62 accents (a thin three-colour strip, green buttons), near-black #183729 for heading TEXT only. Never use dark green or other dark background blocks.';
            }
        }
        if ($makeImages) {
            $user .= self::imageRules();
        }

        $t = microtime(true);
        $log = ['campaign_id' => $campaignId, 'mode' => $mode === 'revise' ? 'revise' : 'create', 'model' => $ai->model(), 'created_by' => $by, 'insert_on' => date('Y-m-d H:i:s')];
        try {
            $r = $ai->json([['role' => 'system', 'content' => self::rules()], ['role' => 'user', 'content' => $user]]);
        } catch (\Throwable $e) {
            $this->db->table($this->table)->insert($log + ['ok' => 0, 'error' => mb_substr($e->getMessage(), 0, 255), 'seconds' => round(microtime(true) - $t, 1)]);
            throw $e;
        }
        $secs = round(microtime(true) - $t, 1);
        $this->db->table($this->table)->insert($log + ['ok' => 1, 'prompt_tokens' => $r['prompt_tokens'], 'completion_tokens' => $r['completion_tokens'], 'seconds' => $secs]);

        $d = $r['data'];
        $html = trim((string) ($d['html'] ?? ''));
        if ($html === '' || stripos($html, '<') === false) {
            throw new \RuntimeException('The AI did not return any HTML. Please try again with clearer instructions.');
        }

        // The model sometimes skips part of a fix list. Check what was asked against the result and
        // send what is still missing back once (e.g. dark-mode support asked but no dark CSS added).
        if ($mode === 'revise') {
            $missing = self::missingFixes($instruction, $html);
            if ($missing) {
                $t2 = microtime(true);
                try {
                    $r2 = $ai->json([['role' => 'system', 'content' => self::rules()], ['role' => 'user', 'content' =>
                        "TASK: The newsletter below still lacks what was asked. Add it now, completely, and keep everything else exactly as it is. Return the complete HTML.\n\n"
                        . "STILL MISSING:\n- " . implode("\n- ", $missing) . "\n\nCURRENT HTML:\n" . mb_substr($html, 0, self::MAX_INPUT_HTML)]]);
                    $this->db->table($this->table)->insert($log + ['ok' => 1, 'prompt_tokens' => $r2['prompt_tokens'], 'completion_tokens' => $r2['completion_tokens'], 'seconds' => round(microtime(true) - $t2, 1)]);
                    $h2 = trim((string) ($r2['data']['html'] ?? ''));
                    if ($h2 !== '' && !self::missingFixes($instruction, $h2)) {
                        $html = $h2;
                        $d['notes'] = trim((is_string($d['notes'] ?? null) ? $d['notes'] : '') . "\n• Second pass added: " . implode('; ', $missing));
                    }
                    $r['prompt_tokens'] += $r2['prompt_tokens'];
                    $r['completion_tokens'] += $r2['completion_tokens'];
                } catch (\Throwable $e) {
                    log_message('error', 'Newsletter AI second pass failed: ' . $e->getMessage());
                }
                $still = self::missingFixes($instruction, $html);
                if ($still) {
                    $d['notes'] = trim((is_string($d['notes'] ?? null) ? $d['notes'] : '') . "\n⚠ Not done by the AI, please try again: " . implode('; ', $still));
                }
            }
        }
        // A section must appear only once. If the answer still repeats one, ask once to remove the extra copies.
        $rep = Nl_campaign_model::repeatedBlocks($html);
        if ($rep) {
            $t3 = microtime(true);
            try {
                $r3 = $ai->json([['role' => 'system', 'content' => self::rules()], ['role' => 'user', 'content' =>
                    "TASK: In the newsletter below these parts appear more than once. Keep each section only ONCE (delete the extra copies of the whole section, card or block), change nothing else. Return the complete HTML.\n\n"
                    . "REPEATED:\n- " . implode("\n- ", array_map(static fn ($s, $n) => '"' . mb_substr($s, 0, 120) . '" (' . $n . ' times)', array_keys($rep), $rep))
                    . "\n\nCURRENT HTML:\n" . mb_substr($html, 0, self::MAX_INPUT_HTML)]]);
                $this->db->table($this->table)->insert($log + ['ok' => 1, 'prompt_tokens' => $r3['prompt_tokens'], 'completion_tokens' => $r3['completion_tokens'], 'seconds' => round(microtime(true) - $t3, 1)]);
                $h3 = trim((string) ($r3['data']['html'] ?? ''));
                if ($h3 !== '' && count(Nl_campaign_model::repeatedBlocks($h3)) < count($rep)
                    && mb_strlen(Nl_campaign_model::visibleText($h3)) > mb_strlen(Nl_campaign_model::visibleText($html)) * 0.5) {
                    $html = $h3;
                    $d['notes'] = trim((is_string($d['notes'] ?? null) ? $d['notes'] : '') . "\n• Removed " . count($rep) . ' repeated part(s) so every section appears once.');
                }
                $r['prompt_tokens'] += $r3['prompt_tokens'];
                $r['completion_tokens'] += $r3['completion_tokens'];
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter AI repeat-removal pass failed: ' . $e->getMessage());
            }
        }
        // Outlook-only blocks written in the broken form hide content everywhere else — repair them.
        $html = Nl_campaign_model::repairConditionalComments($html);
        @file_put_contents(WRITEPATH . 'logs/nl_ai_last_' . $mode . '.html', $html); // latest AI result, for checking a bad preview
        // Never hand back a draft that would look empty in normal email apps (e.g. content swallowed by a comment).
        $seen = mb_strlen(Nl_campaign_model::visibleText($html));
        $before = $mode === 'revise' ? mb_strlen(Nl_campaign_model::visibleText((string) ($c['html_body'] ?? ''))) : 0;
        if ($seen < 30 || ($before > 200 && $seen < $before * 0.5)) {
            $file = WRITEPATH . 'logs/nl_ai_rejected_' . date('Ymd_His') . '.html'; // kept for checking what went wrong
            @file_put_contents($file, $html);
            log_message('error', 'Newsletter AI returned HTML that shows almost nothing outside Outlook (' . $seen . ' visible chars, before ' . $before . '). Saved: ' . $file);
            throw new \RuntimeException('The AI result would show an empty or half-empty email in Gmail / Apple Mail, so it was not used. Please click again — or ask for one change at a time.');
        }
        // The brand rule is strict — fix it even if the model slips.
        $fix = static fn ($s) => preg_replace('/\bSIA(\s+Immigration)/', 'Sia$1', (string) $s);
        $notes = $d['notes'] ?? '';
        if (is_array($notes)) {
            $notes = implode("\n", array_map(static fn ($n) => '• ' . (is_string($n) ? $n : json_encode($n)), $notes));
        }
        $notes = trim((string) $notes);
        $made = [];
        if ($makeImages) {
            [$html, $made, $imgNote] = $this->makeImages($ai, $html, is_array($d['images'] ?? null) ? $d['images'] : [], $log);
            $notes = trim($notes . "\n" . $imgNote);
        }
        return [
            'subject' => $fix(trim((string) ($d['subject'] ?? ''))), 'preheader' => $fix(trim((string) ($d['preheader'] ?? ''))),
            'html' => $fix($html), 'notes' => $notes, 'images_made' => $made,
            'tokens_in' => $r['prompt_tokens'], 'tokens_out' => $r['completion_tokens'], 'seconds' => round(microtime(true) - $t, 1), 'model' => $ai->model(),
        ];
    }

    /**
     * Makes the pictures the AI asked for (in parallel), stores them in the image library and puts
     * their links in place of the placeholder links. Returns [html, made images, note line].
     */
    private function makeImages(Nl_openai $ai, string $html, array $wanted, array $log): array
    {
        $used = [];
        if (preg_match_all('/<img\b[^>]*?\bsrc\s*=\s*["\']' . preg_quote(self::IMG_PLACEHOLDER, '/') . '([^"\']+)["\']/i', $html, $m)) {
            foreach ($m[1] as $f) {
                $used[Nl_zip_import::key($f)] = $f;
            }
        }
        $jobs = [];
        foreach ($wanted as $w) {
            $file = trim((string) ($w['file'] ?? ''));
            $k = Nl_zip_import::key($file);
            if ($file === '' || !isset($used[$k]) || isset($jobs[$k]) || trim((string) ($w['prompt'] ?? '')) === '') {
                continue;
            }
            $shape = (string) ($w['shape'] ?? 'landscape');
            $jobs[$k] = [
                'file' => $file, 'prompt' => (string) $w['prompt'] . ' No text, no letters, no numbers, no logos, no watermark.',
                'size' => $shape === 'square' ? '1024x1024' : ($shape === 'portrait' ? '1024x1536' : '1536x1024'),
                'format' => preg_match('/\.png$/i', $file) ? 'png' : 'jpeg',
            ];
            if (count($jobs) >= self::MAX_AI_IMAGES) {
                break;
            }
        }
        if (!$jobs) {
            return [$html, [], $used ? '⚠ The AI used ' . count($used) . ' image placeholder(s) but gave no image descriptions — upload images and use "Match images by file name".' : ''];
        }
        $t = microtime(true);
        $quality = trim((string) env('nl.openai.image_quality', '')) ?: 'medium';
        $res = $ai->images($jobs, $quality);
        $urls = [];
        $made = [];
        $failed = [];
        $tin = $tout = 0;
        foreach ($res as $k => $r) {
            if (isset($r['error'])) {
                $failed[] = $jobs[$k]['file'] . ' (' . mb_substr($r['error'], 0, 80) . ')';
                continue;
            }
            $tin += $r['tokens_in'];
            $tout += $r['tokens_out'];
            $tmp = tempnam(sys_get_temp_dir(), 'nlai');
            file_put_contents($tmp, $r['bytes']);
            $img = Nl_image_store::store($tmp, 'ai-' . $jobs[$k]['file'], strlen($r['bytes']));
            @unlink($tmp);
            if (is_string($img)) {
                $failed[] = $jobs[$k]['file'] . ' (' . $img . ')';
                continue;
            }
            $urls[$k] = $img['url'];
            $made[] = $img;
        }
        $this->db->table($this->table)->insert(['mode' => 'image', 'model' => $ai->imageModel(), 'ok' => $made ? 1 : 0,
            'prompt_tokens' => $tin, 'completion_tokens' => $tout, 'seconds' => round(microtime(true) - $t, 1),
            'error' => $failed ? mb_substr('Failed: ' . implode('; ', $failed), 0, 255) : null] + $log);
        $html = preg_replace_callback('/(<img\b[^>]*?\bsrc\s*=\s*)(["\'])' . preg_quote(self::IMG_PLACEHOLDER, '/') . '([^"\']+)\2/i', static function ($mm) use ($urls) {
            $k = Nl_zip_import::key($mm[3]);
            return isset($urls[$k]) ? $mm[1] . $mm[2] . $urls[$k] . $mm[2] : $mm[0];
        }, $html);
        $note = '• ' . count($made) . ' image' . (count($made) === 1 ? '' : 's') . ' made by AI (' . round(microtime(true) - $t) . 's) and added to Images.';
        if ($failed) {
            $note .= "\n⚠ Not made: " . implode('; ', $failed) . ' — upload your own and click it in the preview to change.';
        }
        $left = preg_match_all('/' . preg_quote(self::IMG_PLACEHOLDER, '/') . '/i', $html);
        if ($left) {
            $note .= "\n⚠ " . $left . ' image placeholder(s) still have no picture — click them in the preview to choose one.';
        }
        return [$html, $made, $note];
    }

    // Email apps the AI check reviews, in the order shown.
    public const CHECK_CLIENTS = [
        'gmail' => 'Gmail (web, iPhone, Android)', 'yahoo' => 'Yahoo Mail', 'apple' => 'Apple Mail / iPhone Mail',
        'outlook_com' => 'Outlook.com / new Outlook / Outlook app', 'outlook_windows' => 'Outlook for Windows (classic)', 'dark_mode' => 'Dark mode (all apps)',
    ];

    /**
     * AI review of the HTML per email app (what will look wrong and how to fix it) plus a
     * spelling / grammar check of all visible text.
     * The model cannot render the email; it reasons from known client CSS/HTML support.
     */
    public function clientCheck(string $html, string $subject, string $preheader, ?int $campaignId, ?int $by, array $extraApps = []): array
    {
        // Apps the team added in the preview window are reviewed too: key => "Name (renders like …)".
        $checkClients = self::CHECK_CLIENTS;
        foreach ($extraApps as $a) {
            $checkClients['custom_' . (int) $a['id']] = $a['name'] . ' (team says it renders like: ' . (Nl_preview_model::ENGINES[$a['engine']] ?? $a['engine']) . ')';
        }
        $ai = new Nl_openai();
        if (!$ai->isConfigured()) {
            throw new \RuntimeException('The AI assistant is not connected (nl.openai.key missing in .env).');
        }
        $html = mb_scrub($html, 'UTF-8');
        if (trim($html) === '') {
            throw new \RuntimeException('There is no newsletter HTML to check yet.');
        }
        $clients = '';
        foreach ($checkClients as $k => $n) {
            $clients .= "- {$k}: {$n}\n";
        }
        $system = <<<TXT
You are an email-rendering expert (you know the caniemail.com support tables and how each email app rewrites HTML/CSS).
Review the newsletter HTML for these apps:
{$clients}
For each app say what will look different or broken compared with a modern browser, where in the email it happens, and the exact fix.
Consider: CSS support (media queries, max-width, border-radius, background images, flex/grid, position, web fonts, animation), Outlook Word engine limits,
Gmail <style> limits (16 KB, removed if invalid) and 102 KB clipping, image sizing (width attributes), buttons (bulletproof), dark-mode colour inversion
(white logos/transparent PNGs, dark text on images, hard-coded light backgrounds), and mobile stacking. Do not report problems that will not happen.

ONLY report "issues" that (1) really make the email look broken or hard to read in that app, (2) can be fixed in the HTML, and (3) are NOT already fixed.
Be certain: never report something you would describe with "may", "might" or "could" — if you are not sure it happens, leave it out.
Every issue MUST include "evidence": a short piece of code (10–120 characters) copied EXACTLY from the HTML that causes the problem.
Already fixed means, for example: buttons already have a VML <v:roundrect> inside <!--[if mso]>; dark mode already has a color-scheme meta tag plus
@media (prefers-color-scheme: dark) and/or [data-ogsc] rules; widths already come from table width attributes. Do not report those again.
Harmless differences that every email has and that need no fix go in "expected" instead (short phrases), e.g. "rounded corners show square in Outlook
for Windows", "Gmail app may invert colours in dark mode", "no animation". If an app has only expected differences, its rating is "good".

ALSO check all visible text — subject, preheader, body text, button labels, alt text — for spelling, grammar and punctuation mistakes.
Canadian English is correct (colour, centre, licence). Do not flag program names, acronyms or proper nouns (CRS, LMIA, PNP, BC PNP, RCIC, Express Entry, Sia Immigration).
Do not flag style choices. Each mistake: the exact wrong text as it appears, the corrected text, and where it is.

Return ONLY JSON:
{"summary": "2-3 sentences overall", "clients": [{"key": "gmail", "rating": "good|minor|problems", "issues": [{"problem": "...", "where": "...", "fix": "...", "evidence": "exact code from the HTML"}], "expected": ["..."]}],
 "spelling": [{"original": "...", "corrected": "...", "where": "subject | preheader | body: section name"}]}
Use an empty issues / spelling array when nothing is wrong. Keep each text short and plain.
TXT;
        $user = 'SUBJECT: ' . mb_scrub($subject, 'UTF-8') . "\nPREHEADER: " . mb_scrub($preheader, 'UTF-8') . "\nSIZE: " . ceil(strlen($html) / 1024) . " KB\n\nHTML:\n" . mb_substr($html, 0, self::MAX_INPUT_HTML);

        $t = microtime(true);
        $log = ['campaign_id' => $campaignId, 'mode' => 'check', 'model' => $ai->model(), 'created_by' => $by, 'insert_on' => date('Y-m-d H:i:s')];
        try {
            $r = $ai->json([['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]], 12000, 200);
        } catch (\Throwable $e) {
            $this->db->table($this->table)->insert($log + ['ok' => 0, 'error' => mb_substr($e->getMessage(), 0, 255), 'seconds' => round(microtime(true) - $t, 1)]);
            throw $e;
        }
        $secs = round(microtime(true) - $t, 1);
        $this->db->table($this->table)->insert($log + ['ok' => 1, 'prompt_tokens' => $r['prompt_tokens'], 'completion_tokens' => $r['completion_tokens'], 'seconds' => $secs]);

        // Normalise: every app once, in our order, with safe values.
        $byKey = [];
        foreach ((array) ($r['data']['clients'] ?? []) as $c) {
            if (is_array($c) && isset($c['key'])) {
                $byKey[strtolower((string) $c['key'])] = $c;
            }
        }
        // An AI check is not deterministic: the same HTML can get a different "maybe" each run, which made
        // check → fix → check never settle. So an issue only counts when its quoted evidence really is in
        // the HTML and it is not a guess; anything else is shown as "possible", without a fix button.
        $norm = static fn ($s) => strtolower(preg_replace('/\s+/', ' ', html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8')));
        $hayNorm = $norm($html);
        $hasDarkCss = preg_match('/prefers-color-scheme\s*:\s*dark/i', $html) && preg_match('/<meta[^>]+name=["\']color-scheme["\']/i', $html);
        $out = [];
        foreach ($checkClients as $k => $name) {
            $c = $byKey[$k] ?? [];
            $rating = in_array($c['rating'] ?? '', ['good', 'minor', 'problems'], true) ? $c['rating'] : 'good';
            $issues = [];
            $possible = [];
            foreach ((array) ($c['issues'] ?? []) as $i) {
                if (!is_array($i) || trim((string) ($i['problem'] ?? '')) === '') {
                    continue;
                }
                $problem = (string) $i['problem'];
                $ev = trim((string) ($i['evidence'] ?? ''));
                $proved = mb_strlen($ev) >= 6 && strpos($hayNorm, $norm($ev)) !== false;
                $guess = (bool) preg_match('/\b(may|might|could|possibly|potentially)\b/i', $problem);
                if ($k === 'dark_mode') { // decided by code below, not by the AI
                    if ($hasDarkCss || !$guess) {
                        $possible[] = 'Possible (not certain): ' . $problem;
                    }
                    continue;
                }
                if ($proved && !$guess) {
                    $issues[] = ['problem' => $problem, 'where' => (string) ($i['where'] ?? ''), 'fix' => (string) ($i['fix'] ?? '')];
                } else {
                    $possible[] = 'Possible (not certain): ' . $problem;
                }
            }
            if ($k === 'dark_mode' && !$hasDarkCss) {
                // Fact, not opinion: without these, apps invert colours on their own and results vary.
                $issues[] = ['problem' => 'No dark-mode support: the email has no color-scheme meta tag and no @media (prefers-color-scheme: dark) CSS, so each app recolours it its own way.',
                             'where' => '<head> and the main sections', 'fix' => 'Add dark-mode support: color-scheme meta tags, a prefers-color-scheme: dark block and [data-ogsc]/[data-ogsb] rules for Outlook.com.'];
            }
            $expected = $possible;
            foreach ((array) ($c['expected'] ?? []) as $x) {
                if (is_string($x) && trim($x) !== '') {
                    $expected[] = trim($x);
                }
            }
            // Rating comes from fixable issues only; harmless, expected differences never make an app "minor".
            $out[] = ['key' => $k, 'name' => $name, 'rating' => $issues ? ($rating === 'good' ? 'minor' : $rating) : 'good', 'issues' => $issues, 'expected' => $expected];
        }
        $spelling = [];
        foreach ((array) ($r['data']['spelling'] ?? []) as $s) {
            $o = is_array($s) ? trim((string) ($s['original'] ?? '')) : '';
            $n = is_array($s) ? trim((string) ($s['corrected'] ?? '')) : '';
            if ($o !== '' && $n !== '' && $o !== $n) {
                $spelling[] = ['original' => $o, 'corrected' => $n, 'where' => (string) ($s['where'] ?? '')];
            }
        }
        return ['summary' => trim((string) ($r['data']['summary'] ?? '')), 'clients' => $out, 'spelling' => $spelling,
                'tokens_in' => $r['prompt_tokens'], 'tokens_out' => $r['completion_tokens'], 'seconds' => $secs, 'model' => $ai->model()];
    }

    /**
     * Screen size of a phone / tablet / computer by its name, for the "Add a device" dialog:
     * the browser viewport in CSS pixels (what the email layout sees), not the hardware resolution.
     * The AI answers from what it knows about the model; the user checks it before adding.
     * @return array{found:bool, name:string, width:int, height:int, type:string, confidence:string, note:string}
     */
    public function deviceSize(string $name, ?int $by): array
    {
        $ai = new Nl_openai();
        if (!$ai->isConfigured()) {
            throw new \RuntimeException('The AI assistant is not connected (nl.openai.key missing in .env).');
        }
        $name = trim(mb_substr(mb_scrub(strip_tags($name), 'UTF-8'), 0, 80));
        if ($name === '') {
            throw new \RuntimeException('Type the device name first, e.g. "Vivo V29" or "Samsung Galaxy A35".');
        }
        $system = <<<TXT
You give the browser viewport size of devices, in CSS pixels (device-independent pixels) in portrait —
the value of window.innerWidth × window.innerHeight-ish screen size used for responsive design, e.g. iPhone 15 = 393 × 852,
Samsung Galaxy S23 = 360 × 780, Pixel 8 = 412 × 915. NOT the hardware resolution (e.g. 1080 × 2400).
If you know the exact model, use it. If the name is unclear or the model does not exist, say so and give the closest real model's size.
Return ONLY JSON: {"found": true|false, "name": "official model name", "width": 0, "height": 0, "type": "phone|tablet|desktop",
"confidence": "high|medium|low", "note": "one short sentence, e.g. which model you used"}
TXT;
        $t = microtime(true);
        $log = ['campaign_id' => null, 'mode' => 'device', 'model' => $ai->model(), 'created_by' => $by, 'insert_on' => date('Y-m-d H:i:s')];
        try {
            $r = $ai->json([['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => 'Device: ' . $name]], 2000, 60);
        } catch (\Throwable $e) {
            $this->db->table($this->table)->insert($log + ['ok' => 0, 'error' => mb_substr($e->getMessage(), 0, 255), 'seconds' => round(microtime(true) - $t, 1)]);
            throw $e;
        }
        $this->db->table($this->table)->insert($log + ['ok' => 1, 'prompt_tokens' => $r['prompt_tokens'], 'completion_tokens' => $r['completion_tokens'], 'seconds' => round(microtime(true) - $t, 1)]);

        $d = $r['data'];
        $w = (int) ($d['width'] ?? 0);
        $h = (int) ($d['height'] ?? 0);
        if ($w > $h) { // always portrait
            [$w, $h] = [$h, $w];
        }
        if ($w < 240 || $w > 2560 || $h < 300 || $h > 2000) {
            return ['found' => false, 'name' => $name, 'width' => 0, 'height' => 0, 'type' => 'phone', 'confidence' => 'low',
                    'note' => 'No reliable size found for this name — please enter it yourself.'];
        }
        $type = in_array($d['type'] ?? '', ['phone', 'tablet', 'desktop'], true) ? $d['type'] : ($w < 600 ? 'phone' : ($w < 1100 ? 'tablet' : 'desktop'));
        return [
            'found' => !empty($d['found']), 'name' => mb_substr(trim(strip_tags((string) ($d['name'] ?? ''))) ?: $name, 0, 60),
            'width' => $w, 'height' => $h, 'type' => $type,
            'confidence' => in_array($d['confidence'] ?? '', ['high', 'medium', 'low'], true) ? $d['confidence'] : 'low',
            'note' => mb_substr(trim((string) ($d['note'] ?? '')), 0, 200),
        ];
    }

    /**
     * Fixes that were asked for in $instruction but cannot be found in $html (checked with simple, reliable
     * markers). Only kinds we can verify are checked; everything else is trusted to the model.
     */
    private static function missingFixes(string $instruction, string $html): array
    {
        $out = [];
        if (preg_match('/dark[\s-]*mode/i', $instruction)
            && !(preg_match('/prefers-color-scheme\s*:\s*dark/i', $html) && preg_match('/<meta[^>]+name=["\']color-scheme["\']/i', $html))) {
            $out[] = 'Dark-mode support: <meta name="color-scheme" content="light dark">, <meta name="supported-color-schemes" content="light dark">, '
                . ':root{color-scheme:light dark}, an @media (prefers-color-scheme: dark){…} block with dark backgrounds + light text for the page, '
                . 'content panels, cards, headings, text, links and buttons (via classes), and matching [data-ogsc] / [data-ogsb] rules for Outlook.com.';
        }
        if (preg_match('/\bVML\b|bulletproof|v:roundrect/i', $instruction) && !preg_match('/v:roundrect/i', $html)) {
            $out[] = 'Bulletproof Outlook buttons: each button as <!--[if mso]><v:roundrect …>…</v:roundrect><![endif]--> plus <!--[if !mso]><!--> the normal link <!--<![endif]-->.';
        }
        return $out;
    }

    /** Usage this calendar month: requests, tokens in/out, and an estimate when prices are set in .env. */
    public function monthUsage(): array
    {
        if (!$this->db->tableExists($this->table)) {
            return ['requests' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'cost' => null];
        }
        $r = $this->db->table($this->table)
            ->select('COUNT(*) AS requests, COALESCE(SUM(prompt_tokens), 0) AS tin, COALESCE(SUM(completion_tokens), 0) AS tout')
            ->where('insert_on >=', date('Y-m-01 00:00:00'))->get()->getRowArray();
        $pin = (float) env('nl.openai.price_in', 0);   // USD per 1M input tokens
        $pout = (float) env('nl.openai.price_out', 0); // USD per 1M output tokens
        return [
            'requests' => (int) $r['requests'], 'tokens_in' => (int) $r['tin'], 'tokens_out' => (int) $r['tout'],
            'cost' => ($pin > 0 || $pout > 0) ? round(($r['tin'] * $pin + $r['tout'] * $pout) / 1000000, 2) : null,
        ];
    }

    // Earlier newsletters that can serve as the design reference (newest first).
    public function styleOptions(?int $exceptId): array
    {
        $b = $this->db->table('tbl_nl_campaign')->select('id, name, status')->where('html_body IS NOT NULL')->where('html_body !=', '');
        if ($exceptId) {
            $b->where('id !=', $exceptId);
        }
        return $b->orderBy('id', 'desc')->limit(30)->get()->getResultArray();
    }
}
