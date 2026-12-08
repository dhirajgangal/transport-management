import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter } from 'react-router'
import { RequirePlatform } from '@/app/RequirePlatform'
import { AppShell } from '@/components/shell/AppShell'
import { LoadingState } from '@/components/ui'
import { AccessDeniedPage, BlockedPage, DeferredPage, NotFoundPage } from '@/features/system/SystemPages'

// The sign-in pages are split too: they carry the form libraries a signed-in visit may never need.
const LoginPage = lazy(() => import('@/features/auth/LoginPage').then((module) => ({ default: module.LoginPage })))
const MfaPage = lazy(() => import('@/features/auth/MfaPage').then((module) => ({ default: module.MfaPage })))
const AcceptInvitationPage = lazy(() => import('@/features/auth/AcceptInvitationPage').then((module) => ({ default: module.AcceptInvitationPage })))
const DashboardPage = lazy(() => import('@/features/dashboard/DashboardPage').then((module) => ({ default: module.DashboardPage })))
const PlatformUsersPage = lazy(() => import('@/features/users/PlatformUsersPage').then((module) => ({ default: module.PlatformUsersPage })))
const RolesPage = lazy(() => import('@/features/users/RolesPage').then((module) => ({ default: module.RolesPage })))
const InviteUserPage = lazy(() => import('@/features/users/InviteUserPage').then((module) => ({ default: module.InviteUserPage })))
const SessionsPage = lazy(() => import('@/features/users/SessionsPage').then((module) => ({ default: module.SessionsPage })))
const CompanyListPage = lazy(() => import('@/features/companies/CompanyListPage').then((module) => ({ default: module.CompanyListPage })))
const CompanyCreatePage = lazy(() => import('@/features/companies/CompanyCreatePage').then((module) => ({ default: module.CompanyCreatePage })))
const CompanyDetailPage = lazy(() => import('@/features/companies/CompanyDetailPage').then((module) => ({ default: module.CompanyDetailPage })))
const MemberAccessPage = lazy(() => import('@/features/companies/MemberAccessPage').then((module) => ({ default: module.MemberAccessPage })))
const CompanyEditPage = lazy(() => import('@/features/companies/CompanyEditPage').then((module) => ({ default: module.CompanyEditPage })))
const ProfilePage = lazy(() => import('@/features/profile/ProfilePage').then((module) => ({ default: module.ProfilePage })))
const PlanListPage = lazy(() => import('@/features/plans/PlanListPage').then((module) => ({ default: module.PlanListPage })))
const PlanCreatePage = lazy(() => import('@/features/plans/PlanCreatePage').then((module) => ({ default: module.PlanCreatePage })))
const PlanDetailPage = lazy(() => import('@/features/plans/PlanDetailPage').then((module) => ({ default: module.PlanDetailPage })))
const FeatureCatalogPage = lazy(() => import('@/features/plans/FeatureCatalogPage').then((module) => ({ default: module.FeatureCatalogPage })))
const SubscriptionListPage = lazy(() => import('@/features/subscriptions/SubscriptionListPage').then((module) => ({ default: module.SubscriptionListPage })))
const SubscriptionCreatePage = lazy(() => import('@/features/subscriptions/SubscriptionCreatePage').then((module) => ({ default: module.SubscriptionCreatePage })))
const SubscriptionDetailPage = lazy(() => import('@/features/subscriptions/SubscriptionDetailPage').then((module) => ({ default: module.SubscriptionDetailPage })))
const BillingIndexPage = lazy(() => import('@/features/billing/BillingIndexPage').then((module) => ({ default: module.BillingIndexPage })))
const BillingPage = lazy(() => import('@/features/billing/BillingPage').then((module) => ({ default: module.BillingPage })))
const InvoiceDetailPage = lazy(() => import('@/features/billing/InvoiceDetailPage').then((module) => ({ default: module.InvoiceDetailPage })))
const ReportsPage = lazy(() => import('@/features/reports/ReportsPage').then((module) => ({ default: module.ReportsPage })))
const SettingsPage = lazy(() => import('@/features/settings/SettingsPage').then((module) => ({ default: module.SettingsPage })))
const NotificationsPage = lazy(() => import('@/features/notifications/NotificationsPage').then((module) => ({ default: module.NotificationsPage })))
const SupportTicketsPage = lazy(() => import('@/features/support/SupportTicketsPage').then((module) => ({ default: module.SupportTicketsPage })))
const TicketDetailPage = lazy(() => import('@/features/support/TicketDetailPage').then((module) => ({ default: module.TicketDetailPage })))
const AuditLogPage = lazy(() => import('@/features/audit/AuditLogPage').then((module) => ({ default: module.AuditLogPage })))
const AuditEventPage = lazy(() => import('@/features/audit/AuditEventPage').then((module) => ({ default: module.AuditEventPage })))
function Page({ children }: { children: ReactNode }) {
  return <Suspense fallback={<LoadingState />}>{children}</Suspense>
}

export const router = createBrowserRouter([
  { path: '/login', element: <Page><LoginPage /></Page> },
  { path: '/mfa', element: <Page><MfaPage /></Page> },
  { path: '/access-denied', element: <AccessDeniedPage /> },
  { path: '/accept-invitation', element: <Page><AcceptInvitationPage /></Page> },
  {
    path: '/',
    element: <RequirePlatform />,
    children: [
      {
        element: <AppShell />,
        children: [
          { index: true, element: <Page><DashboardPage /></Page> },
          { path: 'companies', element: <Page><CompanyListPage /></Page> },
          { path: 'companies/new', element: <Page><CompanyCreatePage /></Page> },
          { path: 'companies/:companyId', element: <Page><CompanyDetailPage /></Page> },
          { path: 'companies/:companyId/edit', element: <Page><CompanyEditPage /></Page> },
          { path: 'companies/:companyId/members/:membershipId', element: <Page><MemberAccessPage /></Page> },
          { path: 'plans', element: <Page><PlanListPage /></Page> },
          { path: 'plans/new', element: <Page><PlanCreatePage /></Page> },
          { path: 'plans/:planId', element: <Page><PlanDetailPage /></Page> },
          { path: 'features', element: <Page><FeatureCatalogPage /></Page> },
          { path: 'billing', element: <Page><BillingIndexPage /></Page> },
          { path: 'reports', element: <Page><ReportsPage /></Page> },
          { path: 'settings', element: <Page><SettingsPage /></Page> },
          { path: 'notifications', element: <Page><NotificationsPage /></Page> },
          { path: 'support', element: <Page><SupportTicketsPage /></Page> },
          { path: 'support/:ticketId', element: <Page><TicketDetailPage /></Page> },
          { path: 'subscriptions', element: <Page><SubscriptionListPage /></Page> },
          { path: 'subscriptions/new', element: <Page><SubscriptionCreatePage /></Page> },
          { path: 'subscriptions/:companyId', element: <Page><SubscriptionDetailPage /></Page> },
          { path: 'subscriptions/:companyId/billing', element: <Page><BillingPage /></Page> },
          { path: 'subscriptions/:companyId/invoices/:invoiceId', element: <Page><InvoiceDetailPage /></Page> },
          { path: 'users', element: <Page><PlatformUsersPage /></Page> },
          { path: 'users/roles', element: <Page><RolesPage /></Page> },
          { path: 'users/invite', element: <Page><InviteUserPage /></Page> },
          { path: 'users/sessions', element: <Page><SessionsPage /></Page> },
          { path: 'audit', element: <Page><AuditLogPage /></Page> },
          { path: 'audit/:eventId', element: <Page><AuditEventPage /></Page> },
          { path: 'profile', element: <Page><ProfilePage /></Page> },
          { path: 'later/:topic', element: <DeferredPage /> },
          { path: 'blocked/:topic', element: <BlockedPage /> },
        ],
      },
    ],
  },
  { path: '*', element: <NotFoundPage /> },
])
