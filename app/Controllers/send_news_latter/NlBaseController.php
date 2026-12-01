<?php namespace App\Controllers\send_news_latter;

use App\Controllers\BaseController;
use App\Libraries\send_news_latter\Nl_access;

// Shared bits for the Send Newsletter module. Written to run on both the live CI 4.0.x
// and the local CI 4.7 (no $request->is(), lower-cased getMethod()).
abstract class NlBaseController extends BaseController
{
    // Only mkj@ (.env nl.allowed_user_ids) and the newsletter-only login — see Nl_access.
    protected function isAuthorized(): bool
    {
        return Nl_access::canUse();
    }

    protected function isPost(): bool
    {
        return strtolower((string) $this->request->getMethod()) === 'post';
    }

    protected function userId(): ?int
    {
        $id = session()->get('id');
        return $id ? (int) $id : null;
    }

    protected function toLogin()
    {
        if (Nl_access::isTeamLogin()) {
            // a CRM team member without newsletter access: back to the CRM, no newsletter page
            return redirect()->to(base_url('Siaportal/dashboard'));
        }
        return redirect()->to(base_url('newsletter/login'));
    }

    // Stops Excel from running a cell as a formula (CSV injection): a value starting with
    // = + - @ tab or CR gets a leading apostrophe. Plain numbers / phone numbers like
    // "+91 98765 43210" or "-5" cannot do anything as formulas, so they are left unchanged.
    protected function csvSafe($v)
    {
        if (!is_string($v) || $v === '' || strpos("=+-@\t\r", $v[0]) === false) {
            return $v;
        }
        if (preg_match('/^[+-]?[\d\s().\/-]+$/', $v)) {
            return $v;
        }
        return "'" . $v;
    }

    // Streams rows as a UTF-8 CSV (with BOM so Excel shows accents correctly).
    protected function csvDownload(string $fileName, array $header, iterable $rows)
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $header, ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($fh, array_map([$this, 'csvSafe'], (array) $r), ',', '"', '\\');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setBody($csv);
    }
}
