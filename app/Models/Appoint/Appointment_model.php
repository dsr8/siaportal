<?php
namespace App\Models\Appoint;
use CodeIgniter\Model;

class Appointment_model extends Model
{
    protected $table      = 'tbl_app_appointment';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $allowedFields = [
        'prospect_id', 'client_name', 'client_email', 'client_phone',
        'appointment_date', 'appointment_time', 'service_type', 'appointment_type',
        'consultation_type', 'office_location', 'contact_method',
        'inside_canada', 'existing_client', 'immigration_status',
        'notes', 'status', 'hide', 'assigned_to', 'reminder_sent', 'insert_on', 'update_on'
    ];

    public function isSlotTaken($date, $time, int $excludeId = 0)
    {
        $builder = $this->where('appointment_date', $date)
                        ->where('appointment_time', $time)
                        ->where('status !=', 3);
        if ($excludeId > 0) {
            $builder->where('id !=', $excludeId);
        }
        return $builder->countAllResults() > 0;
    }

    // A team member can't have two appointments within BUFFER_MINUTES of each other,
    // not just at the exact same minute — otherwise a 4:00 booking and a 4:01 booking
    // for the same member would both go through even though they're really the same slot.
    private const BUFFER_MINUTES = 30;

    public function isMemberSlotTaken($date, $time, $member, $excludeId = null)
    {
        $builder = $this->where('appointment_date', $date)
                        ->where('assigned_to', $member)
                        ->where('status !=', 3)
                        ->where('ABS(TIME_TO_SEC(TIMEDIFF(appointment_time, "' . $this->db->escapeString($time) . '"))) <', self::BUFFER_MINUTES * 60);
        if ($excludeId) {
            $builder->where('id !=', (int)$excludeId);
        }
        return $builder->countAllResults() > 0;
    }

    // Prospect/client search for the "Book appointment" picker (name, ID, email or phone).
    // Phone numbers are stored in mixed formats ("778-758-5577 ", "7787585577") with the
    // country code in a separate `cc` column, so the phone match compares digits only:
    // "778 758 5577", "7787585577" and "+1 778-758-5577" all find the same prospect.
    public function searchProspects(string $q, int $limit = 50): array
    {
        $builder = $this->db->table('client_prospect')
            ->select('id, heading, email, number, cc')
            ->groupStart()->where('entery_status', 'prospect')->orWhere('entery_status', 'client')->groupEnd()
            ->groupStart()->where('hide_prospect', null)->orWhere('hide_prospect !=', 1)->groupEnd()
            ->orderBy('id', 'desc')
            ->limit($limit);

        if ($q !== '') {
            $builder->groupStart()
                ->like('heading', $q)
                ->orLike('id', $q)
                ->orLike('number', $q)
                ->orLike('email', $q);

            $digits = preg_replace('/\D+/', '', $q);
            if (strlen($digits) >= 3) {
                $num  = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(IFNULL(number,''),' ',''),'-',''),'(',''),')',''),'.',''),'+','')";
                $like = $this->db->escape('%' . $digits . '%');   // digits only, so no LIKE wildcards inside
                $builder->orWhere("$num LIKE $like", null, false)
                        ->orWhere("CONCAT(IFNULL(cc,''), $num) LIKE $like", null, false);
            }

            $builder->groupEnd();
        }

        return $builder->get()->getResultArray();
    }

    public function getpost()
    {
        return $this->orderBy('id', 'desc')->findAll();
    }

    // Returns appointments for a specific date, optionally filtered by assigned team member.
    public function getByDate($date, $assignedTo = null)
    {
        $builder = $this->where('appointment_date', $date)
                        ->orderBy('appointment_time', 'asc');

        if (!empty($assignedTo)) {
            $builder->where('assigned_to', $assignedTo);
        }

        return $builder->findAll();
    }

    // Returns appointments after a specific date, optionally filtered by assigned team member.
    public function getAfter($date, $assignedTo = null)
    {
        $builder = $this->where('appointment_date >', $date)
                        ->orderBy('appointment_date', 'asc')
                        ->orderBy('appointment_time', 'asc');

        if (!empty($assignedTo)) {
            $builder->where('assigned_to', $assignedTo);
        }

        return $builder->findAll();
    }

    public function getDueForReminder(): array
    {
        $db     = \Config\Database::connect();
        $tz     = new \DateTimeZone('America/Vancouver');
        $now    = (new \DateTime('now', $tz))->format('Y-m-d H:i:s');
        $in5hrs = (new \DateTime('+5 hours', $tz))->format('Y-m-d H:i:s');
        return $db->query(
            "SELECT * FROM tbl_app_appointment WHERE status = 1 AND reminder_sent = 0
             AND CONCAT(appointment_date, ' ', appointment_time) >= ?
             AND CONCAT(appointment_date, ' ', appointment_time) <= ?",
            [$now, $in5hrs]
        )->getResultArray();
    }

    public function getByDateRange($from, $to, $member = '', $service = '')
    {
        $builder = $this->where('appointment_date >=', $from)
                        ->where('appointment_date <=', $to)
                        ->where('status !=', 3)
                        ->orderBy('appointment_time', 'asc');

        if (!empty($member))  $builder->like('assigned_to', $member);
        if (!empty($service)) $builder->like('service_type', $service);

        return $builder->findAll();
    }
}
