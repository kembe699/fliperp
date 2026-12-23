<?php

use App\Http\Controllers\Api\AccountingPeriodController;
use App\Http\Controllers\Api\AssetCategoryController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceGeofenceController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BudgetLineController;
use App\Http\Controllers\Api\BudgetPeriodController;
use App\Http\Controllers\Api\CashDrawerController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChartOfAccountController;
use App\Http\Controllers\Api\SystemAccountController;
use App\Http\Controllers\Api\ChatAttachmentController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CrmAccountAssignmentController;
use App\Http\Controllers\Api\CrmActivityController;
use App\Http\Controllers\Api\CrmCustomerController;
use App\Http\Controllers\Api\CrmCustomerServiceController;
use App\Http\Controllers\Api\CrmDealController;
use App\Http\Controllers\Api\CrmEmailController;
use App\Http\Controllers\Api\CrmBookingPageController;
use App\Http\Controllers\Api\CrmEmailCampaignController;
use App\Http\Controllers\Api\CrmLeadMagnetController;
use App\Http\Controllers\Api\CrmMarketingReportController;
use App\Http\Controllers\Api\PublicCrmController;
use App\Http\Controllers\Api\CrmLeadController;
use App\Http\Controllers\Api\CrmMeetingController;
use App\Http\Controllers\Api\CrmPipelineStageController;
use App\Http\Controllers\Api\CrmQuotationController;
use App\Http\Controllers\Api\CrmReportController;
use App\Http\Controllers\Api\CrmServiceController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerPaymentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DispatchController;
use App\Http\Controllers\Api\EmployeeContractController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EmployeePortalAuthController;
use App\Http\Controllers\Api\EmployeePortalController;
use App\Http\Controllers\Api\EmployeePortalLeaveRequestController;
use App\Http\Controllers\Api\GoodsReceivedNoteController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\JournalEntryController;
use App\Http\Controllers\Api\LeaveRequestController;
use App\Http\Controllers\Api\LeaveTypeController;
use App\Http\Controllers\Api\MeActivityController;
use App\Http\Controllers\Api\MeIndicatorController;
use App\Http\Controllers\Api\MeProjectController;
use App\Http\Controllers\Api\MeResultController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentApprovalRuleController;
use App\Http\Controllers\Api\PaymentRequestController;
use App\Http\Controllers\Api\PaymentTypeController;
use App\Http\Controllers\Api\PayrollRunController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\PositionController;
use App\Http\Controllers\Api\PosReportController;
use App\Http\Controllers\Api\PriceListController;
use App\Http\Controllers\Api\PriceListItemController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PublicSaleController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\PlatformBillingController;
use App\Http\Controllers\Api\PlatformClientController;
use App\Http\Controllers\Api\PlatformTicketController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportsCenterController;
use App\Http\Controllers\Api\RfqController;
use App\Http\Controllers\Api\RestaurantTableController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SalaryStructureController;
use App\Http\Controllers\Api\PharmacyController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\StatutoryDeductionRuleController;
use App\Http\Controllers\Api\StockAdjustmentController;
use App\Http\Controllers\Api\StockLevelController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Controllers\Api\SupplierBillController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplierPaymentController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\TaxRateController;
use App\Http\Controllers\Api\ExchangeRateController;
use App\Http\Controllers\Api\CostCentreController;
use App\Http\Controllers\Api\DimensionController;
use App\Http\Controllers\Api\DonorController;
use App\Http\Controllers\Api\GrantController;
use App\Http\Controllers\Api\UnitOfMeasureController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\WarehouseController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        // Keyed by IP (default RateLimiter behavior for an unauthenticated
        // request) so a credential-stuffing burst against any one account,
        // or repeated automated company signups, gets throttled regardless
        // of which email/company name is being tried.
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('register-company', [AuthController::class, 'registerCompany'])->middleware('throttle:5,60');

        Route::middleware(['auth:sanctum', 'company_active'])->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
        });
    });

    // Employee Self-Service Portal: a separate, restricted auth flow — the
    // "employee" role has no Spatie module permissions, every action here
    // is scoped to the acting user's own linked employee record instead.
    Route::prefix('employee-portal')->group(function () {
        Route::post('login', [EmployeePortalAuthController::class, 'login']);

        Route::middleware(['auth:sanctum', 'role:employee'])->group(function () {
            Route::post('logout', [EmployeePortalAuthController::class, 'logout']);
            Route::get('me', [EmployeePortalController::class, 'me']);
            Route::get('leave-summary', [EmployeePortalController::class, 'leaveSummary']);
            Route::get('leave-types', [EmployeePortalController::class, 'leaveTypes']);
            Route::post('check-location', [EmployeePortalController::class, 'checkLocation']);
            Route::post('clock-in', [EmployeePortalController::class, 'clockIn']);
            Route::post('clock-out', [EmployeePortalController::class, 'clockOut']);
            Route::get('leave-requests', [EmployeePortalLeaveRequestController::class, 'index']);
            Route::post('leave-requests', [EmployeePortalLeaveRequestController::class, 'store']);
        });
    });

    // Unauthenticated — backs the QR code printed on receipts, scanned by a
    // customer's own phone with no login of any kind.
    Route::prefix('public')->group(function () {
        Route::get('sales/{sale}/verify', [PublicSaleController::class, 'verify']);

        // CRM public pages and email tracking — see PublicCrmController.
        Route::middleware('throttle:120,1')->group(function () {
            Route::get('booking/{slug}', [PublicCrmController::class, 'bookingPage']);
            Route::get('booking/{slug}/days', [PublicCrmController::class, 'bookingDays']);
            Route::get('booking/{slug}/slots', [PublicCrmController::class, 'bookingSlots']);
            Route::get('lead-magnets/{slug}', [PublicCrmController::class, 'leadMagnet']);
            Route::get('lead-magnets/download/{token}', [PublicCrmController::class, 'download']);
            Route::get('email/open/{token}', [PublicCrmController::class, 'trackOpen']);
            Route::get('email/click/{token}', [PublicCrmController::class, 'trackClick']);
        });
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('booking/{slug}', [PublicCrmController::class, 'book']);
            Route::post('lead-magnets/{slug}', [PublicCrmController::class, 'submitLeadMagnet']);
            Route::post('email/unsubscribe/{token}', [PublicCrmController::class, 'unsubscribe']);
        });
    });

    // Also unauthenticated: non-sensitive reference data, and the public
    // receipt-verification page (no login) needs it to render amounts
    // with the right symbol instead of falling back to a raw currency code.
    Route::get('currencies', [CurrencyController::class, 'index']);

    Route::middleware(['auth:sanctum', 'company_active'])->group(function () {
        // Echo's default authorizer is cookie/session based; this app is a
        // bearer-token SPA, so the channel-auth request must go through
        // auth:sanctum like every other endpoint instead of Broadcast::
        // routes()'s 'web'-middleware default (see frontend/src/lib/echo.ts
        // for the matching client-side authorizer override).
        Broadcast::routes(['middleware' => ['auth:sanctum']]);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead']);

        Route::post('chat/conversations/with/{userId}', [ChatController::class, 'startConversation']);
        Route::get('chat/people', [ChatController::class, 'people']);
        Route::get('chat/conversations', [ChatController::class, 'index']);
        Route::get('chat/conversations/{conversation}/messages', [ChatController::class, 'messages']);
        Route::post('chat/conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);
        Route::post('chat/conversations/{conversation}/read', [ChatController::class, 'markRead']);
        Route::get('chat/attachments/{attachment}/download', [ChatAttachmentController::class, 'download']);

        Route::apiResource('companies', CompanyController::class);
        Route::post('company/logo', [CompanyController::class, 'uploadLogo']);
        Route::delete('company/logo', [CompanyController::class, 'deleteLogo']);
        Route::apiResource('branches', BranchController::class);
        Route::apiResource('users', UserController::class);

        Route::middleware('permission:roles.view')->group(function () {
            Route::get('roles', [RoleController::class, 'index']);
            Route::get('roles/{role}', [RoleController::class, 'show']);
        });
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.create');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');

        Route::middleware('permission:permissions.view')->group(function () {
            Route::get('permissions', [PermissionController::class, 'index']);
            Route::get('permissions/{permission}', [PermissionController::class, 'show']);
        });
        Route::post('permissions', [PermissionController::class, 'store'])->middleware('permission:permissions.assign');
        Route::put('permissions/{permission}', [PermissionController::class, 'update'])->middleware('permission:permissions.assign');
        Route::patch('permissions/{permission}', [PermissionController::class, 'update'])->middleware('permission:permissions.assign');
        Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->middleware('permission:permissions.assign');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit-logs.view');

        // Finance core
        Route::post('chart-of-accounts/seed', [ChartOfAccountController::class, 'seed']);
        Route::get('system-accounts', [SystemAccountController::class, 'index']);
        Route::put('system-accounts', [SystemAccountController::class, 'update']);
        Route::apiResource('chart-of-accounts', ChartOfAccountController::class);
        // Declared before the resource so 'lookup'/'currencies' aren't read as {exchange_rate} ids.
        Route::get('exchange-rates/lookup', [ExchangeRateController::class, 'lookup']);
        Route::get('exchange-rates/currencies', [ExchangeRateController::class, 'currencies']);
        Route::get('exchange-rates/second', [ExchangeRateController::class, 'second']);
        // Managing the shared currency list (Exchange Rates › Currencies); listing stays public above.
        Route::post('currencies', [CurrencyController::class, 'store']);
        Route::put('currencies/{currency}', [CurrencyController::class, 'update']);
        Route::delete('currencies/{currency}', [CurrencyController::class, 'destroy']);
        Route::apiResource('exchange-rates', ExchangeRateController::class);

        // Month-end revaluation of foreign-currency accounts.
        Route::get('fx-revaluation/preview', [\App\Http\Controllers\Api\FxRevaluationController::class, 'preview']);
        Route::post('fx-revaluation', [\App\Http\Controllers\Api\FxRevaluationController::class, 'store']);

        Route::get('journal-entries/next-reference', [JournalEntryController::class, 'nextReference']);
        Route::apiResource('journal-entries', JournalEntryController::class);
        Route::post('journal-entries/{journal_entry}/post', [JournalEntryController::class, 'post']);
        Route::post('journal-entries/{journal_entry}/reverse', [JournalEntryController::class, 'reverse']);

        // Payment requests: raised, approved in steps by amount, then paid by Finance.
        Route::apiResource('payment-requests', PaymentRequestController::class);
        Route::post('payment-requests/{payment_request}/submit', [PaymentRequestController::class, 'submit']);
        Route::post('payment-requests/{payment_request}/approve', [PaymentRequestController::class, 'approve']);
        Route::post('payment-requests/{payment_request}/reject', [PaymentRequestController::class, 'reject']);
        Route::post('payment-requests/{payment_request}/pay', [PaymentRequestController::class, 'pay']);
        Route::post('payment-requests/{payment_request}/cancel', [PaymentRequestController::class, 'cancel']);
        Route::get('payment-requests/{payment_request}/pdf', [PaymentRequestController::class, 'pdf']);
        Route::post('payment-requests/{payment_request}/attachments', [PaymentRequestController::class, 'storeAttachments']);
        Route::get('payment-requests/{payment_request}/attachments/{attachment}', [PaymentRequestController::class, 'downloadAttachment']);
        Route::delete('payment-requests/{payment_request}/attachments/{attachment}', [PaymentRequestController::class, 'destroyAttachment']);
        Route::apiResource('payment-approval-rules', PaymentApprovalRuleController::class)->except('show');

        // HR & Payroll
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('positions', PositionController::class);
        Route::apiResource('employees', EmployeeController::class);
        Route::post('employees/{employee}/photo', [EmployeeController::class, 'uploadPhoto']);
        Route::delete('employees/{employee}/photo', [EmployeeController::class, 'deletePhoto']);
        Route::post('employees/{employee}/create-portal-account', [EmployeeController::class, 'createPortalAccount']);
        Route::apiResource('employee-contracts', EmployeeContractController::class);
        Route::post('employee-contracts/{employee_contract}/upload-document', [EmployeeContractController::class, 'uploadDocument']);
        Route::post('employee-contracts/{employee_contract}/sign', [EmployeeContractController::class, 'sign']);
        Route::get('employee-contracts/{employee_contract}/pdf', [EmployeeContractController::class, 'pdf']);
        Route::apiResource('attendance', AttendanceController::class);
        Route::apiResource('attendance-geofences', AttendanceGeofenceController::class);
        Route::post('attendance-geofences/{branch}/regenerate-qr-token', [AttendanceGeofenceController::class, 'regenerateQrToken']);
        Route::get('attendance-geofences/{branch}/qr-code', [AttendanceGeofenceController::class, 'qrCode']);
        Route::apiResource('leave-types', LeaveTypeController::class);
        Route::apiResource('leave-requests', LeaveRequestController::class);
        Route::post('leave-requests/{leave_request}/approve', [LeaveRequestController::class, 'approve']);
        Route::post('leave-requests/{leave_request}/reject', [LeaveRequestController::class, 'reject']);

        Route::get('payroll-runs', [PayrollRunController::class, 'index']);
        Route::post('payroll-runs', [PayrollRunController::class, 'store']);
        Route::get('payroll-runs/{payroll_run}', [PayrollRunController::class, 'show']);
        Route::post('payroll-runs/{payroll_run}/process', [PayrollRunController::class, 'process']);
        Route::get('payroll-runs/{payroll_run}/payslips', [PayrollRunController::class, 'payslips']);
        Route::post('payroll-runs/{payroll_run}/payslips/{payslip}/pay', [PayrollRunController::class, 'pay']);
        Route::post('payroll-runs/{payroll_run}/pay-all', [PayrollRunController::class, 'payAll']);
        Route::get('payroll-runs/{payroll_run}/export', [PayrollRunController::class, 'export']);

        Route::apiResource('salary-structures', SalaryStructureController::class);
        Route::apiResource('statutory-deduction-rules', StatutoryDeductionRuleController::class);

        // Assets
        Route::apiResource('asset-categories', AssetCategoryController::class);
        Route::apiResource('assets', AssetController::class);
        Route::post('assets/run-depreciation', [AssetController::class, 'runDepreciation']);
        Route::post('assets/{asset}/assign', [AssetController::class, 'assign']);
        Route::post('assets/{asset}/dispose', [AssetController::class, 'dispose']);
        Route::get('assets/{asset}/maintenance-logs', [AssetController::class, 'maintenanceLogs']);
        Route::post('assets/{asset}/maintenance-logs', [AssetController::class, 'storeMaintenanceLog']);
        Route::get('assets/{asset}/depreciation-schedules', [AssetController::class, 'depreciationSchedules']);

        // Logistics
        Route::apiResource('vehicles', VehicleController::class);
        Route::apiResource('dispatches', DispatchController::class);
        Route::post('dispatches/{dispatch}/track', [DispatchController::class, 'track']);

        // Budgeting
        Route::apiResource('budget-periods', BudgetPeriodController::class);
        Route::get('budget-periods/{budget_period}/vs-actual', [BudgetPeriodController::class, 'vsActual']);
        Route::get('budget-periods/{budget_period}/vs-actual/export', [BudgetPeriodController::class, 'vsActualExport']);
        Route::apiResource('budget-lines', BudgetLineController::class);

        // Grants & dimensions (Save the Children coding: SOF, DEA, project, cost centre)
        Route::get('dimensions/options', [DimensionController::class, 'options']);
        Route::apiResource('donors', DonorController::class);
        Route::apiResource('cost-centres', CostCentreController::class);
        // Declared before the resource so 'summary' isn't read as a {grant} id.
        Route::get('grants/summary', [GrantController::class, 'summary']);
        Route::get('grants/next-code', [GrantController::class, 'nextCode']);
        Route::apiResource('grants', GrantController::class);
        Route::get('grants/{grant}/report', [GrantController::class, 'report'])->middleware('permission:reports.view');
        Route::post('grants/{grant}/deas', [GrantController::class, 'storeDea']);
        Route::put('grant-deas/{dea}', [GrantController::class, 'updateDea']);
        Route::delete('grant-deas/{dea}', [GrantController::class, 'destroyDea']);
        Route::post('grants/{grant}/budget-lines', [GrantController::class, 'storeBudgetLine']);
        Route::delete('grant-budget-lines/{budgetLine}', [GrantController::class, 'destroyBudgetLine']);

        // M&E
        Route::apiResource('me-projects', MeProjectController::class);
        Route::get('me-projects/{me_project}/dashboard', [MeProjectController::class, 'dashboard']);
        Route::apiResource('me-indicators', MeIndicatorController::class);
        Route::apiResource('me-activities', MeActivityController::class);
        Route::apiResource('me-results', MeResultController::class);

        // Products & Inventory
        Route::apiResource('categories', CategoryController::class);
        // "units-of-measure" singularizes to "units_of_measure" (Laravel only
        // singularizes the trailing word, and "measure" is already singular),
        // which wouldn't match the $unitOfMeasure controller parameter.
        Route::post('units-of-measure/seed', [UnitOfMeasureController::class, 'seed']);
        Route::apiResource('units-of-measure', UnitOfMeasureController::class)
            ->parameters(['units-of-measure' => 'unit_of_measure']);

        Route::apiResource('products', ProductController::class);
        Route::get('products/{product}/stock-movements', [ProductController::class, 'stockMovements']);
        Route::post('products/{product}/ensure-crm-service', [ProductController::class, 'ensureCrmService']);
        Route::post('products/{product}/image', [ProductController::class, 'uploadImage']);
        Route::delete('products/{product}/image', [ProductController::class, 'deleteImage']);
        Route::apiResource('products.variants', ProductVariantController::class);

        Route::apiResource('warehouses', WarehouseController::class);

        Route::get('stock-levels', [StockLevelController::class, 'index'])->middleware('permission:stock-levels.view');

        Route::post('stock-movements/manual', [StockMovementController::class, 'manual'])->middleware('permission:stock-movements.manual');

        Route::apiResource('stock-transfers', StockTransferController::class);
        Route::post('stock-transfers/{stock_transfer}/mark-in-transit', [StockTransferController::class, 'markInTransit']);
        Route::post('stock-transfers/{stock_transfer}/complete', [StockTransferController::class, 'complete'])->middleware('permission:stock-transfers.complete');
        Route::post('stock-transfers/{stock_transfer}/cancel', [StockTransferController::class, 'cancel']);

        Route::apiResource('stock-adjustments', StockAdjustmentController::class);
        Route::post('stock-adjustments/{stock_adjustment}/approve', [StockAdjustmentController::class, 'approve'])->middleware('permission:stock-adjustments.approve');

        // Procurement & GRN
        Route::apiResource('suppliers', SupplierController::class);
        Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement']);

        // Requests for quotation
        Route::apiResource('rfqs', RfqController::class);
        Route::get('rfqs/{rfq}/pdf', [RfqController::class, 'pdf']);
        Route::post('rfqs/{rfq}/send', [RfqController::class, 'send']);
        Route::post('rfqs/{rfq}/quote', [RfqController::class, 'quote']);
        Route::post('rfqs/{rfq}/convert', [RfqController::class, 'convert']);
        Route::post('rfqs/{rfq}/cancel', [RfqController::class, 'cancel']);
        Route::apiResource('purchase-orders', PurchaseOrderController::class);
        Route::post('purchase-orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->middleware('permission:purchase-orders.submit');
        Route::post('purchase-orders/{purchase_order}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:purchase-orders.approve');
        Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:purchase-orders.cancel');
        Route::get('purchase-orders/{purchase_order}/receiving-status', [PurchaseOrderController::class, 'receivingStatus']);
        Route::get('purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf']);
        Route::post('purchase-orders/{purchase_order}/email', [PurchaseOrderController::class, 'email']);

        Route::apiResource('goods-received-notes', GoodsReceivedNoteController::class);
        Route::post('goods-received-notes/{goods_received_note}/confirm', [GoodsReceivedNoteController::class, 'confirm'])->middleware('permission:goods-received-notes.confirm');
        Route::get('goods-received-notes/{goods_received_note}/pdf', [GoodsReceivedNoteController::class, 'pdf']);

        Route::apiResource('supplier-bills', SupplierBillController::class);
        Route::get('supplier-bills/{supplier_bill}/pdf', [SupplierBillController::class, 'pdf']);
        Route::apiResource('supplier-payments', SupplierPaymentController::class);

        // POS: Tax Rates, Payment Types, Customers, Cash Drawer, Sales
        Route::apiResource('tax-rates', TaxRateController::class);
        Route::apiResource('payment-types', PaymentTypeController::class);

        Route::apiResource('customers', CustomerController::class);
        Route::get('customers/{customer}/statement', [CustomerController::class, 'statement']);
        Route::get('customers/{customer}/statement/pdf', [CustomerController::class, 'statementPdf']);

        Route::apiResource('restaurant-tables', RestaurantTableController::class);

        Route::post('cash-drawer/open', [CashDrawerController::class, 'open']);
        Route::post('cash-drawer/close', [CashDrawerController::class, 'close']);
        Route::get('cash-drawer/current', [CashDrawerController::class, 'current']);
        Route::get('cash-drawer-sessions', [CashDrawerController::class, 'index']);
        Route::get('cash-drawer/movements', [CashDrawerController::class, 'currentMovements']);
        Route::post('cash-drawer/movements', [CashDrawerController::class, 'recordMovement']);
        Route::get('cash-drawer/movement-accounts', [CashDrawerController::class, 'movementAccounts']);
        Route::get('cash-drawer-movements', [CashDrawerController::class, 'movements']);
        Route::post('cash-drawer-sessions/{session}/recoveries', [CashDrawerController::class, 'recordRecovery']);

        Route::get('sales/held', [SaleController::class, 'held']);
        Route::apiResource('sales', SaleController::class);
        Route::post('sales/{sale}/hold', [SaleController::class, 'hold']);
        Route::post('sales/{sale}/complete', [SaleController::class, 'complete']);
        Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel']);
        Route::post('sales/{sale}/void', [SaleController::class, 'void']);
        Route::post('sales/{sale}/refund', [SaleController::class, 'refund']);
        Route::post('sales/{sale}/payments', [SaleController::class, 'addPayment']);
        Route::get('sales/{sale}/receipt', [SaleController::class, 'receipt']);
        Route::get('sales/{sale}/returns', [SaleController::class, 'returns']);
        Route::post('sales/{sale}/returns', [SaleController::class, 'returnItems']);

        // Pharmacy module
        Route::get('pharmacy/batches', [PharmacyController::class, 'batches']);
        Route::post('pharmacy/batches/{stockBatch}/write-off', [PharmacyController::class, 'writeOff']);
        Route::get('pharmacy/patient-history', [PharmacyController::class, 'patientHistory']);
        Route::post('sales/{sale}/prescription', [PharmacyController::class, 'uploadPrescription']);
        Route::get('sales/{sale}/prescription', [PharmacyController::class, 'showPrescription']);
        Route::get('sales/{sale}/labels', [PharmacyController::class, 'labels']);

        Route::get('pos-reports/daily-summary', [PosReportController::class, 'dailySummary'])
            ->middleware('permission:pos-reports.view');

        // Sales: Price Lists, Promotions, Quotations, Invoices, Customer Payments
        Route::apiResource('price-lists', PriceListController::class);
        Route::apiResource('price-lists.items', PriceListItemController::class);

        Route::apiResource('promotions', PromotionController::class);

        Route::apiResource('quotations', QuotationController::class);
        Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->middleware('permission:quotations.send');
        Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->middleware('permission:quotations.accept');
        Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->middleware('permission:quotations.reject');
        Route::post('quotations/{quotation}/convert-to-invoice', [QuotationController::class, 'convertToInvoice'])->middleware('permission:quotations.convert-to-invoice');
        Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf']);
        Route::post('quotations/{quotation}/email', [QuotationController::class, 'email']);

        Route::get('invoices/overdue', [InvoiceController::class, 'overdue']);
        Route::apiResource('invoices', InvoiceController::class);
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
        Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email']);
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->middleware('permission:invoices.send');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:invoices.cancel');

        Route::apiResource('customer-payments', CustomerPaymentController::class);

        // Accounting Reports & Dashboard
        Route::apiResource('accounting-periods', AccountingPeriodController::class);
        Route::post('accounting-periods/{accounting_period}/close', [AccountingPeriodController::class, 'close'])
            ->middleware('permission:accounting-periods.close');

        Route::middleware('permission:reports.view')->group(function () {
            Route::get('reports/trial-balance', [ReportController::class, 'trialBalance']);
            Route::get('reports/profit-and-loss', [ReportController::class, 'profitAndLoss']);
            Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet']);
            Route::get('reports/general-ledger', [ReportController::class, 'generalLedger']);
            Route::get('reports/cash-flow', [ReportController::class, 'cashFlow']);
            Route::get('reports/receivables', [ReportController::class, 'receivables']);
            Route::get('reports/payables', [ReportController::class, 'payables']);
            Route::get('reports/snapshots', [ReportController::class, 'snapshots']);
            Route::get('reports/center/{report}', [ReportsCenterController::class, 'show']);

            // Downloads of the same reports: ?format=csv|xlsx|pdf, same filters as the screen.
            Route::get('reports/trial-balance/export', [ReportController::class, 'trialBalanceExport']);
            Route::get('reports/profit-and-loss/export', [ReportController::class, 'profitAndLossExport']);
            Route::get('reports/balance-sheet/export', [ReportController::class, 'balanceSheetExport']);
            Route::get('reports/general-ledger/export', [ReportController::class, 'generalLedgerExport']);
            Route::get('reports/center/{report}/export', [ReportsCenterController::class, 'export']);
        });
        Route::post('reports/{type}/snapshot', [ReportController::class, 'snapshot'])
            ->middleware('permission:reports.snapshot');

        // CRM
        Route::prefix('crm')->group(function () {
            Route::apiResource('services', CrmServiceController::class)
                ->parameters(['services' => 'crm_service']);
            Route::post('services/{crm_service}/ensure-product', [CrmServiceController::class, 'ensureProduct']);

            Route::post('pipeline-stages/reorder', [CrmPipelineStageController::class, 'reorder'])
                ->middleware('permission:crm-pipeline-stages.reorder');
            Route::apiResource('pipeline-stages', CrmPipelineStageController::class)
                ->parameters(['pipeline-stages' => 'crm_pipeline_stage']);

            Route::apiResource('leads', CrmLeadController::class)
                ->parameters(['leads' => 'crm_lead']);
            Route::post('leads/{crm_lead}/convert', [CrmLeadController::class, 'convert'])
                ->middleware('permission:crm-leads.convert');
            Route::post('leads/{crm_lead}/services', [CrmLeadController::class, 'syncServices']);
            Route::get('leads/{crm_lead}/detail', [CrmLeadController::class, 'detail']);
            Route::post('leads/{crm_lead}/quotations', [CrmLeadController::class, 'createQuotation'])
                ->middleware('permission:quotations.create');

            Route::get('deals/kanban', [CrmDealController::class, 'kanban']);
            Route::apiResource('deals', CrmDealController::class)
                ->parameters(['deals' => 'crm_deal']);
            Route::patch('deals/{crm_deal}/stage', [CrmDealController::class, 'moveStage'])
                ->middleware('permission:crm-deals.move-stage');
            Route::post('deals/{crm_deal}/services', [CrmDealController::class, 'syncServices']);
            Route::get('deals/{crm_deal}/detail', [CrmDealController::class, 'detail']);
            Route::post('deals/{crm_deal}/quotations', [CrmDealController::class, 'createQuotation'])
                ->middleware('permission:quotations.create');

            Route::get('customers', [CrmCustomerController::class, 'index']);
            Route::get('customers/{customer}', [CrmCustomerController::class, 'show']);
            Route::get('customers/{customer}/service-statement', [CrmCustomerServiceController::class, 'serviceStatement']);
            Route::apiResource('customer-services', CrmCustomerServiceController::class)
                ->parameters(['customer-services' => 'crm_customer_service']);

            Route::get('account-assignments/current', [CrmAccountAssignmentController::class, 'current']);
            Route::apiResource('account-assignments', CrmAccountAssignmentController::class)
                ->parameters(['account-assignments' => 'crm_account_assignment']);
            Route::post('account-assignments/{crm_account_assignment}/unassign', [CrmAccountAssignmentController::class, 'unassign'])
                ->middleware('permission:crm-account-assignments.unassign');

            Route::apiResource('activities', CrmActivityController::class)
                ->parameters(['activities' => 'crm_activity']);
            Route::post('activities/{crm_activity}/resolve', [CrmActivityController::class, 'resolve'])
                ->middleware('permission:crm-activities.resolve');

            Route::middleware('permission:crm-reports.view')->group(function () {
                Route::get('reports/summary', [CrmReportController::class, 'summary']);
                Route::get('reports/staff', [CrmReportController::class, 'staff']);
                Route::get('reports/trends', [CrmReportController::class, 'trends']);
            });

            Route::get('meetings/{crm_meeting}/ics', [CrmMeetingController::class, 'ics']);
            Route::patch('meetings/{crm_meeting}/status', [CrmMeetingController::class, 'updateStatus']);
            Route::apiResource('meetings', CrmMeetingController::class)
                ->parameters(['meetings' => 'crm_meeting']);

            Route::get('emails', [CrmEmailController::class, 'index'])
                ->middleware('permission:crm-emails.view');
            Route::post('emails/send', [CrmEmailController::class, 'send'])
                ->middleware('permission:crm-emails.create');

            Route::post('quotations/{quotation}/send-to-contact', [CrmQuotationController::class, 'sendToContact']);

            // Marketing: booking pages, lead magnets, email campaigns, analytics.
            Route::get('booking-pages', [CrmBookingPageController::class, 'index'])->middleware('permission:crm-booking-pages.view');
            Route::post('booking-pages', [CrmBookingPageController::class, 'store'])->middleware('permission:crm-booking-pages.create');
            Route::put('booking-pages/{crm_booking_page}', [CrmBookingPageController::class, 'update'])->middleware('permission:crm-booking-pages.update');
            Route::delete('booking-pages/{crm_booking_page}', [CrmBookingPageController::class, 'destroy'])->middleware('permission:crm-booking-pages.delete');

            Route::get('lead-magnets', [CrmLeadMagnetController::class, 'index'])->middleware('permission:crm-lead-magnets.view');
            Route::post('lead-magnets', [CrmLeadMagnetController::class, 'store'])->middleware('permission:crm-lead-magnets.create');
            Route::post('lead-magnets/{crm_lead_magnet}', [CrmLeadMagnetController::class, 'update'])->middleware('permission:crm-lead-magnets.update');
            Route::delete('lead-magnets/{crm_lead_magnet}', [CrmLeadMagnetController::class, 'destroy'])->middleware('permission:crm-lead-magnets.delete');
            Route::get('lead-magnets/{crm_lead_magnet}/submissions', [CrmLeadMagnetController::class, 'submissions'])->middleware('permission:crm-lead-magnets.view');

            Route::middleware('permission:crm-campaigns.view')->group(function () {
                Route::get('campaigns', [CrmEmailCampaignController::class, 'index']);
                Route::get('campaigns/lead-sources', [CrmEmailCampaignController::class, 'leadSources']);
                Route::post('campaigns/audience-preview', [CrmEmailCampaignController::class, 'audiencePreview']);
                Route::get('campaigns/{crm_email_campaign}', [CrmEmailCampaignController::class, 'show']);
                Route::get('campaigns/{crm_email_campaign}/recipients', [CrmEmailCampaignController::class, 'recipients']);
            });
            Route::post('campaigns', [CrmEmailCampaignController::class, 'store'])->middleware('permission:crm-campaigns.create');
            Route::put('campaigns/{crm_email_campaign}', [CrmEmailCampaignController::class, 'update'])->middleware('permission:crm-campaigns.update');
            Route::delete('campaigns/{crm_email_campaign}', [CrmEmailCampaignController::class, 'destroy'])->middleware('permission:crm-campaigns.delete');
            Route::middleware('permission:crm-campaigns.send')->group(function () {
                Route::post('campaigns/{crm_email_campaign}/test', [CrmEmailCampaignController::class, 'sendTest']);
                Route::post('campaigns/{crm_email_campaign}/schedule', [CrmEmailCampaignController::class, 'schedule']);
                Route::post('campaigns/{crm_email_campaign}/cancel', [CrmEmailCampaignController::class, 'cancel']);
            });

            Route::get('reports/marketing', CrmMarketingReportController::class)->middleware('permission:crm-reports.view');
        });

        Route::get('dashboard/summary', [DashboardController::class, 'summary'])
            ->middleware('permission:dashboard.view');

        // Client-facing support tickets — auto-scoped to the caller's own company via
        // PlatformTicket's TenantModel/CompanyScope, same as every other tenant model.
        // The platform-staff side of the SAME table lives under /platform-admin/tickets.
        Route::middleware('permission:support-tickets.view')->group(function () {
            Route::get('support/tickets', [SupportTicketController::class, 'index']);
            Route::get('support/tickets/{ticket}', [SupportTicketController::class, 'show']);
        });
        Route::post('support/tickets', [SupportTicketController::class, 'store'])
            ->middleware('permission:support-tickets.create');
        Route::post('support/tickets/{ticket}/replies', [SupportTicketController::class, 'reply'])
            ->middleware('permission:support-tickets.reply');
    });

    // Platform Admin — Nile Hive staff only. Deliberately its own top-level group, NOT
    // nested inside the block above: no `company_active` check (platform staff must keep
    // managing a client while THAT client's company is suspended), and every route here
    // requires `platform_staff` (is_platform_staff=true) on top of the normal per-ability
    // `permission:platform-x.y` checks — see EnsurePlatformStaff's docblock for why this
    // is a dedicated middleware rather than reusing/widening CompanyScope.
    Route::prefix('platform-admin')->middleware(['auth:sanctum', 'platform_staff'])->group(function () {
        Route::middleware('permission:platform-clients.view')->group(function () {
            Route::get('clients', [PlatformClientController::class, 'index']);
            Route::get('modules', [PlatformClientController::class, 'modules']);
            Route::get('clients/{client}', [PlatformClientController::class, 'show']);
        });
        Route::post('clients', [PlatformClientController::class, 'store'])
            ->middleware('permission:platform-clients.create');
        Route::patch('clients/{client}', [PlatformClientController::class, 'update'])
            ->middleware('permission:platform-clients.update');
        Route::delete('clients/{client}', [PlatformClientController::class, 'destroy'])
            ->middleware('permission:platform-clients.delete');
        Route::patch('clients/{client}/suspend', [PlatformClientController::class, 'suspend'])
            ->middleware('permission:platform-clients.suspend');
        Route::patch('clients/{client}/activate', [PlatformClientController::class, 'activate'])
            ->middleware('permission:platform-clients.activate');

        Route::middleware('permission:platform-billing.view')->group(function () {
            Route::get('billing/summary', [PlatformBillingController::class, 'summary']);
        });
        Route::middleware('permission:platform-billing.create')->group(function () {
            Route::post('clients/{client}/quotations', [PlatformBillingController::class, 'storeQuotation']);
            Route::post('clients/{client}/invoices', [PlatformBillingController::class, 'storeInvoice']);
        });

        Route::middleware('permission:platform-tickets.view')->group(function () {
            Route::get('tickets', [PlatformTicketController::class, 'index']);
            Route::get('tickets/{ticket}', [PlatformTicketController::class, 'show']);
        });
        Route::middleware('permission:platform-tickets.manage')->group(function () {
            Route::patch('tickets/{ticket}', [PlatformTicketController::class, 'update']);
            Route::post('tickets/{ticket}/replies', [PlatformTicketController::class, 'reply']);
        });
    });
});
