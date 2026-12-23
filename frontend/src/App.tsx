import { BrowserRouter, Navigate, Outlet, Route, Routes } from 'react-router-dom'

import { navConfig } from '@/nav/nav-config'
import { AppLayout } from '@/components/layout/AppLayout'
import { PosLayout } from '@/components/layout/PosLayout'
import { ProtectedRoute } from '@/routes/ProtectedRoute'
import { PortalProtectedRoute } from '@/routes/PortalProtectedRoute'
import { PortalShell } from '@/components/portal/PortalShell'
import { LoginPage } from '@/pages/LoginPage'
import { TermsPage } from '@/pages/TermsPage'
import { AccountBlockedPage } from '@/pages/AccountBlockedPage'
import { ReceiptVerifyPage } from '@/pages/ReceiptVerifyPage'
import { PortalLoginPage } from '@/pages/portal/PortalLoginPage'
import { PortalDashboardPage } from '@/pages/portal/PortalDashboardPage'
import { PortalClockPage } from '@/pages/portal/PortalClockPage'
import { PortalLeavePage } from '@/pages/portal/PortalLeavePage'
import { DashboardPage } from '@/pages/DashboardPage'
import { NotificationsPage } from '@/pages/NotificationsPage'
import { ComingSoonPage } from '@/pages/ComingSoonPage'
import { SectionLandingPage } from '@/pages/SectionLandingPage'

import { CustomersListPage } from '@/pages/customers/CustomersListPage'
import { CustomerStatementPage } from '@/pages/customers/CustomerStatementPage'
import { CrmDashboardPage } from '@/pages/crm/CrmDashboardPage'
import { CrmLeadsListPage } from '@/pages/crm/CrmLeadsListPage'
import { CrmLeadDetailPage } from '@/pages/crm/CrmLeadDetailPage'
import { CrmPipelinePage } from '@/pages/crm/CrmPipelinePage'
import { CrmDealDetailPage } from '@/pages/crm/CrmDealDetailPage'
import { CrmCustomersListPage } from '@/pages/crm/CrmCustomersListPage'
import { CrmServicesListPage } from '@/pages/crm/CrmServicesListPage'
import { CrmStaffListPage } from '@/pages/crm/CrmStaffListPage'
import { CrmStaffDetailPage } from '@/pages/crm/CrmStaffDetailPage'
import { CrmReportsPage } from '@/pages/crm/CrmReportsPage'
import { CrmEmailsPage } from '@/pages/crm/CrmEmailsPage'
import { CrmCalendarPage } from '@/pages/crm/CrmCalendarPage'
import { CrmCampaignsPage } from '@/pages/crm/CrmCampaignsPage'
import { CrmCampaignDetailPage } from '@/pages/crm/CrmCampaignDetailPage'
import { CrmLeadMagnetsPage } from '@/pages/crm/CrmLeadMagnetsPage'
import { CrmAnalyticsPage } from '@/pages/crm/CrmAnalyticsPage'
import { PublicBookingPage, UnsubscribePage } from '@/pages/public/PublicCrmPages'
import { PublicLeadMagnetPage } from '@/pages/public/PublicLeadMagnetPage'
import { PosTerminalPage } from '@/pages/pos/PosTerminalPage'
import { ReceiptsListPage } from '@/pages/receipts/ReceiptsListPage'
import { InvoicesListPage } from '@/pages/invoices/InvoicesListPage'
import { InvoiceFormPage } from '@/pages/invoices/InvoiceFormPage'
import { InvoiceDetailPage } from '@/pages/invoices/InvoiceDetailPage'
import { QuotationsListPage } from '@/pages/quotations/QuotationsListPage'
import { QuotationFormPage } from '@/pages/quotations/QuotationFormPage'
import { QuotationDetailPage } from '@/pages/quotations/QuotationDetailPage'

import { ProductsListPage } from '@/pages/inventory/ProductsListPage'
import { ProductDetailPage } from '@/pages/inventory/ProductDetailPage'
import { ProductFormPage } from '@/pages/inventory/ProductFormPage'
import { CategoriesPage } from '@/pages/inventory/CategoriesPage'
import { UnitsOfMeasurePage } from '@/pages/inventory/UnitsOfMeasurePage'
import { WarehousesPage } from '@/pages/inventory/WarehousesPage'
import { StockTransfersListPage } from '@/pages/inventory/StockTransfersListPage'
import { StockTransferDetailPage } from '@/pages/inventory/StockTransferDetailPage'
import { StockAdjustmentsListPage } from '@/pages/inventory/StockAdjustmentsListPage'
import { StockAdjustmentDetailPage } from '@/pages/inventory/StockAdjustmentDetailPage'
import { ExpiryBatchesPage } from '@/pages/pharmacy/ExpiryBatchesPage'

import { SuppliersListPage } from '@/pages/procurement/SuppliersListPage'
import { SupplierStatementPage } from '@/pages/procurement/SupplierStatementPage'
import { SupplierBillsListPage } from '@/pages/procurement/SupplierBillsListPage'
import { SupplierBillDetailPage } from '@/pages/procurement/SupplierBillDetailPage'
import { SupplierBillFormPage } from '@/pages/procurement/SupplierBillFormPage'
import { PurchaseOrdersListPage } from '@/pages/procurement/PurchaseOrdersListPage'
import { PurchaseOrderFormPage } from '@/pages/procurement/PurchaseOrderFormPage'
import { PurchaseOrderDetailPage } from '@/pages/procurement/PurchaseOrderDetailPage'
import { RfqsListPage } from '@/pages/procurement/RfqsListPage'
import { PaymentRequestsListPage } from '@/pages/payment-requests/PaymentRequestsListPage'
import { PaymentRequestFormPage } from '@/pages/payment-requests/PaymentRequestFormPage'
import { PaymentRequestDetailPage } from '@/pages/payment-requests/PaymentRequestDetailPage'
import { PaymentApprovalsSettingsPage } from '@/pages/settings/PaymentApprovalsSettingsPage'
import { RfqFormPage } from '@/pages/procurement/RfqFormPage'
import { RfqDetailPage } from '@/pages/procurement/RfqDetailPage'
import { GoodsReceivedNotesListPage } from '@/pages/procurement/GoodsReceivedNotesListPage'
import { GrnFormPage } from '@/pages/procurement/GrnFormPage'
import { GrnDetailPage } from '@/pages/procurement/GrnDetailPage'

import { DepartmentsPage } from '@/pages/hr/DepartmentsPage'
import { EmployeesListPage } from '@/pages/hr/EmployeesListPage'
import { EmployeeDetailPage } from '@/pages/hr/EmployeeDetailPage'
import { AttendancePage } from '@/pages/hr/AttendancePage'
import { LeaveRequestsPage } from '@/pages/hr/LeaveRequestsPage'
import { PayrollRunsListPage } from '@/pages/hr/PayrollRunsListPage'
import { PayrollRunDetailPage } from '@/pages/hr/PayrollRunDetailPage'
import { SalaryStructuresPage } from '@/pages/hr/SalaryStructuresPage'
import { StatutoryDeductionRulesPage } from '@/pages/hr/StatutoryDeductionRulesPage'

import { AssetsListPage } from '@/pages/assets/AssetsListPage'
import { AssetDetailPage } from '@/pages/assets/AssetDetailPage'
import { AssetCategoriesPage } from '@/pages/assets/AssetCategoriesPage'

import { VehiclesPage } from '@/pages/logistics/VehiclesPage'
import { DispatchesListPage } from '@/pages/logistics/DispatchesListPage'
import { DispatchDetailPage } from '@/pages/logistics/DispatchDetailPage'

import { BudgetPeriodsListPage } from '@/pages/budgeting/BudgetPeriodsListPage'
import { BudgetPeriodDetailPage } from '@/pages/budgeting/BudgetPeriodDetailPage'

import { MeProjectsListPage } from '@/pages/me/MeProjectsListPage'
import { MeProjectDetailPage } from '@/pages/me/MeProjectDetailPage'

import { ChartOfAccountsPage } from '@/pages/accounting/ChartOfAccountsPage'
import { ExchangeRatesPage } from '@/pages/accounting/ExchangeRatesPage'
import { FxRevaluationPage } from '@/pages/accounting/FxRevaluationPage'
import { ReceivablesPage } from '@/pages/accounting/ReceivablesPage'
import { GrantsListPage } from '@/pages/grants/GrantsListPage'
import { GrantDetailPage } from '@/pages/grants/GrantDetailPage'
import { GrantReportPage } from '@/pages/grants/GrantReportPage'
import { DonorsPage } from '@/pages/grants/DonorsPage'
import { CostCentresPage } from '@/pages/grants/CostCentresPage'
import { PayablesPage } from '@/pages/accounting/PayablesPage'
import { JournalEntriesListPage } from '@/pages/accounting/JournalEntriesListPage'
import { JournalEntryFormPage } from '@/pages/accounting/JournalEntryFormPage'
import { JournalEntryDetailPage } from '@/pages/accounting/JournalEntryDetailPage'
import { AccountingPeriodsPage } from '@/pages/accounting/AccountingPeriodsPage'
import { TrialBalanceReportPage } from '@/pages/accounting/TrialBalanceReportPage'
import { ProfitAndLossReportPage } from '@/pages/accounting/ProfitAndLossReportPage'
import { BalanceSheetReportPage } from '@/pages/accounting/BalanceSheetReportPage'
import { GeneralLedgerJournalPage } from '@/pages/accounting/GeneralLedgerJournalPage'
import { GeneralLedgerReportPage } from '@/pages/accounting/GeneralLedgerReportPage'
import { CashFlowReportPage } from '@/pages/accounting/CashFlowReportPage'
import { ShiftReportPage } from '@/pages/accounting/ShiftReportPage'
import { CashMovementsReportPage } from '@/pages/accounting/CashMovementsReportPage'
import { ReportsCenterLayout } from '@/pages/reports-center/ReportsCenterLayout'
import { CenterReportPage } from '@/pages/reports-center/CenterReportPage'

import { ProfilePage } from '@/pages/profile/ProfilePage'
import { CompanySettingsPage } from '@/pages/settings/CompanySettingsPage'
import { BranchesSettingsPage } from '@/pages/settings/BranchesSettingsPage'
import { UsersSettingsPage } from '@/pages/settings/UsersSettingsPage'
import { RolesSettingsPage } from '@/pages/settings/RolesSettingsPage'
import { TaxRatesSettingsPage } from '@/pages/settings/TaxRatesSettingsPage'
import { PaymentTypesSettingsPage } from '@/pages/settings/PaymentTypesSettingsPage'
import { SupportTicketsPage } from '@/pages/support/SupportTicketsPage'

import { PlatformLayout } from '@/components/layout/PlatformLayout'
import { PlatformDashboardPage } from '@/pages/platform/PlatformDashboardPage'
import { PlatformClientsPage } from '@/pages/platform/PlatformClientsPage'
import { PlatformClientDetailPage } from '@/pages/platform/PlatformClientDetailPage'
import { PlatformBillingPage } from '@/pages/platform/PlatformBillingPage'
import { PlatformTicketsPage } from '@/pages/platform/PlatformTicketsPage'

interface PlaceholderRoute {
  path: string
  title: string
  parent?: string
}

// These are now real pages, built out in this batch — excluded from the
// auto-generated "coming soon" placeholder list below.
const IMPLEMENTED_PATHS = new Set([
  '/dashboard',
  '/crm',
  '/crm/leads',
  '/crm/pipeline',
  '/crm/customers',
  '/crm/services',
  '/crm/staff',
  '/crm/reports',
  '/crm/emails',
  '/crm/calendar',
  '/crm/campaigns',
  '/crm/lead-magnets',
  '/crm/analytics',
  '/customers',
  '/pos',
  '/receipts',
  '/invoices',
  '/quotations',
  '/products',
  '/categories',
  '/units-of-measure',
  '/warehouses',
  '/stock-transfers',
  '/stock-adjustments',
  '/pharmacy/expiry',
  '/suppliers',
  '/purchase-orders',
  '/rfqs',
  '/goods-received-notes',
  '/supplier-bills',
  '/employees',
  '/attendance',
  '/leave-requests',
  '/payroll-runs',
  '/salary-structures',
  '/statutory-deduction-rules',
  '/assets',
  '/asset-categories',
  '/vehicles',
  '/dispatches',
  '/budget-periods',
  '/me-projects',
  '/grants',
  '/donors',
  '/cost-centres',
  '/chart-of-accounts',
  '/journal-entries',
  '/payment-requests',
  '/accounting-periods',
  '/exchange-rates',
  '/fx-revaluation',
  '/reports/receivables',
  '/reports/payables',
  '/reports/trial-balance',
  '/reports/profit-and-loss',
  '/reports/balance-sheet',
  '/reports/general-ledger',
  '/reports/cash-flow',
  '/reports/shift-report',
  '/reports/cash-in-out',
  '/reports-center',
  '/settings/company',
  '/settings/branches',
  '/settings/users',
  '/settings/roles',
  '/settings/tax-rates',
  '/settings/payment-types',
  '/settings/payment-approvals',
  '/settings/support-tickets',
])

// Sidebar sections without a page of their own (e.g. /procurement, linked from
// the Dashboard) show a landing page with a card per screen in the section.
const sectionLandingPaths = navConfig
  .filter((item) => item.children?.length && !IMPLEMENTED_PATHS.has(item.path))
  .map((item) => item.path)

const placeholderRoutes: PlaceholderRoute[] = navConfig
  .filter((item) => item.path !== '/dashboard')
  .flatMap((item) => [
    { path: item.path, title: item.label },
    ...(item.children?.map((child) => ({ path: child.path, title: child.label, parent: item.label })) ?? []),
  ])
  .filter((route) => !IMPLEMENTED_PATHS.has(route.path) && !sectionLandingPaths.includes(route.path))

function App() {
  return (
    <BrowserRouter future={{ v7_startTransition: true, v7_relativeSplatPath: true }}>
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/terms" element={<TermsPage />} />
        <Route path="/account-blocked" element={<AccountBlockedPage />} />
        <Route path="/verify/:id" element={<ReceiptVerifyPage />} />
        <Route path="/book/:slug" element={<PublicBookingPage />} />
        <Route path="/lm/:slug" element={<PublicLeadMagnetPage />} />
        <Route path="/unsubscribe/:token" element={<UnsubscribePage />} />

        <Route path="/employee-portal/login" element={<PortalLoginPage />} />
        <Route
          element={
            <PortalProtectedRoute>
              <PortalShell>
                <Outlet />
              </PortalShell>
            </PortalProtectedRoute>
          }
        >
          <Route path="/employee-portal" element={<PortalDashboardPage />} />
          <Route path="/employee-portal/clock" element={<PortalClockPage />} />
          <Route path="/employee-portal/leave" element={<PortalLeavePage />} />
        </Route>

        <Route
          element={
            <ProtectedRoute>
              <AppLayout />
            </ProtectedRoute>
          }
        >
          <Route path="/dashboard" element={<DashboardPage />} />
          <Route path="/notifications" element={<NotificationsPage />} />

          <Route path="/crm" element={<CrmDashboardPage />} />
          <Route path="/crm/leads" element={<CrmLeadsListPage />} />
          <Route path="/crm/leads/:id" element={<CrmLeadDetailPage />} />
          <Route path="/crm/pipeline" element={<CrmPipelinePage />} />
          <Route path="/crm/deals/:id" element={<CrmDealDetailPage />} />
          <Route path="/crm/customers" element={<CrmCustomersListPage />} />
          <Route path="/crm/services" element={<CrmServicesListPage />} />
          <Route path="/crm/staff" element={<CrmStaffListPage />} />
          <Route path="/crm/staff/:id" element={<CrmStaffDetailPage />} />
          <Route path="/crm/reports" element={<CrmReportsPage />} />
          <Route path="/crm/emails" element={<CrmEmailsPage />} />
          <Route path="/crm/calendar" element={<CrmCalendarPage />} />
          <Route path="/crm/campaigns" element={<CrmCampaignsPage />} />
          <Route path="/crm/campaigns/:id" element={<CrmCampaignDetailPage />} />
          <Route path="/crm/lead-magnets" element={<CrmLeadMagnetsPage />} />
          <Route path="/crm/analytics" element={<CrmAnalyticsPage />} />

          <Route path="/customers" element={<CustomersListPage />} />
          <Route path="/customers/:id/statement" element={<CustomerStatementPage />} />

          <Route path="/receipts" element={<ReceiptsListPage />} />

          <Route path="/invoices" element={<InvoicesListPage />} />
          <Route path="/invoices/new" element={<InvoiceFormPage />} />
          <Route path="/invoices/:id/edit" element={<InvoiceFormPage />} />
          <Route path="/invoices/:id" element={<InvoiceDetailPage />} />

          <Route path="/quotations" element={<QuotationsListPage />} />
          <Route path="/quotations/new" element={<QuotationFormPage />} />
          <Route path="/quotations/:id/edit" element={<QuotationFormPage />} />
          <Route path="/quotations/:id" element={<QuotationDetailPage />} />

          <Route path="/products" element={<ProductsListPage />} />
          <Route path="/products/new" element={<ProductFormPage />} />
          <Route path="/products/:id/edit" element={<ProductFormPage />} />
          <Route path="/products/:id" element={<ProductDetailPage />} />
          <Route path="/categories" element={<CategoriesPage />} />
          <Route path="/units-of-measure" element={<UnitsOfMeasurePage />} />
          <Route path="/warehouses" element={<WarehousesPage />} />
          <Route path="/stock-transfers" element={<StockTransfersListPage />} />
          <Route path="/stock-transfers/:id" element={<StockTransferDetailPage />} />
          <Route path="/stock-adjustments" element={<StockAdjustmentsListPage />} />
          <Route path="/stock-adjustments/:id" element={<StockAdjustmentDetailPage />} />
          <Route path="/pharmacy/expiry" element={<ExpiryBatchesPage />} />

          <Route path="/suppliers" element={<SuppliersListPage />} />
          <Route path="/suppliers/:id/statement" element={<SupplierStatementPage />} />
          <Route path="/rfqs" element={<RfqsListPage />} />
          <Route path="/rfqs/new" element={<RfqFormPage />} />
          <Route path="/rfqs/:id" element={<RfqDetailPage />} />
          <Route path="/rfqs/:id/edit" element={<RfqFormPage />} />
          <Route path="/payment-requests" element={<PaymentRequestsListPage />} />
          <Route path="/payment-requests/new" element={<PaymentRequestFormPage />} />
          <Route path="/payment-requests/:id" element={<PaymentRequestDetailPage />} />
          <Route path="/payment-requests/:id/edit" element={<PaymentRequestFormPage />} />
          <Route path="/purchase-orders" element={<PurchaseOrdersListPage />} />
          <Route path="/purchase-orders/new" element={<PurchaseOrderFormPage />} />
          <Route path="/purchase-orders/:id" element={<PurchaseOrderDetailPage />} />
          <Route path="/goods-received-notes" element={<GoodsReceivedNotesListPage />} />
          <Route path="/goods-received-notes/new" element={<GrnFormPage />} />
          <Route path="/goods-received-notes/:id" element={<GrnDetailPage />} />
          <Route path="/supplier-bills" element={<SupplierBillsListPage />} />
          <Route path="/supplier-bills/new" element={<SupplierBillFormPage />} />
          <Route path="/supplier-bills/:id" element={<SupplierBillDetailPage />} />

          <Route path="/departments" element={<DepartmentsPage />} />
          <Route path="/employees" element={<EmployeesListPage />} />
          <Route path="/employees/:id" element={<EmployeeDetailPage />} />
          <Route path="/attendance" element={<AttendancePage />} />
          <Route path="/leave-requests" element={<LeaveRequestsPage />} />
          <Route path="/payroll-runs" element={<PayrollRunsListPage />} />
          <Route path="/payroll-runs/:id" element={<PayrollRunDetailPage />} />
          <Route path="/salary-structures" element={<SalaryStructuresPage />} />
          <Route path="/statutory-deduction-rules" element={<StatutoryDeductionRulesPage />} />

          <Route path="/assets" element={<AssetsListPage />} />
          <Route path="/assets/:id" element={<AssetDetailPage />} />
          <Route path="/asset-categories" element={<AssetCategoriesPage />} />

          <Route path="/vehicles" element={<VehiclesPage />} />
          <Route path="/dispatches" element={<DispatchesListPage />} />
          <Route path="/dispatches/:id" element={<DispatchDetailPage />} />

          <Route path="/budget-periods" element={<BudgetPeriodsListPage />} />
          <Route path="/budget-periods/:id" element={<BudgetPeriodDetailPage />} />

          <Route path="/me-projects" element={<MeProjectsListPage />} />
          <Route path="/me-projects/:id" element={<MeProjectDetailPage />} />
          <Route path="/grants" element={<GrantsListPage />} />
          <Route path="/grants/:id" element={<GrantDetailPage />} />
          <Route path="/grants/:id/report" element={<GrantReportPage />} />
          <Route path="/donors" element={<DonorsPage />} />
          <Route path="/cost-centres" element={<CostCentresPage />} />

          <Route path="/chart-of-accounts" element={<ChartOfAccountsPage />} />
          <Route path="/exchange-rates" element={<ExchangeRatesPage />} />
          <Route path="/fx-revaluation" element={<FxRevaluationPage />} />
          <Route path="/reports/receivables" element={<ReceivablesPage />} />
          <Route path="/reports/payables" element={<PayablesPage />} />
          <Route path="/journal-entries" element={<JournalEntriesListPage />} />
          <Route path="/journal-entries/new" element={<JournalEntryFormPage />} />
          <Route path="/journal-entries/:id" element={<JournalEntryDetailPage />} />
          <Route path="/accounting-periods" element={<AccountingPeriodsPage />} />
          <Route path="/reports/trial-balance" element={<TrialBalanceReportPage />} />
          <Route path="/reports/profit-and-loss" element={<ProfitAndLossReportPage />} />
          <Route path="/reports/balance-sheet" element={<BalanceSheetReportPage />} />
          <Route path="/reports/general-ledger" element={<GeneralLedgerJournalPage />} />
          <Route path="/reports/general-ledger/by-account" element={<GeneralLedgerReportPage />} />
          {/* The old Account Ledger menu item is now the "By account" view of General Ledger. */}
          <Route path="/reports/account-ledger" element={<Navigate to="/reports/general-ledger/by-account" replace />} />
          <Route path="/reports/cash-flow" element={<CashFlowReportPage />} />
          <Route path="/reports/shift-report" element={<ShiftReportPage />} />
          <Route path="/reports/cash-in-out" element={<CashMovementsReportPage />} />

          <Route path="/profile" element={<ProfilePage />} />

          <Route path="/settings/company" element={<CompanySettingsPage />} />
          <Route path="/settings/branches" element={<BranchesSettingsPage />} />
          <Route path="/settings/users" element={<UsersSettingsPage />} />
          <Route path="/settings/roles" element={<RolesSettingsPage />} />
          <Route path="/settings/tax-rates" element={<TaxRatesSettingsPage />} />
          <Route path="/settings/payment-approvals" element={<PaymentApprovalsSettingsPage />} />
          <Route path="/settings/payment-types" element={<PaymentTypesSettingsPage />} />
          <Route path="/settings/support-tickets" element={<SupportTicketsPage />} />

          {sectionLandingPaths.map((path) => (
            <Route key={path} path={path} element={<SectionLandingPage path={path} />} />
          ))}

          {placeholderRoutes.map((route) => (
            <Route
              key={route.path}
              path={route.path}
              element={<ComingSoonPage title={route.title} parent={route.parent} />}
            />
          ))}
        </Route>

        {/* POS terminal: full screen, no sidebar; a bar at the top leads back to the Dashboard. */}
        <Route
          element={
            <ProtectedRoute>
              <PosLayout />
            </ProtectedRoute>
          }
        >
          <Route path="/pos" element={<PosTerminalPage />} />
        </Route>

        <Route
          element={
            <ProtectedRoute>
              <ReportsCenterLayout />
            </ProtectedRoute>
          }
        >
          <Route path="/reports-center" element={<Navigate to="/reports-center/overview" replace />} />
          <Route path="/reports-center/:reportId" element={<CenterReportPage />} />
        </Route>

        <Route
          element={
            <ProtectedRoute>
              <PlatformLayout />
            </ProtectedRoute>
          }
        >
          <Route path="/platform-admin" element={<PlatformDashboardPage />} />
          <Route path="/platform-admin/clients" element={<PlatformClientsPage />} />
          <Route path="/platform-admin/clients/:id" element={<PlatformClientDetailPage />} />
          <Route path="/platform-admin/billing" element={<PlatformBillingPage />} />
          <Route path="/platform-admin/tickets" element={<PlatformTicketsPage />} />
        </Route>

        <Route path="/" element={<Navigate to="/dashboard" replace />} />
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Routes>
    </BrowserRouter>
  )
}

export default App
