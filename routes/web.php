<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CompanySelectionController;
use App\Http\Controllers\CompanyAdministrationController;
use App\Http\Controllers\CompanyRoleController;
use App\Http\Controllers\CompanyGovernanceController;
use App\Http\Controllers\BulkExportController;
use App\Http\Middleware\EnforceCompanySessionLimit;
use App\Http\Controllers\AuditModuleController;
use App\Http\Controllers\CompanySystemSettingsController;
use App\Http\Controllers\BarcodeScannerApiController;
use App\Http\Controllers\CompanySystemOperationsController;
use App\Http\Controllers\CompanyHostConfigurationController;
use App\Http\Controllers\CompanyApprovalPolicyController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\CompanyNotificationController;
use App\Support\CompanyModuleCatalog;
use App\Http\Middleware\ApplyCompanyMailSettings;
use App\Http\Controllers\EftposProviderConnectionController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ForeignExchangeRateController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\CustomerPriceListController;
use App\Http\Controllers\MerchandisingCampaignController;
use App\Http\Controllers\SalesDispatchController;
use App\Http\Controllers\SalesDeliveryRunController;
use App\Http\Controllers\CustomerSalesReturnController;
use App\Http\Controllers\PosSessionController;
use App\Http\Controllers\PosEftposSettlementController;
use App\Http\Controllers\PosEftposReversalController;
use App\Http\Controllers\PosEftposReconciliationController;
use App\Http\Controllers\PosRefundController;
use App\Http\Controllers\GstSummaryController;
use App\Http\Controllers\GstReturnController;
use App\Http\Controllers\CustomerGstWithholdingCertificateController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\SupplierGstWithholdingController;
use App\Http\Controllers\CustomerReceiptController;
use App\Http\Controllers\CustomerCreditNoteController;
use App\Http\Controllers\CustomerDebitNoteController;
use App\Http\Controllers\CustomerRefundController;
use App\Http\Controllers\CustomerStatementController;
use App\Http\Controllers\CustomerReminderSettingsController;
use App\Http\Controllers\CustomerReminderHistoryController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\HumanResourcesController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ReportingController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\StockTransferReconciliationController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierInvoiceMatchingController;
use App\Http\Controllers\SupplierStockReturnController;
use App\Http\Controllers\ImportAssessmentController;
use App\Http\Controllers\SupplierCreditNoteController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseBinController;
use App\Http\Controllers\WarehouseReplenishmentController;
use App\Http\Middleware\AuditCompanyActivity;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\EnsureLicenseActive;
use App\Http\Middleware\EnsureCompanyPermission;
use App\Http\Middleware\ApprovalWorkflowMiddleware;
use App\Http\Controllers\LicenseRenewalController;
use App\Http\Controllers\CompanyHelpController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SandboxPreviewController;
use App\Http\Controllers\CommercialSetupController;

// One-time OVA first-boot commercial licence and PNG blueprint setup.
Route::get('/setup', [CommercialSetupController::class, 'index'])->name('installation.setup');
Route::post('/setup', [CommercialSetupController::class, 'store'])->middleware('throttle:5,1')->name('installation.setup.store');

// Dedicated Laravel-owned sandbox audience; distinct from demo and live-company authentication.
Route::post('/api/v1/sandbox/session', [SandboxPreviewController::class, 'login'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:5,1')->name('api.sandbox.session.issue');
Route::post('/api/v1/sandbox/provision', [\App\Http\Controllers\PortalSandboxProvisioningController::class, 'store'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:15,1')->name('api.sandbox.provision');
Route::get('/api/v1/sandbox/session', [SandboxPreviewController::class, 'introspect'])->middleware('throttle:60,1')->name('api.sandbox.session.introspect');
Route::delete('/api/v1/sandbox/session', [SandboxPreviewController::class, 'revoke'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:30,1')->name('api.sandbox.session.revoke');
Route::post('/api/v1/sandbox/password', [SandboxPreviewController::class, 'changePassword'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:5,1')->name('api.sandbox.password.change');
// Mobile barcode scanner API. Device requests use short-lived, revocable bearer credentials.
$scannerManagementMiddleware = [
    'auth', EnsureCompanyAccess::class, EnforceCompanySessionLimit::class,
    EnsureMfaVerified::class, EnsureLicenseActive::class,
];
Route::get('/api/v1/scanner/devices', [BarcodeScannerApiController::class, 'devices'])
    ->middleware([...$scannerManagementMiddleware, 'throttle:30,1'])->name('api.scanner.devices.index');
Route::post('/api/v1/scanner/devices', [BarcodeScannerApiController::class, 'issue'])
    ->middleware([...$scannerManagementMiddleware, 'throttle:10,1'])->name('api.scanner.devices.issue');
Route::delete('/api/v1/scanner/devices/{device}', [BarcodeScannerApiController::class, 'revoke'])
    ->middleware([...$scannerManagementMiddleware, 'throttle:10,1'])->whereNumber('device')->name('api.scanner.devices.revoke');
Route::get('/api/v1/scanner/barcodes/{barcode}', [BarcodeScannerApiController::class, 'lookup'])
    ->middleware('throttle:120,1')->where('barcode', '[A-Za-z0-9_-]+')->name('api.scanner.barcodes.lookup');
Route::post('/api/v1/scanner/stock-counts/{stockCount}/scans', [BarcodeScannerApiController::class, 'scan'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')->whereNumber('stockCount')->name('api.scanner.stock-counts.scan');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::post('/company/select', [CompanySelectionController::class, 'store'])->middleware('auth')->name('company.select');

Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::get('/mfa/challenge', [MfaController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/mfa/challenge', [MfaController::class, 'verifyChallenge'])->name('mfa.challenge.verify');
});

Route::post('/webhooks/notifications/{company}/delivery', [CompanyNotificationController::class, 'providerReceipt'])
    ->whereNumber('company')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('webhooks.notifications.delivery');

Route::post('/webhooks/eftpos/connections/{endpointKey}', [\App\Http\Controllers\PosEftposWebhookController::class, 'receiveConnection'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.eftpos.connection.receive');

Route::post('/webhooks/eftpos/{provider}/adapter', [\App\Http\Controllers\PosEftposWebhookController::class, 'receiveAdapted'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.eftpos.adapter.receive');

Route::post('/webhooks/eftpos/{provider}', [\App\Http\Controllers\PosEftposWebhookController::class, 'receive'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.eftpos.receive');

Route::middleware(['auth', EnsureCompanyAccess::class, EnsureMfaVerified::class])->get('/license/renewal', [LicenseRenewalController::class, 'show'])->name('license.renewal');

Route::middleware(['auth', EnsureCompanyAccess::class, EnsureMfaVerified::class])->get('/help', [CompanyHelpController::class, 'index'])->name('help.index');

Route::middleware(['auth', \App\Http\Middleware\CompanyRlsContext::class, EnsureCompanyAccess::class, EnforceCompanySessionLimit::class, EnsureMfaVerified::class, EnsureLicenseActive::class, ApplyCompanyMailSettings::class, EnsureCompanyPermission::class, ApprovalWorkflowMiddleware::class, AuditCompanyActivity::class])->group(function () {
    Route::get('/security/mfa', [MfaController::class, 'settings'])->name('mfa.settings');
    Route::post('/security/mfa/setup', [MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/security/mfa/confirm', [MfaController::class, 'confirm'])->name('mfa.confirm');
    Route::post('/security/mfa/disable', [MfaController::class, 'disable'])->name('mfa.disable');
    Route::get('/', [WorkspaceController::class, 'index'])->name('dashboard');
    Route::post('/workspace/favorites', [WorkspaceController::class, 'storeFavorite'])->name('workspace.favorites.store');
    Route::delete('/workspace/favorites/{favorite}', [WorkspaceController::class, 'destroyFavorite'])->whereNumber('favorite')->name('workspace.favorites.destroy');
    Route::get('/settings/eftpos-providers', [EftposProviderConnectionController::class, 'index'])->name('settings.eftpos-providers.index');
    Route::post('/settings/eftpos-providers', [EftposProviderConnectionController::class, 'store'])->name('settings.eftpos-providers.store');
    Route::patch('/settings/eftpos-providers/{connection}', [EftposProviderConnectionController::class, 'update'])->name('settings.eftpos-providers.update');
    Route::post('/settings/eftpos-providers/{connection}/rotate-endpoint', [EftposProviderConnectionController::class, 'rotateEndpoint'])->name('settings.eftpos-providers.rotate-endpoint');
    Route::post('/settings/eftpos-providers/{connection}/certify', [EftposProviderConnectionController::class, 'certify'])->name('settings.eftpos-providers.certify');

    Route::get('/company/scanner-devices', [BarcodeScannerApiController::class, 'managementPage'])->name('company.scanner-devices.index');
    Route::get('/company/system-settings', [CompanySystemSettingsController::class, 'index'])->name('company.system-settings.index');
    Route::post('/company/system-settings', [CompanySystemSettingsController::class, 'update'])->name('company.system-settings.update');
    Route::post('/company/system-settings/test-smtp', [CompanySystemSettingsController::class, 'testSmtp'])->name('company.system-settings.test-smtp');
    Route::get('/company/approval-policies', [CompanyApprovalPolicyController::class, 'index'])->name('company.approval-policies.index');
    Route::get('/company/organization-architecture', [CompanyOrganizationArchitectureController::class, 'index'])->name('company.organization-architecture.index');
    Route::post('/company/organization-architecture/draft', [CompanyOrganizationArchitectureController::class, 'save'])->name('company.organization-architecture.save');
    Route::post('/company/organization-architecture/validate', [CompanyOrganizationArchitectureController::class, 'validateGraph'])->name('company.organization-architecture.validate');
    Route::post('/company/organization-architecture/preview', [CompanyOrganizationArchitectureController::class, 'preview'])->name('company.organization-architecture.preview');
    Route::get('/company/organization-architecture/versions', [CompanyOrganizationArchitectureController::class, 'versions'])->name('company.organization-architecture.versions');
    Route::get('/company/organization-architecture/versions/{version}/diff', [CompanyOrganizationArchitectureController::class, 'versionDiff'])->whereNumber('version')->name('company.organization-architecture.versions.diff');
    Route::get('/company/organization-architecture/versions/{version}/restore-preview', [CompanyOrganizationArchitectureController::class, 'previewRestore'])->whereNumber('version')->name('company.organization-architecture.versions.restore-preview');
    Route::post('/company/organization-architecture/versions/{version}/restore', [CompanyOrganizationArchitectureController::class, 'restoreVersion'])->whereNumber('version')->name('company.organization-architecture.versions.restore');
    Route::post('/company/organization-architecture/publish', [CompanyOrganizationArchitectureController::class, 'publish'])->name('company.organization-architecture.publish');
    Route::post('/exports/bulk', [BulkExportController::class, 'export'])->name('exports.bulk');
    Route::get('/company/governance', [CompanyGovernanceController::class, 'index'])->name('company.governance.index');
    Route::post('/company/governance/custom-fields', [CompanyGovernanceController::class, 'requestCustomField'])->name('company.governance.custom-fields.request');
    Route::post('/company/governance/custom-fields/{customization}/decision', [CompanyGovernanceController::class, 'decideCustomField'])->whereNumber('customization')->name('company.governance.custom-fields.decide');
    Route::post('/company/governance/departments', [CompanyGovernanceController::class, 'storeDepartment'])->name('company.governance.departments.store');
    Route::patch('/company/governance/departments/{department}', [CompanyGovernanceController::class, 'updateDepartment'])->whereNumber('department')->name('company.governance.departments.update');
    Route::delete('/company/governance/departments/{department}', [CompanyGovernanceController::class, 'destroyDepartment'])->whereNumber('department')->name('company.governance.departments.destroy');
    Route::post('/company/governance/printers', [CompanyGovernanceController::class, 'storePrinter'])->name('company.governance.printers.store');
    Route::patch('/company/governance/printers/{printer}', [CompanyGovernanceController::class, 'updatePrinter'])->whereNumber('printer')->name('company.governance.printers.update');
    Route::delete('/company/governance/printers/{printer}', [CompanyGovernanceController::class, 'destroyPrinter'])->whereNumber('printer')->name('company.governance.printers.destroy');
    Route::put('/company/governance/sessions/{user}', [CompanyGovernanceController::class, 'saveSessionPolicy'])->whereNumber('user')->name('company.governance.sessions.update');
    Route::post('/company/governance/products/{product}/change-request', [CompanyGovernanceController::class, 'requestProductChange'])->whereNumber('product')->name('company.governance.products.request');
    Route::post('/company/governance/products/{change}/decision', [CompanyGovernanceController::class, 'decideProductChange'])->whereNumber('change')->name('company.governance.products.decide');
    Route::post('/company/governance/employees/{employee}/deletion-request', [CompanyGovernanceController::class, 'requestEmployeeDeletion'])->whereNumber('employee')->name('company.governance.employees.deletion.request');
    Route::post('/company/governance/employees/deletions/{deletion}/decision', [CompanyGovernanceController::class, 'decideEmployeeDeletion'])->whereNumber('deletion')->name('company.governance.employees.deletion.decide');
    Route::post('/hr/employees/{employee}/attachments', [CompanyGovernanceController::class, 'uploadEmployeeAttachment'])->whereNumber('employee')->name('hr.employees.attachments.store');
    Route::post('/records/{entityType}/{entityId}/attachments', [CompanyGovernanceController::class, 'uploadEntityAttachment'])->where('entityType', 'product|supplier|purchase-order|customer-invoice')->whereNumber('entityId')->name('records.attachments.store');
    Route::get('/hr/employee-attachments/{attachment}', [CompanyGovernanceController::class, 'downloadAttachment'])->whereNumber('attachment')->name('hr.employees.attachments.download');
    Route::get('/record-attachments/{attachment}', [CompanyGovernanceController::class, 'downloadAttachment'])->whereNumber('attachment')->name('records.attachments.download');
    Route::post('/company/approval-policies', [CompanyApprovalPolicyController::class, 'update'])->name('company.approval-policies.update');

    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::get('/approvals/{approval}', [ApprovalController::class, 'show'])->whereNumber('approval')->name('approvals.show');
    Route::get('/approvals/{approval}/attachments/{filename}', [ApprovalController::class, 'downloadAttachment'])->whereNumber('approval')->where('filename', '[A-Fa-f0-9-]{36}\\.enc')->name('approvals.attachments.download');
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])->whereNumber('approval')->name('approvals.approve');
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])->whereNumber('approval')->name('approvals.reject');
    Route::post('/approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])->whereNumber('approval')->name('approvals.cancel');
    Route::post('/approvals/{approval}/reverse', [ApprovalController::class, 'reverse'])->whereNumber('approval')->name('approvals.reverse');

    Route::get('/notifications', [CompanyNotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [CompanyNotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');
    Route::patch('/notifications/read-all', [CompanyNotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/company/system-operations/backup', [CompanySystemOperationsController::class, 'backup'])->name('company.system-operations.backup');
    Route::post('/company/system-operations/restore', [CompanySystemOperationsController::class, 'restore'])->name('company.system-operations.restore');
    Route::post('/company/system-operations/repair', [CompanySystemOperationsController::class, 'repair'])->name('company.system-operations.repair');
    Route::post('/company/system-operations/clear-cache', [CompanySystemOperationsController::class, 'clearCache'])->name('company.system-operations.clear-cache');
    Route::post('/company/system-operations/ping', [CompanySystemOperationsController::class, 'ping'])->name('company.system-operations.ping');
    Route::post('/company/system-operations/license/revalidate', [CompanySystemOperationsController::class, 'revalidateLicense'])->name('company.system-operations.license-revalidate');
    Route::get('/company/system-operations/host-config', [CompanyHostConfigurationController::class, 'download'])->name('company.system-operations.host-config');
    Route::get('/company/system-operations/schedule', [CompanySystemOperationsController::class, 'schedule'])->name('company.system-operations.schedule');
    Route::get('/company/system-operations/logs', [CompanySystemOperationsController::class, 'logs'])->name('company.system-operations.logs');

    Route::get('/audit', [AuditModuleController::class, 'index'])->name('audit.index');
    foreach (CompanyModuleCatalog::auditScopes() as $auditScope) {
        Route::get('/audit/' . $auditScope . '/export', [AuditModuleController::class, 'export'])
            ->defaults('scope', $auditScope)->name('audit.' . $auditScope . '.export');
        Route::get('/audit/' . $auditScope, [AuditModuleController::class, 'show'])
            ->defaults('scope', $auditScope)->name('audit.' . $auditScope);
    }

    Route::get('/company/roles', [CompanyRoleController::class, 'index'])->name('company.roles.index');
    Route::post('/company/roles', [CompanyRoleController::class, 'store'])->name('company.roles.store');
    Route::patch('/company/roles/{roleCode}', [CompanyRoleController::class, 'update'])->name('company.roles.update');
    Route::delete('/company/roles/{roleCode}', [CompanyRoleController::class, 'destroy'])->name('company.roles.destroy');
    Route::get('/company/users', [CompanyAdministrationController::class, 'index'])->name('company.users.index');
    Route::get('/company/users/archives', [CompanyAdministrationController::class, 'accountArchives'])->name('company.users.archives');
    Route::get('/company/users/archives/{archive}/download', [CompanyAdministrationController::class, 'downloadAccountArchive'])->whereNumber('archive')->name('company.users.archives.download');
    Route::post('/company/users/archives/{archive}/restore', [CompanyAdministrationController::class, 'restoreAccountArchive'])->whereNumber('archive')->name('company.users.archives.restore');
    Route::post('/company/users', [CompanyAdministrationController::class, 'createAccount'])->name('company.users.create');
    Route::patch('/company/users/{user}', [CompanyAdministrationController::class, 'updateMembership'])->name('company.users.update');
    Route::post('/company/users/{user}/resign-role', [CompanyAdministrationController::class, 'resignRole'])->whereNumber('user')->name('company.users.resign-role');
    Route::delete('/company/users/{user}', [CompanyAdministrationController::class, 'destroyAccount'])->whereNumber('user')->name('company.users.destroy');
    Route::patch('/company/users/{user}/permissions', [CompanyAdministrationController::class, 'updatePermissions'])->name('company.users.permissions');
    Route::delete('/company/invitations/{invitation}', [CompanyAdministrationController::class, 'revokeInvitation'])->name('company.invitations.revoke');
    Route::get('/company/audit', [CompanyAdministrationController::class, 'audit'])->name('company.audit');
    Route::get('/inventory/products', [ProductController::class, 'index'])->name('inventory.products.index');
    Route::post('/inventory/products', [ProductController::class, 'store'])->name('inventory.products.store');
    Route::patch('/inventory/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('inventory.products.update');
    Route::post('/inventory/products/{product}/barcodes/generate', [ProductController::class, 'generateBarcode'])->whereNumber('product')->name('inventory.products.barcodes.generate');
    Route::delete('/inventory/product-barcodes/{barcode}', [ProductController::class, 'deleteBarcode'])->whereNumber('barcode')->name('inventory.products.barcodes.destroy');
    Route::get('/inventory/warehouses', [WarehouseController::class, 'index'])->name('inventory.warehouses.index');
    Route::post('/inventory/warehouses', [WarehouseController::class, 'store'])->name('inventory.warehouses.store');
    Route::patch('/inventory/warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('inventory.warehouses.update');
    Route::get('/inventory/replenishment', [WarehouseReplenishmentController::class, 'index'])->name('inventory.replenishment.index');
    Route::post('/inventory/replenishment/levels', [WarehouseReplenishmentController::class, 'saveLevel'])->name('inventory.replenishment.levels');
    Route::post('/inventory/replenishment/purchase-order', [WarehouseReplenishmentController::class, 'createPurchaseOrder'])->name('inventory.replenishment.purchase-order');
    Route::post('/inventory/replenishment/transfer', [WarehouseReplenishmentController::class, 'createTransferFromReplenishment'])->name('inventory.replenishment.transfer');
    Route::get('/inventory/bins', [WarehouseBinController::class, 'index'])->name('inventory.bins.index');
    Route::get('/inventory/bins/balances.csv', [WarehouseBinController::class, 'exportBalances'])->name('inventory.bins.balances.export');
    Route::post('/inventory/bins', [WarehouseBinController::class, 'store'])->name('inventory.bins.store');
    Route::post('/inventory/bins/putaway', [WarehouseBinController::class, 'putaway'])->name('inventory.bins.putaway');
    Route::post('/inventory/bins/replenishment-rules', [WarehouseBinController::class, 'saveReplenishmentRule'])->name('inventory.bins.replenishment-rules.store');
    Route::post('/inventory/bins/replenishment-rules/{rule}/run', [WarehouseBinController::class, 'replenishBin'])->name('inventory.bins.replenishment-rules.run');
    Route::post('/inventory/bins/transfer', [WarehouseBinController::class, 'transfer'])->name('inventory.bins.transfer');
    Route::post('/inventory/bins/quarantine', [WarehouseBinController::class, 'quarantine'])->name('inventory.bins.quarantine');
    Route::post('/inventory/bins/quarantine/{case}/release', [WarehouseBinController::class, 'releaseQuarantine'])->name('inventory.bins.quarantine.release');
    Route::post('/inventory/bins/quarantine/{case}/dispose', [WarehouseBinController::class, 'disposeQuarantine'])->name('inventory.bins.quarantine.dispose');
    Route::post('/inventory/bins/cycle-counts', [WarehouseBinController::class, 'storeCycleCount'])->name('inventory.bins.cycle-counts.store');
    Route::post('/inventory/bins/cycle-counts/{count}/approve', [WarehouseBinController::class, 'approveCycleCount'])->name('inventory.bins.cycle-counts.approve');
    Route::get('/inventory/movements', [StockMovementController::class, 'index'])->name('inventory.movements.index');
    Route::get('/inventory/counts', [StockCountController::class, 'index'])->name('inventory.counts.index');
    Route::post('/inventory/counts', [StockCountController::class, 'store'])->name('inventory.counts.store');
    Route::post('/inventory/counts/{count}/submit', [StockCountController::class, 'submit'])->name('inventory.counts.submit');
    Route::post('/inventory/counts/{count}/approve', [StockCountController::class, 'approve'])->name('inventory.counts.approve');
    Route::post('/inventory/movements', [StockMovementController::class, 'store'])->name('inventory.movements.store');
    Route::post('/inventory/costing', [StockMovementController::class, 'updateValuationMethod'])->name('inventory.costing.update');
    Route::post('/inventory/transfers', [StockMovementController::class, 'transfer'])->name('inventory.movements.transfer');
    Route::post('/inventory/transfers/{transfer}/dispatch', [StockMovementController::class, 'dispatchTransfer'])->name('inventory.transfers.dispatch');
    Route::post('/inventory/transfers/{transfer}/receive', [StockMovementController::class, 'receiveTransfer'])->name('inventory.transfers.receive');
    Route::get('/inventory/transfers/reconciliation', [StockTransferReconciliationController::class, 'index'])->name('inventory.transfers.reconciliation');
    Route::get('/inventory/transfers/reconciliation.csv', [StockTransferReconciliationController::class, 'export'])->name('inventory.transfers.reconciliation.export');
    Route::get('/procurement/suppliers', [SupplierController::class, 'index'])->name('procurement.suppliers.index');
    Route::post('/procurement/suppliers', [SupplierController::class, 'store'])->name('procurement.suppliers.store');
    Route::get('/procurement/orders', [PurchaseOrderController::class, 'index'])->name('procurement.orders.index');
    Route::post('/procurement/orders', [PurchaseOrderController::class, 'store'])->name('procurement.orders.store');
    Route::post('/procurement/orders/{order}/submit', [PurchaseOrderController::class, 'submit'])->name('procurement.orders.submit');
    Route::post('/procurement/orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->name('procurement.orders.approve');
    Route::post('/procurement/orders/{order}/lines/{line}/receive', [PurchaseOrderController::class, 'receive'])->name('procurement.orders.receive');
    Route::get('/procurement/matching', [SupplierInvoiceMatchingController::class, 'index'])->name('procurement.matching.index');
    Route::get('/procurement/import-assessments', [ImportAssessmentController::class, 'index'])->name('procurement.import-assessments.index');
    Route::post('/procurement/import-assessments', [ImportAssessmentController::class, 'store'])->name('procurement.import-assessments.store');
    Route::get('/procurement/stock-returns', [SupplierStockReturnController::class, 'index'])->name('procurement.stock-returns.index');
    Route::post('/procurement/stock-returns', [SupplierStockReturnController::class, 'store'])->name('procurement.stock-returns.store');
    Route::post('/procurement/stock-returns/{return}/post', [SupplierStockReturnController::class, 'post'])->name('procurement.stock-returns.post');
    Route::post('/procurement/stock-returns/{return}/cancel', [SupplierStockReturnController::class, 'cancel'])->name('procurement.stock-returns.cancel');

    Route::post('/procurement/matching/{bill}', [SupplierInvoiceMatchingController::class, 'match'])->name('procurement.matching.match');
    Route::post('/procurement/matching/{bill}/approve', [SupplierInvoiceMatchingController::class, 'approve'])->name('procurement.matching.approve');

    Route::get('/hr', [HumanResourcesController::class, 'index'])->defaults('section', 'people')->name('hr.index');
    Route::get('/hr/leave', [HumanResourcesController::class, 'index'])->defaults('section', 'leave')->name('hr.leave.index');
    Route::get('/hr/attendance', [HumanResourcesController::class, 'index'])->defaults('section', 'attendance')->name('hr.attendance.index');
    Route::post('/hr/employees', [HumanResourcesController::class, 'storeEmployee'])->name('hr.employees.store');
    Route::patch('/hr/employees/{employee}', [HumanResourcesController::class, 'updateEmployee'])->whereNumber('employee')->name('hr.employees.update');

    Route::post('/hr/super-participation', [HumanResourcesController::class, 'setVoluntarySuperParticipation'])->name('hr.super-participation.store');
    Route::post('/hr/leave-types', [HumanResourcesController::class, 'storeLeaveType'])->name('hr.leave-types.store');
    Route::post('/hr/leave', [HumanResourcesController::class, 'storeLeave'])->name('hr.leave.store');
    Route::post('/hr/leave/{leave}/decision', [HumanResourcesController::class, 'decideLeave'])->name('hr.leave.decision');
    Route::post('/hr/attendance', [HumanResourcesController::class, 'storeAttendance'])->name('hr.attendance.store');
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finance/eftpos-reconciliation', [PosEftposReconciliationController::class, 'index'])->name('finance.eftpos-reconciliation.index');
    Route::get('/finance/eftpos-reconciliation.csv', [PosEftposReconciliationController::class, 'export'])->name('finance.eftpos-reconciliation.export');
    Route::get('/finance/fx-rates', [ForeignExchangeRateController::class, 'index'])->name('finance.fx-rates.index');
    Route::post('/finance/fx-rates', [ForeignExchangeRateController::class, 'store'])->name('finance.fx-rates.store');
    Route::post('/finance/fx-rates/{rate}/approve', [ForeignExchangeRateController::class, 'approve'])->name('finance.fx-rates.approve');
    Route::post('/finance/tax-settings', [FinanceController::class, 'storeGstSettings'])->name('finance.tax-settings');
    Route::get('/finance/gst-summary', [GstSummaryController::class, 'index'])->name('finance.gst-summary');
    Route::get('/finance/gst-withholding-certificates', [CustomerGstWithholdingCertificateController::class, 'index'])->name('finance.gst-withholding.index');
    Route::post('/finance/gst-withholding-certificates', [CustomerGstWithholdingCertificateController::class, 'store'])->name('finance.gst-withholding.store');
    Route::post('/finance/gst-withholding-certificates/{certificate}/verify', [CustomerGstWithholdingCertificateController::class, 'verify'])->name('finance.gst-withholding.verify');
    Route::post('/finance/gst-withholding-certificates/{certificate}/reverse', [CustomerGstWithholdingCertificateController::class, 'reverse'])->name('finance.gst-withholding.reverse');
    Route::get('/finance/gst-returns', [GstReturnController::class, 'index'])->name('finance.gst-returns.index');
    Route::post('/finance/gst-returns', [GstReturnController::class, 'store'])->name('finance.gst-returns.store');
    Route::post('/finance/gst-returns/{gstReturn}/approve', [GstReturnController::class, 'approve'])->name('finance.gst-returns.approve');
    Route::post('/finance/gst-returns/{gstReturn}/file', [GstReturnController::class, 'file'])->name('finance.gst-returns.file');
    Route::get('/finance/gst-returns/{gstReturn}/schedule.csv', [GstReturnController::class, 'export'])->name('finance.gst-returns.export');

    Route::post('/finance/customers', [FinanceController::class, 'storeCustomer'])->name('finance.customers.store');
    Route::post('/finance/journals', [FinanceController::class, 'storeJournal'])->name('finance.journals.store');
    Route::post('/finance/journals/{journal}/post', [FinanceController::class, 'postJournal'])->name('finance.journals.post');
    Route::post('/finance/bills', [FinanceController::class, 'storeSupplierBill'])->name('finance.bills.store');
    Route::post('/finance/bills/{bill}/post', [FinanceController::class, 'postSupplierBill'])->name('finance.bills.post');
    Route::post('/finance/invoices', [FinanceController::class, 'storeInvoice'])->name('finance.invoices.store');
    Route::post('/finance/invoices/{invoice}/post', [FinanceController::class, 'postInvoice'])->name('finance.invoices.post');
    Route::get('/finance/customers/{customer}/statement.csv', [CustomerStatementController::class, 'download'])->name('finance.customers.statement');
    Route::get('/finance/customers/{customer}/statement.pdf', [CustomerStatementController::class, 'pdf'])->name('finance.customers.statement.pdf');
    Route::post('/finance/customers/{customer}/statement/email', [CustomerStatementController::class, 'email'])->name('finance.customers.statement.email');
    Route::get('/finance/customers/{customer}/statement/deliveries', [CustomerStatementController::class, 'history'])->name('finance.customers.statement.history');
    Route::patch('/finance/customers/{customer}/reminders', [CustomerReminderSettingsController::class, 'update'])->name('finance.customers.reminders.update');
    Route::get('/finance/customer-reminders', [CustomerReminderHistoryController::class, 'index'])->name('finance.customer-reminders.index');
    Route::get('/finance/payments', [SupplierPaymentController::class, 'index'])->name('finance.payments.index');
    Route::post('/finance/payments', [SupplierPaymentController::class, 'store'])->name('finance.payments.store');
    Route::post('/finance/payments/{payment}/post', [SupplierPaymentController::class, 'post'])->name('finance.payments.post');
    Route::post('/finance/payments/{payment}/cancel', [SupplierPaymentController::class, 'cancel'])->name('finance.payments.cancel');
    Route::get('/finance/section-65a', [SupplierGstWithholdingController::class, 'index'])->name('finance.section65a.index');
    Route::post('/finance/section-65a/notices', [SupplierGstWithholdingController::class, 'storeNotice'])->name('finance.section65a.notices.store');
    Route::post('/finance/section-65a/notices/{notice}/activate', [SupplierGstWithholdingController::class, 'activate'])->name('finance.section65a.notices.activate');
    Route::post('/finance/section-65a/notices/{notice}/revoke', [SupplierGstWithholdingController::class, 'revoke'])->name('finance.section65a.notices.revoke');
    Route::get('/finance/section-65a/notices/{notice}/document', [SupplierGstWithholdingController::class, 'downloadNoticeDocument'])->name('finance.section65a.notices.document');
    Route::get('/finance/section-65a/notices/{notice}/revocation-document', [SupplierGstWithholdingController::class, 'downloadRevocationDocument'])->name('finance.section65a.notices.revocation-document');

    Route::post('/finance/section-65a/remittances', [SupplierGstWithholdingController::class, 'storeRemittance'])->name('finance.section65a.remittances.store');
    Route::post('/finance/section-65a/remittances/{remittance}/post', [SupplierGstWithholdingController::class, 'postRemittance'])->name('finance.section65a.remittances.post');
    Route::post('/finance/section-65a/remittances/{remittance}/cancel', [SupplierGstWithholdingController::class, 'cancelRemittance'])->name('finance.section65a.remittances.cancel');
    Route::post('/finance/section-65a/remittances/{remittance}/supplier-advice', [SupplierGstWithholdingController::class, 'markSupplierAdvised'])->name('finance.section65a.remittances.advice');
    Route::get('/finance/section-65a/remittances/{remittance}/supplier-listing.csv', [SupplierGstWithholdingController::class, 'exportSupplierListing'])->name('finance.section65a.remittances.export');

    Route::get('/finance/supplier-credit-notes', [SupplierCreditNoteController::class, 'index'])->name('finance.supplier-credit-notes.index');
    Route::post('/finance/supplier-credit-notes', [SupplierCreditNoteController::class, 'store'])->name('finance.supplier-credit-notes.store');
    Route::post('/finance/supplier-credit-notes/{creditNote}/post', [SupplierCreditNoteController::class, 'post'])->name('finance.supplier-credit-notes.post');
    Route::post('/finance/supplier-credit-notes/{creditNote}/cancel', [SupplierCreditNoteController::class, 'cancel'])->name('finance.supplier-credit-notes.cancel');

    Route::get('/finance/credit-notes', [CustomerCreditNoteController::class, 'index'])->name('finance.credit-notes.index');
    Route::post('/finance/credit-notes', [CustomerCreditNoteController::class, 'store'])->name('finance.credit-notes.store');
    Route::post('/finance/credit-notes/{creditNote}/post', [CustomerCreditNoteController::class, 'post'])->name('finance.credit-notes.post');
    Route::post('/finance/credit-notes/{creditNote}/cancel', [CustomerCreditNoteController::class, 'cancel'])->name('finance.credit-notes.cancel');
    Route::get('/finance/debit-notes', [CustomerDebitNoteController::class, 'index'])->name('finance.debit-notes.index');
    Route::post('/finance/debit-notes', [CustomerDebitNoteController::class, 'store'])->name('finance.debit-notes.store');
    Route::post('/finance/debit-notes/{debitNote}/post', [CustomerDebitNoteController::class, 'post'])->name('finance.debit-notes.post');
    Route::post('/finance/debit-notes/{debitNote}/cancel', [CustomerDebitNoteController::class, 'cancel'])->name('finance.debit-notes.cancel');
    Route::get('/finance/refunds', [CustomerRefundController::class, 'index'])->name('finance.refunds.index');
    Route::post('/finance/refunds', [CustomerRefundController::class, 'store'])->name('finance.refunds.store');
    Route::post('/finance/refunds/{refund}/post', [CustomerRefundController::class, 'post'])->name('finance.refunds.post');
    Route::post('/finance/refunds/{refund}/cancel', [CustomerRefundController::class, 'cancel'])->name('finance.refunds.cancel');

    Route::get('/sales/pos', [PosSessionController::class, 'index'])->name('sales.pos.index');
    Route::post('/sales/pos/sessions', [PosSessionController::class, 'open'])->name('sales.pos.open');
    Route::post('/sales/pos/sessions/{session}/sales', [PosSessionController::class, 'sale'])->name('sales.pos.sale');
    Route::post('/sales/pos/sessions/{session}/close', [PosSessionController::class, 'close'])->name('sales.pos.close');
    Route::post('/sales/pos/eftpos-reversals', [PosEftposReversalController::class, 'store'])->name('sales.pos.eftpos-reversals.store');
    Route::post('/sales/pos/eftpos-reversals/{case}/post', [PosEftposReversalController::class, 'post'])->name('sales.pos.eftpos-reversals.post');
    Route::post('/sales/pos/eftpos-reversals/{case}/cancel', [PosEftposReversalController::class, 'cancel'])->name('sales.pos.eftpos-reversals.cancel');
    Route::post('/sales/pos/eftpos-settlements', [PosEftposSettlementController::class, 'store'])->name('sales.pos.eftpos-settlements.store');
    Route::post('/sales/pos/eftpos-settlements/{settlement}/post', [PosEftposSettlementController::class, 'post'])->name('sales.pos.eftpos-settlements.post');
    Route::post('/sales/pos/eftpos-settlements/{settlement}/cancel', [PosEftposSettlementController::class, 'cancel'])->name('sales.pos.eftpos-settlements.cancel');
    Route::post('/sales/pos/sessions/{session}/refunds', [PosRefundController::class, 'storeRefund'])->name('sales.pos.refunds.store');
    Route::post('/sales/pos/refunds/{refund}/post', [PosRefundController::class, 'postRefund'])->name('sales.pos.refunds.post');
    Route::post('/sales/pos/refunds/{refund}/cancel', [PosRefundController::class, 'cancelRefund'])->name('sales.pos.refunds.cancel');
    Route::post('/sales/pos/sessions/{session}/voids', [PosRefundController::class, 'storeVoid'])->name('sales.pos.voids.store');
    Route::post('/sales/pos/voids/{void}/post', [PosRefundController::class, 'postVoid'])->name('sales.pos.voids.post');
    Route::post('/sales/pos/voids/{void}/cancel', [PosRefundController::class, 'cancelVoid'])->name('sales.pos.voids.cancel');

    Route::get('/sales/returns', [CustomerSalesReturnController::class, 'index'])->name('sales.returns.index');
    Route::post('/sales/returns', [CustomerSalesReturnController::class, 'store'])->name('sales.returns.store');
    Route::post('/sales/returns/{salesReturn}/post', [CustomerSalesReturnController::class, 'post'])->name('sales.returns.post');
    Route::post('/sales/returns/{salesReturn}/cancel', [CustomerSalesReturnController::class, 'cancel'])->name('sales.returns.cancel');
    Route::get('/sales/delivery-runs', [SalesDeliveryRunController::class, 'index'])->name('sales.delivery-runs.index');
    Route::post('/sales/delivery-runs', [SalesDeliveryRunController::class, 'store'])->name('sales.delivery-runs.store');
    Route::post('/sales/delivery-runs/{run}/start', [SalesDeliveryRunController::class, 'start'])->name('sales.delivery-runs.start');
    Route::post('/sales/delivery-runs/{run}/complete', [SalesDeliveryRunController::class, 'complete'])->name('sales.delivery-runs.complete');
    Route::post('/sales/delivery-runs/{run}/cancel', [SalesDeliveryRunController::class, 'cancel'])->name('sales.delivery-runs.cancel');
    Route::post('/sales/delivery-runs/{run}/stops/{stop}/arrive', [SalesDeliveryRunController::class, 'arrive'])->name('sales.delivery-runs.stops.arrive');
    Route::post('/sales/delivery-runs/{run}/stops/{stop}/fail', [SalesDeliveryRunController::class, 'fail'])->name('sales.delivery-runs.stops.fail');
    Route::get('/sales/delivery-runs/{run}/sheet', [SalesDeliveryRunController::class, 'sheet'])->name('sales.delivery-runs.sheet');
    Route::get('/merchandising/campaigns', [MerchandisingCampaignController::class, 'index'])->name('merchandising.campaigns.index');
    Route::post('/merchandising/campaigns', [MerchandisingCampaignController::class, 'store'])->name('merchandising.campaigns.store');
    Route::get('/merchandising/campaigns/{campaign}/edit', [MerchandisingCampaignController::class, 'edit'])->whereNumber('campaign')->name('merchandising.campaigns.edit');
    Route::post('/merchandising/campaigns/{campaign}/cancel', [MerchandisingCampaignController::class, 'cancel'])->whereNumber('campaign')->name('merchandising.campaigns.cancel');
    Route::delete('/merchandising/campaigns/{campaign}', [MerchandisingCampaignController::class, 'destroy'])->whereNumber('campaign')->name('merchandising.campaigns.destroy');
    Route::put('/merchandising/campaigns/{campaign}', [MerchandisingCampaignController::class, 'update'])->whereNumber('campaign')->name('merchandising.campaigns.update');
    Route::post('/merchandising/campaigns/{campaign}/submit', [MerchandisingCampaignController::class, 'submit'])->whereNumber('campaign')->name('merchandising.campaigns.submit');
    Route::post('/merchandising/campaigns/{campaign}/approve', [MerchandisingCampaignController::class, 'approve'])->whereNumber('campaign')->name('merchandising.campaigns.approve');
    Route::post('/merchandising/campaigns/{campaign}/reject', [MerchandisingCampaignController::class, 'reject'])->whereNumber('campaign')->name('merchandising.campaigns.reject');
    Route::post('/merchandising/campaigns/{campaign}/activate', [MerchandisingCampaignController::class, 'activate'])->whereNumber('campaign')->name('merchandising.campaigns.activate');
    Route::post('/merchandising/campaigns/{campaign}/complete', [MerchandisingCampaignController::class, 'complete'])->whereNumber('campaign')->name('merchandising.campaigns.complete');

    Route::get('/sales/orders', [SalesOrderController::class, 'index'])->name('sales.orders.index');
    Route::get('/sales/orders/backorders.csv', [SalesOrderController::class, 'exportBackorders'])->name('sales.orders.backorders.export');
    Route::get('/sales/price-lists', [CustomerPriceListController::class, 'index'])->name('sales.price-lists.index');
    Route::post('/sales/price-lists', [CustomerPriceListController::class, 'store'])->name('sales.price-lists.store');
    Route::post('/sales/price-lists/items', [CustomerPriceListController::class, 'setItem'])->name('sales.price-lists.items');
    Route::post('/sales/price-lists/customers/{customer}/assign', [CustomerPriceListController::class, 'assign'])->name('sales.price-lists.assign');
    Route::post('/sales/orders', [SalesOrderController::class, 'store'])->name('sales.orders.store');
    Route::post('/sales/orders/{order}/approve', [SalesOrderController::class, 'approve'])->name('sales.orders.approve');
    Route::post('/sales/orders/{order}/fulfill', [SalesOrderController::class, 'fulfill'])->name('sales.orders.fulfill');
    Route::post('/sales/orders/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('sales.orders.cancel');
    Route::post('/sales/orders/{order}/dispatches', [SalesDispatchController::class, 'store'])->name('sales.dispatches.store');
    Route::get('/sales/dispatches/{dispatch}/pick-list.csv', [SalesDispatchController::class, 'exportPickList'])->name('sales.dispatches.pick-list.export');
    Route::post('/sales/dispatches/{dispatch}/variances', [SalesDispatchController::class, 'reportVariance'])->name('sales.dispatches.variances.store');
    Route::post('/sales/dispatch-variances/{variance}/approve', [SalesDispatchController::class, 'approveVariance'])->name('sales.dispatches.variances.approve');
    Route::post('/sales/dispatch-variances/{variance}/reject', [SalesDispatchController::class, 'rejectVariance'])->name('sales.dispatches.variances.reject');
    Route::post('/sales/dispatches/{dispatch}/scans', [SalesDispatchController::class, 'scan'])->name('sales.dispatches.scan');
    Route::post('/sales/dispatches/{dispatch}/dispatch', [SalesDispatchController::class, 'dispatch'])->name('sales.dispatches.dispatch');
    Route::post('/sales/dispatches/{dispatch}/cancel', [SalesDispatchController::class, 'cancel'])->name('sales.dispatches.cancel');
    Route::post('/sales/dispatches/{dispatch}/pod', [SalesDispatchController::class, 'pod'])->name('sales.dispatches.pod');
    Route::get('/sales/dispatches/{dispatch}/pod-evidence/{attachment}', [SalesDispatchController::class, 'downloadPodAttachment'])->name('sales.dispatches.pod-evidence');
    Route::get('/finance/receipts', [CustomerReceiptController::class, 'index'])->name('finance.receipts.index');
    Route::post('/finance/receipts', [CustomerReceiptController::class, 'store'])->name('finance.receipts.store');
    Route::post('/finance/receipts/{receipt}/post', [CustomerReceiptController::class, 'post'])->name('finance.receipts.post');
    Route::post('/finance/receipts/{receipt}/cancel', [CustomerReceiptController::class, 'cancel'])->name('finance.receipts.cancel');
    Route::post('/finance/receipts/{receipt}/allocate-advance', [CustomerReceiptController::class, 'allocateAdvance'])->name('finance.receipts.allocate-advance');
    Route::post('/finance/receipts/{receipt}/reverse', [CustomerReceiptController::class, 'reverse'])->name('finance.receipts.reverse');
    Route::post('/finance/bank-accounts', [FinanceController::class, 'storeBankAccount'])->name('finance.bank-accounts.store');
    Route::post('/finance/bank-transactions', [FinanceController::class, 'storeBankTransaction'])->name('finance.bank-transactions.store');
    Route::post('/finance/bank-accounts/{bankAccount}/reconcile', [FinanceController::class, 'reconcile'])->name('finance.bank-accounts.reconcile');
    Route::get('/reports', [ReportingController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportingController::class, 'export'])->name('reports.export');
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('/payroll', [PayrollController::class, 'store'])->name('payroll.store');
    Route::post('/payroll/{run}/approve', [PayrollController::class, 'approve'])->name('payroll.approve');
    Route::get('/payroll/payslips/{line}', [PayrollController::class, 'payslip'])->name('payroll.payslip');
});

/*
|--------------------------------------------------------------------------
| Public commercial blueprint catalogue
|--------------------------------------------------------------------------
| Blueprint definitions contain no tenant data or credentials. The catalogue
| is intentionally read-only here; tenant creation and compilation remain
| protected application workflows.
*/
Route::get('/api/v1/blueprints', [\App\Http\Controllers\Api\V1\IndustryBlueprintController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('api.v1.blueprints.index');
Route::post('/api/v1/blueprints/validate', [\App\Http\Controllers\Api\V1\IndustryBlueprintController::class, 'validateBlueprint'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('api.v1.blueprints.validate');
Route::get('/api/v1/blueprints/{code}', [\App\Http\Controllers\Api\V1\IndustryBlueprintController::class, 'show'])
    ->where('code', '[A-Z0-9_]+')
    ->middleware('throttle:60,1')
    ->name('api.v1.blueprints.show');
