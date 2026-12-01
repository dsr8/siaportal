<?php
namespace App\Models\send_news_latter;

use App\Libraries\send_news_latter\Nl_access;
use CodeIgniter\Model;

/** Newsletter-only logins: rows of tbl_reg with type 'Newsletter' (see Nl_access). */
class Nl_login_model extends Model
{
    protected $table      = 'tbl_reg';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    /** The newsletter-only account for this email + password, or null. Other account types are never matched. */
    public function check(string $email, string $password): ?array
    {
        // status 1 = active (as every CRM account); set it to 0 to switch the login off
        $u = $this->db->table($this->table)->where('email', $email)->where('type', Nl_access::TYPE)->where('status', 1)->get()->getRowArray();
        if (!$u) {
            return null;
        }
        return password_verify($password, (string) $u['password']) ? $u : null;
    }
}
