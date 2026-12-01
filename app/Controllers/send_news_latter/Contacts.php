<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_sync_model;

class Contacts extends NlBaseController
{
    private const PER_PAGE_OPTIONS = [25, 50, 100];

    private function filtersFromGet(): array
    {
        $get = $this->request->getGet();
        $date = static function ($v) {
            $v = trim((string) $v);
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        };
        $source = trim((string) ($get['source'] ?? '')) ?: null;
        $f = [
            'q'        => trim((string) ($get['q'] ?? '')) ?: null,
            'status'   => isset(Nl_contact_model::STATUSES[$get['status'] ?? '']) ? $get['status'] : null,
            'group_id' => (int) ($get['group_id'] ?? 0) ?: null,
            'source'   => $source,
            'from'     => $date($get['from'] ?? ''), // date added to the newsletter
            'to'       => $date($get['to'] ?? ''),
        ];
        if ($source === 'crm_all') { // Contact Sync download: every CRM list together
            $f['source']  = null;
            $f['sources'] = array_column(Nl_sync_model::SOURCES, 1);
        }
        return $f;
    }

    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }

        $filters = $this->filtersFromGet();
        $perPage = (int) ($this->request->getGet('per_page') ?? 25);
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25;

        $Contact    = new Nl_contact_model();
        $total      = $Contact->getListTotal($filters);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = max(1, min($totalPages, (int) ($this->request->getGet('page') ?? 1)));

        return view('send_news_latter/contacts', [
            'rows'       => $Contact->getList($filters, $page, $perPage),
            'filters'    => $filters,
            'counts'     => $Contact->getStatusCounts(),
            'sources'    => $Contact->getSources(),
            'groups'     => (new Nl_group_model())->getOptions(),
            'page'       => $page,
            'perPage'    => $perPage,
            'total'      => $total,
            'totalPages' => $totalPages,
        ]);
    }

    public function form($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Contact = new Nl_contact_model();
        $contact = null;
        $groupIds = [];
        if ($id) {
            $contact = $Contact->find((int) $id);
            if (!$contact) {
                return redirect()->to(base_url('newsletter/contacts'))->with('error', 'Contact not found.');
            }
            $groupIds = $Contact->getGroupIds((int) $id);
        }
        return view('send_news_latter/contact_form', [
            'contact'  => $contact,
            'groupIds' => $groupIds,
            'groups'   => (new Nl_group_model())->getOptions(),
        ]);
    }

    public function save()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/contacts'));
        }

        $id   = (int) ($this->request->getPost('id') ?? 0) ?: null;
        $post = $this->request->getPost();
        [$ok, $result] = (new Nl_contact_model())->saveManual($id, $post, (array) ($post['groups'] ?? []), $this->userId());

        if (!$ok) {
            return redirect()->back()->withInput()->with('error', $result);
        }
        return redirect()->to(base_url('newsletter/contacts/view/' . $result))->with('message', 'Contact saved.');
    }

    public function view($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Contact = new Nl_contact_model();
        $contact = $Contact->find((int) $id);
        if (!$contact) {
            return redirect()->to(base_url('newsletter/contacts'))->with('error', 'Contact not found.');
        }
        $groupIds = $Contact->getGroupIds((int) $id);
        $groups   = array_filter((new Nl_group_model())->getOptions(), static fn ($g) => in_array((int) $g['id'], $groupIds, true));

        return view('send_news_latter/contact_view', [
            'contact' => $contact,
            'groups'  => $groups,
            'history' => $Contact->getHistory((int) $id),
        ]);
    }

    private const EXPORT_HEADER = [
        'ID', 'Email', 'First name', 'Last name', 'Phone', 'Country', 'City', 'Groups', 'Source',
        'Status', 'Consent status', 'Consent source', 'Consent date', 'Confirmed date',
        'Blocklisted', 'Block reason', 'Blocked date',
        'Unsubscribed date', 'Unsubscribe reason',
        'Hard bounce date', 'Hard bounce reason',
        'Soft bounce count', 'Last soft bounce date', 'Last soft bounce reason',
        'Spam complaint date', 'CRM prospect ID', 'Added date', 'Details modified date',
    ];

    private function exportRow(array $c): array
    {
        return [
            $c['id'], $c['email'], $c['first_name'], $c['last_name'], $c['phone'], $c['country'], $c['city'],
            implode('; ', $c['group_names']), $c['source'],
            Nl_contact_model::STATUSES[$c['status']] ?? $c['status'], $c['consent_status'], $c['consent_source'], $c['consent_at'], $c['confirmed_at'],
            Nl_contact_model::isBlocked($c['status']) ? 'Yes' : 'No', $c['block_reason'], $c['blocked_at'],
            $c['unsubscribed_at'], $c['unsubscribe_reason'],
            $c['hard_bounce_at'], $c['hard_bounce_reason'],
            $c['soft_bounce_count'], $c['last_soft_bounce_at'], $c['last_soft_bounce_reason'],
            $c['complaint_at'], $c['prospect_id'], $c['insert_on'], $c['update_on'],
        ];
    }

    // Exports every contact matching the current filters (all columns).
    public function export()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        set_time_limit(0);
        $rows = [];
        $f = $this->filtersFromGet();
        (new Nl_contact_model())->eachForExport($f, function ($c) use (&$rows) {
            $rows[] = $this->exportRow($c);
        });
        // e.g. newsletter_contacts_crm_new_admission_2026-11-01_to_2026-11-25_20261125_2300.csv
        $name = 'newsletter_contacts'
            . ($f['source'] ? '_' . preg_replace('/[^a-z0-9_]+/i', '', $f['source']) : (!empty($f['sources']) ? '_all_crm_lists' : ''))
            . ($f['from'] || $f['to'] ? '_' . ($f['from'] ?: 'start') . '_to_' . ($f['to'] ?: 'today') : '')
            . '_' . date('Ymd_His') . '.csv';
        return $this->csvDownload($name, self::EXPORT_HEADER, $rows);
    }

    // Suppression list = every unsubscribed, hard-bounced and complained contact.
    public function export_suppression()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        set_time_limit(0);
        $rows = [];
        (new Nl_contact_model())->eachForExport(['blocked_only' => 1], function ($c) use (&$rows) {
            $rows[] = $this->exportRow($c);
        });
        return $this->csvDownload('newsletter_suppression_' . date('Ymd_His') . '.csv', self::EXPORT_HEADER, $rows);
    }
}
