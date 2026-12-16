<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * Holds the data shown on the Fort Vale home screen and the per-user state
 * (favorites, action runs, handled mentions), which is kept in the session.
 */
class Workspace
{
    public const MODULES = [
        'quality' => ['name' => 'Quality', 'icon' => 'folder', 'description' => 'Audits, inspections and non-conformance reports'],
        'nuclear' => ['name' => 'Nuclear', 'icon' => 'reactor', 'description' => 'Reactor status, dosimetry and safety checks'],
        'dispatch' => ['name' => 'Dispatch', 'icon' => 'plane', 'description' => 'Flights, crews and outbound logistics'],
        'cctv' => ['name' => 'CCTV', 'icon' => 'cctv', 'description' => 'Live camera feeds and recordings'],
        'health' => ['name' => 'Health', 'icon' => 'health', 'description' => 'Clinic visits, medical records and first aid'],
        'fleet' => ['name' => 'Fleet', 'icon' => 'truck', 'description' => 'Vehicles, fuel and maintenance'],
        'energy' => ['name' => 'Energy', 'icon' => 'zap', 'description' => 'Grid load and power consumption'],
        'weather' => ['name' => 'Weather', 'icon' => 'cloud', 'description' => 'Forecasts and site weather alerts'],
    ];

    public const DEFAULT_FAVORITES = ['quality', 'nuclear', 'dispatch', 'cctv', 'health'];

    public const MENTIONS = [
        37941 => ['author' => 'Derek Lamar', 'message' => 'Could you please confirm you have reviewed the updated inspection checklist for building C before Friday’s audit? We need sign-off from every team lead.', 'minutes_ago' => 12],
        37902 => ['author' => 'Priya Natarajan', 'message' => 'The dispatch schedule for next week has two overlapping crews on Tuesday. Can you take a look and pick one?', 'minutes_ago' => 95],
        37855 => ['author' => 'Tom Achebe', 'message' => 'Camera 14 at the north gate has been offline since this morning. Facilities says it is a network issue — can you approve the call-out?', 'minutes_ago' => 260],
        37810 => ['author' => 'Helena Brandt', 'message' => 'Thanks for the quick turnaround on the dosimetry report. One last question about the March readings, see the attached note.', 'minutes_ago' => 1440],
    ];

    public const NAVIGATION = [
        ['label' => 'Overview', 'items' => [['label' => 'Dashboard', 'route' => 'dashboards.index', 'active' => 'dashboards.*', 'can' => 'dashboards.view'], ['label' => 'Activity', 'route' => 'activity.index'], ['label' => 'Calendar', 'route' => 'calendar.index']]],
        ['label' => 'Operations', 'items' => [['label' => 'Shifts', 'route' => 'shifts.index', 'active' => 'shifts.*', 'can' => 'shifts.view'], ['label' => 'Shift swaps', 'route' => 'shift-swaps.index', 'active' => 'shift-swaps.*', 'can' => 'shifts.view'], ['label' => 'On call', 'route' => 'on-call.index', 'active' => 'on-call.*', 'can' => 'on_call.view'], ['label' => 'Handover', 'route' => 'handover.index', 'active' => 'handover.*', 'can' => 'handover.view'], ['label' => 'Work orders', 'route' => 'work-orders.index', 'active' => 'work-orders.*', 'can' => 'work_orders.view'], ['label' => 'Permits to work', 'route' => 'permits.index', 'active' => 'permits.*', 'can' => 'work_permits.view'], ['label' => 'Inspections', 'route' => 'inspections.index', 'active' => 'inspections.*', 'can' => 'inspections.view'], ['label' => 'Substances', 'route' => 'substances.index', 'active' => 'substances.*', 'can' => 'substances.view'], ['label' => 'Extraction (LEV)', 'route' => 'lev.index', 'active' => 'lev.*', 'can' => 'lev.view'], ['label' => 'Eyewash and spill kits', 'route' => 'safety-stations.index', 'active' => 'safety-stations.*', 'can' => 'safety_stations.view'], ['label' => 'Incidents', 'route' => 'incidents.index', 'active' => 'incidents.*', 'can' => 'incidents.view'], ['label' => 'Materials', 'route' => 'materials.index', 'active' => 'materials.*', 'can' => 'materials.view']]],
        ['label' => 'Logistics', 'items' => [['label' => 'Shipments', 'route' => 'shipments.index', 'active' => 'shipments.*', 'can' => 'shipments.view'], ['label' => 'Discrepancies', 'route' => 'discrepancies.index', 'active' => 'discrepancies.*', 'can' => 'discrepancies.view'], ['label' => 'Supplier returns', 'route' => 'supplier-returns.index', 'active' => 'supplier-returns.*', 'can' => 'supplier_returns.view'], ['label' => 'Customer returns', 'route' => 'customer-returns.index', 'active' => 'customer-returns.*', 'can' => 'customer_returns.view'], ['label' => 'Packaging', 'route' => 'packaging.index', 'active' => 'packaging.*', 'can' => 'packaging.view'], ['label' => 'Couriers', 'route' => 'couriers.index', 'active' => 'couriers.*', 'can' => 'couriers.view'], ['label' => 'Warehouses', 'route' => 'stock.index', 'active' => 'stock.*', 'can' => 'stock.view'], ['label' => 'Racking', 'route' => 'racking.index', 'active' => 'racking.*', 'can' => 'racking.view'], ['label' => 'Forklifts', 'route' => 'forklifts.index', 'active' => 'forklifts.*', 'can' => 'forklifts.view'], ['label' => 'Docks', 'route' => 'docks.index', 'active' => 'docks.*', 'can' => 'docks.view'], ['label' => 'Yard', 'route' => 'yard.index', 'active' => 'yard.*', 'can' => 'yard.view'], ['label' => 'Supplies', 'route' => 'supplies.index', 'active' => 'supplies.*', 'can' => 'supplies.view'], ['label' => 'Mailroom', 'route' => 'mailroom.index', 'active' => 'mailroom.index', 'can' => 'mailroom.view'], ['label' => 'Suppliers', 'route' => 'suppliers.index', 'active' => 'suppliers.*', 'can' => 'suppliers.view']]],
        ['label' => 'Security', 'items' => [['label' => 'Access control', 'route' => 'access.index', 'active' => 'access.*', 'can' => 'access.view'], ['label' => 'Visitors', 'route' => 'visitors.index', 'active' => 'visitors.*', 'can' => 'visitors.view'], ['label' => 'Contractors', 'route' => 'contractors.index', 'active' => 'contractors.*', 'can' => 'contractors.view'], ['label' => 'Inductions', 'route' => 'inductions.index', 'active' => 'inductions.*', 'can' => 'inductions.view'], ['label' => 'Lone working', 'route' => 'lone-working.index', 'active' => 'lone-working.*', 'can' => 'lone_working.view'], ['label' => 'Out of hours', 'route' => 'after-hours.index', 'active' => 'after-hours.*', 'can' => 'after_hours.view'], ['label' => 'Fire safety', 'route' => 'fire-safety.index', 'active' => 'fire-safety.*', 'can' => 'fire_safety.view'], ['label' => 'Fire roll call', 'route' => 'roll-call.index', 'active' => 'roll-call.*', 'can' => 'roll_call.view'], ['label' => 'Emergency lighting', 'route' => 'emergency-lighting.index', 'active' => 'emergency-lighting.*', 'can' => 'fire_safety.view'], ['label' => 'Fire doors', 'route' => 'fire-doors.index', 'active' => 'fire-doors.*', 'can' => 'fire_safety.view'], ['label' => 'Fire risk assessments', 'route' => 'fire-risk.index', 'active' => 'fire-risk.*', 'can' => 'fire_safety.view'], ['label' => 'Evacuation plans', 'route' => 'peeps.index', 'active' => 'peeps.*', 'can' => 'peeps.view'], ['label' => 'Safety roles', 'route' => 'safety-roles.index', 'active' => 'safety-roles.*', 'can' => 'safety_roles.view'], ['label' => 'First aid', 'route' => 'first-aid.index', 'active' => 'first-aid.*', 'can' => 'first_aid.view'], ['label' => 'Defibrillators', 'route' => 'defibrillators.index', 'active' => 'defibrillators.*', 'can' => 'defibrillators.view'], ['label' => 'Lost property', 'route' => 'lost-property.index', 'active' => 'lost-property.*', 'can' => 'lost_property.view'], ['label' => 'Keys', 'route' => 'keys.index', 'active' => 'keys.*', 'can' => 'keys.view'], ['label' => 'Patrols', 'route' => 'patrols.index', 'active' => 'patrols.*', 'can' => 'patrols.view'], ['label' => 'Lock-up checks', 'route' => 'lock-up.index', 'active' => 'lock-up.*', 'can' => 'lockups.view'], ['label' => 'Alarm activations', 'route' => 'alarms.index', 'active' => 'alarms.*', 'can' => 'alarms.view'], ['label' => 'CCTV requests', 'route' => 'cctv.index', 'active' => 'cctv.*', 'can' => 'cctv.view']]],
        ['label' => 'Facilities', 'items' => [['label' => 'Buildings', 'route' => 'buildings.index', 'active' => 'buildings.*', 'can' => 'buildings.view'], ['label' => 'Certificates', 'route' => 'building-certificates.index', 'active' => 'building-certificates.*', 'can' => 'building_certificates.view'], ['label' => 'Equipment', 'route' => 'equipment.index', 'active' => 'equipment.*', 'can' => 'equipment.view'], ['label' => 'Rooms', 'route' => 'rooms.index', 'active' => 'rooms.*', 'can' => 'rooms.view'], ['label' => 'Desks', 'route' => 'desks.index', 'active' => 'desks.*', 'can' => 'desks.view'], ['label' => 'Lockers', 'route' => 'lockers.index', 'active' => 'lockers.*', 'can' => 'lockers.view'], ['label' => 'Cleaning', 'route' => 'cleaning.index', 'active' => 'cleaning.*', 'can' => 'cleaning.view'], ['label' => 'Water hygiene', 'route' => 'water.index', 'active' => 'water.*', 'can' => 'water.view'], ['label' => 'Pest control', 'route' => 'pests.index', 'active' => 'pests.*', 'can' => 'pests.view'], ['label' => 'PAT testing', 'route' => 'pat.index', 'active' => 'pat.*', 'can' => 'pat.view'], ['label' => 'Asbestos', 'route' => 'asbestos.index', 'active' => 'asbestos.*', 'can' => 'asbestos.view'], ['label' => 'Fridges', 'route' => 'fridges.index', 'active' => 'fridges.*', 'can' => 'fridges.view'], ['label' => 'Gritting', 'route' => 'gritting.index', 'active' => 'gritting.*', 'can' => 'gritting.view'], ['label' => 'Lifting equipment', 'route' => 'lifting.index', 'active' => 'lifting.*', 'can' => 'lifting.view'], ['label' => 'Ladders', 'route' => 'ladders.index', 'active' => 'ladders.*', 'can' => 'ladders.view'], ['label' => 'Parking', 'route' => 'parking.index', 'active' => 'parking.*', 'can' => 'parking.view'], ['label' => 'EV charging', 'route' => 'ev-charging.index', 'active' => 'ev-charging.*', 'can' => 'ev_charging.view'], ['label' => 'Fleet', 'route' => 'fleet.index', 'active' => 'fleet.*', 'can' => 'fleet.view'], ['label' => 'Driver checks', 'route' => 'driving-licences.index', 'active' => 'driving-licences.*', 'can' => 'driving_licences.view'], ['label' => 'Pool vehicles', 'route' => 'pool-vehicles.index', 'active' => 'pool-vehicles.*', 'can' => 'fleet.book'], ['label' => 'Penalty charges', 'route' => 'penalty-charges.index', 'active' => 'penalty-charges.*', 'can' => 'penalty_charges.view'], ['label' => 'Maintenance', 'route' => 'maintenance.index', 'active' => 'maintenance.*', 'can' => 'maintenance.view'], ['label' => 'Utilities', 'route' => 'utilities.index', 'active' => 'utilities.*', 'can' => 'utilities.view'], ['label' => 'Waste', 'route' => 'waste.index', 'active' => 'waste.*', 'can' => 'waste.view'], ['label' => 'F-gas', 'route' => 'fgas.index', 'active' => 'fgas.*', 'can' => 'fgas.view'], ['label' => 'Pressure systems', 'route' => 'pressure.index', 'active' => 'pressure.*', 'can' => 'pressure.view']]],
        ['label' => 'People', 'items' => [['label' => 'Directory', 'route' => 'directory.index', 'active' => 'directory.*', 'can' => 'directory.view'], ['label' => 'In/out', 'route' => 'whereabouts.index', 'active' => 'whereabouts.*', 'can' => 'whereabouts.view'], ['label' => 'Teams', 'route' => 'teams.index', 'active' => 'teams.*', 'can' => 'teams.view'], ['label' => 'Onboarding', 'route' => 'onboarding.index', 'active' => 'onboarding.*', 'can' => 'onboarding.view'], ['label' => 'Leavers', 'route' => 'leavers.index', 'active' => 'leavers.*', 'can' => 'onboarding.view'], ['label' => 'Right to work', 'route' => 'right-to-work.index', 'active' => 'right-to-work.*', 'can' => 'right_to_work.view'], ['label' => 'Probation', 'route' => 'probation.index', 'active' => 'probation.*', 'can' => 'probation.view'], ['label' => 'One-to-ones', 'route' => 'appraisals.index', 'active' => 'appraisals.*', 'can' => 'appraisals.view'], ['label' => 'Health surveillance', 'route' => 'health-surveillance.index', 'active' => 'health-surveillance.*', 'can' => 'health_surveillance.view'], ['label' => 'Training', 'route' => 'training.index', 'active' => 'training.*', 'can' => 'training.view'], ['label' => 'Quizzes', 'route' => 'quizzes.index', 'active' => 'quizzes.*', 'can' => 'quizzes'], ['label' => 'Training requests', 'route' => 'training-requests.index', 'active' => 'training-requests.*', 'can' => 'training_requests.view'], ['label' => 'Skills', 'route' => 'skills.index', 'active' => 'skills.*', 'can' => 'skills.view'], ['label' => 'Toolbox talks', 'route' => 'toolbox-talks.index', 'active' => 'toolbox-talks.*', 'can' => 'toolbox_talks.view'], ['label' => 'DSE', 'route' => 'dse.index', 'active' => 'dse.*', 'can' => 'dse.view'], ['label' => 'PPE', 'route' => 'ppe.index', 'active' => 'ppe.*', 'can' => 'ppe.view'], ['label' => 'Leave', 'route' => 'leave.index', 'active' => 'leave.*', 'can' => 'leave.view'], ['label' => 'Return to work', 'route' => 'return-to-work.index', 'active' => 'return-to-work.*', 'can' => 'leave.approve'], ['label' => 'Sickness', 'route' => 'sickness.index', 'active' => 'sickness.*', 'can' => 'sickness.view'], ['label' => 'Timesheets', 'route' => 'timesheets.index', 'active' => 'timesheets.*', 'can' => 'timesheets.view'], ['label' => 'Overtime', 'route' => 'overtime.index', 'active' => 'overtime.*', 'can' => 'overtime.view'], ['label' => 'Expenses', 'route' => 'expenses.index', 'active' => 'expenses.*', 'can' => 'expenses.view'], ['label' => 'Mileage', 'route' => 'mileage.index', 'active' => 'mileage.*', 'can' => 'expenses.view'], ['label' => 'Petty cash', 'route' => 'petty-cash.index', 'active' => 'petty-cash.*', 'can' => 'petty_cash.view'], ['label' => 'Company cards', 'route' => 'company-cards.index', 'active' => 'company-cards.*', 'can' => 'card_transactions.view'], ['label' => 'Suggestions', 'route' => 'suggestions.index', 'active' => 'suggestions.*', 'can' => 'suggestions.view'], ['label' => 'Thanks', 'route' => 'thanks.index', 'active' => 'thanks.*', 'can' => 'thanks.view'], ['label' => 'Pulse', 'route' => 'pulse.index', 'active' => 'pulse.*', 'can' => 'pulse.view']]],
        ['label' => 'Finance', 'items' => [['label' => 'Budgets', 'route' => 'budgets.index', 'active' => 'budgets.*', 'can' => 'budgets.view'], ['label' => 'Purchase requests', 'route' => 'purchase-requests.index', 'active' => 'purchase-requests.*', 'can' => 'purchase_requests.view'], ['label' => 'Purchase orders', 'route' => 'purchase-orders.index', 'active' => 'purchase-orders.*', 'can' => 'purchase_orders.view'], ['label' => 'Invoices', 'route' => 'invoices.index', 'active' => 'invoices.*', 'can' => 'invoices.view'], ['label' => 'Contracts', 'route' => 'contracts.index', 'active' => 'contracts.*', 'can' => 'contracts.view'], ['label' => 'Subscriptions', 'route' => 'subscriptions.index', 'active' => 'subscriptions.*', 'can' => 'subscriptions.view'], ['label' => 'Insurance', 'route' => 'insurance.index', 'active' => 'insurance.*', 'can' => 'insurance.view'], ['label' => 'Gifts and hospitality', 'route' => 'gifts.index', 'active' => 'gifts.*', 'can' => 'gifts.view'], ['label' => 'Declarations of interest', 'route' => 'interests.index', 'active' => 'interests.*', 'can' => 'interests.view']]],
        ['label' => 'IT', 'items' => [['label' => 'Changes', 'route' => 'changes.index', 'active' => 'changes.*', 'can' => 'changes.view'], ['label' => 'Access reviews', 'route' => 'access-reviews.index', 'active' => 'access-reviews.*', 'can' => 'access_reviews.view'], ['label' => 'Domains and certificates', 'route' => 'renewals.index', 'active' => 'renewals.*', 'can' => 'renewals.view'], ['label' => 'Backups', 'route' => 'backups.index', 'active' => 'backups.*', 'can' => 'backups.view'], ['label' => 'Outages', 'route' => 'outages.index', 'active' => 'outages.*', 'can' => 'outages.view']]],
        ['label' => 'Governance', 'items' => [['label' => 'Data requests', 'route' => 'data-requests.index', 'active' => 'data-requests.*', 'can' => 'data_requests.view'], ['label' => 'Data breaches', 'route' => 'data-breaches.index', 'active' => 'data-breaches.*', 'can' => 'breaches.view'], ['label' => 'Records retention', 'route' => 'retention.index', 'active' => 'retention.*', 'can' => 'retention.view'], ['label' => 'Whistleblowing', 'route' => 'whistleblowing.index', 'active' => 'whistleblowing.*', 'can' => 'whistleblowing.view'], ['label' => 'Complaints', 'route' => 'complaints.index', 'active' => 'complaints.*', 'can' => 'complaints.view'], ['label' => 'Internal audits', 'route' => 'audits.index', 'active' => 'audits.*', 'can' => 'audits.view'], ['label' => 'Legal register', 'route' => 'legal.index', 'active' => 'legal.*', 'can' => 'legal.view'], ['label' => 'Continuity plans', 'route' => 'continuity.index', 'active' => 'continuity.*', 'can' => 'continuity.view']]],
        ['label' => 'Reports', 'items' => ['Sales', ['label' => 'Compliance', 'route' => 'reports.compliance', 'active' => 'reports.compliance*', 'can' => 'reports.compliance'], ['label' => 'Training gaps', 'route' => 'reports.training-gaps', 'active' => 'reports.training-gaps*', 'can' => 'training.view'], ['label' => 'Expiring soon', 'route' => 'reports.expiring', 'active' => 'reports.expiring*', 'can' => 'expiring-soon'], ['label' => 'Safety week', 'route' => 'reports.safety-week', 'active' => 'reports.safety-week*', 'can' => 'safety-week'], ['label' => 'Ticket satisfaction', 'route' => 'reports.satisfaction', 'active' => 'reports.satisfaction*', 'can' => 'tickets.view_all'], ['label' => 'Risks', 'route' => 'risks.index', 'active' => 'risks.*', 'can' => 'risks.view'], ['label' => 'Corrective actions', 'route' => 'corrective-actions.index', 'active' => 'corrective-actions.*', 'can' => 'corrective-actions'], ['label' => 'Assets', 'route' => 'reports.assets', 'active' => 'reports.assets*', 'can' => 'reports.assets'], ['label' => 'Budget vs actual', 'route' => 'reports.budget', 'active' => 'reports.budget*', 'can' => 'budgets.view'], ['label' => 'Space use', 'route' => 'reports.space', 'active' => 'reports.space*', 'can' => 'reports.space'], ['label' => 'Carbon', 'route' => 'reports.carbon', 'active' => 'reports.carbon*', 'can' => 'reports.carbon'], ['label' => 'Exports', 'route' => 'reports.exports', 'can' => 'exports-page'], ['label' => 'QR labels', 'route' => 'qr.labels.index', 'active' => 'qr.labels.*', 'can' => 'qr-labels']]],
        ['label' => 'Workspace', 'open' => true, 'items' => [
            ['label' => 'Home', 'route' => 'dashboard'],
            ['label' => 'Tickets', 'route' => 'tickets.index', 'badge' => 'active_tickets', 'can' => 'tickets.view'],
            ['label' => 'My tickets', 'route' => 'tickets.index', 'params' => ['assignee' => 'me'], 'badge' => 'my_tickets', 'can' => 'tickets.view'],
            ['label' => 'Approvals', 'route' => 'approvals.index', 'badge' => 'approvals', 'can' => 'approvals'],
            ['label' => 'Announcements', 'route' => 'announcements.index', 'active' => 'announcements.*', 'badge' => 'announcements', 'can' => 'announcements.view'],
            ['label' => 'Policies', 'route' => 'policies.index', 'active' => 'policies.*', 'badge' => 'policies', 'can' => 'policies.view'],
            ['label' => 'Knowledge base', 'route' => 'kb.index', 'active' => 'kb.*', 'can' => 'knowledge_base.view'],
            ['label' => 'Meetings', 'route' => 'meetings.index', 'active' => 'meetings.*', 'can' => 'meetings.view'],
            ['label' => 'Events', 'route' => 'events.index', 'active' => 'events.*', 'can' => 'events.view'],
            ['label' => 'Workspace Files', 'route' => 'workspace.index', 'active' => 'workspace.*', 'can' => 'workspace'],
            ['label' => 'AI', 'route' => 'ai.index', 'can' => 'ai.chat'],
            ['label' => 'Email', 'route' => 'emails.create', 'can' => 'emails.view'],
            ['label' => 'Email templates', 'route' => 'email-templates.index', 'can' => 'email_templates.view'],
            ['label' => 'Email settings', 'route' => 'email-settings.edit', 'can' => 'email_settings.view'],
            ['label' => 'Webhooks', 'route' => 'webhooks.index', 'can' => 'webhooks.manage'],
            ['label' => 'Custom fields', 'route' => 'custom-fields.index', 'active' => 'custom-fields.*', 'can' => 'custom_fields.manage'],
            ['label' => 'Recycle bin', 'route' => 'recycle-bin.index', 'active' => 'recycle-bin.*', 'can' => 'recycle_bin.manage'],
            ['label' => 'Tags', 'route' => 'tags.index', 'can' => 'tags-page'],
        ]],
    ];

    public const FOOTER_NAVIGATION = ['label' => 'Help', 'open' => true, 'items' => [
        ['label' => 'Support center', 'route' => 'tickets.create', 'params' => ['category' => 'general'], 'can' => 'tickets.create'],
    ]];

    public function __construct(private Session $session) {}

    /**
     * Pages in the sidebar this person may open whose name, or section,
     * holds the term, for the quick switcher and search.
     *
     * @return list<array{title: string, detail: string, url: string}>
     */
    public static function pagesFor(User $me, string $term, int $limit = 8): array
    {
        $term = mb_strtolower(trim($term));
        if (mb_strlen($term) < GlobalSearch::MIN_LENGTH) {
            return [];
        }
        $pages = [];
        foreach ([...self::NAVIGATION, self::FOOTER_NAVIGATION] as $section) {
            foreach ($section['items'] as $item) {
                if (! is_array($item) || ! isset($item['route'])) {
                    continue;
                }
                // Match the name in the person's language and in English.
                $title = __($item['label']);
                $names = array_unique([mb_strtolower($title), mb_strtolower($item['label'])]);
                $sections = mb_strtolower(__($section['label']).' '.$section['label']);
                $rank = match (true) {
                    collect($names)->contains(fn (string $name): bool => str_starts_with($name, $term)) => 0,
                    collect($names)->contains(fn (string $name): bool => str_contains($name, $term)) => 1,
                    str_contains($sections, $term) => 2,
                    default => null,
                };
                // Permission is checked only for matches, as some checks query the database.
                if ($rank !== null && (! isset($item['can']) || $me->can($item['can']))) {
                    $pages[] = ['rank' => $rank, 'title' => $title, 'detail' => __($section['label']), 'url' => route($item['route'], $item['params'] ?? [])];
                }
            }
        }
        usort($pages, fn (array $a, array $b): int => [$a['rank'], $a['title']] <=> [$b['rank'], $b['title']]);

        return array_map(fn (array $page): array => ['title' => $page['title'], 'detail' => $page['detail'], 'url' => $page['url']], array_slice($pages, 0, $limit));
    }

    /**
     * Areas of Fort Vale that can have in-page help: each sidebar page,
     * keyed by the start of its route names, like "visitors".
     *
     * @return array<string, string>
     */
    public static function helpAreas(): array
    {
        $areas = [];
        foreach ([...self::NAVIGATION, self::FOOTER_NAVIGATION] as $section) {
            foreach ($section['items'] as $item) {
                if (is_array($item) && isset($item['active']) && str_ends_with($item['active'], '.*')) {
                    $areas[substr($item['active'], 0, -2)] ??= $section['label'].' · '.$item['label'];
                }
            }
        }
        asort($areas);

        return $areas;
    }

    /**
     * The help area a route belongs to, such as "visitors" for
     * "visitors.show".
     *
     * @return array{key: string, label: string}|null
     */
    public static function helpAreaFor(?string $routeName): ?array
    {
        foreach ([...self::NAVIGATION, self::FOOTER_NAVIGATION] as $section) {
            foreach ($section['items'] as $item) {
                if (is_array($item) && $routeName !== null && isset($item['active']) && str_ends_with($item['active'], '.*') && Str::is($item['active'], $routeName)) {
                    return ['key' => substr($item['active'], 0, -2), 'label' => __($item['label'])];
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    public function favoriteSlugs(): array
    {
        return $this->session->get('favorites', self::DEFAULT_FAVORITES);
    }

    /** @return array<string, array{name: string, icon: string, description: string}> */
    public function favorites(): array
    {
        $favorites = [];
        foreach ($this->favoriteSlugs() as $slug) {
            if (isset(self::MODULES[$slug])) {
                $favorites[$slug] = self::MODULES[$slug];
            }
        }

        return $favorites;
    }

    /** @return array<string, array{name: string, icon: string, description: string}> */
    public function otherModules(): array
    {
        return array_diff_key(self::MODULES, array_flip($this->favoriteSlugs()));
    }

    public function isFavorite(string $slug): bool
    {
        return in_array($slug, $this->favoriteSlugs(), true);
    }

    /** Adds or removes a module from favorites; returns true when it is now a favorite. */
    public function toggleFavorite(string $slug): bool
    {
        $favorites = $this->favoriteSlugs();

        if ($this->isFavorite($slug)) {
            $favorites = array_values(array_diff($favorites, [$slug]));
            $this->session->put('favorites', $favorites);

            return false;
        }

        $favorites[] = $slug;
        $this->session->put('favorites', $favorites);

        return true;
    }

    /** Mentions that are neither resolved nor dismissed, newest first. */
    public function openMentions(): array
    {
        $handled = $this->session->get('handled_mentions', []);

        return collect(self::MENTIONS)
            ->reject(fn ($mention, $ticket) => array_key_exists($ticket, $handled))
            ->map(fn (array $mention, int $ticket) => $mention + [
                'ticket' => $ticket,
                'received_at' => now()->subMinutes($mention['minutes_ago']),
            ])
            ->sortBy('minutes_ago')
            ->all();
    }

    public function handledMentionCount(): int
    {
        return count($this->session->get('handled_mentions', []));
    }

    /** @param 'resolved'|'dismissed' $status */
    public function handleMention(int $ticket, string $status): void
    {
        $handled = $this->session->get('handled_mentions', []);
        $handled[$ticket] = $status;
        $this->session->put('handled_mentions', $handled);
    }

    public function restoreMentions(): void
    {
        $this->session->forget('handled_mentions');
    }
}
