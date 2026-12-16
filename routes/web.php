<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityMediaController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerMergeController;
use App\Http\Controllers\Admin\IndustryController;
use App\Http\Controllers\Admin\OpportunityLogController;
use App\Http\Controllers\Admin\PurchaseOrderLogController;
use App\Http\Controllers\Admin\SalesOrderLogController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\PurchaseOrderTemplateController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\WilayahController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerAddressController;
use App\Http\Controllers\CustomerContactController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerCategoryAnalyticController;
use App\Http\Controllers\CustomerDocumentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OpportunityController;
use App\Http\Controllers\OpportunityDocumentController;
use App\Http\Controllers\OpportunityEntertainmentController;
use App\Http\Controllers\OpportunityNoteController;
use App\Http\Controllers\OpportunityPurchaseOrderController;
use App\Http\Controllers\OpportunitySalesOrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\VendorStockController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\WilayahLookupController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// Autentikasi
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Aplikasi (butuh login)
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/dashboard/catalog-index', [DashboardController::class, 'catalogIndex'])
        ->middleware('role:superadmin')
        ->name('dashboard.catalog-index');
    Route::get('/dashboard/catalog', [DashboardController::class, 'catalog'])
        ->middleware('role:superadmin')
        ->name('dashboard.catalog');

    // Notifikasi
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::delete('/notifications/selected', [NotificationController::class, 'destroySelected'])->name('notifications.destroy-selected');
    Route::post('/notifications/dismiss-popups', [NotificationController::class, 'dismissPopups'])->name('notifications.dismiss-popups');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    // Pelanggan (data EspoCRM)
    Route::get('/customers/category-analytic', CustomerCategoryAnalyticController::class)->name('customers.category-analytic');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::get('/customers/name-options', [CustomerController::class, 'nameOptions'])->name('customers.name-options');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{id}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/customers/{id}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    Route::post('/customers/{account}/contacts', [CustomerContactController::class, 'store'])->name('customers.contacts.store');
    Route::put('/customers/{account}/contacts/{contact}', [CustomerContactController::class, 'update'])->name('customers.contacts.update');
    Route::post('/customers/{account}/addresses', [CustomerAddressController::class, 'store'])->name('customers.addresses.store');
    Route::put('/customers/{account}/addresses/{address}', [CustomerAddressController::class, 'update'])->name('customers.addresses.update');
    Route::delete('/customers/{account}/addresses/{address}', [CustomerAddressController::class, 'destroy'])->name('customers.addresses.destroy');
    Route::post('/customers/{account}/documents', [CustomerDocumentController::class, 'store'])->name('customers.documents.store');
    Route::get('/customers/{account}/documents/{document}/download', [CustomerDocumentController::class, 'download'])->name('customers.documents.download');
    Route::delete('/customers/{account}/documents/{document}', [CustomerDocumentController::class, 'destroy'])->name('customers.documents.destroy');

    // Komisi: Finance/Superadmin kelola semua; Sales lihat milik sendiri
    Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');
    Route::get('/commissions/{user}', [CommissionController::class, 'show'])->name('commissions.show');
    Route::get('/commissions/{user}/details/{section}', [CommissionController::class, 'detail'])->name('commissions.detail');
    Route::post('/commissions/{user}/expenses', [CommissionController::class, 'storeExpense'])->name('commissions.expenses.store');
    Route::get('/commissions/{user}/expenses/{expense}/download', [CommissionController::class, 'downloadExpense'])->name('commissions.expenses.download');
    Route::delete('/commissions/{user}/expenses/{expense}', [CommissionController::class, 'destroyExpense'])->name('commissions.expenses.destroy');
    Route::post('/commissions/{user}/entertainments/{entertainment}/approve', [CommissionController::class, 'approveEntertainment'])->name('commissions.entertainments.approve');

    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->name('expense-categories.index');
    Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
    Route::put('/expense-categories/{category}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
    Route::delete('/expense-categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy');

    // Lookup wilayah (DB; kecamatan lazy-sync dari API bila kosong)
    Route::get('/wilayah/provinces', [WilayahLookupController::class, 'provinces'])->name('wilayah.provinces');
    Route::get('/wilayah/regencies', [WilayahLookupController::class, 'regencies'])->name('wilayah.regencies');
    Route::get('/wilayah/districts', [WilayahLookupController::class, 'districts'])->name('wilayah.districts');

    // Contact persons (superadmin)
    Route::middleware('role:superadmin')->group(function () {
        Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
        Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::get('/contacts/{id}/edit', [ContactController::class, 'edit'])->name('contacts.edit');
        Route::put('/contacts/{id}', [ContactController::class, 'update'])->name('contacts.update');
    });

    // Lead
    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create');
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
    Route::post('/leads/reassign-customer', [LeadController::class, 'reassignCustomer'])->name('leads.reassign-customer');
    Route::get('/leads/{id}', [LeadController::class, 'show'])->name('leads.show');
    Route::get('/leads/{id}/edit', [LeadController::class, 'edit'])->name('leads.edit');
    Route::put('/leads/{id}', [LeadController::class, 'update'])->name('leads.update');
    Route::patch('/leads/{id}/quick', [LeadController::class, 'quickUpdate'])->name('leads.quick-update');

    // Opportunity / Deal (EspoCRM, dapat diedit)
    Route::get('/opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
    Route::get('/opportunities/account-receivable', [OpportunityController::class, 'accountReceivable'])->name('opportunities.account-receivable');
    Route::get('/opportunities/create', [OpportunityController::class, 'create'])->name('opportunities.create');
    Route::get('/opportunities/customer-addresses', [OpportunityController::class, 'customerAddresses'])->name('opportunities.customer-addresses');
    Route::get('/opportunities/products/template', [OpportunityController::class, 'downloadProductTemplate'])->name('opportunities.products.template');
    Route::post('/opportunities', [OpportunityController::class, 'store'])->name('opportunities.store');
    Route::get('/opportunities/{opportunity}', [OpportunityController::class, 'show'])->name('opportunities.show');
    Route::get('/opportunities/{opportunity}/edit', [OpportunityController::class, 'edit'])->name('opportunities.edit');
    Route::put('/opportunities/{opportunity}', [OpportunityController::class, 'update'])->name('opportunities.update');
    Route::patch('/opportunities/{opportunity}/stage', [OpportunityController::class, 'updateStage'])->name('opportunities.stage');
    Route::post('/opportunities/{opportunity}/discount/approve', [OpportunityController::class, 'approveDiscount'])->name('opportunities.discount.approve');
    Route::post('/opportunities/{opportunity}/discount/reject', [OpportunityController::class, 'rejectDiscount'])->name('opportunities.discount.reject');
    Route::post('/opportunities/{opportunity}/discount/revert', [OpportunityController::class, 'revertDiscount'])->name('opportunities.discount.revert');
    Route::post('/opportunities/{opportunity}/top/approve', [OpportunityController::class, 'approveTop'])->name('opportunities.top.approve');
    Route::post('/opportunities/{opportunity}/top/reject', [OpportunityController::class, 'rejectTop'])->name('opportunities.top.reject');
    Route::post('/opportunities/{opportunity}/margin/approve', [OpportunityController::class, 'approveMargin'])->name('opportunities.margin.approve');
    Route::post('/opportunities/{opportunity}/margin/reject', [OpportunityController::class, 'rejectMargin'])->name('opportunities.margin.reject');
    Route::delete('/opportunities/{opportunity}', [OpportunityController::class, 'destroy'])->name('opportunities.destroy');
    Route::post('/opportunities/{opportunity}/documents', [OpportunityDocumentController::class, 'store'])->name('opportunities.documents.store');
    Route::delete('/opportunities/{opportunity}/documents/{media}', [OpportunityDocumentController::class, 'destroy'])->name('opportunities.documents.destroy');
    Route::post('/opportunities/{opportunity}/notes', [OpportunityNoteController::class, 'store'])->name('opportunities.notes.store');
    Route::delete('/opportunities/{opportunity}/notes/{note}', [OpportunityNoteController::class, 'destroy'])->name('opportunities.notes.destroy');
    Route::post('/opportunities/{opportunity}/entertainments', [OpportunityEntertainmentController::class, 'store'])->name('opportunities.entertainments.store');
    Route::get('/opportunities/{opportunity}/entertainments/report', [OpportunityEntertainmentController::class, 'report'])->name('opportunities.entertainments.report');
    Route::post('/opportunities/{opportunity}/entertainments/{entertainment}/complete', [OpportunityEntertainmentController::class, 'complete'])->name('opportunities.entertainments.complete');
    Route::delete('/opportunities/{opportunity}/entertainments/{entertainment}', [OpportunityEntertainmentController::class, 'destroy'])->name('opportunities.entertainments.destroy');
    Route::get('/opportunities/{opportunity}/purchase-orders', [OpportunityPurchaseOrderController::class, 'index'])->name('opportunities.purchase-orders.index');
    Route::get('/opportunities/{opportunity}/purchase-orders/preview', [OpportunityPurchaseOrderController::class, 'preview'])->name('opportunities.purchase-orders.preview');
    Route::get('/opportunities/{opportunity}/purchase-orders/pdf', [OpportunityPurchaseOrderController::class, 'pdf'])->name('opportunities.purchase-orders.pdf');
    Route::get('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}/document', [OpportunityPurchaseOrderController::class, 'document'])->name('opportunities.purchase-orders.document');
    Route::post('/opportunities/{opportunity}/purchase-orders', [OpportunityPurchaseOrderController::class, 'store'])->name('opportunities.purchase-orders.store');
    Route::put('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}', [OpportunityPurchaseOrderController::class, 'update'])->name('opportunities.purchase-orders.update');
    Route::put('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}/sales-order', [OpportunityPurchaseOrderController::class, 'attachSalesOrder'])->name('opportunities.purchase-orders.attach-sales-order');
    Route::post('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}/approve', [OpportunityPurchaseOrderController::class, 'approve'])->name('opportunities.purchase-orders.approve');
    Route::post('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}/reject', [OpportunityPurchaseOrderController::class, 'reject'])->name('opportunities.purchase-orders.reject');
    Route::delete('/opportunities/{opportunity}/purchase-orders/{purchaseOrder}', [OpportunityPurchaseOrderController::class, 'destroy'])->name('opportunities.purchase-orders.destroy');
    Route::put('/opportunities/{opportunity}/shipping-cost', [OpportunityPurchaseOrderController::class, 'updateShipping'])->name('opportunities.shipping-cost.update');

    Route::get('/vendor-stocks', [VendorStockController::class, 'index'])->name('vendor-stocks.index');
    Route::get('/vendor-stocks/create', [VendorStockController::class, 'create'])->name('vendor-stocks.create');
    Route::post('/vendor-stocks', [VendorStockController::class, 'store'])->name('vendor-stocks.store');
    Route::get('/vendor-stocks/{vendorStock}/edit', [VendorStockController::class, 'edit'])->name('vendor-stocks.edit');
    Route::put('/vendor-stocks/{vendorStock}', [VendorStockController::class, 'update'])->name('vendor-stocks.update');
    Route::delete('/vendor-stocks/{vendorStock}', [VendorStockController::class, 'destroy'])->name('vendor-stocks.destroy');

    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/sales-orders', [OpportunitySalesOrderController::class, 'index'])->name('sales-orders.index');
    Route::get('/sales-orders/export', [OpportunitySalesOrderController::class, 'export'])->name('sales-orders.export');
    Route::get('/sales-orders/account-receivable', [OpportunitySalesOrderController::class, 'accountReceivable'])->name('sales-orders.account-receivable');
    Route::get('/opportunities/{opportunity}/sales-orders/create', [OpportunitySalesOrderController::class, 'create'])->name('opportunities.sales-orders.create');
    Route::get('/opportunities/{opportunity}/sales-orders/{salesOrder}/edit', [OpportunitySalesOrderController::class, 'edit'])->name('opportunities.sales-orders.edit')->whereNumber('salesOrder');
    Route::get('/opportunities/{opportunity}/sales-orders/{salesOrder}', [OpportunitySalesOrderController::class, 'show'])->name('opportunities.sales-orders.show')->whereNumber('salesOrder');
    Route::get('/opportunities/{opportunity}/sales-orders/{salesOrder}/preview', [OpportunitySalesOrderController::class, 'preview'])->name('opportunities.sales-orders.preview')->whereNumber('salesOrder');
    Route::get('/opportunities/{opportunity}/sales-orders/{salesOrder}/pdf', [OpportunitySalesOrderController::class, 'pdf'])->name('opportunities.sales-orders.pdf')->whereNumber('salesOrder');
    Route::put('/opportunities/{opportunity}/sales-orders/{salesOrder}', [OpportunitySalesOrderController::class, 'update'])->name('opportunities.sales-orders.update')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders/{salesOrder}/core', [OpportunitySalesOrderController::class, 'updateCore'])->name('opportunities.sales-orders.update-core')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders/{salesOrder}/owner', [OpportunitySalesOrderController::class, 'assignOwner'])->name('opportunities.sales-orders.owner')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders/{salesOrder}/cancel', [OpportunitySalesOrderController::class, 'requestCancel'])->name('opportunities.sales-orders.cancel')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders/{salesOrder}/cancel/approve', [OpportunitySalesOrderController::class, 'approveCancel'])->name('opportunities.sales-orders.cancel.approve')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders/{salesOrder}/cancel/reject', [OpportunitySalesOrderController::class, 'rejectCancel'])->name('opportunities.sales-orders.cancel.reject')->whereNumber('salesOrder');
    Route::delete('/opportunities/{opportunity}/sales-orders/{salesOrder}', [OpportunitySalesOrderController::class, 'destroy'])->name('opportunities.sales-orders.destroy')->whereNumber('salesOrder');
    Route::post('/opportunities/{opportunity}/sales-orders', [OpportunitySalesOrderController::class, 'store'])->name('opportunities.sales-orders.store');

    // Aktivitas & Task
    Route::post('/activities/vendor-pics', [ActivityController::class, 'storeVendorPic'])->name('activities.vendor-pics.store');
    Route::resource('activities', ActivityController::class)->except(['show']);
    Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');
    Route::patch('/activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
    Route::post('/activities/{activity}/approve', [ActivityController::class, 'approve'])->name('activities.approve');
    Route::post('/activities/{activity}/reject', [ActivityController::class, 'reject'])->name('activities.reject');
    Route::post('/activities/{activity}/media', [ActivityMediaController::class, 'store'])->name('activities.media.store');
    Route::delete('/activities/{activity}/media/{media}', [ActivityMediaController::class, 'destroy'])->name('activities.media.destroy');

    // Penawaran
    Route::get('/quotations/{quotation}/preview', [QuotationController::class, 'preview'])->name('quotations.preview');
    Route::get('/quotations/{quotation}/revisions/{revision}/preview', [QuotationController::class, 'previewRevision'])->name('quotations.revisions.preview');
    Route::get('/quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
    Route::patch('/quotations/{quotation}/status', [QuotationController::class, 'updateStatus'])->name('quotations.status');
    Route::post('/quotations/{quotation}/margin/approve', [QuotationController::class, 'approveMargin'])->name('quotations.margin.approve');
    Route::post('/quotations/{quotation}/margin/reject', [QuotationController::class, 'rejectMargin'])->name('quotations.margin.reject');
    Route::post('/quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');
    Route::resource('quotations', QuotationController::class);

    // Profil pengguna
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/signature', [ProfileController::class, 'uploadSignature'])->name('profile.signature.store');
    Route::delete('/profile/signature', [ProfileController::class, 'destroySignature'])->name('profile.signature.destroy');

    // Log SO & PO: Superadmin + Purchasing
    Route::middleware('role:superadmin,purchasing')->group(function () {
        Route::get('/sales-order-logs', [SalesOrderLogController::class, 'index'])->name('sales-order-logs.index');
        Route::get('/sales-order-logs/{log}', [SalesOrderLogController::class, 'show'])->name('sales-order-logs.show');
        Route::get('/purchase-order-logs', [PurchaseOrderLogController::class, 'index'])->name('purchase-order-logs.index');
        Route::get('/purchase-order-logs/{log}', [PurchaseOrderLogController::class, 'show'])->name('purchase-order-logs.show');
    });

    // Area administrator (Superadmin only)
    Route::middleware('role:superadmin')->group(function () {
        Route::get('/opportunity-logs', [OpportunityLogController::class, 'index'])->name('opportunity-logs.index');
        Route::get('/opportunity-logs/{log}', [OpportunityLogController::class, 'show'])->name('opportunity-logs.show');
        Route::get('/industries/export', [IndustryController::class, 'export'])->name('industries.export');
        Route::get('/industries/template', [IndustryController::class, 'template'])->name('industries.template');
        Route::post('/industries/import', [IndustryController::class, 'import'])->name('industries.import');
        Route::resource('industries', IndustryController::class)->except(['show']);
        Route::resource('templates', TemplateController::class);
        Route::resource('po-templates', PurchaseOrderTemplateController::class)
            ->parameters(['po-templates' => 'poTemplate']);
        Route::resource('users', UserController::class)->except(['show']);
        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::get('/settings/margin', [SettingController::class, 'editMargin'])->name('settings.margin.edit');
        Route::put('/settings/margin', [SettingController::class, 'updateMargin'])->name('settings.margin.update');
        Route::get('/settings/commission', [SettingController::class, 'editCommission'])->name('settings.commission.edit');
        Route::put('/settings/commission', [SettingController::class, 'updateCommission'])->name('settings.commission.update');
        Route::get('/settings/po', [SettingController::class, 'editPo'])->name('settings.po.edit');
        Route::put('/settings/po', [SettingController::class, 'updatePo'])->name('settings.po.update');
        Route::get('/settings/terms', [SettingController::class, 'editTerms'])->name('settings.terms.edit');
        Route::put('/settings/terms', [SettingController::class, 'updateTerms'])->name('settings.terms.update');
        Route::get('/settings/shipping', [SettingController::class, 'editShipping'])->name('settings.shipping.edit');
        Route::put('/settings/shipping', [SettingController::class, 'updateShipping'])->name('settings.shipping.update');
        Route::get('/settings/customer-merge', [CustomerMergeController::class, 'index'])->name('customer-merge.index');
        Route::get('/settings/customer-merge/{account}', [CustomerMergeController::class, 'show'])->name('customer-merge.show');
        Route::post('/settings/customer-merge/preview', [CustomerMergeController::class, 'preview'])->name('customer-merge.preview');
        Route::post('/settings/customer-merge', [CustomerMergeController::class, 'merge'])->name('customer-merge.merge');
        Route::get('/settings/wilayah', [WilayahController::class, 'index'])->name('settings.wilayah.index');
        Route::post('/settings/wilayah/sync', [WilayahController::class, 'sync'])->name('settings.wilayah.sync');
        Route::post('/settings/wilayah/districts/sync', [WilayahController::class, 'syncDistricts'])->name('settings.wilayah.districts.sync');
        Route::post('/settings/wilayah/provinces', [WilayahController::class, 'storeProvince'])->name('settings.wilayah.provinces.store');
        Route::post('/settings/wilayah/regencies', [WilayahController::class, 'storeRegency'])->name('settings.wilayah.regencies.store');
        Route::post('/settings/wilayah/districts', [WilayahController::class, 'storeDistrict'])->name('settings.wilayah.districts.store');
    });

    // Brand & Kategori: Superadmin + Product
    Route::middleware('role:superadmin,product')->group(function () {
        Route::get('/brands/export', [BrandController::class, 'export'])->name('brands.export');
        Route::get('/brands/template', [BrandController::class, 'template'])->name('brands.template');
        Route::post('/brands/import', [BrandController::class, 'import'])->name('brands.import');
        Route::post('/brands/quick', [BrandController::class, 'quickStore'])->name('brands.quick-store');
        Route::resource('brands', BrandController::class)->except(['show']);
        Route::get('/categories/export', [CategoryController::class, 'export'])->name('categories.export');
        Route::get('/categories/template', [CategoryController::class, 'template'])->name('categories.template');
        Route::post('/categories/import', [CategoryController::class, 'import'])->name('categories.import');
        Route::post('/categories/quick', [CategoryController::class, 'quickStore'])->name('categories.quick-store');
        Route::resource('categories', CategoryController::class)->except(['show']);
    });

    // Vendor master: Superadmin + Product + Purchasing
    Route::middleware('role:superadmin,product,purchasing')->group(function () {
        Route::get('/vendors/export', [VendorController::class, 'export'])->name('vendors.export');
        Route::get('/vendors/template', [VendorController::class, 'template'])->name('vendors.template');
        Route::post('/vendors/import', [VendorController::class, 'import'])->name('vendors.import');
        Route::post('/vendors/quick', [VendorController::class, 'quickStore'])->name('vendors.quick-store');
        Route::resource('vendors', VendorController::class)->except(['show']);
    });
});


Route::get('/clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('config:clear');
    Artisan::call('route:clear');
    Artisan::call('view:clear');
    return "Cache, config, route, and view cleared!";
});

Route::get('/optimize', function () {
    Artisan::call('optimize:clear');
    Artisan::call('optimize');
    return "Application optimized!";
});

Route::get('/storage-link', function () {
    Artisan::call('storage:link');
    return "Storage linked!";
});
