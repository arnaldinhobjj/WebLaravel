<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccessReviewController;
use App\Http\Controllers\ActionController;
use App\Http\Controllers\ActionRunController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AfterHoursController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AiSkillController;
use App\Http\Controllers\AiTaskController;
use App\Http\Controllers\AlarmController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AppraisalController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AsbestosController;
use App\Http\Controllers\AssetReportController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\BudgetReportController;
use App\Http\Controllers\BuildingCertificateController;
use App\Http\Controllers\BuildingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\CarbonReportController;
use App\Http\Controllers\CctvController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\CleaningController;
use App\Http\Controllers\CompanyCardController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ComplianceReportController;
use App\Http\Controllers\ContinuityPlanController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractorVisitController;
use App\Http\Controllers\CorrectiveActionController;
use App\Http\Controllers\CourierController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardCopyController;
use App\Http\Controllers\DashboardWidgetController;
use App\Http\Controllers\DataBreachController;
use App\Http\Controllers\DataRequestController;
use App\Http\Controllers\DefaultDashboardController;
use App\Http\Controllers\DefibrillatorController;
use App\Http\Controllers\DeliveryDiscrepancyController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DockController;
use App\Http\Controllers\DrivingLicenceController;
use App\Http\Controllers\DseController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\EmailSettingsController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\EmergencyContactController;
use App\Http\Controllers\EmergencyLightingController;
use App\Http\Controllers\EquipmentCalibrationController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EvacuationPlanController;
use App\Http\Controllers\EvChargingController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpiringSoonReportController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FgasController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FileSettingsController;
use App\Http\Controllers\FindController;
use App\Http\Controllers\FireDoorController;
use App\Http\Controllers\FireRiskController;
use App\Http\Controllers\FireSafetyController;
use App\Http\Controllers\FirstAidController;
use App\Http\Controllers\ForkliftController;
use App\Http\Controllers\FridgeController;
use App\Http\Controllers\FuelFillUpController;
use App\Http\Controllers\GiftController;
use App\Http\Controllers\GrittingController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\HealthSurveillanceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InductionController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\InterestController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ItRenewalController;
use App\Http\Controllers\KnowledgeBaseController;
use App\Http\Controllers\LadderController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaverController;
use App\Http\Controllers\LegalRegisterController;
use App\Http\Controllers\LevController;
use App\Http\Controllers\LiftingEquipmentController;
use App\Http\Controllers\LockerController;
use App\Http\Controllers\LockupController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LoneWorkingController;
use App\Http\Controllers\LostItemController;
use App\Http\Controllers\MailroomController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialFileController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MileageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnCallController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\PackagingController;
use App\Http\Controllers\ParkingPermitController;
use App\Http\Controllers\PatController;
use App\Http\Controllers\PatrolController;
use App\Http\Controllers\PenaltyChargeController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PestControlController;
use App\Http\Controllers\PettyCashController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\PoolVehicleController;
use App\Http\Controllers\PpeController;
use App\Http\Controllers\PressureSystemController;
use App\Http\Controllers\ProbationController;
use App\Http\Controllers\PulseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\RackingController;
use App\Http\Controllers\RegisterExportController;
use App\Http\Controllers\ReorderController;
use App\Http\Controllers\RetentionController;
use App\Http\Controllers\ReturnToWorkController;
use App\Http\Controllers\RightToWorkController;
use App\Http\Controllers\RiskController;
use App\Http\Controllers\RollCallController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SafetyRoleController;
use App\Http\Controllers\SafetyStationController;
use App\Http\Controllers\SafetyWeekReportController;
use App\Http\Controllers\SavedReplyController;
use App\Http\Controllers\SavedTicketViewController;
use App\Http\Controllers\ServiceOutageController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SharedActionController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftSwapController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SicknessController;
use App\Http\Controllers\SiteKeyController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SoftwareSubscriptionController;
use App\Http\Controllers\SpaceReportController;
use App\Http\Controllers\StockBatchController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\SubstanceController;
use App\Http\Controllers\SuggestionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierReturnController;
use App\Http\Controllers\SupplyRequestController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ThanksController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketDuplicateController;
use App\Http\Controllers\TicketFollowController;
use App\Http\Controllers\TicketTimeEntryController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\ToolboxTalkController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingGapsController;
use App\Http\Controllers\TrainingRequestController;
use App\Http\Controllers\UtilityController;
use App\Http\Controllers\VehicleCheckController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WasteController;
use App\Http\Controllers\WaterHygieneController;
use App\Http\Controllers\WhereaboutsController;
use App\Http\Controllers\WhistleblowingController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\WorkPermitController;
use App\Http\Controllers\YardController;
use App\Http\Middleware\EnsureCurrentUser;
use App\Models\Folder;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

// A person's private calendar subscription: the secret link is the key, so no sign-in.
Route::get('/calendar/feed/{token}.ics', [CalendarFeedController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('calendar.feed');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [HomeController::class, 'index'])->name('dashboard');

    Route::post('/favorites/{module}', [HomeController::class, 'toggleFavorite'])->name('favorites.toggle');
    // Shared actions (actions/*.yml in the project): view and edit the YAML, run.
    Route::get('/actions/shared/{slug}', [SharedActionController::class, 'edit'])->middleware('can:shared_actions.view')->name('actions.shared.show');
    Route::put('/actions/shared/{slug}', [SharedActionController::class, 'update'])->middleware('can:shared_actions.edit')->name('actions.shared.update');
    Route::prefix('actions/shared/{slug}')->name('actions.shared.')->middleware('can:shared_actions.run')->controller(ActionRunController::class)->group(function () {
        Route::get('/run', 'createShared')->name('run.form');
        Route::post('/run', 'storeShared')->name('run');
    });
    Route::post('/mentions/{ticket}/resolve', [HomeController::class, 'resolveMention'])->whereNumber('ticket')->name('mentions.resolve');
    Route::post('/mentions/{ticket}/dismiss', [HomeController::class, 'dismissMention'])->whereNumber('ticket')->name('mentions.dismiss');
    Route::post('/mentions/restore', [HomeController::class, 'restoreMentions'])->name('mentions.restore');

    Route::post('/settings/reset-home', [HomeController::class, 'resetHome'])->name('settings.reset-home');

    // Your own emergency contacts; others see them on your directory page.
    Route::get('/emergency-contacts', [EmergencyContactController::class, 'edit'])->name('emergency-contacts.edit');
    Route::put('/emergency-contacts', [EmergencyContactController::class, 'update'])->name('emergency-contacts.update');

    Route::prefix('ticket')->name('tickets.')->controller(TicketController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:tickets.view')->name('index');
        Route::get('/export', 'export')->middleware('can:tickets.view')->name('export');
        Route::patch('/bulk', 'bulkUpdate')->middleware('can:tickets.view')->name('bulk');
        Route::post('/{ticket}/duplicate', [TicketDuplicateController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('duplicate');
        Route::delete('/{ticket}/duplicate', [TicketDuplicateController::class, 'destroy'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('duplicate.destroy');
        Route::post('/{ticket}/time', [TicketTimeEntryController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('time.store');
        Route::delete('/{ticket}/time/{entry}', [TicketTimeEntryController::class, 'destroy'])->whereNumber(['ticket', 'entry'])->middleware('can:tickets.edit')->name('time.destroy');
        Route::post('/{ticket}/follow', [TicketFollowController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.view')->name('follow');
        Route::delete('/{ticket}/follow', [TicketFollowController::class, 'destroy'])->whereNumber('ticket')->middleware('can:tickets.view')->name('unfollow');
        Route::prefix('replies')->name('replies.')->middleware('can:tickets.reply')->controller(SavedReplyController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{reply}', 'update')->whereNumber('reply')->name('update');
            Route::delete('/{reply}', 'destroy')->whereNumber('reply')->name('destroy');
        });
        Route::post('/views', [SavedTicketViewController::class, 'store'])->middleware('can:tickets.view')->name('views.store');
        Route::delete('/views/{view}', [SavedTicketViewController::class, 'destroy'])->whereNumber('view')->middleware('can:tickets.view')->name('views.destroy');
        Route::get('/create', 'create')->middleware('can:tickets.create')->name('create');
        Route::post('/', 'store')->middleware('can:tickets.create')->name('store');
        Route::get('/{ticket}', 'show')->whereNumber('ticket')->middleware('can:tickets.view')->name('show');
        Route::patch('/{ticket}', 'update')->whereNumber('ticket')->middleware('can:tickets.view')->name('update');
        Route::post('/{ticket}/comments', 'comment')->whereNumber('ticket')->middleware('can:tickets.reply')->name('comment');
    });

    // Email: compose, templates and default addresses.
    Route::prefix('email')->group(function () {
        Route::get('/', [EmailController::class, 'create'])->middleware('can:emails.view')->name('emails.create');
        Route::post('/', [EmailController::class, 'store'])->middleware('can:emails.send')->name('emails.store');
        Route::get('/files', [EmailController::class, 'files'])->middleware('can:emails.send')->name('emails.files');

        Route::get('/templates', [EmailTemplateController::class, 'index'])->middleware('can:email_templates.view')->name('email-templates.index');
        Route::get('/templates/create', [EmailTemplateController::class, 'create'])->middleware('can:email_templates.create')->name('email-templates.create');
        Route::post('/templates', [EmailTemplateController::class, 'store'])->middleware('can:email_templates.create')->name('email-templates.store');
        Route::get('/templates/{emailTemplate}/edit', [EmailTemplateController::class, 'edit'])->middleware('can:email_templates.edit')->name('email-templates.edit');
        Route::put('/templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->middleware('can:email_templates.edit')->name('email-templates.update');
        Route::delete('/templates/{emailTemplate}', [EmailTemplateController::class, 'destroy'])->middleware('can:email_templates.delete')->name('email-templates.destroy');
        Route::post('/templates/{emailTemplate}/test', [EmailTemplateController::class, 'test'])->middleware('can:email_templates.view')->name('email-templates.test');

        Route::get('/settings', [EmailSettingsController::class, 'edit'])->middleware('can:email_settings.view')->name('email-settings.edit');
        Route::put('/settings', [EmailSettingsController::class, 'update'])->middleware('can:email_settings.edit')->name('email-settings.update');
    });

    // AI: chat with your own local AI, saved per person; tokens for your AI to use Fort Vale (MCP).
    Route::prefix('ai')->name('ai.')->controller(AiController::class)->group(function () {
        Route::middleware('can:ai.chat')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/setup', 'setup')->name('setup');
            Route::post('/images', 'storeImage')->middleware('throttle:60,1')->name('images.store');
            Route::get('/images/{image}', 'showImage')->where('image', '[0-9a-f-]{36}\\.(png|jpg|gif|webp)')->name('images.show');
            Route::put('/settings', 'saveSettings')->name('settings');
            Route::post('/connections', 'storeConnection')->name('connections.store');
            Route::put('/connections/{connection}', 'updateConnection')->name('connections.update');
            Route::delete('/connections/{connection}', 'destroyConnection')->name('connections.destroy');
            Route::post('/conversations', 'storeConversation')->name('conversations.store');
            Route::post('/conversations/{conversation}/messages', 'storeMessages')->name('messages.store');
            Route::patch('/conversations/{conversation}', 'renameConversation')->name('conversations.rename');
            Route::delete('/conversations/{conversation}', 'destroyConversation')->name('conversations.destroy');
        });
        Route::middleware('can:ai.chat')->controller(AiTaskController::class)->prefix('tasks')->name('tasks.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{task}', 'show')->name('show');
            Route::post('/{task}/seen', 'seen')->name('seen');
            Route::post('/{task}/cancel', 'cancel')->name('cancel');
            Route::delete('/{task}', 'dismiss')->name('dismiss');
        });
        Route::middleware('can:ai.chat')->controller(AiSkillController::class)->group(function () {
            Route::get('/skills', 'index')->name('skills');
            Route::put('/skills/{name}/switch', 'toggle')->where('name', '[A-Za-z0-9_.-]+')->name('skills.toggle');
            Route::post('/skills/{name}/run', 'run')->where('name', '[A-Za-z0-9_.-]+')->middleware('throttle:ai-chat-skills')->name('skills.run');
            Route::post('/recipes/{name}', 'recipe')->where('name', '[A-Za-z0-9_.-]+')->name('recipes.show');
        });
        Route::middleware('can:ai.connect')->group(function () {
            Route::post('/tokens', 'storeToken')->name('tokens.store');
            Route::delete('/tokens/{token}', 'destroyToken')->name('tokens.destroy');
        });
    });

    // Files: the library, each person's own files, versions, trash. Folder
    // rules are checked in FileController (they differ per folder).
    Route::prefix('files')->controller(FileController::class)->group(function () {
        Route::get('/', 'workspace')->middleware('can:workspace')->name('workspace.index');
        Route::get('/trash', 'workspaceTrash')->middleware('can:workspace')->name('workspace.trash');
        Route::get('/{folder}', 'workspaceFolder')->whereNumber('folder')->name('workspace.folder');
        Route::get('/search', 'search')->name('files.search');
        Route::post('/trash/empty', 'emptyTrash')->name('files.trash.empty');
        Route::post('/trash/{type}/{id}/restore', 'restoreFromTrash')->whereIn('type', ['file', 'folder'])->whereNumber('id')->name('files.trash.restore');

        // The old list view lived at /files/folders/{id}; keep its links working.
        Route::get('/folders/{folder}', fn (string $folder) => redirect('/files/'.$folder, 301))->whereNumber('folder');
        Route::post('/folders/{folder}/upload', 'upload')->name('files.upload');
        Route::post('/folders/{folder}/folders', 'createFolder')->name('files.folders.store');
        Route::patch('/folders/{folder}', 'renameFolder')->name('files.folders.rename');
        Route::delete('/folders/{folder}', 'destroyFolder')->name('files.folders.destroy');
        Route::get('/folders/{folder}/access', 'editAccess')->name('files.access.edit');
        Route::put('/folders/{folder}/access', 'updateAccess')->name('files.access.update');

        Route::get('/{file}/download', 'download')->whereNumber('file')->name('files.download');
        Route::get('/{file}/view', 'raw')->whereNumber('file')->name('files.raw');
        Route::get('/{file}/preview', 'preview')->whereNumber('file')->name('files.preview');
        Route::get('/{file}/history', 'history')->whereNumber('file')->name('files.history');
        Route::get('/{file}/versions/{version}/download', 'downloadVersion')->whereNumber(['file', 'version'])->name('files.versions.download');
        Route::post('/{file}/versions/{version}/restore', 'restoreVersion')->whereNumber(['file', 'version'])->name('files.versions.restore');
        Route::patch('/{file}', 'rename')->whereNumber('file')->name('files.rename');
        Route::patch('/{file}/move', 'move')->whereNumber('file')->name('files.move');
        Route::delete('/{file}', 'destroy')->whereNumber('file')->name('files.destroy');
    });
    // Files used to live at /workspace and /workspace-files, My files at /my-files; keep old links and bookmarks working.
    Route::get('/{old}/{rest?}', fn (Request $request, string $old, ?string $rest = null) => redirect('/files'.($rest ? '/'.$rest : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301))
        ->whereIn('old', ['workspace', 'workspace-files'])->where('rest', 'trash|[0-9]+');
    Route::get('/my-files', fn () => redirect()->route('workspace.folder', Folder::personalRootFor(CurrentUser::get()), 301))->middleware('can:my_files.view');
    Route::post('/attachments/{type}/{id}', [AttachmentController::class, 'store'])
        ->whereIn('type', array_keys(Attachables::TYPES))->where('id', '[a-z0-9_-]{1,100}')->name('attachments.store');
    Route::get('/files/settings', [FileSettingsController::class, 'edit'])->middleware('can:file_settings.view')->name('file-settings.edit');
    Route::put('/files/settings', [FileSettingsController::class, 'update'])->middleware('can:file_settings.edit')->name('file-settings.update');

    // Materials: composition, chemical, tensile and Charpy results, with the part's blueprint, photo and 3D model.
    Route::prefix('materials')->name('materials.')->group(function () {
        Route::get('/', [MaterialController::class, 'index'])->middleware('can:materials.view')->name('index');
        Route::get('/{material}', [MaterialController::class, 'show'])->whereNumber('material')->middleware('can:materials.view')->name('show');
        Route::post('/{material}/files/{slot}', [MaterialFileController::class, 'store'])
            ->whereNumber('material')->whereIn('slot', array_keys(Material::FILE_SLOTS))->middleware('can:materials.edit')->name('files.store');
    });

    // People directory: everyone's job title, department and contact details.
    Route::prefix('directory')->name('directory.')->middleware('can:directory.view')->group(function () {
        Route::get('/', [DirectoryController::class, 'index'])->name('index');
        Route::get('/org-chart', [DirectoryController::class, 'orgChart'])->name('org-chart');
        Route::get('/{person:username}', [DirectoryController::class, 'show'])->name('show');
    });

    // Shift handover: notes for the next shift and open follow-ups.
    Route::prefix('handover')->name('handover.')->middleware('can:handover.view')->controller(HandoverController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:handover.create')->name('store');
        Route::post('/{note}/read', 'acknowledge')->whereNumber('note')->middleware('can:handover.create')->name('acknowledge');
        Route::post('/{note}/resolve', 'resolve')->whereNumber('note')->middleware('can:handover.create')->name('resolve');
    });

    // Staff rota, a week at a time.
    Route::prefix('shifts')->name('shifts.')->middleware('can:shifts.view')->group(function () {
        Route::get('/', [ShiftController::class, 'index'])->name('index');
        Route::post('/', [ShiftController::class, 'store'])->middleware('can:shifts.create')->name('store');
        Route::post('/copy-previous-week', [ShiftController::class, 'copyPreviousWeek'])->middleware('can:shifts.create')->name('copy');
        Route::get('/{shift}/edit', [ShiftController::class, 'edit'])->whereNumber('shift')->middleware('can:shifts.edit')->name('edit');
        Route::put('/{shift}', [ShiftController::class, 'update'])->whereNumber('shift')->middleware('can:shifts.edit')->name('update');
        Route::delete('/{shift}', [ShiftController::class, 'destroy'])->whereNumber('shift')->middleware('can:shifts.delete')->name('destroy');
    });

    // Shift swaps: offer a shift, a colleague takes it, a rota planner approves.
    Route::prefix('shift-swaps')->name('shift-swaps.')->middleware('can:shifts.view')->controller(ShiftSwapController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{swap}/take', 'take')->whereNumber('swap')->name('take');
        Route::post('/{swap}/decision', 'decide')->whereNumber('swap')->middleware('can:shifts.edit')->name('decide');
        Route::post('/{swap}/cancel', 'cancel')->whereNumber('swap')->name('cancel');
    });

    // Maintenance: recurring tasks, marking them done, planning them.
    Route::prefix('maintenance')->name('maintenance.')->middleware('can:maintenance.view')->controller(MaintenanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:maintenance.create')->name('create');
        Route::post('/', 'store')->middleware('can:maintenance.create')->name('store');
        Route::prefix('{task}')->whereNumber('task')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:maintenance.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:maintenance.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:maintenance.delete')->name('destroy');
            Route::post('/done', 'markDone')->name('done');
        });
    });

    // Buildings: the sites, who looks after them and what is going on in each.
    Route::prefix('buildings')->name('buildings.')->middleware('can:buildings.view')->controller(BuildingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:buildings.create')->name('create');
        Route::post('/', 'store')->middleware('can:buildings.create')->name('store');
        Route::prefix('{building}')->whereNumber('building')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:buildings.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:buildings.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:buildings.delete')->name('destroy');
        });
    });

    // Work orders: one-off jobs with a checklist; assignees work through them.
    Route::prefix('work-orders')->name('work-orders.')->middleware('can:work_orders.view')->controller(WorkOrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:work_orders.create')->name('create');
        Route::post('/', 'store')->middleware('can:work_orders.create')->name('store');
        Route::prefix('{order}')->whereNumber('order')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:work_orders.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:work_orders.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:work_orders.delete')->name('destroy');
            Route::patch('/status', 'updateStatus')->name('status');
            Route::post('/items', 'storeItem')->name('items.store');
            Route::patch('/items/{item}', 'toggleItem')->whereNumber('item')->name('items.toggle');
            Route::post('/notes', 'storeNote')->name('notes.store');
            Route::post('/parts', 'takeParts')->name('parts.take');
            Route::post('/parts/return', 'returnParts')->name('parts.return');
        });
    });

    // Equipment: the register of what Fort Vale owns, with its repairs and maintenance.
    Route::prefix('leave')->name('leave.')->middleware('can:leave.view')->controller(LeaveController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/balances', 'balances')->middleware('can:leave.approve')->name('balances');
        Route::get('/balances/export', 'exportBalances')->middleware('can:leave.approve')->name('balances.export');
        Route::post('/', 'store')->name('store');
        Route::post('/{leave}/decide', 'decide')->whereNumber('leave')->name('decide');
        Route::post('/{leave}/cancel', 'cancel')->whereNumber('leave')->name('cancel');
    });

    // Return to work: interviews after sick leave, by whoever approves leave.
    Route::prefix('return-to-work')->name('return-to-work.')->middleware('can:leave.approve')->controller(ReturnToWorkController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{leave}', 'store')->whereNumber('leave')->name('store');
    });

    Route::prefix('announcements')->name('announcements.')->middleware('can:announcements.view')->controller(AnnouncementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:announcements.create')->name('create');
        Route::post('/', 'store')->middleware('can:announcements.create')->name('store');
        Route::prefix('{announcement}')->whereNumber('announcement')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/read', 'read')->name('read');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->middleware('can:announcements.delete')->name('destroy');
        });
    });

    Route::prefix('risks')->name('risks.')->middleware('can:risks.view')->controller(RiskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:risks.create')->name('create');
        Route::post('/', 'store')->middleware('can:risks.create')->name('store');
        Route::prefix('{risk}')->whereNumber('risk')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:risks.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:risks.edit')->name('update');
            Route::post('/review', 'review')->middleware('can:risks.edit')->name('review');
            Route::post('/close', 'close')->middleware('can:risks.edit')->name('close');
            Route::delete('/', 'destroy')->middleware('can:risks.delete')->name('destroy');
        });
    });

    Route::prefix('lost-property')->name('lost-property.')->middleware('can:lost_property.view')->controller(LostItemController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:lost_property.create')->name('create');
        Route::post('/', 'store')->middleware('can:lost_property.create')->name('store');
        Route::get('/{item}', 'show')->whereNumber('item')->name('show');
        Route::post('/{item}/close', 'close')->whereNumber('item')->middleware('can:lost_property.edit')->name('close');
        Route::delete('/{item}', 'destroy')->whereNumber('item')->middleware('can:lost_property.delete')->name('destroy');
    });

    // Permits to work: dangerous work approved by someone else and closed out when safe.
    Route::prefix('permits')->name('permits.')->middleware('can:work_permits.view')->controller(WorkPermitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:work_permits.create')->name('create');
        Route::post('/', 'store')->middleware('can:work_permits.create')->name('store');
        Route::get('/{permit}', 'show')->whereNumber('permit')->name('show');
        Route::post('/{permit}/decide', 'decide')->whereNumber('permit')->middleware('can:work_permits.approve')->name('decide');
        Route::post('/{permit}/close', 'close')->whereNumber('permit')->name('close');
        Route::post('/{permit}/cancel', 'cancel')->whereNumber('permit')->name('cancel');
    });

    // Keys: the physical keys and who has a copy.
    Route::prefix('keys')->name('keys.')->middleware('can:keys.view')->controller(SiteKeyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:keys.create')->name('create');
        Route::post('/', 'store')->middleware('can:keys.create')->name('store');
        Route::prefix('{key}')->whereNumber('key')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:keys.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:keys.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:keys.delete')->name('destroy');
            Route::post('/issue', 'issue')->middleware('can:keys.edit')->name('issue');
            Route::post('/issues/{issue}/return', 'return')->whereNumber('issue')->middleware('can:keys.edit')->name('return');
        });
    });

    // Inspections: checklists, inspections carried out against them, and actions for failed items.
    Route::prefix('inspections')->name('inspections.')->middleware('can:inspections.view')->controller(InspectionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:inspections.create')->name('store');
        Route::get('/checklists', 'templates')->middleware('can:inspections.edit')->name('templates');
        Route::post('/checklists', 'storeTemplate')->middleware('can:inspections.edit')->name('templates.store');
        Route::get('/checklists/{template}/edit', 'editTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.edit');
        Route::put('/checklists/{template}', 'updateTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.update');
        Route::delete('/checklists/{template}', 'destroyTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.destroy');
        Route::post('/items/{item}/actions', 'storeAction')->whereNumber('item')->middleware('can:inspections.edit')->name('items.actions.store');
        Route::get('/{inspection}', 'show')->whereNumber('inspection')->name('show');
        Route::put('/{inspection}', 'update')->whereNumber('inspection')->middleware('can:inspections.create')->name('update');
        Route::delete('/{inspection}', 'destroy')->whereNumber('inspection')->middleware('can:inspections.delete')->name('destroy');
    });

    // The search box: people, keys, parking, permits to work, fleet and policies.
    Route::get('/find', FindController::class)->middleware('throttle:120,1')->name('find');

    // Fire safety: weekly alarm tests by call point, fire drills and extinguishers.
    Route::prefix('fire-safety')->name('fire-safety.')->middleware('can:fire_safety.view')->controller(FireSafetyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/tests', 'storeTest')->middleware('can:fire_safety.edit')->name('tests.store');
        Route::post('/drills', 'storeDrill')->middleware('can:fire_safety.edit')->name('drills.store');
        Route::post('/call-points', 'storeCallPoint')->middleware('can:fire_safety.edit')->name('call-points.store');
        Route::delete('/call-points/{callPoint}', 'destroyCallPoint')->whereNumber('callPoint')->middleware('can:fire_safety.edit')->name('call-points.destroy');
        Route::post('/extinguishers', 'storeExtinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.store');
        Route::post('/extinguishers/{extinguisher}/serviced', 'serviceExtinguisher')->whereNumber('extinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.serviced');
        Route::delete('/extinguishers/{extinguisher}', 'destroyExtinguisher')->whereNumber('extinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.destroy');
    });

    // Emergency lighting: monthly flick tests and annual full-duration tests.
    Route::prefix('emergency-lighting')->name('emergency-lighting.')->middleware('can:fire_safety.view')->controller(EmergencyLightingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
        Route::post('/rounds', 'storeRound')->middleware('can:fire_safety.edit')->name('rounds.store');
        Route::prefix('/{light}')->whereNumber('light')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:fire_safety.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:fire_safety.edit')->name('retire');
            Route::post('/tests', 'storeTest')->middleware('can:fire_safety.edit')->name('tests.store');
        });
    });

    // Fire doors: the register and its inspections against the checklist.
    Route::prefix('fire-doors')->name('fire-doors.')->middleware('can:fire_safety.view')->controller(FireDoorController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
        Route::prefix('/{door}')->whereNumber('door')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:fire_safety.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:fire_safety.edit')->name('retire');
            Route::post('/inspections', 'storeInspection')->middleware('can:fire_safety.edit')->name('inspections.store');
        });
    });

    // Fire risk assessments: the one in force for each building and its actions.
    Route::prefix('fire-risk')->name('fire-risk.')->middleware('can:fire_safety.view')->controller(FireRiskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
        Route::prefix('/{assessment}')->whereNumber('assessment')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/actions', 'storeAction')->middleware('can:fire_safety.edit')->name('actions.store');
            Route::post('/actions/{action}/done', 'completeAction')->whereNumber('action')->middleware('can:fire_safety.edit')->name('actions.done');
        });
    });

    // Building certificates: gas safety, EICR, EPC, services, with expiry dates.
    Route::prefix('building-certificates')->name('building-certificates.')->middleware('can:building_certificates.view')->controller(BuildingCertificateController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:building_certificates.edit')->name('store');
        Route::get('/{certificate}', 'show')->whereNumber('certificate')->name('show');
        Route::delete('/{certificate}', 'destroy')->whereNumber('certificate')->middleware('can:building_certificates.edit')->name('destroy');
    });

    // Racking: runs, monthly and yearly inspections, and damage anyone can report.
    Route::prefix('racking')->name('racking.')->middleware('can:racking.view')->controller(RackingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:racking.edit')->name('store');
        Route::prefix('/{run}')->whereNumber('run')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:racking.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:racking.edit')->name('retire');
            Route::post('/inspections', 'storeInspection')->middleware('can:racking.edit')->name('inspections.store');
            Route::post('/damages', 'storeDamage')->middleware('can:racking.report')->name('damages.store');
            Route::post('/damages/{damage}/repaired', 'repairDamage')->whereNumber('damage')->middleware('can:racking.edit')->name('damages.repair');
        });
    });

    // Forklifts: trucks, the daily pre-use check, and operator licences.
    Route::prefix('forklifts')->name('forklifts.')->middleware('can:forklifts.view')->controller(ForkliftController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:forklifts.edit')->name('store');
        Route::post('/operators', 'storeOperator')->middleware('can:forklifts.edit')->name('operators.store');
        Route::delete('/operators/{operator}', 'destroyOperator')->whereNumber('operator')->middleware('can:forklifts.edit')->name('operators.destroy');
        Route::prefix('/{forklift}')->whereNumber('forklift')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:forklifts.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:forklifts.edit')->name('retire');
            Route::post('/checks', 'storeCheck')->middleware('can:forklifts.check')->name('checks.store');
        });
    });

    // Extraction (LEV): systems and their COSHH thorough examinations.
    Route::prefix('lev')->name('lev.')->middleware('can:lev.view')->controller(LevController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:lev.edit')->name('store');
        Route::prefix('/{system}')->whereNumber('system')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:lev.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:lev.edit')->name('retire');
            Route::post('/examinations', 'storeExamination')->middleware('can:lev.edit')->name('examinations.store');
        });
    });

    // Evacuation plans (PEEPs): seen by the person, their buddies and fire wardens.
    Route::prefix('evacuation-plans')->name('peeps.')->middleware('can:peeps.view')->controller(EvacuationPlanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->middleware('can:peeps.edit')->name('create');
        Route::post('/', 'store')->middleware('can:peeps.edit')->name('store');
        Route::prefix('/{plan}')->whereNumber('plan')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:peeps.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:peeps.edit')->name('destroy');
            Route::post('/agree', 'agree')->name('agree');
        });
    });

    // Safety roles: first aiders, fire marshals and the cover each building needs.
    Route::prefix('safety-roles')->name('safety-roles.')->middleware('can:safety_roles.view')->controller(SafetyRoleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/roles', 'storeRole')->middleware('can:safety_roles.edit')->name('roles.store');
        Route::post('/holders', 'storeHolder')->middleware('can:safety_roles.edit')->name('holders.store');
        Route::delete('/holders/{holder}', 'destroyHolder')->whereNumber('holder')->middleware('can:safety_roles.edit')->name('holders.destroy');
        Route::post('/targets', 'storeTarget')->middleware('can:safety_roles.edit')->name('targets.store');
    });

    // Ladders: the register and its detailed inspections.
    Route::prefix('ladders')->name('ladders.')->middleware('can:ladders.view')->controller(LadderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:ladders.edit')->name('store');
        Route::prefix('/{ladder}')->whereNumber('ladder')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:ladders.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:ladders.edit')->name('retire');
            Route::post('/inspections', 'storeInspection')->middleware('can:ladders.edit')->name('inspections.store');
        });
    });

    // Defibrillators: where they are, weekly checks and pad and battery expiry.
    Route::prefix('defibrillators')->name('defibrillators.')->middleware('can:defibrillators.view')->controller(DefibrillatorController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:defibrillators.edit')->name('store');
        Route::prefix('/{defibrillator}')->whereNumber('defibrillator')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:defibrillators.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:defibrillators.edit')->name('retire');
            Route::post('/checks', 'storeCheck')->middleware('can:defibrillators.edit')->name('checks.store');
        });
    });

    // Eyewash stations, drench showers and spill kits, and their checks.
    Route::prefix('safety-stations')->name('safety-stations.')->middleware('can:safety_stations.view')->controller(SafetyStationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:safety_stations.edit')->name('store');
        Route::prefix('/{station}')->whereNumber('station')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:safety_stations.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:safety_stations.edit')->name('retire');
            Route::post('/checks', 'storeCheck')->middleware('can:safety_stations.check')->name('checks.store');
        });
    });

    // Waste: collections by stream, monthly totals and the recycling rate.
    Route::prefix('waste')->name('waste.')->middleware('can:waste.view')->controller(WasteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::post('/', 'store')->middleware('can:waste.create')->name('store');
        Route::delete('/{collection}', 'destroy')->whereNumber('collection')->middleware('can:waste.delete')->name('destroy');
    });

    // Pool vehicles: booking the fleet vehicles nobody drives regularly.
    Route::prefix('pool-vehicles')->name('pool-vehicles.')->middleware('can:fleet.book')->controller(PoolVehicleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{booking}', 'destroy')->whereNumber('booking')->name('destroy');
    });

    // Fleet: company vehicles, MOT and service dates, mileage.
    Route::prefix('fleet')->name('fleet.')->middleware('can:fleet.view')->controller(VehicleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:fleet.create')->name('create');
        Route::post('/', 'store')->middleware('can:fleet.create')->name('store');
        Route::prefix('{vehicle}')->whereNumber('vehicle')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:fleet.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:fleet.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:fleet.delete')->name('destroy');
            Route::post('/readings', 'storeReading')->middleware('can:fleet.edit')->name('readings.store');
            Route::get('/check', [VehicleCheckController::class, 'create'])->middleware('can:fleet.check')->name('checks.create');
            Route::post('/checks', [VehicleCheckController::class, 'store'])->middleware('can:fleet.check')->name('checks.store');
            Route::post('/fuel', [FuelFillUpController::class, 'store'])->middleware('can:fleet.check')->name('fuel.store');
            Route::delete('/fuel/{fillUp}', [FuelFillUpController::class, 'destroy'])->whereNumber('fillUp')->name('fuel.destroy');
        });
    });

    // Parking: permits for vehicles, by registration, holder and car park.
    Route::prefix('parking')->name('parking.')->middleware('can:parking.view')->controller(ParkingPermitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:parking.create')->name('create');
        Route::post('/', 'store')->middleware('can:parking.create')->name('store');
        Route::get('/{permit}/edit', 'edit')->whereNumber('permit')->middleware('can:parking.edit')->name('edit');
        Route::put('/{permit}', 'update')->whereNumber('permit')->middleware('can:parking.edit')->name('update');
        Route::post('/{permit}/revoke', 'revoke')->whereNumber('permit')->middleware('can:parking.edit')->name('revoke');
    });

    Route::prefix('rooms')->name('rooms.')->middleware('can:rooms.view')->controller(RoomController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/book', 'book')->middleware('can:rooms.book')->name('book');
        Route::post('/bookings', 'storeBooking')->middleware('can:rooms.book')->name('bookings.store');
        Route::delete('/bookings/{booking}', 'destroyBooking')->whereNumber('booking')->name('bookings.destroy');
        Route::get('/create', 'create')->middleware('can:rooms.create')->name('create');
        Route::post('/', 'store')->middleware('can:rooms.create')->name('store');
        Route::get('/{room}/edit', 'edit')->whereNumber('room')->middleware('can:rooms.edit')->name('edit');
        Route::put('/{room}', 'update')->whereNumber('room')->middleware('can:rooms.edit')->name('update');
        Route::delete('/{room}', 'destroy')->whereNumber('room')->middleware('can:rooms.delete')->name('destroy');
    });

    Route::prefix('equipment')->name('equipment.')->middleware('can:equipment.view')->controller(EquipmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:equipment.create')->name('create');
        Route::post('/', 'store')->middleware('can:equipment.create')->name('store');
        Route::prefix('{equipment}')->whereNumber('equipment')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:equipment.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:equipment.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:equipment.delete')->name('destroy');
            Route::post('/lend', 'lend')->middleware('can:equipment.lend')->name('lend');
            Route::post('/take-back', 'takeBack')->middleware('can:equipment.lend')->name('take-back');
            Route::post('/calibrations', [EquipmentCalibrationController::class, 'store'])->middleware('can:equipment.edit')->name('calibrations.store');
        });
    });

    // Teams: across departments, with who is on shift and training gaps. A team's lead may change its members.
    Route::prefix('teams')->name('teams.')->middleware('can:teams.view')->controller(TeamController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:teams.create')->name('create');
        Route::post('/', 'store')->middleware('can:teams.create')->name('store');
        Route::prefix('{team}')->whereNumber('team')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->middleware('can:teams.delete')->name('destroy');
        });
    });

    // Patrols: routes of checkpoints, walking them, and what each patrol found.
    Route::prefix('patrols')->name('patrols.')->middleware('can:patrols.view')->controller(PatrolController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/routes/create', 'createRoute')->middleware('can:patrols.edit')->name('routes.create');
        Route::post('/routes', 'storeRoute')->middleware('can:patrols.edit')->name('routes.store');
        Route::prefix('routes/{patrolRoute}')->whereNumber('patrolRoute')->group(function () {
            Route::get('/', 'showRoute')->name('routes.show');
            Route::get('/edit', 'editRoute')->middleware('can:patrols.edit')->name('routes.edit');
            Route::put('/', 'updateRoute')->middleware('can:patrols.edit')->name('routes.update');
            Route::delete('/', 'destroyRoute')->middleware('can:patrols.delete')->name('routes.destroy');
            Route::post('/start', 'start')->middleware('can:patrols.create')->name('start');
        });
        Route::get('/{patrol}', 'show')->whereNumber('patrol')->name('show');
        Route::post('/{patrol}/check', 'check')->whereNumber('patrol')->name('check');
        Route::post('/{patrol}/finish', 'finish')->whereNumber('patrol')->name('finish');
    });

    // Lock-up checks: what to check when locking each building up, and each lock-up.
    Route::prefix('lock-up')->name('lock-up.')->middleware('can:lockups.view')->controller(LockupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/checklist', 'checklist')->middleware('can:lockups.edit')->name('checklist');
        Route::put('/checklist', 'saveChecklist')->middleware('can:lockups.edit')->name('checklist.save');
        Route::get('/{building}/check', 'create')->whereNumber('building')->middleware('can:lockups.create')->name('create');
        Route::post('/{building}/check', 'store')->whereNumber('building')->middleware('can:lockups.create')->name('store');
        Route::get('/checks/{lockupCheck}', 'show')->whereNumber('lockupCheck')->name('show');
    });

    // Alarm activations: each time an intruder alarm went off, why, and who attended.
    Route::prefix('alarms')->name('alarms.')->middleware('can:alarms.view')->controller(AlarmController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:alarms.create')->name('create');
        Route::post('/', 'store')->middleware('can:alarms.create')->name('store');
        Route::get('/{alarmActivation}/edit', 'edit')->whereNumber('alarmActivation')->name('edit');
        Route::put('/{alarmActivation}', 'update')->whereNumber('alarmActivation')->name('update');
    });

    // CCTV requests: asking for footage, deciding, releasing and deleting the copy.
    Route::prefix('cctv')->name('cctv.')->middleware('can:cctv.view')->controller(CctvController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:cctv.create')->name('create');
        Route::post('/', 'store')->middleware('can:cctv.create')->name('store');
        Route::prefix('{cctvRequest}')->whereNumber('cctvRequest')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/decide', 'decide')->middleware('can:cctv.manage')->name('decide');
            Route::post('/release', 'release')->middleware('can:cctv.manage')->name('release');
            Route::post('/copy-deleted', 'deleteCopy')->middleware('can:cctv.manage')->name('delete-copy');
        });
    });

    // Contractors on site: signing them in and out once their paperwork is checked.
    Route::prefix('contractors')->name('contractors.')->middleware('can:contractors.view')->controller(ContractorVisitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/sign-in', 'create')->middleware('can:contractors.create')->name('create');
        Route::post('/', 'store')->middleware('can:contractors.create')->name('store');
        Route::prefix('{contractorVisit}')->whereNumber('contractorVisit')->group(function () {
            Route::post('/sign-out', 'signOut')->middleware('can:contractors.create')->name('sign-out');
            Route::get('/edit', 'edit')->middleware('can:contractors.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:contractors.edit')->name('update');
        });
    });

    // Fire roll call: everyone who may be on site, ticked off at the assembly point.
    Route::prefix('roll-call')->name('roll-call.')->middleware('can:roll_call.view')->controller(RollCallController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:roll_call.create')->name('store');
        Route::get('/sheet', 'sheet')->middleware('can:roll_call.create')->name('sheet');
        Route::prefix('{rollCall}')->whereNumber('rollCall')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/print', 'print')->name('print');
            Route::post('/entries/{entry}', 'mark')->whereNumber('entry')->middleware('can:roll_call.create')->name('mark');
            Route::post('/add', 'add')->middleware('can:roll_call.create')->name('add');
            Route::post('/finish', 'finish')->middleware('can:roll_call.create')->name('finish');
        });
    });

    // EV charging: booking the car park's chargers in fair slots.
    Route::prefix('ev-charging')->name('ev-charging.')->middleware('can:ev_charging.view')->controller(EvChargingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:ev_charging.create')->name('store');
        Route::delete('/bookings/{evChargerBooking}', 'destroy')->whereNumber('evChargerBooking')->name('destroy');
        Route::post('/chargers', 'storeCharger')->middleware('can:ev_charging.edit')->name('chargers.store');
        Route::post('/chargers/{evCharger}/toggle', 'toggleCharger')->whereNumber('evCharger')->middleware('can:ev_charging.edit')->name('chargers.toggle');
    });

    // Penalty charges: parking tickets and fines for company vehicles.
    Route::prefix('penalty-charges')->name('penalty-charges.')->middleware('can:penalty_charges.view')->controller(PenaltyChargeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:penalty_charges.create')->name('create');
        Route::post('/', 'store')->middleware('can:penalty_charges.create')->name('store');
        Route::get('/{penaltyCharge}/edit', 'edit')->whereNumber('penaltyCharge')->middleware('can:penalty_charges.edit')->name('edit');
        Route::put('/{penaltyCharge}', 'update')->whereNumber('penaltyCharge')->middleware('can:penalty_charges.edit')->name('update');
    });

    // Delivery discrepancies: goods that arrived short, over, damaged or wrong.
    Route::prefix('discrepancies')->name('discrepancies.')->middleware('can:discrepancies.view')->controller(DeliveryDiscrepancyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:discrepancies.create')->name('create');
        Route::post('/', 'store')->middleware('can:discrepancies.create')->name('store');
        Route::get('/{discrepancy}/edit', 'edit')->whereNumber('discrepancy')->middleware('can:discrepancies.edit')->name('edit');
        Route::put('/{discrepancy}', 'update')->whereNumber('discrepancy')->middleware('can:discrepancies.edit')->name('update');
    });

    // Returns to supplier: authorised, sent back and credited.
    Route::prefix('supplier-returns')->name('supplier-returns.')->middleware('can:supplier_returns.view')->controller(SupplierReturnController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:supplier_returns.create')->name('create');
        Route::post('/', 'store')->middleware('can:supplier_returns.create')->name('store');
        Route::prefix('{supplierReturn}')->whereNumber('supplierReturn')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/authorise', 'authorise')->middleware('can:supplier_returns.edit')->name('authorise');
            Route::post('/send', 'send')->middleware('can:supplier_returns.edit')->name('send');
            Route::post('/close', 'close')->middleware('can:supplier_returns.edit')->name('close');
        });
    });

    // Returnable packaging: pallets, cages and crates in and out, and who holds whose.
    Route::prefix('packaging')->name('packaging.')->middleware('can:packaging.view')->controller(PackagingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:packaging.create')->name('store');
        Route::post('/types', 'storeType')->middleware('can:packaging.edit')->name('types.store');
        Route::post('/types/{packagingType}/toggle', 'toggleType')->whereNumber('packagingType')->middleware('can:packaging.edit')->name('types.toggle');
    });

    // Couriers: parcels going out, asked for by anyone and booked by the mailroom.
    Route::prefix('couriers')->name('couriers.')->middleware('can:couriers.view')->controller(CourierController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:couriers.create')->name('create');
        Route::post('/', 'store')->middleware('can:couriers.create')->name('store');
        Route::prefix('{booking}')->whereNumber('booking')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/book', 'book')->middleware('can:couriers.edit')->name('book');
            Route::post('/progress', 'progress')->middleware('can:couriers.edit')->name('progress');
            Route::post('/cancel', 'cancel')->name('cancel');
        });
    });

    // Yard: trailers checked in at the gate, onto the docks and out again.
    Route::prefix('yard')->name('yard.')->middleware('can:yard.view')->controller(YardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:yard.create')->name('store');
        Route::put('/{trailer}', 'update')->whereNumber('trailer')->middleware('can:yard.edit')->name('update');
        Route::post('/{trailer}/depart', 'depart')->whereNumber('trailer')->middleware('can:yard.create')->name('depart');
    });

    // Customer returns: goods sent back by customers, inspected and settled.
    Route::prefix('customer-returns')->name('customer-returns.')->middleware('can:customer_returns.view')->controller(CustomerReturnController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:customer_returns.create')->name('create');
        Route::post('/', 'store')->middleware('can:customer_returns.create')->name('store');
        Route::prefix('{return}')->whereNumber('return')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/receive', 'receive')->middleware('can:customer_returns.edit')->name('receive');
            Route::post('/settle', 'settle')->middleware('can:customer_returns.edit')->name('settle');
            Route::post('/cancel', 'cancel')->middleware('can:customer_returns.edit')->name('cancel');
        });
    });

    // Purchase requests: anyone asks for something to be bought; purchasing order it or decline it.
    Route::prefix('purchase-requests')->name('purchase-requests.')->middleware('can:purchase_requests.view')->controller(PurchaseRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:purchase_requests.create')->name('store');
        Route::prefix('{purchaseRequest}')->whereNumber('purchaseRequest')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/order', 'order')->middleware('can:purchase_requests.manage')->name('order');
            Route::post('/decline', 'decline')->middleware('can:purchase_requests.manage')->name('decline');
            Route::post('/withdraw', 'withdraw')->name('withdraw');
        });
    });

    // Gifts and hospitality: everyone declares, managers decide on the bigger ones.
    Route::prefix('gifts')->name('gifts.')->middleware('can:gifts.view')->controller(GiftController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:gifts.create')->name('store');
        Route::prefix('{gift}')->whereNumber('gift')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/decide', 'decide')->middleware('can:gifts.manage')->name('decide');
            Route::post('/given-back', 'giveBack')->name('give-back');
            Route::post('/withdraw', 'withdraw')->name('withdraw');
        });
    });

    // Declarations of interest: everyone declares and confirms yearly; managers review.
    Route::prefix('interests')->name('interests.')->middleware('can:interests.view')->controller(InterestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:interests.create')->name('store');
        Route::post('/confirm', 'confirm')->middleware('can:interests.create')->name('confirm');
        Route::prefix('{interestDeclaration}')->whereNumber('interestDeclaration')->group(function () {
            Route::post('/end', 'end')->name('end');
            Route::post('/review', 'review')->middleware('can:interests.manage')->name('review');
        });
    });

    // Data requests: logged on arrival, answered within a month of it or of proof of identity.
    Route::prefix('data-requests')->name('data-requests.')->middleware('can:data_requests.view')->controller(DataRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:data_requests.create')->name('store');
        Route::prefix('{dataRequest}')->whereNumber('dataRequest')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:data_requests.edit')->group(function () {
                Route::post('/identity', 'identity')->name('identity');
                Route::post('/extend', 'extend')->name('extend');
                Route::post('/assign', 'assign')->name('assign');
                Route::post('/close', 'close')->name('close');
            });
        });
    });

    // Data breaches: anyone reports one; those who manage them assess, report and close.
    Route::prefix('data-breaches')->name('data-breaches.')->middleware('can:breaches.view')->controller(DataBreachController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:breaches.create')->name('store');
        Route::prefix('{dataBreach}')->whereNumber('dataBreach')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:breaches.manage')->group(function () {
                Route::post('/assess', 'assess')->name('assess');
                Route::post('/contain', 'contain')->name('contain');
                Route::post('/report', 'report')->name('report');
                Route::post('/tell', 'tell')->name('tell');
                Route::post('/close', 'close')->name('close');
            });
        });
    });

    // Records retention: the schedule, reviewed yearly, and a log of disposals.
    Route::prefix('retention')->name('retention.')->middleware('can:retention.view')->controller(RetentionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:retention.create')->name('create');
        Route::post('/', 'store')->middleware('can:retention.create')->name('store');
        Route::prefix('{retentionRule}')->whereNumber('retentionRule')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:retention.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:retention.edit')->name('update');
            Route::post('/review', 'review')->middleware('can:retention.edit')->name('review');
            Route::post('/dispose', 'dispose')->name('dispose');
        });
    });

    // Whistleblowing: concerns raised by name or anonymously, handled in confidence.
    Route::prefix('whistleblowing')->name('whistleblowing.')->middleware('can:whistleblowing.view')->controller(WhistleblowingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:whistleblowing.create')->name('store');
        Route::get('/follow-up', 'followUpForm')->name('follow-up');
        Route::post('/follow-up', 'followUp')->middleware('throttle:10,1')->name('follow-up.open');
        Route::prefix('{whistleblowingReport}')->whereNumber('whistleblowingReport')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/messages', 'message')->name('message');
            Route::middleware('can:whistleblowing.manage')->group(function () {
                Route::post('/acknowledge', 'acknowledge')->name('acknowledge');
                Route::post('/close', 'close')->name('close');
            });
        });
    });

    // Complaints: acknowledged in two working days, answered in twenty, escalated if not satisfied.
    Route::prefix('complaints')->name('complaints.')->middleware('can:complaints.view')->controller(ComplaintController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:complaints.create')->name('store');
        Route::prefix('{complaint}')->whereNumber('complaint')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:complaints.edit')->group(function () {
                Route::post('/acknowledge', 'acknowledge')->name('acknowledge');
                Route::post('/assign', 'assign')->name('assign');
                Route::post('/resolve', 'resolve')->name('resolve');
                Route::post('/escalate', 'escalate')->name('escalate');
            });
        });
    });

    // Internal audits: the programme, each audit's findings, and closing them.
    Route::prefix('audits')->name('audits.')->middleware('can:audits.view')->controller(AuditController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:audits.create')->name('store');
        Route::prefix('{audit}')->whereNumber('audit')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:audits.edit')->group(function () {
                Route::post('/complete', 'complete')->name('complete');
                Route::post('/cancel', 'cancel')->name('cancel');
                Route::post('/findings', 'addFinding')->name('findings.store');
            });
            Route::post('/findings/{finding}/close', 'closeFinding')->whereNumber('finding')->name('findings.close');
        });
    });

    // Legal register: what applies, how, and regular compliance evaluations.
    Route::prefix('legal')->name('legal.')->middleware('can:legal.view')->controller(LegalRegisterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:legal.create')->name('create');
        Route::post('/', 'store')->middleware('can:legal.create')->name('store');
        Route::prefix('{legalRequirement}')->whereNumber('legalRequirement')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:legal.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:legal.edit')->name('update');
            Route::post('/evaluate', 'evaluate')->name('evaluate');
        });
    });

    // Continuity plans: what to do when something big goes wrong, tested regularly.
    Route::prefix('continuity')->name('continuity.')->middleware('can:continuity.view')->controller(ContinuityPlanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:continuity.create')->name('create');
        Route::post('/', 'store')->middleware('can:continuity.create')->name('store');
        Route::prefix('{continuityPlan}')->whereNumber('continuityPlan')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:continuity.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:continuity.edit')->name('update');
            Route::post('/tests', 'test')->name('test');
        });
    });

    // Change requests: asked for, approved by someone else and closed with how it went.
    Route::prefix('changes')->name('changes.')->middleware('can:changes.view')->controller(ChangeRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:changes.create')->name('store');
        Route::prefix('{changeRequest}')->whereNumber('changeRequest')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:changes.manage')->group(function () {
                Route::post('/approve', 'approve')->name('approve');
                Route::post('/reject', 'reject')->name('reject');
            });
            Route::post('/close', 'close')->name('close');
            Route::post('/cancel', 'cancel')->name('cancel');
        });
    });

    // Access reviews: reviewers keep, remove or change each account; IT makes the changes.
    Route::prefix('access-reviews')->name('access-reviews.')->controller(AccessReviewController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:access_reviews.create')->name('store');
        Route::prefix('{accessReview}')->whereNumber('accessReview')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/decide', 'decide')->name('decide');
            Route::post('/complete', 'complete')->name('complete');
            Route::post('/entries/{entry}/action', 'action')->whereNumber('entry')->middleware('can:access_reviews.edit')->name('action');
        });
    });

    // Domains and certificates: what runs out when, renewed or retired.
    Route::prefix('renewals')->name('renewals.')->middleware('can:renewals.view')->controller(ItRenewalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:renewals.create')->name('store');
        Route::prefix('{itRenewal}')->whereNumber('itRenewal')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:renewals.edit')->group(function () {
                Route::put('/', 'update')->name('update');
                Route::post('/renew', 'renew')->name('renew');
                Route::post('/retire', 'retire')->name('retire');
            });
        });
    });

    // Backups: checks that they ran and test restores.
    Route::prefix('backups')->name('backups.')->middleware('can:backups.view')->controller(BackupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:backups.create')->name('store');
        Route::prefix('{backupJob}')->whereNumber('backupJob')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/checks', 'check')->name('check');
            Route::middleware('can:backups.edit')->group(function () {
                Route::put('/', 'update')->name('update');
                Route::post('/retire', 'retire')->name('retire');
            });
        });
    });

    // Service outages: anyone reports, IT updates and resolves.
    Route::prefix('outages')->name('outages.')->middleware('can:outages.view')->controller(ServiceOutageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:outages.create')->name('store');
        Route::prefix('{serviceOutage}')->whereNumber('serviceOutage')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:outages.manage')->group(function () {
                Route::post('/updates', 'postUpdate')->name('update');
                Route::post('/resolve', 'resolve')->name('resolve');
                Route::post('/dismiss', 'dismiss')->name('dismiss');
            });
        });
    });

    // F-gas: refrigerant held and leak checks.
    Route::prefix('fgas')->name('fgas.')->middleware('can:fgas.view')->controller(FgasController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:fgas.edit')->name('store');
        Route::prefix('{fgasUnit}')->whereNumber('fgasUnit')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:fgas.edit')->group(function () {
                Route::put('/', 'update')->name('update');
                Route::post('/retire', 'retire')->name('retire');
                Route::post('/checks', 'storeCheck')->name('checks.store');
            });
        });
    });

    // Pressure systems: written schemes and examinations.
    Route::prefix('pressure')->name('pressure.')->middleware('can:pressure.view')->controller(PressureSystemController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:pressure.edit')->name('store');
        Route::prefix('{pressureSystem}')->whereNumber('pressureSystem')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::middleware('can:pressure.edit')->group(function () {
                Route::put('/', 'update')->name('update');
                Route::post('/retire', 'retire')->name('retire');
                Route::post('/examinations', 'storeExamination')->name('examinations.store');
                Route::post('/examinations/{examination}/repaired', 'repaired')->whereNumber('examination')->scopeBindings()->name('repaired');
            });
        });
    });

    // Company cards: statement lines explained by the holder, approved or queried by finance.
    Route::prefix('company-cards')->name('company-cards.')->middleware('can:card_transactions.view')->controller(CompanyCardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeCard')->middleware('can:card_transactions.manage')->name('store');
        Route::post('/{card}/toggle', 'toggleCard')->whereNumber('card')->middleware('can:card_transactions.manage')->name('toggle');
        Route::post('/lines', 'storeLines')->middleware('can:card_transactions.manage')->name('lines.store');
        Route::prefix('lines/{transaction}')->whereNumber('transaction')->name('lines.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/explain', 'explain')->name('explain');
            Route::post('/decide', 'decide')->middleware('can:card_transactions.manage')->name('decide');
        });
    });

    // Software subscriptions: costs, licences in use and renewal dates.
    Route::prefix('subscriptions')->name('subscriptions.')->middleware('can:subscriptions.view')->controller(SoftwareSubscriptionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:subscriptions.create')->name('create');
        Route::post('/', 'store')->middleware('can:subscriptions.create')->name('store');
        Route::prefix('{subscription}')->whereNumber('subscription')->group(function () {
            Route::get('/edit', 'edit')->middleware('can:subscriptions.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:subscriptions.edit')->name('update');
            Route::post('/renew', 'renew')->middleware('can:subscriptions.edit')->name('renew');
            Route::post('/cancel', 'cancel')->middleware('can:subscriptions.edit')->name('cancel');
            Route::delete('/', 'destroy')->middleware('can:subscriptions.delete')->name('destroy');
        });
    });

    // Insurance: policies, renewals and claims.
    Route::prefix('insurance')->name('insurance.')->middleware('can:insurance.view')->controller(InsuranceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:insurance.create')->name('create');
        Route::post('/', 'store')->middleware('can:insurance.create')->name('store');
        Route::post('/claims/{claim}', 'updateClaim')->whereNumber('claim')->middleware('can:insurance.edit')->name('claims.update');
        Route::prefix('{policy}')->whereNumber('policy')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:insurance.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:insurance.edit')->name('update');
            Route::post('/renew', 'renew')->middleware('can:insurance.edit')->name('renew');
            Route::post('/claims', 'storeClaim')->middleware('can:insurance.edit')->name('claims.store');
            Route::delete('/', 'destroy')->middleware('can:insurance.delete')->name('destroy');
        });
    });

    // Access control: badges, keys and fobs, what they open and whether they came back.
    Route::prefix('access')->name('access.')->middleware('can:access.view')->controller(AccessController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:access.create')->name('create');
        Route::post('/', 'store')->middleware('can:access.create')->name('store');
        Route::prefix('{credential}')->whereNumber('credential')->group(function () {
            Route::get('/edit', 'edit')->middleware('can:access.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:access.edit')->name('update');
            Route::post('/close', 'close')->middleware('can:access.edit')->name('close');
            Route::delete('/', 'destroy')->middleware('can:access.delete')->name('destroy');
        });
    });

    // Utilities: meters, readings and the use between them.
    Route::prefix('utilities')->name('utilities.')->middleware('can:utilities.view')->controller(UtilityController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/meters/create', 'create')->middleware('can:utilities.edit')->name('create');
        Route::post('/meters', 'store')->middleware('can:utilities.edit')->name('store');
        Route::prefix('meters/{meter}')->whereNumber('meter')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:utilities.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:utilities.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:utilities.delete')->name('destroy');
            Route::post('/readings', 'storeReading')->middleware('can:utilities.create')->name('readings.store');
            Route::delete('/readings/{reading}', 'destroyReading')->whereNumber('reading')->middleware('can:utilities.delete')->name('readings.destroy');
        });
    });

    // Suppliers: who Fort Vale buys from, and whether they may still be ordered from.
    Route::prefix('suppliers')->name('suppliers.')->middleware('can:suppliers.view')->controller(SupplierController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:suppliers.create')->name('create');
        Route::post('/', 'store')->middleware('can:suppliers.create')->name('store');
        Route::prefix('{supplier}')->whereNumber('supplier')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:suppliers.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:suppliers.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:suppliers.delete')->name('destroy');
            Route::post('/ratings', 'rate')->middleware('can:suppliers.rate')->name('rate');
            Route::post('/certificates', 'storeCertificate')->middleware('can:suppliers.edit')->name('certificates.store');
            Route::delete('/certificates/{certificate}', 'destroyCertificate')->whereNumber('certificate')->middleware('can:suppliers.edit')->name('certificates.destroy');
            Route::delete('/ratings/{rating}', 'destroyRating')->whereNumber('rating')->middleware('can:suppliers.rate')->name('ratings.destroy');
        });
    });

    // Approvals: purchase orders and invoices waiting for my decision.
    Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('can:approvals')->name('approvals.index');

    // Exports: every CSV export I may download.
    Route::get('/reports/exports', [ExportController::class, 'index'])->middleware('can:exports-page')->name('reports.exports');
    Route::get('/reports/exports/{register}', [RegisterExportController::class, 'show'])->name('reports.exports.register');

    // Reports: compliance figures across training, maintenance, incidents, patrols, meters and access.
    Route::prefix('reports')->name('reports.')->middleware('can:reports.compliance')->controller(ComplianceReportController::class)->group(function () {
        Route::get('/compliance', 'index')->name('compliance');
        Route::get('/compliance/export', 'export')->name('compliance.export');
    });

    // Reports: who is missing training their teams require.
    Route::prefix('reports')->name('reports.')->middleware('can:training.view')->controller(TrainingGapsController::class)->group(function () {
        Route::get('/training-gaps', 'index')->name('training-gaps');
        Route::get('/training-gaps/export', 'export')->name('training-gaps.export');
    });

    // Reports: equipment by category and building, at cost and at book value.
    Route::prefix('reports')->name('reports.')->middleware('can:reports.assets')->controller(AssetReportController::class)->group(function () {
        Route::get('/assets', 'index')->name('assets');
        Route::get('/assets/export', 'export')->name('assets.export');
    });

    // Reports: each department's budget against its approved orders, month by month.
    Route::prefix('reports')->name('reports.')->middleware('can:budgets.view')->controller(BudgetReportController::class)->group(function () {
        Route::get('/budget', 'index')->name('budget');
        Route::get('/budget/export', 'export')->name('budget.export');
    });

    // Reports: carbon emissions by scope from what the registers record.
    Route::prefix('reports')->name('reports.')->middleware('can:reports.carbon')->controller(CarbonReportController::class)->group(function () {
        Route::get('/carbon', 'index')->name('carbon');
        Route::get('/carbon/export', 'export')->name('carbon.export');
    });

    // Reports: what runs out soon across every register I can see.
    Route::prefix('reports')->name('reports.')->middleware('can:expiring-soon')->controller(ExpiringSoonReportController::class)->group(function () {
        Route::get('/expiring', 'index')->name('expiring');
        Route::get('/expiring/export', 'export')->name('expiring.export');
    });

    // Reports: a week of health and safety at a glance.
    Route::get('/reports/safety-week', [SafetyWeekReportController::class, 'index'])->middleware('can:safety-week')->name('reports.safety-week');

    // Reports: how much of the office is used, desks, rooms and days in.
    Route::prefix('reports')->name('reports.')->middleware('can:reports.space')->controller(SpaceReportController::class)->group(function () {
        Route::get('/space', 'index')->name('space');
        Route::get('/space/export', 'export')->name('space.export');
    });

    // Docks: hauliers' slots on the loading docks.
    Route::prefix('docks')->name('docks.')->middleware('can:docks.view')->controller(DockController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/bookings', 'book')->middleware('can:docks.create')->name('book');
        Route::post('/bookings/{booking}/arrive', 'arrive')->whereNumber('booking')->middleware('can:docks.edit')->name('arrive');
        Route::post('/bookings/{booking}/depart', 'depart')->whereNumber('booking')->middleware('can:docks.edit')->name('depart');
        Route::delete('/bookings/{booking}', 'cancel')->whereNumber('booking')->middleware('can:docks.create')->name('cancel');
        Route::post('/', 'store')->middleware('can:docks.edit')->name('store');
        Route::post('/{dock}/toggle', 'toggle')->whereNumber('dock')->middleware('can:docks.edit')->name('toggle');
    });

    // Supplies: stationery and consumables people ask stores for.
    Route::prefix('supplies')->name('supplies.')->middleware('can:supplies.view')->controller(SupplyRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:supplies.create')->name('store');
        Route::post('/{supplyRequest}/handle', 'handle')->whereNumber('supplyRequest')->middleware('can:supplies.edit')->name('handle');
        Route::post('/{supplyRequest}/cancel', 'cancel')->whereNumber('supplyRequest')->name('cancel');
    });

    // Shipments: deliveries coming in and consignments going out.
    Route::prefix('shipments')->name('shipments.')->middleware('can:shipments.view')->controller(ShipmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:shipments.create')->name('create');
        Route::post('/', 'store')->middleware('can:shipments.create')->name('store');
        Route::prefix('{shipment}')->whereNumber('shipment')->group(function () {
            Route::get('/edit', 'edit')->middleware('can:shipments.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:shipments.edit')->name('update');
            Route::patch('/status', 'updateStatus')->middleware('can:shipments.edit')->name('status');
            Route::delete('/', 'destroy')->middleware('can:shipments.delete')->name('destroy');
        });
    });

    // Invoices: matched to purchase orders, approved by someone other than whoever logged them, then paid.
    Route::prefix('invoices')->name('invoices.')->middleware('can:invoices.view')->controller(InvoiceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->middleware('can:invoices.create')->name('create');
        Route::post('/', 'store')->middleware('can:invoices.create')->name('store');
        Route::prefix('{invoice}')->whereNumber('invoice')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:invoices.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:invoices.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:invoices.delete')->name('destroy');
            Route::post('/move/{move}', 'move')->whereIn('move', array_keys(Invoice::MOVES))->name('move');
        });
    });

    // Stock: items, how many are in each warehouse, and every movement.
    Route::prefix('stock')->name('stock.')->middleware('can:stock.view')->group(function () {
        Route::prefix('warehouses')->name('warehouses.')->controller(WarehouseController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('can:stock.edit')->name('store');
            Route::put('/{warehouse}', 'update')->whereNumber('warehouse')->middleware('can:stock.edit')->name('update');
            Route::delete('/{warehouse}', 'destroy')->whereNumber('warehouse')->middleware('can:stock.delete')->name('destroy');
        });
        Route::prefix('stocktakes')->name('stocktakes.')->controller(StocktakeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('can:stock.adjust')->name('store');
            Route::get('/{stocktake}', 'show')->whereNumber('stocktake')->name('show');
            Route::put('/{stocktake}', 'update')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('update');
            Route::post('/{stocktake}/apply', 'apply')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('apply');
            Route::post('/{stocktake}/cancel', 'cancel')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('cancel');
        });
        Route::prefix('batches')->name('batches.')->controller(StockBatchController::class)->group(function () {
            Route::get('/expiring', 'expiring')->name('expiring');
            Route::post('/items/{item}', 'store')->whereNumber('item')->middleware('can:stock.adjust')->name('store');
            Route::post('/{batch}/dispose', 'dispose')->whereNumber('batch')->middleware('can:stock.adjust')->name('dispose');
        });
        Route::prefix('reorder')->name('reorder.')->controller(ReorderController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('can:purchase_orders.create')->name('store');
        });
        Route::controller(StockController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/create', 'create')->middleware('can:stock.create')->name('create');
            Route::post('/', 'store')->middleware('can:stock.create')->name('store');
            Route::prefix('{item}')->whereNumber('item')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('/edit', 'edit')->middleware('can:stock.edit')->name('edit');
                Route::put('/', 'update')->middleware('can:stock.edit')->name('update');
                Route::delete('/', 'destroy')->middleware('can:stock.delete')->name('destroy');
                Route::post('/movements', 'move')->middleware('can:stock.adjust')->name('move');
            });
        });
    });

    // Contracts: agreements with suppliers, their notice dates and renewals.
    Route::prefix('contracts')->name('contracts.')->middleware('can:contracts.view')->controller(ContractController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:contracts.create')->name('create');
        Route::post('/', 'store')->middleware('can:contracts.create')->name('store');
        Route::prefix('{contract}')->whereNumber('contract')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:contracts.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:contracts.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:contracts.delete')->name('destroy');
        });
    });

    // Budgets: each department's yearly budget against its approved purchase orders.
    Route::prefix('budgets')->name('budgets.')->middleware('can:budgets.view')->controller(BudgetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->middleware('can:budgets.edit')->name('update');
    });

    // Purchase orders: priced lines, approved by someone other than the requester, then received.
    Route::prefix('purchase-orders')->name('purchase-orders.')->middleware('can:purchase_orders.view')->controller(PurchaseOrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->middleware('can:purchase_orders.create')->name('create');
        Route::post('/', 'store')->middleware('can:purchase_orders.create')->name('store');
        Route::prefix('{order}')->whereNumber('order')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->middleware('can:purchase_orders.delete')->name('destroy');
            Route::post('/move/{move}', 'move')->whereIn('move', array_keys(PurchaseOrder::MOVES))->name('move');
            Route::post('/notes', 'storeNote')->name('notes.store');
            Route::post('/receive', 'receive')->name('receive');
        });
    });

    // Activity: what happened recently across Fort Vale, as far as you may see it.
    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    // Incidents: report one, follow your reports; investigators see and close them all.
    Route::prefix('incidents')->name('incidents.')->middleware('can:incidents.view')->controller(IncidentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'create')->middleware('can:incidents.create')->name('create');
        Route::post('/', 'store')->middleware('can:incidents.create')->name('store');
        Route::get('/{incident}', 'show')->whereNumber('incident')->name('show');
        Route::patch('/{incident}', 'update')->whereNumber('incident')->middleware('can:incidents.edit')->name('update');
        Route::post('/{incident}/notes', 'storeNote')->whereNumber('incident')->name('notes.store');
    });

    // Corrective actions: follow-up work from incidents and risks, with an owner and a due date.
    Route::get('/corrective-actions', [CorrectiveActionController::class, 'index'])->middleware('can:corrective-actions')->name('corrective-actions.index');
    Route::post('/incidents/{incident}/actions', [CorrectiveActionController::class, 'storeForIncident'])->whereNumber('incident')->middleware(['can:incidents.view', 'can:incidents.edit'])->name('incidents.actions.store');
    Route::post('/risks/{risk}/actions', [CorrectiveActionController::class, 'storeForRisk'])->whereNumber('risk')->middleware(['can:risks.view', 'can:risks.edit'])->name('risks.actions.store');
    Route::post('/corrective-actions/{action}/done', [CorrectiveActionController::class, 'complete'])->whereNumber('action')->name('corrective-actions.done');
    Route::delete('/corrective-actions/{action}', [CorrectiveActionController::class, 'destroy'])->whereNumber('action')->name('corrective-actions.destroy');

    // PPE: protective equipment issued to people and when to replace it.
    Route::get('/ppe/people/{person}', [PpeController::class, 'person'])->whereNumber('person')->name('ppe.person');
    Route::prefix('ppe')->name('ppe.')->middleware('can:ppe.view')->controller(PpeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:ppe.create')->name('store');
        Route::post('/{issue}/returned', 'returned')->whereNumber('issue')->middleware('can:ppe.edit')->name('returned');
        Route::post('/{issue}/replace', 'replace')->whereNumber('issue')->middleware(['can:ppe.create', 'can:ppe.edit'])->name('replace');
        Route::delete('/{issue}', 'destroy')->whereNumber('issue')->middleware('can:ppe.edit')->name('destroy');
    });

    // Meetings: minutes and the actions agreed.
    Route::prefix('meetings')->name('meetings.')->middleware('can:meetings.view')->controller(MeetingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:meetings.create')->name('create');
        Route::post('/', 'store')->middleware('can:meetings.create')->name('store');
        Route::prefix('/{meeting}')->whereNumber('meeting')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::post('/actions', 'storeAction')->name('actions.store');
            Route::post('/actions/{action}/toggle', 'toggleAction')->whereNumber('action')->name('actions.toggle');
            Route::delete('/actions/{action}', 'destroyAction')->whereNumber('action')->name('actions.destroy');
        });
    });

    // Skills matrix: who can do what, and skills too few people can cover.
    Route::prefix('skills')->name('skills.')->middleware('can:skills.view')->controller(SkillController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeSkill')->middleware('can:skills.edit')->name('store');
        Route::put('/{skill}', 'updateSkill')->whereNumber('skill')->middleware('can:skills.edit')->name('update');
        Route::delete('/{skill}', 'destroySkill')->whereNumber('skill')->middleware('can:skills.edit')->name('destroy');
        Route::get('/people/{person}', 'person')->whereNumber('person')->name('person');
        Route::put('/people/{person}', 'savePerson')->whereNumber('person')->name('person.save');
    });

    // Knowledge base: how-to articles to search before raising a ticket.
    Route::prefix('knowledge-base')->name('kb.')->middleware('can:knowledge_base.view')->controller(KnowledgeBaseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/suggest', 'suggest')->middleware('throttle:60,1')->name('suggest');
        Route::get('/create', 'create')->middleware('can:knowledge_base.create')->name('create');
        Route::post('/', 'store')->middleware('can:knowledge_base.create')->name('store');
        Route::prefix('/{article}')->whereNumber('article')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->middleware('can:knowledge_base.delete')->name('destroy');
            Route::post('/vote', 'vote')->name('vote');
        });
    });

    // Events: sign up for a place, or the waiting list when full.
    Route::prefix('events')->name('events.')->middleware('can:events.view')->controller(EventController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:events.create')->name('create');
        Route::post('/', 'store')->middleware('can:events.create')->name('store');
        Route::prefix('/{event}')->whereNumber('event')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::post('/cancel', 'cancel')->name('cancel');
            Route::post('/signup', 'signUp')->name('signup');
            Route::delete('/signup', 'withdraw')->name('withdraw');
            Route::get('/calendar.ics', 'calendar')->name('calendar');
        });
    });

    // Policies: people read and confirm them; a new version asks again.
    Route::prefix('policies')->name('policies.')->middleware('can:policies.view')->controller(PolicyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:policies.create')->name('create');
        Route::post('/', 'store')->middleware('can:policies.create')->name('store');
        Route::get('/{policy}', 'show')->whereNumber('policy')->name('show');
        Route::post('/{policy}/confirm', 'confirm')->whereNumber('policy')->name('confirm');
        Route::get('/{policy}/edit', 'edit')->whereNumber('policy')->middleware('can:policies.edit')->name('edit');
        Route::put('/{policy}', 'update')->whereNumber('policy')->middleware('can:policies.edit')->name('update');
        Route::delete('/{policy}', 'destroy')->whereNumber('policy')->middleware('can:policies.delete')->name('destroy');
    });

    // Cleaning: areas on a daily, weekly or monthly schedule, signed off when cleaned.
    Route::prefix('cleaning')->name('cleaning.')->middleware('can:cleaning.view')->controller(CleaningController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeArea')->middleware('can:cleaning.edit')->name('areas.store');
        Route::post('/{area}/cleaned', 'log')->whereNumber('area')->middleware('can:cleaning.log')->name('log');
        Route::delete('/{area}', 'destroyArea')->whereNumber('area')->middleware('can:cleaning.edit')->name('areas.destroy');
    });

    // Out of hours: requests to be on site outside normal hours, approved by security.
    Route::prefix('out-of-hours')->name('after-hours.')->middleware('can:after_hours.view')->controller(AfterHoursController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:after_hours.create')->name('store');
        Route::prefix('/{afterHours}')->whereNumber('afterHours')->group(function () {
            Route::post('/approve', 'approve')->middleware('can:after_hours.approve')->name('approve');
            Route::post('/decline', 'decline')->middleware('can:after_hours.approve')->name('decline');
            Route::post('/cancel', 'cancel')->name('cancel');
        });
    });

    // Lifting equipment: LOLER register and thorough examinations.
    Route::prefix('lifting')->name('lifting.')->middleware('can:lifting.view')->controller(LiftingEquipmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:lifting.edit')->name('store');
        Route::prefix('/{equipment}')->whereNumber('equipment')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:lifting.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:lifting.edit')->name('retire');
            Route::post('/examinations', 'storeExamination')->middleware('can:lifting.edit')->name('examinations.store');
        });
    });

    // Gritting: winter gritting rounds, the areas they cover and salt stock.
    Route::prefix('gritting')->name('gritting.')->middleware('can:gritting.view')->controller(GrittingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/runs', 'storeRun')->middleware('can:gritting.log')->name('runs.store');
        Route::post('/deliveries', 'storeDelivery')->middleware('can:gritting.edit')->name('deliveries.store');
        Route::post('/areas', 'storeArea')->middleware('can:gritting.edit')->name('areas.store');
        Route::post('/areas/{area}/toggle', 'toggleArea')->whereNumber('area')->middleware('can:gritting.edit')->name('areas.toggle');
    });

    // Fridges: daily temperature readings of fridges and freezers.
    Route::prefix('fridges')->name('fridges.')->middleware('can:fridges.view')->controller(FridgeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:fridges.edit')->name('store');
        Route::prefix('/{fridge}')->whereNumber('fridge')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:fridges.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:fridges.edit')->name('retire');
            Route::post('/readings', 'storeReading')->middleware('can:fridges.log')->name('readings.store');
        });
    });

    // Asbestos: the register of asbestos-containing materials and their inspections.
    Route::prefix('asbestos')->name('asbestos.')->middleware('can:asbestos.view')->controller(AsbestosController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:asbestos.edit')->name('store');
        Route::prefix('/{item}')->whereNumber('item')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:asbestos.edit')->name('update');
            Route::post('/remove', 'remove')->middleware('can:asbestos.edit')->name('remove');
            Route::post('/inspections', 'storeInspection')->middleware('can:asbestos.edit')->name('inspections.store');
        });
    });

    // PAT testing: portable appliances and their electrical safety tests.
    Route::prefix('pat')->name('pat.')->middleware('can:pat.view')->controller(PatController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:pat.edit')->name('store');
        Route::prefix('/{appliance}')->whereNumber('appliance')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('can:pat.edit')->name('update');
            Route::post('/retire', 'retire')->middleware('can:pat.edit')->name('retire');
            Route::post('/tests', 'storeTest')->middleware('can:pat.test')->name('tests.store');
        });
    });

    // Pest control: sightings and contractor visits.
    Route::prefix('pests')->name('pests.')->middleware('can:pests.view')->controller(PestControlController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/sightings', 'storeSighting')->middleware('can:pests.create')->name('sightings.store');
        Route::post('/sightings/{sighting}/resolve', 'resolve')->whereNumber('sighting')->middleware('can:pests.edit')->name('sightings.resolve');
        Route::post('/visits', 'storeVisit')->middleware('can:pests.edit')->name('visits.store');
    });

    // Water hygiene: flushing little-used outlets and temperature checks.
    Route::prefix('water')->name('water.')->middleware('can:water.view')->controller(WaterHygieneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeOutlet')->middleware('can:water.edit')->name('outlets.store');
        Route::post('/{outlet}/flush', 'flush')->whereNumber('outlet')->middleware('can:water.log')->name('flush');
        Route::post('/{outlet}/temperature', 'temperature')->whereNumber('outlet')->middleware('can:water.log')->name('temperature');
        Route::delete('/{outlet}', 'destroyOutlet')->whereNumber('outlet')->middleware('can:water.edit')->name('outlets.destroy');
    });

    // On call: who to ring out of hours, week by week.
    Route::prefix('on-call')->name('on-call.')->middleware('can:on_call.view')->controller(OnCallController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'assign')->middleware('can:on_call.edit')->name('assign');
    });

    // Lone working: check-ins for people working on their own.
    Route::prefix('lone-working')->name('lone-working.')->middleware('can:lone_working.view')->controller(LoneWorkingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'start')->middleware('can:lone_working.create')->name('start');
        Route::post('/{session}/check-in', 'checkIn')->whereNumber('session')->name('check-in');
        Route::post('/{session}/finish', 'finish')->whereNumber('session')->name('finish');
    });

    // Site inductions for staff and contractors.
    Route::prefix('inductions')->name('inductions.')->middleware('can:inductions.view')->controller(InductionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:inductions.edit')->name('store');
        Route::post('/{induction}/renew', 'renew')->whereNumber('induction')->middleware('can:inductions.edit')->name('renew');
        Route::delete('/{induction}', 'destroy')->whereNumber('induction')->middleware('can:inductions.edit')->name('destroy');
    });

    // Onboarding: new starter checklists from a standard task list.
    Route::prefix('onboarding')->name('onboarding.')->middleware('can:onboarding.view')->controller(OnboardingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:onboarding.edit')->name('store');
        Route::post('/tasks', 'storeTask')->middleware('can:onboarding.edit')->name('tasks.store');
        Route::delete('/tasks/{task}', 'destroyTask')->whereNumber('task')->middleware('can:onboarding.edit')->name('tasks.destroy');
        Route::get('/{checklist}', 'show')->whereNumber('checklist')->name('show');
        Route::post('/{checklist}/items/{item}', 'toggle')->whereNumber(['checklist', 'item'])->middleware('can:onboarding.edit')->name('toggle');
        Route::delete('/{checklist}', 'destroy')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('destroy');
    });

    // Driver checks: DVLA licence checks for people who drive for work.
    Route::prefix('driver-checks')->name('driving-licences.')->middleware('can:driving_licences.view')->controller(DrivingLicenceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{person}', 'show')->whereNumber('person')->name('show');
        Route::post('/{person}', 'store')->whereNumber('person')->middleware('can:driving_licences.edit')->name('store');
    });

    // Health surveillance: who needs which checks and the outcomes. HR only.
    Route::prefix('health-surveillance')->name('health-surveillance.')->middleware('can:health_surveillance.view')->controller(HealthSurveillanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/enrolments', 'storeEnrolment')->middleware('can:health_surveillance.edit')->name('enrolments.store');
        Route::delete('/enrolments/{enrolment}', 'destroyEnrolment')->whereNumber('enrolment')->middleware('can:health_surveillance.edit')->name('enrolments.destroy');
        Route::get('/{person}', 'show')->whereNumber('person')->name('show');
        Route::post('/{person}', 'storeCheck')->whereNumber('person')->middleware('can:health_surveillance.edit')->name('checks.store');
    });

    // One-to-ones and appraisals: managers write them up, the person adds their notes.
    Route::prefix('one-to-ones')->name('appraisals.')->middleware('can:appraisals.view')->controller(AppraisalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/people/{person}', 'show')->whereNumber('person')->name('show');
        Route::post('/people/{person}', 'store')->whereNumber('person')->middleware('can:appraisals.edit')->name('store');
        Route::patch('/{meeting}/my-notes', 'updateReportNotes')->whereNumber('meeting')->name('notes.update');
    });

    // Probation: HR start one per new starter; their manager holds the reviews.
    Route::prefix('probation')->name('probation.')->middleware('can:probation.view')->controller(ProbationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:probation.edit')->name('store');
        Route::get('/{probation}', 'show')->whereNumber('probation')->name('show');
        Route::post('/{probation}/reviews', 'storeReview')->whereNumber('probation')->middleware('can:probation.edit')->name('reviews.store');
    });

    // Right to work: checks on file and follow-ups for time-limited permission. HR only.
    Route::prefix('right-to-work')->name('right-to-work.')->middleware('can:right_to_work.view')->controller(RightToWorkController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{person}', 'show')->whereNumber('person')->name('show');
        Route::post('/{person}', 'store')->whereNumber('person')->middleware('can:right_to_work.edit')->name('store');
    });

    // Leavers: a checklist per leaver and what they still have to hand back.
    Route::prefix('leavers')->name('leavers.')->middleware('can:onboarding.view')->controller(LeaverController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:onboarding.edit')->name('store');
        Route::post('/tasks', 'storeTask')->middleware('can:onboarding.edit')->name('tasks.store');
        Route::delete('/tasks/{task}', 'destroyTask')->whereNumber('task')->middleware('can:onboarding.edit')->name('tasks.destroy');
        Route::get('/{checklist}', 'show')->whereNumber('checklist')->name('show');
        Route::post('/{checklist}/items/{item}', 'toggle')->whereNumber(['checklist', 'item'])->middleware('can:onboarding.edit')->name('toggle');
        Route::put('/{checklist}/exit-interview', 'saveExitInterview')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('exit-interview.save');
        Route::delete('/{checklist}', 'destroy')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('destroy');
    });

    // Pulse: the anonymous weekly how-was-your-week question.
    Route::prefix('pulse')->name('pulse.')->middleware('can:pulse.view')->controller(PulseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });

    // Thanks: public thank-yous between colleagues.
    Route::prefix('thanks')->name('thanks.')->middleware('can:thanks.view')->controller(ThanksController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:thanks.create')->name('store');
        Route::delete('/{thanks}', 'destroy')->whereNumber('thanks')->name('destroy');
    });

    // Suggestion box: ideas, votes and answers.
    Route::prefix('suggestions')->name('suggestions.')->middleware('can:suggestions.view')->controller(SuggestionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:suggestions.create')->name('store');
        Route::post('/{suggestion}/vote', 'vote')->whereNumber('suggestion')->middleware('can:suggestions.create')->name('vote');
        Route::post('/{suggestion}/respond', 'respond')->whereNumber('suggestion')->middleware('can:suggestions.edit')->name('respond');
        Route::delete('/{suggestion}', 'destroy')->whereNumber('suggestion')->middleware('can:suggestions.edit')->name('destroy');
    });

    // Petty cash: tins, what was spent, top-ups and cash counts.
    Route::prefix('petty-cash')->name('petty-cash.')->middleware('can:petty_cash.view')->controller(PettyCashController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:petty_cash.edit')->name('store');
        Route::get('/{tin}', 'show')->whereNumber('tin')->name('show');
        Route::patch('/{tin}', 'update')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('update');
        Route::delete('/{tin}', 'destroy')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('destroy');
        Route::post('/{tin}/spend', 'spend')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('spend');
        Route::post('/{tin}/top-up', 'topUp')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('top-up');
        Route::post('/{tin}/count', 'count')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('count');
    });

    // Desks: hot desks booked by the day.
    Route::prefix('desks')->name('desks.')->middleware('can:desks.view')->controller(DeskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:desks.edit')->name('store');
        Route::post('/{desk}/book', 'book')->whereNumber('desk')->middleware('can:desks.book')->name('book');
        Route::post('/{desk}/toggle', 'toggle')->whereNumber('desk')->middleware('can:desks.edit')->name('toggle');
        Route::delete('/bookings/{booking}', 'cancel')->whereNumber('booking')->name('cancel');
    });

    // Lockers: banks of lockers and who has each one.
    Route::prefix('lockers')->name('lockers.')->middleware('can:lockers.view')->controller(LockerController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeBank')->middleware('can:lockers.edit')->name('banks.store');
        Route::get('/{bank}', 'show')->whereNumber('bank')->name('show');
        Route::delete('/{bank}', 'destroyBank')->whereNumber('bank')->middleware('can:lockers.edit')->name('banks.destroy');
        Route::post('/locker/{locker}/assign', 'assign')->whereNumber('locker')->middleware('can:lockers.edit')->name('assign');
        Route::post('/locker/{locker}/release', 'release')->whereNumber('locker')->middleware('can:lockers.edit')->name('release');
        Route::post('/locker/{locker}/repair', 'repair')->whereNumber('locker')->middleware('can:lockers.edit')->name('repair');
    });

    // First aid: treatments (health data, first aid permission only) and monthly kit checks.
    Route::prefix('first-aid')->name('first-aid.')->middleware('can:first_aid.view')->controller(FirstAidController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/treatments', 'storeTreatment')->middleware('can:first_aid.create')->name('treatments.store');
        Route::delete('/treatments/{treatment}', 'destroyTreatment')->whereNumber('treatment')->middleware('can:first_aid.edit')->name('treatments.destroy');
        Route::post('/kits', 'storeKit')->middleware('can:first_aid.edit')->name('kits.store');
        Route::post('/kits/{kit}/check', 'checkKit')->whereNumber('kit')->middleware('can:first_aid.edit')->name('kits.check');
        Route::delete('/kits/{kit}', 'destroyKit')->whereNumber('kit')->middleware('can:first_aid.edit')->name('kits.destroy');
    });

    // Hazardous substances (COSHH): hazards, storage, handling and reviews.
    Route::prefix('substances')->name('substances.')->middleware('can:substances.view')->controller(SubstanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:substances.create')->name('create');
        Route::post('/', 'store')->middleware('can:substances.create')->name('store');
        Route::prefix('{substance}')->whereNumber('substance')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:substances.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:substances.edit')->name('update');
            Route::post('/reviewed', 'reviewed')->middleware('can:substances.edit')->name('reviewed');
            Route::post('/archive', 'archive')->middleware('can:substances.edit')->name('archive');
            Route::delete('/', 'destroy')->middleware('can:substances.delete')->name('destroy');
        });
    });

    // Mailroom: deliveries for people, and who collected them. Anyone sees their own post.
    Route::get('/mailroom/mine', [MailroomController::class, 'mine'])->name('mailroom.mine');
    Route::prefix('mailroom')->name('mailroom.')->middleware('can:mailroom.view')->controller(MailroomController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:mailroom.create')->name('store');
        Route::post('/{parcel}/collect', 'collect')->whereNumber('parcel')->middleware('can:mailroom.edit')->name('collect');
        Route::delete('/{parcel}', 'destroy')->whereNumber('parcel')->middleware('can:mailroom.edit')->name('destroy');
    });

    // Mileage: business journeys claimed as expenses at the HMRC rates.
    Route::prefix('mileage')->name('mileage.')->middleware('can:expenses.view')->controller(MileageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:expenses.create')->name('store');
    });

    // Expenses: claims with receipts, decisions in the Approvals inbox, and monthly totals.
    Route::prefix('expenses')->name('expenses.')->middleware('can:expenses.view')->controller(ExpenseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:expenses.create')->name('store');
        Route::get('/totals', 'totals')->middleware('can:expenses.approve')->name('totals');
        Route::get('/totals/export', 'exportTotals')->middleware('can:expenses.approve')->name('totals.export');
        Route::get('/{claim}', 'show')->whereNumber('claim')->name('show');
        Route::post('/{claim}/cancel', 'cancel')->whereNumber('claim')->name('cancel');
        Route::post('/{claim}/decide', 'decide')->whereNumber('claim')->middleware('can:expenses.approve')->name('decide');
    });

    // Sickness absence: the last year of sick leave and Bradford scores.
    Route::prefix('sickness')->name('sickness.')->middleware('can:sickness.view')->controller(SicknessController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{person}', 'show')->whereNumber('person')->name('show');
    });

    // Timesheets: hours for each week, sent to the manager to approve.
    Route::prefix('timesheets')->name('timesheets.')->middleware('can:timesheets.view')->controller(TimesheetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/weeks/{week}', 'save')->where('week', '\d{4}-\d{2}-\d{2}')->middleware('can:timesheets.create')->name('save');
        Route::get('/{timesheet}', 'show')->whereNumber('timesheet')->name('show');
        Route::post('/{timesheet}/decision', 'decide')->whereNumber('timesheet')->name('decide');
    });

    // Overtime: claims, decisions in the Approvals inbox, and monthly totals.
    Route::prefix('overtime')->name('overtime.')->middleware('can:overtime.view')->controller(OvertimeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:overtime.create')->name('store');
        Route::get('/totals', 'totals')->middleware('can:overtime.approve')->name('totals');
        Route::get('/totals/export', 'exportTotals')->middleware('can:overtime.approve')->name('totals.export');
        Route::post('/{claim}/cancel', 'cancel')->whereNumber('claim')->name('cancel');
        Route::post('/{claim}/decide', 'decide')->whereNumber('claim')->middleware('can:overtime.approve')->name('decide');
    });

    // DSE: workstation self-assessments and their review.
    Route::prefix('dse')->name('dse.')->middleware('can:dse.view')->controller(DseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:dse.create')->name('store');
        Route::post('/{assessment}/review', 'review')->whereNumber('assessment')->middleware('can:dse.edit')->name('review');
    });

    // In/out board: where everyone is today.
    Route::prefix('in-out')->name('whereabouts.')->middleware('can:whereabouts.view')->controller(WhereaboutsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'clear')->name('clear');
    });

    // Toolbox talks: short safety talks and who heard them.
    Route::prefix('toolbox-talks')->name('toolbox-talks.')->middleware('can:toolbox_talks.view')->controller(ToolboxTalkController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->middleware('can:toolbox_talks.create')->name('create');
        Route::post('/', 'store')->middleware('can:toolbox_talks.create')->name('store');
        Route::get('/{talk}', 'show')->whereNumber('talk')->name('show');
        Route::delete('/{talk}', 'destroy')->whereNumber('talk')->name('destroy');
    });

    // Training requests: anyone asks, their manager decides, training administrators book.
    Route::prefix('training-requests')->name('training-requests.')->middleware('can:training_requests.view')->controller(TrainingRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:training_requests.create')->name('store');
        Route::prefix('/{trainingRequest}')->whereNumber('trainingRequest')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/decision', 'decide')->name('decide');
            Route::post('/booking', 'book')->middleware('can:training_requests.manage')->name('book');
            Route::post('/attended', 'complete')->middleware('can:training_requests.manage')->name('complete');
            Route::post('/cancel', 'cancel')->name('cancel');
        });
    });

    // Training: courses, who completed them and which certificates run out.
    Route::prefix('training')->name('training.')->middleware('can:training.view')->controller(TrainingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/courses', 'storeCourse')->middleware('can:training.edit')->name('courses.store');
        Route::put('/courses/{course}', 'updateCourse')->whereNumber('course')->middleware('can:training.edit')->name('courses.update');
        Route::delete('/courses/{course}', 'destroyCourse')->whereNumber('course')->middleware('can:training.delete')->name('courses.destroy');
        Route::post('/records', 'storeRecord')->middleware('can:training.create')->name('records.store');
        Route::delete('/records/{record}', 'destroyRecord')->whereNumber('record')->middleware('can:training.delete')->name('records.destroy');
    });

    // Calendar: due tickets, expected visitors and your shifts, a month at a time.
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar/feed', [CalendarFeedController::class, 'reset'])->name('calendar.feed.reset');
    Route::delete('/calendar/feed', [CalendarFeedController::class, 'destroy'])->name('calendar.feed.destroy');

    // The bell: reminders sent to you.
    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/read', 'readAll')->name('read-all');
        Route::get('/{notification}', 'open')->whereUuid('notification')->name('open');
    });

    // Visitor log: expected visitors, who is on site, signing in and out.
    Route::prefix('visitors')->name('visitors.')->middleware('can:visitors.view')->group(function () {
        Route::get('/', [VisitorController::class, 'index'])->name('index');
        Route::post('/', [VisitorController::class, 'store'])->middleware('can:visitors.create')->name('store');
        Route::get('/export', [VisitorController::class, 'export'])->name('export');
        Route::prefix('{visitor}')->whereNumber('visitor')->group(function () {
            Route::get('/edit', [VisitorController::class, 'edit'])->middleware('can:visitors.edit')->name('edit');
            Route::put('/', [VisitorController::class, 'update'])->middleware('can:visitors.edit')->name('update');
            Route::post('/sign-in', [VisitorController::class, 'signIn'])->middleware('can:visitors.edit')->name('sign-in');
            Route::post('/sign-out', [VisitorController::class, 'signOut'])->middleware('can:visitors.edit')->name('sign-out');
            Route::delete('/', [VisitorController::class, 'destroy'])->middleware('can:visitors.delete')->name('destroy');
        });
    });

    // Tags page: tags, departments and people, for those allowed to manage them.
    Route::prefix('tags')->group(function () {
        Route::get('/departments/create', [DepartmentController::class, 'create'])->middleware('can:departments.create')->name('departments.create');
        Route::post('/departments', [DepartmentController::class, 'store'])->middleware('can:departments.create')->name('departments.store');
        Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->middleware('can:departments.edit')->name('departments.edit');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->middleware('can:departments.edit')->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->middleware('can:departments.delete')->name('departments.destroy');

        Route::get('/people/create', [PersonController::class, 'create'])->middleware('can:people.create')->name('people.create');
        Route::post('/people', [PersonController::class, 'store'])->middleware('can:people.create')->name('people.store');
        Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->middleware('can:people.edit')->name('people.edit');
        Route::put('/people/{person}', [PersonController::class, 'update'])->middleware('can:people.edit')->name('people.update');

        Route::get('/', [TagController::class, 'index'])->middleware('can:tags-page')->name('tags.index');
        Route::get('/create', [TagController::class, 'create'])->middleware('can:tags.create')->name('tags.create');
        Route::post('/', [TagController::class, 'store'])->middleware('can:tags.create')->name('tags.store');
        Route::get('/{tag}/edit', [TagController::class, 'edit'])->whereNumber('tag')->middleware('can:tags.edit')->name('tags.edit');
        Route::put('/{tag}', [TagController::class, 'update'])->whereNumber('tag')->middleware('can:tags.edit')->name('tags.update');
        Route::delete('/{tag}', [TagController::class, 'destroy'])->whereNumber('tag')->middleware('can:tags.delete')->name('tags.destroy');
    });

    // Dashboards: shared ones for everyone, plus each person's own.
    Route::prefix('dashboard')->name('dashboards.')->middleware('can:dashboards.view')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');
        Route::get('/create', [DashboardController::class, 'create'])->middleware('can:dashboards.create')->name('create');
        Route::post('/', [DashboardController::class, 'store'])->middleware('can:dashboards.create')->name('store');

        Route::prefix('{dashboard}')->whereNumber('dashboard')->scopeBindings()->group(function () {
            Route::get('/', [DashboardController::class, 'show'])->name('show');
            Route::get('/edit', [DashboardController::class, 'edit'])->name('edit');
            Route::put('/', [DashboardController::class, 'update'])->name('update');
            Route::delete('/', [DashboardController::class, 'destroy'])->name('destroy');
            Route::post('/copy', [DashboardCopyController::class, 'store'])->middleware('can:dashboards.create')->name('copy');
            Route::post('/default', [DefaultDashboardController::class, 'store'])->name('default');

            Route::post('/widgets', [DashboardWidgetController::class, 'store'])->name('widgets.store');
            Route::put('/widgets/order', [DashboardWidgetController::class, 'reorder'])->name('widgets.reorder');
            Route::patch('/widgets/{widget}', [DashboardWidgetController::class, 'update'])->whereNumber('widget')->name('widgets.update');
            Route::delete('/widgets/{widget}', [DashboardWidgetController::class, 'destroy'])->whereNumber('widget')->name('widgets.destroy');
        });
    });

    // Personal pages: /{username}/settings and /{username}/actions.
    Route::prefix('{user:username}')
        ->middleware(EnsureCurrentUser::class)
        ->scopeBindings()
        ->group(function () {
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');

            Route::get('/actions', [ActionController::class, 'index'])->middleware('can:actions-page')->name('actions.index');
            Route::get('/actions/create', [ActionController::class, 'create'])->middleware('can:actions.create')->name('actions.create');
            Route::post('/actions', [ActionController::class, 'store'])->middleware('can:actions.create')->name('actions.store');
            Route::get('/actions/{action}/edit', [ActionController::class, 'edit'])->middleware('can:actions.edit')->name('actions.edit');
            Route::put('/actions/{action}', [ActionController::class, 'update'])->middleware('can:actions.edit')->name('actions.update');
            Route::delete('/actions/{action}', [ActionController::class, 'destroy'])->middleware('can:actions.delete')->name('actions.destroy');
            Route::get('/actions/{action}/run', [ActionRunController::class, 'create'])->middleware('can:actions.run')->name('actions.custom.run.form');
            Route::post('/actions/{action}/run', [ActionRunController::class, 'store'])->middleware('can:actions.run')->name('actions.custom.run');
        });
});
