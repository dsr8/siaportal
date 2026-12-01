<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Devices and email apps the team adds to the "Preview on devices & email apps" window.
 * A device = name + screen size + type. An app = name + header colour + which built-in app it
 * renders like (its CSS rules are simulated with that engine). Shared by all users.
 */
class Nl_preview_model extends Model
{
    protected $table      = 'tbl_nl_preview_target';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public const DEVICE_TYPES = ['phone' => 'Phone', 'tablet' => 'Tablet', 'desktop' => 'Computer'];
    public const ENGINES = [
        'apple' => 'Apple Mail / WebKit (full CSS support)', 'gmail' => 'Gmail rules', 'yahoo' => 'Yahoo Mail rules',
        'outlookcom' => 'Outlook.com / Outlook app rules', 'outlook' => 'Outlook for Windows (Word engine)', 'plain' => 'Plain browser',
    ];

    // Ready-made choices for the "Add" dialogs. Sizes are viewport (CSS) pixels, approximate — they can be edited.
    public const DEVICE_PRESETS = [
        'Samsung' => [
            ['Samsung Galaxy S24', 384, 832], ['Samsung Galaxy S24 Ultra', 384, 832], ['Samsung Galaxy S23 Ultra', 384, 824],
            ['Samsung Galaxy S22', 360, 780], ['Samsung Galaxy S21', 360, 800], ['Samsung Galaxy A55 / A54', 384, 854],
            ['Samsung Galaxy A15 / A14', 384, 854], ['Samsung Galaxy A51 / A71', 412, 914], ['Samsung Galaxy Z Flip 5', 412, 919],
            ['Samsung Galaxy Z Fold 5 (folded)', 344, 882], ['Samsung Galaxy Z Fold 5 (open)', 690, 829], ['Samsung Galaxy Tab S9', 800, 1280],
        ],
        'Apple' => [
            ['iPhone 16', 393, 852], ['iPhone 16 Pro', 402, 874], ['iPhone 16 Pro Max', 440, 956], ['iPhone 13 mini / 12 mini', 375, 812],
            ['iPhone 11 / XR', 414, 896], ['iPhone 8 Plus', 414, 736], ['iPad Air 11"', 820, 1180], ['iPad Pro 13"', 1032, 1376],
        ],
        'Google & others' => [
            ['Google Pixel 9', 412, 923], ['Google Pixel 7', 412, 915], ['OnePlus 12', 412, 919], ['Xiaomi Redmi Note 13', 393, 873],
            ['Motorola Moto G', 412, 915],
        ],
        'Computers' => [
            ['MacBook Air 13"', 1280, 832], ['Small laptop', 1280, 720], ['Full HD monitor', 1920, 1080],
        ],
    ];
    // [name, renders like, header colour]
    public const APP_PRESETS = [
        ['Hotmail / Outlook.com (web)', 'outlookcom', '#0f6cbd'], ['Outlook app (iPhone / Android)', 'outlookcom', '#0f6cbd'],
        ['Windows Mail / Outlook 2016–2021', 'outlook', '#0f6cbd'], ['Samsung Email', 'apple', '#1259c3'],
        ['AOL Mail', 'yahoo', '#39394d'], ['iCloud Mail', 'apple', '#3693f3'], ['Gmail app with Hotmail / Yahoo account', 'gmail', '#ffffff'],
        ['Thunderbird', 'apple', '#1f6feb'], ['Proton Mail', 'apple', '#6d4aff'], ['Zoho Mail', 'apple', '#e42527'],
        ['GMX / Web.de', 'yahoo', '#1c449b'],
    ];

    public function getAll(): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }
        return $this->db->table($this->table)->select('id, kind, name, width, height, device_type, engine, color')
            ->orderBy('kind')->orderBy('name')->get()->getResultArray();
    }

    /** Returns [true, row] or [false, message]. */
    public function add(array $in, ?int $by): array
    {
        $kind = ($in['kind'] ?? '') === 'app' ? 'app' : 'device';
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($in['name'] ?? ''))));
        if ($name === '' || mb_strlen($name) > 60) {
            return [false, 'Give it a name (up to 60 characters).'];
        }
        if ($this->db->table($this->table)->where('kind', $kind)->where('name', $name)->countAllResults()) {
            return [false, 'A ' . $kind . ' with this name already exists.'];
        }
        $row = ['kind' => $kind, 'name' => $name, 'created_by' => $by, 'insert_on' => date('Y-m-d H:i:s')];
        if ($kind === 'device') {
            $w = (int) ($in['width'] ?? 0);
            $h = (int) ($in['height'] ?? 0);
            $t = (string) ($in['device_type'] ?? '');
            if ($w < 240 || $w > 2560 || $h < 300 || $h > 2000) {
                return [false, 'Screen size must be 240–2560 px wide and 300–2000 px high (CSS pixels, e.g. iPhone 15 = 393 × 852).'];
            }
            if (!isset(self::DEVICE_TYPES[$t])) {
                $t = $w < 600 ? 'phone' : ($w < 1100 ? 'tablet' : 'desktop');
            }
            $row += ['width' => $w, 'height' => $h, 'device_type' => $t];
        } else {
            $e = (string) ($in['engine'] ?? '');
            $c = strtolower(trim((string) ($in['color'] ?? '')));
            if (!isset(self::ENGINES[$e])) {
                return [false, 'Choose which app it renders like.'];
            }
            $row += ['engine' => $e, 'color' => preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '#1f2430'];
        }
        $this->db->table($this->table)->insert($row);
        $row['id'] = (int) $this->db->insertID();
        unset($row['created_by'], $row['insert_on']);
        return [true, $row];
    }

    public function remove(int $id): bool
    {
        $this->db->table($this->table)->where('id', $id)->delete();
        return $this->db->affectedRows() > 0;
    }
}
