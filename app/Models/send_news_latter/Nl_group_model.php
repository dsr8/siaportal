<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

class Nl_group_model extends Model
{
    protected $table      = 'tbl_nl_group';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    // All groups with their contact counts (total + subscribed).
    public function getAllWithCounts(): array
    {
        return $this->db->table($this->table . ' g')
            ->select("g.*, COUNT(cg.contact_id) AS total, SUM(CASE WHEN c.status = 'subscribed' THEN 1 ELSE 0 END) AS subscribed")
            ->join('tbl_nl_contact_group cg', 'cg.group_id = g.id', 'left')
            ->join('tbl_nl_contact c', 'c.id = cg.contact_id', 'left')
            ->groupBy('g.id')->orderBy('g.name', 'asc')->get()->getResultArray();
    }

    public function getOptions(): array
    {
        return $this->db->table($this->table)->select('id, name')->orderBy('name', 'asc')->get()->getResultArray();
    }

    // Returns [ok, message|id]. Names are unique (case-insensitive by the table collation).
    public function saveGroup(?int $id, string $name, ?string $description): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            return [false, 'Group name is required (max 150 characters).'];
        }
        $dupe = $this->db->table($this->table)->where('name', $name)->get()->getRowArray();
        if ($dupe && (int) $dupe['id'] !== (int) $id) {
            return [false, 'A group with this name already exists.'];
        }
        $data = ['name' => $name, 'description' => trim((string) $description) ?: null];
        if ($id) {
            $this->db->table($this->table)->where('id', $id)->update($data);
            return [true, $id];
        }
        $data['insert_on'] = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert($data);
        return [true, (int) $this->db->insertID()];
    }

    // Find by name or create — used by the import screen's "new group" box.
    public function findOrCreate(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $row = $this->db->table($this->table)->where('name', $name)->get()->getRowArray();
        if ($row) {
            return (int) $row['id'];
        }
        [$ok, $id] = $this->saveGroup(null, $name, null);
        return $ok ? (int) $id : null;
    }

    // Removes the group and its memberships; contacts themselves stay.
    public function deleteGroup(int $id): bool
    {
        if (!$this->db->table($this->table)->where('id', $id)->countAllResults()) {
            return false;
        }
        $this->db->transStart();
        $this->db->table('tbl_nl_contact_group')->where('group_id', $id)->delete();
        $this->db->table($this->table)->where('id', $id)->delete();
        $this->db->transComplete();
        return $this->db->transStatus();
    }
}
