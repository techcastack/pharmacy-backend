<?php

use App\Http\Controllers\Api as Api;
use App\Http\Controllers\Api\Spa\Admin as SpaAdmin;
use App\Http\Controllers\Api\Spa\AuthController as SpaAuthController;
use App\Http\Controllers\Api\Spa\Business as SpaBusiness;
use App\Http\Controllers\Api\Spa\PublicLandingController;
use Illuminate\Support\Facades\Route;

// Public Landing SPA Endpoints (Module 2)
Route::get('spa/site-config', [PublicLandingController::class, 'siteConfig']);

Route::prefix('spa/landing')->group(function () {
    Route::get('/home', [PublicLandingController::class, 'home']);
    Route::get('/blogs', [PublicLandingController::class, 'blogs']);
    Route::get('/blogs/{slug}', [PublicLandingController::class, 'blogShow']);
    Route::post('/blogs/{blog}/comments', [PublicLandingController::class, 'storeComment']);
    Route::post('/contact', [PublicLandingController::class, 'contact']);
    Route::get('/legal/{type}', [PublicLandingController::class, 'legal']);
});

Route::prefix('spa/auth')->group(function () {
    Route::get('/business-categories', [SpaAuthController::class, 'businessCategories']);
    Route::post('/login', [SpaAuthController::class, 'login']);
    Route::post('/register', [SpaAuthController::class, 'register']);
    Route::post('/otp-verify', [SpaAuthController::class, 'verifyOtp']);
    Route::post('/otp-resend', [SpaAuthController::class, 'resendOtp']);
    Route::post('/forgot-password', [SpaAuthController::class, 'forgotPassword']);
    Route::post('/verify-reset-code', [SpaAuthController::class, 'verifyResetCode']);
    Route::post('/reset-password', [SpaAuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [SpaAuthController::class, 'me']);
        Route::post('/logout', [SpaAuthController::class, 'logout']);
    });
});

Route::prefix('spa/admin')->middleware(['auth:sanctum', 'admin.api'])->group(function () {
    Route::get('/dashboard', [SpaAdmin\DashboardController::class, 'index']);

    // Staff Users
    Route::get('/users', [SpaAdmin\UserController::class, 'index']);
    Route::post('/users', [SpaAdmin\UserController::class, 'store']);
    Route::put('/users/{user}', [SpaAdmin\UserController::class, 'update']);
    Route::delete('/users/{user}', [SpaAdmin\UserController::class, 'destroy']);
    Route::post('/users/bulk-delete', [SpaAdmin\UserController::class, 'bulkDelete']);

    // Roles & Permissions
    Route::get('/roles', [SpaAdmin\RoleController::class, 'index']);
    Route::post('/roles', [SpaAdmin\RoleController::class, 'store']);
    Route::put('/roles/{role}', [SpaAdmin\RoleController::class, 'update']);
    Route::delete('/roles/{role}', [SpaAdmin\RoleController::class, 'destroy']);
    Route::post('/roles/assign', [SpaAdmin\RoleController::class, 'assignRole']);

    // Businesses
    Route::get('/businesses', [SpaAdmin\BusinessController::class, 'index']);
    Route::post('/businesses', [SpaAdmin\BusinessController::class, 'store']);
    Route::put('/businesses/{business}', [SpaAdmin\BusinessController::class, 'update']);
    Route::post('/businesses/{business}/upgrade-plan', [SpaAdmin\BusinessController::class, 'upgradePlan']);
    Route::delete('/businesses/{business}', [SpaAdmin\BusinessController::class, 'destroy']);
    Route::post('/businesses/bulk-delete', [SpaAdmin\BusinessController::class, 'bulkDelete']);

    // Business Categories
    Route::get('/business-categories', [SpaAdmin\BusinessCategoryController::class, 'index']);
    Route::post('/business-categories', [SpaAdmin\BusinessCategoryController::class, 'store']);
    Route::put('/business-categories/{businessCategory}', [SpaAdmin\BusinessCategoryController::class, 'update']);
    Route::patch('/business-categories/{businessCategory}/status', [SpaAdmin\BusinessCategoryController::class, 'toggleStatus']);
    Route::delete('/business-categories/{businessCategory}', [SpaAdmin\BusinessCategoryController::class, 'destroy']);

    // Subscription Plans
    Route::get('/plans', [SpaAdmin\PlanController::class, 'index']);
    Route::post('/plans', [SpaAdmin\PlanController::class, 'store']);
    Route::put('/plans/{plan}', [SpaAdmin\PlanController::class, 'update']);
    Route::patch('/plans/{plan}/status', [SpaAdmin\PlanController::class, 'toggleStatus']);
    Route::delete('/plans/{plan}', [SpaAdmin\PlanController::class, 'destroy']);

    // Subscriptions & Manual Payments
    Route::get('/subscriptions', [SpaAdmin\SubscriptionController::class, 'index']);
    Route::post('/subscriptions/{subscribe}/approve', [SpaAdmin\SubscriptionController::class, 'approve']);
    Route::post('/subscriptions/{subscribe}/reject', [SpaAdmin\SubscriptionController::class, 'reject']);

    // Currencies, Gateways, Settings, Profile, Notifications
    Route::get('/currencies', [SpaAdmin\SettingsController::class, 'currencies']);
    Route::post('/currencies', [SpaAdmin\SettingsController::class, 'storeCurrency']);
    Route::put('/currencies/{currency}', [SpaAdmin\SettingsController::class, 'updateCurrency']);
    Route::patch('/currencies/{currency}/default', [SpaAdmin\SettingsController::class, 'setDefaultCurrency']);
    Route::delete('/currencies/{currency}', [SpaAdmin\SettingsController::class, 'destroyCurrency']);

    Route::get('/gateways', [SpaAdmin\SettingsController::class, 'gateways']);
    Route::put('/gateways/{gateway}', [SpaAdmin\SettingsController::class, 'updateGateway']);

    Route::get('/settings', [SpaAdmin\SettingsController::class, 'generalSettings']);
    Route::put('/settings', [SpaAdmin\SettingsController::class, 'updateGeneralSettings']);
    Route::put('/profile', [SpaAdmin\SettingsController::class, 'updateProfile']);

    Route::get('/notifications', [SpaAdmin\SettingsController::class, 'notifications']);
    Route::post('/notifications/read-all', [SpaAdmin\SettingsController::class, 'readAllNotifications']);

    // Landing & CMS (Module 2)
    Route::prefix('cms')->group(function () {
        Route::get('/features', [SpaAdmin\CmsController::class, 'features']);
        Route::post('/features', [SpaAdmin\CmsController::class, 'storeFeature']);
        Route::put('/features/{feature}', [SpaAdmin\CmsController::class, 'updateFeature']);
        Route::patch('/features/{feature}/status', [SpaAdmin\CmsController::class, 'toggleFeatureStatus']);
        Route::delete('/features/{feature}', [SpaAdmin\CmsController::class, 'destroyFeature']);

        Route::get('/blogs', [SpaAdmin\CmsController::class, 'blogs']);
        Route::post('/blogs', [SpaAdmin\CmsController::class, 'storeBlog']);
        Route::put('/blogs/{blog}', [SpaAdmin\CmsController::class, 'updateBlog']);
        Route::patch('/blogs/{blog}/status', [SpaAdmin\CmsController::class, 'toggleBlogStatus']);
        Route::delete('/blogs/{blog}', [SpaAdmin\CmsController::class, 'destroyBlog']);
        Route::get('/blogs/{blog}/comments', [SpaAdmin\CmsController::class, 'blogComments']);
        Route::patch('/comments/{comment}/status', [SpaAdmin\CmsController::class, 'toggleCommentStatus']);
        Route::delete('/comments/{comment}', [SpaAdmin\CmsController::class, 'destroyComment']);

        Route::get('/testimonials', [SpaAdmin\CmsController::class, 'testimonials']);
        Route::post('/testimonials', [SpaAdmin\CmsController::class, 'storeTestimonial']);
        Route::put('/testimonials/{testimonial}', [SpaAdmin\CmsController::class, 'updateTestimonial']);
        Route::delete('/testimonials/{testimonial}', [SpaAdmin\CmsController::class, 'destroyTestimonial']);

        Route::get('/interfaces', [SpaAdmin\CmsController::class, 'interfaces']);
        Route::post('/interfaces', [SpaAdmin\CmsController::class, 'storeInterface']);
        Route::patch('/interfaces/{interface}/status', [SpaAdmin\CmsController::class, 'toggleInterfaceStatus']);
        Route::delete('/interfaces/{interface}', [SpaAdmin\CmsController::class, 'destroyInterface']);

        Route::get('/messages', [SpaAdmin\CmsController::class, 'messages']);
        Route::delete('/messages/{message}', [SpaAdmin\CmsController::class, 'destroyMessage']);

        Route::get('/legal', [SpaAdmin\CmsController::class, 'legalPages']);
        Route::put('/legal', [SpaAdmin\CmsController::class, 'updateLegalPage']);

        Route::get('/website-settings', [SpaAdmin\CmsController::class, 'websiteSettings']);
        Route::put('/website-settings', [SpaAdmin\CmsController::class, 'updateWebsiteSettings']);

        Route::get('/banners', [SpaAdmin\CmsController::class, 'banners']);
        Route::post('/banners', [SpaAdmin\CmsController::class, 'storeBanner']);
        Route::put('/banners/{banner}', [SpaAdmin\CmsController::class, 'updateBanner']);
        Route::patch('/banners/{banner}/status', [SpaAdmin\CmsController::class, 'toggleBannerStatus']);
        Route::delete('/banners/{banner}', [SpaAdmin\CmsController::class, 'destroyBanner']);
    });
});

// Business / Pharmacy Store SPA Endpoints (Module 3)
Route::prefix('spa/business')->middleware(['auth:sanctum', 'business.api'])->group(function () {
    Route::get('/dashboard', [SpaBusiness\DashboardController::class, 'index']);

    // Catalog & Inventory
    Route::get('/catalog/meta', [SpaBusiness\CatalogController::class, 'meta']);
    Route::get('/products', [SpaBusiness\CatalogController::class, 'products']);
    Route::post('/products', [SpaBusiness\CatalogController::class, 'storeProduct']);
    Route::put('/products/{product}', [SpaBusiness\CatalogController::class, 'updateProduct']);
    Route::post('/products/{product}/stock', [SpaBusiness\CatalogController::class, 'addStock']);
    Route::get('/products/{product}/substitutes', [SpaBusiness\CatalogController::class, 'substitutes']);
    Route::delete('/products/{product}', [SpaBusiness\CatalogController::class, 'destroyProduct']);
    Route::get('/stocks', [SpaBusiness\CatalogController::class, 'stocks']);

    Route::get('/attributes/{type}', [SpaBusiness\CatalogController::class, 'listAttributes']);
    Route::post('/attributes/{type}', [SpaBusiness\CatalogController::class, 'storeAttribute']);
    Route::put('/attributes/{type}/{id}', [SpaBusiness\CatalogController::class, 'updateAttribute']);
    Route::patch('/attributes/{type}/{id}/status', [SpaBusiness\CatalogController::class, 'toggleAttributeStatus']);
    Route::delete('/attributes/{type}/{id}', [SpaBusiness\CatalogController::class, 'destroyAttribute']);
    Route::post('/barcodes/generate', [SpaBusiness\CatalogController::class, 'generateBarcodes']);
    Route::post('/bulk-upload/products', [SpaBusiness\CatalogController::class, 'bulkUploadProducts']);
    Route::post('/bulk-upload/parties', [SpaBusiness\CatalogController::class, 'bulkUploadParties']);

    // POS & Sales
    Route::get('/pos/init', [SpaBusiness\PosSaleController::class, 'posInit']);
    Route::get('/sales', [SpaBusiness\PosSaleController::class, 'sales']);
    Route::get('/sales/{sale}', [SpaBusiness\PosSaleController::class, 'showSale']);
    Route::post('/sales', [SpaBusiness\PosSaleController::class, 'storeSale']);
    Route::delete('/sales/{sale}', [SpaBusiness\PosSaleController::class, 'destroySale']);
    Route::get('/sale-returns', [SpaBusiness\PosSaleController::class, 'saleReturns']);
    Route::post('/sale-returns', [SpaBusiness\PosSaleController::class, 'storeSaleReturn']);

    // Purchases & Returns
    Route::get('/purchases/init', [SpaBusiness\PurchaseController::class, 'init']);
    Route::get('/purchase-requests', [SpaBusiness\PurchaseController::class, 'requests']);
    Route::get('/purchase-requests/{purchaseRequest}', [SpaBusiness\PurchaseController::class, 'showRequest']);
    Route::post('/purchase-requests', [SpaBusiness\PurchaseController::class, 'storeRequest']);
    Route::put('/purchase-requests/{purchaseRequest}', [SpaBusiness\PurchaseController::class, 'updateRequest']);
    Route::patch('/purchase-requests/{purchaseRequest}/status', [SpaBusiness\PurchaseController::class, 'updateRequestStatus']);
    Route::delete('/purchase-requests/{purchaseRequest}', [SpaBusiness\PurchaseController::class, 'destroyRequest']);
    Route::get('/purchases', [SpaBusiness\PurchaseController::class, 'index']);
    Route::get('/purchases/near-expiry', [SpaBusiness\PurchaseController::class, 'nearExpiry']);
    Route::post('/purchases/import-csv', [SpaBusiness\PurchaseController::class, 'importCsv']);
    Route::get('/purchases/{purchase}', [SpaBusiness\PurchaseController::class, 'show']);
    Route::post('/purchases', [SpaBusiness\PurchaseController::class, 'store']);
    Route::delete('/purchases/{purchase}', [SpaBusiness\PurchaseController::class, 'destroy']);
    Route::get('/purchase-returns', [SpaBusiness\PurchaseController::class, 'returns']);
    Route::post('/purchase-returns', [SpaBusiness\PurchaseController::class, 'storeReturn']);
    Route::patch('/purchase-returns/{purchaseReturn}/settlement', [SpaBusiness\PurchaseController::class, 'updateReturnSettlement']);

    // Chronic Refill Reminders (Both Modes)
    Route::get('/refills', [SpaBusiness\RefillReminderController::class, 'index']);
    Route::post('/refills', [SpaBusiness\RefillReminderController::class, 'store']);
    Route::patch('/refills/{refillReminder}/mark-reminded', [SpaBusiness\RefillReminderController::class, 'markReminded']);
    Route::delete('/refills/{refillReminder}', [SpaBusiness\RefillReminderController::class, 'destroy']);

    // Parties & Dues
    Route::get('/parties', [SpaBusiness\PartyDueController::class, 'parties']);
    Route::post('/parties', [SpaBusiness\PartyDueController::class, 'storeParty']);
    Route::put('/parties/{party}', [SpaBusiness\PartyDueController::class, 'updateParty']);
    Route::delete('/parties/{party}', [SpaBusiness\PartyDueController::class, 'destroyParty']);
    Route::get('/dues', [SpaBusiness\PartyDueController::class, 'dues']);
    Route::post('/dues/collect', [SpaBusiness\PartyDueController::class, 'collectDue']);

    // Accounting & Loss/Profit
    Route::get('/accounting/categories/{kind}', [SpaBusiness\AccountingController::class, 'categories']);
    Route::post('/accounting/categories/{kind}', [SpaBusiness\AccountingController::class, 'storeCategory']);
    Route::delete('/accounting/categories/{kind}/{id}', [SpaBusiness\AccountingController::class, 'destroyCategory']);
    Route::get('/incomes', [SpaBusiness\AccountingController::class, 'incomes']);
    Route::post('/incomes', [SpaBusiness\AccountingController::class, 'storeIncome']);
    Route::delete('/incomes/{income}', [SpaBusiness\AccountingController::class, 'destroyIncome']);
    Route::get('/expenses', [SpaBusiness\AccountingController::class, 'expenses']);
    Route::post('/expenses', [SpaBusiness\AccountingController::class, 'storeExpense']);
    Route::delete('/expenses/{expense}', [SpaBusiness\AccountingController::class, 'destroyExpense']);
    Route::get('/loss-profit', [SpaBusiness\AccountingController::class, 'lossProfit']);

    // Reports
    Route::get('/reports/audit-live', [SpaBusiness\ReportController::class, 'liveAudit']);
    Route::get('/reports/{type}', [SpaBusiness\ReportController::class, 'show']);

    // Cash Shifts & Day-End Handover
    Route::get('/shifts', [SpaBusiness\CashShiftController::class, 'index']);
    Route::post('/shifts/open', [SpaBusiness\CashShiftController::class, 'open']);
    Route::post('/shifts/{cashShift}/close', [SpaBusiness\CashShiftController::class, 'close']);

    // Multi-Branch / Multi-Store (1 login -> multiple hospitals & pharmacy stores)
    Route::get('/branches', [SpaBusiness\BranchController::class, 'index']);
    Route::get('/branches/overview', [SpaBusiness\BranchController::class, 'overview']);
    Route::post('/branches', [SpaBusiness\BranchController::class, 'store']);
    Route::post('/branches/switch', [SpaBusiness\BranchController::class, 'switch']);

    // Store Settings, Staff, Payment Types, Taxes, Subscriptions
    Route::get('/staff', [SpaBusiness\StoreSettingsController::class, 'staff']);
    Route::post('/staff', [SpaBusiness\StoreSettingsController::class, 'storeStaff']);
    Route::put('/staff/{user}', [SpaBusiness\StoreSettingsController::class, 'updateStaff']);
    Route::delete('/staff/{user}', [SpaBusiness\StoreSettingsController::class, 'destroyStaff']);

    Route::get('/payment-types', [SpaBusiness\StoreSettingsController::class, 'paymentTypes']);
    Route::post('/payment-types', [SpaBusiness\StoreSettingsController::class, 'storePaymentType']);
    Route::patch('/payment-types/{paymentType}/status', [SpaBusiness\StoreSettingsController::class, 'togglePaymentType']);
    Route::delete('/payment-types/{paymentType}', [SpaBusiness\StoreSettingsController::class, 'destroyPaymentType']);

    Route::get('/taxes', [SpaBusiness\StoreSettingsController::class, 'taxes']);
    Route::post('/taxes', [SpaBusiness\StoreSettingsController::class, 'storeTax']);
    Route::patch('/taxes/{tax}/status', [SpaBusiness\StoreSettingsController::class, 'toggleTax']);
    Route::delete('/taxes/{tax}', [SpaBusiness\StoreSettingsController::class, 'destroyTax']);

    Route::get('/settings', [SpaBusiness\StoreSettingsController::class, 'settings']);
    Route::put('/settings', [SpaBusiness\StoreSettingsController::class, 'updateSettings']);
    Route::put('/profile', [SpaBusiness\StoreSettingsController::class, 'updateProfile']);
    Route::put('/settings/invoice', [SpaBusiness\StoreSettingsController::class, 'updateInvoiceSettings']);
    Route::put('/settings/product', [SpaBusiness\StoreSettingsController::class, 'updateProductSettings']);
    Route::get('/subscriptions', [SpaBusiness\StoreSettingsController::class, 'subscriptions']);
    Route::post('/subscriptions/subscribe', [SpaBusiness\StoreSettingsController::class, 'subscribePlan']);
    Route::get('/notifications', [SpaBusiness\StoreSettingsController::class, 'notifications']);
    Route::post('/notifications/read-all', [SpaBusiness\StoreSettingsController::class, 'readAllNotifications']);

    // Hospital Management System (HMS) — strictly gated by app_mode = 'hospital' + per-module RBAC
    Route::middleware('hospital.mode')->prefix('hms')->group(function () {
        Route::get('/ping', function (\Illuminate\Http\Request $request) {
            return response()->json([
                'status' => 'ok',
                'mode' => 'hospital',
                'business_id' => $request->user()->business_id,
            ]);
        });

        // Hospital Dashboard
        Route::get('/dashboard', [SpaBusiness\HmsDashboardController::class, 'index'])
            ->middleware('biz.perm:hms-dashboard,read');
        Route::get('/overview', [SpaBusiness\HmsCoreController::class, 'overview']);

        // Housekeeping & Facility
        Route::get('/housekeeping', [SpaBusiness\HmsDashboardController::class, 'housekeeping'])
            ->middleware('biz.perm:hms-housekeeping|hms-ipd,read');
        Route::post('/housekeeping', [SpaBusiness\HmsDashboardController::class, 'storeHousekeeping'])
            ->middleware('biz.perm:hms-housekeeping,create');
        Route::patch('/housekeeping/{task}/status', [SpaBusiness\HmsDashboardController::class, 'updateHousekeepingStatus'])
            ->middleware('biz.perm:hms-housekeeping,update');
        Route::delete('/housekeeping/{task}', [SpaBusiness\HmsDashboardController::class, 'destroyHousekeeping'])
            ->middleware('biz.perm:hms-housekeeping,delete');

        // Front Office: Visitor Passes & Call/Message/Complaint Logs
        Route::get('/visitors', [SpaBusiness\HmsFrontDeskController::class, 'visitorPasses'])
            ->middleware('biz.perm:hms-visitors|hms-patients,read');
        Route::post('/visitors', [SpaBusiness\HmsFrontDeskController::class, 'storeVisitorPass'])
            ->middleware('biz.perm:hms-visitors,create');
        Route::patch('/visitors/{pass}/out', [SpaBusiness\HmsFrontDeskController::class, 'markVisitorOut'])
            ->middleware('biz.perm:hms-visitors,update');
        Route::delete('/visitors/{pass}', [SpaBusiness\HmsFrontDeskController::class, 'destroyVisitorPass'])
            ->middleware('biz.perm:hms-visitors,delete');

        Route::get('/frontdesk-logs', [SpaBusiness\HmsFrontDeskController::class, 'logs'])
            ->middleware('biz.perm:hms-helpdesk|hms-patients,read');
        Route::post('/frontdesk-logs', [SpaBusiness\HmsFrontDeskController::class, 'storeLog'])
            ->middleware('biz.perm:hms-helpdesk,create');
        Route::patch('/frontdesk-logs/{log}/status', [SpaBusiness\HmsFrontDeskController::class, 'updateLogStatus'])
            ->middleware('biz.perm:hms-helpdesk,update');
        Route::delete('/frontdesk-logs/{log}', [SpaBusiness\HmsFrontDeskController::class, 'destroyLog'])
            ->middleware('biz.perm:hms-helpdesk,delete');

        // Departments (read allowed for HMS staff lookups; write requires hms-setup)
        Route::get('/departments', [SpaBusiness\HmsCoreController::class, 'departments']);
        Route::post('/departments', [SpaBusiness\HmsCoreController::class, 'storeDepartment'])
            ->middleware('biz.perm:hms-setup,create');
        Route::put('/departments/{department}', [SpaBusiness\HmsCoreController::class, 'updateDepartment'])
            ->middleware('biz.perm:hms-setup,update');
        Route::patch('/departments/{department}/status', [SpaBusiness\HmsCoreController::class, 'toggleDepartment'])
            ->middleware('biz.perm:hms-setup,update');
        Route::delete('/departments/{department}', [SpaBusiness\HmsCoreController::class, 'destroyDepartment'])
            ->middleware('biz.perm:hms-setup,delete');

        // Doctors (read allowed for HMS staff lookups; write requires hms-setup)
        Route::get('/doctors', [SpaBusiness\HmsCoreController::class, 'doctors']);
        Route::post('/doctors', [SpaBusiness\HmsCoreController::class, 'storeDoctor'])
            ->middleware('biz.perm:hms-setup,create');
        Route::put('/doctors/{doctor}', [SpaBusiness\HmsCoreController::class, 'updateDoctor'])
            ->middleware('biz.perm:hms-setup,update');
        Route::patch('/doctors/{doctor}/status', [SpaBusiness\HmsCoreController::class, 'toggleDoctor'])
            ->middleware('biz.perm:hms-setup,update');
        Route::delete('/doctors/{doctor}', [SpaBusiness\HmsCoreController::class, 'destroyDoctor'])
            ->middleware('biz.perm:hms-setup,delete');

        // Patients (UHID)
        Route::get('/patients', [SpaBusiness\HmsCoreController::class, 'patients'])
            ->middleware('biz.perm:hms-patients|hms-opd|hms-ipd|hms-lab|hms-billing,read');
        Route::post('/patients', [SpaBusiness\HmsCoreController::class, 'storePatient'])
            ->middleware('biz.perm:hms-patients,create');
        Route::get('/patients/{patient}', [SpaBusiness\HmsCoreController::class, 'showPatient'])
            ->middleware('biz.perm:hms-patients|hms-opd|hms-ipd|hms-lab|hms-billing,read');
        Route::put('/patients/{patient}', [SpaBusiness\HmsCoreController::class, 'updatePatient'])
            ->middleware('biz.perm:hms-patients,update');
        Route::delete('/patients/{patient}', [SpaBusiness\HmsCoreController::class, 'destroyPatient'])
            ->middleware('biz.perm:hms-patients,delete');

        // OPD Appointments, Queue, Vitals & e-Prescriptions
        Route::get('/opd/meta', [SpaBusiness\HmsOpdController::class, 'meta'])
            ->middleware('biz.perm:hms-opd|hms-rx|hms-patients,read');
        Route::get('/appointments', [SpaBusiness\HmsOpdController::class, 'appointments'])
            ->middleware('biz.perm:hms-opd|hms-patients,read');
        Route::post('/appointments', [SpaBusiness\HmsOpdController::class, 'storeAppointment'])
            ->middleware('biz.perm:hms-opd,create');
        Route::patch('/appointments/{appointment}/status', [SpaBusiness\HmsOpdController::class, 'updateAppointmentStatus'])
            ->middleware('biz.perm:hms-opd,update');
        Route::patch('/appointments/{appointment}/reschedule', [SpaBusiness\HmsOpdController::class, 'rescheduleAppointment'])
            ->middleware('biz.perm:hms-opd,update');
        Route::patch('/appointments/{appointment}/vitals', [SpaBusiness\HmsOpdController::class, 'updateVitals'])
            ->middleware('biz.perm:hms-opd,update');

        Route::get('/prescriptions', [SpaBusiness\HmsOpdController::class, 'prescriptions'])
            ->middleware('biz.perm:hms-rx|hms-opd|sales,read');
        Route::post('/prescriptions', [SpaBusiness\HmsOpdController::class, 'storePrescription'])
            ->middleware('biz.perm:hms-rx,create');
        Route::get('/prescriptions/{prescription}/pos-payload', [SpaBusiness\HmsOpdController::class, 'posPayload'])
            ->middleware('biz.perm:hms-rx|sales,read');

        // IPD Wards, Beds Board, Admissions & Nursing Notes
        Route::get('/ipd/board', [SpaBusiness\HmsIpdController::class, 'board'])
            ->middleware('biz.perm:hms-ipd|hms-dashboard,read');
        Route::post('/wards', [SpaBusiness\HmsIpdController::class, 'storeWard'])
            ->middleware('biz.perm:hms-ipd,create');
        Route::delete('/wards/{ward}', [SpaBusiness\HmsIpdController::class, 'destroyWard'])
            ->middleware('biz.perm:hms-ipd,delete');
        Route::post('/beds', [SpaBusiness\HmsIpdController::class, 'storeBed'])
            ->middleware('biz.perm:hms-ipd,create');
        Route::patch('/beds/{bed}/status', [SpaBusiness\HmsIpdController::class, 'toggleBedStatus'])
            ->middleware('biz.perm:hms-ipd,update');

        Route::get('/admissions', [SpaBusiness\HmsIpdController::class, 'admissions'])
            ->middleware('biz.perm:hms-ipd|hms-billing,read');
        Route::post('/admissions', [SpaBusiness\HmsIpdController::class, 'admit'])
            ->middleware('biz.perm:hms-ipd,create');
        Route::patch('/admissions/{admission}/checklist', [SpaBusiness\HmsIpdController::class, 'updateChecklist'])
            ->middleware('biz.perm:hms-ipd|hms-patients,update');
        Route::post('/admissions/{admission}/transfer', [SpaBusiness\HmsIpdController::class, 'transfer'])
            ->middleware('biz.perm:hms-ipd,update');
        Route::post('/admissions/{admission}/discharge', [SpaBusiness\HmsIpdController::class, 'discharge'])
            ->middleware('biz.perm:hms-ipd,update');
        Route::get('/admissions/{admission}/notes', [SpaBusiness\HmsIpdController::class, 'notes'])
            ->middleware('biz.perm:hms-ipd,read');
        Route::post('/admissions/{admission}/notes', [SpaBusiness\HmsIpdController::class, 'storeNote'])
            ->middleware('biz.perm:hms-ipd,create');

        // Hospital Pharmacy: Ward Indents & Discharge Medicine Returns
        Route::get('/indents/meta', [SpaBusiness\HmsIndentController::class, 'meta'])
            ->middleware('biz.perm:hms-indents|hms-ipd,read');
        Route::get('/indents', [SpaBusiness\HmsIndentController::class, 'index'])
            ->middleware('biz.perm:hms-indents|hms-ipd,read');
        Route::post('/indents', [SpaBusiness\HmsIndentController::class, 'store'])
            ->middleware('biz.perm:hms-indents|hms-ipd,create');
        Route::post('/indents/{indent}/issue', [SpaBusiness\HmsIndentController::class, 'issue'])
            ->middleware('biz.perm:hms-indents,update');
        Route::post('/indents/{indent}/return', [SpaBusiness\HmsIndentController::class, 'returnItems'])
            ->middleware('biz.perm:hms-indents,update');
        Route::patch('/indents/{indent}/cancel', [SpaBusiness\HmsIndentController::class, 'cancel'])
            ->middleware('biz.perm:hms-indents,update');

        // Lab/Diagnostics, Insurance/TPA & Consolidated Discharge Billing
        Route::get('/lab-billing/meta', [SpaBusiness\HmsLabBillingController::class, 'meta'])
            ->middleware('biz.perm:hms-lab|hms-billing|hms-insurance,read');
        Route::get('/lab/tests', [SpaBusiness\HmsLabBillingController::class, 'tests'])
            ->middleware('biz.perm:hms-lab,read');
        Route::post('/lab/tests', [SpaBusiness\HmsLabBillingController::class, 'storeTest'])
            ->middleware('biz.perm:hms-lab,create');
        Route::delete('/lab/tests/{test}', [SpaBusiness\HmsLabBillingController::class, 'destroyTest'])
            ->middleware('biz.perm:hms-lab,delete');
        Route::get('/lab/orders', [SpaBusiness\HmsLabBillingController::class, 'orders'])
            ->middleware('biz.perm:hms-lab|hms-opd|hms-ipd,read');
        Route::post('/lab/orders', [SpaBusiness\HmsLabBillingController::class, 'storeOrder'])
            ->middleware('biz.perm:hms-lab|hms-opd,create');
        Route::patch('/lab/orders/{order}/result', [SpaBusiness\HmsLabBillingController::class, 'updateOrderResult'])
            ->middleware('biz.perm:hms-lab,update');

        Route::get('/insurance', [SpaBusiness\HmsLabBillingController::class, 'insurance'])
            ->middleware('biz.perm:hms-insurance|hms-billing,read');
        Route::post('/insurance', [SpaBusiness\HmsLabBillingController::class, 'storeInsurance'])
            ->middleware('biz.perm:hms-insurance,create');
        Route::delete('/insurance/{provider}', [SpaBusiness\HmsLabBillingController::class, 'destroyInsurance'])
            ->middleware('biz.perm:hms-insurance,delete');

        Route::get('/billing/preview/{admission}', [SpaBusiness\HmsLabBillingController::class, 'billingPreview'])
            ->middleware('biz.perm:hms-billing,read');
        Route::get('/billing', [SpaBusiness\HmsLabBillingController::class, 'bills'])
            ->middleware('biz.perm:hms-billing,read');
        Route::post('/billing', [SpaBusiness\HmsLabBillingController::class, 'storeBill'])
            ->middleware('biz.perm:hms-billing,create');
    });
});

Route::prefix('v1')->group(function () {

    Route::post('/sign-in', [Api\Auth\AuthController::class, 'login']);
    Route::post('/submit-otp', [Api\Auth\AuthController::class, 'submitOtp']);
    Route::post('/sign-up', [Api\Auth\AuthController::class, 'signUp']);
    Route::post('/resend-otp', [Api\Auth\AuthController::class, 'resendOtp']);

    Route::post('/send-reset-code',[Api\Auth\AcnooForgotPasswordController::class, 'sendResetCode']);
    Route::post('/verify-reset-code',[Api\Auth\AcnooForgotPasswordController::class, 'verifyResetCode']);
    Route::post('/password-reset',[Api\Auth\AcnooForgotPasswordController::class, 'resetPassword']);

    Route::group(['middleware' => ['auth:sanctum']], function () {

        Route::get('summary', [Api\StatisticsController::class, 'summary']);
        Route::get('dashboard', [Api\StatisticsController::class, 'dashboard']);

        Route::post('stock-update/{id}',[Api\AcnooProductController::class, 'updateStock']);
        Route::get('stocks-with-product', [Api\AcnooProductController::class, 'stocksWithProduct']);
        Route::get('dues-list', [Api\AcnooDueController::class, 'duesList']);

        Route::apiResource('parties', Api\PartyController::class);
        Route::apiResource('users', Api\AcnooUserController::class)->except('show');
        Route::apiResource('units', Api\UnitController::class)->except('show');
        Route::apiResource('categories', Api\AcnooCategoryController::class)->except('show');
        Route::apiResource('manufacturer', Api\AcnooManufacturerController::class)->except('show');
        Route::apiResource('parties', Api\PartyController::class);
        Route::apiResource('products', Api\AcnooProductController::class);
        Route::apiResource('stocks', Api\StockController::class)->only('index');
        Route::apiResource('business-categories', Api\BusinessCategoryController::class)->only('index');
        Route::apiResource('business', Api\BusinessController::class)->only('index', 'store', 'update');
        Route::apiResource('purchase', Api\PurchaseController::class);
        Route::apiResource('sales', Api\AcnooSaleController::class);
        Route::apiResource('sales-return', Api\SaleReturnController::class)->only('index', 'store', 'show');
        Route::apiResource('purchases-return', Api\PurchaseReturnController::class)->only('index', 'store', 'show');
        Route::apiResource('invoices', Api\AcnooInvoiceController::class)->only('index');
        Route::apiResource('dues', Api\AcnooDueController::class)->only('index', 'store');
        Route::apiResource('expense-categories', Api\ExpenseCategoryController::class)->except('show');
        Route::apiResource('expenses', Api\AcnooExpenseController::class)->except('show');
        Route::apiResource('income-categories', Api\AcnooIncomeCategoryController::class)->except('show');
        Route::apiResource('incomes', Api\AcnooIncomeController::class)->except('show');
        Route::apiResource('box-sizes', Api\AcnooBoxSizeController::class)->except('show');
        Route::apiResource('medicine-types', Api\AcnooMedicineTypeController::class)->except('show');

        Route::apiResource('banners', Api\AcnooBannerController::class)->only('index');
        Route::apiResource('lang', Api\AcnooLanguageController::class)->only('index', 'store');
        Route::apiResource('profile', Api\AcnooProfileController::class)->only('index', 'store');
        Route::apiResource('plans', Api\AcnooSubscriptionsController::class)->only('index');
        Route::apiResource('subscribes', Api\AcnooSubscribesController::class)->only('index');
        Route::apiResource('currencies', Api\AcnooCurrencyController::class)->only('index');
        Route::apiResource('taxes', Api\AcnooTaxController::class)->except('show');

        // Reports
        Route::get('purchase-report', [Api\ReportsController::class, 'purchaseReport']);
        Route::get('sales-report', [Api\ReportsController::class, 'salesReport']);
        Route::get('due-collects-report', [Api\ReportsController::class, 'dueCollectsReport']);
        Route::get('loss-profit-report', [Api\ReportsController::class, 'lossProfitReport']);
        Route::get('income-report', [Api\ReportsController::class, 'incomeReport']);
        Route::get('expense-report', [Api\ReportsController::class, 'expenseReport']);
        Route::get('low-stock-report', [Api\ReportsController::class, 'lowStockReport']);
        Route::get('taxes-report', [Api\ReportsController::class, 'taxesReport']);
        Route::get('sales-return-report', [Api\ReportsController::class, 'saleReturnReport']);
        Route::get('purchase-return-report', [Api\ReportsController::class, 'purchaseReturnReport']);

        Route::post('change-password', [Api\AcnooProfileController::class, 'changePassword']);

        Route::get('new-invoice', [Api\AcnooInvoiceController::class, 'newInvoice']);
        Route::get('/sign-out', [Api\Auth\AuthController::class, 'signOut']);
        Route::get('/refresh-token', [Api\Auth\AuthController::class, 'refreshToken']);
    });
});
