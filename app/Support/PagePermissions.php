<?php

namespace App\Support;

/**
 * Every page and what a tag can allow on it. A permission is "page.ability",
 * for example "tickets.edit".
 *
 * To add a page or functionality: add it here, then protect its routes with
 * `can:page.ability`. The tag form and the Tags page pick it up by themselves.
 */
class PagePermissions
{
    /** The shared columns of the tag grid. */
    public const STANDARD = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'];

    /**
     * @var array<string, array{label: string, abilities: list<string>, extras?: array<string, string>}>
     */
    public const PAGES = [
        'tickets' => [
            'label' => 'Tickets',
            'abilities' => ['view', 'create', 'edit'],
            'extras' => ['reply' => 'Reply', 'assign' => 'Assign people', 'view_all' => 'See everyone’s tickets', 'targets' => 'Set response targets and assignment rules', 'catalogue' => 'Manage the request catalogue'],
        ],
        'actions' => [
            'label' => 'My actions',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['run' => 'Run them'],
        ],
        'shared_actions' => [
            'label' => 'Shared actions',
            'abilities' => ['view', 'edit'],
            'extras' => ['run' => 'Run them'],
        ],
        'dashboards' => [
            'label' => 'Dashboards',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['share' => 'Share dashboards with everyone'],
        ],
        'materials' => ['label' => 'Materials', 'abilities' => ['view', 'edit']],
        'directory' => ['label' => 'People directory', 'abilities' => ['view']],
        'shifts' => ['label' => 'Shifts', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'handover' => ['label' => 'Shift handover', 'abilities' => ['view', 'create']],
        'whereabouts' => ['label' => 'In/out board', 'abilities' => ['view']],
        'dse' => ['label' => 'DSE assessments', 'abilities' => ['view', 'create', 'edit']],
        'toolbox_talks' => ['label' => 'Toolbox talks', 'abilities' => ['view', 'create', 'edit']],
        'training' => ['label' => 'Training', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'training_requests' => ['label' => 'Training requests', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'Decide anyone’s request, book them and mark them attended']],
        'skills' => ['label' => 'Skills matrix', 'abilities' => ['view', 'edit']],
        'leave' => ['label' => 'Leave', 'abilities' => ['view'], 'extras' => ['approve' => 'Approve or decline other people’s leave']],
        'sickness' => ['label' => 'Sickness absence', 'abilities' => ['view'], 'extras' => ['view_all' => 'See everyone’s sickness record (HR)']],
        'work_orders' => ['label' => 'Work orders', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'work_permits' => ['label' => 'Permits to work', 'abilities' => ['view', 'create', 'edit'], 'extras' => ['approve' => 'Approve or reject other people’s permits']],
        'teams' => ['label' => 'Teams', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'buildings' => ['label' => 'Buildings', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'rooms' => ['label' => 'Rooms', 'abilities' => ['view', 'create', 'edit', 'delete'], 'extras' => ['book' => 'Book rooms']],
        'equipment' => ['label' => 'Equipment', 'abilities' => ['view', 'create', 'edit', 'delete'], 'extras' => ['lend' => 'Lend it out and take it back']],
        'utilities' => ['label' => 'Utilities', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'invoices' => [
            'label' => 'Invoices',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['approve' => 'Approve invoices for payment'],
        ],
        'budgets' => ['label' => 'Budgets', 'abilities' => ['view', 'edit']],
        'contracts' => ['label' => 'Contracts', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'subscriptions' => ['label' => 'Software subscriptions', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'insurance' => ['label' => 'Insurance', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'gifts' => ['label' => 'Gifts and hospitality', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'See everyone’s declarations and approve or decline them']],
        'interests' => ['label' => 'Declarations of interest', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'See everyone’s declarations, review them and see who hasn’t confirmed']],
        'data_requests' => ['label' => 'Data requests', 'abilities' => ['view', 'create', 'edit']],
        'breaches' => ['label' => 'Data breaches', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'See every breach, assess it, report it and close it']],
        'retention' => ['label' => 'Records retention', 'abilities' => ['view', 'create', 'edit']],
        'whistleblowing' => ['label' => 'Whistleblowing', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'Receive, investigate and close reports']],
        'complaints' => ['label' => 'Complaints', 'abilities' => ['view', 'create', 'edit']],
        'audits' => ['label' => 'Internal audits', 'abilities' => ['view', 'create', 'edit']],
        'legal' => ['label' => 'Legal register', 'abilities' => ['view', 'create', 'edit']],
        'continuity' => ['label' => 'Continuity plans', 'abilities' => ['view', 'create', 'edit']],
        'changes' => ['label' => 'Change requests', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'Approve, reject and close any change']],
        'access_reviews' => ['label' => 'Access reviews', 'abilities' => ['view', 'create', 'edit']],
        'renewals' => ['label' => 'Domains and certificates', 'abilities' => ['view', 'create', 'edit']],
        'backups' => ['label' => 'Backups', 'abilities' => ['view', 'create', 'edit']],
        'outages' => ['label' => 'Service outages', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'Post updates and resolve outages']],
        'docks' => ['label' => 'Loading docks', 'abilities' => ['view', 'create', 'edit']],
        'supplies' => ['label' => 'Supplies', 'abilities' => ['view', 'create', 'edit']],
        'shipments' => ['label' => 'Shipments', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'discrepancies' => ['label' => 'Delivery discrepancies', 'abilities' => ['view', 'create', 'edit']],
        'supplier_returns' => ['label' => 'Returns to supplier', 'abilities' => ['view', 'create', 'edit']],
        'packaging' => ['label' => 'Returnable packaging', 'abilities' => ['view', 'create', 'edit']],
        'couriers' => ['label' => 'Couriers', 'abilities' => ['view', 'create', 'edit']],
        'yard' => ['label' => 'Yard', 'abilities' => ['view', 'create', 'edit']],
        'customer_returns' => ['label' => 'Customer returns', 'abilities' => ['view', 'create', 'edit']],
        'stock' => [
            'label' => 'Warehouses and stock',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['adjust' => 'Record goods in, out, moves and counts'],
        ],
        'suppliers' => ['label' => 'Suppliers', 'abilities' => ['view', 'create', 'edit', 'delete'], 'extras' => ['rate' => 'Rate suppliers on quality, delivery and price']],
        'purchase_orders' => [
            'label' => 'Purchase orders',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['approve' => 'Approve or reject other people’s orders'],
        ],
        'purchase_requests' => [
            'label' => 'Purchase requests',
            'abilities' => ['view', 'create'],
            'extras' => ['manage' => 'Order or decline requests, and see everyone’s'],
        ],
        'maintenance' => ['label' => 'Maintenance', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'incidents' => [
            'label' => 'Incidents',
            'abilities' => ['view', 'create', 'edit'],
            'extras' => ['view_all' => 'See every incident'],
        ],
        'patrols' => ['label' => 'Patrols', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'lockups' => ['label' => 'Lock-up checks', 'abilities' => ['view', 'create', 'edit']],
        'alarms' => ['label' => 'Alarm activations', 'abilities' => ['view', 'create', 'edit']],
        'cctv' => ['label' => 'CCTV requests', 'abilities' => ['view', 'create'], 'extras' => ['manage' => 'Decide and release footage, and see every request']],
        'contractors' => ['label' => 'Contractors on site', 'abilities' => ['view', 'create', 'edit']],
        'roll_call' => ['label' => 'Fire roll call', 'abilities' => ['view', 'create']],
        'access' => ['label' => 'Access control', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'visitors' => ['label' => 'Visitors', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'lost_property' => ['label' => 'Lost property', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'on_call' => ['label' => 'On call', 'abilities' => ['view', 'edit']],
        'after_hours' => ['label' => 'Out of hours', 'abilities' => ['view', 'create'], 'extras' => ['approve' => 'Approve out-of-hours access']],
        'lone_working' => ['label' => 'Lone working', 'abilities' => ['view', 'create'], 'extras' => ['monitor' => 'See everyone working alone and mark them safe']],
        'inductions' => ['label' => 'Site inductions', 'abilities' => ['view', 'edit']],
        'keys' => ['label' => 'Keys', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'parking' => ['label' => 'Parking', 'abilities' => ['view', 'create', 'edit']],
        'ev_charging' => ['label' => 'EV charging', 'abilities' => ['view', 'create', 'edit']],
        'penalty_charges' => ['label' => 'Penalty charges', 'abilities' => ['view', 'create', 'edit']],
        'fleet' => ['label' => 'Fleet', 'abilities' => ['view', 'create', 'edit', 'delete'], 'extras' => ['check' => 'Do walkaround checks of vehicles', 'book' => 'Book pool vehicles']],
        'driving_licences' => ['label' => 'Driver checks', 'abilities' => ['view', 'edit']],
        'fire_safety' => ['label' => 'Fire safety', 'abilities' => ['view', 'edit']],
        'peeps' => ['label' => 'Evacuation plans (PEEPs)', 'abilities' => ['view', 'edit'], 'extras' => ['view_all' => 'See everyone’s plan (fire wardens)']],
        'safety_roles' => ['label' => 'Safety roles', 'abilities' => ['view', 'edit']],
        'desks' => ['label' => 'Desks', 'abilities' => ['view', 'edit'], 'extras' => ['book' => 'Book a desk']],
        'lockers' => ['label' => 'Lockers', 'abilities' => ['view', 'edit']],
        'water' => ['label' => 'Water hygiene', 'abilities' => ['view', 'edit'], 'extras' => ['log' => 'Record flushes and temperatures']],
        'lifting' => ['label' => 'Lifting equipment (LOLER)', 'abilities' => ['view', 'edit']],
        'ladders' => ['label' => 'Ladders', 'abilities' => ['view', 'edit']],
        'building_certificates' => ['label' => 'Building certificates', 'abilities' => ['view', 'edit']],
        'racking' => ['label' => 'Racking', 'abilities' => ['view', 'edit'], 'extras' => ['report' => 'Report racking damage']],
        'forklifts' => ['label' => 'Forklifts', 'abilities' => ['view', 'edit'], 'extras' => ['check' => 'Do pre-use checks (needs an in-date licence)']],
        'gritting' => ['label' => 'Gritting', 'abilities' => ['view', 'edit'], 'extras' => ['log' => 'Log gritting rounds']],
        'fridges' => ['label' => 'Fridge temperatures', 'abilities' => ['view', 'edit'], 'extras' => ['log' => 'Log readings']],
        'asbestos' => ['label' => 'Asbestos register', 'abilities' => ['view', 'edit']],
        'pat' => ['label' => 'PAT testing', 'abilities' => ['view', 'edit'], 'extras' => ['test' => 'Record PAT tests']],
        'pests' => ['label' => 'Pest control', 'abilities' => ['view', 'create', 'edit']],
        'cleaning' => ['label' => 'Cleaning', 'abilities' => ['view', 'edit'], 'extras' => ['log' => 'Sign off areas as cleaned']],
        'first_aid' => ['label' => 'First aid', 'abilities' => ['view', 'create', 'edit']],
        'defibrillators' => ['label' => 'Defibrillators', 'abilities' => ['view', 'edit']],
        'substances' => ['label' => 'Hazardous substances', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'lev' => ['label' => 'Extraction (LEV)', 'abilities' => ['view', 'edit']],
        'fgas' => ['label' => 'F-gas', 'abilities' => ['view', 'edit']],
        'pressure' => ['label' => 'Pressure systems', 'abilities' => ['view', 'edit']],
        'safety_stations' => ['label' => 'Eyewash and spill kits', 'abilities' => ['view', 'edit'], 'extras' => ['check' => 'Record checks']],
        'mailroom' => ['label' => 'Mailroom', 'abilities' => ['view', 'create', 'edit']],
        'expenses' => ['label' => 'Expenses', 'abilities' => ['view', 'create'], 'extras' => ['approve' => 'Approve or reject other people’s expenses and see monthly totals']],
        'card_transactions' => ['label' => 'Company cards', 'abilities' => ['view'], 'extras' => ['manage' => 'Add cards and statement lines, and approve or query anyone’s payments']],
        'timesheets' => ['label' => 'Timesheets', 'abilities' => ['view', 'create'], 'extras' => ['approve' => 'Approve or send back anyone’s timesheet']],
        'overtime' => ['label' => 'Overtime', 'abilities' => ['view', 'create'], 'extras' => ['approve' => 'Approve or reject other people’s overtime and see monthly totals']],
        'meetings' => ['label' => 'Meetings', 'abilities' => ['view', 'create', 'edit']],
        'events' => ['label' => 'Events', 'abilities' => ['view', 'create', 'edit']],
        'policies' => ['label' => 'Policies', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'knowledge_base' => ['label' => 'Knowledge base', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'ppe' => ['label' => 'PPE', 'abilities' => ['view', 'create', 'edit']],
        'waste' => ['label' => 'Waste', 'abilities' => ['view', 'create', 'delete']],
        'inspections' => ['label' => 'Inspections', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'tags' => ['label' => 'Tags', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'departments' => ['label' => 'Departments', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'people' => ['label' => 'People', 'abilities' => ['view', 'create', 'edit']],
        'onboarding' => ['label' => 'Onboarding and leavers', 'abilities' => ['view', 'edit']],
        'right_to_work' => ['label' => 'Right to work (HR)', 'abilities' => ['view', 'edit']],
        'probation' => ['label' => 'Probation', 'abilities' => ['view', 'edit'], 'extras' => ['view_all' => 'Start probations and see everyone’s (HR)']],
        'appraisals' => ['label' => 'One-to-ones and appraisals', 'abilities' => ['view', 'edit'], 'extras' => ['view_all' => 'See and write up everyone’s (HR)']],
        'health_surveillance' => ['label' => 'Health surveillance (HR)', 'abilities' => ['view', 'edit']],
        'petty_cash' => ['label' => 'Petty cash', 'abilities' => ['view', 'edit']],
        'emergency_contacts' => ['label' => 'Emergency contacts', 'abilities' => ['view']],
        'pulse' => ['label' => 'Pulse survey', 'abilities' => ['view'], 'extras' => ['results' => 'See results']],
        'thanks' => ['label' => 'Thanks', 'abilities' => ['view', 'create', 'edit']],
        'suggestions' => ['label' => 'Suggestions', 'abilities' => ['view', 'create', 'edit']],
        'announcements' => ['label' => 'Announcements', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'emails' => ['label' => 'Email', 'abilities' => ['view'], 'extras' => ['send' => 'Send emails']],
        'email_templates' => ['label' => 'Email templates', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'email_settings' => ['label' => 'Email settings', 'abilities' => ['view', 'edit']],
        'files' => [
            'label' => 'Files (library)',
            'abilities' => ['view', 'create', 'edit', 'delete'],
            'extras' => ['manage_access' => 'Manage folder access', 'empty_trash' => 'Empty trash'],
        ],
        'my_files' => ['label' => 'My files', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'file_settings' => ['label' => 'File settings', 'abilities' => ['view', 'edit']],
        'risks' => ['label' => 'Risks', 'abilities' => ['view', 'create', 'edit', 'delete']],
        'reports' => ['label' => 'Reports', 'abilities' => [], 'extras' => ['compliance' => 'See the compliance report', 'assets' => 'See the asset report', 'space' => 'See the space use report', 'carbon' => 'See the carbon report']],
        'webhooks' => ['label' => 'Webhooks', 'abilities' => [], 'extras' => ['manage' => 'Set up webhooks that tell other systems when things happen']],
        'api' => ['label' => 'API', 'abilities' => [], 'extras' => ['connect' => 'Read Fort Vale from my own scripts with an API token']],
        'custom_fields' => ['label' => 'Custom fields', 'abilities' => [], 'extras' => ['manage' => 'Add extra fields to equipment, suppliers, vehicles, buildings and contracts']],
        'recycle_bin' => ['label' => 'Recycle bin', 'abilities' => [], 'extras' => ['manage' => 'See records deleted in any area and put them back']],
        'ai' => ['label' => 'AI', 'abilities' => [], 'extras' => ['chat' => 'Chat with my AI', 'connect' => 'Connect my AI to Fort Vale', 'manage_skills' => 'Switch skills off for everyone', 'web' => 'Search and read the web']],
    ];

    /**
     * What the built-in Everyone tag allows on a new install.
     *
     * @var list<string>
     */
    public const EVERYONE_DEFAULTS = [
        'tickets.view', 'tickets.create', 'tickets.reply',
        'actions.view', 'actions.create', 'actions.edit', 'actions.delete', 'actions.run',
        'shared_actions.view', 'shared_actions.run',
        'dashboards.view', 'dashboards.create', 'dashboards.edit', 'dashboards.delete',
        'files.view', 'files.create', 'files.edit',
        'materials.view',
        'directory.view',
        'shifts.view',
        'training.view',
        'training_requests.view', 'training_requests.create',
        'skills.view',
        'leave.view',
        'timesheets.view', 'timesheets.create',
        'sickness.view',
        'overtime.view', 'overtime.create',
        'expenses.view', 'expenses.create',
        'cleaning.view', 'cleaning.log',
        'handover.view', 'handover.create',
        'suggestions.view', 'suggestions.create',
        'thanks.view', 'thanks.create',
        'pulse.view',
        'desks.view', 'desks.book',
        'supplies.view', 'supplies.create',
        'pests.view', 'pests.create',
        'meetings.view', 'meetings.create',
        'events.view',
        'knowledge_base.view',
        'toolbox_talks.view',
        'docks.view',
        'pat.view',
        'asbestos.view',
        'fridges.view', 'fridges.log',
        'gritting.view',
        'lifting.view',
        'ladders.view',
        'building_certificates.view',
        'racking.view', 'racking.report',
        'forklifts.view',
        'lev.view',
        'peeps.view',
        'probation.view', 'probation.edit',
        'appraisals.view', 'appraisals.edit',
        'safety_roles.view',
        'defibrillators.view',
        'safety_stations.view',
        'dse.view', 'dse.create',
        'whereabouts.view',
        'fleet.book',
        'inductions.view',
        'lone_working.view', 'lone_working.create',
        'after_hours.view', 'after_hours.create',
        'on_call.view',
        'substances.view',
        'rooms.view', 'rooms.book',
        'announcements.view',
        'policies.view',
        'lost_property.view', 'lost_property.create',
        'incidents.view', 'incidents.create',
        'maintenance.view',
        'buildings.view', 'equipment.view',
        'teams.view',
        'patrols.view',
        'ev_charging.view', 'ev_charging.create',
        'penalty_charges.view',
        'utilities.view', 'suppliers.view', 'shipments.view', 'stock.view',
        'work_orders.view', 'work_orders.create',
        'work_permits.view', 'work_permits.create',
        'inspections.view', 'inspections.create',
        'my_files.view', 'my_files.create', 'my_files.edit', 'my_files.delete',
        'ai.chat', 'ai.web',
    ];

    /**
     * Every permission, as "page.ability" => "Page: Ability".
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $all = [];
        foreach (self::PAGES as $page => $definition) {
            foreach ($definition['abilities'] as $ability) {
                $all["{$page}.{$ability}"] = "{$definition['label']}: ".self::STANDARD[$ability];
            }
            foreach ($definition['extras'] ?? [] as $ability => $label) {
                $all["{$page}.{$ability}"] = "{$definition['label']}: {$label}";
            }
        }

        return $all;
    }

    public static function exists(string $permission): bool
    {
        return array_key_exists($permission, self::all());
    }

    /**
     * Cleans a submitted list: drops unknown entries and adds View for any page
     * that has another ability, since every other ability needs the page open.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function normalize(array $permissions): array
    {
        $known = array_values(array_filter(array_unique($permissions), self::exists(...)));

        foreach ($known as $permission) {
            $view = strtok($permission, '.').'.view';
            if (self::exists($view) && ! in_array($view, $known, true)) {
                $known[] = $view;
            }
        }

        return array_values(array_intersect(array_keys(self::all()), $known));
    }

    /**
     * A tag's permissions grouped by page, e.g. ["Tickets" => ["View", "Reply"]].
     *
     * @param  list<string>  $permissions
     * @return array<string, list<string>>
     */
    public static function summary(array $permissions): array
    {
        $summary = [];
        foreach (self::PAGES as $page => $definition) {
            $labels = [];
            foreach ($definition['abilities'] as $ability) {
                if (in_array("{$page}.{$ability}", $permissions, true)) {
                    $labels[] = self::STANDARD[$ability];
                }
            }
            foreach ($definition['extras'] ?? [] as $ability => $label) {
                if (in_array("{$page}.{$ability}", $permissions, true)) {
                    $labels[] = $label;
                }
            }
            if ($labels !== []) {
                $summary[$definition['label']] = $labels;
            }
        }

        return $summary;
    }
}
