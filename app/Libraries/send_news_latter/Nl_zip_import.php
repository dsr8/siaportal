<?php
namespace App\Libraries\send_news_latter;

/**
 * Big .zip uploads for the newsletter page.
 *
 * 1. The browser sends the file in small pieces (chunks), so the hosting's upload limit
 *    (live: upload_max_filesize = 2M) never applies to the whole file. Pieces are joined in
 *    writable/nl_uploads/{upload id}.part.
 * 2. Then the joined zip is used either as an image library upload, or as a complete newsletter
 *    package (HTML + images + subject/preheader text) that fills the newsletter form.
 */
class Nl_zip_import
{
    public const MAX_BYTES = 104857600; // 100 MB per zip
    private const MAX_HTML = 3145728;   // 3 MB

    private static function dir(): string
    {
        return WRITEPATH . 'nl_uploads/';
    }

    public static function partFile(string $id): string
    {
        return self::dir() . $id . '.part';
    }

    /**
     * Appends chunk number $index (0-based) to the upload. Chunks must arrive in order.
     * Returns null when fine, or an error string.
     */
    public static function addChunk(string $id, int $index, string $chunkTmp, int $by): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            return 'Bad upload id.';
        }
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $meta = $dir . $id . '.json';
        if ($index === 0) {
            foreach (glob($dir . '*') ?: [] as $old) { // pieces of uploads that never finished
                if (filemtime($old) < time() - 86400) {
                    @unlink($old);
                }
            }
            @unlink(self::partFile($id));
            file_put_contents($meta, json_encode(['by' => $by, 'next' => 0]));
        }
        $m = is_file($meta) ? json_decode((string) file_get_contents($meta), true) : null;
        if (!is_array($m) || (int) $m['by'] !== $by) {
            return 'Upload not found — start it again.';
        }
        if ((int) $m['next'] !== $index) {
            return 'Upload pieces arrived out of order — start it again.';
        }
        clearstatcache();
        $size = is_file(self::partFile($id)) ? filesize(self::partFile($id)) : 0;
        if ($size + filesize($chunkTmp) > self::MAX_BYTES) {
            return 'The zip is bigger than 100 MB.';
        }
        if (file_put_contents(self::partFile($id), file_get_contents($chunkTmp), FILE_APPEND | LOCK_EX) === false) {
            return 'Could not save the upload on the server (writable/ folder).';
        }
        $m['next'] = $index + 1;
        file_put_contents($meta, json_encode($m));
        return null;
    }

    /** The joined zip of a finished upload by $by, or null. */
    public static function finished(string $id, int $by): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            return null;
        }
        $meta = self::dir() . $id . '.json';
        $m = is_file($meta) ? json_decode((string) file_get_contents($meta), true) : null;
        return is_array($m) && (int) $m['by'] === $by && is_file(self::partFile($id)) ? self::partFile($id) : null;
    }

    public static function cleanup(string $id): void
    {
        @unlink(self::partFile($id));
        @unlink(self::dir() . $id . '.json');
    }

    /**
     * "Download package": the newsletter as a .zip — newsletter.html (sendable, image links as they are),
     * newsletter_offline.html + images/ (our library images copied in, opens without internet),
     * subject_and_preheader.txt and README.txt. Returns the temp zip path (caller deletes it).
     */
    public static function buildPackage(string $html, string $subject, string $preheader, string $name): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nlexp');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the zip.');
        }
        $base = rtrim(base_url(Nl_image_store::DIR), '/') . '/';
        $added = [];
        $offline = preg_replace_callback('/(<img\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']+)\2/i', static function ($m) use ($zip, $base, &$added) {
            $src = html_entity_decode($m[3], ENT_QUOTES, 'UTF-8');
            $rel = strpos($src, $base) === 0 ? substr($src, strlen($base)) : '';
            if ($rel === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $rel) || !is_file(Nl_image_store::path() . $rel)) {
                return $m[0]; // not one of our library images — keep the link
            }
            if (!isset($added[$rel])) {
                $zip->addFile(Nl_image_store::path() . $rel, 'images/' . $rel);
                $added[$rel] = true;
            }
            return $m[1] . $m[2] . 'images/' . $rel . $m[2];
        }, $html);
        $zip->addFromString('newsletter.html', $html);
        $zip->addFromString('newsletter_offline.html', $offline);
        $zip->addFromString('subject_and_preheader.txt', "Name: {$name}\r\nSubject: {$subject}\r\nPreheader: {$preheader}\r\n");
        $zip->addFromString('README.txt', "Sia Immigration newsletter package — " . date('d M Y') . "\r\n\r\n"
            . "newsletter.html          the email itself (image links point to our server, ready to send)\r\n"
            . "newsletter_offline.html  same email with the images from images/ — opens without internet\r\n"
            . "images/                  the " . count($added) . " images from our image library used in it\r\n"
            . "subject_and_preheader.txt\r\n\r\n"
            . "To edit it again: New newsletter > Import newsletter package (.zip) with this file.\r\n");
        $zip->close();
        return $tmp;
    }

    /** Same name rule as the stored image names and the page's "match by file name": extension ignored. */
    public static function key(string $name): string
    {
        $name = rawurldecode(basename(str_replace('\\', '/', (string) strtok($name, '?#'))));
        $base = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo($name, PATHINFO_FILENAME)));
        $base = trim(substr(trim($base, '-'), 0, 40), '-');
        return $base !== '' ? $base : 'image';
    }

    /**
     * Newsletter package: finds the sendable HTML, uploads the images it uses (matched by file
     * name inside the zip), puts their real links into the HTML, and reads subject + preheader
     * from a text file whose name contains "subject". Images the HTML does not use are skipped.
     */
    public static function importPackage(string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'The server cannot open .zip files (PHP zip extension missing).'];
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'This is not a valid .zip file.'];
        }
        $htmls = [];
        $images = []; // key => [index, name, in assets folder?]
        $subjectIdx = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $path = str_replace('\\', '/', (string) $st['name']);
            $base = basename($path);
            if ($base === '' || substr($path, -1) === '/' || strpos($path, '__MACOSX/') !== false || $base[0] === '.') {
                continue;
            }
            if (preg_match('/\.html?$/i', $base) && (int) $st['size'] <= self::MAX_HTML) {
                $htmls[] = ['i' => $i, 'name' => $base];
            } elseif (preg_match('/\.(jpe?g|png|gif|webp)$/i', $base)) {
                $k = self::key($base);
                $inAssets = (bool) preg_match('#(^|/)assets/#i', $path);
                // the same name twice (e.g. an original_reference copy): prefer the one in assets/
                if (!isset($images[$k]) || ($inAssets && !$images[$k]['assets'])) {
                    $images[$k] = ['i' => $i, 'name' => $base, 'assets' => $inAssets, 'size' => (int) $st['size']];
                }
            } elseif (preg_match('/subject/i', $base) && preg_match('/\.txt$/i', $base) && $subjectIdx === null) {
                $subjectIdx = $i;
            }
        }
        if (!$htmls) {
            $zip->close();
            return ['ok' => false, 'error' => 'No .html newsletter file was found in the zip.'];
        }
        // The sendable template, not the offline preview: a name with "template" wins, "preview" loses.
        usort($htmls, static function ($a, $b) {
            $score = static function ($n) {
                return (preg_match('/template/i', $n) ? 10 : 0) - (preg_match('/preview|offline/i', $n) ? 10 : 0) - (preg_match('/\(\d+\)/', $n) ? 1 : 0);
            };
            return $score($b['name']) <=> $score($a['name']);
        });
        $htmlName = $htmls[0]['name'];
        $html = (string) $zip->getFromIndex($htmls[0]['i'], self::MAX_HTML);
        if (substr($html, 0, 3) === "\xEF\xBB\xBF") {
            $html = substr($html, 3);
        }

        $uploaded = [];
        $missing = [];
        $errors = [];
        $done = []; // key => url
        $html = preg_replace_callback('/(<img\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']*)\2/i', static function ($m) use ($zip, $images, &$done, &$uploaded, &$missing, &$errors) {
            $src = html_entity_decode($m[3], ENT_QUOTES, 'UTF-8');
            $k = self::key($src);
            if (strpos($src, base_url(Nl_image_store::DIR)) === 0) {
                return $m[0]; // already one of our library images (a package downloaded from here)
            }
            if (preg_match('#^https?://#i', $src) && !preg_match('#UPLOAD-YOUR|your-public|example\.com#i', $src) && !isset($images[$k])) {
                return $m[0]; // a real link that is not in the zip (e.g. the original logos) stays as it is
            }
            if (!isset($done[$k])) {
                if (!isset($images[$k])) {
                    $missing[$src] = true;
                    return $m[0];
                }
                $img = $images[$k];
                if ($img['size'] > Nl_image_store::MAX_BYTES) {
                    $errors[] = '"' . $img['name'] . '" is bigger than 5 MB — not uploaded.';
                    $done[$k] = null;
                } else {
                    $data = $zip->getFromIndex($img['i'], Nl_image_store::MAX_BYTES + 1);
                    $tmp = tempnam(sys_get_temp_dir(), 'nlpkg');
                    file_put_contents($tmp, (string) $data);
                    $r = Nl_image_store::store($tmp, $img['name'], strlen((string) $data));
                    @unlink($tmp);
                    if (is_string($r)) {
                        $errors[] = $r;
                        $done[$k] = null;
                    } else {
                        $uploaded[] = $r;
                        $done[$k] = $r['url'];
                    }
                }
            }
            return $done[$k] ? $m[1] . $m[2] . htmlspecialchars($done[$k], ENT_QUOTES, 'UTF-8') . $m[2] : $m[0];
        }, $html);

        $subject = $preheader = '';
        if ($subjectIdx !== null) {
            $txt = (string) $zip->getFromIndex($subjectIdx, 20000);
            if (preg_match('/^\s*(?:recommended\s+)?subject(?:\s+line)?\s*:\s*(.+)$/im', $txt, $s)) {
                $subject = trim($s[1]);
            }
            if (preg_match('/^\s*(?:recommended\s+)?preheader\s*:\s*(.+)$/im', $txt, $p)) {
                $preheader = trim($p[1]);
            }
        }
        if ($preheader === '' && preg_match('/<div[^>]*display\s*:\s*none[^>]*>([^<]{10,300})</i', $html, $p)) {
            $preheader = trim(html_entity_decode($p[1], ENT_QUOTES, 'UTF-8'));
        }
        $title = preg_match('/<title[^>]*>([^<]*)<\/title>/i', $html, $t) ? trim(html_entity_decode($t[1], ENT_QUOTES, 'UTF-8')) : '';
        $zip->close();

        return [
            'ok' => true, 'html' => $html, 'html_file' => $htmlName, 'subject' => $subject, 'preheader' => $preheader,
            'title' => $title, 'images' => $uploaded, 'missing' => array_keys($missing), 'errors' => $errors,
        ];
    }
}
