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
$routes->get( 'send_news_latter/dashboard',                   'send_news_latter\Dashboard::index');
$routes->get( 'send_news_latter/contacts',                    'send_news_latter\Contacts::index');
$routes->get( 'send_news_latter/contacts/add',                'send_news_latter\Contacts::form');
$routes->get( 'send_news_latter/contacts/edit/(:num)',        'send_news_latter\Contacts::form/$1');
$routes->post('send_news_latter/contacts/save',               'send_news_latter\Contacts::save');
$routes->get( 'send_news_latter/contacts/view/(:num)',        'send_news_latter\Contacts::view/$1');
$routes->get( 'send_news_latter/contacts/export',             'send_news_latter\Contacts::export');
$routes->get( 'send_news_latter/contacts/export_suppression', 'send_news_latter\Contacts::export_suppression');
$routes->get( 'send_news_latter/imports',                     'send_news_latter\Imports::index');
$routes->post('send_news_latter/imports/upload',              'send_news_latter\Imports::upload');
$routes->get( 'send_news_latter/imports/result/(:num)',       'send_news_latter\Imports::result/$1');
$routes->get( 'send_news_latter/imports/issues/(:num)',       'send_news_latter\Imports::issues/$1');
$routes->get( 'send_news_latter/groups',                      'send_news_latter\Groups::index');
$routes->post('send_news_latter/groups/save',                 'send_news_latter\Groups::save');
$routes->post('send_news_latter/groups/delete/(:num)',        'send_news_latter\Groups::delete/$1');
$routes->get( 'send_news_latter/sync',                        'send_news_latter\Sync::index');
$routes->post('send_news_latter/sync/start',                  'send_news_latter\Sync::start');
$routes->post('send_news_latter/sync/load_existing',          'send_news_latter\Sync::load_existing');
$routes->post('send_news_latter/sync/run',                   'send_news_latter\Sync::run');
$routes->get( 'send_news_latter/sync/cron',                   'send_news_latter\Sync::cron');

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
