# Fort Vale

A Laravel 13 app that recreates the Fort Vale home screen sketch (a window with a sidebar that can be hidden, a title bar with settings and account menus, and **Favorites**, **Actions** and **Mentions**) plus a ticketing system at `/ticket`.

## Features

- **Favorites** – module tiles (Quality, Nuclear, Dispatch, CCTV, Health…). Click the star to unfavorite; use the **Add** tile to favorite other modules.
- **Actions** – YAML actions, GitHub Actions style (see [Actions (YAML)](#actions-yaml)). Run-button actions marked `show_on_home` appear in the home screen's Actions row.
- **Mentions** – mark as done (✓), dismiss (✕), or use the ⋮ menu to expand the message or copy the ticket number. The bell badge shows the open mention count.
- **Search** – `Ctrl/⌘ + K` filters favorites, actions and mentions as you type.
- **Tickets** (`/ticket`) – a real ticketing system stored in the database:
  - list with status tabs (Active, Open, In progress, Waiting, Resolved, Closed, All), filters for priority, category and assignee, sorting, search (including `#37941`) and pagination;
  - create tickets with a subject, category, priority, assignee and description;
  - a ticket page with a timeline of replies and changes, a reply box that can also change the status, and controls for status, priority, assignee, category and due date, plus *Assign to me* and *Mark resolved / Reopen*.
  - due dates: set one when opening a ticket (*Needed by*) or on the ticket page; open tickets past it show **Overdue** in red. The list filters by *Overdue*, *Due today*, *Due in 7 days* or *No due date*, and sorts by due date. The AI's `tickets.update` skill can set or remove it too.
  - **Change several tickets at once**: tick tickets in the list (or every ticket on the page) and set their status, priority or assignee together. Each ticket is changed as on its own page, so the timeline, emails and ticket actions all follow.
  - **Follow** a ticket (on its page) to get an email when someone replies or changes its status, like the requester and assignee do. *Following* above the list shows the tickets you follow.
  - **Saved views**: *Save this view* keeps the list's current tab, filters and sort under a name; it then opens with one click above the list. Each person has their own (up to 20).
  - **Saved replies** (`/ticket/replies`): text you use often, inserted from *Insert saved reply* in the reply box. `{requester}`, `{assignee}`, `{ticket}`, `{subject}` and `{me}` are filled in for the ticket. Each person has their own (up to 50).
  - **Close as a duplicate** (needs ticket editing): closes the ticket and links it to the original, with a note on both timelines and the duplicates listed on the original. *Not a duplicate* (or reopening it) removes the link.
  - **@mentions**: write `@username` in a reply to bring someone in. If they can see the ticket, they start following it and get a *You were mentioned* email instead of the reply email (switch it off under *Settings*). Mentions are highlighted in the timeline.
  - **Time spent** (needs ticket editing): log time on a ticket as `45m`, `1h 30m`, `1.5h` or `1:30`, with an optional note. The ticket shows the total and each entry; you can remove your own. The CSV export adds a *Time spent (min)* column for the same people.
  - **Export CSV** downloads the list as a spreadsheet, with the same tab, filters and order and only the tickets you may see.
  - Mention ticket numbers on the home screen link to their tickets, and **Request printer support** opens a prefilled new ticket.
- **Favorites and Actions carousels** – page back and forth with the arrow buttons (or the arrow keys when the row has focus).
- **Sign in** with email and password. Replies and changes are recorded under the person who is signed in.
- **Profile menu** (the avatar) – your tickets, tickets you opened, new ticket, *My actions*, *Settings* (including your password), *Tags and permissions* (if you may manage them), show/hide sidebar, and *Sign out*.
- **Dashboards** (`/dashboard`) – ticket numbers, queues and activity at a glance. See [Dashboards](#dashboards).
- **Directory** (`/directory`, *People → Directory*) – everyone at Fort Vale as cards: name, job title, department and email. Search by name, job title, username or email, or pick a department. A person's page shows their contact details, their `@username` for ticket mentions, and the others in their department, with *Write an email* (opens the Email page with them ticked), *Their tickets* and *Edit* for those allowed. Everyone may open it (permission *People directory: View*, on the Everyone tag). **Org chart** (`/directory/org-chart`, from the Directory) draws who reports to whom from each person's manager, with how many people are in each team; open anyone's part of it to see their team and the managers above them. People with no manager and nobody reporting to them are listed underneath. A manager who already reports to someone (directly or further down) can't be made their manager, so the chart never loops.
- **In/out board** (`/in-out`, *People → In/out*) – where everyone is today, or any day this week: in the office, working from home, on another site or out, with a short note. Approved leave shows as *On leave* without anyone setting it; people who haven't said are *Not set*. The board is sorted by where people are, with counts at the top, and your own row is highlighted. Set or change your entry for the chosen day beside the board, or clear it. Permissions: *In/out board* (view on the Everyone tag; everyone who can see it can set their own entry).
- **Shifts** (`/shifts`, *Operations → Shifts*) – the staff rota a week at a time: people down the side, days across, hours per person, and *On shift now* at the top. Planners *Add shifts* for one person on several days at once (a *To* time earlier than *From* is a night shift ending the next day; at most 16 hours), and *Copy last week* into the shown week, skipping anything that would overlap. Overlapping shifts for the same person are refused. *Only my shifts* filters the grid, and a person's directory page shows whether they're on shift now or their next shift. Permissions: *Shifts* (view on the Everyone tag; create, edit, delete for administrators).
- **Shift swaps** (`/shift-swaps`, *Operations → Shift swaps*) – anyone can offer one of their shifts in the next 60 days to a named colleague or to anyone, with a reason. *Up for grabs* lists offers they could take; taking one is refused if they already have an overlapping shift. A rota planner (`shifts.edit`) approves the swap, which moves the shift to the colleague (checked again for overlaps and that the shift hasn’t started or changed), or declines it with a reason. The shift stays with the person who offered it until then, and they can withdraw the offer. Uses the *Shifts* permission.
- **Timesheets** (`/timesheets`, *People → Timesheets*) – each person puts down their hours (to the quarter hour, up to 24 a day) and a note for each day of the week, Monday to Sunday, next to the hours they were rostered on Shifts. They can save a draft and send it once the week has started; a sent timesheet can’t be changed unless it is sent back. Their manager (*Reports to*) approves it or sends it back with a reason from *To approve*, and can’t decide their own. New *Timesheets* permission: view and create for everyone; *Approve or send back anyone’s timesheet* for tags with `overtime.approve`.
- **Overtime** (`/overtime`, *People → Overtime*) – claim extra hours for a day you worked: hours in quarter hours, rate (plain time, time and a half, double time) and what it was for. Claims must be within the last 60 days and no more than 16 hours a day. Pending claims can be cancelled. Someone with *Approve* decides in the **Approvals** inbox (approve, or reject with a reason), never on their own claims, and the claimant gets a bell notification. *Monthly totals* lists approved hours per person by rate with the hours to pay at plain rate, with a CSV for payroll. Permissions: *Overtime* (view and create for everyone; *Approve* for tags with `people.edit`).
- **Expenses** (`/expenses`, *People → Expenses*) – claim back money spent for work: the day, category, amount, where and what for, with a receipt (photo or PDF) attached when claiming or later. Claims must be within 90 days, and claims of £25 or more can't be approved until they have a receipt. Pending claims can be cancelled; receipts can be added or removed only while the claim is pending. Approvers decide in the **Approvals** inbox (reject needs a reason), never on their own claims, and the claimant gets a bell notification. A claim and its receipts are seen only by the claimant and approvers. *Monthly totals* shows approved expenses per person by category, and the CSV lists each claim for payroll. New *Expenses* permission: view and create for everyone, *Approve* for tags with `people.edit`.
- **Mileage** (`/mileage`, *People → Mileage*) – claim a business journey in your own vehicle: the day, from and to (tick *and back* to double the miles), what for, the miles, the vehicle and any colleagues travelling with you. It is paid at the HMRC approved rates: 45p a mile by car or van for the first 10,000 business miles in the tax year (6 April to 5 April) and 25p after, plus 5p a mile per work passenger; 24p by motorcycle; 20p by bicycle. Journeys waiting for approval or approved count towards the 10,000; rejected or cancelled ones don’t. Each journey becomes an expense claim (category *Mileage*) and is approved in the Approvals inbox like any other, with the journey and the rate breakdown on the claim; mileage needs no receipt, and can no longer be claimed as a plain expense. The page shows your journeys, car miles and totals for each tax year. Uses the *Expenses* permissions.
- **Suggestions** (`/suggestions`, *People → Suggestions*) – the suggestion box. Anyone posts an idea, anonymously if they like (no author is kept), and votes once per idea; the most-voted come first. Managers set the status (*New*, *Being looked at*, *Planned*, *Done*, *Not going ahead*, which needs a reason) with a reply, and the author gets a bell notification. Voting closes once an idea is done or declined. New *Suggestions* permission: view and create for everyone, edit (answer and remove) for tags with `people.edit`.
- **Petty cash** (`/petty-cash`, *People → Petty cash*) – cash tins for small purchases. Each tin has an opening float and a holder. Record each payment (up to £100, and never more than the tin holds) with a photo or PDF of the receipt, top the tin up, and count the cash: a count records how far it was over or short, and the expected balance follows what was actually there. The ledger shows a running balance and flags payments without a receipt. New *Petty cash* permission: view and edit for tags with `people.edit`.
- **Company cards** (`/company-cards`, *People → Company cards*) – company credit cards and their statement lines. Finance add a card for its holder (name, last four digits and an optional monthly limit) and paste the statement in, one payment per line as *date, paid to, amount* (refunds negative; lines already added are skipped), and the holder is told. The holder says what each payment was for and what kind it was, and attaches the receipt; finance then **Approve** it or **Query it** with a question, which the holder answers by explaining it again. Payments of £25 or more need a receipt before they are approved, nobody approves a payment on their own card, and approved payments keep their receipts. Holders see only their own cards; each card shows this month’s spend against its limit, and lines not explained within 7 days are flagged.
- **Thanks** (`/thanks`, *People → Thanks*) – thank a colleague publicly, for teamwork, working safely, looking after customers, going the extra mile or a good idea. The newest come first, this month's most thanked are listed alongside, and the person thanked gets a bell notification. Whoever sent a thank-you can take it back. New *Thanks* permission: view and create for everyone, edit (remove any) for tags with `people.edit`.
- **Pulse** (`/pulse`, *People → Pulse*) – one question a week: how was your week, 1 to 5, with an optional comment. Answers are anonymous: they hold no name, no time and a random id (so their order gives nothing away), and a separate list of who has answered each week stops second answers. Results show the last 12 weeks (answers, average and spread) and each week's comments, but only for weeks with 3 or more answers. New *Pulse survey* permission: view (answer) for everyone, *See results* for tags with `people.edit`.
- **Emergency contacts** (`/emergency-contacts`, linked from *Settings* and your directory page) – everyone keeps up to two people to call if something happens to them at work, with how they are related and one or two phone numbers. They show on your own directory page, and on other people's only for holders of the new *Emergency contacts* permission (given to tags with `people.edit`), with numbers you can tap to ring.
- **PPE** (`/ppe`, *People → PPE*) – protective equipment issued to people: item (boots, hi-vis, hard hat, glasses, gloves, ear defenders, respirator, overalls, harness or other), make, size, how many, issue date and replace-by date, which defaults to the item's usual life (3 months for gloves, 12 for boots, 36 for a hard hat…). Tabs *Due for replacement* (within 30 days or overdue), *Issued* and *Returned*, with search by person. *Replace* takes the old item back and issues a new one of the same; *Handed back* just takes it back. Each person has a page with what they have now and their history, and can always see their own. Permissions: *PPE* (view, create = issue, edit = replace, hand back, remove; given to tags with `people.edit`).
- **Training** (`/training`, *People → Training*) – a matrix of people and courses showing each person's latest completion: green while valid, amber when it runs out within 30 days, red once expired, with counts at the top and an *Only expired or running out* filter (plus a department filter). *Record training* records one course for several people at once (a whole session), and the expiry follows from the course's validity (or never, for courses like a site induction). *Courses* adds, renames and changes validity (existing records keep their expiry). A person's directory page lists their training and all past records; your own expiries show on the Calendar. Permissions: *Training* (view on the Everyone tag; record, manage courses and remove records for administrators).
- **Training requests** (`/training-requests`, *People → Training requests*) – anyone can ask to go on a course from the training matrix or any other training, with the provider, cost, when they need it by and how it helps in their job. Their manager (*Reports to*) approves or declines it, with a reason when declining; people with no manager set go to the training administrators. Administrators book approved requests for a date and, once it has happened, mark them attended, which adds the completion to the training matrix for matrix courses. The person can cancel while it’s open. Tabs for your own requests, your team’s and (administrators) everyone’s. New *Training requests* permission: view and create for everyone; *Decide anyone’s request, book them and mark them attended* for tags with `training.edit`.
- **Skills matrix** (`/skills`, *People → Skills*) – the skills a team needs (with an optional category) across the top and people down the side, each rated 1 learning, 2 can do with help, 3 can do on their own or 4 can teach others. Each skill shows how many people can do it on their own; fewer than two is flagged, and the skills short of cover are listed at the top. Filter by department or category. Open a person to see who rated each skill and when; their manager or anyone who edits skills sets their levels (blank removes one, and an unchanged level keeps who rated it). Permissions: *Skills matrix* (view on the Everyone tag; edit, to add skills and rate anyone, for tags that edit training).
- **Toolbox talks** (`/toolbox-talks`, *People → Toolbox talks*) – short safety talks given on the floor: topic, date, who gave it, where, key points and who heard it (at least one person). Everyone sees the list, newest first and searchable by topic, and a *Talks I heard* tab with how many they've heard this year. Whoever recorded a talk (or anyone who edits toolbox talks) can remove it. Permissions: *Toolbox talks* (view on the Everyone tag; create and edit for tags that record training).
- **DSE** (`/dse`, *People → DSE*) – display screen equipment self-assessments: an eight-question workstation checklist (screen height and glare, chair, feet, keyboard and mouse, space, breaks, aches and pains), each answered yes or no, with comments required when anything is a no. Your page says when your last one was and when the next is due (a year later), and lists your past assessments. Reviewers have a *To review* tab of assessments with issues, oldest first, and mark each reviewed with what was done; one can only be reviewed once. Permissions: *DSE assessments* (view and create on the Everyone tag; edit, to review, for tags that edit people).
- **Inspections** (`/inspections`, *Operations → Inspections*) – checklists such as a weekly warehouse walk or a monthly first aid kit check. *Start an inspection* copies the checklist's items, so editing a checklist later doesn't change inspections already started. Each item is marked *Pass*, *Fail* or *N/A* with an optional note; answers can be saved for later, and *Save and finish* needs every item answered and a note on each failure. On a finished inspection, each failed item can raise corrective actions with an owner and due date; they appear under *Corrective actions* and link back to the inspection. Tabs *In progress*, *With failures*, *Done*. *Checklists* (one item per line) are managed by people with *Edit*. Permissions: *Inspections* (view and create for everyone; edit and delete for tags with `people.edit`).
- **Hazardous substances** (`/substances`, *Operations → Substances*) – the COSHH register: each substance's GHS hazards, supplier, where it is stored and how much, what it is used for, controls and PPE, first aid and who is responsible. Safety data sheets are attached to the substance. Each assessment is reviewed every 12 months; *Review due* lists those due within 30 days, overdue or never reviewed, and *Reviewed today* restarts the clock. Substances no longer kept move to their own tab. Search by name, supplier or store and filter by hazard. New *Hazardous substances* permission: view for everyone, create, edit and delete for tags with `people.edit`.
- **Eyewash and spill kits** (`/safety-stations`, *Operations → Eyewash and spill kits*) – every plumbed eyewash, eyewash bottle station, drench shower and spill kit (general, oil or chemical), where it is and when its contents expire. Plumbed eyewashes and showers are flushed weekly; bottle stations and spill kits are checked monthly, each against the points that suit it (flow and covers; bottles sealed and in date; kit stocked, sealed and with gloves and goggles; plus easy to reach and signed). Unticking any point fails it and needs a note; restocking at a check records the new expiry date. Everyone starts on the full list to find the nearest one; checkers start on *Needs attention* (failed, expired, never or overdue, due soon, expiring within 30 days). Filter to eyewash or spill kits. New *Eyewash and spill kits* permission: view for everyone; edit and *Record checks* for tags with `buildings.edit` or `substances.edit`.
- **Incidents** (`/incidents`, *Operations → Incidents*) – report an injury, near miss, security, environmental, property damage or fire incident with its severity, time and place. Reporters see and add notes to their own reports; people who *See every incident* see them all, with tabs (Open, Closed, All), type and severity filters, search, and a *days since the last injury* counter. Investigators set the status, severity and investigator and write the outcome (required to close); each change is logged on the incident's timeline. Permissions: *Incidents* (view and create on the Everyone tag; edit and *See every incident* for administrators).
- **Maintenance** (`/maintenance`, *Facilities → Maintenance*) – recurring checks and servicing (test the fire alarm weekly, service a forklift every 90 days…) in the order they are due, marked *Overdue*, *Due today* or *Due* within a week. Tabs *Due soon* and *All tasks*, search by task or asset, and *Assigned to me*. *Done today* (or *Mark as done* on a past date, with a note) logs the work and moves the next due date on by the task's interval; logging an older date only adds it to the log. Each task keeps its log. The assignee may mark their own task done; tasks assigned to you show on the Calendar. Permissions: *Maintenance* (view on the Everyone tag; new task, edit and remove for administrators).
- **Leave** (`/leave`, *People → Leave*) – anyone asks for days off (*Annual leave*, *Sick*, *Unpaid*, *Other*); weekends don't count, requests can't overlap, annual leave can't start in the past (sick days can) and stays within 25 days a year. Someone with *Approve* (never for themselves) approves or declines it, seeing the shifts the person has in that time; a decline needs a note. People cancel their own request while it waits or before it starts. Tabs: *Mine*, *To approve*, *Who's away* (approved leave from today), *All*. Approved leave is on the calendar (yours, and everyone's for approvers) and waiting requests are in **Approvals**. Permissions: *Leave* (view on the Everyone tag; *Approve* is an extra). Approvers have a **Balances** page (`/leave/balances`) with everyone's annual leave taken, waiting and left out of the allowance, plus approved sick days, in working days for a chosen year, with a CSV export.
- **Return to work** (`/return-to-work`, *People → Return to work*) – after approved sick leave ends, whoever approves leave records a return-to-work interview: when it was held (once they're back), whether they're fit to work, any adjustments (needed when they're not fully fit) and notes. *Due* lists sick leave from the last 60 days without an interview, never your own; *Done* lists past interviews. One interview per spell of sick leave. Permission: *Leave: Approve or decline other people’s leave*.
- **Sickness absence** (`/sickness`, *People → Sickness*) – approved sick leave over the last 52 weeks for each person: spells (back-to-back sick leave, even over a weekend, is one spell), working days and the Bradford score (spells × spells × days), with the stage it reaches: informal chat from 50, first review from 125, formal review from 400. Highest scores first; each person’s page lists their spells. New *Sickness absence* permission: everyone sees their own record and their reports’; *See everyone’s sickness record (HR)* goes to tags with `onboarding.edit`.
- **Teams** (`/teams`, *People → Teams*) – teams across departments (first aiders, fire wardens, night crew) with a lead and members, and the training every member needs. Cards show the members, how many are on shift now and the training gaps. A team's page lists its members with their shift right now and, per required course, whether their latest completion is valid, running out, expired or missing. *Email the team* opens the Email page with every member ticked. A person's directory page lists their teams. The lead may change a team's members. Permissions: *Teams* (view on the Everyone tag; create, edit and delete for administrators).
- **Onboarding** (`/onboarding`, *People → Onboarding*) – a checklist for each new starter, copied from a standard task list (ordering equipment, accounts, badge, induction, PPE and so on) when it is made, so later changes to the list leave existing checklists alone. Each task is ticked off with who did it and when, and can be unticked. Checklists in progress show a progress bar; finished ones are listed below. New *Onboarding* permission (view, edit) for tags with `people.edit`.
- **Leavers** (`/leavers`, *People → Leavers*) – the same for people leaving: a checklist copied from the standard leaver list (changes to the list don’t touch existing checklists), ticked off with who did each task, sorted by last day. Each leaver’s page also lists what the registers say they still have to hand back: keys not returned, equipment on loan, their locker, current parking permits and badges, keys or fobs not returned or reported lost, linked to the register when you may see it. Uses the *Onboarding* permissions, now labelled *Onboarding and leavers*.
- **Exit interviews** (on each leaver’s checklist page, `/leavers/{id}#exit-interview`) – HR record when it was held, the reasons the leaver gave (pay, progression, their manager, workload, hours, commute and so on), whether they’d come back and anything else they said, and can correct it later. The Leavers page shows HR how often each reason came up over the last 12 months and how many would come back. Only people with `onboarding.edit` see or record exit interviews.
- **Right to work** (`/right-to-work`, *People → Right to work*) – one right-to-work check on file for everyone: when, how (original documents, Home Office online check or an identity service provider) and against what, with no time limit or until a date. *Needs attention* lists people with no check on file, permission that has run out, and follow-ups due within 60 days. New *Right to work (HR)* permission: view and edit for tags with `onboarding.edit`; nobody else by default.
- **Probation** (`/probation`, *People → Probation*) – HR start a probation for a new starter (six months by default, up to twelve), which sets its midpoint and end dates. Their manager records the midpoint review (on track or concerns raised) and the end review, which passes it, extends it by up to six months or ends it; notes are required each time. Open probations are listed by what needs doing next: end review overdue, end review due within 14 days, then midpoint review due. New *Probation* permission: everyone can see their own probation and review the people who report to them; *Start probations and see everyone’s (HR)* goes to tags with `onboarding.edit`.
- **One-to-ones and appraisals** (`/one-to-ones`, *People → One-to-ones*) – managers write up one-to-ones (with the date of the next one) and yearly appraisals (with an overall rating) for the people who report to them, using *Reports to* on each person. The person can add their own notes to any meeting about them. *My team* shows each report’s last one-to-one and when their appraisal is due: a year after the last one, or a year after they started; due within 30 days or overdue is flagged. New *One-to-ones and appraisals* permission: everyone can see their own and write up their reports’; *See and write up everyone’s (HR)* goes to tags with `onboarding.edit`.
- **Health surveillance** (`/health-surveillance`, *People → Health surveillance*) – who needs regular health checks because of their work (hearing, skin, lung function, hand-arm vibration, eyesight, night work) and why, and each check: fit, fit with restrictions or referred to occupational health, who did it and when the next is due (the usual interval unless a date is given). Notes are required unless they’re fit. *Needs attention* lists referrals to follow up, checks overdue or never done, and checks due within 30 days. New *Health surveillance (HR)* permission: view and edit for tags with `onboarding.edit`; nobody else by default.
- **Patrols** (`/patrols`, *Security → Patrols*) – patrol routes as checkpoints in order, optionally for one building and to be walked every so many hours (routes not walked in time show *Overdue*). *Start patrol* opens the walk: tick each checkpoint with an optional note, or *Something's wrong* with what was wrong, which offers *Report as an incident* with the incident form filled in. *Finish patrol* counts unchecked checkpoints as missed. The patrols page shows who is out on patrol now, each route's last patrol and recent patrols with what they found; a route's page has its history. Editing a route's checkpoints keeps the history of the ones that stay. Finished patrols show in Activity. Permissions: *Patrols* (view on the Everyone tag; *Create* walks patrols, *Edit* plans routes, *Delete* removes them). The seed data adds a *Security* tag that walks patrols.
- **Lock-up checks** (`/lock-up`, *Security → Lock-up checks*) – whoever locks a building up at night goes through its checklist: tick each point once it's secure (leave it unticked, with a note, if it isn't) and say whether the alarm is set. Points left unticked and an alarm not set count as problems, and the people who change the checklist get a bell straight away; the check's page offers *Report as an incident*. The page shows each building's last lock-up and what it found, then recent lock-ups. **Checklist** is one point a line for every building, then extra points for each building; changing it keeps past lock-ups as they were. Permissions: *Lock-up checks* (view and create for tags that walk patrols; edit, to change the checklist, for tags that plan patrol routes).
- **Alarm activations** (`/alarms`, *Security → Alarm activations*) – each time a building's intruder alarm went off: when, which zone, the cause (not known yet, intruder or break-in, false alarm, set off by staff, fault or planned test), who attended and how many minutes it took them, whether the police were called (with their reference) and when it was reset. Record it straight away and fill in the cause later; whoever recorded it can change it, as can anyone who edits alarms. A break-in rings the bell for the people who edit alarms. The page counts this month's activations and those whose cause isn't known, and names the buildings with two or more false alarms, set-offs by staff or faults in the last 12 months, which the police count against a site when deciding whether to keep responding. Filter by building and cause. Permissions: *Alarm activations* (view and create for tags that walk patrols; edit for tags that plan patrol routes).
- **CCTV requests** (`/cctv`, *Security → CCTV requests*) – asking to view or copy footage: why (incident on site, police, subject access request, insurance claim or internal investigation), who is asking when it's the police, the person filmed or an insurer, which cameras and the times, and what happened. The recorder keeps 31 days, so older footage can't be asked for, and one request covers at most 24 hours. Whoever manages CCTV gets a bell, approves or refuses (saying why), then records who the footage went to and how (viewed on site only, encrypted USB stick, secure download link or disc) and until when our copy is kept (90 days by default). Footage only viewed on site closes the request; a copy shows under *Copies held* until it is marked deleted, and once past its date it is flagged *Delete the copy*. The asker gets a bell with the decision. Footage is personal data, so people only see their own requests unless they manage CCTV. Permissions: *CCTV requests* (view and create, to ask, for tags that see every incident; *Decide and release footage, and see every request* also for tags that plan patrol routes; nothing on the Everyone tag).
- **Contractors on site** (`/contractors`, *Security → Contractors*) – signing contractors in and out: the company (or pick the supplier), whoever is in charge and how many are in their team, the work and where, who's looking after them and when they expect to leave. Signing in needs their risk assessment and method statement checked, and an in-date site induction on record for that name and company (see *Inductions*) or a tick to say they've just been inducted. Whoever is looking after them gets a bell. Tabs show who's on site now (with how many people), today's visits and all visits; anyone still here after the time they gave is flagged. *Sign out* when they leave. Permissions: *Contractors on site* (view and create, to sign in and out, for tags that sign visitors in; edit, to correct a visit, for tags that plan patrol routes).
- **Fire roll call** (`/roll-call`, *Security → Fire roll call*) – when the alarm sounds, start a roll call (a fire drill or a real alarm) on your phone. It lists everyone who may be on site at that moment: staff in the office or who haven't said where they are today on the in/out board (people working from home, on another site, out or on leave are left off), the visitors signed in and the contractors signed in (with their team size). Tick each person *Safe* or *Not on site* at the assembly point (*Undo* puts them back); visitors and contractors are listed first. Add anyone who turns up but wasn't on the list. Only one roll call runs at a time; everyone else who takes roll calls gets a bell when it starts. *Finish* records how many minutes it took and any notes, and past roll calls show how many were accounted for. Permissions: *Fire roll call* (view and create for tags that edit the fire safety log or sign visitors in).
- **Access control** (`/access`, *Security → Access control*) – badges, keys and fobs issued to people: number, holder, which buildings they open (or every building), issued and expiry dates and a note. Tabs *In use*, *Running out* (within 30 days), *To collect* (expired but not returned), *Returned or lost* and *All*, with search by number or holder and a kind filter; *Returned* and *Lost* close one with the date. A number can't be given out twice while it is still out. The visitor badges currently out are listed alongside. A person's directory page lists their badges and keys, to them and to people who see the register. Permissions: *Access control* (administrators; the seed data's *Security* tag may view it).
- **Utilities** (`/utilities`, *Facilities → Utilities*) – electricity, gas and water meters per building, each read every so many days. The list shows each meter's last reading, its use per day since the reading before, and when the next reading is due (*Overdue* once late); a period that uses more than 1.5× the meter's usual daily use is flagged *Unusually high*. A meter's page has a bar chart of the last 12 periods and every reading with the use since the one before. Readings can't go down (or above a later one): a replaced meter is added as a new meter. **Export CSV** downloads every reading of the listed meters with the use per period. Permissions: *Utilities* (view on the Everyone tag; *Create* records readings, *Edit* manages meters, *Delete* removes readings and meters).
- **Suppliers** (`/suppliers`, *Logistics → Suppliers*) – the companies Fort Vale buys from, with a category, a contact, phone, email and our account number. Each is *Approved*, *On hold* or *Blocked*; only approved suppliers can be put on a new purchase order or have one submitted or approved. Search by name, contact or account number and filter by category or status. A supplier's page lists its purchase orders, and one that has orders can't be removed (block it instead). **Scorecards**: rate a supplier 1–5 on quality, delivery and price, either for a received purchase order (each order once; a received order has a *Rate …* button) or in general, with a comment. The supplier page shows the average scores and every rating, and the list shows the overall score. Permissions: *Suppliers* (view on the Everyone tag; *Rate suppliers* goes to tags that can raise purchase orders). **Certificates** on the supplier page record insurance and ISO certificates with the date each runs out, one of each kind; adding the same kind again renews it. Expired ones, and ones running out within 30 days, are flagged on the page and on the supplier list. People with *Edit* add, renew and remove them.
- **Purchase requests** (`/purchase-requests`, *Finance → Purchase requests*) – anyone asks for something to be bought, numbered *REQ-0001* on: what, how many, a rough cost, when it’s needed, what it’s for, a link to it and the supplier if they know one. Purchasing are told straight away. They see every request and either **Raise a draft order** (pick the supplier, quantity and price each; the request is copied into a draft purchase order to check and submit) or **Decline** it with a reason; the person who asked is told either way, and can withdraw it while it waits. Everyone else sees only their own requests. Requests waiting over 3 working days are flagged.
- **Purchase orders** (`/purchase-orders`, *Finance → Purchase orders*) – an order to a supplier with priced lines (quantity × price each, stored in cents; the symbol comes from `FORTVALE_CURRENCY`, £ by default), a needed-by date and optionally the work order it is for (**Order parts** on a work order fills that in). It is saved as a draft, then goes *Waiting for approval* → *Approved* or *Rejected* → *Received*, and can be cancelled until it arrives; a rejected or waiting order can go back to draft to be changed. A line can be for a stock item (picked in the form, or filled in by **Reorder** on a stock item). Once approved, **Book in what arrived** records how many of each line came, possibly in several deliveries: stock lines go into the chosen warehouse as stock movements that link back to the order, and the order becomes *Received* when everything is here. The requester (or anyone with *Edit*) changes, submits, books in and cancels it; someone with *Approve* decides, but never on their own order, and a rejection needs a note. The requester gets the *Your purchase order was approved or rejected* email (a template, and a choice in Settings). Tabs: *Open*, *To approve*, *Mine*, *Closed*, *All*; the page shows the value of open orders, and **Export CSV** downloads the list. Every step is on the order's timeline. Permissions: *Purchase orders* (*Approve* is an extra; nothing on the Everyone tag).
- **Invoices** (`/invoices`, *Finance → Invoices*) – supplier invoices with the number (unique per supplier), amount, issue and due dates, usually for a purchase order of the same supplier (**Log invoice** on an approved or received order fills it in). The invoice page checks it against the order: a different amount, an order not received yet or a second invoice for the same order are listed before approving. Someone with *Approve invoices for payment* approves it, but not an invoice they logged; *Edit* records the payment (date and reference); either can dispute it with a reason, and *Edit* sends it back to approval once sorted. Tabs: *To approve*, *To pay*, *Overdue*, *Disputed*, *Paid*, *All*, with the unpaid and overdue totals, and CSV export. Permissions: *Invoices* (*Approve* is an extra; nothing on the Everyone tag).
- **Budgets** (`/budgets`, *Finance → Budgets*) – each department's budget for a year. Purchase orders count against the requester's department in the year they were approved: received ones are *spent*, approved ones *committed*, and ones waiting for approval are shown apart. Each row shows what is left and a bar that turns amber from 90% and red over 100%. *Edit* sets every department's amount in one form (empty removes it). A purchase order waiting for approval shows its department's budget and whether approving it would go over. Permissions: *Budgets* (view, edit).
- **Contracts** (`/contracts`, *Finance → Contracts*) – agreements with suppliers: start and end date (or open-ended), notice period, whether it renews by itself and for how long, yearly value, an owner who decides on renewal, and notes. A contract that renews by itself rolls its end date forward, so its page always shows the current term and the last day to give notice; from 45 days before that date it is listed under *Decide soon*, with a warning on its page. Tabs: *Running*, *Decide soon*, *Ended*, *All*; search by title or reference and filter by supplier. Notice dates and term ends show on the calendar, and a supplier's page lists its contracts. Permissions: *Contracts*.
- **Subscriptions** (`/subscriptions`, *Finance → Subscriptions*) – software paid for by the month or year: what it is and who it’s from, what kind it is, the price, licences paid for and in use, the next renewal date, whether it renews by itself, the days’ notice needed to cancel and who looks after it. The page totals the cost a year and a month, counts those renewing in the next 60 days and unused licences, flags subscriptions using under 80% of their licences, shows the last day to give notice (amber within 14 days) and flags a renewal date that has passed without being recorded. **Renewed** moves the renewal date on a month or a year, with a new price if it changed; **Cancel** records when it ends and moves it to *Cancelled*.
- **Insurance** (`/insurance`, *Finance → Insurance*) – each policy’s cover (buildings and contents, employers’ and public liability, motor fleet, goods in transit, cyber, engineering inspection), insurer and broker, policy number, dates, premium, excess and sum insured, and who looks after it. The page totals the premiums in force, flags policies ending within 60 days (red within 14), and lists open claims and what was paid out this year. On a policy, **Record a claim** with when it happened, what happened and a rough cost (it says when that is within the excess); a claim is then made to the insurer with their claim number, and **Settled** with what they paid or **Turned down** with why, or withdrawn. Claims not made within 30 days of the incident, or with the insurer 30 days without an answer, are flagged to chase. **Renewed** moves the policy on a year with the new premium and policy number.
- **Gifts and hospitality** (`/gifts`, *Finance → Gifts and hospitality*) – everyone declares gifts and hospitality they were offered or gave: which way, gift or hospitality, who from or for (and the supplier, if they are one), what it is, a rough value, when and why. Anything under £50 is just *Noted*; from £50 it *Waits* for someone with *Manage*, who gets a bell and approves or declines it (a decline needs a note; never their own declaration). The person is told either way, and a declined gift they received has to be given back: they mark the day on the page, and it shows *to give back* (overdue after 7 days) until then. A waiting declaration can be withdrawn. Each declaration lists the other gifts with the same company or person in the last year. Tabs for managers: *To decide*, *Mine*, *All*; everyone else sees only their own. Permissions: *Gifts and hospitality* (*View*, *Create*; extra *Manage*), view and create on the Everyone tag, manage on tags that approve expenses.
- **Declarations of interest** (`/interests`, *Finance → Declarations of interest*) – everyone declares interests outside their job that could clash with it (shares or money in a company, a directorship or trusteeship, a second job, family or a close friend somewhere), with who it's with (and the supplier, if they are one), the details and since when, and marks it as ended when it stops. Someone with *Manage* gets a bell, reviews each declaration (never their own) and notes what has been put in place; the person is told. Everyone confirms once a year that their declarations are up to date, or that they have nothing to declare (not while they have a current one); managers see who hasn't confirmed in the last 365 days. A purchase order for a supplier you've declared an interest in tells you so while it's open. Tabs for managers: *To review*, *Current*, *Ended*, *Not confirmed*, *Mine*; everyone else sees only their own. Permissions: *Declarations of interest* (*View*, *Create*; extra *Manage*), view and create on the Everyone tag, manage on tags that edit people.
- **Data requests** (`/data-requests`, *Governance → Data requests*) – requests from people about the data held on them (a copy, a correction, erasure, restriction, moving it elsewhere, or objecting to a use), logged with who made it, how to reach them, the staff member if they work here, and who answers it (they get a bell). Each is due a month after it arrived, or the last day of the next month when there's no matching day. Recording that proof of identity was asked for stops the clock until it arrives; it then runs a month from that day. A complex request can be extended once by two months while still in its first month, with the reason. Closing it records whether it was answered, refused or withdrawn and what was sent or why it was refused. Tabs: *Open* (soonest due first), *Overdue*, *Closed*. Permissions: *Data requests* (*View*, *Create*, *Edit*), all three on tags that see the compliance report.
- **Policies** (`/policies`, *Workspace → Policies*) – company policies people must read and confirm. Each is for everyone or for people with one tag, with an optional owner and summary. The text is shown as paragraphs and ends with *I have read and understood… Confirm*. Changing the text publishes a new version, with an optional *What changed* note, and everyone it is for is asked to confirm again; changing only the title, summary, owner or audience doesn't. The sidebar badge counts policies you still need to confirm, and earlier versions can be read from the *Versions* list. People who edit policies see how many have confirmed each one and who hasn't. Permissions: *Policies* (view for everyone; create, edit, delete for tags with `people.edit`).
- **Meetings** (`/meetings`, *Workspace → Meetings*) – meeting minutes: title, date, who was there (ticked from the directory) and notes, newest first and searchable by title, with how many actions are still open. On a meeting, whoever wrote it up (or anyone who edits meetings) adds **actions** with an owner and an optional date; the owner is told in the bell, and the owner or the meeting's editors tick it **Done** (or reopen it). Your open actions are listed beside the meetings, soonest first, overdue ones in red. Permissions: *Meetings* (view and create on the Everyone tag; edit, to change anyone's, for tags that edit people).
- **Events** (`/events`, *Workspace → Events*) – socials, open days and training days, soonest first, with tabs for what's coming up, what you've signed up to and past events. An event has a start (and optional end), where, an optional number of places, an optional time sign-ups close and an optional question for people signing up ("Any dietary needs?"). **Sign me up** takes a place, or once it is full puts you on the **waiting list**; when someone can't make it, or the organiser adds places, the first person waiting moves up and is told in the bell. Everyone sees who is going; the organiser (and anyone who edits events) also sees the answers. **Add to calendar** downloads it as a calendar file. Cancelling an event tells everyone signed up. Permissions: *Events* (view on the Everyone tag; create, to put one on and change your own, and edit, to change anyone's, for tags that post announcements).
- **Knowledge base** (`/knowledge-base`, *Workspace → Knowledge base*) – how-to articles grouped by category, searchable by any words in the title, summary or text, with the most-read ones beside them. An article is plain paragraphs (a blank line starts a new one) with an optional summary; untick *Published* to keep it as a draft that only writers see. Readers answer **Did this help?** (pressing the other button changes their answer) and a *No* points them to raising a ticket; the list shows how many found each one helpful. Related articles in the same category are listed beside it. Permissions: *Knowledge base* (view on the Everyone tag; create, to write and change your own, edit, to change anyone's, and delete for tags that assign tickets or edit policies).
- **Announcements** (`/announcements`, *Workspace → Announcements*) – notices to everyone or to the people with one tag (directly or through their department), optionally until a date. Unread ones show at the top of the home screen and as a count in the sidebar until you press **Got it**. Whoever posted one (or anyone with *Edit*) sees who has read it and who hasn't. Permissions: *Announcements* (view on the Everyone tag).
- **Approvals** (`/approvals`, *Workspace → Approvals*) – one inbox for everything waiting for your decision: submitted purchase orders (with whether approving goes over the department's budget), invoices to approve for payment (flagged when they don't match their order) other people's leave, permits to work, overtime and expenses, submitted timesheets and training requests (anyone's if you approve them, otherwise your own team's) and shift swaps someone has taken (for rota planners), each with a link to decide. Things you requested or logged yourself go to someone else. The sidebar shows how many are waiting. Shown to anyone who approves any of these, or who manages someone.
- **Shipments** (`/shipments`, *Logistics → Shipments*) – deliveries coming in (from a supplier, often for a purchase order; **Expected delivery** on an approved order fills it in) and consignments going out, with the carrier, tracking number (linked to the carrier's tracking page for DHL, UPS, FedEx, DPD and Royal Mail), packages, building and expected day. Tabs: *Today* (due or arrived today), *Expected*, *Late*, *Done*, *All*; search by what, who, tracking or #number. **Received** / **Delivered** and **In transit** are one click; receiving a delivery for an approved purchase order marks that order received, noted on its timeline. Shipments also show on the calendar. Permissions: *Shipments* (view on the Everyone tag; *Create* logs them, *Edit* changes and receives them).
- **Delivery discrepancies** (`/discrepancies`, *Logistics → Discrepancies*) – deliveries that arrived short, over, damaged, wrong, missing altogether or with the wrong paperwork: the supplier (taken from the purchase order when one is picked), the day it arrived, the item, quantities expected and received, the value affected and details. Whoever raised the purchase order gets a bell. Track it from *Not raised yet* to *Raised with supplier* (dated today unless you give a date, with their reference) to *Resolved* – by a credit note (with its amount), a replacement, a return or keeping it as delivered – or *Written off*. The page shows what's open and its value, anything with the supplier for more than 7 days, and what was credited this year, filtered by supplier. Permissions: *Delivery discrepancies* (view and create, to record them, for tags that handle shipments or docks; edit, to settle them, for tags that book goods in or edit suppliers).
- **Returns to supplier** (`/supplier-returns`, *Logistics → Supplier returns*) – goods going back to a supplier (faulty, arrived damaged, wrong item, not needed, or for a warranty repair), numbered *RTN-0001* on, with up to 20 items, each free text or a stock item, with an optional price. *Send back* on an open delivery discrepancy starts one with the item filled in. Record the supplier's return number when they authorise it, then *Mark as sent* with the date, carrier and tracking number: stock items are booked out of the store they leave from (refused if there isn't enough there). Finish with the credit received, or close it without one and say why. Late returns are flagged: authorised but not sent within 7 days, or sent with no credit after 30. Permissions: *Returns to supplier* (all, for tags that book goods in or edit suppliers; view for purchase order approvers).
- **Customer returns** (`/customer-returns`, *Logistics → Customer returns*) – goods customers send back, numbered *CR-0001* on: the customer, their order number, what's coming back (a stock item or a description), how many and why (faulty, damaged in transit, wrong item, no longer wanted, warranty). Record it when it's agreed and *Mark received* when it arrives (or tick that it's already here), or close it as never arrived. Then inspect and settle it: its condition, and whether it was refunded (with the amount), replaced, repaired or refused (with a reason). A stock item in a condition to sell again goes back into the warehouse you pick. Returns expected for over 14 days, or waiting over 3 days to be inspected, are flagged. Permissions: *Customer returns* (all, for tags that book goods in or send shipments).
- **Returnable packaging** (`/packaging`, *Logistics → Packaging*) – pallets, roll cages and crates that come in with deliveries and go back out. Record each movement (received from, or sent back to, a supplier or haulier, with a date and reference), and the page shows the balance with each: how many of theirs we're holding, how many of ours they have and what that's worth in deposits. Balances that haven't moved in 60 days are flagged. Names are matched whatever their case, so *palletways* and *Palletways* add up together. Kinds of packaging, each with an optional deposit, can be added or stopped. Permissions: *Returnable packaging* (all, for tags that book goods in or run the docks; view and record for tags that send shipments).
- **Couriers** (`/couriers`, *Logistics → Couriers*) – parcels going out. Anyone can ask for one (recipient, address, what's in it, how many parcels, the service and when it's needed by), and gets a number to label it with; those who book couriers get a bell. They book it with a carrier (DPD, Royal Mail, Parcelforce, DHL, UPS or other) with the collection day, tracking number and cost, then mark it collected and delivered, or not delivered with what went wrong. Whoever asked is told when it's booked (with the tracking number, linked to the carrier's site), delivered or not, and can cancel until it's booked. A booking not collected on its day, or on its way for more than 5 days, is flagged. Everyone sees their own; those who book see all, with the month's spend. Permissions: *Couriers* (view and ask for everyone; all for tags that run the mailroom or send shipments).
- **Mailroom** (`/mailroom`, *Logistics → Mailroom*) – reception logs parcels and letters as they arrive: who for, size, carrier, sender, tracking number and shelf. The person gets a bell notification, and the delivery shows in their *My day* widget and on *My post* (`/mailroom/mine`, open to everyone, own post only). Tabs *Waiting* (oldest first, flagged after 3 days) and *Collected*, with search by person, sender or tracking number. *Hand over* records who collected it (the person by default, or someone collecting for them). New *Mailroom* permission (view, create, edit) for tags with `people.edit`.
- **Warehouses and stock** (`/stock`, *Logistics → Warehouses*) – the items kept in stock (SKU, unit, minimum level, reorder quantity, usual supplier and price) and how many are in each warehouse. An item's page shows its stock per warehouse and every movement: **Goods in**, **Goods out** (with a reason), a **Move** between warehouses, or a **Count** that sets the level and records the difference; taking out more than is there is refused. The *Low stock* tab lists items below their minimum, and **Reorder** on one opens a purchase order for its supplier with the item, the reorder quantity (or the shortfall, if bigger) and its price filled in. **Reorder suggestions** (`/stock/reorder`, the *Reorder* button) list everything below its minimum less what's still to arrive on open purchase orders (drafts included), grouped by supplier, with the quantity to bring it back up; untick or change any and raise one draft purchase order per supplier in one go (needs *Create* on purchase orders). Items already covered by open orders are listed separately, and blocked or on-hold suppliers, or items with no supplier, can't be ordered from there. **Batches**: *Goods in with an expiry date* on an item's page books stock in with its lot number and expiry date; goods out (including parts used on work orders) take from the batch that expires first, a move between warehouses takes batches with it, and a count down to fewer than are batched uses up the first to expire. Batches past or within 30 days of expiry are flagged on the item, listed on **Expiring stock** (`/stock/batches/expiring`, the *Expiring* button), and can be disposed of, which takes what's left out of stock with the reason. Filter by warehouse or search by name or SKU, and export to CSV with a column per warehouse. *Warehouses* adds, renames and removes warehouses; one with stock history, or an item still in stock, can't be removed. Permissions: *Warehouses and stock* (view on the Everyone tag; *Record goods in, out, moves and counts* is separate from editing items). **Stocktakes** (`/stock/stocktakes`, the *Stocktakes* button on the stock page) count a whole warehouse: starting one lists every item with how many the system expected; type what you find, save as you go, and see the difference for each item. Items whose stock moved after the count started are pointed out. **Save and apply** records a count movement (reason *Stocktake #N*) for every counted item, setting the level to what was found; empty boxes are left alone. A warehouse can only have one stocktake open at a time, and an open one can be cancelled without changing anything. Starting and counting need *Adjust* on stock.
- **Supplies** (`/supplies`, *Logistics → Supplies*) – ask stores for stationery and consumables: what, how many and a note. Your requests are on the *Mine* tab, where you can cancel one stores haven't dealt with. Stores see the *Waiting* tab, oldest first, and mark each request **Fulfilled** or **Decline** it with a reason; the person is told in the bell either way, and a request can only be dealt with once. Permissions: *Supplies* (view and create on the Everyone tag; edit, to fulfil and decline, for tags that edit or adjust stock).
- **Loading docks** (`/docks`, *Logistics → Docks*) – hauliers' slots on each loading dock for deliveries and collections, a day at a time (yesterday to 13 days ahead). **Book a slot** takes a dock, haulier, optional reference (PO or job), date and quarter-hour times of up to 4 hours, up to 28 days ahead; a slot that overlaps another on the same dock is refused with who has it (the dock is locked while checking, so two bookings at once can't both get it). Goods in marks each vehicle **Arrived** and **Left**; a slot that ended with no arrival shows as a no-show. Whoever booked a slot, or goods in, can cancel it until the vehicle arrives. Docks can be added and taken out of use. Permissions: *Loading docks* (view on the Everyone tag; create for tags that create shipments; edit for tags that edit shipments).
- **Yard** (`/yard`, *Logistics → Yard*) – trailers in the yard. Security check each one in at the gate (trailer number, haulier, site and bay, whether it's to unload, to load or just parked, how loaded it is and its seal), and out again with the seal it leaves on. Dock staff move trailers onto and off the docks, change bays and record the load and seal as it changes. A trailer can't be checked in twice, and a dock holds only one trailer at a time. The page shows who's in the yard, on a dock, loaded and waiting, and anything that has stood for more than 48 hours (hauliers charge for waiting), with a history of trailers that have left and how long they stood. Permissions: *Yard* (all, for tags that run the docks or send shipments; view and check in and out for security).
- **Exports** (`/reports/exports`, *Reports → Exports*) – every CSV export you may download, in one place (tickets, visitors, meter readings, stock, purchase orders, invoices and the compliance report), each needing the same permission as its page.
- **Asset report** (`/reports/assets`, *Reports → Assets*) – equipment still in use or in store, counted and totalled at cost and at book value: overall, by category (with its useful life: IT 3 years, tools and safety 5, vehicles 6, plant 10, other 5) and by building. Book value is written off in a straight line from the purchase date down to the item's residual value; an item can have its own useful life instead of its category's. Items without a cost or purchase date are counted but not valued, and retired equipment is left out. Equipment past its useful life but still here is listed. **Depreciation** shows a calendar year (pick the year) by category: what was on the books on 31 December the year before, what was bought, written off and disposed of in the year, and what is left at its end (today, for this year); retired equipment counts until its disposal date, and retired items without one are left out and counted. Below it, what was disposed of in the year with its book value then, what it sold for and the gain or loss. The equipment form takes the useful life, residual value, disposal date (retired equipment only, not in the future) and what it sold for; the equipment page shows its book value. **Export CSV** gives one row per item. New extra permission *Reports → See the asset report*, granted to tags with `people.edit` or `equipment.edit`.
- **Budget vs actual** (`/reports/budget`, *Reports → Budget vs actual*) – each department's budget for a year (this year or the three before) against its people's purchase orders approved or received in that year, counted in the month they were approved, like *Budgets*. The budget is spread evenly over the year, so the page shows the budget to date, how far under or over that each department is, and a forecast for the year at the rate so far (from once a twelfth of the year has gone). Departments are *On track*, *Heading over* (forecast above the budget) or *Over budget*; departments without a budget and people without a department are listed when they spent anything. *By month* gives each department's orders month by month. Approved expense claims and company card lines by the department's people are shown alongside but don't count against the budget. **Export CSV** gives one row per department. Needs *Budgets → View*.
- **Space use report** (`/reports/space`, *Reports → Space use*) – how much of the office is used over the last 4, 12 or 26 weeks up to yesterday, counting working days only: the share of bookable desks booked, the busiest day, desks nobody booked, and how much of the working day (08:00–18:00) the meeting rooms were booked. *By weekday* shows the desks booked on an average Monday to Friday and how many people said they'd be in the office. Desks are broken down by building and rooms listed busiest first, with their seats, bookings and hours. **Export CSV** gives a row per building's desks and per room. New extra permission *Reports → See the space use report*, granted to tags that edit desks or rooms.
- **Compliance report** (`/reports/compliance`, *Reports → Compliance*) – one page with what is out of date or still open: expired training (latest record per person and course), overdue maintenance, open incidents (and how many are high or critical), days since the last injury, patrol checkpoints missed in the last 30 days (and routes overdue), overdue meter readings, and expired badges and keys not returned yet. Each figure is marked when it needs attention and links to the page that lists it, if you may open that page. Below, the last six months: incidents, injuries, maintenance done, checkpoints missed and training completed. **Export CSV** downloads the figures and the months. Permission: *Reports → See the compliance report* (an extra; the seeded *Compliance* tag gives it to Derek).
- **Training gaps** (`/reports/training-gaps`, *Reports → Training gaps*) – across every team, each person who has never done, or whose certificate has run out or runs out within 30 days, a course one of their teams requires; listed once per person and course with all the teams that require it. Tabs by kind of gap, a team filter and a CSV. Open to anyone who can see the Training page.
- **Risks** (`/risks`, *Reports → Risks*) – the risk register. Each risk has a category, likelihood and impact (1–5 each; the score is their product: *Low* 1–4, *Medium* 5–9, *High* 10–15, *Critical* 16–25), an owner, what could happen, what is done about it and a next review date. A 5 × 5 grid shows open risks by likelihood and impact (click a cell to list them); the list is worst first, with tabs *Open*, *Review due*, *Mine* and *Closed* and a category filter. **Review it** scores it again with a note and the next review date, kept as its history; risks can be closed and reopened. Permissions: *Risks* (nothing on the Everyone tag).
- **Buildings** (`/buildings`, *Facilities → Buildings*) – every building and site with its code, address, floors and facilities contact. Cards show how many maintenance tasks, overdue tasks, open work orders and open incidents each has; a building's page lists them. Maintenance tasks, incidents and work orders can name their building. Permissions: *Buildings* (view on the Everyone tag; add, edit and remove for administrators). Removing a building keeps its tasks and incidents.
- **Waste** (`/waste`, *Facilities → Waste*) – each collection of waste from site: date, stream (general, mixed recycling, cardboard, metal, wood, glass, food, electrical, hazardous), weight in kg, contractor and waste transfer note number. The page shows the year's tonnage and recycling rate (everything except general and hazardous waste) against last year, a month-by-month table by stream with the rate for each month, and the latest collections. *CSV* exports every collection in the year. Permissions: *Waste* (view, create, delete; given to tags with `people.edit`).
- **Fleet** (`/fleet`, *Facilities → Fleet*) – company vehicles: registration (stored without spaces), make and model, kind, usual driver or pool, status (*In use*, *Off the road*, *Sold*), and MOT and service due dates. Dates already past show *Overdue*, and ones within 30 days *Due*; the *Due soon* tab lists vehicles in use with either coming up. Each vehicle keeps a mileage log of odometer readings, which can't go down over time or be in the future; the page shows the distance between readings and so far this year. Search by registration, make or driver. Permissions: *Fleet* (view, create, edit, delete; given to tags with `people.edit`). **Fuel**: drivers (*Do walkaround checks*) log fill-ups on the vehicle page — date, litres, cost, the odometer at the pump and whether the tank was filled to the brim. The page lists the last year's fill-ups with the price per litre and **miles per gallon** for each brim-to-brim stretch (part fills are added to the next full one), the average mpg, and a bar for each of the last six months' fuel spend. Whoever logged a fill-up, or anyone who edits the fleet, can remove it.
- **Pool vehicles** (`/pool-vehicles`, *Facilities → Pool vehicles*) – anyone can book a pool vehicle (one in use with no usual driver) for up to 72 hours, up to four weeks ahead. Pick a day to see each vehicle's bookings; a booking that overlaps another on the same vehicle is refused and names who has it. Cancel your own bookings, or anyone's with *Fleet: edit*. Permission: *Fleet: Book pool vehicles* (everyone by default).
- **Penalty charges** (`/penalty-charges`, *Facilities → Penalty charges*) – parking tickets, fixed penalties and unpaid tolls sent for company vehicles: the vehicle (or the registration on the notice), the kind (council penalty charge notice, private parking charge, fixed penalty notice, toll or clean air charge), who issued it and their reference, when and where, what for, the full amount, an optional discounted amount and the date the discount ends, and the date to pay by. Whoever was driving gets a bell (and again if it's changed to someone else), and sees the charges they were driving for; everyone else's are hidden from them. The page totals what's left to pay today (the discounted amount while the discount lasts) and what was paid this year, and flags discounts ending within 3 days and charges past their pay-by date. Mark one *Appealed*, *Cancelled* or *Paid* (with the date and amount) and tick *Recharged to the driver* if they're paying it back. Permissions: *Penalty charges* (view, to see your own, on the Everyone tag; create and edit, to record and settle any, for tags that edit the fleet).
- **Driver checks** (`/driver-checks`, *Facilities → Driver checks*) – DVLA licence checks for everyone who drives for work: anyone with a check on file and anyone who has booked a pool vehicle in the last 90 days or has one booked. Each check records whether the licence is valid, what they may drive, penalty points and when the photocard runs out. Checks are due every 6 months, or every 3 with 6 or more points; someone with no valid licence or an expired photocard is flagged as must not drive. New *Driver checks* permission: view and edit for tags with `fleet.edit`.
  - *Walkaround check* (on a vehicle in use) – the driver marks ten items (tyres, lights, mirrors, wipers, brakes, fluids, warning lights, seatbelts, horn, bodywork and load) as OK or a defect, describes any defect, and says whether it is safe to drive. A defect tells everyone who can edit the fleet in the bell; *not safe to drive* also takes the vehicle off the road. The last ten checks show on the vehicle. New *Do walkaround checks* option on the *Fleet* permission, given to tags that can see the fleet.
- **Cleaning** (`/cleaning`, *Facilities → Cleaning*) – the cleaning schedule: areas cleaned daily, weekly or monthly, with the building and what to do. *Cleaned* signs an area off; it is next due a day, a week or 30 days later, and areas never cleaned or past due are flagged and listed first, with a count at the top. The last 20 sign-offs show below. New *Cleaning* permission: view and *Sign off areas as cleaned* for everyone, edit (add and remove areas) for tags with `people.edit`.
- **Water hygiene** (`/water`, *Facilities → Water hygiene*) – the legionella log. Each outlet (hot or cold, in a building) has its temperature taken monthly; little-used outlets are also flushed weekly. Hot water below 50°C or cold above 20°C is flagged, and whoever records it is told to run the outlet and check again. Outlets that are overdue or read out of range come first, with a count at the top. New *Water hygiene* permission: view, *Record flushes and temperatures* and edit for tags with `people.edit`.
- **Pest control** (`/pests`, *Facilities → Pest control*) – anyone can **report a sighting** (what, building, where exactly, a note); sightings stay open, oldest first and flagged after a week, until someone who edits pest control **closes** one with what was done. **Log a contractor visit** records the date, contractor, findings and the next visit, and ticks off the open sightings it dealt with. The top of the page shows how many sightings are open and when the next visit is due (red once it has passed). Permissions: *Pest control* (view and create on the Everyone tag; edit for tags that edit buildings).
- **PAT testing** (`/pat`, *Facilities → PAT testing*) – the register of portable electrical appliances: asset code, what it is, building and place, and how often it's retested (3 months to 4 years). Each appliance's page lists its tests (date, pass or fail, who tested it, and why it failed). The *Needs attention* tab lists failed appliances first, then overdue or never tested, then those due within 30 days; counts of each are at the top. A failed test needs a reason, and the appliance shows *Failed · don't use* until it passes again. Appliances can be retired (kept with their history, off the register). Permissions: *PAT testing* (view on the Everyone tag; *Record PAT tests* and edit for tags that edit buildings).
- **Asbestos** (`/asbestos`, *Facilities → Asbestos*) – the register of asbestos-containing materials, so nobody drills into them: reference, material, building and place, presumed or confirmed by sample, condition, risk (low, medium, high), the agreed action, and a re-inspection every 6 or 12 months. Each inspection records the date, condition and who did it; *poor* or *damaged* needs a note and puts the item at the top of *Needs attention* with *act now*, as do overdue inspections and those due in 30 days. Removed materials stay on file under *Removed*. Search by reference, material or place. Permissions: *Asbestos register* (view for everyone; edit, which includes recording inspections, for tags with `buildings.edit`).
- **Fridges** (`/fridges`, *Facilities → Fridges*) – daily temperature readings of fridges, freezers and medicine fridges. Each has a safe range (the kind's usual one — fridge 0–5 °C, freezer −25 to −18 °C, medicine 2–8 °C — unless set). Anyone logs a reading from the list; one outside the range must say what was done, and shows red. The list shows each fridge's last reading and whether it's *OK*, *Out of range* or has *No reading today*, with counts at the top; a fridge's page shows its last 30 days. Fridges no longer in use stop being checked but keep their readings. Permissions: *Fridge temperatures* (view and *Log readings* for everyone; edit for tags with `buildings.edit`).
- **Gritting** (`/gritting`, *Facilities → Gritting*) – the winter gritting log. Each round records when (now, or earlier that day), which areas were gritted (ticked from the list; the names are kept as they were, so renaming an area later doesn't change history), the salt used, the air temperature and a note. Salt deliveries are logged too, so the page shows the salt in stock (flagged below 500 kg, and the logging message says when to order), when the paths were last gritted, and the rounds and salt used since 1 October. Editors add areas, take ones no longer gritted off the list and record deliveries. Permissions: *Gritting* (view for everyone; *Log gritting rounds* and edit for tags with `buildings.edit`).
- **Lifting equipment** (`/lifting`, *Facilities → Lifting equipment*) – the LOLER register: forklifts, hoists, slings, platforms and lifts with their safe working load, examined every 6 or 12 months (6 is required for anything that lifts people and for lifting accessories). Each thorough examination records the examiner, the result (*safe*, *safe with defects*, with the defects and a fix-by date, or *not safe*) and the report reference. *Needs attention* lists equipment that failed, was never examined, is overdue, has defects to fix or is due within 30 days; the page says plainly when something must not be used. Retired equipment stays on file. New *Lifting equipment (LOLER)* permission: view for everyone, edit for tags with `buildings.edit`.
- **Extraction (LEV)** (`/lev`, *Operations → Extraction (LEV)*) – local exhaust ventilation systems (fume arms, dust extractors, fume cupboards), what each takes away, and their COSHH thorough examination and test: every 14 months by default, or 12, 6 or 1 for processes that need it. A pass can’t be recorded with a face velocity below the system’s design velocity; a failed examination needs findings and marks the system as failed until a later one passes. *Needs attention* lists failed, never examined, overdue and due within 30 days. New *Extraction (LEV)* permission: view for everyone, edit for tags with `substances.edit`.
- **Ladders** (`/ladders`, *Facilities → Ladders*) – stepladders, leaning and extension ladders, platform steps and kick stools, each given a detailed inspection every 6 months, or every 3 for heavily used ones: stiles, feet, rungs or treads, locks and hinges, platform, label. Unticking any check fails the ladder, needs a note of what is wrong, and marks it *Do not use* until it passes again. *Needs attention* lists ladders that failed, were never inspected, or are overdue or due within 14 days. New *Ladders* permission: view for everyone, edit for tags with `buildings.edit`.
- **Building certificates** (`/building-certificates`, *Facilities → Certificates*) – the certificate in force for each building and kind: gas safety (12 months), electrical installation EICR (5 years), EPC (10 years), fire alarm service (6 months), sprinkler and boiler services, lightning protection test (12 months) and legionella risk assessment (2 years). The expiry date defaults to the usual period. An unsatisfactory one needs a note of what was found. Recording a renewal keeps the older one as history; one recorded by mistake can be removed. *Needs attention* lists unsatisfactory, expired and expiring (within 60 days) certificates. New *Building certificates* permission: view for everyone, edit for tags with `buildings.edit`.
- **Racking** (`/racking`, *Logistics → Racking*) – pallet racking runs with a monthly in-house inspection and a yearly expert (SEMA) inspection. Anyone can report damage, graded the SEMA way: *red* means offload now and keep it out of use until repaired; *amber* means don’t reload it and repair within four weeks, after which it counts as red; *green* means within limits, watch it. Repairs are signed off with a note. *Needs attention* lists runs with red or amber damage, never inspected, or with an inspection overdue. New *Racking* permission: view and report damage for everyone, edit for tags with `stock.edit`.
- **Forklifts** (`/forklifts`, *Logistics → Forklifts*) – forklifts and other powered trucks with a daily pre-use check: ten items, each ticked if fine. Anything not ticked fails the check, needs a note, and keeps the truck off the road until a check passes. Only someone with an in-date licence covering that kind of truck can do the check, and the hour meter can’t go backwards. The *Operators* tab records training (a licence runs three years by default; recording it again renews it) and shows licences expired or due within 60 days. New *Forklifts* permission: view for everyone; view and check for tags with `stock.adjust`; edit too for tags with `stock.edit`.
- **Lockers** (`/lockers`, *Facilities → Lockers*) – banks of numbered lockers (e.g. *Changing room B*, B-1 to B-24) with how many are in use and free. *Give* hands a free locker to someone, one locker per person; *Handed back* frees it; a locker can be marked out of order with what is wrong, and *Fixed* again. Search finds someone's locker. New *Lockers* permission (view, edit) for tags with `people.edit`.
- **Parking** (`/parking`, *Facilities → Parking*) – parking permits: a registration (stored without spaces, so *ab12 cde* and *AB12CDE* are the same), the vehicle, a member of staff or a named visitor or contractor, the car park and the dates it is valid. A registration can't have two permits for overlapping dates. Search by registration or holder to check a car. Tabs *Valid*, *Expired*, *Revoked*, *All*; expired permits are flagged. A permit is **revoked** with a reason and then kept on record. Permissions: *Parking* (view, create, edit; given to tags with `people.edit`).
- **EV charging** (`/ev-charging`, *Facilities → EV charging*) – booking the car park's electric vehicle chargers, a week ahead, day by day: each charger shows who has which slot (and their registration, if given). A slot is at most 4 hours and you can have one a day, so everyone gets a turn; two people can't book the same charger for overlapping times. Cancel your own slot (people who manage the chargers can cancel anyone's). People who manage the chargers add them (name, where, kW) and take one out of use, which stops new bookings. Permissions: *EV charging* (view and create, to book, on the Everyone tag; edit, to manage chargers, for tags that edit parking).
- **Rooms** (`/rooms`, *Facilities → Rooms*) – meeting and training rooms (name, building, seats, what they have) and their bookings a day at a time, with your own bookings highlighted and listed. **Book a room** takes a free slot of up to 12 hours in quarter-hour steps; a booking that overlaps another is refused with who has it, and times that have gone can't be booked. Whoever booked it (or anyone who edits rooms) cancels it. Your bookings are on the calendar. A room with bookings still to come can't be removed. Permissions: *Rooms* (view and *Book rooms* on the Everyone tag). A booking can **repeat** at the same time every week for up to 12 weeks; weeks when the room is already taken are skipped and listed after booking. Weekly bookings show ↻, and **Cancel the rest** cancels that week and every later one in the series.
- **Desks** (`/desks`, *Facilities → Desks*) – hot desks (code, building, area, what they have) booked a whole day at a time, up to 14 days ahead. Pick a day to see which desks are free and **Book** one; you can have one desk a day, and a desk takes one booking a day (if two people book at once, the second is told someone just took it). Your bookings are listed beside the desks; you (or anyone who edits desks) can cancel them. Taking a desk **out of use** cancels its bookings from today. Permissions: *Desks* (view and *Book a desk* on the Everyone tag; edit adds desks).
- **Equipment** (`/equipment`, *Facilities → Equipment*) – the register of what Fort Vale owns: asset tag, name, category, serial number, status (*In use*, *In store*, *In repair*, *Retired*), building and place, who has it, supplier, when it was bought and for how much, and when its warranty ends. **Lend it out** gives it to someone with an optional back-by date and purpose (it becomes *In use* and theirs); **Take it back** returns it to *In store*, or to *In repair* with a note when it came back broken. Its page keeps the loan history, and a late loan shows as overdue. Tabs: *All* (not retired), *With me*, *On loan*, *In repair*, *Warranty ending* (within 60 days), *Retired*; search by name, asset tag or serial and filter by category or building. **Report a fault** raises a work order for it and **Schedule maintenance** a maintenance task, both linked back, so its page lists its work orders and maintenance. Equipment with work orders can't be removed (retire it instead). Permissions: *Equipment* (view on the Everyone tag; *Lend it out* is an extra).
- **Equipment calibration** (on each equipment page) – equipment that needs calibrating has an interval in months. *Record a calibration* stores the date, result, certificate number, who did it and the certificate itself (attached to the calibration), and works out the next due date. A failed calibration marks the equipment *In repair* and is due again straight away. The equipment list flags calibration due within 30 days or overdue and has a *Calibration due* tab, and the equipment page warns not to use it for measurements until it is calibrated.
- **Shift handover** (`/handover`, *Operations → Handover*) – notes left at the end of a shift (early, late or night; the current one is picked for you) saying how it went, with an optional follow-up. Open follow-ups stay at the top until someone marks them *Resolved*. Someone else marks each note *Read*, and the page shows who read it and when. New *Shift handover* permission (view, create) for everyone.
- **On call** (`/on-call`, *Operations → On call*) – the out-of-hours rota, one person a week from Monday to Sunday, with their phone number. Who is on call this week is shown at the top (a ringable link), and weeks with nobody are flagged. The rota shows the last two weeks and the next eight; past weeks can't be changed. Whoever is put on call is told in the bell. New *On call* permission: view for everyone, edit for tags with `people.edit`.
- **Work orders** (`/work-orders`, *Operations → Work orders*) – one-off jobs (a repair, an install, a move) with building, place, priority, due date, a checklist and a timeline. Tabs *To do*, *Assigned to me*, *Done* and *All*, with building, priority and text filters; late jobs are flagged. Anyone may raise one (also from a maintenance task, a building or, for investigators, an incident); planners assign and schedule them, and priority, assignee and due date changes are logged. The assignee ticks off the checklist, adds notes and moves it to *Scheduled*, *In progress*, *Done* or *Cancelled*; finishing one raised from a maintenance task logs the task as done. Your assigned work orders show on the Calendar. Permissions: *Work orders* (view and create on the Everyone tag; edit and delete for administrators). **Parts used**: whoever works the job (and can see stock) takes parts from a warehouse on the work order page, which records goods out for the job, lists the parts with their cost, and notes it on the timeline; unused parts can be returned to any warehouse. The stock item's movements link back to the job.
- **Search** (`/find`, the search box at the top, *Ctrl K*) – on pages that have nothing of their own to filter, typing two or more letters lists matching people, keys, parking permits (by registration with or without spaces, holder or vehicle), permits to work (by title, place or number such as *PTW-0007*), fleet vehicles, policies, hazardous substances still in use (by name, supplier or store), post (by who it is for, sender or tracking number), lockers (by holder, or a number such as *B-12*), site inductions (by name or company), water outlets, suggestions (by the idea itself, never by an anonymous author), desks (by code, area or what they have), supplies requests (your own, or all of them for stores) and pest sightings (by where and the note), meetings (by title and notes), toolbox talks (by topic and location), PAT appliances (by asset code, description and location), dock bookings from the last week on (by haulier and reference), asbestos items (by reference, material and location), fridges, lifting equipment (by reference, name and location), emergency lights and fire doors, ladders, defibrillators, eyewash stations and spill kits (each by reference and location), current fire risk assessments (by building or assessor), building certificates (by building, kind or reference), racking runs, forklifts and extraction (LEV) systems (by reference and description), safety role holders (by name or role), and for the people who run them: right-to-work checks, driver checks, probations and health surveillance (each by the person’s name) and training requests (by course, title or who asked), published knowledge base articles (by any of their words) and events (by title or place); and, for security, out-of-hours requests still standing (by reason, area or who asked), contractor visits (by company or contact), alarm activations (by zone or notes), CCTV requests (by camera or details; only your own unless you manage CCTV) and penalty charges (by reference, registration or street; drivers only find their own); and, for logistics, delivery discrepancies (by item, details or supplier reference), supplier returns (by number such as *RTN-0003*, RMA, tracking number, notes or what is going back), customer returns (by number such as *CR-0002*, customer, order or item), courier bookings (by number such as *CB-0004*, recipient, postcode, tracking number or contents; only your own unless you manage couriers), yard trailers (by trailer number, haulier or seal, those on the yard first) and stock batches (by lot number); and, for finance, purchase requests (by number such as *REQ-0007*, item or what it's for), company card payments (by merchant or purpose), software subscriptions (by name or vendor), insurance policies (by insurer, broker, policy number or cover, or a claim's reference or description), gifts and hospitality (by who from or for, or what) and declarations of interest (by who with, or the details); requests, card payments, gifts and declarations only find your own unless you manage them. Evacuation plans and one-to-ones are never searched. Arrow keys move through the list, and Enter opens the highlighted one, or a full results page when none is highlighted. Each register is only searched if you may see it, and policies only if they are for you (or you edit policies). Pages with their own search box, such as Tickets, keep it.
- **Activity** (`/activity`, *Overview → Activity*) – what happened in the last 14 days, newest first and grouped by day: ticket changes and replies, incidents reported and their timeline, visitors signing in and out, training completed, maintenance done and work orders raised and moved along. Filter by kind; each kind only shows if you may see it, and only the tickets and incidents you may open.
- **Calendar** (`/calendar`, *Overview → Calendar*) – a month at a glance: your shifts, visitors expected or signed in, open tickets due that day, your training running out, your maintenance tasks and your work orders due, each linking to its page. Each kind only shows if you may see it (tickets only the ones you may open). On a phone it becomes a list of the days that have something on. Under the month, **Subscribe in your own calendar** gives each person a private `.ics` link (`/calendar/feed/{token}.ics`) with their shifts, approved leave and room bookings, from 30 days back to a year ahead, for Outlook, Google Calendar or a phone. The link works without signing in, so it is secret: **Make a new link** stops the old one working, and **Turn it off** removes it.
- **Visitors** (`/visitors`, *Security → Visitors*) – the reception log. *Register a visitor* with their name, company, host, purpose, expected time and badge, or tick *They're here now* for a walk-in. Tabs: *Today* (on site, expected today, left today), *On site*, *Expected* and *All visits*, with search and **Export CSV**. *Sign in* (with a badge number) emails the host a *Your visitor has arrived* email (built-in template; hosts can switch it off under *Settings*). Visitors still signed in from an earlier day are flagged, as are ones over an hour late. Permissions: *Visitors* (view, create, edit = sign in/out and change, delete); administrators have them, and the seed data gives Facilities a *Reception* tag.
- **Site inductions** (`/inductions`, *Security → Inductions*) – who has had the site safety induction: members of staff, or named contractors with their company. An induction lasts 12 months; those expiring within 30 days and those that have expired are flagged and have their own tabs, and the list can be searched by name or company. *Renew* records a fresh induction today. New *Site inductions* permission: view for everyone, edit for tags with `people.edit`.
- **Lone working** (`/lone-working`, *Security → Lone working*) – anyone working on their own says where, doing what and until when, and how often they will check in (every 30 minutes, hour or two hours). *I'm OK* checks in; *I've finished* ends it. A missed check-in, or a finish time that has passed, makes the session overdue. Monitors see everyone working alone with overdue sessions first, and can mark someone safe, saying how they checked. Sessions last up to 14 hours, and a finish time earlier than now means tomorrow. New *Lone working* permission: view and create for everyone, *See everyone working alone and mark them safe* for tags with `people.edit`.
- **Out of hours** (`/out-of-hours`, *Security → Out of hours*) – ask to be on site before 7:00, after 19:00 or at the weekend: when, which building and area, and why (up to 16 hours; requests wholly within normal hours are turned away, and overlapping requests of your own are refused). Security approve or decline (a reason is needed to decline; nobody decides their own) and the requester gets a bell notification. Security's tabs: *Tonight* (approved, on site from now until the next working morning, so over a weekend until Monday 7:00), *Waiting*, *Coming up*; everyone sees and can cancel their own. New *Out of hours* permission: view and create for everyone, *Approve* for tags with `access.edit`.
- **Reminders** (`/notifications`, the bell) – a daily `reminders:send` command (scheduled at 07:00; needs `php artisan schedule:work`) puts reminders in the bell: a contract's owner 30 days, 7 days and on the last day to give notice, equipment's holder plus everyone who can edit equipment 60 and 14 days before its warranty ends, a person 30 and 7 days before their training certificate runs out (unless they have done the course again), a corrective action's owner 3 days before and on the day it is due, everyone who can edit suppliers 30 and 7 days before a supplier certificate runs out, everyone who can edit the fleet (and the vehicle's driver) 30 days, 7 days and on the day an MOT or service is due and once more if it is missed, everyone who can edit fire safety when the weekly fire alarm test is overdue, and a person and everyone who can edit PPE 14 days before and on the day their PPE should be replaced; people who can edit hazardous substances, and the substance's owner, 30 days before and on the day its assessment is due a review; the person a delivery is for, once, when it has waited at reception more than 3 days; fire safety editors 30 days before and on the day an extinguisher is due its service; cleaning managers when an area is overdue a clean; the water team when an outlet is overdue a flush or temperature check; the member of staff and whoever records inductions 30 days, 7 days and on the day a site induction runs out; equipment editors 30 days, 7 days and on the day equipment is due calibrating; whoever is on call 3 days before and on the Monday their week starts; stores when supplies requests have waited more than 2 days (again only when the list changes); pest control editors 7 days before and on the day of the next contractor visit; the owner of a meeting action 3 days before, on the day and the day after it was due if still open; PAT testers when appliances are overdue or due a retest within 14 days (weekly, and when the list changes); everyone whose DSE assessment turns a year old, 14 days before and on the day; loading dock editors the morning before a day with dock bookings; leave approvers when ended sick leave has no return-to-work interview (when the list changes); asbestos editors about poor or damaged materials and re-inspections due within 14 days, and lifting equipment editors about equipment that failed, was never examined, has defects or is due its examination within 14 days (both weekly, and when the list changes); security about tonight’s out-of-hours requests still waiting; whoever looks after each of emergency lighting and fire doors (fire safety editors), ladders, defibrillators and eyewash stations and spill kits (those who record their checks) about the ones that failed, ran out, were never checked or are due or overdue (weekly, and when the list changes); and people who edit onboarding 3 days before and on a leaver’s last day, while tasks are left or the registers say they still have keys, equipment, a locker, a parking permit or a badge to hand back. Each week, while anything needs action, the people who look after them hear about fire risk assessments due for review or with overdue actions, building certificates expired, unsatisfactory or expiring, racking with damage or an overdue inspection, forklifts off the road, forklift licences expired or due, extraction (LEV) systems failed or due, and evacuation plans due for review or ended; buildings short of safety role cover are checked each day. Also weekly: HR hear about right-to-work checks missing or due a follow-up, health checks to arrange or follow up and probations with a review due; fleet managers about drivers needing a licence check; training administrators about approved training to book. Managers hear about their own reports: a midpoint or end probation review coming due (once for each), a training request waiting for their decision, and each week anyone in their team overdue an appraisal or one-to-one. People are reminded once about a timesheet still in draft after its week, and a submitted timesheet waiting two days goes to the person's manager (or, with no manager, whoever approves timesheets); rota planners hear about each shift swap someone has taken, and whoever offered a shift hears when nobody has taken it two days before; everyone going to an event is reminded the day before. For security: whoever edits lock-ups when a building that is usually locked up has no lock-up recorded on the last working day; alarm editors when an activation from the last 30 days still has no cause two days on; CCTV managers when a request has waited two days for a decision (with the date the recorder overwrites the footage) and when a released copy is past its keep-until date; contractor editors and the host when a contractor signed in on an earlier day is still signed in; and fleet editors when a penalty charge's discount ends within 3 days or an open charge is past its due date. Logistics are told about delivery discrepancies raised with the supplier over 7 days ago and not put right, supplier returns authorised over 7 days ago and not sent or sent over 30 days ago with no credit, packaging balances that haven't moved for 60 days, courier bookings waiting since yesterday to be booked, missed on their collection day or collected over 5 days ago and not delivered (the last two also to whoever asked), trailers in the yard for over 48 hours, batches 30 and 7 days before they expire and once they have, and customer returns expected for over 14 days or received over 3 days ago and not inspected. For finance: purchasing about requests waiting over 3 working days; a card holder about each payment not explained (or queried) within 7 days; those who edit subscriptions and the subscription's owner 14 days before the day to give notice (or before it runs out, if it doesn't renew itself), with what it costs a year and any unused licences, and when an active subscription is past its renewal date; those who edit insurance and the policy's owner 60 and 14 days before a policy ends, when one has ended in the last 30 days, and about claims not submitted within 30 days of the incident or with the insurer 30 days without an answer (the person who recorded the claim too); gift managers about declarations waiting over 3 working days, and the person about a declined gift not given back after 7 days; those who manage declarations of interest about ones not reviewed within 5 working days; and once a year, anyone whose confirmation of their declarations has run out, or who has a current declaration and never confirmed. Each reminder goes out once. Lone-working monitors are told as soon as someone working alone misses a check-in or their finish time, once for each missed check-in: `reminders:send --lone-working` runs every five minutes for this. Whoever logs fridges is told at 11:00 about fridges with no reading yet that day (`reminders:send --fridges`), and security are told straight away about an out-of-hours request for the same night. Someone whose leave is approved or declined gets a bell notification straight away, as does someone whose timesheet is approved or sent back, and both people in a shift swap when it is approved or declined. The bell counts unread reminders and mentions; the *Reminders* page lists them newest first, opening one marks it read, and *Mark all as read* clears them.
- **Corrective actions** (`/corrective-actions`, *Reports → Corrective actions*) – follow-up work from an incident or a risk. Investigators add actions on the incident page, and people who edit risks add them on the risk page, each with an owner and a due date in the future. The owner, or anyone who edits the incident or risk, marks one done with a note on what was done; overdue ones are flagged. Tabs: *Mine*, *Open*, *Overdue*, *Done*. People see their own actions, incident actions if they see every incident, and risk actions if they see risks.
- **Permits to work** (`/permits`, *Operations → Permits to work*) – dangerous work (hot work, confined space, work at height, electrical isolation, digging) needs a permit. **Ask for a permit** with what, where, who does it and when (at most 72 hours, not in the past), and tick every precaution for that kind of work; a missing one stops the request. Someone else with *Approve* approves it, or rejects it with a reason. Waiting permits appear in **Approvals**. An approved permit is *Active* within its times and flagged *Past its end, not closed* afterwards. The requester, the approver or anyone with *Edit* closes it out by confirming the area is safe; the requester can cancel it before it starts. Each permit gets a number such as *PTW-0007*. Tabs: *Active now*, *Coming up*, *To approve*, *Mine*, *Finished*, *All*. Permissions: *Permits to work* (view and create on Everyone; *Approve* for tags with `people.edit`).
- **Keys** (`/keys`, *Security → Keys*) – the key register. Each key has a number (such as *K-014*), what it opens, a building, where it is kept, how many copies there are, and can be marked *Restricted*. **Give a copy out** to someone with an optional back-by date and reason; it is refused when every copy is out. **Handed back** returns a copy and keeps it in the key's history. Tabs *All keys*, *Out*, *Overdue* and *With me*, with search by key number, door or holder. A key can't be removed or have fewer copies than are out. Permissions: *Keys* (view, create, edit = give out and take back, delete), granted to tags with `people.edit`; the seed data adds them to the *Security* tag.
- **Fire safety** (`/fire-safety`, *Security → Fire safety*) – the weekly fire alarm test and fire drills. Each test records the call point used, whether it passed and a note (needed when it fails); the page suggests the call point tested longest ago and shows when the next test is due, or how long it is overdue. Drills record when and where, how long everyone took to get out (over 3 minutes is flagged) and what to improve; one is due every 6 months. Call points can be added and removed here. The extinguisher register lists each extinguisher's number, type (water, foam, CO2, dry powder or wet chemical) and place, and when its yearly service is next due; *Serviced* sets it to today, and a card at the top counts any that are overdue. Permissions: *Fire safety* (view, edit; given to tags with `people.edit`).
- **Emergency lighting** (`/emergency-lighting`, *Security → Emergency lighting*) – each emergency light or exit sign gets a monthly flick test and an annual 3-hour test (BS 5266). Record a whole round at once (every light in a building, or everywhere, all lit apart from those ticked as failed, with what was wrong) or test one light from its page. *Needs attention* lists lights that failed, were never tested, or have a monthly or annual test overdue or due soon. Uses the *Fire safety* permissions.
- **Fire doors** (`/fire-doors`, *Security → Fire doors*) – the fire door register (reference, place, FD30–FD120 rating), inspected every 6 months, or every 3 for heavy-use doors, against the standard checklist: closes and latches, gaps, intumescent strips and smoke seals, hinges, leaf and glass, signage, not propped open. Unticking any check fails the door and needs a note of what to fix. Uses the *Fire safety* permissions.
- **Fire risk assessments** (`/fire-risk`, *Security → Fire risk assessments*) – the fire risk assessment in force for each building (the newest one): assessor, overall risk from trivial to intolerable, and a review every year, every 6 months for higher risk or every 2 years for low risk. Each assessment lists the actions it found, with a priority (high 7 days, medium 30, low 90) that sets the due date unless one is given, marked done with a note. The list shows buildings with no assessment, reviews overdue or due within 30 days, and overdue actions. Uses the *Fire safety* permissions.
- **Evacuation plans** (`/evacuation-plans`, *Security → Evacuation plans*) – personal emergency evacuation plans (PEEPs) for people who need help to get out: what they need help with, how they’re alerted, the route and any refuge or evacuation chair, and up to four buddies. A plan is seen only by its person, their buddies and those with *See everyone’s plan*. Saving it counts as its yearly review and asks the person to agree it again; a temporary plan (an injury, pregnancy) shows as ended once its date passes. New *Evacuation plans* permission: view (own and buddy plans) for everyone; see everyone’s plan for tags with `fire_safety.view`; edit too for tags with `fire_safety.edit`.
- **Safety roles** (`/safety-roles`, *Security → Safety roles*) – first aiders, fire marshals and any other safety roles (each can require a training course), who holds them in which building, and how many each building needs. Someone counts as cover when their latest certificate for the role’s course is in date and they aren’t on approved leave today; the page flags buildings short of cover, expired or missing certificates, and ones running out within 30 days. New *Safety roles* permission: view for everyone, edit for tags with `fire_safety.edit`.
- **Defibrillators** (`/defibrillators`, *Security → Defibrillators*) – where every defibrillator (AED) is, including outside public-access cabinets, with its pads and battery expiry dates. Each gets a weekly check (ready indicator, pads, battery, cabinet and alarm, rescue kit, sign); unticking any point fails it and needs a note. New pads or a battery fitted at a check update their expiry dates. A defibrillator that failed its check or has expired pads or battery shows as *not ready*. Everyone starts on the full list, to find the nearest one; those who look after them start on *Needs attention* (failed, expired, never or not checked in the last week, pads or battery expiring within 30 days). New *Defibrillators* permission: view for everyone, edit for tags with `first_aid.edit`.
- **First aid** (`/first-aid`, *Security → First aid*) – the treatment log: when and where, who (someone on the staff list or a visitor by name), the injury or illness, the treatment, who gave it and the outcome. When someone goes to hospital or an ambulance is called, the page says to report it as an incident and links to the form. Each first aid kit is checked monthly: *Everything there and in date*, or *Something is missing* with a note; kits never checked, overdue or short are listed first. Treatment records are health data, so only the *First aid* permission (view, create, edit; given to tags with `people.edit`) can see them.
- **Lost property** (`/lost-property`, *Security → Lost property*) – a log of what was found on site. *Log a found item* (what, kind, building, where exactly, when, where it is kept) gives it a number such as *LP-0042* to write on its tag. Tabs: *Held*, *Past hold*, *Returned*, *Disposed* and *All*, with search by text or number. Items are held for 90 days: *Returned* records who collected it, and *Dispose of it* appears only once the hold is over. Permissions: *Lost property* (view, create, edit = return or dispose, delete); everyone can view and log items.
- **Tags page** (`/tags`) – permissions, departments and people. See [People, departments and tags](#people-departments-and-tags).
- **Settings** (`/{username}/settings`) – name, username, email, job title, light/dark/system theme (saved per person), reset the home screen, and the keyboard shortcuts.
- **Actions page** (`/{username}/actions`) – shared actions from the project, your own YAML actions (write them in the browser, starting from a template), and recent runs with each step's result.
- Personal pages only open for the person you are acting as; someone else's `/{username}/…` page returns 403.
- The sidebar toggle (or the `[` key) hides the sidebar completely; the choice is remembered. Other shortcuts: `Ctrl/⌘ + K` search, `N` new ticket.

Home screen state (favorites, action runs, handled mentions) is kept in the session; that sample data lives in `app/Services/Workspace.php`. No Node build step is needed — styles and scripts are plain files in `public/css` and `public/js`.

## Databases: MySQL and Oracle at the same time

Fort Vale uses two databases at once, both through Laravel's PDO-based connections:

| Data | Tables | Connection | Setting |
| --- | --- | --- | --- |
| People and app | `users`, `actions`, `sessions`, `cache`, `jobs`, … | MySQL | `DB_CONNECTION` |
| Tickets | `tickets`, `ticket_activities`, `ticket_followers`, `ticket_time_entries` | Oracle | `TICKETS_DB_CONNECTION` |

- Each group can point at any connection in `config/database.php` (`mysql`, `oracle`, `sqlite`, `pgsql`, …). The mapping lives in `config/fortvale.php`.
- Pages combine both: a ticket comes from Oracle and its requester, assignee and reply authors from MySQL.
- You can also query either database directly: `DB::connection('mysql')`, `DB::connection('oracle')`, or `->getPdo()` for the raw PDO object.
- Links between tickets and people can't be foreign keys when they live on different servers. They become indexed columns, and the app validates them (an assignee must exist in the people database). When both groups share one connection, real foreign keys are created.
- Oracle support comes from [`yajra/laravel-oci8`](https://github.com/yajra/laravel-oci8). It needs PHP's **`oci8` extension** and **Oracle Instant Client**.
- New tickets are numbered from 38000 on MySQL and Oracle, after the seeded sample tickets.

## Getting started

You need:

- **PHP 8.4–8.5** with the `oci8`, `pdo_mysql` and `pdo_sqlite` extensions, plus **Composer**.
- **Oracle Instant Client** (Basic + SDK), which `oci8` is built against.
- **Docker** to run MySQL and Oracle: Docker Desktop, or [Colima](https://github.com/abiosoft/colima) on macOS.

The steps below install all of this on macOS. Other systems are covered under [Installing `oci8` elsewhere](#installing-oci8-elsewhere).

### 1. Install PHP, Docker and the Oracle client (macOS, Apple Silicon)

1. Install PHP 8.4, the Docker tools and Colima with Homebrew:

   ```bash
   brew install php@8.4 colima docker docker-compose docker-credential-helper
   ```

   - **PHP:** `php@8.4` is installed next to any other PHP you have. Run this project with its full path, `/opt/homebrew/opt/php@8.4/bin/php`. The PHP from Laravel's `php.new` / Herd Lite installer can't load extensions, so it can't run this app.
   - **`docker-credential-helper`:** needed if `~/.docker/config.json` contains `"credsStore": "osxkeychain"`; otherwise image downloads fail.

2. Start Colima. Oracle needs about 2 GB of memory, so give the VM 6 GB:

   ```bash
   colima start --cpu 4 --memory 6 --disk 40
   ```

3. Install Oracle Instant Client:
   - Download **Basic** and **SDK** for *macOS ARM64* from [Oracle Instant Client](https://www.oracle.com/database/technologies/instant-client/macos-arm64-downloads.html).
   - Open both disk images and copy their contents into one folder, for example `~/Oracle/instantclient_23_3` (the SDK's `sdk` folder goes inside it).

4. Build the `oci8` extension, entering `instantclient,` followed by that folder's full path when asked:

   ```bash
   /opt/homebrew/opt/php@8.4/bin/pecl install oci8
   ```

   Check it with `/opt/homebrew/opt/php@8.4/bin/php -m | grep oci8`.

### 2. Start the databases

From the project folder:

```bash
docker-compose up -d
```

- Starts **MySQL 8.4** on port 3306, **Oracle Free 23ai** on port 1521 (service `FREEPDB1`), **Mailpit**, which catches every email the app sends (read them at http://localhost:8025), and **SeaweedFS**, an S3-compatible store for files (S3 on port 8333, a file browser at http://localhost:8888). A one-off `seaweedfs-bucket` container creates the `fortvale` bucket.
- Oracle takes a minute or two the first time; `docker-compose ps` shows both as `healthy` when they're ready.
- Also creates the test databases: `fortvale_test` in MySQL and the `FORTVALE_TEST` schema in Oracle. Tests never touch your development data.
- `docker compose up -d` (with a space) works too, if your Docker has the Compose plugin.

### 3. Install and initialize the app

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

- On macOS with Homebrew PHP, use the full path wherever these commands say `php`, and run Composer through it too:
  `/opt/homebrew/opt/php@8.4/bin/php "$(command -v composer)" install`.
- `.env.example` already matches the credentials in `compose.yaml`.
- `migrate --seed` creates the tables in **both** databases and loads the sample data: 6 people and 3 personal actions in MySQL, 8 tickets with their history in Oracle.

Then open http://127.0.0.1:8000.

## Working with it

### Starting and stopping

```bash
colima start                 # macOS only, after a restart
docker-compose up -d         # MySQL, Oracle, Mailpit and SeaweedFS
php artisan serve            # the app, at http://127.0.0.1:8000
php artisan schedule:work    # only needed for actions with `on: schedule`
```

- Stop the app with `Ctrl+C`.
- Stop the databases with `docker-compose stop`. Your data is kept in Docker volumes.
- `docker-compose down -v` deletes the databases completely; run `php artisan migrate --seed` afterwards to recreate them.

### Using the app

- Sign in at http://127.0.0.1:8000/login. Every seeded person has the password `password`; **alex.morgan@fortvale.test** is the Administrator. Change it under *Settings* → *Password*.
- Personal pages live at `/{username}/settings` and `/{username}/actions` (for example `/alex.morgan/settings`).
- Tickets are at `/ticket`; new tickets are numbered from 38000.

### Resetting the data

```bash
php artisan migrate:fresh --seed
```

- Wipes and refills **both** databases with the sample data.
- In production it asks for confirmation first and leaves everything untouched if you say no.

### Choosing which database holds what

- Set the two connections in `.env`: `DB_CONNECTION` for people and app data, and `TICKETS_DB_CONNECTION` for tickets.
- Any connection in `config/database.php` works, for example `TICKETS_DB_CONNECTION=mysql` to keep everything in MySQL.
- After changing them, run `php artisan migrate:fresh --seed`. Data isn't moved between databases.

### Looking at the databases directly

```bash
docker-compose exec mysql mysql -ufortvale -pfortvale fortvale
docker-compose exec oracle sqlplus fortvale/fortvale@//localhost/FREEPDB1
```

From PHP, use `php artisan tinker` with `DB::connection('mysql')` or `DB::connection('oracle')`.

### Code changes

- Run the formatter after editing PHP files: `vendor/bin/pint --dirty`.
- Styles and scripts are plain files in `public/css` and `public/js`; there's no build step.

### Troubleshooting

| Problem | Fix |
| --- | --- |
| `composer install` stops on `ext-oci8` | The PHP running Composer has no `oci8`. Run Composer with the PHP that has it (see step 3). |
| `ORA-12514` / `ORA-12541` when migrating | Oracle is still starting. Wait until `docker-compose ps` shows it as `healthy`. |
| `error getting credentials … docker-credential-osxkeychain` | `brew install docker-credential-helper` |
| `Cannot connect to the Docker daemon` | Start Colima (`colima start`) or Docker Desktop. |
| `docker: unknown command: docker compose` | Use `docker-compose` instead. |

### Installing `oci8` elsewhere

- **macOS with Intel or another Homebrew PHP:** same as above; download the *macOS x86* Instant Client on Intel Macs and use that PHP's `pecl`.
- **Ubuntu/Debian:**
  - Download *Basic* and *SDK* from [Oracle Instant Client](https://www.oracle.com/database/technologies/instant-client/downloads.html) and unzip them to `/opt/oracle`.
  - Run `sudo apt install php-dev libaio1t64`.
  - Run `echo /opt/oracle/instantclient_* | sudo tee /etc/ld.so.conf.d/oracle.conf && sudo ldconfig`.
  - Run `pecl install oci8` and enter `instantclient,/opt/oracle/instantclient_<version>`.
- **Windows:**
  - Unzip Instant Client and add its folder to `PATH`.
  - Enable `extension=oci8_19` (or the build matching your PHP) in `php.ini`.

Without the extension, `composer install` stops on the `ext-oci8` requirement. To try the app without Oracle, install with `--ignore-platform-req=ext-oci8` and use the SQLite setup below.

### Without database servers (SQLite)

Point both groups at SQLite in `.env`:

```dotenv
DB_CONNECTION=sqlite
TICKETS_DB_CONNECTION=sqlite
```

Then:

1. Remove the `DB_DATABASE` line, or set it to the full path of a `.sqlite` file.
2. Run `touch database/database.sqlite`.
3. Run `php artisan migrate --seed`.

### Upgrading an existing install

If you used the app before Oracle support, add the `DB_*` and `TICKETS_DB_CONNECTION` settings from `.env.example` to your `.env`, then run `php artisan migrate`.

- To stay on a single SQLite database, set `TICKETS_DB_CONNECTION=sqlite`. Your data stays where it is.
- A small migration renames the `from`/`to` columns of `ticket_activities`, which are reserved words in Oracle.
- Moving existing tickets into Oracle isn't automatic; start fresh with `php artisan migrate:fresh --seed`.

## Dashboards

`/dashboard` shows a page of widgets: ticket charts and counts, and tables of tickets, people, files or action runs. There are two kinds of dashboard:

- **Personal** dashboards are yours alone. Nobody else can open them; for everyone else they answer "not found". Everyone can make their own out of the box.
- **Shared** dashboards are seen by everyone who may view dashboards. Making one, sharing a personal one, and changing or deleting shared ones need *Dashboards: Share dashboards with everyone* (administrators have it).

How it works:

- **Which one opens:** `/dashboard` opens the dashboard you chose with *Open this at /dashboard*. Without a choice, it opens your first own dashboard, then the first shared one. Tabs at the top switch between every dashboard you can see.
- **Widgets:**
  - *Ticket summary*: open, unassigned, urgent, overdue and recently resolved counts.
  - *Ticket queue*: the most pressing open tickets.
  - *Tickets by status*, *Open tickets by priority* and *Open tickets by category*: breakdowns.
  - *Resolved per day*: the last 14 days.
  - *Recent activity*: the latest replies and changes.
  - *Table*: rows from a table you pick (see below).
  - *My day*: the viewer's own day, whoever made the dashboard: today's shift and room bookings, corrective actions they own that are overdue or due within a week, keys they hold (with the back-by date) and policies they still need to confirm. Each part only shows if they may see it. Anyone can add it, and new personal dashboards start with it.
  - *Who’s in*: today’s in/out board in brief — how many people are in the office, on another site, working from home, on leave, out or not set, and the names of those in the office. Only for people who can see the in/out board (*In/out board: view*); others see that they don’t have access.
  - *Work anniversaries*: who reaches a work anniversary in the next 30 days (today included) and how many years, soonest first, from each person’s *Started on*. Someone who started on 29 February shows on 28 February in other years. Only for people who can see the directory.
  - *Checks due*: safety checks on a timer, one line per register the viewer may see — PAT retests overdue or failed and due within 30 days, extinguisher services overdue and due soon, emergency lights and fire doors failed or overdue and due soon, asbestos overdue or damaged and due soon, lifting equipment and ladders not to be used and due soon, defibrillators not ready or unchecked and with pads or battery expiring, eyewash stations and spill kits failed, expired or overdue and due soon or expiring, fire risk assessments with the review or actions overdue and review due soon, building certificates expired or unsatisfactory and expiring, racking with red damage or an overdue inspection and amber damage to repair, forklifts off road or with an expired licence and not checked today, extraction (LEV) failed or overdue and due soon, evacuation plans overdue or ended and due soon (for those who see every plan), buildings short of safety role cover and certificates running out, and fridges out of range or not read today — each linking to its register. Anyone who can see at least one of those registers can add it.
  Numbers and bars link to the matching ticket list.
- **Whose tickets:** each widget counts either *Everyone's tickets* or *Just mine* (assigned to you; for activity, tickets you opened or are assigned to). *Just mine* is worked out for whoever is looking, so one shared dashboard shows each person their own work. Widgets never count tickets the viewer couldn't open: without *See everyone's tickets*, "everyone's" means the tickets you opened or are assigned to.
- **Customize** (on dashboards you may change) shows the widgets as they look:
  - **Move** a widget by dragging its grip handle (mouse, pen or touch), or focus the handle and use the arrow keys, Home and End. The new order saves at once.
  - **Add** a widget by dragging it from *Add widgets* to the spot you want, or press *Add* to put it at the end.
  - **Resize** with the width button (half or full width), **remove** with the bin.
  - **Settings** (the cog) set the widget's title and width, whose tickets a ticket widget counts, and for a table: which table, its columns (drag to reorder), filters and how many rows.
  - Below: rename the dashboard, change who can see it, or delete it.
- **Table widgets** and permissions:

  | Table | Needs | Columns and filters that need more |
  | --- | --- | --- |
  | Tickets | *Tickets: View* | Filtering by a specific assignee needs *See everyone's tickets* |
  | People | *People: View* | The *Tags* column and the tag filter need *Tags: View* |
  | Files | *Files (library): View* or *My files: View* | *The library* and *My files* each need their own permission; library folders follow folder access |
  | Action runs | *My actions: View* | — |
  | Stock | *Warehouses and stock: View* | — (starts on items below their minimum) |
  | Purchase orders | *Purchase orders: View* | *To approve* (others' orders waiting for a decision) needs *Approve or reject other people's orders* |
  | Invoices | *Invoices: View* | *Waiting for my approval* (invoices you didn't log) needs *Approve invoices for payment* |

  The customize screen only offers the tables, columns and filter values the person editing has, and the server checks them again on save. Rows are always worked out for **whoever is looking**: a shared table never shows anyone tickets, files or runs they couldn't open themselves. Someone without access to the table sees "You don't have access to People."; a filter value they couldn't pick (another person's name, say) shows "This table uses a filter that isn't available to you." instead of data. Ticket tables filter exactly like the ticket list, and *View all* opens the list with the same filters.
- **Make my own copy** turns a shared dashboard into a personal one with the same widgets, to change without affecting anyone else.
- **New dashboard** starts with recommended widgets (your own work on a personal dashboard, the team's on a shared one) or empty.
- **Sample data:** the seeder adds a shared *Team overview* (with an *Urgent and still open* ticket table) and Alex's personal *My work*, which opens at `/dashboard` for Alex.

## People, departments and tags

Who may do what is set per page on the **Tags** page (`/tags`).

- **Tags hold permissions, page by page.** The tag form is a grid: pages down the side, **View / Create / Edit / Delete** across, and page-specific extras at the end. A page only offers the abilities it really has.

  | Page | View | Create | Edit | Delete | Extras |
  | --- | --- | --- | --- | --- | --- |
  | Tickets | list and open tickets | new ticket | status, priority, category | — | Reply, Assign people, See everyone's tickets |
  | My actions | actions page | new action | edit YAML | delete | Run them |
  | Shared actions | read the YAML | — | save the YAML | — | Run them |
  | Dashboards | open dashboards | own dashboards, copies | own dashboards | own dashboards | Share dashboards with everyone |
  | Tags / Departments | their section | new | edit | delete | — |
  | People | People section | add person | edit, set password | — | — |
  | People directory | `/directory` | — | — | — | — |
  | Training | the matrix | record training | manage courses | remove records, delete courses | — |
  | Incidents | own reports | report one | investigate, close | — | See every incident |
  | Maintenance | the schedule | new task | edit a task (assignees can mark their own done) | remove a task | — |
  | Teams | the list | new team | edit any team (a lead may change its members) | delete a team | — |
  | Patrols | routes and history | walk patrols | plan routes (and finish anyone's patrol) | remove a route | — |
  | Lock-up checks | each building's last lock-up and recent ones | record a lock-up | change the checklist | — | — |
  | Alarm activations | the log | record one (and fill in your own later) | change any | — | — |
  | CCTV requests | your own requests | ask for footage | — | — | Decide and release footage, and see every request |
  | Contractors on site | who's on site and past visits | sign contractors in and out | correct a visit | — | — |
  | Fire roll call | roll calls | start one and tick people off | — | — | — |
  | EV charging | the chargers and who has booked them | book a slot (and cancel your own) | add chargers, take one out of use, cancel anyone's slot | — | — |
  | Penalty charges | the ones you were driving for (all of them with create) | record a charge | change, appeal, mark paid | — | — |
  | Delivery discrepancies | the list | record one | raise, resolve or write off | — | — |
  | Returns to supplier | returns and their items | start a return | record authorisation, sending and the credit | — | — |
  | Customer returns | returns and how they were settled | record a return | mark received, inspect and settle | — | — |
  | Returnable packaging | balances and movements | record a movement | add or stop kinds of packaging | — | — |
  | Couriers | your own bookings (all of them with edit) | ask for a courier | book, track and close bookings | — | — |
  | Yard | trailers in the yard and those that have left | check trailers in and out | move trailers onto docks and record load and seal | — | — |
  | Access control | the register | issue | change, mark returned or lost | delete a record | — |
  | Utilities | meters and readings | record readings | add and change meters | remove readings and meters | — |
  | Equipment | the register | add equipment | change it, its status and who has it | remove equipment without work orders | — |
  | Suppliers | the supplier list | add suppliers | change them and their status | remove ones without orders | — |
  | Purchase orders | every order | draft and submit their own | change, submit, receive or cancel anyone's | remove orders | *Approve* — approve or reject other people's orders |
  | Purchase requests | your own requests (everyone’s with *Manage*) | ask for something to be bought | — | — | *Manage* — order (also needs *Purchase orders: Create*) or decline requests |
  | Company cards | payments on cards you hold | — | — | — | *Manage* — add cards and statement lines, and approve or query anyone else’s payments |
  | Invoices | every invoice | log invoices | change, pay, send back to approval | remove one | *Approve* — approve invoices someone else logged |
  | Budgets | the budgets | — | set the amounts | — | — |
  | Contracts | contracts and renewal dates | add contracts | change them | remove them | — |
  | Subscriptions | subscriptions, costs and renewal dates | add subscriptions | change them, record renewals, cancel | remove them | — |
  | Insurance | policies and claims | add policies | change them, record claims and renewals | remove policies | — |
  | Gifts and hospitality | their own declarations | declare gifts | — | — | *Manage*: see everyone’s and approve or decline them |
  | Declarations of interest | their own declarations | declare interests and confirm yearly | — | — | *Manage*: see everyone’s, review them and see who hasn’t confirmed |
  | Data requests | every request | log a request | record ID checks, extend, assign and close | — | — |
  | Shipments | in and out | log a shipment | change, receive, deliver or cancel | remove one | — |
  | Warehouses and stock | items and levels | add items | change items and warehouses | remove empty items and unused warehouses | record goods in, out, moves and counts |
  | Reports | — | — | — | — | *See the compliance report* |
  | Buildings | the list | add a building | edit a building | remove a building | — |
  | Work orders | the list | raise one | assign, reschedule, change anything (assignees can work on their own) | remove one | — |
  | Shifts | the rota | add shifts, copy last week | move or change a shift | remove a shift | — |
  | Visitors | visitor log | register a visitor | sign in/out, change a visit | delete a visit | — |

  Ticking anything on a page also ticks View. Without *See everyone's tickets*, people only see tickets they opened or are assigned to; other tickets answer "not found".
- **Everyone** is a built-in tag that every person has. Edit it to set what everyone may do. It can't be deleted or renamed. Out of the box it allows: tickets (view, create, reply), their own dashboards, their own actions, viewing and running shared actions, files, and AI chat and web search. Changing a ticket's status, priority or category and reassigning it are for tags that see every ticket (the Helpdesk tag) and administrators. Without any tag, a person can still sign in, see the home screen and change their own settings.
- **Departments** carry tags: everyone in a department gets its tags. **People** can also get extra tags of their own. The People list shows what each person can do in the end.
- **You can't lock yourself out.** Any change that would leave nobody able to edit both tags and people is refused.
- **Adding someone:** *Add person*, with their email and a first password. They can change it under *Settings*.
- **Search** with the box at the top: it filters tags, departments and people as you type.
- **Upgrading an older install:** `php artisan migrate` converts the old permissions (for example "Manage tags and people" becomes every ability on Tags, Departments and People) and creates the Everyone tag.

### Adding a page or functionality

1. Add it to `PAGES` in `app/Support/PagePermissions.php`: its label, which of view/create/edit/delete it has, and any extras.
2. Protect its routes with `->middleware('can:page.ability')` (for example `can:reports.view`), and wrap its buttons in `@can('page.ability')`.

The tag grid and the Tags page pick it up by themselves.

Seed data: departments Operations (tag *Action editors*), Facilities (tag *Reception*: the visitor log) and IT (tag *Helpdesk*: see, change and assign every ticket); Alex Morgan also has *Administrator* (everything).

## Files

**Workspace Files** (`/files`, in the sidebar) is the only file page, and it shows files like the macOS Finder. The old addresses (`/workspace`, `/workspace-files`, `/my-files`, `/files/folders/{id}`) redirect there:

- **Icons:** folders show as folder icons with their name underneath. Click one to open it; folders inside folders work at any depth. Files show as document icons labelled with their type (PDF, XLSX…), and images as small thumbnails. Click a file to preview it.
- **Places:** a sidebar with a search box, Workspace Files, Library, My files, the trash (same look, with *Restore* under each item) and *File settings*. There is also a back button and the folder path.
- **New:** *New folder* and *Upload files…* inside a folder; at the top, *New folder in Library* or *in My files*. You can also drop files anywhere in a folder to upload them.
- **The … menus:** each file's menu has *Download*, *Version history*, *Rename*, *Move* and *Move to trash*. The folder's menu (next to *New*) has *Rename*, *Delete folder* and, for top-level library folders, *Who has access*. Each person only sees the actions they're allowed to use.
- **Access:** the same rules as everywhere: you only see the areas and folders you may open.

Files has three areas:

- **Library:** shared folders.
- **My files:** private to each person. Its status bar shows how much of your quota you're using.
- **Trash:** deleted items stay for 30 days.

What you can do:

- **Upload:** drop files on the page or choose them. A file with the same name as one already in the folder becomes a **new version**. *Version history* lists every version; any old version can be downloaded or restored (restoring adds it as the newest, so nothing is lost).
- **Preview:** images (PNG, JPEG, GIF, WebP), PDFs and text files open in the page. Everything else, including SVG and HTML, downloads instead of being shown, since those can carry scripts.
- **Organise:** rename, move between folders, new folders, and **search** by name across everything you may see.

**Who sees what:**

- **Personal areas:** only their owner can open them, administrators included.
- **Library:**
  - *Files (library)* in the tag grid allows View / Create (upload, new folder) / Edit (rename, move, new versions) / Delete, plus *Manage folder access* and *Empty trash*.
  - **Each top-level folder** can be limited with *Who has access*: tick tags and departments, and what each may do. Subfolders follow. A folder with nothing ticked is open to everyone with the Files permission.
  - Both have to allow it.
  - Folders and files you may not see answer "not found".
- **Defaults:** the Everyone tag may view, upload and edit in the library, and use My files; the Administrator tag also deletes, manages access, empties the trash and changes file settings.

**Limits** (*File settings*, `/files/settings`):

- **Largest file:** 25 MB by default. PHP's own `upload_max_filesize` must be at least as big; on this Mac it is set to 100 MB.
- **Blocked extensions.** Programs are refused whatever their name, because the type is read from the content.
- **Quotas:** a limit for My files per person and a total limit. Versions and the trash count towards them.

**Storage.** File contents live in an S3 bucket, one object per version under a random name. Names, folders and versions are in MySQL, so renaming or moving never touches S3. Downloads go through Fort Vale, which checks access first; the bucket itself refuses anyone without the keys. Locally that's SeaweedFS; for AWS S3 or another S3-compatible service, set in `.env`:

```dotenv
FILES_ENDPOINT=            # empty for AWS; e.g. https://<account>.r2.cloudflarestorage.com for others
FILES_ACCESS_KEY_ID=…
FILES_SECRET_ACCESS_KEY=…
FILES_REGION=eu-west-1
FILES_BUCKET=fortvale
```

**Attachments.** Files can also be attached to pages instead of living in a folder:

- **Tickets:** attach files when opening a ticket or replying (they show on the ticket and under the reply), or with the *Attachments* box on the ticket. Whoever can see the ticket can open them. Adding with the box needs *Tickets: Reply*. A file can be removed by whoever added it, or by people with *Tickets: Edit*.
- **Email templates and shared actions** have a *Files for this …* box. Seeing them needs view permission on that page; adding or removing needs edit.
- **Ticket emails** say how many files came with a new ticket or reply. The files themselves aren't attached, to keep emails small.
- **Limits:** the size and type limits apply, and attachments count towards the total quota (not anyone's My files).
- **Adding attachments to another page:**
  1. Add a type to `app/Support/Attachables.php`: how to find the record, who may view and add, and its URL.
  2. Put `<x-attachments type="…" :id="…" />` on the page.

**Files in email and actions.**

- **Email page:** *Attach from Files* shows your 30 most recently changed files and searches all files you may open by name; ticked files stay ticked while you search. You can also upload new ones (sent, not stored). Up to 10 MB in total. Starting from a template also sends the template's files.
- **Email templates:** files in a template's *Files for this template* box go with every email that uses it: the Email page, the template's test send, actions, and the built-in ticket emails.
- **Actions:** `email/send` takes `attachments:` (paths such as `Library/Quality/Checklist.pdf` or `My files/notes.txt`), and `file/save` writes text into a folder. Both use the access of:
  - **personal actions:** their owner;
  - **shared actions:** whoever runs them, or `as:`;
  - **scheduled shared actions without `as:`:** only library folders without access rules.

**Trash:** `php artisan files:empty-trash` runs daily from the scheduler (`php artisan schedule:work`) and deletes items older than 30 days, including their stored objects.

## AI

The **AI** page (`/ai`, in the sidebar) connects AIs to Fort Vale, both ways. Everything is per person: your AIs, your chats, your tokens and your skill switches. Nobody else can see your chats, administrators included.

### Chat with any AI

- **Your AIs:** add as many AIs as you like under *Your AIs*, local or cloud. There are ready-made presets for Ollama, LM Studio, OpenAI, Anthropic Claude, Google Gemini, OpenRouter and Groq.
  - Each has an address, a model (*Test connection* lists them) and an optional API key, stored encrypted and only sent to your own browser.
  - Pick which AI to talk to above the message box.
- **Your browser talks to the AI directly**, so answers stream in. Cloud AIs allow this already; local ones must allow this page (CORS):
  - **Ollama:** `OLLAMA_ORIGINS=http://127.0.0.1:8000 ollama serve`;
  - **LM Studio:** Developer tab → *Enable CORS*.
- **Chats are saved** as they happen, including any skills used, and listed on the left.
- **Instructions for your AIs** (a system prompt) are sent at the start of every chat.

### Skills

Skills are what any AI can do in Fort Vale. Each is written once (`app/Ai/Skills/`) and offered to every kind of AI. A skill always acts **as you**, within your permissions, and never more.

- **30 abilities:**
  - tickets: search, read, my queue, history, stale, open, reply, change, assign;
  - people and departments;
  - files: search, recent, list a folder, read, details/versions, create a folder, save a text file, trash;
  - email: templates, sent, send;
  - actions: list, explain, recent runs, check YAML, run;
  - today's summary;
  - **web: search the internet, and read a web page as text.**
- **10 recipes**, ready-made instructions an AI follows: summarise a ticket, draft a reply, triage my tickets, my day, weekly ticket report, find a document, write an action, email an update about a ticket, handover notes, what can I do, research a topic on the web.
- **In the chat:**
  - **The AI uses skills by itself**, when the model supports tool calling (most current ones; small models choose poorly, so use something like `qwen3:30b`, which this Mac uses, or a cloud AI). Skills that change something (open, reply, send, run, save, delete…) ask you first.
  - **You can call them yourself:** type `/` in the message box. A menu appears and narrows as you keep typing (`/tic` shows the ticket skills); ↑ ↓ choose, Enter or Tab picks, Esc closes. An ability runs at once and the AI sees the result; a recipe is sent to your AI.
- **The Skills page** (`/ai/skills`) lists everything, with *Try it* forms:
  - **Switch any skill off for your own AIs.** People with *AI: Switch skills off for everyone* can switch one off for everybody.
  - **Switches apply everywhere:** chat, MCP and the API.

### Let other AI apps use Fort Vale

Create a token under *Let your AI use Fort Vale* (it needs *AI: Connect my AI to Fort Vale*). The token acts as you.

- **MCP apps** (Claude Desktop, Claude Code, Cursor, LM Studio, Open WebUI, Jan…):
  - server `/mcp/fortvale` with header `Authorization: Bearer <token>`;
  - every ability is a tool (e.g. `tickets_search`) marked read-only or changing, and every recipe is a prompt.
- **Anything else**, using the same token:
  - **OpenAI-style tool calling, custom GPT actions, your own agents:**
    - `GET /api/ai/skills`: tools in OpenAI format, plus the recipes;
    - `GET /api/ai/openapi.json`: an OpenAPI 3.1 spec;
    - `POST /api/ai/skills/{name}`: JSON in, `{ok, summary, data}` out;
    - `GET /api/ai/recipes/{name}?…`: a recipe's instructions.
  - **Limits:** 60 calls a minute per token, every call is logged on the token, and *Revoke* stops it.

**Web search** (`web.search`) uses DuckDuckGo out of the box, with no key. For other search services, set `WEB_SEARCH_PROVIDER` in `.env`:
- `brave` with `BRAVE_SEARCH_API_KEY`;
- `tavily` with `TAVILY_API_KEY`;
- `searxng` with `SEARXNG_URL`, your own instance.

`web.read` only reads public internet addresses, after every redirect too, so it can't reach your own network. Both need *AI: Search and read the web*; everyone has it by default.

**Adding a skill:**
1. Write a class in `app/Ai/Skills/Abilities/` (name, description, JSON Schema inputs, permissions, `run()`), or a recipe in `app/Ai/Skills/Recipes/`.
2. List it in `SkillRegistry`.

It then appears in the chat, on the Skills page, over MCP and in the API.

**Permissions:** *AI: Chat with my AI* (Everyone), *Connect my AI to Fort Vale* and *Switch skills off for everyone* (Administrator).

## Email

Fort Vale sends email four ways, all through one sender (`app/Services/Email/Mailer.php`):

- **Ticket emails**, automatically:
  - **New ticket:** the category's extra addresses (below).
  - **Assigned:** the new assignee.
  - **Reply** and **status change:** the requester and the assignee.

  Nobody is emailed about their own change, or about a ticket they can't see. Each person picks which ticket emails they get under *Settings* → *Email me when…*.
- **The Email page** (`/email`): pick people and/or type addresses, optionally start from a template, and send. Each recipient gets their own copy. Your sent emails are listed below the form.
- **Actions**, with the `email/send` step (see [Steps](#steps-uses)).
- **Visitor emails**, automatically: the host when their visitor signs in (see Visitors above).

Defaults:

- **Email templates** (`/email/templates`): the built-in templates are the ticket and visitor emails. Edit their wording, but you can't delete them. Add your own for the Email page and actions. *Send a test to me* sends one with example values. Templates use the same `${{ … }}` placeholders as actions, plus `recipient.name` and `reply.body`.
- **Email settings** (`/email/settings`): the sender name and address, and per ticket category the addresses that also get the "new ticket" email. The sender falls back to `MAIL_FROM_NAME` / `MAIL_FROM_ADDRESS` in `.env`.

Permissions (on the Tags page): *Email* (view, Send emails), *Email templates* (view, create, edit, delete), and *Email settings* (view, edit). The Everyone tag doesn't include them; the Administrator tag has them all.

**Locally**, everything lands in Mailpit at http://localhost:8025 and nothing leaves your machine. **For real email**, point `.env` at your mail server:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS="fortvale@yourcompany.com"
```

A failed send is written to `storage/logs/laravel.log`. It never breaks the page; an action's step is marked failed.

## Actions (YAML)

**Help writing actions:**
- `php artisan actions:validate` checks every file in `actions/`, or the files you name; add `--personal` to check a personal action. It lists every mistake.
- If you use Claude Code, the project includes an **action-builder** agent (`.claude/agents/action-builder.md`). Ask it for an action in plain language, e.g. "make an action that emails IT when a CCTV ticket is created". It writes the file in `actions/` and validates it.

Actions work like GitHub Actions: each one is a YAML document with a `name`, what starts it (`on:`) and the `steps` it runs.

- **Shared actions** are files in the [`actions/`](actions/) folder, one `.yml` per action, like `.github/workflows`. Everyone can run them.
  - Edit them in the repository, or in the browser if one of your tags allows *Shared actions: Edit*: click the action, change the YAML and save. Saving checks the YAML first, writes the file, and refuses to overwrite a file someone else changed since you opened it.
  - Changes made in the browser show up as changed files in git; commit them like any other change.
- **Personal actions** are written in the browser on `/{username}/actions` and stored per person. The editor starts from a template and lists every mistake with where it is (for example `steps[1].with.url: …`).
- **Click an action** (on the actions page or the home screen) to open its YAML; the play button runs it.
- **Every run is recorded** with its trigger, who started it, and each step's result. Recent runs are listed on the actions page.

### Example

```yaml
name: Report a camera fault
description: Start a CCTV ticket and tell the team
on:
  run:                          # a Run button
    show_on_home: true          # also on the home screen
    inputs:
      camera:
        description: Camera number
        required: true
steps:
  - id: create
    uses: ticket/create
    with:
      subject: "Camera ${{ inputs.camera }} offline"
      category: cctv
      priority: high
      assignee: sam.okafor
  - uses: http/request
    with:
      url: https://hooks.example.com/your-webhook
      body:
        text: "New CCTV ticket #${{ steps.create.ticket }}"
  - uses: message/show
    with:
      text: "Ticket #${{ steps.create.ticket }} created."
```

### Triggers (`on:`)

| Trigger | What starts it | Settings |
| --- | --- | --- |
| `run` | The Run button on the actions page or home screen | `show_on_home: true/false`; `inputs:` with `description`, `required`, `default` per input, asked for in a small form before running |
| `ticket` | Something happening to a ticket | `types:` any of `created`, `status_changed`, `assigned`, `replied`; optional `if:` on `category`, `priority`, `status`, `assignee` (one value or a list; for `assignee`, a username, `none`, or `anyone` for any assigned ticket) |
| `schedule` | A time, checked every minute | a list of `- cron: "0 9 * * 1"` (minute hour day month weekday, app timezone). Needs `php artisan schedule:work` running |

- Ticket-event actions run right after the page that caused the event has been sent, so pages stay fast.
- **Personal** ticket-event actions only run for tickets their owner opened or is assigned to. **Shared** ones run for every matching ticket.
- Changes made by an action don't trigger other actions, so actions can't loop.
- Scheduled personal actions run as their owner. Scheduled shared actions have no person, so ticket steps need `as: <username>`.

### Steps (`uses:`)

| Step | Does | `with:` |
| --- | --- | --- |
| `ticket/create` | Opens a ticket. Output: `ticket` (its number) | `subject` (required), `description`, `category`, `priority`, `assignee` (username), `due` (`YYYY-MM-DD`, or days from today such as `+3`), `as` (username to open it as) |
| `ticket/update` | Changes a ticket | `ticket` (number; defaults to the triggering ticket), `status`, `priority`, `category`, `assignee` (username or `none`), `due` (`YYYY-MM-DD`, `+3` days from today, or `none`), `as` |
| `ticket/reply` | Adds a reply | `ticket`, `body` (required), `as` |
| `email/send` | Sends an email, one copy per recipient. Outputs: `sent`, `to` | `to` (required: usernames and/or addresses, up to 20), and either `template` (an email template's name) or `subject` + `body`. `${{ recipient.name }}` is filled in per person. `attachments`: up to 10 file paths (`Library/…` or `My files/…`), 10 MB in total. Personal actions need their owner to have *Email: Send emails* |
| `file/save` | Saves text as a file; the same name gets a new version. Outputs: `file` (its path), `version` | `folder` (required, `Library/…` or `My files/…`), `name` (required), `content` (required, up to 1 MB), `as` |
| `ai/report` | Asks your AI for a report **in the background**: it writes in a new chat on `/ai` (looking things up with skills that don't change anything), and the answer is saved as a Markdown file in *My files*. A badge at the top right of every page shows progress. Output: `task` | `prompt` (required, up to 4000 characters), `title` (the chat and file name; defaults to the prompt), `ai` (one of *Your AIs* by name; defaults to the AI of your latest chat). Needs a person: the owner of a personal action, or whoever presses Run on a shared one, with *AI: Chat with my AI* and *My files* |
| `http/request` | Calls a web address, e.g. a Slack or Teams webhook. Outputs: `status`, `body` | `url` (required), `method` (GET, POST, PUT, PATCH, DELETE; POST when there's a body), `headers`, `body` (text, or a map sent as JSON), `timeout` (1–10 s) |
| `message/show` | The message shown after a Run-button run | `text` (required) |
| `page/open` | Sends you to a Fort Vale page (`/ticket?…`) or a website | `url` (required) |
| `ticket/open-form` | Opens the new-ticket form filled in | `subject`, `description`, `category`, `priority` |

- Steps run in order. The first failing step stops the run, and the run log shows why.
- `page/open` and `ticket/open-form` must be the last step, and only work in actions with `on: run`. They are skipped when the action was started by a ticket event or schedule.
- Give a step an `id` to use its outputs later: `${{ steps.<id>.ticket }}`.
- **`ai/report`** has Fort Vale's server talk to your AI, unlike the `/ai` chat where your browser does. The server may call public internet addresses, plus the `host:port` pairs in `FORTVALE_AI_SERVER_HOSTS` (default: Ollama and LM Studio on this computer, `localhost:11434,127.0.0.1:11434,localhost:1234,127.0.0.1:1234`). It needs a queue worker (`php artisan queue:work`). A person's AI tasks run one at a time, in order. While one runs, its badge opens the chat so you can watch; when it's done, *Open* goes to the report in *My files*, and you can carry on chatting to change it. Closing the badges leaves a caret with the number of finished reports you haven't opened yet.
- **Personal actions always act as their owner**, within the owner's permissions: they can only touch tickets the owner can see, and changing, assigning or replying needs the owner's matching ticket permissions. `as:` isn't allowed in personal actions.
- **Shared actions** act as the person who started the run (Run button, or whoever caused the ticket event), unless they say `as: <username>`. They may only use the *My files* of the person running them.
- **When someone runs a shared action** (Run button, or an AI as them), its ticket steps, email templates, sending email (Email: Send emails) and saving into Library folders need **that person's** permissions, even with `as:`. Shared actions started by a ticket event or a schedule are trusted, because only people allowed to edit shared actions write them.

### Values (`${{ … }}`)

| Value | Is |
| --- | --- |
| `${{ inputs.<name> }}` | What was typed for a Run-button input |
| `${{ ticket.id }}`, `.subject`, `.status`, `.priority`, `.category`, `.url`, `.requester`, `.assignee` | The ticket that triggered the action (`on: ticket` only); requester and assignee are usernames |
| `${{ recipient.name }}`, `${{ recipient.email }}` | The person receiving the email (`email/send` only) |
| `${{ actor.name }}`, `${{ actor.username }}` | The person who started the run |
| `${{ steps.<id>.<output> }}` | An earlier step's output |
| `${{ secrets.<NAME> }}` | `FORTVALE_SECRET_<NAME>` from `.env`. **Shared actions only**; masked as `***` in run logs |

Values are plain text substitution; nothing in an action is ever run as code. There are no shell commands.

### Safety of web requests

- `http/request` only calls public internet addresses over http(s).
- It refuses `localhost`, this server, the local network and cloud metadata addresses (the host name is looked up first).
- It doesn't follow redirects, and gives up after at most 10 seconds.
- For development against a local service you can set `FORTVALE_ACTIONS_ALLOW_PRIVATE_HOSTS=true` in `.env`; keep it off in production.
- **Shared actions can read secrets**, so anyone allowed to edit shared actions could add a step that sends a secret elsewhere. Give *Shared actions: Edit* only to people you'd trust with the secrets in `.env`.

## Tests

The suite uses both databases, like the app. Start them with `docker-compose up -d`, then run:

```bash
php artisan test
```

- Tests use the separate `fortvale_test` database and `FORTVALE_TEST` schema, so your development data is safe.
- Connection settings for tests are in `phpunit.xml`. Values set in your shell environment win, so you can run against other setups. For example, everything in SQLite:

  ```bash
  DB_CONNECTION=sqlite DB_DATABASE=:memory: TICKETS_DB_CONNECTION=sqlite php artisan test
  ```

- Run one file or test with `php artisan test tests/Feature/TicketTest.php` or `--filter=test_name`.
- GitHub Actions runs the suite on PHP 8.4 and 8.5 against real MySQL 8.4 and Oracle Free 23ai services, plus once on SQLite.

## Where things are

| Path | What |
| --- | --- |
| `routes/web.php` | Routes |
| `app/Http/Controllers/DashboardController.php` | Home screen, reset |
| `app/Http/Controllers/LoginController.php` | Sign in and out |
| `app/Http/Controllers/TagController.php`, `DepartmentController.php`, `PersonController.php`, `resources/views/tags` | Tags page: tags, departments, people |
| `resources/views/files/workspace.blade.php`, `workspace-trash.blade.php`, `search.blade.php`, `settings.blade.php`, `resources/views/files/partials/` (folder and file icons, Finder sidebar) | The Finder-style Workspace Files pages at `/files` |
| `app/Ai/Skills/` (abilities, recipes, `SkillRegistry`), `app/Mcp/`, `app/Http/Controllers/SkillApiController.php`, `routes/ai.php` | AI skills, and the MCP and HTTP adapters that offer them to any AI |
| `app/Http/Controllers/AiController.php`, `AiSkillController.php`, `resources/views/ai`, `public/js/ai-chat.js` | The AI page: connections, saved chats, skills in the chat, the Skills page |
| `app/Services/Files/`, `app/Support/Attachables.php`, `resources/views/components/attachments.blade.php`, `app/Http/Controllers/FileController.php`, `AttachmentController.php`, `FileSettingsController.php`, `resources/views/files`, `app/Models/Folder.php`, `StoredFile.php`, `FileVersion.php`, `FolderAccess.php` | Files: storage, access rules, limits, trash and the file pages |
| `app/Services/Email/Mailer.php`, `app/Listeners/SendTicketEmails.php`, `app/Http/Controllers/Email*Controller.php`, `resources/views/emails` | Sending email, ticket emails, the Email, templates and settings pages, the email layout |
| `app/Support/PagePermissions.php`, `app/Models/Tag.php`, `app/Models/Department.php`, `app/Support/AccessGuard.php` | Pages and their permissions, tags, departments, and the check that someone can always manage access |
| `app/Http/Controllers/TicketController.php` | Ticket list, create, view, update, reply |
| `app/Http/Controllers/SettingsController.php` | Settings page |
| `actions/` | Shared actions (YAML) |
| `app/Services/Workflows/` | The actions engine: YAML parser, steps, runner, ticket-event and schedule triggers |
| `app/Http/Controllers/ActionController.php`, `SharedActionController.php`, `ActionRunController.php` | Actions page, YAML editors (personal and shared), Run button |
| `app/Http/Middleware/EnsureCurrentUser.php` | Keeps `/{username}/…` pages to their owner |
| `app/Models/Ticket.php`, `app/Models/TicketActivity.php`, `app/Models/Action.php`, `app/Enums` | Tickets, change log, personal actions, statuses and priorities |
| `config/fortvale.php`, `config/database.php` | Which database each data group uses; the MySQL and Oracle connections |
| `compose.yaml`, `docker/` | Local MySQL and Oracle, plus their test database/schema |
| `database/seeders/DatabaseSeeder.php` | Sample people and tickets |
| `resources/views/tickets`, `resources/views/settings`, `resources/views/actions` | Ticket, settings and actions pages |
| `app/Services/Workspace.php` | Sample data and session-backed state |
| `resources/views/dashboard.blade.php` | Home screen |
| `resources/views/layouts`, `resources/views/partials` | Window, sidebar, title bar and menus |
| `resources/views/components/icon.blade.php` | Inline SVG icons |
| `public/css/fortvale.css`, `public/js/fortvale.js` | Styles and behaviour |
