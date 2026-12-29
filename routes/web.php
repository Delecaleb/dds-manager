<?php

use App\Http\Controllers\AdAccountController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AgentKeyController;
use App\Http\Controllers\Admin\AgentLocationController;
use App\Http\Controllers\Admin\DeveloperApiController;
use App\Http\Controllers\Admin\SyncAlertController;
use App\Http\Controllers\AgingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositSlipController;
use App\Http\Controllers\DeveloperPortalController;
use App\Http\Controllers\FinancialController;
use App\Http\Controllers\FrontDeskController;
use App\Http\Controllers\FrontDeskOfficeController;
use App\Http\Controllers\FrontOfficeController;
use App\Http\Controllers\GoogleAdsController;
use App\Http\Controllers\HygieneRecallController;
use App\Http\Controllers\KpisController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MetaAdsController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\OpenDentalExplorerController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProviderPortalController;
use App\Http\Controllers\RcmController;
use App\Http\Controllers\SiteBuilderController;
use App\Http\Controllers\SmsReportController;
use App\Http\Controllers\SyncManagerController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\TxMinerController;
use App\Support\ModuleManager;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route(auth()->user()->homeRoute())
        : redirect()->route('home');
});

// Public pages. The landing page and legal pages are linked from the sign-in page and from the
// Google OAuth consent screen, so they must stay reachable without authentication.
Route::get('home', fn () => view('public.home', ['categories' => ModuleManager::getCategories()]))->name('home');
Route::view('privacy', 'legal.privacy')->name('privacy');
Route::view('terms', 'legal.terms')->name('terms');

/*
 * Public web tracking. Called by visitors' browsers on tracked third-party sites, so these
 * two routes are deliberately outside auth: the site key in the payload says which site is
 * reporting. Rate limited because the endpoint is open to anyone who views a page's source.
 */
Route::prefix('t')->name('tracking.')->group(function () {
    Route::get('dds.js', [TrackingController::class, 'script'])->name('script');
    Route::post('collect', [TrackingController::class, 'collect'])
        ->middleware('throttle:tracking')->name('collect');
    Route::options('collect', [TrackingController::class, 'options']);
});

Route::middleware('auth')->group(function () {
    // Shared user profile & location switching
    Route::post('offices/switch', [OfficeController::class, 'switch'])->name('offices.switch');
    Route::post('clinics/switch', [OfficeController::class, 'switchClinic'])->name('clinics.switch');
    Route::post('locations/select', [OfficeController::class, 'selectLocations'])->name('locations.select');
    Route::get('offices/{office}/sync-report', [OfficeController::class, 'syncReport'])->name('offices.sync-report');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // System Configuration
    Route::post('configuration/basic/save', [ConfigurationController::class, 'saveBasicSetting'])->name('configuration.basic.save');
    Route::get('configuration/providers/data', [ConfigurationController::class, 'getProvidersData'])->name('configuration.providers.data');
    Route::post('configuration/providers/toggle-visibility', [ConfigurationController::class, 'toggleProviderVisibility'])->name('configuration.providers.toggle-visibility');
    Route::post('configuration/providers/set-specialty', [ConfigurationController::class, 'setProviderSpecialty'])->name('configuration.providers.set-specialty');
    Route::post('configuration/providers/clear-settings', [ConfigurationController::class, 'clearProviderSettings'])->name('configuration.providers.clear-settings');
    Route::post('configuration/providers/apply-defaults', [ConfigurationController::class, 'applyDefaultProviderSettings'])->name('configuration.providers.apply-defaults');
    Route::get('configuration/goals/data', [ConfigurationController::class, 'getGoalsData'])->name('configuration.goals.data');
    Route::post('configuration/goals/save-office', [ConfigurationController::class, 'saveOfficeGoal'])->name('configuration.goals.save-office');
    Route::post('configuration/goals/save-specialty', [ConfigurationController::class, 'saveSpecialtyGoal'])->name('configuration.goals.save-specialty');
    Route::post('configuration/goals/save-provider', [ConfigurationController::class, 'saveProviderGoal'])->name('configuration.goals.save-provider');
    Route::post('configuration/kpis/save', [ConfigurationController::class, 'saveKpiConfig'])->name('configuration.kpis.save');
    Route::post('configuration/kpis/custom/save', [ConfigurationController::class, 'saveCustomKpi'])->name('configuration.kpis.custom.save');
    Route::post('configuration/kpis/custom/delete', [ConfigurationController::class, 'deleteCustomKpi'])->name('configuration.kpis.custom.delete');
    Route::post('configuration/kpis/import-csv', [ConfigurationController::class, 'importKpiCsv'])->name('configuration.kpis.import-csv');
    Route::post('configuration/eod/save', [ConfigurationController::class, 'saveEodConfig'])->name('configuration.eod.save');
    Route::get('configuration', [ConfigurationController::class, 'index'])->name('configuration.index');
    Route::get('configuration/{tab}/{subtab?}/{action?}/{subaction?}', [ConfigurationController::class, 'index'])->name('configuration.tab');

    // Super Admin: User and Access Privilege Management
    Route::middleware('super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::patch('users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('users/{user}/invitation', [AdminUserController::class, 'resendInvite'])->name('users.resend-invite');
        Route::post('users/{user}/password-reset', [AdminUserController::class, 'sendPasswordReset'])->name('users.password-reset');
        Route::resource('users', AdminUserController::class);

        // Sync failure alert recipients (edited on the Sync Manager page).
        Route::put('sync-alerts', [SyncAlertController::class, 'update'])->name('sync-alerts.update');
        Route::post('sync-alerts/test', [SyncAlertController::class, 'test'])->middleware('throttle:5,1')->name('sync-alerts.test');

        // Oversight of every Developer API key. Developers create keys in the Developer Portal.
        Route::prefix('developers')->name('developers.')->controller(DeveloperApiController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('keys/{apiKey}', 'show')->name('keys.show');
            Route::delete('keys/{apiKey}', 'destroy')->name('keys.destroy');
        });

        // Front Desk Agent keys: the phone agent's own API credentials (separate from the Developer API).
        Route::prefix('agent-keys')->name('agent-keys.')->controller(AgentKeyController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('{agentKey}', 'show')->name('show');
            Route::patch('{agentKey}', 'update')->name('update');
            Route::post('{agentKey}/regenerate', 'regenerate')->name('regenerate');
            Route::delete('{agentKey}', 'destroy')->name('destroy');
        });

        // Phone agent locations: dialed number → clinic, agent name and Twilio account.
        Route::prefix('agent-locations')->name('agent-locations.')->controller(AgentLocationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::patch('{agentLocation}', 'update')->name('update');
            Route::delete('{agentLocation}', 'destroy')->name('destroy');
        });
    });

    // Developer Portal — a developer's own read-only API keys. Showing a key again and
    // regenerating it need the password every time; both are throttled against guessing.
    Route::middleware('module:developer-portal')->prefix('developer')->name('developer.')->controller(DeveloperPortalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('docs', 'docs')->name('docs');
        Route::post('keys', 'store')->name('keys.store');
        Route::get('keys/{apiKey}', 'show')->name('keys.show');
        Route::delete('keys/{apiKey}', 'destroy')->name('keys.destroy');
        Route::middleware('throttle:6,1')->group(function () {
            Route::post('keys/{apiKey}/reveal', 'reveal')->name('keys.reveal');
            Route::post('keys/{apiKey}/regenerate', 'regenerate')->name('keys.regenerate');
        });
        Route::patch('keys/{apiKey}/permissions', 'updatePermissions')->name('keys.updatePermissions');
    });

    // Dashboard Module
    Route::middleware('module:dashboard')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
        Route::get('/dashboard/location-stats', [DashboardController::class, 'locationStats'])->name('dashboard.location-stats');
        Route::get('/dashboard/financials-per-location', [DashboardController::class, 'financialsPerLocationData'])->name('dashboard.financials-per-location');
        Route::get('/dashboard/patient-visits-per-location', [DashboardController::class, 'patientVisitsPerLocationData'])->name('dashboard.patient-visits-per-location');
        Route::get('/dashboard/providers', [DashboardController::class, 'providerPerformance'])->name('dashboard.providers');
        Route::get('/dashboard/providers/{id}', [DashboardController::class, 'providerDetails'])->name('dashboard.provider-details');
    });

    // Offices / Locations Management Module
    Route::middleware('module:offices')->group(function () {
        Route::resource('offices', OfficeController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('offices/{office}/sync', [OfficeController::class, 'syncNow'])->name('offices.sync');
        Route::post('offices/{office}/sync-module', [OfficeController::class, 'syncModule'])->name('offices.sync-module');
        Route::post('offices/{office}/reset-sync-checkpoint', [OfficeController::class, 'resetSyncCheckpoint'])->name('offices.reset-sync-checkpoint');
    });

    // Patients Module
    Route::middleware('module:patients')->group(function () {
        Route::get('patients', [PatientController::class, 'index'])->name('patients.index');
        Route::get('patients/data', [PatientController::class, 'data'])->name('patients.data');
        Route::get('patients/export-data', [PatientController::class, 'exportData'])->name('patients.export-data');
        Route::get('patients/export-download', [PatientController::class, 'exportDownload'])->name('patients.export-download');
        Route::get('patients/code-export-data', [PatientController::class, 'codeExportData'])->name('patients.code-export-data');
        Route::get('patients/code-export-download', [PatientController::class, 'codeExportDownload'])->name('patients.code-export-download');
        Route::get('patients/{id}', [PatientController::class, 'show'])->name('patients.show');
        Route::get('patients/{id}/treatment-plans', [PatientController::class, 'showTreatment']);
        Route::get('patients/{id}/ar', [PatientController::class, 'showArLive']);
        Route::get('patients/{id}/family', [PatientController::class, 'showFamily']);
        Route::get('patients/{id}/employer', [PatientController::class, 'showEmployer']);
    });

    // Aging Module
    Route::middleware('module:aging')->group(function () {
        Route::get('aging', [AgingController::class, 'index'])->name('aging.index');
        Route::get('aging/data', [AgingController::class, 'data'])->name('aging.data');
    });

    // KPIs Module
    Route::middleware('module:kpis')->group(function () {
        Route::get('kpis', [KpisController::class, 'index'])->name('kpis.index');
        Route::get('kpis/detail', [KpisController::class, 'detail'])->name('kpis.detail');
        Route::get('kpis/hygiene', [KpisController::class, 'hygiene'])->name('kpis.hygiene');
        Route::get('kpis/hygiene-providers', [KpisController::class, 'hygieneProviders'])->name('kpis.hygiene-providers');
        Route::get('kpis/doctor', [KpisController::class, 'doctor'])->name('kpis.doctor');
        Route::get('kpis/doctor-providers', [KpisController::class, 'doctorProviders'])->name('kpis.doctor-providers');
        Route::get('kpis/office', [KpisController::class, 'office'])->name('kpis.office');
        Route::get('kpis/endo', [KpisController::class, 'endo'])->name('kpis.endo');
        Route::get('kpis/endo-providers', [KpisController::class, 'endoProviders'])->name('kpis.endo-providers');
        Route::get('kpis/perio', [KpisController::class, 'perio'])->name('kpis.perio');
        Route::get('kpis/perio-providers', [KpisController::class, 'perioProviders'])->name('kpis.perio-providers');
        Route::get('kpis/ortho', [KpisController::class, 'ortho'])->name('kpis.ortho');
        Route::get('kpis/ortho-providers', [KpisController::class, 'orthoProviders'])->name('kpis.ortho-providers');
        Route::get('kpis/os', [KpisController::class, 'os'])->name('kpis.os');
        Route::get('kpis/os-providers', [KpisController::class, 'osProviders'])->name('kpis.os-providers');
        Route::get('kpis/pedo', [KpisController::class, 'pedo'])->name('kpis.pedo');
        Route::get('kpis/pedo-providers', [KpisController::class, 'pedoProviders'])->name('kpis.pedo-providers');
    });

    // Marketing Module — "Growth Engine". Runs as its own app: own shell, own nav.
    Route::middleware('module:marketing')->prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', [MarketingController::class, 'index'])->name('index');
        Route::get('overview', [MarketingController::class, 'overview'])->name('overview');
        Route::get('funnel', [MarketingController::class, 'funnel'])->name('funnel');
        Route::get('websites', [MarketingController::class, 'websites'])->name('websites');
        Route::get('journeys', [MarketingController::class, 'journeys'])->name('journeys');
        Route::get('channels', [MarketingController::class, 'channels'])->name('channels');
        Route::get('campaigns', [MarketingController::class, 'campaigns'])->name('campaigns');
        Route::get('leads', [MarketingController::class, 'leads'])->name('leads');
        Route::get('alerts', [MarketingController::class, 'alerts'])->name('alerts');
        Route::get('sms-report', [SmsReportController::class, 'index'])->name('sms-report');
        Route::get('sms-report/sent', [SmsReportController::class, 'sent'])->name('sms-report.sent');
        Route::get('sms-report/received', [SmsReportController::class, 'received'])->name('sms-report.received');
        Route::get('tracking', [MarketingController::class, 'tracking'])->name('tracking');
        Route::post('sites', [MarketingController::class, 'storeSite'])->name('sites.store');
        Route::patch('sites/{site}', [MarketingController::class, 'updateSite'])->name('sites.update');
        Route::patch('sites/{site}/toggle', [MarketingController::class, 'toggleSite'])->name('sites.toggle');
        Route::delete('sites/{site}', [MarketingController::class, 'destroySite'])->name('sites.destroy');
        Route::get('integrations', [MarketingController::class, 'integrations'])->name('integrations');

        // Google Ads connection. The callback URL is registered on the Google OAuth client.
        Route::prefix('integrations/google-ads')->name('google-ads.')->controller(GoogleAdsController::class)->group(function () {
            Route::get('connect', 'connect')->name('connect');
            Route::get('callback', 'callback')->name('callback');
            Route::delete('{connection}', 'disconnect')->name('disconnect');
        });

        // Meta Ads connection: a Business Manager system user token, pasted once.
        Route::prefix('integrations/meta-ads')->name('meta-ads.')->controller(MetaAdsController::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::delete('{connection}', 'disconnect')->name('disconnect');
        });

        // Ad accounts of every platform: which locations each serves, and per-campaign credit.
        Route::controller(AdAccountController::class)->group(function () {
            Route::patch('integrations/ad-accounts/{account}', 'update')->name('ad-accounts.update');
            Route::get('integrations/ad-accounts/{account}/campaigns', 'campaigns')->name('ad-accounts.campaigns');
            Route::patch('integrations/ad-campaigns/{campaign}', 'updateCampaign')->name('ad-campaigns.update');
        });

        // AI Front Desk umbrella — call answering, booking and intake.
        // AI Website Builder umbrella — brief in, generated static site out.
        Route::prefix('site-builder')->name('site-builder.')->controller(SiteBuilderController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{build}', 'show')->name('show');
            Route::get('{build}/edit', 'edit')->name('edit');
            Route::put('{build}', 'update')->name('update');
            Route::delete('{build}', 'destroy')->name('destroy');
            Route::post('{build}/generate', 'generate')->name('generate');

            Route::scopeBindings()->prefix('{build}/versions/{version}')->group(function () {
                Route::get('status', 'status')->name('status');
                Route::get('download', 'download')->name('download');
                Route::post('pages/regenerate', 'regeneratePage')->name('regenerate-page');
                Route::get('preview/{file?}', 'preview')->where('file', '.*')->name('preview');
            });
        });

        // Organization level (every office) and office level ({location} = ClinicRegistry key).
        Route::prefix('front-desk')->name('front-desk.')->group(function () {
            Route::get('/', [FrontDeskController::class, 'index'])->name('index');
            Route::get('analytics', [FrontDeskController::class, 'analytics'])->name('analytics');
            Route::get('offices', [FrontDeskController::class, 'offices'])->name('offices');

            Route::prefix('offices/{location}')->name('office.')->where(['location' => '[0-9]+(:[0-9]+)?'])
                ->controller(FrontDeskOfficeController::class)->group(function () {
                    Route::get('/', 'home')->name('home');
                    Route::get('calls', 'calls')->name('calls');
                    Route::get('messages', 'messages')->name('messages');
                    Route::get('schedule', 'schedule')->name('schedule');
                    Route::get('analytics', 'analytics')->name('analytics');
                    Route::get('workflows', 'workflows')->name('workflows');
                    Route::get('online-bookings', 'bookings')->name('bookings');
                    Route::get('settings/{section?}', 'settings')->name('settings');
                });
        });
    });

    // Provider Portal Module
    Route::middleware('module:provider-portal')->group(function () {
        Route::get('provider-portal', [ProviderPortalController::class, 'index'])->name('provider-portal.index');
        Route::get('provider-portal/providers', [ProviderPortalController::class, 'providers'])->name('provider-portal.providers');
        Route::get('provider-portal/chart', [ProviderPortalController::class, 'chart'])->name('provider-portal.chart');
        Route::get('provider-portal/table', [ProviderPortalController::class, 'table'])->name('provider-portal.table');
    });

    // Financials Module
    Route::middleware('module:financials')->group(function () {
        Route::get('financials', [FinancialController::class, 'index'])->name('financials.index');
        Route::get('financials/data', [FinancialController::class, 'data'])->name('financials.data');
        Route::get('financials/revenue', [FinancialController::class, 'revenue'])->name('financials.revenue');
        Route::get('financials/breakdown', [FinancialController::class, 'breakdown'])->name('financials.breakdown');
        Route::get('financials/score-cards', [FinancialController::class, 'scoreCards'])->name('financials.score-cards');
    });

    // Calendar Module
    Route::middleware('module:calendar')->group(function () {
        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
        Route::get('calendar/data', [CalendarController::class, 'getData'])->name('calendar.data');
        Route::get('calendar/stats', [CalendarController::class, 'stats'])->name('calendar.stats');
        Route::get('calendar/resources', [CalendarController::class, 'getResources'])->name('calendar.resources');
        Route::get('calendar/appointments-details-data', [CalendarController::class, 'appointmentsDetailsData'])->name('calendar.appointments-details-data');
        Route::get('calendar/appointment-capacity-data', [CalendarController::class, 'appointmentCapacityData'])->name('calendar.appointment-capacity-data');
        Route::get('calendar/capacity-breakdown', [CalendarController::class, 'capacityBreakdown'])->name('calendar.capacity-breakdown');
        Route::get('calendar/scheduled-production-breakdown', [CalendarController::class, 'scheduledProductionBreakdown'])->name('calendar.scheduled-production-breakdown');
        Route::get('calendar/monthly-summary', [CalendarController::class, 'monthlySummary'])->name('calendar.monthly-summary');
    });

    // Deposit Slip Module
    Route::middleware('module:deposits')->group(function () {
        Route::get('deposits', [DepositSlipController::class, 'index'])->name('deposits.index');
        Route::get('deposits/data', [DepositSlipController::class, 'data'])->name('deposits.data');
    });

    // EOD Module
    Route::middleware('module:eod')->group(function () {
        Route::get('eod', function () {
            return view('eod.index');
        })->name('eod.index');
    });

    // Morning Huddle Module
    Route::middleware('module:huddle')->group(function () {
        Route::get('huddle', function () {
            return view('huddle.index');
        })->name('huddle.index');
    });

    // Operations Module
    Route::middleware('module:operations')->group(function () {
        Route::get('operations', [OperationsController::class, 'index'])->name('operations.index');
        Route::get('operations/offices/drilldown', [OperationsController::class, 'drilldown'])->name('operations.drilldown');
        Route::get('operations/data/{tab}/{subtab?}', [OperationsController::class, 'data'])->name('operations.data');
        Route::get('operations/{tab}/{subtab?}', [OperationsController::class, 'index'])->name('operations.tab');
    });

    // Snapshot Module
    Route::middleware('module:snapshot')->group(function () {
        Route::get('snapshot', function () {
            return view('snapshot.index');
        })->name('snapshot.index');
    });

    // Front Office Module
    Route::middleware('module:front-office')->group(function () {
        Route::get('front-office', [FrontOfficeController::class, 'index'])->name('front-office.index');
        Route::get('front-office/stats', [FrontOfficeController::class, 'stats'])->name('front-office.stats');
        Route::get('front-office/broken-appointments', [FrontOfficeController::class, 'brokenAppointments'])->name('front-office.broken-appointments');
        Route::get('front-office/hygiene-recall-due', [FrontOfficeController::class, 'hygieneRecallDue'])->name('front-office.hygiene-recall-due');
        Route::get('front-office/unscheduled-treatment', [FrontOfficeController::class, 'unscheduledTreatment'])->name('front-office.unscheduled-treatment');
        Route::get('front-office/hygiene-reappoint', [FrontOfficeController::class, 'hygieneReappoint'])->name('front-office.hygiene-reappoint');
        Route::get('front-office/tasks', [FrontOfficeController::class, 'tasks'])->name('front-office.tasks');
        Route::get('front-office/tasks-data', [FrontOfficeController::class, 'tasksData'])->name('front-office.tasks-data');
        Route::get('front-office/tasks-stats', [FrontOfficeController::class, 'tasksStats'])->name('front-office.tasks-stats');
        Route::get('front-office/collections', [FrontOfficeController::class, 'collections'])->name('front-office.collections');
        Route::get('front-office/collections-data', [FrontOfficeController::class, 'collectionsData'])->name('front-office.collections-data');
        Route::get('front-office/collections-stats', [FrontOfficeController::class, 'collectionsStats'])->name('front-office.collections-stats');
        Route::get('front-office/kpis', [FrontOfficeController::class, 'kpis'])->name('front-office.kpis');
        Route::get('front-office/kpi-data', [FrontOfficeController::class, 'kpiData'])->name('front-office.kpi-data');
        Route::get('front-office/performance', [FrontOfficeController::class, 'performance'])->name('front-office.performance');
        Route::get('front-office/performance-stats', [FrontOfficeController::class, 'performanceStats'])->name('front-office.performance-stats');
        Route::get('front-office/performance-reminders-data', [FrontOfficeController::class, 'performanceRemindersData'])->name('front-office.performance-reminders-data');
        Route::get('front-office/performance-non-reminders-data', [FrontOfficeController::class, 'performanceNonRemindersData'])->name('front-office.performance-non-reminders-data');
        Route::get('front-office/performance-totals-data', [FrontOfficeController::class, 'performanceTotalsData'])->name('front-office.performance-totals-data');
    });

    // RCM Module
    Route::middleware('module:rcm')->group(function () {
        Route::get('rcm', [RcmController::class, 'index'])->name('rcm.index');
        Route::get('rcm/data', [RcmController::class, 'data'])->name('rcm.data');
        Route::get('rcm/export', [RcmController::class, 'export'])->name('rcm.export');
    });

    // Provisioner Module
    Route::middleware('module:provisioner')->group(function () {
        Route::get('provisioner', function () {
            return view('provisioner.index');
        })->name('provisioner.index');
    });

    // Tx Miner Module
    Route::middleware('module:tx-miner')->group(function () {
        Route::get('tx-miner', [TxMinerController::class, 'index'])->name('tx-miner.index');
        Route::get('tx-miner/data', [TxMinerController::class, 'data'])->name('tx-miner.data');
        Route::get('tx-miner/data-provider', [TxMinerController::class, 'dataProvider'])->name('tx-miner.data-provider');
        Route::get('tx-miner/data-location', [TxMinerController::class, 'dataLocation'])->name('tx-miner.data-location');
        Route::get('tx-miner/drilldown', [TxMinerController::class, 'drilldown'])->name('tx-miner.drilldown');
        Route::get('tx-miner/export', [TxMinerController::class, 'exportCsv'])->name('tx-miner.export');
    });

    // Hygiene Recall Module
    Route::middleware('module:hygiene-recall')->group(function () {
        Route::get('hygiene-recall', [HygieneRecallController::class, 'index'])->name('hygiene-recall.index');
        Route::get('hygiene-recall/data', [HygieneRecallController::class, 'data'])->name('hygiene-recall.data');
        Route::get('hygiene-recall/drilldown', [HygieneRecallController::class, 'drilldown'])->name('hygiene-recall.drilldown');
        Route::get('hygiene-recall/export', [HygieneRecallController::class, 'exportCsv'])->name('hygiene-recall.export');
    });

    // Open Dental Explorer Module
    Route::middleware('module:od-explorer')->group(function () {
        Route::get('open-dental-explorer', [OpenDentalExplorerController::class, 'index'])->name('od-explorer.index');
        Route::get('open-dental-explorer/tables', [OpenDentalExplorerController::class, 'tables'])->name('od-explorer.tables');
        Route::get('open-dental-explorer/columns', [OpenDentalExplorerController::class, 'columns'])->name('od-explorer.columns');
        Route::post('open-dental-explorer/query', [OpenDentalExplorerController::class, 'query'])->name('od-explorer.query');
        Route::post('open-dental-explorer/sync-to-local', [OpenDentalExplorerController::class, 'syncToLocal'])->name('od-explorer.sync');
        Route::get('open-dental-explorer/sync-checkpoints', [OpenDentalExplorerController::class, 'syncCheckpoints'])->name('od-explorer.checkpoints');
        Route::post('open-dental-explorer/reset-sync-checkpoint', [OpenDentalExplorerController::class, 'resetSyncCheckpoint'])->name('od-explorer.reset-sync-checkpoint');
        Route::get('open-dental-explorer/sync-requests', [OpenDentalExplorerController::class, 'getSyncRequests'])->name('od-explorer.sync-requests');
        Route::post('open-dental-explorer/trigger-date-sync', [OpenDentalExplorerController::class, 'triggerDateSync'])->name('od-explorer.trigger-date-sync');
        Route::post('open-dental-explorer/reconcile-diff', [OpenDentalExplorerController::class, 'reconcileDiff'])->name('od-explorer.reconcile-diff');
        Route::post('open-dental-explorer/prune-orphans', [OpenDentalExplorerController::class, 'pruneOrphans'])->name('od-explorer.prune-orphans');
        Route::post('open-dental-explorer/force-delete-orphans', [OpenDentalExplorerController::class, 'forceDeleteOrphans'])->name('od-explorer.force-delete-orphans');
        Route::post('open-dental-explorer/cancel-sync-request', [OpenDentalExplorerController::class, 'cancelSyncRequest'])->name('od-explorer.cancel-sync-request');
    });

    // Data Sync Manager Module
    Route::middleware('module:sync-manager')->group(function () {
        Route::get('sync-manager', [SyncManagerController::class, 'index'])->name('sync-manager.index');
        Route::get('sync-manager/requests', [SyncManagerController::class, 'requests'])->name('sync-manager.requests');
        Route::post('sync-manager/trigger', [SyncManagerController::class, 'triggerSync'])->name('sync-manager.trigger');
        Route::post('sync-manager/cancel', [SyncManagerController::class, 'cancelSync'])->name('sync-manager.cancel');
        Route::get('sync-manager/checkpoints', [SyncManagerController::class, 'checkpoints'])->name('sync-manager.checkpoints');
        Route::post('sync-manager/reset-checkpoint', [SyncManagerController::class, 'resetCheckpoint'])->name('sync-manager.reset-checkpoint');
        Route::get('sync-manager/health', [SyncManagerController::class, 'health'])->name('sync-manager.health');
        Route::post('sync-manager/health/requeue', [SyncManagerController::class, 'requeueMissing'])->name('sync-manager.health.requeue');
    });

});

require __DIR__.'/auth.php';
