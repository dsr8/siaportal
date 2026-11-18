<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

// Newsletter campaigns. Phase 3 (writer + SES sending) writes the rows and counters;
// the dashboard only reads them.
class Nl_campaign_model extends Model
{
    protected $table      = 'tbl_nl_campaign';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    // Last sent campaigns with open / click rates worked out (rate base = delivered, else recipients).
    public function getLastSent(int $limit = 3): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }
        $rows = $this->db->table($this->table)
            ->select('id, name, subject, status, sent_at, recipients, delivered, unique_opens, unique_clicks, conversions')
            ->where('status', 'sent')
            ->orderBy('sent_at', 'desc')
            ->limit($limit)
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $base = (int) $r['delivered'] > 0 ? (int) $r['delivered'] : (int) $r['recipients'];
            $r['open_rate']  = $base > 0 ? round($r['unique_opens'] * 100 / $base, 2) : 0;
            $r['click_rate'] = $base > 0 ? round($r['unique_clicks'] * 100 / $base, 2) : 0;
        }
        return $rows;
    }
}
