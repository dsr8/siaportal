<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

// Import runs (one row per uploaded file) and their skipped/error rows.
class Nl_import_model extends Model
{
    protected $table      = 'tbl_nl_import';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public function start(array $data): int
    {
        $data['insert_on'] = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert($data);
        return (int) $this->db->insertID();
    }

    public function finish(int $id, array $counts, array $issues): void
    {
        $this->db->table($this->table)->where('id', $id)->update([
            'processed'  => $counts['processed'],
            'added'      => $counts['added'],
            'updated'    => $counts['updated'],
            'duplicates' => $counts['duplicates'],
            'invalid'    => $counts['invalid'],
            'blocked'    => $counts['blocked'],
        ]);
        foreach (array_chunk($issues, 500) as $chunk) {
            $this->db->table('tbl_nl_import_issue')->insertBatch(array_map(static fn ($i) => [
                'import_id' => $id,
                'row_no'    => (int) $i[0],
                'email'     => mb_substr((string) $i[1], 0, 255),
                'issue'     => $i[2],
                'detail'    => mb_substr((string) $i[3], 0, 255),
                'raw_data'  => json_encode($i[4], JSON_UNESCAPED_UNICODE),
            ], $chunk));
        }
    }

    public function getOne(int $id): ?array
    {
        $row = $this->db->table($this->table . ' i')->select('i.*, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')->where('i.id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    public function getRecent(int $limit = 20): array
    {
        return $this->db->table($this->table . ' i')->select('i.*, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')
            ->orderBy('i.id', 'desc')->limit($limit)->get()->getResultArray();
    }

    public function getIssues(int $importId): array
    {
        return $this->db->table('tbl_nl_import_issue')->where('import_id', $importId)
            ->orderBy('row_no', 'asc')->get()->getResultArray();
    }

    public function getIssuePreview(int $importId, int $limit = 50): array
    {
        return $this->db->table('tbl_nl_import_issue')->where('import_id', $importId)
            ->orderBy('row_no', 'asc')->limit($limit)->get()->getResultArray();
    }
}
