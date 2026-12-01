<?php
namespace App\Libraries\send_news_latter;

/**
 * Newsletter image library: images uploaded on the newsletter page are stored in
 * assets/newsletter_images/ (inside the web root), so every email app can load them
 * from a permanent public URL. No database table: the folder itself is the library.
 *
 * Images are never deleted from here: a sent newsletter keeps pointing at its images.
 */
class Nl_image_store
{
    public const DIR = 'assets/newsletter_images/';
    public const MAX_BYTES = 5242880; // 5 MB
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    public static function path(): string
    {
        return FCPATH . self::DIR;
    }

    /** Creates the folder and its .htaccess (only images are served from it, never scripts). */
    private static function ensureDir(): void
    {
        $dir = self::path();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_file($dir . '.htaccess')) {
            @file_put_contents($dir . '.htaccess', "Options -Indexes\n<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|pl|py|cgi|sh|html?|svg|js)$\">\n    Require all denied\n</FilesMatch>\n");
        }
        if (!is_file($dir . 'index.html')) {
            @file_put_contents($dir . 'index.html', '');
        }
    }

    /**
     * Stores one uploaded image. $tmp = the uploaded temp file, $clientName = its original name.
     * Returns the image info, or a string with the reason it was refused.
     */
    public static function store(string $tmp, string $clientName, int $size)
    {
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return '"' . $clientName . '" is bigger than 5 MB — make it smaller (newsletter images should be under 1 MB).';
        }
        $info = @getimagesize($tmp);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            return '"' . $clientName . '" is not a JPG, PNG, GIF or WebP image.';
        }
        self::ensureDir();
        $base = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo($clientName, PATHINFO_FILENAME)));
        $base = trim(substr(trim($base, '-'), 0, 40), '-') ?: 'image';
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '-' . $base . '.' . self::TYPES[$info[2]];
        if (!@move_uploaded_file($tmp, self::path() . $name) && !@rename($tmp, self::path() . $name)) {
            return 'Could not save "' . $clientName . '" on the server (folder ' . self::DIR . ' is not writable).';
        }
        @chmod(self::path() . $name, 0644);
        return self::info($name);
    }

    /**
     * Stores every image inside a .zip (folders inside the zip are fine; other files are skipped).
     * Each entry is checked like a normal upload. Returns [saved images, error strings].
     */
    public static function storeZip(string $zipPath, string $zipName): array
    {
        if (!class_exists('ZipArchive')) {
            return [[], ['"' . $zipName . '": the server cannot open .zip files (PHP zip extension missing) — upload the images themselves.']];
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [[], ['"' . $zipName . '" is not a valid .zip file.']];
        }
        $saved = [];
        $errors = [];
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $entry = (string) ($st['name'] ?? '');
            $base = basename(str_replace('\\', '/', $entry));
            // skip folders, Mac/Windows junk and anything that is not named like an image
            if ($base === '' || substr($entry, -1) === '/' || strpos($entry, '__MACOSX/') !== false || $base[0] === '.'
                || !preg_match('/\.(jpe?g|png|gif|webp)$/i', $base)) {
                continue;
            }
            if (++$count > 200) {
                $errors[] = 'Only the first 200 images of the zip were uploaded.';
                break;
            }
            if ((int) $st['size'] > self::MAX_BYTES) {
                $errors[] = '"' . $base . '" is bigger than 5 MB — skipped.';
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'nlimg');
            $data = $zip->getFromIndex($i, self::MAX_BYTES + 1);
            if ($data === false || strlen($data) > self::MAX_BYTES) {
                @unlink($tmp);
                $errors[] = '"' . $base . '" could not be read from the zip.';
                continue;
            }
            file_put_contents($tmp, $data);
            $r = self::store($tmp, $base, strlen($data));
            @unlink($tmp);
            if (is_string($r)) {
                $errors[] = $r;
            } else {
                $saved[] = $r;
            }
        }
        $zip->close();
        if (!$count) {
            $errors[] = '"' . $zipName . '" has no JPG, PNG, GIF or WebP images inside.';
        }
        return [$saved, $errors];
    }

    /** Newest first. */
    public static function all(int $limit = 300): array
    {
        $files = glob(self::path() . '*.{jpg,png,gif,webp}', GLOB_BRACE) ?: [];
        usort($files, static function ($a, $b) { return filemtime($b) <=> filemtime($a); });
        return array_map(static function ($f) { return self::info(basename($f)); }, array_slice($files, 0, $limit));
    }

    private static function info(string $name): array
    {
        $file = self::path() . $name;
        $dim  = @getimagesize($file) ?: [0, 0];
        // Show the original name without the date-random prefix.
        $label = preg_replace('/^\d{8}-\d{6}-[a-f0-9]{6}-/', '', $name);
        return [
            'name'   => $name,
            'label'  => $label,
            'url'    => base_url(self::DIR . $name),
            'width'  => (int) $dim[0],
            'height' => (int) $dim[1],
            'size'   => (int) @filesize($file),
            'date'   => date('d M Y', (int) @filemtime($file)),
        ];
    }
}
