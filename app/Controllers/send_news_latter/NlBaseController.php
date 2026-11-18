<?php namespace App\Controllers\send_news_latter;

use App\Controllers\BaseController;

// Shared bits for the Send Newsletter module. Written to run on both the live CI 4.0.x
// and the local CI 4.7 (no $request->is(), lower-cased getMethod()).
abstract class NlBaseController extends BaseController
{
    protected function isAuthorized(): bool
    {
        return session()->get('isLoggedIn') == true;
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
        return redirect()->to(base_url());
    }

    // Streams rows as a UTF-8 CSV (with BOM so Excel shows accents correctly).
    protected function csvDownload(string $fileName, array $header, iterable $rows)
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $header, ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($fh, $r, ',', '"', '\\');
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
