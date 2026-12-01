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
        return $this->db->table($this->table)->select('id, name, is_default')->orderBy('name', 'asc')->get()->getResultArray();
    }

    // The default list (pre-selected for CRM sync and for sending), or null when none is set.
    public function getDefault(): ?array
    {
        $row = $this->db->table($this->table)->select('id, name')->where('is_default', 1)->get()->getRowArray();
        return $row ?: null;
    }

    // Makes $id the only default list.
    public function setDefault(int $id): bool
    {
        if (!$this->db->table($this->table)->where('id', $id)->countAllResults()) {
            return false;
        }
        $this->db->transStart();
        $this->db->table($this->table)->where('is_default', 1)->update(['is_default' => 0]);
        $this->db->table($this->table)->where('id', $id)->update(['is_default' => 1]);
        $this->db->transComplete();
        return $this->db->transStatus();
    }

    // Returns [ok, message|id]. Names are unique (case-insensitive by the table collation).
    public function getOne(int $id): ?array
    {
        $row = $this->db->table($this->table)->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    public function saveGroup(?int $id, string $name, ?string $description, ?int $by = null): array
    {
        $name = preg_replace('/\s+/', ' ', trim($name));
        if ($name === '' || mb_strlen($name) > 150) {
            return [false, 'List name is required (max 150 characters).'];
        }
        $dupe = $this->db->table($this->table)->where('name', $name)->get()->getRowArray();
        if ($dupe && (int) $dupe['id'] !== (int) $id) {
            return [false, 'A list named "' . $dupe['name'] . '" already exists.'];
        }
        $data = ['name' => $name, 'description' => trim((string) $description) ?: null];
        if ($id) {
            $this->db->table($this->table)->where('id', $id)->update($data);
            return [true, $id];
        }
        $data['created_by'] = $by;
        $data['insert_on'] = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert($data);
        return [true, (int) $this->db->insertID()];
    }

    // Find by name or create — used by the import screen's "new group" box.
    public function findOrCreate(string $name, ?int $by = null): ?int
    {
        $name = preg_replace('/\s+/', ' ', trim($name));
        if ($name === '') {
            return null;
        }
        $row = $this->db->table($this->table)->where('name', $name)->get()->getRowArray();
        if ($row) {
            return (int) $row['id'];
        }
        [$ok, $id] = $this->saveGroup(null, $name, null, $by);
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
        $this->db->table('tbl_nl_sync_list')->where('group_id', $id)->delete(); // CRM sync stops adding to it
        $this->db->table($this->table)->where('id', $id)->delete();
        $this->db->transComplete();
        return $this->db->transStatus();
    }
}
