<?php
namespace App\Libraries\send_news_latter;

/**
 * Who may open Send Newsletter (client point 8, 2026-11-24):
 *   1. CRM team logins whose tbl_reg id is in .env nl.allowed_user_ids (default 44 = mkj@siaimmigration.com) —
 *      every other team member no longer sees the menu or the pages;
 *   2. the newsletter-only login(s): tbl_reg.type = 'Newsletter'. They sign in at /newsletter/login and get
 *      session isNewsletterIn only — never isLoggedIn — so every other CRM page keeps refusing them, and the
 *      main CRM login does not let them in either (it only knows Admin / Employee / client / Account).
 */
class Nl_access
{
    public const TYPE = 'Newsletter';

    /** tbl_reg ids of the team logins that may use the newsletter. */
    public static function allowedIds(): array
    {
        $raw = trim((string) env('nl.allowed_user_ids', '44'));
        return array_values(array_filter(array_map('intval', preg_split('/[\s,;]+/', $raw))));
    }

    /** Signed in with the newsletter-only login. */
    public static function isNewsletterOnly(): bool
    {
        return session()->get('isNewsletterIn') == true && session()->get('type') === self::TYPE;
    }

    /** Normal CRM login. */
    public static function isTeamLogin(): bool
    {
        return session()->get('isLoggedIn') == true;
    }

    /** May open the newsletter pages (and see the menu). */
    public static function canUse(): bool
    {
        if (self::isNewsletterOnly()) {
            return true;
        }
        return self::isTeamLogin() && in_array((int) session()->get('id'), self::allowedIds(), true);
    }
}
