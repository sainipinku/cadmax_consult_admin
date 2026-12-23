<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\ConstructionRole;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\Member;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SuperAdminPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds to grant ALL granular CRUD permissions to Super Admin.
     */
    public function run(): void
    {
        $permissions = [
            // Overview Module
            ['name' => 'View ERP Dashboard', 'slug' => 'dashboard.view', 'module' => 'Overview', 'description' => 'View ERP Dashboard analytics and summary widgets'],
            ['name' => 'Export ERP Analytics', 'slug' => 'dashboard.export', 'module' => 'Overview', 'description' => 'Export dashboard metrics and system reports'],
            ['name' => 'View Activity & Audit Logs', 'slug' => 'audit_log.view', 'module' => 'Overview', 'description' => 'View system activity trail and audit logs'],
            ['name' => 'View Notification Settings', 'slug' => 'notification.view', 'module' => 'Overview', 'description' => 'View dynamic notification controls across all projects and project tabs'],
            ['name' => 'Manage Notification Settings', 'slug' => 'notification.manage', 'module' => 'Overview', 'description' => 'Enable or disable dynamic notifications for all projects or individual projects'],
            ['name' => 'View Super Admins & Admins', 'slug' => 'super_admin.view', 'module' => 'Overview', 'description' => 'View Super Admin and Admin account listing'],
            ['name' => 'Manage Super Admins & Admins', 'slug' => 'super_admin.manage', 'module' => 'Overview', 'description' => 'Full management access for Super Admin and Admin accounts'],
            ['name' => 'Create Admin Account', 'slug' => 'super_admin.create', 'module' => 'Overview', 'description' => 'Create new Super Admin or Admin account'],
            ['name' => 'Edit Admin Account', 'slug' => 'super_admin.edit', 'module' => 'Overview', 'description' => 'Edit Super Admin or Admin profile details'],
            ['name' => 'Delete Admin Account', 'slug' => 'super_admin.delete', 'module' => 'Overview', 'description' => 'Delete or deactivate Admin account'],
            ['name' => 'Change Admin Password', 'slug' => 'super_admin.change_password', 'module' => 'Overview', 'description' => 'Change password for Admin user'],
            ['name' => 'Emulate Admin User', 'slug' => 'super_admin.emulate', 'module' => 'Overview', 'description' => 'Emulate Admin or Super Admin user session'],

            // Foundation Module
            ['name' => 'View Employees', 'slug' => 'employee.view', 'module' => 'Foundation', 'description' => 'View employee directory'],
            ['name' => 'Create Employee', 'slug' => 'employee.create', 'module' => 'Foundation', 'description' => 'Register new employee'],
            ['name' => 'Edit Employee', 'slug' => 'employee.edit', 'module' => 'Foundation', 'description' => 'Update employee profile and designation'],
            ['name' => 'Delete Employee', 'slug' => 'employee.delete', 'module' => 'Foundation', 'description' => 'Delete employee profile'],
            ['name' => 'Manage Employees', 'slug' => 'employee.manage', 'module' => 'Foundation', 'description' => 'Full management access for employee directory and accounts'],
            ['name' => 'Emulate Employee', 'slug' => 'employee.emulate', 'module' => 'Foundation', 'description' => 'Emulate employee user session'],

            ['name' => 'View Clients', 'slug' => 'client.view', 'module' => 'Foundation', 'description' => 'View client register'],
            ['name' => 'Create Client', 'slug' => 'client.create', 'module' => 'Foundation', 'description' => 'Register new client'],
            ['name' => 'Edit Client', 'slug' => 'client.edit', 'module' => 'Foundation', 'description' => 'Edit client details and contact info'],
            ['name' => 'Delete Client', 'slug' => 'client.delete', 'module' => 'Foundation', 'description' => 'Delete client record'],
            ['name' => 'Manage Clients', 'slug' => 'client.manage', 'module' => 'Foundation', 'description' => 'Full management access for client register'],

            ['name' => 'View Roles', 'slug' => 'role.view', 'module' => 'Foundation', 'description' => 'View system roles listing'],
            ['name' => 'Create Role', 'slug' => 'role.create', 'module' => 'Foundation', 'description' => 'Create custom system role'],
            ['name' => 'Edit Role', 'slug' => 'role.edit', 'module' => 'Foundation', 'description' => 'Edit role name and status'],
            ['name' => 'Delete Role', 'slug' => 'role.delete', 'module' => 'Foundation', 'description' => 'Delete system role'],
            ['name' => 'Assign Role Permissions', 'slug' => 'role.assign_permissions', 'module' => 'Foundation', 'description' => 'Manage role permissions matrix'],
            ['name' => 'Manage Roles', 'slug' => 'role.manage', 'module' => 'Foundation', 'description' => 'Full management access for roles and role permissions'],

            // Project Lifecycle Module
            ['name' => 'View Projects', 'slug' => 'project.view', 'module' => 'Project Lifecycle', 'description' => 'View construction projects'],
            ['name' => 'Create Project', 'slug' => 'project.create', 'module' => 'Project Lifecycle', 'description' => 'Create new construction project'],
            ['name' => 'Edit Project', 'slug' => 'project.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit project details and dates'],
            ['name' => 'Delete Project', 'slug' => 'project.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete construction project'],
            ['name' => 'Manage Projects', 'slug' => 'project.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for construction projects'],
            ['name' => 'Approve Project Budget', 'slug' => 'project_budget.approve', 'module' => 'Project Lifecycle', 'description' => 'Approve project cost budget'],

            ['name' => 'View Project Team', 'slug' => 'project_team.view', 'module' => 'Project Lifecycle', 'description' => 'View members assigned to project team'],
            ['name' => 'Add Project Team Member', 'slug' => 'project_team.create', 'module' => 'Project Lifecycle', 'description' => 'Assign user to project team'],
            ['name' => 'Edit Project Team Member', 'slug' => 'project_team.edit', 'module' => 'Project Lifecycle', 'description' => 'Update team member role in project'],
            ['name' => 'Remove Project Team Member', 'slug' => 'project_team.delete', 'module' => 'Project Lifecycle', 'description' => 'Remove user from project team'],
            ['name' => 'Manage Project Team', 'slug' => 'project_team.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for project team members'],

            ['name' => 'View Survey Planning', 'slug' => 'survey_plan.view', 'module' => 'Project Lifecycle', 'description' => 'View survey planning list'],
            ['name' => 'Create Survey Plan', 'slug' => 'survey_plan.create', 'module' => 'Project Lifecycle', 'description' => 'Create field survey plan'],
            ['name' => 'Edit Survey Plan', 'slug' => 'survey_plan.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit field survey plan'],
            ['name' => 'Delete Survey Plan', 'slug' => 'survey_plan.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete field survey plan'],
            ['name' => 'Manage Survey Plans', 'slug' => 'survey_plan.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for survey planning'],

            ['name' => 'View Survey Entries', 'slug' => 'survey.view', 'module' => 'Project Lifecycle', 'description' => 'View field survey measurements'],
            ['name' => 'Create Survey Entry', 'slug' => 'survey.create', 'module' => 'Project Lifecycle', 'description' => 'Create new survey measurement entry'],
            ['name' => 'Edit Survey Entry', 'slug' => 'survey.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit field survey entry'],
            ['name' => 'Delete Survey Entry', 'slug' => 'survey.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete field survey entry'],
            ['name' => 'Submit Survey Entry', 'slug' => 'survey.submit', 'module' => 'Project Lifecycle', 'description' => 'Submit survey for approval'],
            ['name' => 'Review Survey Submissions', 'slug' => 'survey_submission.review', 'module' => 'Project Lifecycle', 'description' => 'Review survey submission details'],
            ['name' => 'Approve Survey Submission', 'slug' => 'survey_submission.approve', 'module' => 'Project Lifecycle', 'description' => 'Approve survey submission'],
            ['name' => 'Reject Survey Submission', 'slug' => 'survey_submission.reject', 'module' => 'Project Lifecycle', 'description' => 'Reject survey submission'],

            ['name' => 'View Drafting & CAD', 'slug' => 'drafting.view', 'module' => 'Project Lifecycle', 'description' => 'View CAD drawings and drafting workspace'],
            ['name' => 'Create Drafting Revision', 'slug' => 'drafting.create', 'module' => 'Project Lifecycle', 'description' => 'Create new CAD drawing revision'],
            ['name' => 'Edit Drafting Revision', 'slug' => 'drafting.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit CAD drawing revision'],
            ['name' => 'Delete Drafting Revision', 'slug' => 'drafting.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete CAD drawing revision'],
            ['name' => 'Manage Drafting & CAD', 'slug' => 'drafting.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for CAD drafting jobs and revisions'],

            ['name' => 'View Drawing Approvals', 'slug' => 'drawing_approval.view', 'module' => 'Project Lifecycle', 'description' => 'View drawing approval queue'],
            ['name' => 'Upload Drawing Entry', 'slug' => 'drawing_approval.create', 'module' => 'Project Lifecycle', 'description' => 'Upload new drawing for approval'],
            ['name' => 'Edit Drawing Entry', 'slug' => 'drawing_approval.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit drawing entry metadata'],
            ['name' => 'Delete Drawing Entry', 'slug' => 'drawing_approval.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete drawing entry'],
            ['name' => 'Approve Drawing', 'slug' => 'drawing_approval.approve', 'module' => 'Project Lifecycle', 'description' => 'Approve CAD drawing'],
            ['name' => 'Manage Drawing Approvals', 'slug' => 'drawing_approval.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for CAD drawing approval workflows'],
            ['name' => 'Assign CAD Approval to Admin', 'slug' => 'drawing_approval.assign_admin', 'module' => 'Project Lifecycle', 'description' => 'Assign submitted CAD drawing approvals to an admin or super admin of the company'],

            ['name' => 'View Site Execution', 'slug' => 'execution.view', 'module' => 'Project Lifecycle', 'description' => 'View site execution workspace'],
            ['name' => 'View Execution Tasks', 'slug' => 'execution.task.view', 'module' => 'Project Lifecycle', 'description' => 'View execution task details and assignments'],
            ['name' => 'Create Execution Task', 'slug' => 'execution.create', 'module' => 'Project Lifecycle', 'description' => 'Create site execution task'],
            ['name' => 'Edit Execution Task', 'slug' => 'execution.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit site execution task'],
            ['name' => 'Delete Execution Task', 'slug' => 'execution.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete site execution task'],
            ['name' => 'Update Task Progress', 'slug' => 'execution.task.update', 'module' => 'Project Lifecycle', 'description' => 'Update progress status of site task'],
            ['name' => 'Manage Site Execution', 'slug' => 'execution.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for site execution plans and tasks'],
            ['name' => 'Manage Execution Tasks', 'slug' => 'execution_task.manage', 'module' => 'Project Lifecycle', 'description' => 'Assign, transfer, unassign, and manage execution tasks'],
            ['name' => 'Manage Unified Tasks', 'slug' => 'task.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for unified project tasks'],

            ['name' => 'View Daily Progress (DPR)', 'slug' => 'dpr.view', 'module' => 'Project Lifecycle', 'description' => 'View Daily Progress Reports'],
            ['name' => 'Create Daily Progress Report', 'slug' => 'dpr.create', 'module' => 'Project Lifecycle', 'description' => 'Create new Daily Progress Report'],
            ['name' => 'Edit Daily Progress Report', 'slug' => 'dpr.edit', 'module' => 'Project Lifecycle', 'description' => 'Edit Daily Progress Report'],
            ['name' => 'Delete Daily Progress Report', 'slug' => 'dpr.delete', 'module' => 'Project Lifecycle', 'description' => 'Delete Daily Progress Report'],
            ['name' => 'Submit Daily Progress Report', 'slug' => 'dpr.submit', 'module' => 'Project Lifecycle', 'description' => 'Submit DPR for verification'],
            ['name' => 'Review / Approve DPR', 'slug' => 'dpr.review', 'module' => 'Project Lifecycle', 'description' => 'Review and approve DPR log'],
            ['name' => 'Manage Daily Progress (DPR)', 'slug' => 'dpr.manage', 'module' => 'Project Lifecycle', 'description' => 'Full management access for Daily Progress Reports'],

            // Fleet & Equipment Module
            ['name' => 'View Vehicles', 'slug' => 'vehicle.view', 'module' => 'Fleet & Equipment', 'description' => 'View fleet vehicle master list'],
            ['name' => 'Add Vehicle', 'slug' => 'vehicle.create', 'module' => 'Fleet & Equipment', 'description' => 'Register new vehicle to fleet'],
            ['name' => 'Edit Vehicle', 'slug' => 'vehicle.edit', 'module' => 'Fleet & Equipment', 'description' => 'Edit vehicle details'],
            ['name' => 'Delete Vehicle', 'slug' => 'vehicle.delete', 'module' => 'Fleet & Equipment', 'description' => 'Delete vehicle entry'],
            ['name' => 'Manage Vehicles', 'slug' => 'vehicle.manage', 'module' => 'Fleet & Equipment', 'description' => 'Full management access for fleet vehicles'],
            ['name' => 'Assign Vehicle', 'slug' => 'vehicle_assignment.manage', 'module' => 'Fleet & Equipment', 'description' => 'Assign vehicle to driver/site'],

            ['name' => 'View Vehicle Tracking', 'slug' => 'vehicle_tracking.view', 'module' => 'Fleet & Equipment', 'description' => 'View vehicle GPS and trip logs'],
            ['name' => 'Manage Vehicle Tracking', 'slug' => 'vehicle_tracking.manage', 'module' => 'Fleet & Equipment', 'description' => 'Full management access for vehicle GPS and trip tracking'],
            ['name' => 'Start Vehicle Trip', 'slug' => 'vehicle.trip.start', 'module' => 'Fleet & Equipment', 'description' => 'Start vehicle trip record'],
            ['name' => 'End Vehicle Trip', 'slug' => 'vehicle.trip.end', 'module' => 'Fleet & Equipment', 'description' => 'End vehicle trip record'],
            ['name' => 'Update Vehicle Location', 'slug' => 'vehicle.location.update', 'module' => 'Fleet & Equipment', 'description' => 'Update vehicle GPS coordinates'],

            // Fuel History Logs & Approvals
            ['name' => 'View Fuel Logs', 'slug' => 'fuel_entry.view', 'module' => 'Fleet & Equipment', 'description' => 'View driver fuel consumption logs, filters, and KPI summary stats'],
            ['name' => 'View Fuel Details', 'slug' => 'fuel_entry.details', 'module' => 'Fleet & Equipment', 'description' => 'View fuel entry breakdown modal, receipt photo preview, and odometer reading'],
            ['name' => 'Verify / Approve Fuel Entry', 'slug' => 'fuel_entry.verify', 'module' => 'Fleet & Equipment', 'description' => 'Approve or Reject driver fuel logs with admin remarks'],
            ['name' => 'Export Fuel Logs', 'slug' => 'fuel_entry.export', 'module' => 'Fleet & Equipment', 'description' => 'Export filtered vehicle fuel logs to CSV or Excel'],
            ['name' => 'Create Fuel Entry', 'slug' => 'fuel_entry.create', 'module' => 'Fleet & Equipment', 'description' => 'Manually record fuel logs on behalf of a vehicle or driver'],
            ['name' => 'Edit Fuel Entry', 'slug' => 'fuel_entry.edit', 'module' => 'Fleet & Equipment', 'description' => 'Edit unapproved vehicle fuel entries and readings'],
            ['name' => 'Delete Fuel Entry', 'slug' => 'fuel_entry.delete', 'module' => 'Fleet & Equipment', 'description' => 'Delete invalid or erroneous fuel records'],

            ['name' => 'View Equipment Categories', 'slug' => 'equipment_category.view', 'module' => 'Fleet & Equipment', 'description' => 'View equipment categories'],
            ['name' => 'Create Equipment Category', 'slug' => 'equipment_category.create', 'module' => 'Fleet & Equipment', 'description' => 'Create equipment category'],
            ['name' => 'Edit Equipment Category', 'slug' => 'equipment_category.edit', 'module' => 'Fleet & Equipment', 'description' => 'Edit equipment category'],
            ['name' => 'Delete Equipment Category', 'slug' => 'equipment_category.delete', 'module' => 'Fleet & Equipment', 'description' => 'Delete equipment category'],
            ['name' => 'Manage Equipment Categories', 'slug' => 'equipment_category.manage', 'module' => 'Fleet & Equipment', 'description' => 'Full management access for equipment categories'],

            ['name' => 'View Equipment', 'slug' => 'equipment.view', 'module' => 'Fleet & Equipment', 'description' => 'View machinery and equipment master list'],
            ['name' => 'Add Equipment', 'slug' => 'equipment.create', 'module' => 'Fleet & Equipment', 'description' => 'Register new equipment'],
            ['name' => 'Edit Equipment', 'slug' => 'equipment.edit', 'module' => 'Fleet & Equipment', 'description' => 'Edit equipment details'],
            ['name' => 'Delete Equipment', 'slug' => 'equipment.delete', 'module' => 'Fleet & Equipment', 'description' => 'Delete equipment entry'],
            ['name' => 'Manage Equipment', 'slug' => 'equipment.manage', 'module' => 'Fleet & Equipment', 'description' => 'Full management access for machinery and equipment'],
            ['name' => 'View Equipment Allocations', 'slug' => 'equipment_allocation.view', 'module' => 'Fleet & Equipment', 'description' => 'View equipment site allocations and logs'],
            ['name' => 'Manage Equipment Allocation', 'slug' => 'equipment_allocation.manage', 'module' => 'Fleet & Equipment', 'description' => 'Allocate equipment to site'],
            ['name' => 'Manage Equipment Usage', 'slug' => 'equipment_usage.manage', 'module' => 'Fleet & Equipment', 'description' => 'Log equipment runtime and usage'],
            ['name' => 'View Equipment Tracking', 'slug' => 'equipment_tracking.view', 'module' => 'Fleet & Equipment', 'description' => 'View equipment GPS, allocations and site tracking logs'],
            ['name' => 'Manage Equipment Tracking', 'slug' => 'equipment_tracking.manage', 'module' => 'Fleet & Equipment', 'description' => 'Allocate, return and track equipment runtime and GPS coordinates'],

            // Materials & Procurement Module
            ['name' => 'View Vendors', 'slug' => 'vendor.view', 'module' => 'Materials & Procurement', 'description' => 'View registered supplier vendors'],
            ['name' => 'Add Vendor', 'slug' => 'vendor.create', 'module' => 'Materials & Procurement', 'description' => 'Add new vendor supplier'],
            ['name' => 'Edit Vendor', 'slug' => 'vendor.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit vendor details'],
            ['name' => 'Delete Vendor', 'slug' => 'vendor.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete vendor record'],
            ['name' => 'Manage Vendors', 'slug' => 'vendor.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for supplier vendors'],

            ['name' => 'View Material Master', 'slug' => 'material.view', 'module' => 'Materials & Procurement', 'description' => 'View material item master'],
            ['name' => 'Add Material', 'slug' => 'material.create', 'module' => 'Materials & Procurement', 'description' => 'Add new material item'],
            ['name' => 'Edit Material', 'slug' => 'material.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit material details'],
            ['name' => 'Delete Material', 'slug' => 'material.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete material item'],
            ['name' => 'Manage Materials', 'slug' => 'material.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for material item master'],

            ['name' => 'View Purchase Requests', 'slug' => 'purchase_request.view', 'module' => 'Materials & Procurement', 'description' => 'View purchase requisitions'],
            ['name' => 'Create Purchase Request', 'slug' => 'purchase_request.create', 'module' => 'Materials & Procurement', 'description' => 'Create new purchase request'],
            ['name' => 'Edit Purchase Request', 'slug' => 'purchase_request.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit purchase request'],
            ['name' => 'Delete Purchase Request', 'slug' => 'purchase_request.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete purchase request'],
            ['name' => 'Review Purchase Requests', 'slug' => 'purchase_request.review', 'module' => 'Materials & Procurement', 'description' => 'Review and approve purchase requisitions'],
            ['name' => 'Manage Purchase Requests', 'slug' => 'purchase_request.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for purchase requisitions'],

            ['name' => 'View Purchase Orders', 'slug' => 'purchase_order.view', 'module' => 'Materials & Procurement', 'description' => 'View purchase orders'],
            ['name' => 'Create Purchase Order', 'slug' => 'purchase_order.create', 'module' => 'Materials & Procurement', 'description' => 'Generate new purchase order'],
            ['name' => 'Edit Purchase Order', 'slug' => 'purchase_order.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit purchase order details'],
            ['name' => 'Delete Purchase Order', 'slug' => 'purchase_order.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete purchase order'],
            ['name' => 'Manage Purchase Orders', 'slug' => 'purchase_order.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for purchase orders'],

            ['name' => 'View Material Receipts', 'slug' => 'material_receipt.view', 'module' => 'Materials & Procurement', 'description' => 'View material receipt notes (MRN)'],
            ['name' => 'Create Material Receipt', 'slug' => 'material_receipt.create', 'module' => 'Materials & Procurement', 'description' => 'Create material receipt entry'],
            ['name' => 'Edit Material Receipt', 'slug' => 'material_receipt.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit material receipt entry'],
            ['name' => 'Delete Material Receipt', 'slug' => 'material_receipt.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete material receipt'],
            ['name' => 'Manage Material Receipts', 'slug' => 'material_receipt.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for material receipt notes'],

            ['name' => 'View Material Issue Logs', 'slug' => 'material_issue.view', 'module' => 'Materials & Procurement', 'description' => 'View site material issue logs'],
            ['name' => 'Create Material Issue', 'slug' => 'material_issue.create', 'module' => 'Materials & Procurement', 'description' => 'Issue materials to site team'],
            ['name' => 'Edit Material Issue', 'slug' => 'material_issue.edit', 'module' => 'Materials & Procurement', 'description' => 'Edit material issue record'],
            ['name' => 'Delete Material Issue', 'slug' => 'material_issue.delete', 'module' => 'Materials & Procurement', 'description' => 'Delete material issue record'],
            ['name' => 'Manage Material Issues', 'slug' => 'material_issue.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for site material issues'],

            ['name' => 'View Material Stock', 'slug' => 'material_stock.view', 'module' => 'Materials & Procurement', 'description' => 'View real-time inventory stock levels'],
            ['name' => 'Update Material Stock', 'slug' => 'material_stock.update', 'module' => 'Materials & Procurement', 'description' => 'Adjust inventory stock balance'],
            ['name' => 'Manage Material Stock', 'slug' => 'material_stock.manage', 'module' => 'Materials & Procurement', 'description' => 'Full management access for inventory stock levels'],

            // Attendance & HR Module
            ['name' => 'View Attendance', 'slug' => 'attendance.view', 'module' => 'Attendance & HR', 'description' => 'View employee site attendance logs'],
            ['name' => 'View Attendance Details', 'slug' => 'attendance.details', 'module' => 'Attendance & HR', 'description' => 'View detailed shift breakdown, hours difference and daily work log'],
            ['name' => 'View Attendance GPS Map', 'slug' => 'attendance.map_view', 'module' => 'Attendance & HR', 'description' => 'View interactive map with check-in and check-out GPS pins and trajectory'],
            ['name' => 'Mark Attendance', 'slug' => 'attendance.mark', 'module' => 'Attendance & HR', 'description' => 'Mark daily attendance for workers'],
            ['name' => 'Edit Attendance', 'slug' => 'attendance.edit', 'module' => 'Attendance & HR', 'description' => 'Edit site attendance records'],
            ['name' => 'Review / Approve Attendance', 'slug' => 'attendance.review', 'module' => 'Attendance & HR', 'description' => 'Review and verify site attendance'],
            ['name' => 'Export Attendance Logs', 'slug' => 'attendance.export', 'module' => 'Attendance & HR', 'description' => 'Export project attendance logs in CSV or Excel format'],
            ['name' => 'Delete Attendance', 'slug' => 'attendance.delete', 'module' => 'Attendance & HR', 'description' => 'Delete invalid or erroneous attendance records'],
            ['name' => 'Manage Attendance', 'slug' => 'attendance.manage', 'module' => 'Attendance & HR', 'description' => 'Full management access for employee attendance and reviews'],

            // Finance & Closure Module
            ['name' => 'View Invoices & Billing', 'slug' => 'billing.view', 'module' => 'Finance & Closure', 'description' => 'View client invoices and payment records'],
            ['name' => 'Create Invoice', 'slug' => 'billing.create', 'module' => 'Finance & Closure', 'description' => 'Create new client billing invoice'],
            ['name' => 'Edit Invoice', 'slug' => 'billing.edit', 'module' => 'Finance & Closure', 'description' => 'Edit billing invoice details'],
            ['name' => 'Delete Invoice', 'slug' => 'billing.delete', 'module' => 'Finance & Closure', 'description' => 'Delete billing invoice'],
            ['name' => 'Manage Invoices & Billing', 'slug' => 'billing.manage', 'module' => 'Finance & Closure', 'description' => 'Full management access for client billing and invoices'],
            ['name' => 'View Billing Invoices', 'slug' => 'billing_invoice.view', 'module' => 'Finance & Closure', 'description' => 'View client billing invoices'],
            ['name' => 'Create Billing Invoice', 'slug' => 'billing_invoice.create', 'module' => 'Finance & Closure', 'description' => 'Create client billing invoice'],
            ['name' => 'Edit Billing Invoice', 'slug' => 'billing_invoice.edit', 'module' => 'Finance & Closure', 'description' => 'Edit client billing invoice'],
            ['name' => 'Manage Billing Invoices', 'slug' => 'billing_invoice.manage', 'module' => 'Finance & Closure', 'description' => 'Full management access for client billing invoices'],
            ['name' => 'Record Billing Payments', 'slug' => 'billing_payment.create', 'module' => 'Finance & Closure', 'description' => 'Create and record client payment entries'],
            ['name' => 'Approve Billing & Payments', 'slug' => 'billing_payment.manage', 'module' => 'Finance & Closure', 'description' => 'Approve client billing and payment entries'],

            ['name' => 'View Project Handover', 'slug' => 'handover.view', 'module' => 'Finance & Closure', 'description' => 'View project handover checklists'],
            ['name' => 'Create Handover Checklist', 'slug' => 'handover.create', 'module' => 'Finance & Closure', 'description' => 'Create project handover checklist'],
            ['name' => 'Edit Handover Checklist', 'slug' => 'handover.edit', 'module' => 'Finance & Closure', 'description' => 'Edit project handover checklist'],
            ['name' => 'Delete Handover Checklist', 'slug' => 'handover.delete', 'module' => 'Finance & Closure', 'description' => 'Delete project handover checklist'],
            ['name' => 'Manage Project Handover', 'slug' => 'handover.manage', 'module' => 'Finance & Closure', 'description' => 'Full management access for project handover checklists'],
            ['name' => 'Approve Project Closure', 'slug' => 'project_closure.manage', 'module' => 'Finance & Closure', 'description' => 'Approve final project closure'],

            ['name' => 'View Documents', 'slug' => 'document.view', 'module' => 'Finance & Closure', 'description' => 'View uploaded project documents'],
            ['name' => 'Upload Document', 'slug' => 'document.create', 'module' => 'Finance & Closure', 'description' => 'Upload project document file'],
            ['name' => 'Delete Document', 'slug' => 'document.delete', 'module' => 'Finance & Closure', 'description' => 'Delete project document file'],
            ['name' => 'Manage Documents', 'slug' => 'document.manage', 'module' => 'Finance & Closure', 'description' => 'Full management access for project documents'],

            ['name' => 'View Activity Logs', 'slug' => 'activity_log.view', 'module' => 'Finance & Closure', 'description' => 'View audit trail and activity logs'],
        ];

        // Remove standalone company creation/management and deprecated approval request permissions
        Permission::where('slug', 'like', 'company.%')
            ->orWhere('slug', 'like', 'approval_request.%')
            ->delete();

        foreach ($permissions as $permData) {
            Permission::updateOrCreate(['slug' => $permData['slug']], $permData);
        }

        // 2. Fetch all permission IDs
        $allPermissions = Permission::all();

        // 3. Ensure Super Admin roles exist in construction_roles (global + all companies)
        $superAdminRoles = ConstructionRole::whereIn('slug', ['super_admin', 'superadmin'])->get();
        if ($superAdminRoles->isEmpty()) {
            $superAdminRoles = collect([
                ConstructionRole::firstOrCreate(
                    ['slug' => 'super_admin', 'company_id' => null],
                    [
                        'name' => 'Super Admin',
                        'description' => 'Full System Access',
                        'is_system_role' => true,
                        'status' => 'active'
                    ]
                )
            ]);
        }

        $superAdminRole = $superAdminRoles->first();
        $superAdminUser = SuperAdmin::first();
        $superAdminId = $superAdminUser ? $superAdminUser->id : 1;

        // Also sync in legacy/system roles table
        $legacySuperAdminRole = Role::withTrashed()->where('slug', 'super_admin')->first();
        if ($legacySuperAdminRole) {
            if ($legacySuperAdminRole->trashed()) {
                $legacySuperAdminRole->restore();
            }
            $legacySuperAdminRole->update([
                'name' => 'Super Admin',
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
            ]);
        } else {
            Role::create([
                'slug' => 'super_admin',
                'name' => 'Super Admin',
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
                'created_by' => $superAdminId,
            ]);
        }

        // 4. Attach ALL permissions to EVERY Super Admin role (global template + all companies)
        $attachedCount = 0;
        foreach ($superAdminRoles as $sRole) {
            foreach ($allPermissions as $perm) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    [
                        'role_id' => $sRole->id,
                        'permission_id' => $perm->id,
                    ],
                    [
                        'surface' => 'both',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $attachedCount++;
            }
        }

        // 4b. Attach full non-tenant admin & project_admin permissions + sync company-scoped roles
        $adminRoles = ConstructionRole::whereIn('slug', ['admin', 'project_admin'])->get();
        $adminPermIds = Permission::where(function ($q) {
            $q->where('slug', 'like', 'fuel_entry.%')
              ->orWhere('slug', 'like', 'attendance.%')
              ->orWhere('slug', 'like', 'project.%')
              ->orWhere('slug', 'like', 'project_team.%')
              ->orWhere('slug', 'like', 'project_budget.%')
              ->orWhere('slug', 'like', 'project_closure.%')
              ->orWhere('slug', 'like', 'vehicle.%')
              ->orWhere('slug', 'like', 'vehicle_assignment.%')
              ->orWhere('slug', 'like', 'vehicle_tracking.%')
              ->orWhere('slug', 'like', 'dashboard.%')
              ->orWhere('slug', 'like', 'audit_log.%')
              ->orWhere('slug', 'like', 'activity_log.%')
              ->orWhere('slug', 'like', 'super_admin.%')
              ->orWhere('slug', 'like', 'employee.%')
              ->orWhere('slug', 'like', 'client.%')
              ->orWhere('slug', 'like', 'role.%')
              ->orWhere('slug', 'like', 'survey%')
              ->orWhere('slug', 'like', 'drafting.%')
              ->orWhere('slug', 'like', 'drawing_approval.%')
              ->orWhere('slug', 'like', 'execution%')
              ->orWhere('slug', 'like', 'task.%')
              ->orWhere('slug', 'like', 'dpr.%')
              ->orWhere('slug', 'like', 'equipment%')
              ->orWhere('slug', 'like', 'vendor.%')
              ->orWhere('slug', 'like', 'material%')
              ->orWhere('slug', 'like', 'purchase_%')
              ->orWhere('slug', 'like', 'billing%')
              ->orWhere('slug', 'like', 'handover.%')
              ->orWhere('slug', 'like', 'document.%');
        })->where('slug', 'not like', 'company.%')
          ->where('slug', 'not like', 'approval_request.%')
          ->pluck('id')
          ->toArray();

        foreach ($adminRoles as $aRole) {
            foreach ($adminPermIds as $pId) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    [
                        'role_id' => $aRole->id,
                        'permission_id' => $pId,
                    ],
                    [
                        'surface' => 'both',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }
        }

        // 4c. Ensure senior_survey_men role exists and receives all non-tenant admin permissions except project.create
        ConstructionRole::firstOrCreate(
            ['slug' => 'senior_survey_men', 'company_id' => null],
            [
                'name' => 'Senior Survey Men',
                'description' => 'Senior Survey Men Administration Access (excluding project creation)',
                'is_system_role' => true,
                'status' => 'active',
            ]
        );
        $legacySeniorRole = Role::withTrashed()->where('slug', 'senior_survey_men')->first();
        if ($legacySeniorRole) {
            if ($legacySeniorRole->trashed()) {
                $legacySeniorRole->restore();
            }
            $legacySeniorRole->update([
                'name' => 'Senior Survey Men',
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
            ]);
        } else {
            Role::create([
                'slug' => 'senior_survey_men',
                'name' => 'Senior Survey Men',
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
                'created_by' => $superAdminId,
            ]);
        }

        $projectCreatePermId = Permission::where('slug', 'project.create')->value('id');
        $seniorSurveyPermIds = $projectCreatePermId
            ? array_values(array_diff($adminPermIds, [(int) $projectCreatePermId]))
            : $adminPermIds;

        foreach (ConstructionRole::where('slug', 'senior_survey_men')->get() as $sSurveyRole) {
            foreach ($seniorSurveyPermIds as $pId) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    [
                        'role_id' => $sSurveyRole->id,
                        'permission_id' => $pId,
                    ],
                    [
                        'surface' => 'both',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            if ($projectCreatePermId) {
                DB::table('construction_role_permissions')
                    ->where('role_id', $sSurveyRole->id)
                    ->where('permission_id', (int) $projectCreatePermId)
                    ->delete();
            }
        }

        if (class_exists(\App\Services\Construction\CompanyRoleProvisioningService::class)) {
            $provisioningService = app(\App\Services\Construction\CompanyRoleProvisioningService::class);
            $provisioningService->syncGlobalTemplateRolePermissions();
            $provisioningService->syncAllSuperAdminAndAdminPermissions();
        }

        // 5. Ensure genuine Super Admin members have member role assignments (never match role ID 1 = Member)
        $superAdminLegacyRoleId = Role::whereIn('slug', ['super_admin', 'superadmin'])
            ->where('slug', '!=', 'member')
            ->value('id');

        $members = Member::whereIn('slug', ['super-admin', 'super_admin', 'superadmin'])
            ->orWhereJsonContains('roles', 'super_admin')
            ->orWhereJsonContains('roles', 'superadmin')
            ->when($superAdminLegacyRoleId && (int) $superAdminLegacyRoleId !== 1, function ($q) use ($superAdminLegacyRoleId) {
                $q->orWhereJsonContains('roles', (int) $superAdminLegacyRoleId);
            })
            ->get();

        foreach ($members as $member) {
            DB::table('construction_member_role_assignments')->updateOrInsert(
                [
                    'member_id' => $member->id,
                    'role_id' => $superAdminRole->id,
                ],
                [
                    'status' => 1,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        $this->command?->info("SuperAdminPermissionSeeder successfully granted all {$attachedCount} granular permissions to Super Admin role!");
    }
}
