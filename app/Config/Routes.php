<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

$routes->set404Override(function() {
    header('Location: ' . base_url());
    exit();
});

$routes->get('/', 'Siaportal::index');

// Explicit routes — bypasses Linux case-sensitive auto-routing
// (directories are 'appoint/' lowercase but namespace is App\Controllers\Appoint)

// --- Appoint (staff booking view) ---
$routes->get( 'appoint/Appoint/index',               'Appoint\Appoint::index');
$routes->get( 'appoint/Appoint/add',                 'Appoint\Appoint::add');
$routes->post('appoint/Appoint/add',                 'Appoint\Appoint::add');
$routes->get( 'appoint/Appoint/edit/(:num)',          'Appoint\Appoint::edit/$1');
$routes->post('appoint/Appoint/edit/(:num)',          'Appoint\Appoint::edit/$1');
$routes->get( 'appoint/Appoint/delete/(:num)',        'Appoint\Appoint::delete/$1');
$routes->get( 'appoint/Appoint/ics/(:num)/(:any)',                  'Appoint\Appoint::ics/$1/$2');
$routes->get( 'appoint/Appoint/reschedule_request/(:num)/(:any)',  'Appoint\Appoint::reschedule_request/$1/$2');
$routes->post('appoint/Appoint/reschedule_request/(:num)/(:any)',  'Appoint\Appoint::reschedule_request/$1/$2');
$routes->get( 'appoint/Appoint/cancel_request/(:num)/(:any)',      'Appoint\Appoint::cancel_request/$1/$2');
$routes->post('appoint/Appoint/cancel_request/(:num)/(:any)',      'Appoint\Appoint::cancel_request/$1/$2');
$routes->post('appoint/Appoint/check_availability',  'Appoint\Appoint::check_availability');
$routes->get( 'appoint/Appoint/get_prospects_json',  'Appoint\Appoint::get_prospects_json');
$routes->post('appoint/Appoint/book_from_prospect',  'Appoint\Appoint::book_from_prospect');

// --- AppointAdmin (appointment admin panel) ---
$routes->get( 'appoint/AppointAdmin/login',          'Appoint\AppointAdmin::login');
$routes->post('appoint/AppointAdmin/login',          'Appoint\AppointAdmin::login');
$routes->get( 'appoint/AppointAdmin/logout',         'Appoint\AppointAdmin::logout');
$routes->get( 'appoint/AppointAdmin/dashboard',      'Appoint\AppointAdmin::dashboard');
$routes->get( 'appoint/AppointAdmin/approve/(:num)', 'Appoint\AppointAdmin::approve/$1');
$routes->get( 'appoint/AppointAdmin/reject/(:num)',  'Appoint\AppointAdmin::reject/$1');
$routes->post('appoint/AppointAdmin/set_status/(:num)', 'Appoint\AppointAdmin::set_status/$1');
$routes->post('appoint/AppointAdmin/assign/(:num)',  'Appoint\AppointAdmin::assign/$1');
$routes->post('appoint/AppointAdmin/bulk_action',        'Appoint\AppointAdmin::bulk_action');
$routes->post('appoint/AppointAdmin/check_slot',         'Appoint\AppointAdmin::check_slot');
$routes->post('appoint/AppointAdmin/check_member_slot',  'Appoint\AppointAdmin::check_member_slot');
$routes->get( 'appoint/AppointAdmin/send_reminder/(:num)','Appoint\AppointAdmin::send_reminder/$1');
$routes->get( 'appoint/AppointAdmin/daily_summary',       'Appoint\AppointAdmin::daily_summary');
$routes->post('appoint/AppointAdmin/reschedule/(:num)',   'Appoint\AppointAdmin::reschedule/$1');
$routes->get( 'appoint/AppointAdmin/team_schedule',       'Appoint\AppointAdmin::team_schedule');
$routes->get( 'appoint/AppointAdmin/team_schedule_export','Appoint\AppointAdmin::team_schedule_export');

// --- Agreement ---
$routes->get( 'agreement/Agreement/dashboard',       'Agreement\Agreement::dashboard');
$routes->post('agreement/Agreement/start_from_application/(:num)', 'Agreement\Agreement::start_from_application/$1');
$routes->get( 'agreement/Agreement/detail/(:num)',   'Agreement\Agreement::detail/$1');
$routes->get( 'agreement/Agreement/search_clients',  'Agreement\Agreement::search_clients');
$routes->get( 'agreement/Agreement/applications_for_client/(:num)', 'Agreement\Agreement::applications_for_client/$1');
$routes->get( 'agreement/Agreement/categories',      'Agreement\Agreement::categories');
$routes->get( 'agreement/Agreement/types_for_category/(:num)', 'Agreement\Agreement::types_for_category/$1');
$routes->get( 'agreement/Agreement/statuses_for_type/(:num)', 'Agreement\Agreement::statuses_for_type/$1');
$routes->post('agreement/Agreement/quick_add_application', 'Agreement\Agreement::quick_add_application');
$routes->post('agreement/Agreement/save/(:num)',     'Agreement\Agreement::save/$1');
$routes->post('agreement/Agreement/generate_link/(:num)', 'Agreement\Agreement::generate_link/$1');
$routes->get( 'agreement/Agreement/pdf/(:num)',      'Agreement\Agreement::pdf/$1');
$routes->post('agreement/Agreement/regenerate_pdf/(:num)', 'Agreement\Agreement::regenerate_pdf/$1');
$routes->post('agreement/Agreement/cancel/(:num)',   'Agreement\Agreement::cancel/$1');
$routes->post('agreement/Agreement/save_note/(:num)', 'Agreement\Agreement::save_note/$1');
$routes->get( 'agreement/Agreement/cron_send_reminders', 'Agreement\Agreement::cron_send_reminders');
$routes->get( 'agreement/Agreement/migrate_clause_indices_once', 'Agreement\Agreement::migrate_clause_indices_once');
$routes->post('agreement/Template/save/(:num)',      'Agreement\Template::save/$1');
$routes->get( 'agreement/Template/get/(:num)',       'Agreement\Template::get/$1');
$routes->post('agreement/Template/delete/(:num)',    'Agreement\Template::delete/$1');

// --- Agreement Sign (public, no login — reached via emailed signing link) ---
// (:any) is greedy (matches across slashes) so more specific routes must come first.
$routes->get( 'agreement/sign/(:any)/pdf',       'Agreement\Sign::pdf/$1');
$routes->get( 'agreement/sign/(:any)',           'Agreement\Sign::index/$1');
$routes->post('agreement/sign/(:any)/initial',   'Agreement\Sign::initial/$1');
$routes->post('agreement/sign/(:any)/draft',     'Agreement\Sign::draft/$1');
$routes->post('agreement/sign/(:any)/submit',    'Agreement\Sign::submit/$1');
$routes->post('agreement/sign/(:any)/decline',   'Agreement\Sign::decline/$1');

// --- Declaration / Consent ---
$routes->get( 'declaration/Declaration/dashboard',       'Declaration\Declaration::dashboard');
$routes->get( 'declaration/Declaration/create',           'Declaration\Declaration::create');
$routes->post('declaration/Declaration/store',             'Declaration\Declaration::store');
$routes->post('declaration/Declaration/start_from_application/(:num)', 'Declaration\Declaration::start_from_application/$1');
$routes->get( 'declaration/Declaration/detail/(:num)',    'Declaration\Declaration::detail/$1');
$routes->get( 'declaration/Declaration/search_clients',   'Declaration\Declaration::search_clients');
$routes->get( 'declaration/Declaration/applications_for_client/(:num)', 'Declaration\Declaration::applications_for_client/$1');
$routes->get( 'declaration/Declaration/categories',        'Declaration\Declaration::categories');
$routes->get( 'declaration/Declaration/types_for_category/(:num)', 'Declaration\Declaration::types_for_category/$1');
$routes->get( 'declaration/Declaration/statuses_for_type/(:num)', 'Declaration\Declaration::statuses_for_type/$1');
$routes->post('declaration/Declaration/quick_add_application', 'Declaration\Declaration::quick_add_application');
$routes->post('declaration/Declaration/save/(:num)',       'Declaration\Declaration::save/$1');
$routes->post('declaration/Declaration/generate_link/(:num)', 'Declaration\Declaration::generate_link/$1');
$routes->get( 'declaration/Declaration/pdf/(:num)',        'Declaration\Declaration::pdf/$1');
$routes->post('declaration/Declaration/archive/(:num)',    'Declaration\Declaration::archive/$1');
$routes->post('declaration/Declaration/restore/(:num)',    'Declaration\Declaration::restore/$1');
$routes->post('declaration/Declaration/save_note/(:num)',  'Declaration\Declaration::save_note/$1');

// --- Send Newsletter (Phase 1: dashboard, contacts, imports, groups) ---
// Same routes under two addresses: newsletter/… (used by every page and link) and the old send_news_latter/…
// (kept for the Amazon SNS webhook, the cron URLs and links in emails already sent). Folders stay send_news_latter.
foreach (['newsletter', 'send_news_latter'] as $nlp) {
$routes->get( $nlp . '/dashboard',                   'send_news_latter\Dashboard::index');
$routes->get( $nlp . '/contacts',                    'send_news_latter\Contacts::index');
$routes->get( $nlp . '/contacts/add',                'send_news_latter\Contacts::form');
$routes->get( $nlp . '/contacts/edit/(:num)',        'send_news_latter\Contacts::form/$1');
$routes->post($nlp . '/contacts/save',               'send_news_latter\Contacts::save');
$routes->get( $nlp . '/contacts/view/(:num)',        'send_news_latter\Contacts::view/$1');
$routes->get( $nlp . '/contacts/export',             'send_news_latter\Contacts::export');
$routes->get( $nlp . '/contacts/export_suppression', 'send_news_latter\Contacts::export_suppression');
$routes->get( $nlp . '/imports',                     'send_news_latter\Imports::index');
$routes->post($nlp . '/imports/upload',              'send_news_latter\Imports::upload');
$routes->post($nlp . '/imports/process/(:num)',      'send_news_latter\Imports::process/$1');
$routes->get( $nlp . '/imports/history',             'send_news_latter\Imports::history');
$routes->get( $nlp . '/imports/result/(:num)',      'send_news_latter\Imports::result/$1');
$routes->get( $nlp . '/imports/issues/(:num)',       'send_news_latter\Imports::issues/$1');
$routes->get( $nlp . '/groups',                      'send_news_latter\Groups::index');
$routes->post($nlp . '/groups/save',                 'send_news_latter\Groups::save');
$routes->get( $nlp . '/groups/duplicates/(:num)',    'send_news_latter\Groups::duplicates/$1');
$routes->post($nlp . '/groups/delete/(:num)',        'send_news_latter\Groups::delete/$1');
$routes->post($nlp . '/groups/set_default/(:num)',   'send_news_latter\Groups::set_default/$1');
$routes->get( $nlp . '/campaigns',                   'send_news_latter\Campaigns::index');
$routes->get( $nlp . '/campaigns/add',               'send_news_latter\Campaigns::form');
$routes->get( $nlp . '/campaigns/edit/(:num)',       'send_news_latter\Campaigns::form/$1');
$routes->post($nlp . '/campaigns/save',              'send_news_latter\Campaigns::save');
$routes->post($nlp . '/campaigns/share_image/(:num)', 'send_news_latter\Campaigns::share_image/$1');
$routes->post($nlp . '/campaigns/duplicate/(:num)',  'send_news_latter\Campaigns::duplicate/$1');
$routes->post($nlp . '/campaigns/delete/(:num)',     'send_news_latter\Campaigns::delete/$1');
$routes->post($nlp . '/campaigns/render',            'send_news_latter\Campaigns::render');
$routes->post($nlp . '/campaigns/check_links',       'send_news_latter\Campaigns::check_links');
$routes->get( $nlp . '/campaigns/send/(:num)',       'send_news_latter\Campaigns::send/$1');
$routes->post($nlp . '/campaigns/audience_count',    'send_news_latter\Campaigns::audience_count');
$routes->post($nlp . '/campaigns/queue/(:num)',      'send_news_latter\Campaigns::queue/$1');
$routes->post($nlp . '/campaigns/control/(:num)',    'send_news_latter\Campaigns::control/$1');
$routes->get( $nlp . '/campaigns/progress/(:num)',   'send_news_latter\Campaigns::progress/$1');
// Public (no login): recipients' unsubscribe + view-in-browser, and the sending cron.
$routes->get( $nlp . '/u/(:segment)',                'send_news_latter\Newsletter::unsubscribe/$1');
$routes->post($nlp . '/u/(:segment)',                'send_news_latter\Newsletter::unsubscribe/$1');
$routes->get( $nlp . '/v/(:segment)',                'send_news_latter\Newsletter::view/$1');
$routes->get( $nlp . '/send-cron',                   'send_news_latter\Newsletter::sendCron');
// Public website forms: subscribe (page / footer / popup), confirm link, unsubscribe-from-all, widget script.
$routes->get( $nlp . '/widget.js',                   'send_news_latter\Newsletter::widget');
$routes->get( $nlp . '/form-token',                  'send_news_latter\Newsletter::formToken');
$routes->get( $nlp . '/subscribe',                   'send_news_latter\Newsletter::subscribe');
$routes->post($nlp . '/subscribe',                   'send_news_latter\Newsletter::subscribe');
$routes->get( $nlp . '/confirm/(:segment)',          'send_news_latter\Newsletter::confirm/$1');
$routes->post($nlp . '/confirm/(:segment)',          'send_news_latter\Newsletter::confirm/$1');
$routes->get( $nlp . '/unsubscribe',                 'send_news_latter\Newsletter::optout');
$routes->post($nlp . '/unsubscribe',                 'send_news_latter\Newsletter::optout');
$routes->get( $nlp . '/unsubscribe/sent',            'send_news_latter\Newsletter::optoutSent');
$routes->post($nlp . '/api/unsubscribe-request',     'send_news_latter\Newsletter::apiUnsubscribeRequest');
$routes->post($nlp . '/api/web-sync',                'send_news_latter\Newsletter::apiWebSync');
$routes->get( $nlp . '/unsubscribe/confirm/(:segment)', 'send_news_latter\Newsletter::optoutConfirm/$1');
$routes->post($nlp . '/unsubscribe/confirm/(:segment)', 'send_news_latter\Newsletter::optoutConfirm/$1');
$routes->post($nlp . '/campaigns/device_size',     'send_news_latter\Campaigns::device_size');
$routes->post($nlp . '/campaigns/add_target',      'send_news_latter\Campaigns::add_target');
$routes->post($nlp . '/campaigns/delete_target/(:num)', 'send_news_latter\Campaigns::delete_target/$1');
$routes->post($nlp . '/campaigns/ai_check',        'send_news_latter\Campaigns::ai_check');
$routes->post($nlp . '/campaigns/ai',              'send_news_latter\Campaigns::ai');
$routes->get( $nlp . '/campaigns/ai_status/(:segment)', 'send_news_latter\Campaigns::ai_status/$1');
$routes->get( $nlp . '/campaigns/images',            'send_news_latter\Campaigns::images');
$routes->post($nlp . '/campaigns/image_upload',      'send_news_latter\Campaigns::image_upload');
$routes->post($nlp . '/campaigns/zip_chunk',         'send_news_latter\Campaigns::zip_chunk');
$routes->post($nlp . '/campaigns/zip_finish',        'send_news_latter\Campaigns::zip_finish');
$routes->post($nlp . '/campaigns/package_download',  'send_news_latter\Campaigns::package_download');
$routes->post($nlp . '/campaigns/send_test',       'send_news_latter\Campaigns::send_test');
$routes->get( $nlp . '/campaigns/preview/(:num)',    'send_news_latter\Campaigns::preview/$1');
$routes->get( $nlp . '/campaigns/html/(:num)',       'send_news_latter\Campaigns::html/$1');
$routes->get( $nlp . '/login',                     'send_news_latter\Auth::login');
$routes->post($nlp . '/login',                     'send_news_latter\Auth::login');
$routes->get( $nlp . '/logout',                    'send_news_latter\Auth::logout');
$routes->get( $nlp . '/sync',                      'send_news_latter\Sync::moved'); // old Contact Sync page: hidden, goes to Automatic Sync
$routes->get( $nlp . '/sync/report',                'send_news_latter\Sync::moved'); // old Sync Report page: hidden, goes to Automatic Sync
$routes->get( $nlp . '/sync/report/export',         'send_news_latter\Sync::report_export');
$routes->get( $nlp . '/sync/auto',                  'send_news_latter\Sync::auto');
$routes->get( $nlp . '/sync/auto/export',           'send_news_latter\Sync::auto_export');
$routes->post($nlp . '/sync/start',                  'send_news_latter\Sync::start');
$routes->post($nlp . '/sync/load_existing',          'send_news_latter\Sync::load_existing');
$routes->post($nlp . '/sync/set_list',              'send_news_latter\Sync::set_list');
$routes->post($nlp . '/sync/run',                  'send_news_latter\Sync::run');
$routes->post($nlp . '/webhooks/ses',                'send_news_latter\Webhooks::ses');
$routes->get( $nlp . '/sync/cron',                  'send_news_latter\Sync::cron');
$routes->get( $nlp . '/reports',                    'send_news_latter\Reports::index');
$routes->get( $nlp . '/reports/campaign/(:num)',     'send_news_latter\Reports::campaign/$1');
$routes->get( $nlp . '/reports/campaign/(:num)/export', 'send_news_latter\Reports::campaign_export/$1');
$routes->get( $nlp . '/reports/amazon',             'send_news_latter\Reports::amazon');
$routes->get( $nlp . '/reports/consent',            'send_news_latter\Reports::consent');
$routes->get( $nlp . '/reports/export',             'send_news_latter\Reports::export');
}

// --- Declaration Sign (public, no login — reached via emailed signing link) ---
$routes->get( 'declaration/sign/(:any)/pdf',       'Declaration\Sign::pdf/$1');
$routes->get( 'declaration/sign/(:any)',           'Declaration\Sign::index/$1');
$routes->post('declaration/sign/(:any)/draft',     'Declaration\Sign::draft/$1');
$routes->post('declaration/sign/(:any)/submit',    'Declaration\Sign::submit/$1');
$routes->post('declaration/sign/(:any)/decline',   'Declaration\Sign::decline/$1');

// --- Invitation Received dashboard + reminder emails ---
$routes->get( 'invitation/Invitation/dashboard',          'Invitation\Invitation::dashboard');
$routes->post('invitation/Invitation/archive',            'Invitation\Invitation::archive');
$routes->post('invitation/Invitation/restore',            'Invitation\Invitation::restore');
$routes->get( 'invitation/Invitation/cron_daily',         'Invitation\Invitation::cron_daily');
