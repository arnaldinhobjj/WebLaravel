<?php

namespace App\Enums;

enum DashboardWidgetType: string
{
    case TicketSummary = 'ticket_summary';
    case TicketQueue = 'ticket_queue';
    case TicketsByStatus = 'tickets_by_status';
    case TicketsByPriority = 'tickets_by_priority';
    case TicketsByCategory = 'tickets_by_category';
    case ResolvedTrend = 'resolved_trend';
    case RecentActivity = 'recent_activity';
    case Table = 'table';
    case MyDay = 'my_day';
    case WhosIn = 'whos_in';
    case ChecksDue = 'checks_due';
    case Anniversaries = 'anniversaries';
    case ExpiringSoon = 'expiring_soon';
    case MonthlyTrends = 'monthly_trends';

    /** How far ahead the Work anniversaries widget looks, in days. */
    public const ANNIVERSARY_DAYS = 30;

    /** How far ahead the Expiring soon widget looks, in days. */
    public const EXPIRING_DAYS = 30;

    /** How many items the Expiring soon widget lists before linking to the report. */
    public const EXPIRING_ROWS = 8;

    /** How many months the Trends by month widget shows, this one included. */
    public const TREND_MONTHS = 6;

    /** Any one of these lets someone add the Trends by month widget. */
    public const TREND_PERMISSIONS = ['tickets.view', 'incidents.view', 'inspections.view', 'first_aid.view', 'work_permits.view', 'maintenance.view'];

    /** What someone sees on the Trends by month widget when none of its registers are theirs. */
    public const TREND_DENIED = 'You don’t have access to tickets, incidents, inspections, first aid, permits or maintenance.';

    /** Any one of these lets someone add the Checks due widget. */
    public const CHECKS_DUE_PERMISSIONS = ['pat.view', 'fire_safety.view', 'asbestos.view', 'lifting.view', 'fridges.view', 'ladders.view', 'defibrillators.view', 'safety_stations.view', 'building_certificates.view', 'racking.view', 'forklifts.view', 'lev.view', 'peeps.view_all', 'safety_roles.view', 'pressure.view', 'fgas.view', 'backups.view', 'access_reviews.view', 'continuity.view', 'legal.view', 'retention.view', 'stock.view'];

    public function label(): string
    {
        return match ($this) {
            self::TicketSummary => 'Ticket summary',
            self::TicketQueue => 'Ticket queue',
            self::TicketsByStatus => 'Tickets by status',
            self::TicketsByPriority => 'Open tickets by priority',
            self::TicketsByCategory => 'Open tickets by category',
            self::ResolvedTrend => 'Resolved per day',
            self::RecentActivity => 'Recent activity',
            self::Table => 'Table',
            self::MyDay => 'My day',
            self::WhosIn => 'Who’s in',
            self::ChecksDue => 'Checks due',
            self::Anniversaries => 'Work anniversaries',
            self::ExpiringSoon => 'Expiring soon',
            self::MonthlyTrends => 'Trends by month',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TicketSummary => 'Open, unassigned, urgent, overdue and recently resolved counts.',
            self::TicketQueue => 'The most pressing open tickets, highest priority first.',
            self::TicketsByStatus => 'How many tickets are in each status.',
            self::TicketsByPriority => 'Open tickets split by priority.',
            self::TicketsByCategory => 'Open tickets split by category.',
            self::ResolvedTrend => 'Tickets resolved or closed each day for the last 14 days.',
            self::RecentActivity => 'The latest replies and changes on tickets.',
            self::Table => 'Rows from a table you choose, with your own columns and filters.',
            self::MyDay => 'Your shift and room bookings today, actions due, keys you hold and policies to confirm.',
            self::WhosIn => 'Today’s in/out board: how many people are in the office, on site, at home or away, and who is in.',
            self::ChecksDue => 'Safety checks overdue or due soon: PAT retests, extinguisher services, emergency lighting tests, fire door inspections, asbestos re-inspections, lifting equipment examinations, ladders, defibrillators, eyewash stations and spill kits, fire risk assessments, building certificates, racking, forklifts, extraction (LEV), evacuation plans, safety role cover, fridges not read today, pressure systems, F-gas, backups, access reviews, continuity tests, the legal register, records retention and stock nearing its expiry date.',
            self::Anniversaries => 'Who reaches a work anniversary in the next '.self::ANNIVERSARY_DAYS.' days, and how many years.',
            self::ExpiringSoon => 'Certificates, contracts, insurance, licences, training and permits that run out in the next '.self::EXPIRING_DAYS.' days, or already have, from the registers each viewer can see.',
            self::MonthlyTrends => 'Tickets opened and resolved, incidents reported, inspections done late, first aid given, permits approved and maintenance not done by its due date, month by month for the last '.self::TREND_MONTHS.' months, from what each viewer can see.',
        };
    }

    /** Wide widgets take the full row unless resized; the rest sit two to a row. */
    public function isWide(): bool
    {
        return in_array($this, [self::TicketSummary, self::ResolvedTrend, self::Table, self::MonthlyTrends], true);
    }

    /** Whether the widget shows tickets, and so needs the tickets.view permission and has a scope. */
    public function isAboutTickets(): bool
    {
        return ! in_array($this, [self::Table, self::MyDay, self::WhosIn, self::ChecksDue, self::Anniversaries, self::ExpiringSoon, self::MonthlyTrends], true);
    }
}
